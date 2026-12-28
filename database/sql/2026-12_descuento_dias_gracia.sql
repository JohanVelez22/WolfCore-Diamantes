-- WCD-FIN-019 · Descuento por días de gracia en una renovación (respuesta R-019 A del dueño, BUSINESS-RULES.md).
-- WCD-FIX-027 · Un descuento de lo que se paga por banco ya no sale de la caja en efectivo.
--
-- Un contrato que pasa su corte aunque sea un día debe el mes que empieza completo. Antes, en una renovación no había cómo dar un
-- descuento por esos días. Ahora el cajero lo pide con el motivo «días de gracia» y un administrador aprueba el valor y dice
-- cuántos días da desde el corte. La aprobación es de un contrato, sirve una sola vez, vence al terminar esos días y deja de servir
-- si cambia lo que debe. Solo vale para la renovación que deja el contrato al día.
--
-- La cuenta sigue el descuento de los retiros: la renovación, la factura y la caja quedan por el valor completo y el descuento
-- sale como egreso tipo 68. Anular la renovación anula ese egreso, y el egreso no se anula solo.
-- Si el cliente paga por banco, al banco entra lo que pagó de verdad: antes quedaba el valor completo en banco y el descuento
-- restaba del efectivo de la caja. Se corrige también en los retiros.
-- No cambia renovaciones, retiros ni cierres ya guardados.
--
-- Necesita 2026-11_diamante_medio_pago.sql (de CodeIgniter) y 2026-12_descuento_retiro.sql, en su versión con días de gracia.
-- Solo agrega objetos y se puede ejecutar varias veces. Se apaga con dipei.configuracion descuento_dias_gracia = 0.
-- Uso: psql -v ON_ERROR_STOP=1 -d <base> -f database/sql/2026-12_descuento_dias_gracia.sql
-- El archivo está en UTF-8; en Windows psql asume otra codificación y dañaría las tildes.
SET client_encoding TO 'UTF8';
BEGIN;

DO $$
BEGIN
	IF NOT EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = 'dipei' AND table_name = 'retiro_descuento' AND column_name = 'vence') THEN
		RAISE EXCEPTION 'Aplique primero la versión actual de 2026-12_descuento_retiro.sql.';
	END IF;
	IF NOT EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = 'dipei' AND table_name = 'caja' AND column_name = 'caja_valor_banco') THEN
		RAISE EXCEPTION 'Falta 2026-11_diamante_medio_pago.sql.';
	END IF;
END
$$;

CREATE TABLE IF NOT EXISTS dipei.prorroga_descuento (
	prorroga_descuento_id  serial PRIMARY KEY,
	fk_compra              integer NOT NULL REFERENCES dipei.compra (compra_id),
	valor                  numeric(16,2) NOT NULL CHECK (valor > 0),     -- descuento máximo aprobado
	debe                   numeric(16,2) NOT NULL,                       -- lo que debía el contrato al aprobarlo
	corte                  date NOT NULL,                                -- día en que empezó el último mes que debe
	dias_gracia            integer NOT NULL CHECK (dias_gracia > 0),     -- los que dio el administrador
	vence                  date NOT NULL,                                -- último día para pagar con el descuento
	fk_usuario_aprueba     integer NOT NULL REFERENCES dipei.usuario (usuario_id),
	fk_peticion            integer UNIQUE REFERENCES dipei.peticion (peticion_id),  -- vacío: lo dio un administrador
	aprobado               timestamptz NOT NULL DEFAULT now(),
	reemplazado            boolean NOT NULL DEFAULT false,               -- hay una aprobación más nueva: esta ya no sirve
	fk_prorroga            integer UNIQUE REFERENCES dipei.prorroga (prorroga_id),  -- vacío: todavía sin usar
	fk_movimiento          integer UNIQUE REFERENCES dipei.movimiento (movimiento_id),
	descontado             numeric(16,2),
	usado                  timestamptz
);
-- Una sola aprobación por usar para cada contrato
CREATE UNIQUE INDEX IF NOT EXISTS ux_prorroga_descuento_por_usar ON dipei.prorroga_descuento (fk_compra) WHERE fk_prorroga IS NULL AND NOT reemplazado;

