-- WCD-FIN-015 · Un contrato desde cierto valor lo aprueba un administrador (respuesta R-013 B del dueño, BUSINESS-RULES.md).
-- WCD-CON-002 · Los precontratos sin terminar se ocultan a los 8 días (respuesta R-014 A): aquí solo va el ajuste de los días.
--
-- Antes: dipei.fn_compra_nueva guardaba un contrato de cualquier valor hecho por cualquier usuario con permiso de compras.
-- Ahora: el cajero lo pide con motivo por Peticiones y el contrato solo se guarda si un administrador lo aprobó. La
-- aprobación es para un cliente, una sede y un tipo de contrato, sirve una sola vez y no se puede pasar de su valor. Si el
-- contrato lo hace un administrador, él mismo lo está aprobando y queda anotado a su nombre.
-- Cuenta para contratos, contratos mayores y vehículos. No cuenta para compras directas ni para el contrato que nace de un
-- abono a capital. Subir el valor de un contrato por Modificar hasta ese valor solo lo puede hacer un administrador.
-- La base lo exige: vale igual para CodeIgniter y Laravel. No cambia contratos ya guardados.
--
-- Necesita 2026-12_peticiones.sql y 2026-12_reglas_caja_bajas_permisos.sql, en ese orden. Solo agrega objetos y se puede ejecutar varias veces.
-- El valor está en dipei.configuracion contrato_valor_aprueba (0 lo apaga).
-- Uso: psql -v ON_ERROR_STOP=1 -d <base> -f database/sql/2026-12_contrato_alto_y_precontratos.sql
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

CREATE TABLE IF NOT EXISTS dipei.contrato_alto (
	contrato_alto_id     serial PRIMARY KEY,
	fk_negocio           integer NOT NULL REFERENCES dipei.negocio (negocio_id),
	fk_persona           integer NOT NULL REFERENCES dipei.persona (persona_id),
	fk_tipo_compra       integer NOT NULL REFERENCES dipei.tipo_compra (tipo_compra_id),
	valor                numeric(16,2) NOT NULL CHECK (valor > 0),     -- valor máximo aprobado
	fk_usuario_aprueba   integer NOT NULL REFERENCES dipei.usuario (usuario_id),
	fk_peticion          integer UNIQUE REFERENCES dipei.peticion (peticion_id),  -- vacío: lo hizo un administrador
	aprobado             timestamptz NOT NULL DEFAULT now(),
	reemplazado          boolean NOT NULL DEFAULT false,               -- hay una aprobación más nueva: esta ya no sirve
	fk_compra            integer REFERENCES dipei.compra (compra_id),  -- vacío: todavía sin usar
	contratado           numeric(16,2),
	usado                timestamptz
);
-- Una sola aprobación por usar para cada cliente, sede y tipo de contrato
CREATE UNIQUE INDEX IF NOT EXISTS ux_contrato_alto_por_usar ON dipei.contrato_alto (fk_negocio, fk_persona, fk_tipo_compra) WHERE fk_compra IS NULL AND NOT reemplazado;
CREATE INDEX IF NOT EXISTS ix_contrato_alto_compra ON dipei.contrato_alto (fk_compra);

INSERT INTO dipei.configuracion (clave, grupo, orden, nombre, descripcion, tipo, valor, valor_defecto, minimo, maximo, unidad)
VALUES ('contrato_valor_aprueba', 'operaciones', 11, 'Contratos que aprueba un administrador',
	'Un contrato desde este valor solo se guarda si un administrador lo aprobó. El cajero lo pide con el motivo por Peticiones. Con 0 no se pide aprobación.',
	'entero', '5000000', '5000000', 0, 2000000000, 'pesos'),
	('precontrato_dias_visible', 'operaciones', 12, 'Días que se ve un precontrato sin terminar',
	'Después de estos días el precontrato se oculta de la lista. No se borra: se puede volver a ver y eliminar. Con 0 se ven siempre.',
	'entero', '8', '8', 0, 365, 'días')
ON CONFLICT (clave) DO UPDATE SET descripcion = EXCLUDED.descripcion;

-- Como los descuentos y las bajas: la petición solo la resuelve un administrador activo, y no la suya.
DROP TRIGGER IF EXISTS tr_peticion_contrato_admin ON dipei.peticion;
CREATE TRIGGER tr_peticion_contrato_admin BEFORE UPDATE OF peticion_estado ON dipei.peticion
	FOR EACH ROW WHEN (OLD.peticion_tipo = 'contrato_alto' AND OLD.peticion_estado IS DISTINCT FROM NEW.peticion_estado)
	EXECUTE FUNCTION dipei.fn_peticion_resuelve_admin();

CREATE OR REPLACE FUNCTION dipei.fn_contrato_valor_aprueba()
 RETURNS numeric
 LANGUAGE sql
 STABLE
AS $function$
	SELECT COALESCE((SELECT NULLIF(btrim(valor), '')::numeric FROM dipei.configuracion WHERE clave = 'contrato_valor_aprueba'), 0);
$function$;

-- La llama fn_compra_nueva dentro de la misma transacción: comprueba la aprobación y la gasta, o rechaza el contrato.
CREATE OR REPLACE FUNCTION dipei.fn_contrato_alto_usar(comprax integer, personax integer, negociox integer, usuariox integer, ticox integer, valorx numeric)
 RETURNS void
 LANGUAGE plpgsql
AS $function$
DECLARE
	a      dipei.contrato_alto;
	desde  numeric = dipei.fn_contrato_valor_aprueba();
