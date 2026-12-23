-- WCD-FIN-008 · Prórrogas pagadas en otra sede (respuesta Q-03 B del dueño: la plata queda donde se pagó y se cuadra
-- con un ingreso y un egreso entre las cajas).
--
-- Ejemplo: un cliente de DTE1 paga $100.000 de prórroga en DTE4.
--   Al pagar      DTE1: prórroga +100.000 (con su factura) y egreso 130 −100.000 → la caja de DTE1 no cambia.
--                 DTE4: ingreso 128 +100.000 con el medio de pago real → la plata está en DTE4, pero es de DTE1.
--   Al confirmar  DTE4: egreso 127 −100.000. DTE1: ingreso 129 +100.000. Ya nadie debe.
-- Los cuatro conceptos (127 a 130) ya existían; aquí se registran solos y quedan amarrados en dipei.prorroga_sede.
--
-- Solo agrega objetos. Se puede ejecutar varias veces. Se apaga con dipei.configuracion prorroga_entre_sedes = 0.
-- Uso: psql -v ON_ERROR_STOP=1 -d <base> -f database/sql/2026-12_prorrogas_entre_sedes.sql
-- El archivo está en UTF-8; en Windows psql asume otra codificación y dañaría las tildes.
SET client_encoding TO 'UTF8';
BEGIN;

CREATE TABLE IF NOT EXISTS dipei.prorroga_sede (
	prorroga_sede_id      serial PRIMARY KEY,
	fk_prorroga           integer NOT NULL UNIQUE REFERENCES dipei.prorroga (prorroga_id),
	fk_compra             integer NOT NULL REFERENCES dipei.compra (compra_id),
	fk_negocio_dueno      integer NOT NULL REFERENCES dipei.negocio (negocio_id),   -- sede del contrato
	fk_negocio_recibe     integer NOT NULL REFERENCES dipei.negocio (negocio_id),   -- sede que tiene la plata
	valor                 numeric(16,2) NOT NULL CHECK (valor > 0),
	estado                varchar(10) NOT NULL DEFAULT 'PENDIENTE' CHECK (estado IN ('PENDIENTE', 'ENTREGADA', 'ANULADA')),
	grupo                 uuid NOT NULL,
	fecha_pago            date NOT NULL,
	fk_usuario_pago       integer NOT NULL REFERENCES dipei.usuario (usuario_id),
	creado                timestamptz NOT NULL DEFAULT now(),
	fk_movimiento_recibe  integer NOT NULL REFERENCES dipei.movimiento (movimiento_id),  -- 128, ingreso en la que recibe
	fk_movimiento_dueno   integer NOT NULL REFERENCES dipei.movimiento (movimiento_id),  -- 130, egreso en la dueña
	fecha_entrega         date,
	fk_usuario_entrega    integer REFERENCES dipei.usuario (usuario_id),
	entregado             timestamptz,
	fk_movimiento_entrega integer REFERENCES dipei.movimiento (movimiento_id),           -- 127, egreso en la que recibe
	fk_movimiento_llegada integer REFERENCES dipei.movimiento (movimiento_id),           -- 129, ingreso en la dueña
	CONSTRAINT prorroga_sede_distintas CHECK (fk_negocio_dueno <> fk_negocio_recibe),
	CONSTRAINT prorroga_sede_entrega CHECK (estado <> 'ENTREGADA' OR (fk_movimiento_entrega IS NOT NULL AND fk_movimiento_llegada IS NOT NULL
		AND fecha_entrega IS NOT NULL AND fk_usuario_entrega IS NOT NULL))
);
CREATE INDEX IF NOT EXISTS ix_prorroga_sede_dueno ON dipei.prorroga_sede (fk_negocio_dueno, estado);
CREATE INDEX IF NOT EXISTS ix_prorroga_sede_recibe ON dipei.prorroga_sede (fk_negocio_recibe, estado);
COMMENT ON TABLE dipei.prorroga_sede IS 'Prórrogas pagadas en una sede distinta a la del contrato y su entrega (WCD-FIN-008).';

INSERT INTO dipei.configuracion (clave, grupo, orden, nombre, descripcion, tipo, valor, valor_defecto)
VALUES ('prorroga_entre_sedes', 'operaciones', 7, 'Cuentas por prórrogas entre sedes',
	'La plata de una prórroga de otra sede entra a la caja donde se pagó y queda pendiente hasta que la sede dueña confirme que la recibió.',
	'booleano', '1', '1')
ON CONFLICT (clave) DO NOTHING;