INSERT INTO dipei.configuracion (clave, grupo, orden, nombre, descripcion, tipo, valor, valor_defecto)
VALUES ('descuento_dias_gracia', 'operaciones', 10, 'Descuento por días de gracia',
	'El cajero puede pedir un descuento por los días que el cliente se pasó del corte. Un administrador aprueba el valor y decide cuántos días da en cada caso.',
	'booleano', '1', '1')
ON CONFLICT (clave) DO UPDATE SET descripcion = EXCLUDED.descripcion;

-- Como los demás descuentos: la petición solo la resuelve un administrador activo, y no la suya.
DROP TRIGGER IF EXISTS tr_peticion_gracia_admin ON dipei.peticion;
CREATE TRIGGER tr_peticion_gracia_admin BEFORE UPDATE OF peticion_estado ON dipei.peticion
	FOR EACH ROW WHEN (OLD.peticion_tipo = 'descuento_gracia' AND OLD.peticion_estado IS DISTINCT FROM NEW.peticion_estado)
	EXECUTE FUNCTION dipei.fn_peticion_resuelve_admin();

-- Día en que empezó el último mes que debe el contrato a esa fecha; vacío si no debe o si está en su primer mes.
CREATE OR REPLACE FUNCTION dipei.fn_gracia_corte(comprax integer, fechax date)
 RETURNS date
 LANGUAGE sql
 STABLE
AS $function$
	SELECT (c.compra_fechaco + make_interval(months => l.meses - 1))::date
	  FROM dipei.compra c CROSS JOIN LATERAL dipei.fn_compra_liquidacion(c.compra_id, fechax) l
	 WHERE c.compra_id = comprax AND l.meses > 1 AND round(l.debe) > 0;
$function$;

-- Lo descontado no entró al banco. La parte en efectivo cubre el descuento primero; lo que falte se resta de lo de banco y, en un
-- pago mixto, vuelve a quedar por repartir en las filas siguientes (ver dipei.fn_caja_medio_pago).
CREATE OR REPLACE FUNCTION dipei.fn_caja_descuento_banco(cajax integer, descuentox numeric)
 RETURNS void
 LANGUAGE plpgsql
AS $function$
DECLARE
	k     dipei.caja;
	resta numeric;
BEGIN
	SELECT * INTO k FROM dipei.caja WHERE caja_id = cajax FOR UPDATE;
	resta = LEAST(COALESCE(k.caja_valor_banco, 0), GREATEST(0, COALESCE(descuentox, 0) - (k.caja_ingreso - COALESCE(k.caja_valor_banco, 0))));
	IF NOT FOUND OR resta <= 0 THEN
		RETURN;
	END IF;
	UPDATE dipei.caja SET caja_valor_banco = caja_valor_banco - resta, caja_medio = CASE WHEN caja_valor_banco - resta > 0 THEN 'MIXTO' ELSE 'EFECTIVO' END
		WHERE caja_id = cajax;
	IF current_setting('dipei.medio_pago', true) = 'MIXTO' THEN
		PERFORM set_config('dipei.pago_banco_restante', (COALESCE(NULLIF(current_setting('dipei.pago_banco_restante', true), '')::numeric, 0) + resta)::text, true);
	END IF;
END;
$function$;

-- Descuenta de la renovación que se acaba de guardar, en la misma transacción. Devuelve el egreso.
CREATE OR REPLACE FUNCTION dipei.fn_prorroga_descontar(comprax integer, usuariox integer, descuentox numeric)
 RETURNS integer
 LANGUAGE plpgsql
AS $function$
DECLARE
	p       dipei.prorroga;
	c       dipei.compra;
	a       dipei.prorroga_descuento;
	l       record;
	antes   numeric;
	egreso  integer;
	pesos   text = 'FM999,999,999,999';