BEGIN
	IF desde <= 0 OR valorx < desde OR ticox NOT IN (1, 3, 4) THEN
		RETURN;
	END IF;
	SELECT * INTO a FROM dipei.contrato_alto
		WHERE fk_negocio = negociox AND fk_persona = personax AND fk_tipo_compra = ticox AND fk_compra IS NULL AND NOT reemplazado FOR UPDATE;
	IF FOUND AND valorx <= a.valor THEN
		UPDATE dipei.contrato_alto SET fk_compra = comprax, contratado = valorx, usado = now() WHERE contrato_alto_id = a.contrato_alto_id;
	ELSIF EXISTS (SELECT 1 FROM dipei.usuario WHERE usuario_id = usuariox AND usuario_admin AND usuario_estado) THEN
		INSERT INTO dipei.contrato_alto (fk_negocio, fk_persona, fk_tipo_compra, valor, fk_usuario_aprueba, fk_compra, contratado, usado)
		VALUES (negociox, personax, ticox, valorx, usuariox, comprax, valorx, now());
	ELSIF a.contrato_alto_id IS NULL THEN
		RAISE EXCEPTION 'DL: Un contrato desde $ % lo debe aprobar un administrador y este vale $ %. Pida la aprobación con el motivo y guárdelo cuando esté aprobado.',
			replace(to_char(desde, 'FM999,999,999,999'), ',', '.'), replace(to_char(valorx, 'FM999,999,999,999'), ',', '.') USING ERRCODE = 'P0001';
	ELSE
		RAISE EXCEPTION 'DL: El administrador aprobó un contrato hasta por $ % para este cliente, no por $ %.',
			replace(to_char(a.valor, 'FM999,999,999,999'), ',', '.'), replace(to_char(valorx, 'FM999,999,999,999'), ',', '.') USING ERRCODE = 'P0001';
	END IF;
END;
$function$;

DO $parche$
DECLARE
	def    text = replace(pg_get_functiondef((SELECT oid FROM pg_proc WHERE proname = 'fn_compra_nueva' AND pronamespace = 'dipei'::regnamespace)), E'\r\n', E'\n');
	ancla  text = '\tretCompra= \(SELECT LASTVAL\(\)\);\n';
BEGIN
	IF position('fn_contrato_alto_usar' IN def) = 0 THEN
		IF (SELECT count(*) FROM regexp_matches(def, ancla, 'g')) <> 1 THEN
			RAISE EXCEPTION 'dipei.fn_compra_nueva no es la versión esperada. No se aplicó nada.';
		END IF;
		EXECUTE regexp_replace(def, ancla, $sql$	retCompra= (SELECT LASTVAL());
	--R-013: un contrato de valor alto lo aprueba un administrador (sufijo mayor que 1: nace de un abono a capital)
	IF COALESCE(suf, 1) <= 1 THEN
		PERFORM dipei.fn_contrato_alto_usar(retCompra, idpersona, idnegocio, idusuario, tico, valor);
	END IF;
$sql$);
	END IF;

	def = replace(pg_get_functiondef((SELECT oid FROM pg_proc WHERE proname = 'fn_compra_modificar' AND pronamespace = 'dipei'::regnamespace)), E'\r\n', E'\n');
	ancla = '\t--Guardar estado actual:\n';
	IF position('fn_contrato_valor_aprueba' IN def) = 0 THEN
		IF (SELECT count(*) FROM regexp_matches(def, ancla, 'g')) <> 1 THEN
			RAISE EXCEPTION 'dipei.fn_compra_modificar no es la versión esperada. No se aplicó nada.';
		END IF;
		EXECUTE regexp_replace(def, ancla, $sql$	--R-013: subir un contrato al valor que aprueba un administrador solo lo hace un administrador
	IF cx.fk_tipo_compra IN (1, 3, 4) AND valor > cx.compra_valorico AND dipei.fn_contrato_valor_aprueba() > 0 AND valor >= dipei.fn_contrato_valor_aprueba()
		AND NOT EXISTS (SELECT 1 FROM dipei.usuario u WHERE u.usuario_id = idusuario AND u.usuario_admin AND u.usuario_estado) THEN
		RAISE EXCEPTION 'DL: El contrato % quedaría en $ %. Un contrato desde $ % solo lo puede subir a ese valor un administrador.', cx.compra_compra,
			replace(to_char(valor, 'FM999,999,999,999'), ',', '.'), replace(to_char(dipei.fn_contrato_valor_aprueba(), 'FM999,999,999,999'), ',', '.') USING ERRCODE = 'P0001';
	END IF;
	--Guardar estado actual:
$sql$);
	END IF;
END
$parche$;

-- Mismos permisos que ya tiene la aplicación sobre las prórrogas (sin DELETE)
DO $$
DECLARE r record;
BEGIN
	FOR r IN SELECT DISTINCT grantee FROM information_schema.role_table_grants
	          WHERE table_schema = 'dipei' AND table_name = 'prorroga' AND privilege_type = 'INSERT' AND grantee NOT IN ('PUBLIC', current_user) LOOP
		EXECUTE format('GRANT SELECT, INSERT, UPDATE ON dipei.contrato_alto TO %I', r.grantee);
		EXECUTE format('GRANT USAGE, SELECT ON SEQUENCE dipei.contrato_alto_contrato_alto_id_seq TO %I', r.grantee);
		EXECUTE format('GRANT EXECUTE ON FUNCTION dipei.fn_contrato_valor_aprueba(), dipei.fn_contrato_alto_usar(integer, integer, integer, integer, integer, numeric) TO %I', r.grantee);
	END LOOP;
END
$$;

COMMIT;
