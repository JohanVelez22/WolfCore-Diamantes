-- WCD-PERF-005 · Vuelve dipei.fn_compra_inactivar a como estaba. No toca datos. Idempotente.
SET client_encoding TO 'UTF8';
BEGIN;

DO $$
DECLARE
	def text := pg_get_functiondef('dipei.fn_compra_inactivar(numeric, integer, integer, character varying)'::regprocedure);
BEGIN
	IF def NOT LIKE '%WCD-PERF-005%' THEN
		RAISE NOTICE 'No estaba aplicado.';
		RETURN;
	END IF;
	def := regexp_replace(def, 'compra_num integer := compraid; --WCD-PERF-005[^\n]*\n\t\t', '');
	EXECUTE replace(def, 'compra_num', 'compraid');
END
$$;

COMMIT;
