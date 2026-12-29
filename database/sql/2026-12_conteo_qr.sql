-- WCD-REQ-017 · Conteo del inventario leyendo el QR de las etiquetas (docs/modulos/9-conteo-qr.md).
--
-- Vuelve a poner en servicio lo que hacía la aplicación del celular (2021-2022) con las MISMAS tablas: dipei.inventario,
-- dipei.inventario_detalle y dipei.fn_nuevo_inventario. Aquella aplicación era la única que abría, leía y cerraba conteos.
--   Abrir      toma la foto de lo que la sede debería tener: solo el almacén (compras directas) o todo (también contratos).
--   Leer       marca el artículo como visto. Lo que entró después de abrir se agrega; lo vendido, lo de otra sede o lo que
--              va en camino no se marca: se avisa.
--   Cerrar     lo no leído pasa a Artículos que Faltan (R-017). No saca nada del inventario ni cobra a nadie.
--   Descartar  el conteo no cuenta para nada y no deja faltantes.
-- Los conteos viejos que quedaron abiertos en 2022 no se tocan: esta pantalla solo ve los suyos (dipei.inventario_conteo).
--
-- Agrega una tabla, un índice, cuatro funciones y un menú. Cambia la vista dipei.inventario_faltante: un conteo de solo
-- almacén reemplaza los faltantes del almacén y deja los de contratos como estaban. Con conteos de todo da lo mismo que antes.
-- Requiere 2026-12_inventario_traslados_faltantes.sql; si aquel se repite, hay que repetir este. Idempotente. Como postgres.
-- Aplicada solo en la base de laboratorio. Producción: requiere autorización del dueño.
-- Reversión: UPDATE dipei.menu SET menu_estado = false WHERE menu_id = 171;

SET client_encoding TO 'UTF8';
BEGIN;

DO $$
BEGIN
	IF to_regclass('dipei.inventario_faltante') IS NULL THEN
		RAISE EXCEPTION 'Falta una migración: aplique primero 2026-12_inventario_traslados_faltantes.sql';
	END IF;
END
$$;

CREATE TABLE IF NOT EXISTS dipei.inventario_conteo (
	fk_inventario      integer PRIMARY KEY REFERENCES dipei.inventario (inventario_id),
	fk_negocio         integer NOT NULL REFERENCES dipei.negocio (negocio_id),
	alcance            varchar(10) NOT NULL CHECK (alcance IN ('ALMACEN', 'TODO')),
	estado             varchar(10) NOT NULL DEFAULT 'ABIERTO' CHECK (estado IN ('ABIERTO', 'CERRADO', 'DESCARTADO')),
	fk_usuario         integer NOT NULL REFERENCES dipei.usuario (usuario_id),
	abierto            timestamptz NOT NULL DEFAULT now(),
	fk_usuario_termina integer REFERENCES dipei.usuario (usuario_id),
	terminado          timestamptz,
	motivo             varchar(200),
	CONSTRAINT inventario_conteo_termina_ck CHECK ((estado = 'ABIERTO') = (terminado IS NULL) AND (terminado IS NULL) = (fk_usuario_termina IS NULL))
);
CREATE UNIQUE INDEX IF NOT EXISTS ux_inventario_conteo_abierto ON dipei.inventario_conteo (fk_negocio) WHERE estado = 'ABIERTO';
CREATE INDEX IF NOT EXISTS ix_inventario_detalle_conteo ON dipei.inventario_detalle (fk_inventario, fk_compra);
COMMENT ON TABLE dipei.inventario_conteo IS 'Conteos hechos con el QR desde el programa (WCD-REQ-017). Solo la escriben las funciones fn_conteo_*.';

DROP TRIGGER IF EXISTS tr_auditoria_insert ON dipei.inventario_conteo;
DROP TRIGGER IF EXISTS tr_auditoria_update ON dipei.inventario_conteo;
CREATE TRIGGER tr_auditoria_insert AFTER INSERT ON dipei.inventario_conteo FOR EACH ROW EXECUTE FUNCTION dipei.fn_auditoria('fk_inventario', '');
CREATE TRIGGER tr_auditoria_update AFTER UPDATE ON dipei.inventario_conteo FOR EACH ROW EXECUTE FUNCTION dipei.fn_auditoria('fk_inventario', '');

