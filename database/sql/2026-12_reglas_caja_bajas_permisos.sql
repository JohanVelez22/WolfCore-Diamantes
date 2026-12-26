-- WCD-NEG-001, WCD-REQ-004, WCD-REQ-005 y WCD-SEC-014 · Reglas del dueño R-004, R-006, R-009 y R-010
-- (docs/enterprise/BUSINESS-RULES.md, respuestas del 2026-12-26).
--   R-004  La sede cerrada queda en solo consulta y un administrador la puede habilitar para operar, con registro.
--   R-006  Toda diferencia del cierre de caja la aprueba un administrador, sin valor mínimo.
--   R-009  Dar de baja un artículo es una solicitud con motivo que aprueba un administrador.
--   R-010  Descargar una copia de la base es un permiso por persona que otorga y retira el dueño, con registro.
--
-- Solo agrega tablas, funciones, disparadores, dos ajustes y tres opciones de menú: no cambia ninguna función existente de
-- dipei (ADR-002). Las reglas de caja y bajas viven en la base para que valgan igual en CodeIgniter y en Laravel.
-- Requiere 2026-12_peticiones.sql y las migraciones de Proyectodiamantes. Idempotente. Como postgres. sql/rol_aplicacion.sql
-- de Proyectodiamantes conserva estos privilegios desde el 2026-12-26; con una copia anterior, repetir este archivo.
-- Aplicada solo en la base de laboratorio. Producción: requiere autorización del dueño.
--
-- DESPUÉS de aplicarla nadie puede descargar copias hasta nombrar al dueño, una sola vez y como postgres:
--   SELECT dipei.fn_respaldo_fijar_dueno('<usuario del dueño>');

SET client_encoding TO 'UTF8';
BEGIN;

DO $$
BEGIN
	IF to_regclass('dipei.peticion') IS NULL OR to_regclass('dipei.caja_cierre') IS NULL OR to_regclass('dipei.configuracion') IS NULL
	   OR to_regclass('dipei.respaldo') IS NULL
	   OR NOT EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = 'dipei' AND table_name = 'negocio' AND column_name = 'negocio_solo_consulta') THEN
		RAISE EXCEPTION 'Faltan migraciones: aplique primero las de Proyectodiamantes y database/sql/2026-12_peticiones.sql';
	END IF;
END
$$;

-- ¿Es un administrador activo?
CREATE OR REPLACE FUNCTION dipei.fn_usuario_administrador(usuario integer)
 RETURNS boolean
 LANGUAGE sql
 STABLE
AS $function$
	SELECT EXISTS (SELECT 1 FROM dipei.usuario u WHERE u.usuario_id = usuario AND u.usuario_admin AND u.usuario_estado);
$function$;

-- ---------------------------------------------------------------------------------------------------------------
-- R-004 · Sede en solo consulta, habilitable
-- ---------------------------------------------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS dipei.negocio_consulta_cambio (
	cambio_id        serial PRIMARY KEY,
	fk_negocio       integer NOT NULL REFERENCES dipei.negocio (negocio_id),
	solo_consulta    boolean NOT NULL,              -- cómo quedó
	cambio_motivo    varchar(300) NOT NULL,
	fk_usuario       integer NOT NULL REFERENCES dipei.usuario (usuario_id),
	cambio_fecha     timestamptz NOT NULL DEFAULT now(),
	cambio_ip        varchar(45) DEFAULT left(NULLIF(current_setting('diamond.ip', true), ''), 45)
);
CREATE INDEX IF NOT EXISTS ix_negocio_consulta_cambio ON dipei.negocio_consulta_cambio (fk_negocio, cambio_id DESC);
COMMENT ON TABLE dipei.negocio_consulta_cambio IS 'Quién habilitó para operar o devolvió a solo consulta una sede cerrada (R-004). Solo la escribe fn_negocio_cambiar_consulta.';

-- Sedes que se pueden cambiar: las que están en solo consulta o ya lo estuvieron. Nunca una sede normal.
CREATE OR REPLACE FUNCTION dipei.fn_negocio_cambiar_consulta(negocio integer, usuario integer, solo_consulta boolean, motivo varchar)
 RETURNS integer
 LANGUAGE plpgsql
 SECURITY DEFINER
 SET search_path = dipei, pg_temp
AS $function$
DECLARE
	actual boolean;
	id     integer;
