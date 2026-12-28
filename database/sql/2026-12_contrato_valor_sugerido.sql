-- WCD-FIN-018 · Un contrato por el valor sugerido del oro o menos lo aprueba un administrador (respuesta R-015 del dueño, BUSINESS-RULES.md).
--
-- Antes: el valor sugerido (peso por el valor por gramo de Contrato, Gerencia > Avalúo de Joyas) era solo una ayuda en pantalla.
-- Ahora: si un artículo queda igual o por debajo de su valor sugerido, el contrato solo se guarda si un administrador lo aprobó.
-- Si queda por encima, la pantalla avisa y se guarda. La aprobación es la misma de los contratos de valor alto (dipei.contrato_alto):
-- para un cliente, una sede y un tipo de contrato, una sola vez, y aquí el contrato debe valer exactamente lo aprobado.
-- Cuenta para contratos y contratos mayores. No cuenta para vehículos, compras directas, el contrato que nace de un abono a
-- capital ni los artículos sin peso, sin pureza o con la pureza sin precio (ahí no hay valor sugerido).
-- En Modificar, un artículo nuevo con valor igual o menor al sugerido solo lo puede agregar un administrador.
-- La base lo exige: vale igual para CodeIgniter y Laravel. No cambia contratos ya guardados.
--
-- Necesita 2026-12_contrato_alto_y_precontratos.sql y las tablas de precios del oro. Solo agrega objetos y se puede ejecutar varias veces.
-- Se apaga con dipei.configuracion contrato_sugerido_aprueba en 0.
-- Uso: psql -v ON_ERROR_STOP=1 -d <base> -f database/sql/2026-12_contrato_valor_sugerido.sql
-- El archivo está en UTF-8; en Windows psql asume otra codificación y dañaría las tildes.
SET client_encoding TO 'UTF8';
BEGIN;

DO $$
BEGIN
	IF to_regclass('dipei.contrato_alto') IS NULL OR to_regclass('dipei.oro_precio') IS NULL OR to_regclass('dipei.oro_pureza_subgrupo') IS NULL THEN
		RAISE EXCEPTION 'Aplique primero 2026-12_contrato_alto_y_precontratos.sql y las tablas de precios del oro.';
	END IF;
END
$$;

INSERT INTO dipei.configuracion (clave, grupo, orden, nombre, descripcion, tipo, valor, valor_defecto, minimo, maximo, unidad)
VALUES ('contrato_sugerido_aprueba', 'operaciones', 12, 'Aprobar contratos por el valor sugerido o menos',
	'Si un artículo se recibe por su valor sugerido o por menos, un administrador aprueba el contrato. Por encima solo se avisa. El valor sugerido es el peso por el valor por gramo de Precios del oro.',
	'booleano', '1', '1', NULL, NULL, NULL)
ON CONFLICT (clave) DO UPDATE SET descripcion = EXCLUDED.descripcion;

-- El mismo cálculo de la pantalla (assets/js/avaluo-compras.js): peso del oro o, si no hay, peso total, por el valor por gramo.
CREATE OR REPLACE FUNCTION dipei.fn_valor_sugerido(negociox integer, subgrupox integer, pesox numeric, peso_orox numeric)
 RETURNS numeric
 LANGUAGE sql
 STABLE
AS $function$
	SELECT round(COALESCE(NULLIF(GREATEST(peso_orox, 0), 0), pesox) * op.valor_contrato)
	  FROM dipei.oro_pureza_subgrupo x
	  JOIN dipei.oro_pureza p ON p.pureza_id = x.fk_pureza AND p.pureza_estado
	  JOIN dipei.oro_precio op ON op.fk_pureza = p.pureza_id AND op.fk_negocio = negociox
	 WHERE x.fk_subgrupo = subgrupox AND op.valor_contrato > 0 AND COALESCE(NULLIF(GREATEST(peso_orox, 0), 0), pesox) > 0;
$function$;