BEGIN
	SELECT * INTO c FROM dipei.compra WHERE compra_id = comprax FOR UPDATE;
	SELECT * INTO p FROM dipei.prorroga WHERE fk_compra = comprax AND prorroga_activa ORDER BY prorroga_id DESC LIMIT 1;
	-- Solo la renovación de esta misma transacción: nunca una anterior
	IF p.prorroga_id IS NULL OR p.prorroga_fecha_creacion <> now() OR EXISTS (SELECT 1 FROM dipei.prorroga_descuento WHERE fk_prorroga = p.prorroga_id) THEN
		RAISE EXCEPTION 'DL: No hay una renovación nueva del contrato % para descontar.', c.compra_compra USING ERRCODE = 'P0001';
	END IF;
	SELECT * INTO a FROM dipei.prorroga_descuento WHERE fk_compra = comprax AND fk_prorroga IS NULL AND NOT reemplazado FOR UPDATE;
	IF NOT FOUND THEN
		RAISE EXCEPTION 'DL: El descuento por días de gracia del contrato % lo debe aprobar un administrador.', c.compra_compra USING ERRCODE = 'P0001';
	END IF;
	IF p.prorroga_fecha > a.vence THEN
		RAISE EXCEPTION 'DL: El descuento por días de gracia del contrato % servía hasta el %. Pida la aprobación de nuevo.', c.compra_compra, to_char(a.vence, 'DD/MM/YYYY') USING ERRCODE = 'P0001';
	END IF;
	SELECT * INTO l FROM dipei.fn_compra_liquidacion(comprax, p.prorroga_fecha);
	antes = l.meses * l.valor_mes - (l.pagado - p.prorroga_valor);
	IF abs(antes - a.debe) > 1 THEN
		RAISE EXCEPTION 'DL: Lo que debe el contrato % cambió desde que se aprobó el descuento (era $ % y ahora es $ %). Pida la aprobación de nuevo.', c.compra_compra,
			replace(to_char(a.debe, pesos), ',', '.'), replace(to_char(antes, pesos), ',', '.') USING ERRCODE = 'P0001';
	END IF;
	IF round(l.debe) > 1 THEN
		RAISE EXCEPTION 'DL: El descuento por días de gracia es para dejar al día el contrato %. Elija todos los meses que debe.', c.compra_compra USING ERRCODE = 'P0001';
	END IF;
	IF descuentox IS NULL OR descuentox <= 0 OR descuentox > a.valor OR descuentox > p.prorroga_valor THEN
		RAISE EXCEPTION 'DL: El administrador aprobó un descuento de $ % para el contrato %, no de $ %.', replace(to_char(a.valor, pesos), ',', '.'), c.compra_compra,
			replace(to_char(descuentox, pesos), ',', '.') USING ERRCODE = 'P0001';
	END IF;
	egreso = dipei.fn_movimiento_nuevo(p.fk_nego, 3, usuariox, c.fk_persona, 68, descuentox, 'DTO.DIAS DE GRACIA CTO. ' || c.compra_compra, p.prorroga_fecha,
		NULL, 'DTO.DIAS DE GRACIA CTO. ' || c.compra_compra, comprax);
	PERFORM dipei.fn_caja_descuento_banco(p.fk_caja, descuentox);
	UPDATE dipei.prorroga_descuento SET fk_prorroga = p.prorroga_id, fk_movimiento = egreso, descontado = descuentox, usado = now() WHERE prorroga_descuento_id = a.prorroga_descuento_id;
	RETURN egreso;
END;
$function$;

-- Al anular la renovación se anula su descuento, por cualquiera de las dos funciones que la anulan.
CREATE OR REPLACE FUNCTION dipei.fn_prorroga_descuento_anular()
 RETURNS trigger
 LANGUAGE plpgsql
AS $function$
BEGIN
	UPDATE dipei.caja SET caja_activa = false WHERE caja_activa AND caja_id IN
		(SELECT m.fk_caja FROM dipei.movimiento m JOIN dipei.prorroga_descuento d ON d.fk_movimiento = m.movimiento_id WHERE d.fk_prorroga = NEW.prorroga_id);
	UPDATE dipei.movimiento SET movimiento_activo = false WHERE movimiento_activo AND movimiento_id IN
		(SELECT fk_movimiento FROM dipei.prorroga_descuento WHERE fk_prorroga = NEW.prorroga_id);
	RETURN NULL;