BEGIN
	IF NOT dipei.fn_usuario_administrador($2) THEN
		RAISE EXCEPTION 'DL: Solo un administrador puede habilitar o cerrar una sede.' USING ERRCODE = 'P0001';
	END IF;
	IF length(btrim(COALESCE($4, ''))) < 10 THEN
		RAISE EXCEPTION 'DL: Escriba el motivo (mínimo 10 caracteres).' USING ERRCODE = 'P0001';
	END IF;
	SELECT n.negocio_solo_consulta INTO actual FROM dipei.negocio n WHERE n.negocio_id = $1 FOR UPDATE;
	IF NOT FOUND OR (NOT actual AND NOT EXISTS (SELECT 1 FROM dipei.negocio_consulta_cambio c WHERE c.fk_negocio = $1)) THEN
		RAISE EXCEPTION 'DL: Esa sede no es de solo consulta.' USING ERRCODE = 'P0001';
	END IF;
	IF $3 IS NULL OR actual = $3 THEN
		RAISE EXCEPTION 'DL: La sede ya estaba así. Actualice la pantalla.' USING ERRCODE = 'P0001';
	END IF;
	UPDATE dipei.negocio n SET negocio_solo_consulta = $3 WHERE n.negocio_id = $1;
	INSERT INTO dipei.negocio_consulta_cambio (fk_negocio, solo_consulta, cambio_motivo, fk_usuario)
	VALUES ($1, $3, left(btrim($4), 300), $2) RETURNING cambio_id INTO id;
	RETURN id;
END;
$function$;

-- ---------------------------------------------------------------------------------------------------------------
-- R-006 y R-009 · Ajustes. Vienen prendidos; apagarlos devuelve el comportamiento anterior y queda en el historial.
-- ---------------------------------------------------------------------------------------------------------------
INSERT INTO dipei.configuracion (clave, grupo, orden, nombre, descripcion, tipo, valor, valor_defecto)
VALUES ('cierre_diferencia_aprueba', 'operaciones', 8, 'Aprobar las diferencias de caja',
	'Un cierre de caja con faltante o sobrante, sin importar el valor, queda pendiente hasta que un administrador lo apruebe en Peticiones.',
	'booleano', '1', '1'),
       ('baja_con_aprobacion', 'operaciones', 9, 'Aprobar las bajas de artículos',
	'Dar de baja un artículo queda como solicitud: sale del inventario solo cuando un administrador la aprueba en Peticiones.',
	'booleano', '1', '1')
ON CONFLICT (clave) DO UPDATE SET nombre = EXCLUDED.nombre, descripcion = EXCLUDED.descripcion;

CREATE OR REPLACE FUNCTION dipei.fn_regla_activa(regla varchar)
 RETURNS boolean
 LANGUAGE sql
 STABLE
AS $function$
	SELECT EXISTS (SELECT 1 FROM dipei.configuracion c WHERE c.clave = regla AND lower(btrim(c.valor)) IN ('1', 'true', 'si', 'sí', 'on'));
$function$;

-- Cierre con diferencia: nace la petición, sin importar desde qué programa se cerró. Mismo límite que ya exige la
-- observación (medio peso, para no contar redondeos).
CREATE OR REPLACE FUNCTION dipei.fn_cierre_pide_aprobacion()
 RETURNS trigger
 LANGUAGE plpgsql
AS $function$
BEGIN
	IF abs(NEW.cierre_diferencia) >= 0.5 AND NEW.cierre_activo AND dipei.fn_regla_activa('cierre_diferencia_aprueba') THEN
		INSERT INTO dipei.peticion (fk_negocio, fk_usuario_solicita, peticion_tipo, peticion_datos, peticion_resumen, peticion_motivo, peticion_origen)
		VALUES (NEW.fk_negocio, NEW.fk_usuario, 'diferencia_caja',
			json_build_object('cierre_id', NEW.cierre_id, 'fecha', NEW.cierre_fecha, 'diferencia', NEW.cierre_diferencia)::text,
			'Cierre de caja del ' || to_char(NEW.cierre_fecha, 'DD/MM/YYYY') || ': '
				|| CASE WHEN NEW.cierre_diferencia < 0 THEN 'faltante' ELSE 'sobrante' END
				|| ' de $ ' || replace(to_char(abs(round(NEW.cierre_diferencia)), 'FM999,999,999,999,990'), ',', '.'),
			COALESCE(NULLIF(btrim(NEW.cierre_observacion), ''), 'SIN OBSERVACIÓN'), 'cierre_caja');
	END IF;
	RETURN NULL;
