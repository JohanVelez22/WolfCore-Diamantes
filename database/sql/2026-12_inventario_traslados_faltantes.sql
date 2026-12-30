-- WCD-REQ-007 · Traslado de artículos entre sedes, con entrega y recibido (docs/enterprise/BUSINESS-RULES.md, R-018 A).
-- WCD-REQ-008 · Artículos que faltan en el conteo de inventario (R-017 A, en análisis).
--
-- Traslado: DTE1 le manda una joya PARA VENTA a DTE4.
--   Al entregar   el artículo sale de DTE1 y queda en camino: ninguna de las dos sedes lo puede vender, separar ni dar de baja.
--   Al recibir    DTE4 marca lo que llegó y desde ahí lo vende o lo separa: la plata y la factura quedan en DTE4.
--   Si no llega   lo que no se marca sigue en camino, con la novedad escrita, hasta que aparezca o DTE1 anule la entrega.
--   La compra no cambia: conserva su sede, su número, sus fotos y su historia en DTE1. Solo se anota dónde está.
--   No mueve dinero entre las sedes ni calcula ganancia: esa regla no está definida (pregunta 065).
--
-- Faltante: los artículos sin contar del último conteo cerrado de cada sede quedan pendientes hasta que un administrador
--   escribe la explicación. Es seguimiento: no cambia el conteo de la aplicación móvil, no bloquea ventas, no saca el
--   artículo del inventario ni le cobra a nadie. Si el siguiente conteo lo encuentra, deja de estar pendiente.
--
-- Agrega tres tablas, dos vistas, funciones, dos disparadores, un ajuste y dos menús. Cambia tres funciones de dipei, solo
-- para los artículos trasladados: fn_separado_nuevo y fn_abono_nuevo (los deja separar donde están) y fn_nuevo_inventario
-- (cada sede cuenta lo que tiene). Sin traslados dan lo mismo que antes. Si se vuelve a aplicar un archivo que cree alguna
-- de esas tres, hay que aplicar este otra vez.
-- Requiere 2026-12_reglas_caja_bajas_permisos.sql y 2026-12_prorrogas_entre_sedes.sql. Idempotente. Como postgres.
-- Aplicada solo en la base de laboratorio. Producción: requiere autorización del dueño.
-- Reversión: UPDATE dipei.menu SET menu_estado = false WHERE menu_id IN (157, 158); los artículos que estén fuera de su sede
-- se devuelven antes por la misma pantalla.

SET client_encoding TO 'UTF8';
BEGIN;

DO $$
BEGIN
	IF to_regprocedure('dipei.fn_usuario_administrador(integer)') IS NULL OR to_regprocedure('dipei.fn_sede_nombre(integer)') IS NULL THEN
		RAISE EXCEPTION 'Falta una migración: aplique primero 2026-12_prorrogas_entre_sedes.sql y 2026-12_reglas_caja_bajas_permisos.sql';
	END IF;
END
$$;

-- ---------------------------------------------------------------------------------------------------------------------
-- 1. Traslado de artículos
-- ---------------------------------------------------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS dipei.articulo_traslado (
	traslado_id         serial PRIMARY KEY,                                         -- número del traslado
	fk_negocio_entrega  integer NOT NULL REFERENCES dipei.negocio (negocio_id),     -- sede que lo tenía
	fk_negocio_recibe   integer NOT NULL REFERENCES dipei.negocio (negocio_id),
	mensajero           varchar(80) NOT NULL,
	observacion         varchar(200),
	fk_usuario_entrega  integer NOT NULL REFERENCES dipei.usuario (usuario_id),
	entregado           timestamptz NOT NULL DEFAULT now(),
	CONSTRAINT articulo_traslado_distintas_ck CHECK (fk_negocio_entrega <> fk_negocio_recibe)
);
CREATE INDEX IF NOT EXISTS ix_articulo_traslado_entrega ON dipei.articulo_traslado (fk_negocio_entrega);
CREATE INDEX IF NOT EXISTS ix_articulo_traslado_recibe ON dipei.articulo_traslado (fk_negocio_recibe);
COMMENT ON TABLE dipei.articulo_traslado IS 'Entrega de artículos a otra sede (WCD-REQ-007). Solo la escribe fn_articulos_entregar.';