-- ------------------------------------------------------------------ 0. turnos de las dos sedes
-- Se llama antes de la primera fn_prorroga_nueva: los turnos de consecutivos se toman siempre en el mismo orden, así un
-- cobro de A para B y otro de B para A al mismo tiempo se esperan en vez de bloquearse entre sí.
CREATE OR REPLACE FUNCTION dipei.fn_sedes_esperar(a integer, b integer)
 RETURNS void
 LANGUAGE plpgsql
AS $function$
BEGIN
	PERFORM dipei.fn_consecutivo_esperar(LEAST(a, b));
	PERFORM dipei.fn_consecutivo_esperar(GREATEST(a, b));
END;
$function$;

-- ------------------------------------------------------------------ 1. registrar (después de fn_prorroga_nueva)
CREATE OR REPLACE FUNCTION dipei.fn_prorroga_sede_nueva(prorrogaid integer, recibe integer, usuario integer)
 RETURNS integer
 LANGUAGE plpgsql
AS $function$
DECLARE
	p      dipei.prorroga;
	cx     dipei.compra;
	uuidx  uuid := gen_random_uuid();
	tico   integer;
	texto  varchar(200);
	ing    integer;
	egr    integer;
	id     integer;
BEGIN
	SELECT * INTO p FROM dipei.prorroga WHERE prorroga_id = prorrogaid AND prorroga_activa FOR UPDATE;
	IF NOT FOUND THEN
		RAISE EXCEPTION 'DL: La renovación no existe o está anulada.' USING ERRCODE = 'P0001';
	END IF;
	IF p.fk_nego = recibe THEN
		RAISE EXCEPTION 'DL: La renovación es de esta misma sede: no hay nada que cuadrar.' USING ERRCODE = 'P0001';
	END IF;
	PERFORM dipei.fn_sedes_esperar(p.fk_nego, recibe);
	SELECT * INTO cx FROM dipei.compra WHERE compra_id = p.fk_compra;
	tico = CASE WHEN cx.fk_tipo_compra = 1 THEN 1 ELSE 3 END;
	texto = 'PRORROGA CONTRATO ' || cx.compra_compra || ' DE ' || dipei.fn_sede_nombre(p.fk_nego) || ', PAGADA EN ' || dipei.fn_sede_nombre(recibe);
	egr = dipei.fn_movimiento_nuevo(p.fk_nego, tico, usuario, cx.fk_persona, 130, p.prorroga_valor, texto, p.prorroga_fecha, NULL, NULL, p.fk_compra, recibe, uuidx);
	ing = dipei.fn_movimiento_nuevo(recibe, tico, usuario, cx.fk_persona, 128, p.prorroga_valor, texto, p.prorroga_fecha, NULL, NULL, p.fk_compra, p.fk_nego, uuidx);
	INSERT INTO dipei.prorroga_sede (fk_prorroga, fk_compra, fk_negocio_dueno, fk_negocio_recibe, valor, grupo, fecha_pago, fk_usuario_pago,
		fk_movimiento_recibe, fk_movimiento_dueno)
	VALUES (prorrogaid, p.fk_compra, p.fk_nego, recibe, p.prorroga_valor, uuidx, p.prorroga_fecha, usuario, ing, egr)
	RETURNING prorroga_sede_id INTO id;
	RETURN id;
END;
$function$;

-- Nombre de la sede para los textos, con su código como en el selector de negocio (D04 ...)
CREATE OR REPLACE FUNCTION dipei.fn_sede_nombre(sede integer)
 RETURNS varchar
 LANGUAGE sql
 STABLE
AS $function$
	SELECT left(upper(btrim(concat_ws(' ', NULLIF(btrim(n.negocio_globus), ''), COALESCE(NULLIF(btrim(n.negocio_nombre_alias), ''), 'SEDE ' || n.negocio_id)))), 45)::varchar
	  FROM dipei.negocio n WHERE n.negocio_id = sede;
$function$;

-- ------------------------------------------------------------------ 2. confirmar que la plata llegó (lo hace la sede dueña)
CREATE OR REPLACE FUNCTION dipei.fn_prorroga_sede_confirmar(ids integer[], dueno integer, usuario integer, fecha date)
 RETURNS numeric
 LANGUAGE plpgsql
AS $function$
DECLARE
	s      dipei.prorroga_sede;
	n      integer := 0;
	total  numeric := 0;
	sede   integer;
	cx     dipei.compra;
	tico   integer;
	texto  varchar(200);
	ing    integer;
	egr    integer;
