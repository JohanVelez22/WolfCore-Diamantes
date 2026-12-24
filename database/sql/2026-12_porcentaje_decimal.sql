-- WCD-FIN-010 · PROPUESTA: guardar porcentajes con decimales (7,5 % = 0.0750) en los contratos.
--
-- NO SE HA APLICADO en ninguna base de trabajo: cambia el tipo de dos columnas y espera la autorización del dueño
-- (docs/enterprise/BUSINESS-RULES.md). Se ha probado solo en copias _prueba desechables.
--
-- Hoy dipei.compra.compra_sobre es numeric(16,2): 7,5 % se guardaría como 0.08, es decir 8 %. Por eso las pantallas
-- solo aceptan porcentajes enteros. Con numeric(16,4) caben hasta dos decimales de porcentaje.
--
-- No cambia ninguna fórmula ni ningún valor: 0.10 pasa a 0.1000. Reescribe las tablas compra e historico y las bloquea
-- mientras corre: hacerlo con el programa cerrado y con respaldo. Se puede ejecutar varias veces.
-- Volver atrás: el mismo cambio a numeric(16,2), solo si no hay contratos con decimales (los redondearía).
-- Uso: psql -v ON_ERROR_STOP=1 -d <base> -f database/sql/2026-12_porcentaje_decimal.sql
SET client_encoding TO 'UTF8';
BEGIN;

DO $$
DECLARE
	tabla regclass;
	disparador record;
	crear text[];
	antes numeric;
	despues numeric;
BEGIN
	FOREACH tabla IN ARRAY ARRAY['dipei.compra'::regclass, 'dipei.historico'::regclass] LOOP
		CONTINUE WHEN (SELECT format_type(atttypid, atttypmod) FROM pg_attribute WHERE attrelid = tabla AND attname = 'compra_sobre') = 'numeric(16,4)';
		EXECUTE format('LOCK TABLE %s IN ACCESS EXCLUSIVE MODE', tabla);
		EXECUTE format('SELECT sum(compra_sobre) FROM %s', tabla) INTO antes;
		-- Un disparador que nombra la columna impide cambiarle el tipo: se quita y se vuelve a crear igual
		crear := '{}';
		FOR disparador IN SELECT t.oid, t.tgname, t.tgenabled FROM pg_trigger t
			WHERE t.tgrelid = tabla AND NOT t.tgisinternal
			AND EXISTS (SELECT 1 FROM pg_depend d JOIN pg_attribute a ON a.attrelid = d.refobjid AND a.attnum = d.refobjsubid
				WHERE d.classid = 'pg_trigger'::regclass AND d.objid = t.oid AND d.refobjid = tabla AND a.attname = 'compra_sobre')
		LOOP
			IF disparador.tgenabled <> 'O' THEN
				RAISE EXCEPTION 'El disparador % no está en su estado normal. No se cambió nada.', disparador.tgname;
			END IF;
			crear := crear || pg_get_triggerdef(disparador.oid);
			EXECUTE format('DROP TRIGGER %I ON %s', disparador.tgname, tabla);
		END LOOP;
		EXECUTE format('ALTER TABLE %s ALTER COLUMN compra_sobre TYPE numeric(16,4)', tabla);
		FOR i IN 1..COALESCE(array_length(crear, 1), 0) LOOP
			EXECUTE crear[i];
		END LOOP;
		EXECUTE format('SELECT sum(compra_sobre) FROM %s', tabla) INTO despues;
		IF antes IS DISTINCT FROM despues THEN
			RAISE EXCEPTION 'Los porcentajes de % no quedaron iguales. No se cambió nada.', tabla;
		END IF;
	END LOOP;
END $$;

COMMIT;
