-- WCD-PERF-006 · Quita el índice del informe de inventario. No toca datos. Idempotente.
SET client_encoding TO 'UTF8';
BEGIN;

SET LOCAL lock_timeout = '10s';
DROP INDEX IF EXISTS dipei.ix_compra_negocio_fecha_inventario;

COMMIT;