BEGIN
	IF fecha IS NULL OR COALESCE(array_length(ids, 1), 0) = 0 THEN
		RAISE EXCEPTION 'DL: Marque al menos una prórroga para confirmar.' USING ERRCODE = 'P0001';
	END IF;
	FOR sede IN SELECT DISTINCT x FROM (SELECT dueno AS x UNION SELECT fk_negocio_recibe FROM dipei.prorroga_sede WHERE prorroga_sede_id = ANY (ids)) q ORDER BY x LOOP
		PERFORM dipei.fn_consecutivo_esperar(sede);
	END LOOP;
	FOR s IN SELECT * FROM dipei.prorroga_sede WHERE prorroga_sede_id = ANY (ids) ORDER BY prorroga_sede_id FOR UPDATE LOOP
		IF s.fk_negocio_dueno <> dueno THEN
			RAISE EXCEPTION 'DL: Solo la sede del contrato confirma que recibió la plata.' USING ERRCODE = 'P0001';
		END IF;
		IF s.estado <> 'PENDIENTE' THEN
			RAISE EXCEPTION 'DL: Una de las prórrogas ya estaba %. Actualice la pantalla.', lower(s.estado) USING ERRCODE = 'P0001';
		END IF;
		IF fecha < s.fecha_pago THEN
			RAISE EXCEPTION 'DL: La entrega no puede ser anterior al pago (%).', to_char(s.fecha_pago, 'DD/MM/YYYY') USING ERRCODE = 'P0001';
		END IF;
		SELECT * INTO cx FROM dipei.compra WHERE compra_id = s.fk_compra;
		tico = CASE WHEN cx.fk_tipo_compra = 1 THEN 1 ELSE 3 END;
		texto = 'ENTREGA PRORROGA CONTRATO ' || cx.compra_compra || ': ' || dipei.fn_sede_nombre(s.fk_negocio_recibe) || ' A ' || dipei.fn_sede_nombre(dueno);
		egr = dipei.fn_movimiento_nuevo(s.fk_negocio_recibe, tico, usuario, cx.fk_persona, 127, s.valor, texto, fecha, NULL, NULL, s.fk_compra, dueno, s.grupo);
		ing = dipei.fn_movimiento_nuevo(dueno, tico, usuario, cx.fk_persona, 129, s.valor, texto, fecha, NULL, NULL, s.fk_compra, s.fk_negocio_recibe, s.grupo);
		UPDATE dipei.prorroga_sede SET estado = 'ENTREGADA', fecha_entrega = fecha, fk_usuario_entrega = usuario, entregado = now(),
			fk_movimiento_entrega = egr, fk_movimiento_llegada = ing
		 WHERE prorroga_sede_id = s.prorroga_sede_id;
		n = n + 1;
		total = total + s.valor;
	END LOOP;
	IF n <> (SELECT count(DISTINCT x) FROM unnest(ids) x) THEN
		RAISE EXCEPTION 'DL: Una de las prórrogas marcadas no existe. Actualice la pantalla.' USING ERRCODE = 'P0001';
	END IF;
	RETURN total;
END;
$function$;

-- ------------------------------------------------------------------ 3. deshacer una confirmación hecha por error
CREATE OR REPLACE FUNCTION dipei.fn_prorroga_sede_deshacer(id integer, dueno integer, usuario integer, motivo character varying)
 RETURNS numeric
 LANGUAGE plpgsql
AS $function$
DECLARE s dipei.prorroga_sede;
BEGIN
	SELECT * INTO s FROM dipei.prorroga_sede WHERE prorroga_sede_id = id AND fk_negocio_dueno = dueno FOR UPDATE;
	IF NOT FOUND OR s.estado <> 'ENTREGADA' THEN
		RAISE EXCEPTION 'DL: Esa entrega no está confirmada en esta sede. Actualice la pantalla.' USING ERRCODE = 'P0001';
	END IF;
	IF COALESCE(btrim(motivo), '') = '' THEN
		RAISE EXCEPTION 'DL: Escriba el motivo.' USING ERRCODE = 'P0001';
	END IF;
	IF NOT (SELECT prorroga_activa FROM dipei.prorroga WHERE prorroga_id = s.fk_prorroga) THEN
		RAISE EXCEPTION 'DL: La prórroga fue anulada después de la entrega: no se puede deshacer la confirmación.' USING ERRCODE = 'P0001';
	END IF;
	PERFORM set_config('dipei.prorroga_sede', 'on', true);
	PERFORM dipei.fn_movimiento_inactivar(s.fk_movimiento_entrega, usuario, s.fk_negocio_recibe, left(motivo, 200)::varchar);
	PERFORM dipei.fn_movimiento_inactivar(s.fk_movimiento_llegada, usuario, dueno, left(motivo, 200)::varchar);
	PERFORM set_config('dipei.prorroga_sede', '', true);
	UPDATE dipei.prorroga_sede SET estado = 'PENDIENTE', fecha_entrega = NULL, fk_usuario_entrega = NULL, entregado = NULL,
		fk_movimiento_entrega = NULL, fk_movimiento_llegada = NULL
	 WHERE prorroga_sede_id = id;
	RETURN s.valor;