END;
$function$;
DROP TRIGGER IF EXISTS tr_cierre_pide_aprobacion ON dipei.caja_cierre;
CREATE TRIGGER tr_cierre_pide_aprobacion AFTER INSERT ON dipei.caja_cierre
	FOR EACH ROW EXECUTE FUNCTION dipei.fn_cierre_pide_aprobacion();

-- Si el cierre se reabre por otro camino, su petición pendiente ya no tiene qué aprobar.
CREATE OR REPLACE FUNCTION dipei.fn_cierre_reabierto()
 RETURNS trigger
 LANGUAGE plpgsql
AS $function$
BEGIN
	UPDATE dipei.peticion
	   SET peticion_estado = 'fallida', fk_usuario_resuelve = NEW.fk_usuario_reabre, peticion_fecha_resuelve = now(),
	       peticion_resultado = 'El cierre se reabrió antes de aprobarlo.'
	 WHERE peticion_tipo = 'diferencia_caja' AND peticion_estado = 'pendiente' AND fk_negocio = NEW.fk_negocio
	   AND (peticion_datos::jsonb ->> 'cierre_id')::integer = NEW.cierre_id;
	RETURN NULL;
END;
$function$;
DROP TRIGGER IF EXISTS tr_cierre_reabierto ON dipei.caja_cierre;
CREATE TRIGGER tr_cierre_reabierto AFTER UPDATE OF cierre_activo ON dipei.caja_cierre
	FOR EACH ROW WHEN (OLD.cierre_activo AND NOT NEW.cierre_activo) EXECUTE FUNCTION dipei.fn_cierre_reabierto();

-- Estas dos peticiones solo las resuelve un administrador activo; nadie aprueba la suya, y lo resuelto no cambia.
CREATE OR REPLACE FUNCTION dipei.fn_peticion_resuelve_admin()
 RETURNS trigger
 LANGUAGE plpgsql
AS $function$
BEGIN
	IF OLD.peticion_estado <> 'pendiente' THEN
		RAISE EXCEPTION 'DL: Esa petición ya fue resuelta.' USING ERRCODE = 'P0001';
	END IF;
	IF NEW.peticion_estado IN ('aprobada', 'rechazada') AND NOT dipei.fn_usuario_administrador(NEW.fk_usuario_resuelve) THEN
		RAISE EXCEPTION 'DL: Solo un administrador puede resolver esta petición.' USING ERRCODE = 'P0001';
	END IF;
	IF NEW.peticion_estado = 'aprobada' AND NEW.fk_usuario_resuelve = OLD.fk_usuario_solicita THEN
		RAISE EXCEPTION 'DL: No puede aprobar una petición suya: debe hacerlo otro administrador.' USING ERRCODE = 'P0001';
	END IF;
	RETURN NEW;
END;
$function$;
DROP TRIGGER IF EXISTS tr_peticion_resuelve_admin ON dipei.peticion;
CREATE TRIGGER tr_peticion_resuelve_admin BEFORE UPDATE OF peticion_estado ON dipei.peticion
	FOR EACH ROW WHEN (OLD.peticion_tipo IN ('diferencia_caja', 'baja_articulo') AND OLD.peticion_estado IS DISTINCT FROM NEW.peticion_estado)
	EXECUTE FUNCTION dipei.fn_peticion_resuelve_admin();

-- Solicitud de baja: mismas comprobaciones y códigos de fn_compra_baja (-996 a -999); -995 = ya hay una pendiente.
-- Devuelve el número de la petición. El artículo sigue en el inventario hasta que se apruebe.
CREATE UNIQUE INDEX IF NOT EXISTS ux_peticion_baja_pendiente ON dipei.peticion ((peticion_datos::jsonb ->> 'compra_id'))
	WHERE peticion_tipo = 'baja_articulo' AND peticion_estado = 'pendiente';
CREATE INDEX IF NOT EXISTS ix_peticion_cierre ON dipei.peticion ((peticion_datos::jsonb ->> 'cierre_id')) WHERE peticion_tipo = 'diferencia_caja';