CREATE TABLE IF NOT EXISTS dipei.articulo_traslado_detalle (
	detalle_id          serial PRIMARY KEY,
	fk_traslado         integer NOT NULL REFERENCES dipei.articulo_traslado (traslado_id),
	fk_compra           integer NOT NULL REFERENCES dipei.compra (compra_id),
	estado              varchar(10) NOT NULL DEFAULT 'TRANSITO' CHECK (estado IN ('TRANSITO', 'RECIBIDO', 'DEVUELTO')),
	vigente             boolean NOT NULL DEFAULT true,                              -- dice dónde está hoy; false = historia o ya volvió a su sede
	fk_anterior         integer REFERENCES dipei.articulo_traslado_detalle (detalle_id), -- de dónde venía, si no estaba en su sede
	valor_compra        numeric(16,2) NOT NULL,                                     -- costo el día de la entrega
	novedad             varchar(200),                                               -- por qué no llegó
	novedad_fecha       timestamptz,
	fk_usuario_cierra   integer REFERENCES dipei.usuario (usuario_id),              -- quien recibió o anuló
	cerrado             timestamptz,
	nota                varchar(200),
	CONSTRAINT articulo_traslado_detalle_uk UNIQUE (fk_traslado, fk_compra),
	CONSTRAINT articulo_traslado_detalle_cierre_ck CHECK ((estado = 'TRANSITO') = (cerrado IS NULL) AND (cerrado IS NULL) = (fk_usuario_cierra IS NULL)),
	CONSTRAINT articulo_traslado_detalle_vigente_ck CHECK (CASE estado WHEN 'TRANSITO' THEN vigente WHEN 'DEVUELTO' THEN NOT vigente ELSE true END)
);
CREATE UNIQUE INDEX IF NOT EXISTS ux_articulo_traslado_vigente ON dipei.articulo_traslado_detalle (fk_compra) WHERE vigente;
CREATE INDEX IF NOT EXISTS ix_articulo_traslado_compra ON dipei.articulo_traslado_detalle (fk_compra);
COMMENT ON TABLE dipei.articulo_traslado_detalle IS 'Artículos de cada traslado. La fila vigente dice dónde está hoy el artículo; sin fila vigente está en la sede de su compra.';

DO $$
DECLARE t record;
BEGIN
	FOR t IN SELECT * FROM (VALUES ('articulo_traslado', 'traslado_id'), ('articulo_traslado_detalle', 'detalle_id')) v (tabla, llave) LOOP
		EXECUTE format('DROP TRIGGER IF EXISTS tr_auditoria_insert ON dipei.%I', t.tabla);
		EXECUTE format('DROP TRIGGER IF EXISTS tr_auditoria_update ON dipei.%I', t.tabla);
		EXECUTE format('CREATE TRIGGER tr_auditoria_insert AFTER INSERT ON dipei.%I FOR EACH ROW EXECUTE FUNCTION dipei.fn_auditoria(%L, '''')', t.tabla, t.llave);
		EXECUTE format('CREATE TRIGGER tr_auditoria_update AFTER UPDATE ON dipei.%I FOR EACH ROW EXECUTE FUNCTION dipei.fn_auditoria(%L, '''')', t.tabla, t.llave);
	END LOOP;
	-- Una sede de solo consulta ni entrega ni recibe artículos
	IF to_regprocedure('dipei.fn_negocio_solo_consulta()') IS NOT NULL THEN
		DROP TRIGGER IF EXISTS tr_negocio_solo_consulta ON dipei.articulo_traslado;
		DROP TRIGGER IF EXISTS tr_negocio_solo_consulta_recibe ON dipei.articulo_traslado;
		CREATE TRIGGER tr_negocio_solo_consulta BEFORE INSERT ON dipei.articulo_traslado FOR EACH ROW EXECUTE FUNCTION dipei.fn_negocio_solo_consulta('fk_negocio_entrega');
		CREATE TRIGGER tr_negocio_solo_consulta_recibe BEFORE INSERT ON dipei.articulo_traslado FOR EACH ROW EXECUTE FUNCTION dipei.fn_negocio_solo_consulta('fk_negocio_recibe');
	END IF;
END
$$;

-- Artículos que hoy no están en la sede de su compra. sede NULL = en camino.
CREATE OR REPLACE VIEW dipei.articulo_fuera AS
	SELECT d.fk_compra, CASE WHEN d.estado = 'RECIBIDO' THEN t.fk_negocio_recibe END AS sede, d.fk_traslado, d.detalle_id,
	       t.fk_negocio_entrega, t.fk_negocio_recibe
	  FROM dipei.articulo_traslado_detalle d JOIN dipei.articulo_traslado t ON t.traslado_id = d.fk_traslado
	 WHERE d.vigente;

