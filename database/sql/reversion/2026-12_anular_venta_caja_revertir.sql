-- Vuelve dipei.fn_venta_inactivar y dipei.fn_venta_factura_inactivar a como estaban antes de 2026-12_anular_venta_caja.sql (WCD-FIX-057).
-- Uso: psql -v ON_ERROR_STOP=1 -d <base> -f database/sql/reversion/2026-12_anular_venta_caja_revertir.sql
SET client_encoding TO 'UTF8';
BEGIN;

DO $$
DECLARE
	firma text;
	def text;
BEGIN
	FOREACH firma IN ARRAY ARRAY['dipei.fn_venta_inactivar(integer, integer, integer, character varying)',
		'dipei.fn_venta_factura_inactivar(integer, integer, integer, character varying)'] LOOP
		def := pg_get_functiondef(firma::regprocedure);
		IF def NOT LIKE '%WCD-FIX-057%' THEN
			RAISE NOTICE 'No estaba aplicado en %.', firma;
			CONTINUE;
		END IF;
		EXECUTE replace(def, ' AND fk_caja_tipo IN (24, 25, 26) /*WCD-FIX-057: solo la caja de la venta*/', '');
	END LOOP;
END
$$;

COMMIT;