CREATE OR REPLACE FUNCTION dipei.fn_baja_solicitar(compraid integer, negocioid integer, usuarioid integer, obs varchar)
 RETURNS integer
 LANGUAGE plpgsql
AS $function$
DECLARE
	cx dipei.compra;
	id integer;
BEGIN
	IF obs IS NULL OR length(btrim(obs)) < 10 THEN
		RETURN -996;
	END IF;
	SELECT * INTO cx FROM dipei.compra WHERE compra_id = compraid AND fk_negocio = negocioid AND fk_tipo_compra IN (2, 5) FOR UPDATE;
	IF NOT FOUND THEN
		RETURN -997;
	END IF;
	IF NOT cx.compra_estado THEN
		RETURN -998;
	END IF;
	IF cx.fk_estado_compra <> 3 THEN
		RETURN -999;
	END IF;
	IF EXISTS (SELECT 1 FROM dipei.peticion p WHERE p.peticion_tipo = 'baja_articulo' AND p.peticion_estado = 'pendiente'
	            AND p.peticion_datos::jsonb ->> 'compra_id' = compraid::text) THEN
		RETURN -995;
	END IF;
	INSERT INTO dipei.peticion (fk_negocio, fk_usuario_solicita, peticion_tipo, peticion_datos, peticion_resumen, peticion_motivo, peticion_origen)
	VALUES (negocioid, usuarioid, 'baja_articulo',
		json_build_object('compra_id', compraid, 'numero', cx.compra_compra, 'tipo_compra', cx.fk_tipo_compra, 'costo', cx.compra_valorico, 'venta', cx.compra_valsal)::text,
		'Dar de baja la compra N.º ' || cx.compra_compra || CASE WHEN cx.fk_tipo_compra = 5 THEN ' de mayores' ELSE '' END
			|| ': costo $ ' || replace(to_char(COALESCE(cx.compra_valorico, 0), 'FM999,999,999,999,990'), ',', '.'),
		left(btrim(obs), 200), CASE WHEN cx.fk_tipo_compra = 5 THEN 'baja_compras_almacen_mayores' ELSE 'baja_compras_almacen' END)
	RETURNING peticion_id INTO id;
	RETURN id;
END;
$function$;

-- ---------------------------------------------------------------------------------------------------------------
-- R-010 · Descarga de la base por persona. La aplicación solo lee estas tablas: escriben las funciones.
-- ---------------------------------------------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS dipei.respaldo_autorizado (
	autorizado_id      serial PRIMARY KEY,
	fk_usuario         integer NOT NULL REFERENCES dipei.usuario (usuario_id),
	es_dueno           boolean NOT NULL DEFAULT false,
	autorizado_activo  boolean NOT NULL DEFAULT true,
	otorga_motivo      varchar(300) NOT NULL,
	fk_usuario_otorga  integer REFERENCES dipei.usuario (usuario_id),   -- vacío: lo nombró quien administra la base
	otorga_fecha       timestamptz NOT NULL DEFAULT now(),
	retira_motivo      varchar(300),
	fk_usuario_retira  integer REFERENCES dipei.usuario (usuario_id),
	retira_fecha       timestamptz
);
CREATE UNIQUE INDEX IF NOT EXISTS ux_respaldo_autorizado_activo ON dipei.respaldo_autorizado (fk_usuario) WHERE autorizado_activo;
CREATE UNIQUE INDEX IF NOT EXISTS ux_respaldo_autorizado_dueno ON dipei.respaldo_autorizado (es_dueno) WHERE autorizado_activo AND es_dueno;
COMMENT ON TABLE dipei.respaldo_autorizado IS 'Personas que pueden descargar copias de la base (R-010) y quién les dio o quitó el permiso.';

CREATE TABLE IF NOT EXISTS dipei.respaldo_descarga (
	descarga_id        bigserial PRIMARY KEY,
	fk_respaldo        integer,                                          -- sin llave: también se anota el intento con un número que no existe
	fk_usuario         integer NOT NULL REFERENCES dipei.usuario (usuario_id),
	descarga_parte     varchar(10) NOT NULL CHECK (descarga_parte IN ('bd', 'archivos')),
	descarga_permitida boolean NOT NULL,
	descarga_ip        varchar(45),
	descarga_fecha     timestamptz NOT NULL DEFAULT now()
);
CREATE INDEX IF NOT EXISTS ix_respaldo_descarga_fecha ON dipei.respaldo_descarga (descarga_id DESC);
COMMENT ON TABLE dipei.respaldo_descarga IS 'Cada descarga de una copia de la base y cada intento sin permiso (R-010). Solo se agrega.';