-- Sede de la compra si el artículo está hoy en la sede que pregunta; NULL si está en otra o en camino.
CREATE OR REPLACE FUNCTION dipei.fn_articulo_dueno(compra integer, sede integer)
 RETURNS integer
 LANGUAGE sql
 STABLE
AS $function$
	SELECT c.fk_negocio FROM dipei.compra c LEFT JOIN dipei.articulo_fuera f ON f.fk_compra = c.compra_id
	 WHERE c.compra_id = $1 AND CASE WHEN f.fk_compra IS NULL THEN c.fk_negocio ELSE f.sede END = $2;
$function$;

CREATE OR REPLACE FUNCTION dipei.fn_articulos_entregar(compras integer[], entrega integer, recibe integer, usuario integer, mensajero varchar, observacion varchar)
 RETURNS integer
 LANGUAGE plpgsql
 SECURITY DEFINER
 SET search_path = dipei, pg_temp
AS $function$
DECLARE
	id       integer;
	anterior integer;
	cx       dipei.compra;
	pedidos  integer = (SELECT count(DISTINCT x) FROM unnest($1) x);
	vistos   integer = 0;
BEGIN
	-- WCD-REQ-018 (R-076): el traslado nace apagado (menú 157). Apagado, solo se puede devolver un artículo a la sede que lo compró
	IF NOT EXISTS (SELECT 1 FROM dipei.menu m WHERE m.menu_id = 157 AND m.menu_estado)
	   AND (pedidos = 0 OR EXISTS (SELECT 1 FROM dipei.compra c WHERE c.compra_id = ANY ($1) AND c.fk_negocio IS DISTINCT FROM $3)) THEN
		RAISE EXCEPTION 'DL: El traslado de artículos está apagado: cada sede vende lo que ella misma compró.' USING ERRCODE = 'P0001';
	END IF;
	IF pedidos = 0 OR pedidos > 100 THEN
		RAISE EXCEPTION 'DL: Marque los artículos que va a entregar (máximo 100 por entrega).' USING ERRCODE = 'P0001';
	END IF;
	IF $2 IS NULL OR $3 IS NULL OR $2 = $3 OR NOT EXISTS (SELECT 1 FROM dipei.negocio n WHERE n.negocio_id = $3 AND n.negocio_estado) THEN
		RAISE EXCEPTION 'DL: Elija la sede que va a recibir los artículos.' USING ERRCODE = 'P0001';
	END IF;
	IF length(btrim(COALESCE($5, ''))) < 3 THEN
		RAISE EXCEPTION 'DL: Escriba quién lleva los artículos.' USING ERRCODE = 'P0001';
	END IF;
	INSERT INTO dipei.articulo_traslado (fk_negocio_entrega, fk_negocio_recibe, mensajero, observacion, fk_usuario_entrega)
	VALUES ($2, $3, left(btrim($5), 80), left(NULLIF(btrim($6), ''), 200), $4) RETURNING traslado_id INTO id;
	-- Bloqueados en orden: nadie los vende mientras se registra la entrega
	FOR cx IN SELECT c.* FROM dipei.compra c WHERE c.compra_id = ANY ($1) ORDER BY c.compra_id FOR UPDATE LOOP
		vistos = vistos + 1;
		IF dipei.fn_articulo_dueno(cx.compra_id, $2) IS NULL THEN
			RAISE EXCEPTION 'DL: El artículo % no está en esta sede. Actualice la pantalla.', cx.compra_compra USING ERRCODE = 'P0001';
		END IF;
		IF cx.fk_tipo_compra NOT IN (2, 5) OR cx.fk_estado_compra <> 3 OR NOT cx.compra_estado THEN
			RAISE EXCEPTION 'DL: El artículo % ya no está para la venta: no se puede trasladar.', cx.compra_compra USING ERRCODE = 'P0001';
		END IF;
		IF EXISTS (SELECT 1 FROM dipei.peticion p WHERE p.peticion_tipo = 'baja_articulo' AND p.peticion_estado = 'pendiente'
		            AND p.peticion_datos::jsonb ->> 'compra_id' = cx.compra_id::text) THEN
			RAISE EXCEPTION 'DL: El artículo % tiene una baja por aprobar: espere la respuesta antes de trasladarlo.', cx.compra_compra USING ERRCODE = 'P0001';
		END IF;
		anterior = NULL;
		UPDATE dipei.articulo_traslado_detalle d SET vigente = false WHERE d.fk_compra = cx.compra_id AND d.vigente RETURNING d.detalle_id INTO anterior;
		INSERT INTO dipei.articulo_traslado_detalle (fk_traslado, fk_compra, fk_anterior, valor_compra)
		VALUES (id, cx.compra_id, anterior, COALESCE(cx.compra_valactual, 0));
	END LOOP;
	IF vistos <> pedidos THEN
		RAISE EXCEPTION 'DL: Uno de los artículos no existe. Actualice la pantalla.' USING ERRCODE = 'P0001';
	END IF;
	RETURN id;