-- Faltantes del último conteo cerrado que revisó esa parte del inventario: almacén (tipos 2 y 5) y contratos por separado.
CREATE OR REPLACE VIEW dipei.inventario_faltante AS
	SELECT d.invdetalle_id, d.fk_inventario, i.fk_negocio, i.inv_fecha_cierre, d.fk_compra, d.fk_compra_estado, d.fk_compra_tipo,
	       CASE WHEN s.tipo = 'CIERRE' THEN s.seguimiento_id END AS cierre_id
	  FROM (SELECT DISTINCT ON (x.fk_negocio, g.almacen) x.inventario_id, x.fk_negocio, x.inv_fecha_cierre, g.almacen
	          FROM dipei.inventario x LEFT JOIN dipei.inventario_conteo q ON q.fk_inventario = x.inventario_id
	         CROSS JOIN (VALUES (true), (false)) g (almacen)
	         WHERE x.inv_estado AND (g.almacen OR COALESCE(q.alcance, 'TODO') = 'TODO')
	         ORDER BY x.fk_negocio, g.almacen, x.inv_fecha_cierre DESC NULLS LAST, x.inventario_id DESC) i
	  JOIN dipei.inventario_detalle d ON d.fk_inventario = i.inventario_id AND NOT d.invdetalle_estado AND (d.fk_compra_tipo IN (2, 5)) = i.almacen
	  LEFT JOIN LATERAL (SELECT q.tipo, q.seguimiento_id FROM dipei.inventario_seguimiento q
	                      WHERE q.fk_invdetalle = d.invdetalle_id AND q.tipo <> 'NOTA' ORDER BY q.seguimiento_id DESC LIMIT 1) s ON true;

CREATE OR REPLACE FUNCTION dipei.fn_conteo_abrir(usuario integer, negocio integer, alcance varchar)
 RETURNS integer
 LANGUAGE plpgsql
 SECURITY DEFINER
 SET search_path = dipei, pg_temp
AS $function$
DECLARE
	id integer;
BEGIN
	IF $3 IS NULL OR $3 NOT IN ('ALMACEN', 'TODO') THEN
		RAISE EXCEPTION 'DL: Elija qué se va a contar.' USING ERRCODE = 'P0001';
	END IF;
	PERFORM 1 FROM dipei.negocio n WHERE n.negocio_id = $2 FOR UPDATE; -- dos personas abriendo a la vez: la segunda espera y ve el primero
	IF EXISTS (SELECT 1 FROM dipei.inventario_conteo c WHERE c.fk_negocio = $2 AND c.estado = 'ABIERTO') THEN
		RAISE EXCEPTION 'DL: Esta sede ya tiene un conteo abierto. Actualice la pantalla para seguirlo.' USING ERRCODE = 'P0001';
	END IF;
	id = dipei.fn_nuevo_inventario($1, $2);
	IF $3 = 'ALMACEN' THEN
		DELETE FROM dipei.inventario_detalle d WHERE d.fk_inventario = id AND d.fk_compra_tipo NOT IN (2, 5);
	END IF;
	IF NOT EXISTS (SELECT 1 FROM dipei.inventario_detalle d WHERE d.fk_inventario = id) THEN
		RAISE EXCEPTION 'DL: No hay nada para contar en esta sede.' USING ERRCODE = 'P0001';
	END IF;
	INSERT INTO dipei.inventario_conteo (fk_inventario, fk_negocio, alcance, fk_usuario) VALUES (id, $2, $3, $1);
	RETURN id;
END;
$function$;

-- Conteo abierto de la sede, bloqueado: las lecturas de varios celulares y el cierre van en fila.
CREATE OR REPLACE FUNCTION dipei.fn_conteo_tomar(conteo integer, negocio integer)
 RETURNS dipei.inventario_conteo
 LANGUAGE plpgsql
 SECURITY DEFINER
 SET search_path = dipei, pg_temp
AS $function$
DECLARE
	c dipei.inventario_conteo;
BEGIN
	SELECT * INTO c FROM dipei.inventario_conteo x WHERE x.fk_inventario = $1 AND x.fk_negocio = $2 FOR UPDATE;
	IF NOT FOUND OR c.estado <> 'ABIERTO' THEN
		RAISE EXCEPTION 'DL: Ese conteo ya no está abierto. Actualice la pantalla.' USING ERRCODE = 'P0001';
	END IF;
	RETURN c;
END;
$function$;