DO $$
DECLARE t text;
BEGIN
	FOREACH t IN ARRAY ARRAY['respaldo_autorizado', 'negocio_consulta_cambio'] LOOP
		EXECUTE format('DROP TRIGGER IF EXISTS tr_auditoria_insert ON dipei.%I', t);
		EXECUTE format('DROP TRIGGER IF EXISTS tr_auditoria_update ON dipei.%I', t);
		EXECUTE format('CREATE TRIGGER tr_auditoria_insert AFTER INSERT ON dipei.%I FOR EACH ROW EXECUTE FUNCTION dipei.fn_auditoria(%L, '''')', t,
			CASE t WHEN 'respaldo_autorizado' THEN 'autorizado_id' ELSE 'cambio_id' END);
		EXECUTE format('CREATE TRIGGER tr_auditoria_update AFTER UPDATE ON dipei.%I FOR EACH ROW EXECUTE FUNCTION dipei.fn_auditoria(%L, '''')', t,
			CASE t WHEN 'respaldo_autorizado' THEN 'autorizado_id' ELSE 'cambio_id' END);
	END LOOP;
END
$$;

CREATE OR REPLACE FUNCTION dipei.fn_respaldo_autorizado(usuario integer)
 RETURNS boolean
 LANGUAGE sql
 STABLE
AS $function$
	SELECT EXISTS (SELECT 1 FROM dipei.respaldo_autorizado a JOIN dipei.usuario u ON u.usuario_id = a.fk_usuario
	                WHERE a.fk_usuario = usuario AND a.autorizado_activo AND u.usuario_estado);
$function$;

CREATE OR REPLACE FUNCTION dipei.fn_respaldo_dueno(usuario integer)
 RETURNS boolean
 LANGUAGE sql
 STABLE
AS $function$
	SELECT EXISTS (SELECT 1 FROM dipei.respaldo_autorizado a JOIN dipei.usuario u ON u.usuario_id = a.fk_usuario
	                WHERE a.fk_usuario = usuario AND a.autorizado_activo AND a.es_dueno AND u.usuario_estado);
$function$;

CREATE OR REPLACE FUNCTION dipei.fn_respaldo_autorizar(dueno integer, usuario integer, motivo varchar)
 RETURNS integer
 LANGUAGE plpgsql
 SECURITY DEFINER
 SET search_path = dipei, pg_temp
AS $function$
DECLARE id integer;
BEGIN
	IF NOT dipei.fn_respaldo_dueno(dueno) THEN
		RAISE EXCEPTION 'DL: Solo el dueño puede dar este permiso.' USING ERRCODE = 'P0001';
	END IF;
	IF length(btrim(COALESCE(motivo, ''))) < 10 THEN
		RAISE EXCEPTION 'DL: Escriba el motivo (mínimo 10 caracteres).' USING ERRCODE = 'P0001';
	END IF;
	-- La pantalla de copias exige el permiso 100: sin él, la autorización no serviría
	IF NOT EXISTS (SELECT 1 FROM dipei.usuario u JOIN dipei.perfil p ON p.perfil_id = u.fk_perfil
	                WHERE u.usuario_id = usuario AND u.usuario_estado AND substr(p.perfil_control, 100, 1) = '1') THEN
		RAISE EXCEPTION 'DL: Esa persona no está activa o su perfil no entra a Copias de Seguridad.' USING ERRCODE = 'P0001';
	END IF;
	IF EXISTS (SELECT 1 FROM dipei.respaldo_autorizado a WHERE a.fk_usuario = usuario AND a.autorizado_activo) THEN
		RAISE EXCEPTION 'DL: Esa persona ya tiene el permiso.' USING ERRCODE = 'P0001';
	END IF;
	INSERT INTO dipei.respaldo_autorizado (fk_usuario, otorga_motivo, fk_usuario_otorga)
	VALUES (usuario, left(btrim(motivo), 300), dueno) RETURNING autorizado_id INTO id;
	RETURN id;
END;
$function$;