END;
$function$;

-- compras: los que llegaron. Los demás siguen en camino con la novedad. Devuelve cuántos quedan en camino.
CREATE OR REPLACE FUNCTION dipei.fn_articulos_recibir(traslado integer, recibe integer, usuario integer, compras integer[], nota varchar)
 RETURNS integer
 LANGUAGE plpgsql
 SECURITY DEFINER
 SET search_path = dipei, pg_temp
AS $function$
DECLARE
	recibidos integer;
	faltan    integer;
	texto     varchar = left(NULLIF(btrim($5), ''), 200);
BEGIN
	PERFORM 1 FROM dipei.articulo_traslado t WHERE t.traslado_id = $1 AND t.fk_negocio_recibe = $2 FOR UPDATE;
	IF NOT FOUND THEN
		RAISE EXCEPTION 'DL: Ese traslado no viene para esta sede.' USING ERRCODE = 'P0001';
	END IF;
	IF NOT EXISTS (SELECT 1 FROM dipei.articulo_traslado_detalle d WHERE d.fk_traslado = $1 AND d.estado = 'TRANSITO') THEN
		RAISE EXCEPTION 'DL: Ese traslado ya no tiene artículos en camino. Actualice la pantalla.' USING ERRCODE = 'P0001';
	END IF;
	IF EXISTS (SELECT 1 FROM unnest($4) x WHERE NOT EXISTS (SELECT 1 FROM dipei.articulo_traslado_detalle d
	            WHERE d.fk_traslado = $1 AND d.fk_compra = x AND d.estado = 'TRANSITO')) THEN
		RAISE EXCEPTION 'DL: Uno de los artículos marcados ya no viene en camino. Actualice la pantalla.' USING ERRCODE = 'P0001';
	END IF;
	-- Si vuelve a la sede de su compra, deja de estar fuera
	UPDATE dipei.articulo_traslado_detalle d
	   SET estado = 'RECIBIDO', fk_usuario_cierra = $3, cerrado = now(), nota = texto, vigente = (c.fk_negocio <> $2)
	  FROM dipei.compra c
	 WHERE c.compra_id = d.fk_compra AND d.fk_traslado = $1 AND d.estado = 'TRANSITO' AND d.fk_compra = ANY ($4);
	GET DIAGNOSTICS recibidos = ROW_COUNT;
	SELECT count(*) INTO faltan FROM dipei.articulo_traslado_detalle d WHERE d.fk_traslado = $1 AND d.estado = 'TRANSITO';
	IF faltan > 0 THEN
		IF length(COALESCE(texto, '')) < 10 THEN
			RAISE EXCEPTION 'DL: No marcó todos los artículos: escriba qué pasó con los que no llegaron (mínimo 10 letras).' USING ERRCODE = 'P0001';
		END IF;
		UPDATE dipei.articulo_traslado_detalle d SET novedad = texto, novedad_fecha = now() WHERE d.fk_traslado = $1 AND d.estado = 'TRANSITO';
	END IF;
	RETURN faltan;
END;
$function$;

-- La sede que entregó anula lo que sigue en camino: el artículo vuelve a donde estaba. Devuelve cuántos volvieron.
CREATE OR REPLACE FUNCTION dipei.fn_articulos_anular_entrega(traslado integer, entrega integer, usuario integer, motivo varchar)
 RETURNS integer
 LANGUAGE plpgsql
 SECURITY DEFINER
 SET search_path = dipei, pg_temp
AS $function$
DECLARE
	vuelven integer;
