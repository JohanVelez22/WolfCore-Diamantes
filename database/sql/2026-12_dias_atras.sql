-- WCD-REQ-006 · Días hacia atrás para registrar y anular (docs/enterprise/BUSINESS-RULES.md, R-057, 2026-12-26).
--   Lo normal son 3 días para todos. Si la sede no pudo usar el programa, un administrador amplía ese plazo desde la
--   pantalla Días hacia Atrás, por un tiempo, con motivo y registro. Nadie tiene que tocar la base de datos.
--
-- Solo agrega una tabla, tres funciones, un ajuste y una opción de menú: no cambia funciones de dipei ni los días que ya
-- tiene cada usuario (dipei.usuario.rango_fechas). Un usuario con más días que el máximo queda en el máximo mientras
-- esta regla exista; uno con menos conserva los suyos. CodeIgniter y Laravel leen el mismo cálculo en cada petición.
-- Requiere 2026-12_reglas_caja_bajas_permisos.sql. Idempotente. Como postgres.
-- Aplicada solo en la base de laboratorio. Producción: requiere autorización del dueño.
-- Reversión: DELETE FROM dipei.configuracion WHERE clave = 'dias_atras_maximo' (y su historial): las dos aplicaciones vuelven a los días de cada usuario.

SET client_encoding TO 'UTF8';
BEGIN;

DO $$
BEGIN
	IF to_regprocedure('dipei.fn_usuario_administrador(integer)') IS NULL THEN
		RAISE EXCEPTION 'Falta una migración: aplique primero database/sql/2026-12_reglas_caja_bajas_permisos.sql';
	END IF;
END
$$;

INSERT INTO dipei.configuracion (clave, grupo, orden, nombre, descripcion, tipo, valor, valor_defecto, minimo, maximo, unidad)
VALUES ('dias_atras_maximo', 'operaciones', 10, 'Días hacia atrás para registrar o anular',
	'Cuántos días hacia atrás puede usar cualquier persona. Para ampliarlos solo por unos días use Opciones › Días hacia Atrás. Lo cambia un administrador.',
	'entero', '3', '3', 0, 30, 'días')
ON CONFLICT (clave) DO UPDATE SET nombre = EXCLUDED.nombre, descripcion = EXCLUDED.descripcion, minimo = EXCLUDED.minimo, maximo = EXCLUDED.maximo;

-- El Centro de Configuración se abre con el permiso 129; este ajuste además exige ser administrador.
CREATE OR REPLACE FUNCTION dipei.fn_dias_atras_solo_admin()
 RETURNS trigger
 LANGUAGE plpgsql
AS $function$
BEGIN
	IF NOT dipei.fn_usuario_administrador(NEW.fk_usuario) THEN
		RAISE EXCEPTION 'DL: Solo un administrador puede cambiar los días hacia atrás.' USING ERRCODE = 'P0001';
	END IF;
	RETURN NEW;
END;
$function$;
DROP TRIGGER IF EXISTS tr_dias_atras_solo_admin ON dipei.configuracion;
CREATE TRIGGER tr_dias_atras_solo_admin BEFORE UPDATE OF valor ON dipei.configuracion
	FOR EACH ROW WHEN (OLD.clave = 'dias_atras_maximo' AND OLD.valor IS DISTINCT FROM NEW.valor)
	EXECUTE FUNCTION dipei.fn_dias_atras_solo_admin();

