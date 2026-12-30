-- WCD-OPS-012 · Paso obligatorio después de restaurar un respaldo en OTRO servidor de PostgreSQL. Se puede repetir sin efecto.
--
-- La auditoría (dipei.fn_auditoria) numera cada evento con el número de transacción del servidor * 100.000.000 + contador. Un
-- servidor recién creado empieza a contar desde cero: mientras no pase del último número del historial restaurado, las operaciones
-- que caigan en un número ya usado fallan con «duplicate key value violates unique constraint "evento_pkey"» y no se registran.
-- Aquí se adelanta el contador hasta después del último evento, con transacciones vacías (no modifica ninguna tabla), y se
-- actualizan las estadísticas, sin las cuales las migraciones y los informes tardan minutos en vez de segundos.
--
-- Uso, con el programa detenido y antes de cualquier migración, como dueño de la base y sin -1 (cada vuelta es una transacción):
--   psql -v ON_ERROR_STOP=1 -d <base> -f database/sql/tras_restaurar.sql
\set ON_ERROR_STOP on
SET synchronous_commit = off;

DO $$
DECLARE
	ultimo bigint;
	inicio bigint;
BEGIN
	SELECT COALESCE(max(evento_id), 0) / 100000000 INTO ultimo FROM dipei.evento;
	inicio = txid_current();
	COMMIT;
	IF inicio > ultimo THEN
		RAISE NOTICE 'El contador (%) ya pasó del último evento (%): no hay nada que adelantar.', inicio, ultimo;
		RETURN;
	END IF;
	IF ultimo - inicio > 50000000 THEN
		RAISE EXCEPTION 'Faltan % transacciones: son demasiadas para adelantarlas así. Consulte antes de seguir.', ultimo - inicio;
	END IF;
	WHILE txid_current() <= ultimo LOOP
		COMMIT;
	END LOOP;
	RAISE NOTICE 'Contador adelantado de % a %.', inicio, txid_current();
END
$$;

RESET synchronous_commit;
ANALYZE;
SELECT CASE WHEN txid_current() > COALESCE(max(evento_id), 0) / 100000000 THEN 'LISTO: la auditoría no choca con el historial'
            ELSE 'FALTA: el contador sigue por debajo del historial' END AS resultado FROM dipei.evento;