BEGIN
	IF length(btrim(COALESCE($4, ''))) < 10 THEN
		RAISE EXCEPTION 'DL: Escriba el motivo (mínimo 10 letras).' USING ERRCODE = 'P0001';
	END IF;
	PERFORM 1 FROM dipei.articulo_traslado t WHERE t.traslado_id = $1 AND t.fk_negocio_entrega = $2 FOR UPDATE;
	IF NOT FOUND THEN
		RAISE EXCEPTION 'DL: Solo la sede que entregó puede anular la entrega.' USING ERRCODE = 'P0001';
	END IF;
	UPDATE dipei.articulo_traslado_detalle d SET estado = 'DEVUELTO', vigente = false, fk_usuario_cierra = $3, cerrado = now(), nota = left(btrim($4), 200)
	 WHERE d.fk_traslado = $1 AND d.estado = 'TRANSITO';
	GET DIAGNOSTICS vuelven = ROW_COUNT;
	IF vuelven = 0 THEN
		RAISE EXCEPTION 'DL: Ese traslado ya no tiene artículos en camino: la otra sede los recibió. Si están mal, que los devuelva con otra entrega.' USING ERRCODE = 'P0001';
	END IF;
	UPDATE dipei.articulo_traslado_detalle a SET vigente = true
	  FROM dipei.articulo_traslado_detalle d WHERE d.fk_traslado = $1 AND d.estado = 'DEVUELTO' AND a.detalle_id = d.fk_anterior;
	RETURN vuelven;
END;
$function$;

-- Protecciones: valen para CodeIgniter, Laravel y cualquier otra entrada. No tocan los artículos que están en su sede.
CREATE OR REPLACE FUNCTION dipei.fn_articulo_fuera_estado()
 RETURNS trigger
 LANGUAGE plpgsql
AS $function$
DECLARE f dipei.articulo_fuera;
BEGIN
	SELECT * INTO f FROM dipei.articulo_fuera x WHERE x.fk_compra = NEW.compra_id;
	IF FOUND THEN
		IF f.sede IS NULL THEN
			RAISE EXCEPTION 'DL: El artículo % va en camino a %. Se puede usar cuando confirmen que llegó (traslado %).', NEW.compra_compra, dipei.fn_sede_nombre(f.fk_negocio_recibe), f.fk_traslado USING ERRCODE = 'P0001';
		ELSIF NEW.fk_estado_compra NOT IN (4, 5) THEN
			RAISE EXCEPTION 'DL: El artículo % está en %. Primero hay que devolverlo a su sede.', NEW.compra_compra, dipei.fn_sede_nombre(f.sede) USING ERRCODE = 'P0001';
		END IF;
	END IF;
	RETURN NEW;
END;
$function$;
DROP TRIGGER IF EXISTS tr_articulo_fuera ON dipei.compra;
CREATE TRIGGER tr_articulo_fuera BEFORE UPDATE OF fk_estado_compra ON dipei.compra
	FOR EACH ROW WHEN (OLD.fk_estado_compra = 3 AND NEW.fk_estado_compra IS DISTINCT FROM 3) EXECUTE FUNCTION dipei.fn_articulo_fuera_estado();

-- Lo vende la sede que lo tiene. Va en el detalle porque una venta lleva varios artículos.
CREATE OR REPLACE FUNCTION dipei.fn_articulo_fuera_venta()
 RETURNS trigger
 LANGUAGE plpgsql
AS $function$
DECLARE f dipei.articulo_fuera;
BEGIN
	SELECT * INTO f FROM dipei.articulo_fuera x WHERE x.fk_compra = NEW.fk_compra;
	IF FOUND AND f.sede IS DISTINCT FROM (SELECT r.fk_negocio FROM dipei.retiro r WHERE r.retiro_id = NEW.fk_retiro) THEN
		RAISE EXCEPTION 'DL: El artículo % no está en esta sede: % (traslado %).', NEW.cod_compra,
			CASE WHEN f.sede IS NULL THEN 'va en camino a ' ELSE 'lo tiene ' END || dipei.fn_sede_nombre(f.fk_negocio_recibe), f.fk_traslado USING ERRCODE = 'P0001';
	END IF;
	RETURN NEW;
END;
$function$;
DROP TRIGGER IF EXISTS tr_articulo_fuera ON dipei.retiro_detalle;
CREATE TRIGGER tr_articulo_fuera BEFORE INSERT ON dipei.retiro_detalle FOR EACH ROW EXECUTE FUNCTION dipei.fn_articulo_fuera_venta();

-- Separar y abonar en la sede que tiene el artículo. Se cambia una sola condición de cada función; si el texto no es el
-- esperado se detiene todo, para no dejar una versión a medias.
DO $$
DECLARE
	r     record;
	texto text;