-- Revisa los artículos que se acaban de escribir. fn_compra_nueva y fn_compra_modificar dejan dicho en la misma transacción qué
-- compra revisar y quién la hace; sin eso (cargas de datos, abonos a capital) no hace nada.
CREATE OR REPLACE FUNCTION dipei.fn_contrato_sugerido_revisar()
 RETURNS trigger
 LANGUAGE plpgsql
AS $function$
DECLARE
	marca    text[] = string_to_array(COALESCE(current_setting('dipei.contrato_revisa', true), ''), ':');  -- N|M : compra : usuario
	c        dipei.compra;
	bajo     record;
	es_admin boolean;
	a        dipei.contrato_alto;
	pesos    text = 'FM999,999,999,999';
BEGIN
	IF array_length(marca, 1) IS DISTINCT FROM 3 OR COALESCE((SELECT valor FROM dipei.configuracion WHERE clave = 'contrato_sugerido_aprueba'), '0') <> '1' THEN
		RETURN NULL;
	END IF;
	SELECT * INTO c FROM dipei.compra WHERE compra_id = marca[2]::integer AND fk_tipo_compra IN (1, 3);
	IF NOT FOUND THEN
		RETURN NULL;
	END IF;
	SELECT n.deco_descrip, n.deco_valor, s.sugerido INTO bajo
		FROM nuevas n CROSS JOIN LATERAL (SELECT dipei.fn_valor_sugerido(c.fk_negocio, n.fk_subgrupo, n.deco_peso, n.deco_peso_oro) AS sugerido) s
		WHERE n.fk_compra = c.compra_id AND n.deco_estado AND n.deco_valor <= s.sugerido ORDER BY n.deco_conse LIMIT 1;
	IF NOT FOUND THEN
		RETURN NULL;
	END IF;
	es_admin = EXISTS (SELECT 1 FROM dipei.usuario WHERE usuario_id = marca[3]::integer AND usuario_admin AND usuario_estado);
	IF marca[1] = 'M' THEN
		IF NOT es_admin THEN
			RAISE EXCEPTION 'DL: El artículo % quedaría en $ % y su valor sugerido es $ %. Un artículo por el valor sugerido o por menos solo lo puede agregar un administrador.',
				bajo.deco_descrip, replace(to_char(bajo.deco_valor, pesos), ',', '.'), replace(to_char(bajo.sugerido, pesos), ',', '.') USING ERRCODE = 'P0001';
		END IF;
		RETURN NULL;
	END IF;
	-- La misma aprobación pudo gastarse ya por el valor alto; si no, se busca una sin usar. El valor debe ser el aprobado.
	SELECT * INTO a FROM dipei.contrato_alto WHERE fk_compra = c.compra_id;
	IF NOT FOUND THEN
		SELECT * INTO a FROM dipei.contrato_alto
			WHERE fk_negocio = c.fk_negocio AND fk_persona = c.fk_persona AND fk_tipo_compra = c.fk_tipo_compra AND fk_compra IS NULL AND NOT reemplazado FOR UPDATE;
	END IF;
	IF a.contrato_alto_id IS NOT NULL AND a.valor = c.compra_valorico THEN
		UPDATE dipei.contrato_alto SET fk_compra = c.compra_id, contratado = c.compra_valorico, usado = now() WHERE contrato_alto_id = a.contrato_alto_id AND fk_compra IS NULL;
	ELSIF es_admin THEN
		INSERT INTO dipei.contrato_alto (fk_negocio, fk_persona, fk_tipo_compra, valor, fk_usuario_aprueba, fk_compra, contratado, usado)
			SELECT c.fk_negocio, c.fk_persona, c.fk_tipo_compra, c.compra_valorico, marca[3]::integer, c.compra_id, c.compra_valorico, now()
			WHERE NOT EXISTS (SELECT 1 FROM dipei.contrato_alto WHERE fk_compra = c.compra_id);
	ELSIF a.contrato_alto_id IS NULL THEN
		RAISE EXCEPTION 'DL: El artículo % vale $ % y su valor sugerido es $ %. Por el valor sugerido o por menos lo debe aprobar un administrador. Pida la aprobación con el motivo y guarde el contrato cuando esté aprobado.',
			bajo.deco_descrip, replace(to_char(bajo.deco_valor, pesos), ',', '.'), replace(to_char(bajo.sugerido, pesos), ',', '.') USING ERRCODE = 'P0001';
	ELSE
		RAISE EXCEPTION 'DL: El administrador aprobó un contrato de $ % para este cliente y este vale $ %. Pida la aprobación de nuevo.',
			replace(to_char(a.valor, pesos), ',', '.'), replace(to_char(c.compra_valorico, pesos), ',', '.') USING ERRCODE = 'P0001';
	END IF;
	RETURN NULL;