END;
$function$;

-- ------------------------------------------------------------------ 4. protección (vale para Laravel y CodeIgniter)
-- Al anular la prórroga (Anular): si la plata no se ha entregado, se anulan también los dos movimientos y la devuelve la
-- sede que la recibió. Si ya se entregó, la plata está en la sede dueña y basta con anular la prórroga: la devuelve ella.
CREATE OR REPLACE FUNCTION dipei.fn_prorroga_sede_al_anular()
 RETURNS trigger
 LANGUAGE plpgsql
AS $function$
DECLARE
	s       dipei.prorroga_sede;
	usuario integer;
BEGIN
	SELECT * INTO s FROM dipei.prorroga_sede WHERE fk_prorroga = NEW.prorroga_id FOR UPDATE;
	IF NOT FOUND OR s.estado <> 'PENDIENTE' THEN
		RETURN NULL;
	END IF;
	usuario = CASE WHEN current_setting('diamond.usuario_id', true) ~ '^[0-9]{1,9}$' THEN current_setting('diamond.usuario_id', true)::integer ELSE s.fk_usuario_pago END;
	PERFORM set_config('dipei.prorroga_sede', 'on', true);
	PERFORM dipei.fn_movimiento_inactivar(s.fk_movimiento_recibe, usuario, s.fk_negocio_recibe, 'SE ANULO LA PRORROGA'::varchar);
	PERFORM dipei.fn_movimiento_inactivar(s.fk_movimiento_dueno, usuario, s.fk_negocio_dueno, 'SE ANULO LA PRORROGA'::varchar);
	PERFORM set_config('dipei.prorroga_sede', '', true);
	UPDATE dipei.prorroga_sede SET estado = 'ANULADA' WHERE prorroga_sede_id = s.prorroga_sede_id;
	RETURN NULL;
END;
$function$;
DROP TRIGGER IF EXISTS tr_prorroga_sede_anular ON dipei.prorroga;
CREATE TRIGGER tr_prorroga_sede_anular AFTER UPDATE ON dipei.prorroga FOR EACH ROW
	WHEN (OLD.prorroga_activa AND NOT NEW.prorroga_activa) EXECUTE FUNCTION dipei.fn_prorroga_sede_al_anular();

-- Los movimientos amarrados no se anulan ni se modifican sueltos: descuadrarían las dos cajas
CREATE OR REPLACE FUNCTION dipei.fn_prorroga_sede_proteger()
 RETURNS trigger
 LANGUAGE plpgsql
AS $function$
BEGIN
	IF COALESCE(current_setting('dipei.prorroga_sede', true), '') <> 'on'
	   AND EXISTS (SELECT 1 FROM dipei.prorroga_sede s WHERE s.grupo = OLD.movimiento_grupo_id AND s.estado <> 'ANULADA'
	                AND OLD.movimiento_id IN (s.fk_movimiento_recibe, s.fk_movimiento_dueno, s.fk_movimiento_entrega, s.fk_movimiento_llegada)) THEN
		RAISE EXCEPTION 'DL: Este movimiento es de una prórroga entre sedes. Se maneja en Cuentas entre sedes o anulando la renovación.' USING ERRCODE = 'P0001';
	END IF;
	RETURN NEW;
END;
$function$;
CREATE INDEX IF NOT EXISTS ix_prorroga_sede_grupo ON dipei.prorroga_sede (grupo);
DROP TRIGGER IF EXISTS tr_prorroga_sede_movimiento ON dipei.movimiento;
CREATE TRIGGER tr_prorroga_sede_movimiento BEFORE UPDATE ON dipei.movimiento FOR EACH ROW
	WHEN (OLD.movimiento_grupo_id IS NOT NULL AND (OLD.movimiento_activo, OLD.movimiento_valor, OLD.movimiento_fecha, OLD.fk_movimiento_tipo, OLD.fk_negocio)
		IS DISTINCT FROM (NEW.movimiento_activo, NEW.movimiento_valor, NEW.movimiento_fecha, NEW.fk_movimiento_tipo, NEW.fk_negocio))
	EXECUTE FUNCTION dipei.fn_prorroga_sede_proteger();