BEGIN
	FOR r IN SELECT * FROM (VALUES
		('fn_separado_nuevo', 'c.fk_negocio = negocio', 'c.fk_negocio = dipei.fn_articulo_dueno(compraid, negocio)'),
		('fn_abono_nuevo', 'fn_compra_bloquear(compraid, negocio,', 'fn_compra_bloquear(compraid, COALESCE(dipei.fn_articulo_dueno(compraid, negocio), negocio),')) v (funcion, antes, despues) LOOP
		SELECT pg_get_functiondef(p.oid) INTO STRICT texto FROM pg_proc p WHERE p.pronamespace = 'dipei'::regnamespace AND p.proname = r.funcion;
		CONTINUE WHEN strpos(texto, 'fn_articulo_dueno') > 0;
		IF (length(texto) - length(replace(texto, r.antes, ''))) / length(r.antes) <> 1 THEN
			RAISE EXCEPTION 'dipei.% no es la versión esperada: no se cambió nada.', r.funcion;
		END IF;
		EXECUTE replace(texto, r.antes, r.despues);
	END LOOP;
END
$$;

-- Cada sede cuenta lo que tiene: no lo que mandó a otra sede ni lo que va en camino
CREATE OR REPLACE FUNCTION dipei.fn_nuevo_inventario(usu integer, nego integer)
 RETURNS integer
 LANGUAGE plpgsql
AS $function$
DECLARE inv integer;
BEGIN
	INSERT INTO dipei.inventario (fk_negocio, fk_usuario) VALUES (nego, usu) RETURNING inventario_id INTO inv;
	INSERT INTO dipei.inventario_detalle (fk_inventario, fk_compra, fk_compra_estado, fk_compra_tipo)
	SELECT inv, c.compra_id, c.fk_estado_compra, c.fk_tipo_compra
	  FROM dipei.compra c
	 WHERE c.fk_estado_compra IN (1, 3, 5, 8) AND c.compra_estado AND c.fk_negocio = nego
	   AND NOT EXISTS (SELECT 1 FROM dipei.articulo_fuera f WHERE f.fk_compra = c.compra_id)
	UNION ALL
	SELECT inv, c.compra_id, c.fk_estado_compra, c.fk_tipo_compra
	  FROM dipei.articulo_fuera f JOIN dipei.compra c ON c.compra_id = f.fk_compra
	 WHERE f.sede = nego AND c.fk_estado_compra IN (1, 3, 5, 8) AND c.compra_estado;
	RETURN inv;
END;
$function$;

-- ---------------------------------------------------------------------------------------------------------------------
-- 2. Artículos que faltan
-- ---------------------------------------------------------------------------------------------------------------------
-- Bitácora: solo se agrega. El último CIERRE o REABRE de un artículo del conteo dice si sigue pendiente.
CREATE TABLE IF NOT EXISTS dipei.inventario_seguimiento (
	seguimiento_id  serial PRIMARY KEY,
	fk_invdetalle   integer NOT NULL REFERENCES dipei.inventario_detalle (invdetalle_id),
	tipo            varchar(6) NOT NULL CHECK (tipo IN ('NOTA', 'CIERRE', 'REABRE')),
	resultado       varchar(12) CHECK (resultado IN ('APARECIO', 'EXPLICADO', 'NO_APARECE')),
	explica         varchar(80),                                        -- quién dio la explicación
	texto           varchar(500) NOT NULL,
	fk_usuario      integer NOT NULL REFERENCES dipei.usuario (usuario_id),
	fecha           timestamptz NOT NULL DEFAULT now(),
	CONSTRAINT inventario_seguimiento_cierre_ck CHECK ((tipo = 'CIERRE') = (resultado IS NOT NULL) AND (tipo = 'CIERRE') = (explica IS NOT NULL))
);
CREATE INDEX IF NOT EXISTS ix_inventario_seguimiento_detalle ON dipei.inventario_seguimiento (fk_invdetalle, seguimiento_id);
COMMENT ON TABLE dipei.inventario_seguimiento IS 'Qué se averiguó de cada artículo que faltó en un conteo (WCD-REQ-008). Solo la escribe fn_faltante_registrar.';
DROP TRIGGER IF EXISTS tr_auditoria_insert ON dipei.inventario_seguimiento;
CREATE TRIGGER tr_auditoria_insert AFTER INSERT ON dipei.inventario_seguimiento FOR EACH ROW EXECUTE FUNCTION dipei.fn_auditoria('seguimiento_id', '');