-- Ampliaciones. Se guarda la fecha y no los días: así no se corre mientras la sede se pone al día.
CREATE TABLE IF NOT EXISTS dipei.dias_atras_ampliacion (
	ampliacion_id      serial PRIMARY KEY,
	fk_usuario         integer REFERENCES dipei.usuario (usuario_id),    -- para una persona
	fk_negocio         integer REFERENCES dipei.negocio (negocio_id),    -- para quien trabaje en una sede; los dos vacíos: todas las sedes
	ampliacion_desde   date NOT NULL,                                     -- fecha más antigua que se puede usar
	ampliacion_vence   date NOT NULL,                                     -- último día en que sirve
	ampliacion_motivo  varchar(300) NOT NULL,
	fk_usuario_otorga  integer NOT NULL REFERENCES dipei.usuario (usuario_id),
	otorga_fecha       timestamptz NOT NULL DEFAULT now(),
	fk_usuario_retira  integer REFERENCES dipei.usuario (usuario_id),
	retira_fecha       timestamptz,
	CONSTRAINT dias_atras_ampliacion_uno_ck CHECK (fk_usuario IS NULL OR fk_negocio IS NULL),
	CONSTRAINT dias_atras_ampliacion_fechas_ck CHECK (ampliacion_desde <= ampliacion_vence)
);
CREATE INDEX IF NOT EXISTS ix_dias_atras_vigente ON dipei.dias_atras_ampliacion (ampliacion_vence) WHERE retira_fecha IS NULL;
COMMENT ON TABLE dipei.dias_atras_ampliacion IS 'Quién amplió los días hacia atrás, para quién, hasta cuándo y por qué. Solo la escriben fn_dias_atras_ampliar y fn_dias_atras_quitar.';
DROP TRIGGER IF EXISTS tr_auditoria_insert ON dipei.dias_atras_ampliacion;
DROP TRIGGER IF EXISTS tr_auditoria_update ON dipei.dias_atras_ampliacion;
CREATE TRIGGER tr_auditoria_insert AFTER INSERT ON dipei.dias_atras_ampliacion FOR EACH ROW EXECUTE FUNCTION dipei.fn_auditoria('ampliacion_id', '');
CREATE TRIGGER tr_auditoria_update AFTER UPDATE ON dipei.dias_atras_ampliacion FOR EACH ROW EXECUTE FUNCTION dipei.fn_auditoria('ampliacion_id', '');

-- Fecha más antigua que esa persona puede usar hoy en esa sede. NULL si el usuario no existe o la regla no está.
CREATE OR REPLACE FUNCTION dipei.fn_fecha_minima(usuario integer, negocio integer)
 RETURNS date
 LANGUAGE sql
 STABLE
AS $function$
	SELECT LEAST(h.hoy - LEAST(u.rango_fechas::integer, c.valor::integer),
	             (SELECT min(a.ampliacion_desde) FROM dipei.dias_atras_ampliacion a
	               WHERE a.retira_fecha IS NULL AND a.ampliacion_vence >= h.hoy
	                 AND (a.fk_usuario = $1 OR (a.fk_usuario IS NULL AND (a.fk_negocio IS NULL OR a.fk_negocio = $2)))))
	  FROM (SELECT (now() AT TIME ZONE 'America/Bogota')::date AS hoy) h, dipei.usuario u, dipei.configuracion c
	 WHERE u.usuario_id = $1 AND c.clave = 'dias_atras_maximo';
$function$;

CREATE OR REPLACE FUNCTION dipei.fn_dias_atras_ampliar(administrador integer, usuario integer, negocio integer, dias integer, vence date, motivo varchar)
 RETURNS integer
 LANGUAGE plpgsql
 SECURITY DEFINER
 SET search_path = dipei, pg_temp
AS $function$
DECLARE
	hoy    date = (now() AT TIME ZONE 'America/Bogota')::date;
	normal integer;
	id     integer;
BEGIN
	IF NOT dipei.fn_usuario_administrador($1) THEN
		RAISE EXCEPTION 'DL: Solo un administrador puede ampliar los días.' USING ERRCODE = 'P0001';
	END IF;
	SELECT c.valor::integer INTO normal FROM dipei.configuracion c WHERE c.clave = 'dias_atras_maximo';
	IF $4 IS NULL OR $4 <= normal OR $4 > 365 THEN
		RAISE EXCEPTION 'DL: Escriba cuántos días hacia atrás: más de % y hasta 365.', normal USING ERRCODE = 'P0001';
	END IF;
	IF $5 IS NULL OR $5 < hoy OR $5 > hoy + 30 THEN
		RAISE EXCEPTION 'DL: Elija hasta cuándo sirve: desde hoy y máximo 30 días.' USING ERRCODE = 'P0001';
	END IF;
	IF length(btrim(COALESCE($6, ''))) < 10 THEN
		RAISE EXCEPTION 'DL: Escriba el motivo (mínimo 10 caracteres).' USING ERRCODE = 'P0001';
	END IF;
	IF $2 IS NOT NULL AND ($3 IS NOT NULL OR NOT EXISTS (SELECT 1 FROM dipei.usuario u WHERE u.usuario_id = $2 AND u.usuario_estado)) THEN
		RAISE EXCEPTION 'DL: Elija una persona activa.' USING ERRCODE = 'P0001';
	END IF;
	IF $3 IS NOT NULL AND NOT EXISTS (SELECT 1 FROM dipei.negocio n WHERE n.negocio_id = $3) THEN
		RAISE EXCEPTION 'DL: Elija una sede de la lista.' USING ERRCODE = 'P0001';
	END IF;
	INSERT INTO dipei.dias_atras_ampliacion (fk_usuario, fk_negocio, ampliacion_desde, ampliacion_vence, ampliacion_motivo, fk_usuario_otorga)
	VALUES ($2, $3, hoy - $4, $5, left(btrim($6), 300), $1) RETURNING ampliacion_id INTO id;
	RETURN id;
