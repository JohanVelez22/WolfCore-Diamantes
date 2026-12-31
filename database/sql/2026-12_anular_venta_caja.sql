-- WCD-FIX-057 · Anular una venta solo desactiva su propia caja.
--
-- Antes: dipei.fn_venta_inactivar y dipei.fn_venta_factura_inactivar desactivaban toda fila de caja cuyo fk_numero fuera igual al retiro_id de
-- la venta. fk_numero lo comparten ventas, retroventas, renovaciones y movimientos: una renovación de 2019 de otra sucursal con el mismo
-- número perdía su ingreso sin aviso, o la anulación se rechazaba si esa sucursal está cerrada.
-- Ahora: solo las filas de venta (fk_caja_tipo 24 VENTA, 25 VENTA M y 26 VENTA MI), las únicas que escribe dipei.fn_venta_nueva. La firma, las
-- reglas, los códigos de respuesta y el evento quedan iguales. No corrige anulaciones anteriores.
--
-- Solo reemplaza las dos funciones y se puede ejecutar varias veces. Sirve igual para CodeIgniter y Laravel.
-- Va después de 2026-11_integridad_operaciones.sql de Proyectodiamantes; si aquella se repite, repita esta.
-- Para volver: database/sql/reversion/2026-12_anular_venta_caja_revertir.sql
-- Uso: psql -v ON_ERROR_STOP=1 -d <base> -f database/sql/2026-12_anular_venta_caja.sql
SET client_encoding TO 'UTF8';
BEGIN;

DO $$
DECLARE
	firma text;
	def text;
	nueva text;
BEGIN
	FOREACH firma IN ARRAY ARRAY['dipei.fn_venta_inactivar(integer, integer, integer, character varying)',
		'dipei.fn_venta_factura_inactivar(integer, integer, integer, character varying)'] LOOP
		IF to_regprocedure(firma) IS NULL THEN
			RAISE EXCEPTION 'No existe %.', firma;
		END IF;
		def := pg_get_functiondef(firma::regprocedure);
		IF def LIKE '%WCD-FIX-057%' THEN
			RAISE NOTICE 'Ya estaba aplicado en %.', firma;
			CONTINUE;
		END IF;
		-- Se parte de la función instalada, para no perder ningún cambio que ya tenga
		nueva := regexp_replace(def, '(WHERE fk_numero\s*=\s*(?:rs\.retiro_id|retiroid) AND caja_activa\s*=\s*true)\M',
			'\1 AND fk_caja_tipo IN (24, 25, 26) /*WCD-FIX-057: solo la caja de la venta*/', 'i');
		IF nueva = def THEN
			RAISE EXCEPTION '% no es la versión esperada: revísela a mano. No se cambió nada.', firma;
		END IF;
		EXECUTE nueva;
	END LOOP;
END
$$;

COMMIT;