-- Faltantes del último conteo cerrado de cada sede. cierre_id NULL = pendiente.
CREATE OR REPLACE VIEW dipei.inventario_faltante AS
	SELECT d.invdetalle_id, d.fk_inventario, i.fk_negocio, i.inv_fecha_cierre, d.fk_compra, d.fk_compra_estado, d.fk_compra_tipo,
	       CASE WHEN s.tipo = 'CIERRE' THEN s.seguimiento_id END AS cierre_id
	  FROM (SELECT DISTINCT ON (x.fk_negocio) x.inventario_id, x.fk_negocio, x.inv_fecha_cierre FROM dipei.inventario x
	         WHERE x.inv_estado ORDER BY x.fk_negocio, x.inv_fecha_cierre DESC NULLS LAST, x.inventario_id DESC) i
	  JOIN dipei.inventario_detalle d ON d.fk_inventario = i.inventario_id AND NOT d.invdetalle_estado
	  LEFT JOIN LATERAL (SELECT q.tipo, q.seguimiento_id FROM dipei.inventario_seguimiento q
	                      WHERE q.fk_invdetalle = d.invdetalle_id AND q.tipo <> 'NOTA' ORDER BY q.seguimiento_id DESC LIMIT 1) s ON true;

-- NOTA la escribe cualquiera con la pantalla; CIERRE y REABRE, solo un administrador.
CREATE OR REPLACE FUNCTION dipei.fn_faltante_registrar(usuario integer, invdetalle integer, tipo varchar, resultado varchar, explica varchar, texto varchar)
 RETURNS integer
 LANGUAGE plpgsql
 SECURITY DEFINER
 SET search_path = dipei, pg_temp
AS $function$
DECLARE
	f  dipei.inventario_faltante;
	id integer;
BEGIN
	PERFORM 1 FROM dipei.inventario_detalle d WHERE d.invdetalle_id = $2 FOR UPDATE;
	SELECT * INTO f FROM dipei.inventario_faltante x WHERE x.invdetalle_id = $2;
	IF NOT FOUND THEN
		RAISE EXCEPTION 'DL: Ese artículo ya no está en los faltantes del último conteo. Actualice la pantalla.' USING ERRCODE = 'P0001';
	END IF;
	IF $3 IN ('CIERRE', 'REABRE') AND NOT dipei.fn_usuario_administrador($1) THEN
		RAISE EXCEPTION 'DL: Solo un administrador puede cerrar o volver a abrir un faltante.' USING ERRCODE = 'P0001';
	END IF;
	IF $3 = 'REABRE' AND f.cierre_id IS NULL OR $3 <> 'REABRE' AND f.cierre_id IS NOT NULL THEN
		RAISE EXCEPTION 'DL: Otra persona ya cambió este faltante. Actualice la pantalla.' USING ERRCODE = 'P0001';
	END IF;
	IF length(btrim(COALESCE($6, ''))) < 10 THEN
		RAISE EXCEPTION 'DL: Escriba qué pasó (mínimo 10 letras).' USING ERRCODE = 'P0001';
	END IF;
	IF $3 = 'CIERRE' AND ($4 IS NULL OR $4 NOT IN ('APARECIO', 'EXPLICADO', 'NO_APARECE') OR length(btrim(COALESCE($5, ''))) < 3) THEN
		RAISE EXCEPTION 'DL: Elija qué pasó con el artículo y escriba quién dio la explicación.' USING ERRCODE = 'P0001';
	END IF;
	INSERT INTO dipei.inventario_seguimiento (fk_invdetalle, tipo, resultado, explica, texto, fk_usuario)
	VALUES ($2, $3, CASE WHEN $3 = 'CIERRE' THEN $4 END, CASE WHEN $3 = 'CIERRE' THEN left(btrim($5), 80) END, left(btrim($6), 500), $1)
	RETURNING seguimiento_id INTO id;
	RETURN id;
END;
$function$;

INSERT INTO dipei.configuracion (clave, grupo, orden, nombre, descripcion, tipo, valor, valor_defecto, minimo, maximo, unidad)
VALUES ('conteo_inventario_dias', 'operaciones', 11, 'Cada cuántos días contar el inventario',
	'Si pasan más días sin cerrar un conteo, la pantalla Artículos que Faltan lo recuerda. Es solo un aviso: no bloquea nada. Con 0 no avisa.',
	'entero', '30', '30', 0, 365, 'días')
ON CONFLICT (clave) DO UPDATE SET nombre = EXCLUDED.nombre, descripcion = EXCLUDED.descripcion, minimo = EXCLUDED.minimo, maximo = EXCLUDED.maximo;