END;
$function$;

DROP TRIGGER IF EXISTS tr_contrato_sugerido ON dipei.deco;
CREATE TRIGGER tr_contrato_sugerido AFTER INSERT ON dipei.deco
	REFERENCING NEW TABLE AS nuevas FOR EACH STATEMENT EXECUTE FUNCTION dipei.fn_contrato_sugerido_revisar();

DO $parche$
DECLARE
	def    text = replace(pg_get_functiondef((SELECT oid FROM pg_proc WHERE proname = 'fn_compra_nueva' AND pronamespace = 'dipei'::regnamespace)), E'\r\n', E'\n');
	ancla  text = '\t--R-013: un contrato de valor alto lo aprueba un administrador \(';
BEGIN
	IF position('dipei.contrato_revisa' IN def) = 0 THEN
		IF (SELECT count(*) FROM regexp_matches(def, ancla, 'g')) <> 1 THEN
			RAISE EXCEPTION 'dipei.fn_compra_nueva no es la versión esperada. No se aplicó nada.';
		END IF;
		EXECUTE regexp_replace(def, ancla, $sql$	--R-015: al escribir los artículos se compara su valor con el sugerido (tr_contrato_sugerido)
	PERFORM set_config('dipei.contrato_revisa', CASE WHEN COALESCE(suf, 1) <= 1 THEN 'N:' || retCompra || ':' || idusuario ELSE '' END, true);
\&$sql$);
	END IF;

	def = replace(pg_get_functiondef((SELECT oid FROM pg_proc WHERE proname = 'fn_compra_modificar' AND pronamespace = 'dipei'::regnamespace)), E'\r\n', E'\n');
	ancla = '\t--Guardar estado actual:\n';
	IF position('dipei.contrato_revisa' IN def) = 0 THEN
		IF (SELECT count(*) FROM regexp_matches(def, ancla, 'g')) <> 1 THEN
			RAISE EXCEPTION 'dipei.fn_compra_modificar no es la versión esperada. No se aplicó nada.';
		END IF;
		EXECUTE regexp_replace(def, ancla, $sql$	--R-015: los artículos que se agreguen se comparan con su valor sugerido (tr_contrato_sugerido)
	PERFORM set_config('dipei.contrato_revisa', 'M:' || idcompra || ':' || idusuario, true);
\&$sql$);
	END IF;
END
$parche$;

-- Mismos permisos que ya tiene la aplicación sobre las prórrogas
DO $$
DECLARE r record;
BEGIN
	FOR r IN SELECT DISTINCT grantee FROM information_schema.role_table_grants
	          WHERE table_schema = 'dipei' AND table_name = 'prorroga' AND privilege_type = 'INSERT' AND grantee NOT IN ('PUBLIC', current_user) LOOP
		EXECUTE format('GRANT EXECUTE ON FUNCTION dipei.fn_valor_sugerido(integer, integer, numeric, numeric), dipei.fn_contrato_sugerido_revisar() TO %I', r.grantee);
	END LOOP;
END
$$;

COMMIT;