-- CONTADO, REPETIDO, AGREGADO (entró después de abrir), QUITADO, SIN_LEER; o por qué no se cuenta: NO_EXISTE, NO_SE_CUENTA
-- (contrato en un conteo de almacén), OTRA_SEDE, EN_CAMINO, YA_SALIO.
CREATE OR REPLACE FUNCTION dipei.fn_conteo_leer(conteo integer, negocio integer, compra integer, quitar boolean DEFAULT false)
 RETURNS varchar
 LANGUAGE plpgsql
 SECURITY DEFINER
 SET search_path = dipei, pg_temp
AS $function$
DECLARE
	c     dipei.inventario_conteo = dipei.fn_conteo_tomar($1, $2);
	d     dipei.inventario_detalle;
	cx    dipei.compra;
	fuera record;
BEGIN
	SELECT * INTO d FROM dipei.inventario_detalle x WHERE x.fk_inventario = $1 AND x.fk_compra = $3;
	IF $4 THEN
		IF d.invdetalle_id IS NULL OR NOT d.invdetalle_estado THEN
			RETURN 'SIN_LEER';
		END IF;
		UPDATE dipei.inventario_detalle x SET invdetalle_estado = false, invdetalle_fecha = NULL WHERE x.invdetalle_id = d.invdetalle_id;
		RETURN 'QUITADO';
	END IF;
	IF d.invdetalle_estado THEN
		RETURN 'REPETIDO';
	END IF;
	SELECT * INTO cx FROM dipei.compra x WHERE x.compra_id = $3;
	IF NOT FOUND OR NOT cx.compra_estado THEN
		RETURN 'NO_EXISTE';
	END IF;
	IF c.alcance = 'ALMACEN' AND cx.fk_tipo_compra NOT IN (2, 5) THEN
		RETURN 'NO_SE_CUENTA';
	END IF;
	-- Lo que el programa ya no tiene en la sede no se da por contado, aunque estuviera al abrir
	IF cx.fk_estado_compra NOT IN (1, 3, 5, 8) THEN
		RETURN 'YA_SALIO';
	END IF;
	SELECT f.sede INTO fuera FROM dipei.articulo_fuera f WHERE f.fk_compra = $3;
	IF FOUND AND fuera.sede IS NULL THEN
		RETURN 'EN_CAMINO';
	END IF;
	IF dipei.fn_articulo_dueno($3, $2) IS NULL THEN
		RETURN 'OTRA_SEDE';
	END IF;
	IF d.invdetalle_id IS NULL THEN
		INSERT INTO dipei.inventario_detalle (fk_inventario, fk_compra, fk_compra_estado, fk_compra_tipo, invdetalle_estado, invdetalle_fecha)
		VALUES ($1, $3, cx.fk_estado_compra, cx.fk_tipo_compra, true, now());
		RETURN 'AGREGADO';
	END IF;
	UPDATE dipei.inventario_detalle x SET invdetalle_estado = true, invdetalle_fecha = now() WHERE x.invdetalle_id = d.invdetalle_id;
	RETURN 'CONTADO';
END;
$function$;

-- motivo NULL = cerrar (devuelve cuántos faltan); con motivo = descartar.
CREATE OR REPLACE FUNCTION dipei.fn_conteo_terminar(conteo integer, negocio integer, usuario integer, motivo varchar)
 RETURNS integer
 LANGUAGE plpgsql
 SECURITY DEFINER
 SET search_path = dipei, pg_temp
AS $function$
DECLARE
	leidos integer;
	faltan integer;
BEGIN
	PERFORM dipei.fn_conteo_tomar($1, $2);
	SELECT count(*) FILTER (WHERE d.invdetalle_estado), count(*) FILTER (WHERE NOT d.invdetalle_estado) INTO leidos, faltan
	  FROM dipei.inventario_detalle d WHERE d.fk_inventario = $1;
	IF $4 IS NOT NULL THEN
		IF length(btrim($4)) < 10 THEN
			RAISE EXCEPTION 'DL: Escriba por qué se descarta el conteo (mínimo 10 letras).' USING ERRCODE = 'P0001';
		END IF;
		UPDATE dipei.inventario_conteo c SET estado = 'DESCARTADO', terminado = now(), fk_usuario_termina = $3, motivo = left(btrim($4), 200) WHERE c.fk_inventario = $1;
		RETURN 0;
	END IF;
	IF leidos = 0 THEN
		RAISE EXCEPTION 'DL: Todavía no se ha leído ningún artículo. Si no lo van a hacer, descarten el conteo.' USING ERRCODE = 'P0001';
	END IF;
	UPDATE dipei.inventario_conteo c SET estado = 'CERRADO', terminado = now(), fk_usuario_termina = $3 WHERE c.fk_inventario = $1;
	UPDATE dipei.inventario i SET inv_estado = true, inv_fecha_cierre = now(), fk_usuario_cierre = $3 WHERE i.inventario_id = $1;
	RETURN faltan;
