-- WCD-FIN-014 · Todo descuento en un retiro lo aprueba un administrador (respuesta R-007 B del dueño, BUSINESS-RULES.md).
--
-- Antes: dipei.fn_retiro_nuevo aceptaba de cualquier usuario un descuento entre 0 y el sobrecosto.
-- Ahora: el cajero lo pide con motivo por Peticiones y el retiro con descuento solo se guarda si un administrador lo
-- aprobó. La aprobación es de un contrato, sirve una sola vez, no se puede pasar de su valor y deja de servir si cambia
-- el sobrecosto. Si el retiro lo hace un administrador, él mismo lo está aprobando y queda anotado a su nombre.
-- La base lo exige: vale igual para CodeIgniter y Laravel. Un retiro sin descuento no cambia.
-- WCD-FIN-019 · Si el motivo es «días de gracia», el administrador dice cuántos días da y la aprobación vence (R-019).
--
-- Necesita 2026-12_peticiones.sql y 2026-12_reglas_caja_bajas_permisos.sql, en ese orden. Solo agrega objetos y se puede ejecutar varias veces.
-- Se apaga con dipei.configuracion descuento_retiro_aprobado = 0.
-- Uso: psql -v ON_ERROR_STOP=1 -d <base> -f database/sql/2026-12_descuento_retiro.sql
-- El archivo está en UTF-8; en Windows psql asume otra codificación y dañaría las tildes.
SET client_encoding TO 'UTF8';
BEGIN;

DO $$
BEGIN
	IF to_regclass('dipei.peticion') IS NULL OR to_regprocedure('dipei.fn_peticion_resuelve_admin()') IS NULL THEN
		RAISE EXCEPTION 'Aplique primero 2026-12_peticiones.sql y 2026-12_reglas_caja_bajas_permisos.sql.';
	END IF;
END
$$;

CREATE TABLE IF NOT EXISTS dipei.retiro_descuento (
	retiro_descuento_id  serial PRIMARY KEY,
	fk_compra            integer NOT NULL REFERENCES dipei.compra (compra_id),
	valor                numeric(16,2) NOT NULL CHECK (valor > 0),     -- descuento máximo aprobado
	sobrecosto           numeric(16,2) NOT NULL,                       -- lo que debía el contrato al aprobarlo
	fk_usuario_aprueba   integer NOT NULL REFERENCES dipei.usuario (usuario_id),
	fk_peticion          integer UNIQUE REFERENCES dipei.peticion (peticion_id),  -- vacío: lo hizo un administrador
	aprobado             timestamptz NOT NULL DEFAULT now(),
	fk_retiro            integer UNIQUE REFERENCES dipei.retiro (retiro_id),      -- vacío: todavía sin usar
	descontado           numeric(16,2),
	usado                timestamptz
);
ALTER TABLE dipei.retiro_descuento ADD COLUMN IF NOT EXISTS dias_gracia integer CHECK (dias_gracia > 0);  -- los que dio el administrador
ALTER TABLE dipei.retiro_descuento ADD COLUMN IF NOT EXISTS vence date;                                 -- último día para retirar con el descuento
CREATE INDEX IF NOT EXISTS ix_retiro_descuento_compra ON dipei.retiro_descuento (fk_compra) WHERE fk_retiro IS NULL;

INSERT INTO dipei.configuracion (clave, grupo, orden, nombre, descripcion, tipo, valor, valor_defecto)
VALUES ('descuento_retiro_aprobado', 'operaciones', 10, 'Descuento en retiros con aprobación',
	'Un retiro con descuento solo se guarda si un administrador lo aprobó. El cajero lo pide con el motivo por Peticiones.',
	'booleano', '1', '1')
ON CONFLICT (clave) DO UPDATE SET descripcion = EXCLUDED.descripcion;

-- Como las diferencias de caja y las bajas: la petición solo la resuelve un administrador activo, y no la suya.
DROP TRIGGER IF EXISTS tr_peticion_descuento_admin ON dipei.peticion;
CREATE TRIGGER tr_peticion_descuento_admin BEFORE UPDATE OF peticion_estado ON dipei.peticion
	FOR EACH ROW WHEN (OLD.peticion_tipo = 'descuento_retiro' AND OLD.peticion_estado IS DISTINCT FROM NEW.peticion_estado)
	EXECUTE FUNCTION dipei.fn_peticion_resuelve_admin();

-- La llama fn_retiro_nuevo dentro de la misma transacción: comprueba la aprobación y la gasta, o rechaza el retiro.
CREATE OR REPLACE FUNCTION dipei.fn_retiro_descuento_usar(retirox integer, comprax integer, usuariox integer, descuentox numeric, sobrecostox numeric)
 RETURNS void
 LANGUAGE plpgsql