-- ---------------------------------------------------------------------------------------------------------------------
-- 3. Menús y permisos. 157: quien vende compra directa (17 o 18). 158: quien ve los conteos (87).
-- WCD-REQ-018 (R-076): 157 nace apagado, como el programa original. Encenderlo exige una decisión nueva con el contador:
-- UPDATE dipei.menu SET menu_estado = true WHERE menu_id = 157; repetir este archivo conserva como esté.
-- ---------------------------------------------------------------------------------------------------------------------
INSERT INTO dipei.menu (menu_id, menu_id_padre, menu_orden, menu_nombre, menu_referencia, menu_icono, menu_estado, menu_nivel, menu_nombre_largo, menu_link)
VALUES (157, 59, 7, 'Traslado de Artículos', 'traslado_articulos', 'fa fa-truck', false, 2, 'Mover artículos entre sedes: entregar y recibir', true),
       (158, 59, 8, 'Artículos que Faltan', 'faltantes_inventario', 'fa fa-magnifying-glass', true, 2, 'Artículos que faltaron en el último conteo', true)
ON CONFLICT (menu_id) DO UPDATE SET menu_nombre = EXCLUDED.menu_nombre, menu_referencia = EXCLUDED.menu_referencia, menu_icono = EXCLUDED.menu_icono, menu_nombre_largo = EXCLUDED.menu_nombre_largo;
SELECT setval('dipei.menu_id_seq', GREATEST((SELECT max(menu_id) FROM dipei.menu), (SELECT last_value FROM dipei.menu_id_seq)));

CREATE OR REPLACE FUNCTION pg_temp.dar_permiso(perfiles integer[], pos integer) RETURNS void LANGUAGE sql AS $f$
	UPDATE dipei.perfil
	   SET perfil_control = overlay(rpad(perfil_control, GREATEST(length(perfil_control), pos), '0') PLACING '1' FROM pos FOR 1)
	 WHERE perfil_id = ANY (perfiles)
	   AND substr(rpad(perfil_control, pos, '0'), pos, 1) <> '1';
$f$;
-- Los menús padre (57 Informes y 59 Inventario) solo se abren a quien recibe una opción de adentro
SELECT pg_temp.dar_permiso(ARRAY(SELECT perfil_id FROM dipei.perfil WHERE '1' IN (substr(perfil_control, 17, 1), substr(perfil_control, 18, 1))), p) FROM unnest(ARRAY[57, 59, 157]) p;
SELECT pg_temp.dar_permiso(ARRAY(SELECT perfil_id FROM dipei.perfil WHERE substr(perfil_control, 87, 1) = '1'), 158);

REVOKE EXECUTE ON FUNCTION dipei.fn_articulos_entregar(integer[], integer, integer, integer, varchar, varchar), dipei.fn_articulos_recibir(integer, integer, integer, integer[], varchar),
	dipei.fn_articulos_anular_entrega(integer, integer, integer, varchar), dipei.fn_faltante_registrar(integer, integer, varchar, varchar, varchar, varchar) FROM PUBLIC;
DO $$
DECLARE r record;
BEGIN
	FOR r IN SELECT DISTINCT grantee FROM information_schema.role_table_grants
	          WHERE table_schema = 'dipei' AND table_name = 'prorroga' AND privilege_type = 'INSERT' AND grantee NOT IN ('PUBLIC', current_user)
	            AND grantee NOT LIKE '%\_dueno' LOOP
		EXECUTE format('REVOKE ALL ON dipei.articulo_traslado, dipei.articulo_traslado_detalle, dipei.inventario_seguimiento, dipei.articulo_fuera, dipei.inventario_faltante FROM %I', r.grantee);
		EXECUTE format('GRANT SELECT ON dipei.articulo_traslado, dipei.articulo_traslado_detalle, dipei.inventario_seguimiento, dipei.articulo_fuera, dipei.inventario_faltante TO %I', r.grantee);
		EXECUTE format('GRANT EXECUTE ON FUNCTION dipei.fn_articulo_dueno(integer, integer), dipei.fn_articulo_fuera_estado(), dipei.fn_articulo_fuera_venta(), dipei.fn_nuevo_inventario(integer, integer),
			dipei.fn_articulos_entregar(integer[], integer, integer, integer, varchar, varchar), dipei.fn_articulos_recibir(integer, integer, integer, integer[], varchar),
			dipei.fn_articulos_anular_entrega(integer, integer, integer, varchar), dipei.fn_faltante_registrar(integer, integer, varchar, varchar, varchar, varchar) TO %I', r.grantee);
	END LOOP;
END
$$;

COMMIT;
