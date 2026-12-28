-- WCD-FIN-013 · Meses adelantados en una renovación (respuesta R-001 A del dueño, docs/enterprise/BUSINESS-RULES.md).
--
-- Antes: dipei.fn_prorroga_nueva rechazaba cualquier mes que el contrato todavía no debiera.
-- Ahora: además de lo que debe, el cliente puede pagar hasta N meses adelantados. N está en dipei.configuracion
-- renovacion_meses_adelanto (0 = como antes; el dueño decidió 3). El tope cuenta los que ya tenga adelantados: con 2
-- adelantados solo se recibe 1 más. Los meses adelantados no se devuelven: el aviso sale en pantalla y en el recibo.
--
-- La fórmula no cambia (capital × porcentaje × meses). dipei.prorroga_adelanto guarda cuántos meses de cada renovación
-- fueron adelantados, para decirlo en el recibo y en las consultas. No cambia ni una fila existente.
-- Se puede ejecutar varias veces. Uso: psql -v ON_ERROR_STOP=1 -d <base> -f database/sql/2026-12_renovacion_adelantada.sql
-- El archivo está en UTF-8; en Windows psql asume otra codificación y dañaría las tildes.
SET client_encoding TO 'UTF8';
BEGIN;

CREATE TABLE IF NOT EXISTS dipei.prorroga_adelanto (
	fk_prorroga  integer PRIMARY KEY REFERENCES dipei.prorroga (prorroga_id),
	meses        integer NOT NULL CHECK (meses > 0),        -- de los meses de esa renovación, los que aún no se debían
	valor        numeric(16,2) NOT NULL CHECK (valor >= 0)
);

INSERT INTO dipei.configuracion (clave, grupo, orden, nombre, descripcion, tipo, valor, valor_defecto, minimo, maximo, unidad)
VALUES ('renovacion_meses_adelanto', 'operaciones', 8, 'Meses que se pueden pagar por adelantado',
	'En una renovación, meses que el cliente puede pagar además de los que debe. Los meses adelantados no se devuelven. 0 = no se reciben adelantos.',
	'entero', '3', '3', 0, 3, 'meses')
ON CONFLICT (clave) DO UPDATE SET descripcion = EXCLUDED.descripcion;

-- Meses adelantados que admite la configuración (0 si el ajuste no existe)
CREATE OR REPLACE FUNCTION dipei.fn_renovacion_adelanto()
 RETURNS integer
 LANGUAGE sql
 STABLE
AS $function$
	SELECT COALESCE((SELECT valor::integer FROM dipei.configuracion WHERE clave = 'renovacion_meses_adelanto' AND valor ~ '^[0-9]{1,2}$'), 0);
$function$;

-- Lo máximo que se puede pagar hoy. debe = meses que debe (negativo si ya pagó por adelantado).
CREATE OR REPLACE FUNCTION dipei.fn_renovacion_maximo(debe numeric, adelanto integer)
 RETURNS integer
 LANGUAGE sql
 IMMUTABLE
AS $function$
	SELECT GREATEST(0, ceil(debe - 0.0001), floor(debe + adelanto + 0.0001))::integer;
$function$;

-- Se cambia solo el control de meses y se anota el adelanto; el resto de la función queda como está en la base.
DO $parche$
DECLARE
	def     text = replace(pg_get_functiondef((SELECT oid FROM pg_proc WHERE proname = 'fn_prorroga_nueva' AND pronamespace = 'dipei'::regnamespace)), E'\r\n', E'\n');
	control text = '\t\tIF mesesDebe <= 0 THEN\s.*?END IF;\s+IF meses > ceil\(mesesDebe - 0\.0001\) THEN\s.*?END IF;\n';
	anota   text = '\t\tprorrogaId = \(SELECT LASTVAL\(\)\);\n';
BEGIN
	IF position('fn_renovacion_maximo' IN def) > 0 THEN
		RETURN;
	END IF;
	IF (SELECT count(*) FROM regexp_matches(def, control, 'g')) <> 1 OR (SELECT count(*) FROM regexp_matches(def, anota, 'g')) <> 1 THEN
		RAISE EXCEPTION 'dipei.fn_prorroga_nueva no es la versión esperada (2026-11_integridad_dinero.sql). No se aplicó nada.';
	END IF;
	def = regexp_replace(def, control, $sql$		--R-001: además de lo que debe, hasta fn_renovacion_adelanto() meses adelantados, que no se devuelven
		IF meses > dipei.fn_renovacion_maximo(mesesDebe, dipei.fn_renovacion_adelanto()) THEN
			IF dipei.fn_renovacion_adelanto() = 0 THEN
				IF mesesDebe <= 0 THEN
					RAISE EXCEPTION 'DL: El contrato % no tiene renovaciones pendientes al %.', cx.compra_compra, fecha USING ERRCODE = 'P0001';
				END IF;
				RAISE EXCEPTION 'DL: El contrato % debe % mes(es); no se pueden renovar %.', cx.compra_compra, ceil(mesesDebe - 0.0001), meses USING ERRCODE = 'P0001';
			END IF;
			RAISE EXCEPTION 'DL: El contrato % puede pagar hoy máximo % mes(es): los que debe y hasta % por adelantado, contando los que ya tenga pagados. No se pueden renovar %.',
				cx.compra_compra, dipei.fn_renovacion_maximo(mesesDebe, dipei.fn_renovacion_adelanto()), dipei.fn_renovacion_adelanto(), meses USING ERRCODE = 'P0001';
		END IF;
$sql$);
	def = regexp_replace(def, anota, $sql$		prorrogaId = (SELECT LASTVAL());
		IF l.valor_mes > 0 AND meses > GREATEST(0, ceil(mesesDebe - 0.0001)) THEN
			INSERT INTO dipei.prorroga_adelanto (fk_prorroga, meses, valor)
			VALUES (prorrogaId, meses - GREATEST(0, ceil(mesesDebe - 0.0001)), round(l.valor_mes * (meses - GREATEST(0, ceil(mesesDebe - 0.0001)))));
		END IF;
$sql$);
	EXECUTE def;
END
$parche$;

-- Mismos permisos que ya tiene la aplicación sobre las prórrogas (sin DELETE)
DO $$
DECLARE r record;
BEGIN
	FOR r IN SELECT DISTINCT grantee FROM information_schema.role_table_grants
	          WHERE table_schema = 'dipei' AND table_name = 'prorroga' AND privilege_type = 'INSERT' AND grantee NOT IN ('PUBLIC', current_user) LOOP
		EXECUTE format('GRANT SELECT, INSERT ON dipei.prorroga_adelanto TO %I', r.grantee);
		EXECUTE format('GRANT EXECUTE ON FUNCTION dipei.fn_renovacion_adelanto(), dipei.fn_renovacion_maximo(numeric, integer) TO %I', r.grantee);
	END LOOP;
END
$$;

COMMIT;