DROP TRIGGER IF EXISTS tr_auditoria_insert ON dipei.prorroga_sede;
DROP TRIGGER IF EXISTS tr_auditoria_update ON dipei.prorroga_sede;
DROP TRIGGER IF EXISTS tr_auditoria_delete ON dipei.prorroga_sede;
CREATE TRIGGER tr_auditoria_insert AFTER INSERT ON dipei.prorroga_sede FOR EACH ROW EXECUTE FUNCTION dipei.fn_auditoria('prorroga_sede_id', '', 'fk_compra,fk_prorroga,valor,fk_negocio_dueno,fk_negocio_recibe');
CREATE TRIGGER tr_auditoria_update AFTER UPDATE ON dipei.prorroga_sede FOR EACH ROW EXECUTE FUNCTION dipei.fn_auditoria('prorroga_sede_id', '', 'fk_compra,fk_prorroga,valor,fk_negocio_dueno,fk_negocio_recibe');
CREATE TRIGGER tr_auditoria_delete AFTER DELETE ON dipei.prorroga_sede FOR EACH ROW EXECUTE FUNCTION dipei.fn_auditoria('prorroga_sede_id', '', 'fk_compra,fk_prorroga,valor,fk_negocio_dueno,fk_negocio_recibe');

-- ------------------------------------------------------------------ 5. menú y permisos
-- 150 ver las cuentas entre sedes; 151 confirmar que la plata llegó. Los reciben los perfiles que hoy renuevan (9).
INSERT INTO dipei.menu (menu_id, menu_id_padre, menu_orden, menu_nombre, menu_referencia, menu_icono, menu_estado, menu_nivel, menu_nombre_largo, menu_link)
VALUES
	(150, 25, 6, 'Cuentas entre sedes', 'cuentas_sedes', 'fa fa-people-arrows', true, 2, 'Prórrogas pagadas en otra sede', true),
	(151, 25, 7, 'Confirmar entrega', 'cuentas_sedes_confirmar', 'fa fa-check', false, 2, 'Confirmar plata recibida de otra sede', false)
ON CONFLICT (menu_id) DO NOTHING;
SELECT setval('dipei.menu_id_seq', GREATEST((SELECT max(menu_id) FROM dipei.menu), (SELECT last_value FROM dipei.menu_id_seq)));

CREATE OR REPLACE FUNCTION pg_temp.dar_permiso(perfiles integer[], pos integer) RETURNS void LANGUAGE sql AS $f$
	UPDATE dipei.perfil
	   SET perfil_control = overlay(rpad(perfil_control, GREATEST(length(perfil_control), pos), '0') PLACING '1' FROM pos FOR 1)
	 WHERE perfil_id = ANY (perfiles)
	   AND substr(rpad(perfil_control, pos, '0'), pos, 1) <> '1';
$f$;
SELECT pg_temp.dar_permiso(ARRAY(SELECT perfil_id FROM dipei.perfil WHERE substr(perfil_control, 9, 1) = '1'), p) FROM unnest(ARRAY[25, 150, 151]) p; -- 25 = menú padre

DO $$
DECLARE r record;
BEGIN
	FOR r IN SELECT DISTINCT grantee FROM information_schema.role_table_grants
	          WHERE table_schema = 'dipei' AND table_name = 'prorroga' AND privilege_type = 'INSERT' AND grantee NOT IN ('PUBLIC', current_user) LOOP
		EXECUTE format('GRANT SELECT, INSERT, UPDATE ON dipei.prorroga_sede TO %I', r.grantee);
		EXECUTE format('GRANT USAGE, SELECT, UPDATE ON SEQUENCE dipei.prorroga_sede_prorroga_sede_id_seq TO %I', r.grantee);
		EXECUTE format('GRANT EXECUTE ON FUNCTION dipei.fn_sede_nombre(integer), dipei.fn_sedes_esperar(integer, integer), dipei.fn_prorroga_sede_nueva(integer, integer, integer), dipei.fn_prorroga_sede_confirmar(integer[], integer, integer, date), dipei.fn_prorroga_sede_deshacer(integer, integer, integer, varchar) TO %I', r.grantee);
	END LOOP;
END
$$;

COMMIT;
