-- WCD-PERF-005 · Anular un contrato o una compra directa sin leer la tabla completa.
--
-- Antes: dipei.fn_compra_inactivar recibe el contrato como numeric y lo compara así con compra_id y fk_compra, que son enteros. PostgreSQL
-- no puede usar los índices y lee completas las tablas de compras, renovaciones y caja (varios segundos; más de 30 con el equipo ocupado,
-- y entonces PHP corta la petición).
-- Ahora: el mismo valor se pasa a entero al entrar. La firma, las reglas, los códigos de respuesta y el evento quedan iguales.
--
-- Solo reemplaza la función y se puede ejecutar varias veces. Sirve igual para CodeIgniter y Laravel.
-- Para volver: database/sql/reversion/2026-12_anular_compra_indice_revertir.sql
-- Uso: psql -v ON_ERROR_STOP=1 -d <base> -f database/sql/2026-12_anular_compra_indice.sql
SET client_encoding TO 'UTF8';
BEGIN;

DO $$
DECLARE
	def text;
	nueva text;
BEGIN
	IF to_regprocedure('dipei.fn_compra_inactivar(numeric, integer, integer, character varying)') IS NULL THEN
		RAISE EXCEPTION 'No existe dipei.fn_compra_inactivar(numeric, integer, integer, character varying).';
	END IF;
	def := pg_get_functiondef('dipei.fn_compra_inactivar(numeric, integer, integer, character varying)'::regprocedure);
	IF def LIKE '%WCD-PERF-005%' THEN
		RAISE NOTICE 'Ya estaba aplicado.';
		RETURN;
	END IF;
	-- Se parte de la función instalada, para no perder ningún cambio que ya tenga
	nueva := regexp_replace(def, '((?:compra_id|fk_compra)\s*=\s*)compraid\M', '\1compra_num', 'gi');
	nueva := regexp_replace(nueva, '(DECLARE\s)', E'\\1compra_num integer := compraid; --WCD-PERF-005: entero, para usar los índices\n\t\t', 'i');
	IF (SELECT count(*) FROM regexp_matches(nueva, 'compra_num\M', 'g')) <> 8 THEN
		RAISE EXCEPTION 'dipei.fn_compra_inactivar no es la versión esperada: revísela a mano. No se cambió nada.';
	END IF;
	EXECUTE nueva;
END
$$;

COMMIT;