AS $function$
DECLARE
	a      dipei.retiro_descuento;
	numero integer = (SELECT compra_compra FROM dipei.compra WHERE compra_id = comprax);
	fecha  date = (SELECT retiro_fecha FROM dipei.retiro WHERE retiro_id = retirox);
BEGIN
	IF COALESCE((SELECT valor FROM dipei.configuracion WHERE clave = 'descuento_retiro_aprobado'), '0') <> '1' THEN
		RETURN;
	END IF;
	SELECT * INTO a FROM dipei.retiro_descuento WHERE fk_compra = comprax AND fk_retiro IS NULL ORDER BY retiro_descuento_id DESC LIMIT 1 FOR UPDATE;
	IF FOUND AND abs(a.sobrecosto - sobrecostox) <= 1 AND descuentox <= a.valor AND (a.vence IS NULL OR fecha <= a.vence) THEN
		UPDATE dipei.retiro_descuento SET fk_retiro = retirox, descontado = descuentox, usado = now() WHERE retiro_descuento_id = a.retiro_descuento_id;
	ELSIF EXISTS (SELECT 1 FROM dipei.usuario WHERE usuario_id = usuariox AND usuario_admin AND usuario_estado) THEN
		INSERT INTO dipei.retiro_descuento (fk_compra, valor, sobrecosto, fk_usuario_aprueba, fk_retiro, descontado, usado)
		VALUES (comprax, descuentox, sobrecostox, usuariox, retirox, descuentox, now());
	ELSIF a.retiro_descuento_id IS NULL THEN
		RAISE EXCEPTION 'DL: El descuento del contrato % lo debe aprobar un administrador. Pídalo con el motivo y retire cuando esté aprobado.', numero USING ERRCODE = 'P0001';
	ELSIF abs(a.sobrecosto - sobrecostox) > 1 THEN
		RAISE EXCEPTION 'DL: El sobrecosto del contrato % cambió desde que se aprobó el descuento (era % y ahora es %). Pida la aprobación de nuevo.',
			numero, round(a.sobrecosto), round(sobrecostox) USING ERRCODE = 'P0001';
	ELSIF fecha > a.vence THEN
		RAISE EXCEPTION 'DL: El descuento por días de gracia del contrato % servía hasta el %. Pida la aprobación de nuevo.', numero, to_char(a.vence, 'DD/MM/YYYY') USING ERRCODE = 'P0001';
	ELSE
		RAISE EXCEPTION 'DL: El administrador aprobó un descuento de % para el contrato %, no de %.', round(a.valor), numero, round(descuentox) USING ERRCODE = 'P0001';
	END IF;
END;
$function$;

DO $parche$
DECLARE
	def    text = replace(pg_get_functiondef((SELECT oid FROM pg_proc WHERE proname = 'fn_retiro_nuevo' AND pronamespace = 'dipei'::regnamespace)), E'\r\n', E'\n');
	ancla  text = '\t\t\tretiro\[0\] = retiroId;\n';
BEGIN
	IF position('fn_retiro_descuento_usar' IN def) > 0 THEN
		RETURN;
	END IF;
	IF (SELECT count(*) FROM regexp_matches(def, ancla, 'g')) <> 1 THEN
		RAISE EXCEPTION 'dipei.fn_retiro_nuevo no es la versión esperada (2026-11_integridad_dinero.sql). No se aplicó nada.';
	END IF;
	EXECUTE regexp_replace(def, ancla, $sql$			retiro[0] = retiroId;
			--R-007: el descuento lo aprueba un administrador
			IF descuento > 0 THEN
				PERFORM dipei.fn_retiro_descuento_usar(retiroId, comprax, usuario, descuento, sobrecosto);
			END IF;
$sql$);
END
$parche$;

-- Mismos permisos que ya tiene la aplicación sobre las prórrogas (sin DELETE)
DO $$
DECLARE r record;
BEGIN
	FOR r IN SELECT DISTINCT grantee FROM information_schema.role_table_grants
	          WHERE table_schema = 'dipei' AND table_name = 'prorroga' AND privilege_type = 'INSERT' AND grantee NOT IN ('PUBLIC', current_user) LOOP
		EXECUTE format('GRANT SELECT, INSERT, UPDATE ON dipei.retiro_descuento TO %I', r.grantee);
		EXECUTE format('GRANT USAGE, SELECT ON SEQUENCE dipei.retiro_descuento_retiro_descuento_id_seq TO %I', r.grantee);
		EXECUTE format('GRANT EXECUTE ON FUNCTION dipei.fn_retiro_descuento_usar(integer, integer, integer, numeric, numeric) TO %I', r.grantee);
	END LOOP;
END
$$;

COMMIT;