END;
$function$;
DROP TRIGGER IF EXISTS tr_prorroga_descuento_anular ON dipei.prorroga;
CREATE TRIGGER tr_prorroga_descuento_anular AFTER UPDATE OF prorroga_activa ON dipei.prorroga
	FOR EACH ROW WHEN (OLD.prorroga_activa AND NOT NEW.prorroga_activa) EXECUTE FUNCTION dipei.fn_prorroga_descuento_anular();

CREATE OR REPLACE FUNCTION dipei.fn_movimiento_descuento_cuidar()
 RETURNS trigger
 LANGUAGE plpgsql
AS $function$
BEGIN
	IF EXISTS (SELECT 1 FROM dipei.prorroga_descuento d JOIN dipei.prorroga p ON p.prorroga_id = d.fk_prorroga WHERE d.fk_movimiento = NEW.movimiento_id AND p.prorroga_activa) THEN
		RAISE EXCEPTION 'DL: Este egreso es el descuento por días de gracia de una renovación. Anule la renovación y se anula con ella.' USING ERRCODE = 'P0001';
	END IF;
	RETURN NEW;
END;
$function$;
DROP TRIGGER IF EXISTS tr_movimiento_descuento_cuidar ON dipei.movimiento;
CREATE TRIGGER tr_movimiento_descuento_cuidar BEFORE UPDATE OF movimiento_activo ON dipei.movimiento
	FOR EACH ROW WHEN (OLD.fk_movimiento_tipo = 68 AND OLD.movimiento_activo AND NOT NEW.movimiento_activo) EXECUTE FUNCTION dipei.fn_movimiento_descuento_cuidar();

DO $parche$
DECLARE
	def    text = replace(pg_get_functiondef((SELECT oid FROM pg_proc WHERE proname = 'fn_retiro_nuevo' AND pronamespace = 'dipei'::regnamespace)), E'\r\n', E'\n');
	ancla  text = '\t\t\t\tUPDATE dipei.retiro SET fk_movimiento= movimientoId WHERE retiro_id= retiroId;\n';
BEGIN
	IF position('fn_caja_descuento_banco' IN def) > 0 THEN
		RETURN;
	END IF;
	IF (SELECT count(*) FROM regexp_matches(def, ancla, 'g')) <> 1 THEN
		RAISE EXCEPTION 'dipei.fn_retiro_nuevo no es la versión esperada (2026-11_integridad_dinero.sql). No se aplicó nada.';
	END IF;
	EXECUTE regexp_replace(def, ancla, $sql$\&				--WCD-FIX-027: lo descontado no entró al banco
				PERFORM dipei.fn_caja_descuento_banco(cajaId, descuento);
$sql$);
END
$parche$;

-- Mismos permisos que ya tiene la aplicación sobre las prórrogas (sin DELETE)
DO $$
DECLARE r record;
BEGIN
	FOR r IN SELECT DISTINCT grantee FROM information_schema.role_table_grants
	          WHERE table_schema = 'dipei' AND table_name = 'prorroga' AND privilege_type = 'INSERT' AND grantee NOT IN ('PUBLIC', current_user) LOOP
		EXECUTE format('GRANT SELECT, INSERT, UPDATE ON dipei.prorroga_descuento TO %I', r.grantee);
		EXECUTE format('GRANT USAGE, SELECT ON SEQUENCE dipei.prorroga_descuento_prorroga_descuento_id_seq TO %I', r.grantee);
		EXECUTE format('GRANT EXECUTE ON FUNCTION dipei.fn_gracia_corte(integer, date), dipei.fn_caja_descuento_banco(integer, numeric), dipei.fn_prorroga_descontar(integer, integer, numeric),
			dipei.fn_prorroga_descuento_anular(), dipei.fn_movimiento_descuento_cuidar() TO %I', r.grantee);
	END LOOP;
END
$$;

COMMIT;