CREATE OR REPLACE FUNCTION dipei.fn_respaldo_retirar(dueno integer, usuario integer, motivo varchar)
 RETURNS integer
 LANGUAGE plpgsql
 SECURITY DEFINER
 SET search_path = dipei, pg_temp
AS $function$
DECLARE a dipei.respaldo_autorizado;
BEGIN
	IF NOT dipei.fn_respaldo_dueno(dueno) THEN
		RAISE EXCEPTION 'DL: Solo el dueño puede quitar este permiso.' USING ERRCODE = 'P0001';
	END IF;
	IF length(btrim(COALESCE(motivo, ''))) < 10 THEN
		RAISE EXCEPTION 'DL: Escriba el motivo (mínimo 10 caracteres).' USING ERRCODE = 'P0001';
	END IF;
	SELECT * INTO a FROM dipei.respaldo_autorizado x WHERE x.fk_usuario = usuario AND x.autorizado_activo FOR UPDATE;
	IF NOT FOUND THEN
		RAISE EXCEPTION 'DL: Esa persona no tiene el permiso.' USING ERRCODE = 'P0001';
	END IF;
	IF a.es_dueno THEN
		RAISE EXCEPTION 'DL: El permiso del dueño no se quita desde aquí.' USING ERRCODE = 'P0001';
	END IF;
	UPDATE dipei.respaldo_autorizado x SET autorizado_activo = false, retira_motivo = left(btrim(motivo), 300), fk_usuario_retira = dueno, retira_fecha = now()
	 WHERE x.autorizado_id = a.autorizado_id;
	RETURN a.autorizado_id;
END;
$function$;

-- Decide y anota en un solo paso: sin anotación no hay descarga. Devuelve si puede descargar.
CREATE OR REPLACE FUNCTION dipei.fn_respaldo_descarga(usuario integer, respaldo integer, parte varchar, ip varchar)
 RETURNS boolean
 LANGUAGE plpgsql
 SECURITY DEFINER
 SET search_path = dipei, pg_temp
AS $function$
DECLARE puede boolean = dipei.fn_respaldo_autorizado(usuario);
BEGIN
	INSERT INTO dipei.respaldo_descarga (fk_respaldo, fk_usuario, descarga_parte, descarga_permitida, descarga_ip)
	VALUES (respaldo, usuario, CASE WHEN parte = 'archivos' THEN 'archivos' ELSE 'bd' END, puede, left(ip, 45));
	RETURN puede;
END;
$function$;

-- Nombra (o cambia) al dueño. Solo quien administra la base: la aplicación no puede ejecutarla.
CREATE OR REPLACE FUNCTION dipei.fn_respaldo_fijar_dueno(nombre_usuario varchar)
 RETURNS integer
 LANGUAGE plpgsql
AS $function$
DECLARE
	persona integer;
	id      integer;
BEGIN
	SELECT u.usuario_id INTO persona FROM dipei.usuario u WHERE lower(u.usuario_usuario) = lower(btrim(nombre_usuario)) AND u.usuario_estado;
	IF persona IS NULL THEN
		RAISE EXCEPTION 'DL: No hay un usuario activo con ese nombre.' USING ERRCODE = 'P0001';
	END IF;
	UPDATE dipei.respaldo_autorizado SET autorizado_activo = false, retira_motivo = 'CAMBIO DE DUEÑO', retira_fecha = now()
	 WHERE autorizado_activo AND (es_dueno OR fk_usuario = persona);
	INSERT INTO dipei.respaldo_autorizado (fk_usuario, es_dueno, otorga_motivo) VALUES (persona, true, 'DUEÑO DE LA EMPRESA') RETURNING autorizado_id INTO id;
	RETURN id;
END;
$function$;

-- ---------------------------------------------------------------------------------------------------------------
-- Menú y permisos por perfil: 153 Peticiones, 154 Informe de Bajas, 155 Sedes en consulta
-- ---------------------------------------------------------------------------------------------------------------
INSERT INTO dipei.menu (menu_id, menu_id_padre, menu_orden, menu_nombre, menu_referencia, menu_icono, menu_estado, menu_nivel, menu_nombre_largo, menu_link)
VALUES (153, 1, 11, 'Peticiones', 'peticiones', 'fa fa-inbox', true, 1, 'Solicitudes y aprobaciones', true),
       (154, 57, 8, 'Bajas de Artículos', 'informe_bajas', 'fa fa-thumbs-down', true, 1, 'Informe de bajas para el contador', true),
       (155, 75, 7, 'Sedes en Consulta', 'sedes_consulta', 'fa fa-store-slash', true, 1, 'Habilitar o cerrar una sede de solo consulta', true)