END;
$function$;

-- Menú 171: lo recibe quien ya ve los conteos (87)
INSERT INTO dipei.menu (menu_id, menu_id_padre, menu_orden, menu_nombre, menu_referencia, menu_icono, menu_estado, menu_nivel, menu_nombre_largo, menu_link)
VALUES (171, 59, 9, 'Contar con QR', 'conteo_qr', 'fa fa-qrcode', true, 2, 'Contar el inventario leyendo las etiquetas QR', true)
ON CONFLICT (menu_id) DO UPDATE SET menu_nombre = EXCLUDED.menu_nombre, menu_referencia = EXCLUDED.menu_referencia, menu_icono = EXCLUDED.menu_icono, menu_nombre_largo = EXCLUDED.menu_nombre_largo;
SELECT setval('dipei.menu_id_seq', GREATEST((SELECT max(menu_id) FROM dipei.menu), (SELECT last_value FROM dipei.menu_id_seq)));

UPDATE dipei.perfil
   SET perfil_control = overlay(rpad(perfil_control, GREATEST(length(perfil_control), 171), '0') PLACING '1' FROM 171 FOR 1)
 WHERE substr(perfil_control, 87, 1) = '1' AND substr(rpad(perfil_control, 171, '0'), 171, 1) <> '1';

REVOKE EXECUTE ON FUNCTION dipei.fn_conteo_abrir(integer, integer, varchar), dipei.fn_conteo_tomar(integer, integer),
	dipei.fn_conteo_leer(integer, integer, integer, boolean), dipei.fn_conteo_terminar(integer, integer, integer, varchar) FROM PUBLIC;
DO $$
DECLARE r record;
BEGIN
	FOR r IN SELECT DISTINCT grantee FROM information_schema.role_table_grants
	          WHERE table_schema = 'dipei' AND table_name = 'prorroga' AND privilege_type = 'INSERT' AND grantee NOT IN ('PUBLIC', current_user)
	            AND grantee NOT LIKE '%\_dueno' LOOP
		EXECUTE format('REVOKE ALL ON dipei.inventario_conteo, dipei.inventario_faltante FROM %I', r.grantee);
		EXECUTE format('GRANT SELECT ON dipei.inventario_conteo, dipei.inventario_faltante TO %I', r.grantee);
		EXECUTE format('GRANT EXECUTE ON FUNCTION dipei.fn_conteo_abrir(integer, integer, varchar), dipei.fn_conteo_leer(integer, integer, integer, boolean),
			dipei.fn_conteo_terminar(integer, integer, integer, varchar) TO %I', r.grantee);
	END LOOP;
	-- Si rol_aplicacion.sql ya se corrió, las tablas tienen un dueño aparte y la vista de faltantes lee con el permiso de él: lo
	-- nuevo queda del mismo dueño (caso de WCD-FIX-036)
	SELECT pg_get_userbyid(relowner) AS dueno INTO r FROM pg_class WHERE oid = 'dipei.inventario'::regclass;
	IF r.dueno <> current_user THEN
		EXECUTE format('ALTER TABLE dipei.inventario_conteo OWNER TO %I', r.dueno);
		EXECUTE format('ALTER VIEW dipei.inventario_faltante OWNER TO %I', r.dueno);
		EXECUTE format('ALTER FUNCTION dipei.fn_conteo_abrir(integer, integer, varchar) OWNER TO %I', r.dueno);
		EXECUTE format('ALTER FUNCTION dipei.fn_conteo_tomar(integer, integer) OWNER TO %I', r.dueno);
		EXECUTE format('ALTER FUNCTION dipei.fn_conteo_leer(integer, integer, integer, boolean) OWNER TO %I', r.dueno);
		EXECUTE format('ALTER FUNCTION dipei.fn_conteo_terminar(integer, integer, integer, varchar) OWNER TO %I', r.dueno);
	END IF;
END
$$;

COMMIT;