END;
$function$;

CREATE OR REPLACE FUNCTION dipei.fn_dias_atras_quitar(administrador integer, ampliacion integer)
 RETURNS integer
 LANGUAGE plpgsql
 SECURITY DEFINER
 SET search_path = dipei, pg_temp
AS $function$
BEGIN
	IF NOT dipei.fn_usuario_administrador($1) THEN
		RAISE EXCEPTION 'DL: Solo un administrador puede quitar una ampliación.' USING ERRCODE = 'P0001';
	END IF;
	UPDATE dipei.dias_atras_ampliacion a SET fk_usuario_retira = $1, retira_fecha = now()
	 WHERE a.ampliacion_id = $2 AND a.retira_fecha IS NULL;
	IF NOT FOUND THEN
		RAISE EXCEPTION 'DL: Esa ampliación ya no está vigente. Actualice la pantalla.' USING ERRCODE = 'P0001';
	END IF;
	RETURN $2;
END;
$function$;

-- Menú 156 en Opciones, para los perfiles que modifican la configuración; la pantalla exige además ser administrador
INSERT INTO dipei.menu (menu_id, menu_id_padre, menu_orden, menu_nombre, menu_referencia, menu_icono, menu_estado, menu_nivel, menu_nombre_largo, menu_link)
VALUES (156, 75, 8, 'Días hacia Atrás', 'dias_atras', 'fa fa-calendar-plus', true, 1, 'Ampliar los días para registrar o anular', true)
ON CONFLICT (menu_id) DO UPDATE SET menu_nombre = EXCLUDED.menu_nombre, menu_referencia = EXCLUDED.menu_referencia, menu_nombre_largo = EXCLUDED.menu_nombre_largo;
SELECT setval('dipei.menu_id_seq', GREATEST((SELECT max(menu_id) FROM dipei.menu), (SELECT last_value FROM dipei.menu_id_seq)));
UPDATE dipei.perfil
   SET perfil_control = overlay(rpad(perfil_control, GREATEST(length(perfil_control), 156), '0') PLACING '1' FROM 156 FOR 1)
 WHERE substr(perfil_control, 129, 1) = '1' AND substr(rpad(perfil_control, 156, '0'), 156, 1) <> '1';

-- La aplicación lee la tabla; escribir, solo por las funciones
REVOKE EXECUTE ON FUNCTION dipei.fn_dias_atras_ampliar(integer, integer, integer, integer, date, varchar), dipei.fn_dias_atras_quitar(integer, integer) FROM PUBLIC;
DO $$
DECLARE r record;
BEGIN
	FOR r IN SELECT DISTINCT grantee FROM information_schema.role_table_grants
	          WHERE table_schema = 'dipei' AND table_name = 'prorroga' AND privilege_type = 'INSERT' AND grantee NOT IN ('PUBLIC', current_user)
	            AND grantee NOT LIKE '%\_dueno' LOOP
		EXECUTE format('REVOKE ALL ON dipei.dias_atras_ampliacion FROM %I', r.grantee);
		EXECUTE format('GRANT SELECT ON dipei.dias_atras_ampliacion TO %I', r.grantee);
		EXECUTE format('GRANT EXECUTE ON FUNCTION dipei.fn_fecha_minima(integer, integer), dipei.fn_dias_atras_solo_admin(), dipei.fn_dias_atras_ampliar(integer, integer, integer, integer, date, varchar), dipei.fn_dias_atras_quitar(integer, integer) TO %I', r.grantee);
	END LOOP;
END
$$;

COMMIT;