ON CONFLICT (menu_id) DO UPDATE SET menu_nombre = EXCLUDED.menu_nombre, menu_referencia = EXCLUDED.menu_referencia, menu_nombre_largo = EXCLUDED.menu_nombre_largo;
SELECT setval('dipei.menu_id_seq', GREATEST((SELECT max(menu_id) FROM dipei.menu), (SELECT last_value FROM dipei.menu_id_seq)));

CREATE OR REPLACE FUNCTION pg_temp.dar_permiso(perfiles integer[], pos integer) RETURNS void LANGUAGE sql AS $f$
	UPDATE dipei.perfil
	   SET perfil_control = overlay(rpad(perfil_control, GREATEST(length(perfil_control), pos), '0') PLACING '1' FROM pos FOR 1)
	 WHERE perfil_id = ANY (perfiles)
	   AND substr(rpad(perfil_control, pos, '0'), pos, 1) <> '1';
$f$;
-- Peticiones: quien cierra caja o da de baja (ve las suyas); el resto de la pantalla lo decide ser administrador
SELECT pg_temp.dar_permiso(ARRAY(SELECT perfil_id FROM dipei.perfil WHERE '1' IN (substr(perfil_control, 40, 1), substr(perfil_control, 41, 1), substr(perfil_control, 106, 1))
	AND substr(perfil_control, 1, 1) = '1'), 153);
-- Informe y sedes: los perfiles que modifican la configuración (administración)
SELECT pg_temp.dar_permiso(ARRAY(SELECT perfil_id FROM dipei.perfil WHERE substr(perfil_control, 129, 1) = '1'), p) FROM unnest(ARRAY[154, 155]) p;

-- ---------------------------------------------------------------------------------------------------------------
-- Privilegios de la aplicación (los roles que ya escriben en dipei.prorroga): leer; escribir, solo por las funciones
-- ---------------------------------------------------------------------------------------------------------------
REVOKE EXECUTE ON FUNCTION dipei.fn_negocio_cambiar_consulta(integer, integer, boolean, varchar), dipei.fn_respaldo_autorizar(integer, integer, varchar),
	dipei.fn_respaldo_retirar(integer, integer, varchar), dipei.fn_respaldo_descarga(integer, integer, varchar, varchar),
	dipei.fn_respaldo_fijar_dueno(varchar) FROM PUBLIC;
DO $$
DECLARE r record;
BEGIN
	FOR r IN SELECT DISTINCT grantee FROM information_schema.role_table_grants
	          WHERE table_schema = 'dipei' AND table_name = 'prorroga' AND privilege_type = 'INSERT' AND grantee NOT IN ('PUBLIC', current_user)
	            AND grantee NOT LIKE '%\_dueno' LOOP
		EXECUTE format('REVOKE ALL ON dipei.negocio_consulta_cambio, dipei.respaldo_autorizado, dipei.respaldo_descarga FROM %I', r.grantee);
		EXECUTE format('GRANT SELECT ON dipei.negocio_consulta_cambio, dipei.respaldo_autorizado, dipei.respaldo_descarga TO %I', r.grantee);
		EXECUTE format('REVOKE EXECUTE ON FUNCTION dipei.fn_respaldo_fijar_dueno(varchar) FROM %I', r.grantee);
		EXECUTE format('GRANT EXECUTE ON FUNCTION dipei.fn_usuario_administrador(integer), dipei.fn_regla_activa(varchar), dipei.fn_cierre_pide_aprobacion(), dipei.fn_cierre_reabierto(), dipei.fn_peticion_resuelve_admin(), dipei.fn_baja_solicitar(integer, integer, integer, varchar), dipei.fn_negocio_cambiar_consulta(integer, integer, boolean, varchar), dipei.fn_respaldo_autorizado(integer), dipei.fn_respaldo_dueno(integer), dipei.fn_respaldo_autorizar(integer, integer, varchar), dipei.fn_respaldo_retirar(integer, integer, varchar), dipei.fn_respaldo_descarga(integer, integer, varchar, varchar) TO %I', r.grantee);
	END LOOP;
END
$$;

COMMIT;
