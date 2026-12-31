-- WCD-PERF-006 · Informe de inventario detallado sin leer todas las compras.
--
-- Antes: el informe busca por sucursal y por «fecha de inventario, o la del contrato si no tiene», y ningún índice sirve para esa fecha:
-- lee todas las compras vigentes de todas las sucursales (más de 80.000 en la copia de laboratorio) para quedarse con unas pocas.
-- Ahora: un índice con esa misma expresión. No cambia datos, consultas ni resultados.
--
-- Se puede ejecutar varias veces. Mientras se crea (unos segundos) no se pueden guardar compras: ejecutarlo con las cajas cerradas.
-- Sirve igual para CodeIgniter y Laravel.
-- Para volver: database/sql/reversion/2026-12_inventario_indice_revertir.sql
-- Uso: psql -v ON_ERROR_STOP=1 -d <base> -f database/sql/2026-12_inventario_indice.sql
SET client_encoding TO 'UTF8';
BEGIN;

SET LOCAL lock_timeout = '10s'; -- Si alguien está guardando, falla sin cambiar nada en vez de dejar esperando a las cajas
CREATE INDEX IF NOT EXISTS ix_compra_negocio_fecha_inventario ON dipei.compra (fk_negocio, (COALESCE(compra_fecha_inventario, compra_fechaco))) WHERE compra_estado;

COMMIT;

ANALYZE dipei.compra;
