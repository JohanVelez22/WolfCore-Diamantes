-- WCD-FIN-008 · Prórrogas pagadas en otra sede (respuesta Q-03 B del dueño: la plata queda donde se pagó y se cuadra
-- con un ingreso y un egreso entre las cajas).
--
-- Ejemplo: un cliente de DTE1 paga $100.000 de prórroga en DTE4.
--   Al pagar      DTE1: prórroga +100.000 (con su factura) y egreso 130 −100.000 → la caja de DTE1 no cambia.
--                 DTE4: ingreso 128 +100.000 con el medio de pago real → la plata está en DTE4, pero es de DTE1.
--   Al entregar   DTE4: egreso 127 −100.000. La plata va con el mensajero (en tránsito, WCD-FIN-009).
--   Al recibir    DTE1: ingreso 129 +100.000. Conciliado: ya nadie debe. Si llega menos, solo entra lo contado y lo que
--                 falta queda como diferencia hasta que aparezca o un administrador la cierre.
--   Por banco     (WCD-FIN-011, R-003) La cuenta del banco es una sola para todas las sedes: lo pagado por banco queda en la
--                 prórroga de DTE1, sin movimientos ni deuda, y solo se anota dónde se pagó. En un pago mixto se mueve y se
--                 debe únicamente el efectivo.
--   Si falta      (WCD-FIN-012, R-002) Un administrador puede cerrar la diferencia con motivo y responsable. No mueve plata
--                 ni le cobra a nadie. Si después aparece el dinero, se recibe igual.
-- Los cuatro conceptos (127 a 130) ya existían; aquí se registran solos y quedan amarrados en dipei.prorroga_sede.
--
-- Solo agrega objetos. Se puede ejecutar varias veces; si ya estaba la primera versión (un solo botón de confirmar), la
-- actualiza y conserva lo registrado. Se apaga con dipei.configuracion prorroga_entre_sedes = 0.
-- Uso: psql -v ON_ERROR_STOP=1 -d <base> -f database/sql/2026-12_prorrogas_entre_sedes.sql
-- El archivo está en UTF-8; en Windows psql asume otra codificación y dañaría las tildes.
SET client_encoding TO 'UTF8';
BEGIN;

CREATE TABLE IF NOT EXISTS dipei.prorroga_sede (
	prorroga_sede_id      serial PRIMARY KEY,
	fk_prorroga           integer NOT NULL UNIQUE REFERENCES dipei.prorroga (prorroga_id),
	fk_compra             integer NOT NULL REFERENCES dipei.compra (compra_id),
	fk_negocio_dueno      integer NOT NULL REFERENCES dipei.negocio (negocio_id),   -- sede del contrato
	fk_negocio_recibe     integer NOT NULL REFERENCES dipei.negocio (negocio_id),   -- sede que tiene la plata
	valor                 numeric(16,2) NOT NULL CHECK (valor > 0),
	estado                varchar(10) NOT NULL DEFAULT 'PENDIENTE' CHECK (estado IN ('PENDIENTE', 'ENTREGADA', 'ANULADA')),
	grupo                 uuid NOT NULL,
	fecha_pago            date NOT NULL,
	fk_usuario_pago       integer NOT NULL REFERENCES dipei.usuario (usuario_id),
	creado                timestamptz NOT NULL DEFAULT now(),
	fk_movimiento_recibe  integer NOT NULL REFERENCES dipei.movimiento (movimiento_id),  -- 128, ingreso en la que recibe
	fk_movimiento_dueno   integer NOT NULL REFERENCES dipei.movimiento (movimiento_id),  -- 130, egreso en la dueña
	fecha_entrega         date,
	fk_usuario_entrega    integer REFERENCES dipei.usuario (usuario_id),
	entregado             timestamptz,
	fk_movimiento_entrega integer REFERENCES dipei.movimiento (movimiento_id),           -- 127, egreso en la que recibe
	fk_movimiento_llegada integer REFERENCES dipei.movimiento (movimiento_id),           -- 129, ingreso en la dueña
	CONSTRAINT prorroga_sede_distintas CHECK (fk_negocio_dueno <> fk_negocio_recibe),
	CONSTRAINT prorroga_sede_entrega CHECK (estado <> 'ENTREGADA' OR (fk_movimiento_entrega IS NOT NULL AND fk_movimiento_llegada IS NOT NULL
		AND fecha_entrega IS NOT NULL AND fk_usuario_entrega IS NOT NULL))
);
CREATE INDEX IF NOT EXISTS ix_prorroga_sede_dueno ON dipei.prorroga_sede (fk_negocio_dueno, estado);
CREATE INDEX IF NOT EXISTS ix_prorroga_sede_recibe ON dipei.prorroga_sede (fk_negocio_recibe, estado);

-- Traslado: una entrega al mensajero, con una o varias prórrogas de la misma sede (WCD-FIN-009)
CREATE TABLE IF NOT EXISTS dipei.traslado_sede (
	traslado_sede_id    serial PRIMARY KEY,                                              -- número único del traslado
	fk_negocio_recibe   integer NOT NULL REFERENCES dipei.negocio (negocio_id),          -- sede que cobró y entrega
	fk_negocio_dueno    integer NOT NULL REFERENCES dipei.negocio (negocio_id),          -- sede del contrato, destino
	valor               numeric(16,2) NOT NULL CHECK (valor > 0),
	estado              varchar(10) NOT NULL DEFAULT 'TRANSITO' CHECK (estado IN ('TRANSITO', 'CONCILIADO', 'DIFERENCIA', 'DEVUELTO')),
	mensajero           varchar(80) NOT NULL,
	observacion         varchar(200),
	fecha_entrega       date NOT NULL,
	fk_usuario_entrega  integer NOT NULL REFERENCES dipei.usuario (usuario_id),
	entregado           timestamptz NOT NULL DEFAULT now(),
	valor_recibido      numeric(16,2) CHECK (valor_recibido BETWEEN 0 AND valor),
	fecha_recibe        date,
	fk_usuario_recibe   integer REFERENCES dipei.usuario (usuario_id),
	recibido            timestamptz,
	nota                varchar(200),                                                     -- diferencia o motivo de la devolución
	fecha_completa      date,                                                             -- cuándo apareció lo que faltaba
	fk_usuario_completa integer REFERENCES dipei.usuario (usuario_id),
	completado          timestamptz,
	CONSTRAINT traslado_sede_distintas CHECK (fk_negocio_dueno <> fk_negocio_recibe),
	CONSTRAINT traslado_sede_recepcion CHECK ((estado IN ('CONCILIADO', 'DIFERENCIA')) = (valor_recibido IS NOT NULL)
		AND (valor_recibido IS NULL OR (fecha_recibe IS NOT NULL AND fk_usuario_recibe IS NOT NULL)))
);
CREATE INDEX IF NOT EXISTS ix_traslado_sede_dueno ON dipei.traslado_sede (fk_negocio_dueno, estado);
CREATE INDEX IF NOT EXISTS ix_traslado_sede_recibe ON dipei.traslado_sede (fk_negocio_recibe, estado);
COMMENT ON TABLE dipei.traslado_sede IS 'Entregas de dinero entre sedes con mensajero: en tránsito, conciliado o con diferencia (WCD-FIN-009).';

ALTER TABLE dipei.prorroga_sede ADD COLUMN IF NOT EXISTS fk_traslado integer REFERENCES dipei.traslado_sede (traslado_sede_id);
CREATE INDEX IF NOT EXISTS ix_prorroga_sede_traslado ON dipei.prorroga_sede (fk_traslado);
ALTER TABLE dipei.prorroga_sede DROP CONSTRAINT IF EXISTS prorroga_sede_estado_check;
ALTER TABLE dipei.prorroga_sede ADD CONSTRAINT prorroga_sede_estado_check CHECK (estado IN ('PENDIENTE', 'TRANSITO', 'DIFERENCIA', 'RESUELTA', 'ENTREGADA', 'BANCO', 'ANULADA'));

-- WCD-FIN-011: 'valor' es el efectivo que se debe entregar; 'valor_banco', lo que entró a la cuenta común. Una prórroga pagada
-- toda por banco queda en estado BANCO, con valor 0 y sin movimientos: solo dice dónde se pagó.
ALTER TABLE dipei.prorroga_sede ADD COLUMN IF NOT EXISTS valor_banco numeric(16,2) NOT NULL DEFAULT 0;
ALTER TABLE dipei.prorroga_sede ALTER COLUMN fk_movimiento_recibe DROP NOT NULL, ALTER COLUMN fk_movimiento_dueno DROP NOT NULL;
ALTER TABLE dipei.prorroga_sede DROP CONSTRAINT IF EXISTS prorroga_sede_valor_check;
ALTER TABLE dipei.prorroga_sede ADD CONSTRAINT prorroga_sede_valor_check CHECK (valor >= 0 AND valor_banco >= 0 AND valor + valor_banco > 0);
ALTER TABLE dipei.prorroga_sede DROP CONSTRAINT IF EXISTS prorroga_sede_banco;
ALTER TABLE dipei.prorroga_sede ADD CONSTRAINT prorroga_sede_banco CHECK (CASE WHEN valor = 0
	THEN estado IN ('BANCO', 'ANULADA') AND fk_movimiento_recibe IS NULL AND fk_movimiento_dueno IS NULL
	ELSE estado <> 'BANCO' AND fk_movimiento_recibe IS NOT NULL AND fk_movimiento_dueno IS NOT NULL END);

-- WCD-FIN-012: diferencia cerrada por un administrador (estado RESUELTO)
ALTER TABLE dipei.traslado_sede ADD COLUMN IF NOT EXISTS responsable varchar(80);
ALTER TABLE dipei.traslado_sede ADD COLUMN IF NOT EXISTS motivo_cierre varchar(200);
ALTER TABLE dipei.traslado_sede ADD COLUMN IF NOT EXISTS fk_usuario_resuelve integer REFERENCES dipei.usuario (usuario_id);
ALTER TABLE dipei.traslado_sede ADD COLUMN IF NOT EXISTS resuelto timestamptz;
ALTER TABLE dipei.traslado_sede DROP CONSTRAINT IF EXISTS traslado_sede_estado_check;
ALTER TABLE dipei.traslado_sede ADD CONSTRAINT traslado_sede_estado_check CHECK (estado IN ('TRANSITO', 'CONCILIADO', 'DIFERENCIA', 'RESUELTO', 'DEVUELTO'));
ALTER TABLE dipei.traslado_sede DROP CONSTRAINT IF EXISTS traslado_sede_recepcion;
ALTER TABLE dipei.traslado_sede ADD CONSTRAINT traslado_sede_recepcion CHECK ((estado IN ('CONCILIADO', 'DIFERENCIA', 'RESUELTO')) = (valor_recibido IS NOT NULL)
	AND (valor_recibido IS NULL OR (fecha_recibe IS NOT NULL AND fk_usuario_recibe IS NOT NULL)));
ALTER TABLE dipei.traslado_sede DROP CONSTRAINT IF EXISTS traslado_sede_resuelto;
ALTER TABLE dipei.traslado_sede ADD CONSTRAINT traslado_sede_resuelto CHECK (estado <> 'RESUELTO' OR (responsable IS NOT NULL AND motivo_cierre IS NOT NULL
	AND fk_usuario_resuelve IS NOT NULL AND resuelto IS NOT NULL));

-- Lo confirmado con la primera versión (sin mensajero) queda como un traslado conciliado por prórroga
DO $$
DECLARE s dipei.prorroga_sede; t integer;
BEGIN
	FOR s IN SELECT * FROM dipei.prorroga_sede WHERE estado = 'ENTREGADA' AND fk_traslado IS NULL ORDER BY prorroga_sede_id LOOP
		INSERT INTO dipei.traslado_sede (fk_negocio_recibe, fk_negocio_dueno, valor, estado, mensajero, fecha_entrega, fk_usuario_entrega, entregado,
			valor_recibido, fecha_recibe, fk_usuario_recibe, recibido)
		VALUES (s.fk_negocio_recibe, s.fk_negocio_dueno, s.valor, 'CONCILIADO', 'NO SE REGISTRÓ', s.fecha_entrega, s.fk_usuario_entrega, s.entregado,
			s.valor, s.fecha_entrega, s.fk_usuario_entrega, s.entregado) RETURNING traslado_sede_id INTO t;
		UPDATE dipei.prorroga_sede SET fk_traslado = t WHERE prorroga_sede_id = s.prorroga_sede_id;
	END LOOP;
END
$$;

COMMENT ON TABLE dipei.prorroga_sede IS 'Prórrogas pagadas en una sede distinta a la del contrato y su entrega (WCD-FIN-008).';

INSERT INTO dipei.configuracion (clave, grupo, orden, nombre, descripcion, tipo, valor, valor_defecto)
VALUES ('prorroga_entre_sedes', 'operaciones', 7, 'Cuentas por prórrogas entre sedes',
	'El efectivo de una prórroga de otra sede entra a la caja donde se pagó y queda pendiente hasta que se entregue al mensajero y la sede del contrato confirme que lo recibió. Lo pagado por banco no se entrega: solo se anota dónde se pagó.',
	'booleano', '1', '1')
ON CONFLICT (clave) DO UPDATE SET descripcion = EXCLUDED.descripcion;

-- WCD-NOT-003 (R-024): cuándo avisar a los administradores y, si se quiere, los días del mes en que pasa el mensajero
INSERT INTO dipei.configuracion (clave, grupo, orden, nombre, descripcion, tipo, valor, valor_defecto, minimo, maximo, unidad)
VALUES ('traslado_sede_dias_aviso', 'operaciones', 15, 'Dinero de otra sede: aviso a los administradores',
	'Días que puede pasar sin entregarse el dinero que una sede cobró para otra. Al cumplirse, sale el aviso a los administradores. Sin días fijos de entrega, también es el plazo para entregarlo.',
	'entero', '2', '2', 0, 60, 'días'),
('traslado_sede_dias_entrega', 'operaciones', 16, 'Dinero de otra sede: días fijos de entrega',
	'Días del mes en que el mensajero recoge el dinero, separados por coma. Por ejemplo 15 o 15,30. Si el mes no tiene ese día, vale el último. Vacío: no hay día fijo.',
	'lista_enteros', '', '', 1, 31, NULL)
ON CONFLICT (clave) DO UPDATE SET nombre = EXCLUDED.nombre, descripcion = EXCLUDED.descripcion;

-- ------------------------------------------------------------------ 0. turnos de las dos sedes
-- Se llama antes de la primera fn_prorroga_nueva: los turnos de consecutivos se toman siempre en el mismo orden, así un
-- cobro de A para B y otro de B para A al mismo tiempo se esperan en vez de bloquearse entre sí.
CREATE OR REPLACE FUNCTION dipei.fn_sedes_esperar(a integer, b integer)
 RETURNS void
 LANGUAGE plpgsql
AS $function$
BEGIN
	PERFORM dipei.fn_consecutivo_esperar(LEAST(a, b));
	PERFORM dipei.fn_consecutivo_esperar(GREATEST(a, b));
END;
$function$;

-- ------------------------------------------------------------------ 1. registrar (después de fn_prorroga_nueva)
CREATE OR REPLACE FUNCTION dipei.fn_prorroga_sede_nueva(prorrogaid integer, recibe integer, usuario integer)
 RETURNS integer
 LANGUAGE plpgsql
AS $function$
DECLARE
	p      dipei.prorroga;
	cx     dipei.compra;
	uuidx  uuid := gen_random_uuid();
	tico   integer;
	texto  varchar(200);
	ing    integer;
	egr    integer;
	id     integer;
	banco  numeric;
	debe   numeric;
	medio  text := COALESCE(current_setting('dipei.medio_pago', true), '');
	resta  text := COALESCE(current_setting('dipei.pago_banco_restante', true), '');
	nota   varchar(50);
BEGIN
	SELECT * INTO p FROM dipei.prorroga WHERE prorroga_id = prorrogaid AND prorroga_activa FOR UPDATE;
	IF NOT FOUND THEN
		RAISE EXCEPTION 'DL: La renovación no existe o está anulada.' USING ERRCODE = 'P0001';
	END IF;
	IF p.fk_nego = recibe THEN
		RAISE EXCEPTION 'DL: La renovación es de esta misma sede: no hay nada que cuadrar.' USING ERRCODE = 'P0001';
	END IF;
	PERFORM dipei.fn_sedes_esperar(p.fk_nego, recibe);
	SELECT * INTO cx FROM dipei.compra WHERE compra_id = p.fk_compra;
	tico = CASE WHEN cx.fk_tipo_compra = 1 THEN 1 ELSE 3 END;
	texto = 'PRORROGA CONTRATO ' || cx.compra_compra || ' DE ' || dipei.fn_sede_nombre(p.fk_nego) || ', PAGADA EN ' || dipei.fn_sede_nombre(recibe);
	--La prórroga quedó en la caja del contrato con el medio de pago real: lo de banco ya está en la cuenta de todas las sedes
	SELECT COALESCE(k.caja_valor_banco, 0) INTO banco FROM dipei.caja k WHERE k.caja_id = p.fk_caja;
	banco = COALESCE(banco, 0);
	debe = p.prorroga_valor - banco;
	--Etiqueta para los informes de caja y el flujo de caja de la sede del contrato
	nota = ' - PAGADA EN ' || COALESCE((SELECT NULLIF(btrim(n.negocio_globus), '') FROM dipei.negocio n WHERE n.negocio_id = recibe), left(dipei.fn_sede_nombre(recibe), 20));
	UPDATE dipei.caja SET caja_descripcion = left(btrim(COALESCE(caja_descripcion, '')), 50 - length(nota)) || nota WHERE caja_id = p.fk_caja;
	IF debe > 0 THEN
		PERFORM set_config('dipei.medio_pago', 'EFECTIVO', true), set_config('dipei.pago_banco_restante', '0', true);
		egr = dipei.fn_movimiento_nuevo(p.fk_nego, tico, usuario, cx.fk_persona, 130, debe, texto, p.prorroga_fecha, NULL, NULL, p.fk_compra, recibe, uuidx);
		ing = dipei.fn_movimiento_nuevo(recibe, tico, usuario, cx.fk_persona, 128, debe, texto, p.prorroga_fecha, NULL, NULL, p.fk_compra, p.fk_nego, uuidx);
		PERFORM set_config('dipei.medio_pago', medio, true), set_config('dipei.pago_banco_restante', resta, true);
	END IF;
	INSERT INTO dipei.prorroga_sede (fk_prorroga, fk_compra, fk_negocio_dueno, fk_negocio_recibe, valor, valor_banco, estado, grupo, fecha_pago, fk_usuario_pago,
		fk_movimiento_recibe, fk_movimiento_dueno)
	VALUES (prorrogaid, p.fk_compra, p.fk_nego, recibe, debe, banco, CASE WHEN debe > 0 THEN 'PENDIENTE' ELSE 'BANCO' END, uuidx, p.prorroga_fecha, usuario, ing, egr)
	RETURNING prorroga_sede_id INTO id;
	RETURN id;
END;
$function$;

-- Nombre de la sede para los textos, con su código como en el selector de negocio (D04 ...)
CREATE OR REPLACE FUNCTION dipei.fn_sede_nombre(sede integer)
 RETURNS varchar
 LANGUAGE sql
 STABLE
AS $function$
	SELECT left(upper(btrim(concat_ws(' ', NULLIF(btrim(n.negocio_globus), ''), COALESCE(NULLIF(btrim(n.negocio_nombre_alias), ''), 'SEDE ' || n.negocio_id)))), 45)::varchar
	  FROM dipei.negocio n WHERE n.negocio_id = sede;
$function$;

-- La primera versión confirmaba en un solo paso; ahora son dos, uno por sede
DROP FUNCTION IF EXISTS dipei.fn_prorroga_sede_confirmar(integer[], integer, integer, date);
DROP FUNCTION IF EXISTS dipei.fn_prorroga_sede_deshacer(integer, integer, integer, varchar);

-- ------------------------------------------------------------------ 2. entregar al mensajero (lo hace la sede que cobró)
-- Todas las prórrogas de un traslado son para la misma sede. Devuelve el número del traslado.
CREATE OR REPLACE FUNCTION dipei.fn_traslado_sede_entregar(ids integer[], recibe integer, usuario integer, fecha date, quien_lleva varchar, obs varchar)
 RETURNS integer
 LANGUAGE plpgsql
AS $function$
DECLARE
	s       dipei.prorroga_sede;
	cx      dipei.compra;
	dueno   integer;
	n       integer := 0;
	total   numeric := 0;
	id      integer;
	egr     integer;
BEGIN
	IF fecha IS NULL OR COALESCE(array_length(ids, 1), 0) = 0 THEN
		RAISE EXCEPTION 'DL: Marque al menos una prórroga para entregar.' USING ERRCODE = 'P0001';
	END IF;
	IF length(COALESCE(btrim(quien_lleva), '')) < 3 THEN
		RAISE EXCEPTION 'DL: Escriba el nombre de quien lleva la plata.' USING ERRCODE = 'P0001';
	END IF;
	SELECT min(fk_negocio_dueno) INTO dueno FROM dipei.prorroga_sede WHERE prorroga_sede_id = ANY (ids);
	IF dueno IS NULL THEN
		RAISE EXCEPTION 'DL: Las prórrogas marcadas no existen. Actualice la pantalla.' USING ERRCODE = 'P0001';
	END IF;
	IF EXISTS (SELECT 1 FROM dipei.prorroga_sede q WHERE q.prorroga_sede_id = ANY (ids) AND q.fk_negocio_recibe <> recibe) THEN
		RAISE EXCEPTION 'DL: Solo entrega la plata la sucursal que la cobró.' USING ERRCODE = 'P0001';
	END IF;
	IF EXISTS (SELECT 1 FROM dipei.prorroga_sede q WHERE q.prorroga_sede_id = ANY (ids) AND q.estado = 'BANCO') THEN
		RAISE EXCEPTION 'DL: Una de las prórrogas se pagó por banco: esa plata no se entrega.' USING ERRCODE = 'P0001';
	END IF;
	PERFORM dipei.fn_sedes_esperar(dueno, recibe);
	SELECT sum(q.valor) INTO total FROM dipei.prorroga_sede q WHERE q.prorroga_sede_id = ANY (ids);
	INSERT INTO dipei.traslado_sede (fk_negocio_recibe, fk_negocio_dueno, valor, mensajero, observacion, fecha_entrega, fk_usuario_entrega)
	VALUES (recibe, dueno, total, left(upper(btrim(quien_lleva)), 80), NULLIF(left(btrim(obs), 200), ''), fecha, usuario)
	RETURNING traslado_sede_id INTO id;
	FOR s IN SELECT * FROM dipei.prorroga_sede WHERE prorroga_sede_id = ANY (ids) ORDER BY prorroga_sede_id FOR UPDATE LOOP
		IF s.fk_negocio_dueno <> dueno THEN
			RAISE EXCEPTION 'DL: Un traslado lleva plata de una sola sucursal. Haga una entrega para cada una.' USING ERRCODE = 'P0001';
		END IF;
		IF s.estado <> 'PENDIENTE' THEN
			RAISE EXCEPTION 'DL: Una de las prórrogas ya se había entregado o anulado. Actualice la pantalla.' USING ERRCODE = 'P0001';
		END IF;
		IF fecha < s.fecha_pago THEN
			RAISE EXCEPTION 'DL: La entrega no puede ser anterior al pago (%).', to_char(s.fecha_pago, 'DD/MM/YYYY') USING ERRCODE = 'P0001';
		END IF;
		SELECT * INTO cx FROM dipei.compra WHERE compra_id = s.fk_compra;
		PERFORM set_config('dipei.prorroga_sede', 'on', true);
		egr = dipei.fn_movimiento_nuevo(recibe, CASE WHEN cx.fk_tipo_compra = 1 THEN 1 ELSE 3 END, usuario, cx.fk_persona, 127, s.valor,
			('TRASLADO ' || id || ', PRORROGA CONTRATO ' || cx.compra_compra || ': ' || dipei.fn_sede_nombre(recibe) || ' A ' || dipei.fn_sede_nombre(dueno))::varchar(200),
			fecha, NULL, NULL, s.fk_compra, dueno, s.grupo);
		PERFORM set_config('dipei.prorroga_sede', '', true);
		UPDATE dipei.prorroga_sede SET estado = 'TRANSITO', fk_traslado = id, fk_movimiento_entrega = egr WHERE prorroga_sede_id = s.prorroga_sede_id;
		n = n + 1;
	END LOOP;
	IF n <> (SELECT count(DISTINCT x) FROM unnest(ids) x) THEN
		RAISE EXCEPTION 'DL: Una de las prórrogas marcadas no existe. Actualice la pantalla.' USING ERRCODE = 'P0001';
	END IF;
	RETURN id;
END;
$function$;

-- Ingreso 129 en la sede del contrato, repartiendo lo que llegó entre las prórrogas del traslado en orden
CREATE OR REPLACE FUNCTION dipei.fn_traslado_sede_ingresar(id integer, usuario integer, fecha date, llego numeric)
 RETURNS void
 LANGUAGE plpgsql
AS $function$
DECLARE
	s      dipei.prorroga_sede;
	cx     dipei.compra;
	resta  numeric := llego;
	falta  numeric;
	parte  numeric;
	ing    integer;
BEGIN
	FOR s IN SELECT * FROM dipei.prorroga_sede WHERE fk_traslado = id AND estado IN ('TRANSITO', 'DIFERENCIA', 'RESUELTA') ORDER BY prorroga_sede_id FOR UPDATE LOOP
		falta = s.valor - (SELECT COALESCE(sum(m.movimiento_valor), 0) FROM dipei.movimiento m
			WHERE m.movimiento_grupo_id = s.grupo AND m.fk_movimiento_tipo = 129 AND m.movimiento_activo);
		parte = LEAST(resta, falta);
		ing = NULL;
		IF parte > 0 THEN
			SELECT * INTO cx FROM dipei.compra WHERE compra_id = s.fk_compra;
			PERFORM set_config('dipei.prorroga_sede', 'on', true);
			ing = dipei.fn_movimiento_nuevo(s.fk_negocio_dueno, CASE WHEN cx.fk_tipo_compra = 1 THEN 1 ELSE 3 END, usuario, cx.fk_persona, 129, parte,
				('TRASLADO ' || id || ', PRORROGA CONTRATO ' || cx.compra_compra || ': ' || dipei.fn_sede_nombre(s.fk_negocio_recibe) || ' A ' || dipei.fn_sede_nombre(s.fk_negocio_dueno))::varchar(200),
				fecha, NULL, NULL, s.fk_compra, s.fk_negocio_recibe, s.grupo);
			PERFORM set_config('dipei.prorroga_sede', '', true);
			resta = resta - parte;
		END IF;
		UPDATE dipei.prorroga_sede SET estado = CASE WHEN parte = falta THEN 'ENTREGADA' ELSE 'DIFERENCIA' END,
			fk_movimiento_llegada = COALESCE(fk_movimiento_llegada, ing), fecha_entrega = fecha, fk_usuario_entrega = usuario, entregado = now()
		 WHERE prorroga_sede_id = s.prorroga_sede_id;
	END LOOP;
	IF resta <> 0 THEN
		RAISE EXCEPTION 'DL: El valor no cuadra con las prórrogas del traslado. No se guardó nada.' USING ERRCODE = 'P0001';
	END IF;
END;
$function$;

-- ------------------------------------------------------------------ 3. recibir, completar una diferencia y deshacer
-- Recibe la sede del contrato y dice cuánto contó. Devuelve el estado: CONCILIADO o DIFERENCIA.
CREATE OR REPLACE FUNCTION dipei.fn_traslado_sede_recibir(id integer, dueno integer, usuario integer, fecha date, contado numeric, explica varchar)
 RETURNS varchar
 LANGUAGE plpgsql
AS $function$
DECLARE
	t      dipei.traslado_sede;
	nuevo  varchar(10);
BEGIN
	SELECT * INTO t FROM dipei.traslado_sede WHERE traslado_sede_id = id AND fk_negocio_dueno = dueno;
	IF NOT FOUND THEN
		RAISE EXCEPTION 'DL: Solo la sucursal del contrato confirma que recibió la plata.' USING ERRCODE = 'P0001';
	END IF;
	PERFORM dipei.fn_sedes_esperar(t.fk_negocio_dueno, t.fk_negocio_recibe);
	SELECT * INTO t FROM dipei.traslado_sede WHERE traslado_sede_id = id FOR UPDATE;
	IF t.estado <> 'TRANSITO' THEN
		RAISE EXCEPTION 'DL: El traslado % ya no está en camino: otra persona lo recibió o se devolvió. Actualice la pantalla.', id USING ERRCODE = 'P0001';
	END IF;
	IF fecha IS NULL OR fecha < t.fecha_entrega THEN
		RAISE EXCEPTION 'DL: La recepción no puede ser anterior a la entrega (%).', to_char(t.fecha_entrega, 'DD/MM/YYYY') USING ERRCODE = 'P0001';
	END IF;
	IF contado IS NULL OR contado < 0 OR contado <> trunc(contado) THEN
		RAISE EXCEPTION 'DL: Escriba cuánto dinero contó, en pesos.' USING ERRCODE = 'P0001';
	END IF;
	IF contado > t.valor THEN
		RAISE EXCEPTION 'DL: El traslado es de $% y no puede recibir más. Cuente otra vez.', replace(to_char(t.valor, 'FM999,999,999,990'), ',', '.') USING ERRCODE = 'P0001';
	END IF;
	IF contado < t.valor AND length(COALESCE(btrim(explica), '')) < 10 THEN
		RAISE EXCEPTION 'DL: Falta dinero: explique qué pasó (mínimo 10 caracteres).' USING ERRCODE = 'P0001';
	END IF;
	nuevo = CASE WHEN contado = t.valor THEN 'CONCILIADO' ELSE 'DIFERENCIA' END;
	PERFORM dipei.fn_traslado_sede_ingresar(id, usuario, fecha, contado);
	UPDATE dipei.traslado_sede SET estado = nuevo, valor_recibido = contado, fecha_recibe = fecha, fk_usuario_recibe = usuario, recibido = now(),
		nota = NULLIF(left(btrim(explica), 200), '')
	 WHERE traslado_sede_id = id;
	RETURN nuevo;
END;
$function$;

-- Apareció todo lo que faltaba, aunque un administrador ya hubiera cerrado la diferencia. Devuelve cuánto entró.
CREATE OR REPLACE FUNCTION dipei.fn_traslado_sede_completar(id integer, dueno integer, usuario integer, fecha date, explica varchar)
 RETURNS numeric
 LANGUAGE plpgsql
AS $function$
DECLARE t dipei.traslado_sede;
BEGIN
	SELECT * INTO t FROM dipei.traslado_sede WHERE traslado_sede_id = id AND fk_negocio_dueno = dueno;
	IF NOT FOUND THEN
		RAISE EXCEPTION 'DL: Solo la sucursal del contrato confirma que recibió la plata.' USING ERRCODE = 'P0001';
	END IF;
	PERFORM dipei.fn_sedes_esperar(t.fk_negocio_dueno, t.fk_negocio_recibe);
	SELECT * INTO t FROM dipei.traslado_sede WHERE traslado_sede_id = id FOR UPDATE;
	IF t.estado NOT IN ('DIFERENCIA', 'RESUELTO') THEN
		RAISE EXCEPTION 'DL: El traslado % no tiene una diferencia pendiente. Actualice la pantalla.', id USING ERRCODE = 'P0001';
	END IF;
	IF fecha IS NULL OR fecha < t.fecha_recibe THEN
		RAISE EXCEPTION 'DL: La fecha no puede ser anterior a la recepción (%).', to_char(t.fecha_recibe, 'DD/MM/YYYY') USING ERRCODE = 'P0001';
	END IF;
	IF length(COALESCE(btrim(explica), '')) < 10 THEN
		RAISE EXCEPTION 'DL: Explique cómo apareció el dinero (mínimo 10 caracteres).' USING ERRCODE = 'P0001';
	END IF;
	PERFORM dipei.fn_traslado_sede_ingresar(id, usuario, fecha, t.valor - t.valor_recibido);
	UPDATE dipei.traslado_sede SET estado = 'CONCILIADO', valor_recibido = valor, fecha_completa = fecha, fk_usuario_completa = usuario, completado = now(),
		nota = left(concat_ws(' / ', nota, btrim(explica)), 200)
	 WHERE traslado_sede_id = id;
	RETURN t.valor - t.valor_recibido;
END;
$function$;

-- WCD-FIN-012 (R-002): un administrador cierra la diferencia, caso por caso. Queda quién responde y por qué; no se mueve plata
-- ni se le cobra a nadie. Devuelve cuánto quedó faltando.
CREATE OR REPLACE FUNCTION dipei.fn_traslado_sede_resolver(id integer, usuario integer, responde varchar, motivo varchar)
 RETURNS numeric
 LANGUAGE plpgsql
AS $function$
DECLARE t dipei.traslado_sede;
BEGIN
	IF NOT EXISTS (SELECT 1 FROM dipei.usuario u WHERE u.usuario_id = usuario AND u.usuario_admin AND u.usuario_estado) THEN
		RAISE EXCEPTION 'DL: Solo un administrador puede cerrar una diferencia.' USING ERRCODE = 'P0001';
	END IF;
	IF length(COALESCE(btrim(responde), '')) < 3 THEN
		RAISE EXCEPTION 'DL: Escriba quién responde por lo que falta.' USING ERRCODE = 'P0001';
	END IF;
	IF length(COALESCE(btrim(motivo), '')) < 10 THEN
		RAISE EXCEPTION 'DL: Explique la decisión (mínimo 10 caracteres).' USING ERRCODE = 'P0001';
	END IF;
	SELECT * INTO t FROM dipei.traslado_sede WHERE traslado_sede_id = id FOR UPDATE;
	IF NOT FOUND OR t.estado <> 'DIFERENCIA' THEN
		RAISE EXCEPTION 'DL: El traslado % no tiene una diferencia pendiente. Actualice la pantalla.', id USING ERRCODE = 'P0001';
	END IF;
	UPDATE dipei.traslado_sede SET estado = 'RESUELTO', responsable = left(upper(btrim(responde)), 80), motivo_cierre = left(btrim(motivo), 200),
		fk_usuario_resuelve = usuario, resuelto = now()
	 WHERE traslado_sede_id = id;
	UPDATE dipei.prorroga_sede SET estado = 'RESUELTA' WHERE fk_traslado = id AND estado = 'DIFERENCIA';
	RETURN t.valor - t.valor_recibido;
END;
$function$;

-- La sede que entregó: el mensajero no salió o devolvió la plata (vuelve a quedar por entregar).
-- La sede que recibió: se equivocó al confirmar (vuelve a quedar en tránsito).
CREATE OR REPLACE FUNCTION dipei.fn_traslado_sede_deshacer(id integer, sede integer, usuario integer, motivo varchar)
 RETURNS varchar
 LANGUAGE plpgsql
AS $function$
DECLARE
	t  dipei.traslado_sede;
	m  record;
	devolver boolean;
BEGIN
	IF COALESCE(btrim(motivo), '') = '' THEN
		RAISE EXCEPTION 'DL: Escriba el motivo.' USING ERRCODE = 'P0001';
	END IF;
	SELECT * INTO t FROM dipei.traslado_sede WHERE traslado_sede_id = id AND sede IN (fk_negocio_dueno, fk_negocio_recibe);
	IF NOT FOUND THEN
		RAISE EXCEPTION 'DL: El traslado no es de esta sucursal.' USING ERRCODE = 'P0001';
	END IF;
	PERFORM dipei.fn_sedes_esperar(t.fk_negocio_dueno, t.fk_negocio_recibe);
	SELECT * INTO t FROM dipei.traslado_sede WHERE traslado_sede_id = id FOR UPDATE;
	devolver = t.estado = 'TRANSITO' AND sede = t.fk_negocio_recibe;
	IF NOT devolver AND NOT (t.estado IN ('CONCILIADO', 'DIFERENCIA') AND sede = t.fk_negocio_dueno) THEN
		RAISE EXCEPTION 'DL: El traslado % cambió de estado o lo debe corregir la otra sucursal. Actualice la pantalla.', id USING ERRCODE = 'P0001';
	END IF;
	IF EXISTS (SELECT 1 FROM dipei.prorroga_sede s JOIN dipei.prorroga p ON p.prorroga_id = s.fk_prorroga WHERE s.fk_traslado = id AND NOT p.prorroga_activa) THEN
		RAISE EXCEPTION 'DL: Una prórroga del traslado fue anulada después de recibir la plata: ya no se puede deshacer.' USING ERRCODE = 'P0001';
	END IF;
	PERFORM set_config('dipei.prorroga_sede', 'on', true);
	FOR m IN SELECT v.movimiento_id, v.fk_negocio FROM dipei.movimiento v JOIN dipei.prorroga_sede s ON s.grupo = v.movimiento_grupo_id
	          WHERE s.fk_traslado = id AND v.movimiento_activo AND v.fk_movimiento_tipo = CASE WHEN devolver THEN 127 ELSE 129 END ORDER BY v.movimiento_id LOOP
		PERFORM dipei.fn_movimiento_inactivar(m.movimiento_id, usuario, m.fk_negocio, left(motivo, 200)::varchar);
	END LOOP;
	PERFORM set_config('dipei.prorroga_sede', '', true);
	UPDATE dipei.prorroga_sede SET estado = CASE WHEN devolver THEN 'PENDIENTE' ELSE 'TRANSITO' END, fecha_entrega = NULL, fk_usuario_entrega = NULL, entregado = NULL,
		fk_movimiento_llegada = NULL, fk_movimiento_entrega = CASE WHEN devolver THEN NULL ELSE fk_movimiento_entrega END,
		fk_traslado = CASE WHEN devolver THEN NULL ELSE fk_traslado END
	 WHERE fk_traslado = id;
	UPDATE dipei.traslado_sede SET estado = CASE WHEN devolver THEN 'DEVUELTO' ELSE 'TRANSITO' END, valor_recibido = NULL, fecha_recibe = NULL, fk_usuario_recibe = NULL,
		recibido = NULL, fecha_completa = NULL, fk_usuario_completa = NULL, completado = NULL, nota = left(motivo, 200)
	 WHERE traslado_sede_id = id;
	RETURN CASE WHEN devolver THEN 'DEVUELTO' ELSE 'TRANSITO' END;
END;
$function$;

-- ------------------------------------------------------------------ 4. protección (vale para Laravel y CodeIgniter)
-- Al anular la prórroga (Anular): si la plata no se ha entregado, se anulan también los dos movimientos y la devuelve la
-- sede que la recibió. En tránsito o con diferencia no se anula: primero se recibe o se devuelve. Si ya se recibió, la plata
-- está en la sede dueña y basta con anular la prórroga: la devuelve ella.
CREATE OR REPLACE FUNCTION dipei.fn_prorroga_sede_al_anular()
 RETURNS trigger
 LANGUAGE plpgsql
AS $function$
DECLARE
	s       dipei.prorroga_sede;
	usuario integer;
BEGIN
	SELECT * INTO s FROM dipei.prorroga_sede WHERE fk_prorroga = NEW.prorroga_id FOR UPDATE;
	IF FOUND AND s.estado IN ('TRANSITO', 'DIFERENCIA') THEN
		RAISE EXCEPTION 'DL: La plata de esta prórroga va en el traslado % y aún no está conciliada. Primero recíbala o devuélvala en Dinero entre sucursales.', s.fk_traslado USING ERRCODE = 'P0001';
	END IF;
	IF FOUND AND s.estado = 'BANCO' THEN
		UPDATE dipei.prorroga_sede SET estado = 'ANULADA' WHERE prorroga_sede_id = s.prorroga_sede_id;
	END IF;
	IF NOT FOUND OR s.estado <> 'PENDIENTE' THEN
		RETURN NULL;
	END IF;
	usuario = CASE WHEN current_setting('diamond.usuario_id', true) ~ '^[0-9]{1,9}$' THEN current_setting('diamond.usuario_id', true)::integer ELSE s.fk_usuario_pago END;
	PERFORM set_config('dipei.prorroga_sede', 'on', true);
	PERFORM dipei.fn_movimiento_inactivar(s.fk_movimiento_recibe, usuario, s.fk_negocio_recibe, 'SE ANULO LA PRORROGA'::varchar);
	PERFORM dipei.fn_movimiento_inactivar(s.fk_movimiento_dueno, usuario, s.fk_negocio_dueno, 'SE ANULO LA PRORROGA'::varchar);
	PERFORM set_config('dipei.prorroga_sede', '', true);
	UPDATE dipei.prorroga_sede SET estado = 'ANULADA' WHERE prorroga_sede_id = s.prorroga_sede_id;
	RETURN NULL;
END;
$function$;
DROP TRIGGER IF EXISTS tr_prorroga_sede_anular ON dipei.prorroga;
CREATE TRIGGER tr_prorroga_sede_anular AFTER UPDATE ON dipei.prorroga FOR EACH ROW
	WHEN (OLD.prorroga_activa AND NOT NEW.prorroga_activa) EXECUTE FUNCTION dipei.fn_prorroga_sede_al_anular();

-- Los movimientos amarrados no se anulan ni se modifican sueltos: descuadrarían las dos cajas
CREATE OR REPLACE FUNCTION dipei.fn_prorroga_sede_proteger()
 RETURNS trigger
 LANGUAGE plpgsql
AS $function$
BEGIN
	IF COALESCE(current_setting('dipei.prorroga_sede', true), '') <> 'on'
	   AND EXISTS (SELECT 1 FROM dipei.prorroga_sede s WHERE s.grupo = OLD.movimiento_grupo_id AND s.estado <> 'ANULADA') THEN
		RAISE EXCEPTION 'DL: Este movimiento es de una prórroga entre sedes. Se maneja en Dinero entre sucursales o anulando la renovación.' USING ERRCODE = 'P0001';
	END IF;
	RETURN NEW;
END;
$function$;
CREATE INDEX IF NOT EXISTS ix_prorroga_sede_grupo ON dipei.prorroga_sede (grupo);
DROP TRIGGER IF EXISTS tr_prorroga_sede_movimiento ON dipei.movimiento;
CREATE TRIGGER tr_prorroga_sede_movimiento BEFORE UPDATE ON dipei.movimiento FOR EACH ROW
	WHEN (OLD.movimiento_grupo_id IS NOT NULL AND (OLD.movimiento_activo, OLD.movimiento_valor, OLD.movimiento_fecha, OLD.fk_movimiento_tipo, OLD.fk_negocio)
		IS DISTINCT FROM (NEW.movimiento_activo, NEW.movimiento_valor, NEW.movimiento_fecha, NEW.fk_movimiento_tipo, NEW.fk_negocio))
	EXECUTE FUNCTION dipei.fn_prorroga_sede_proteger();

-- Ni se les cuelga un movimiento a mano (Ingresos y Egresos reúne los conceptos 127 a 130 por grupo): se contaría dos veces
CREATE OR REPLACE FUNCTION dipei.fn_prorroga_sede_proteger_grupo()
 RETURNS trigger
 LANGUAGE plpgsql
AS $function$
BEGIN
	IF COALESCE(current_setting('dipei.prorroga_sede', true), '') <> 'on'
	   AND EXISTS (SELECT 1 FROM dipei.prorroga_sede s WHERE s.grupo = NEW.movimiento_grupo_id AND s.estado <> 'ANULADA') THEN
		RAISE EXCEPTION 'DL: Hay prórrogas pendientes entre estas dos sucursales. Regístrelas en Dinero entre sucursales, no a mano.' USING ERRCODE = 'P0001';
	END IF;
	RETURN NEW;
END;
$function$;
DROP TRIGGER IF EXISTS tr_prorroga_sede_grupo ON dipei.movimiento;
CREATE TRIGGER tr_prorroga_sede_grupo BEFORE INSERT ON dipei.movimiento FOR EACH ROW
	WHEN (NEW.movimiento_grupo_id IS NOT NULL) EXECUTE FUNCTION dipei.fn_prorroga_sede_proteger_grupo();

DROP TRIGGER IF EXISTS tr_auditoria_insert ON dipei.prorroga_sede;
DROP TRIGGER IF EXISTS tr_auditoria_update ON dipei.prorroga_sede;
DROP TRIGGER IF EXISTS tr_auditoria_delete ON dipei.prorroga_sede;
CREATE TRIGGER tr_auditoria_insert AFTER INSERT ON dipei.prorroga_sede FOR EACH ROW EXECUTE FUNCTION dipei.fn_auditoria('prorroga_sede_id', '', 'fk_compra,fk_prorroga,valor,fk_negocio_dueno,fk_negocio_recibe');
CREATE TRIGGER tr_auditoria_update AFTER UPDATE ON dipei.prorroga_sede FOR EACH ROW EXECUTE FUNCTION dipei.fn_auditoria('prorroga_sede_id', '', 'fk_compra,fk_prorroga,valor,fk_negocio_dueno,fk_negocio_recibe');
CREATE TRIGGER tr_auditoria_delete AFTER DELETE ON dipei.prorroga_sede FOR EACH ROW EXECUTE FUNCTION dipei.fn_auditoria('prorroga_sede_id', '', 'fk_compra,fk_prorroga,valor,fk_negocio_dueno,fk_negocio_recibe');

DO $$
DECLARE op text;
BEGIN
	FOREACH op IN ARRAY ARRAY['insert', 'update', 'delete'] LOOP
		EXECUTE format('DROP TRIGGER IF EXISTS tr_auditoria_%s ON dipei.traslado_sede', op);
		EXECUTE format('CREATE TRIGGER tr_auditoria_%s AFTER %s ON dipei.traslado_sede FOR EACH ROW EXECUTE FUNCTION dipei.fn_auditoria(''traslado_sede_id'', '''', ''valor,estado,mensajero,fk_negocio_recibe,fk_negocio_dueno'')', op, op);
	END LOOP;
END
$$;

-- ------------------------------------------------------------------ 5. menú y permisos
-- 150 ver; 151 registrar entregas y recepciones: los reciben los perfiles que hoy renuevan (9).
-- 152 reporte de todas las sucursales: los que ya ven el Flujo de Caja (118).
INSERT INTO dipei.menu (menu_id, menu_id_padre, menu_orden, menu_nombre, menu_referencia, menu_icono, menu_estado, menu_nivel, menu_nombre_largo, menu_link)
VALUES
	(150, 25, 6, 'Dinero entre sucursales', 'cuentas_sedes', 'fa fa-people-arrows', true, 2, 'Dinero de otras sucursales', true),
	(151, 25, 7, 'Entregar y recibir dinero', 'traslado_entregar', 'fa fa-check', false, 2, 'Registrar entregas y recepciones entre sucursales', false),
	(152, 25, 8, 'Dinero de todas las sucursales', 'cuentas_sedes_reporte', 'fa fa-table', false, 2, 'Reporte de todas las sucursales', false)
ON CONFLICT (menu_id) DO UPDATE SET menu_nombre = EXCLUDED.menu_nombre, menu_referencia = EXCLUDED.menu_referencia, menu_nombre_largo = EXCLUDED.menu_nombre_largo;
SELECT setval('dipei.menu_id_seq', GREATEST((SELECT max(menu_id) FROM dipei.menu), (SELECT last_value FROM dipei.menu_id_seq)));

CREATE OR REPLACE FUNCTION pg_temp.dar_permiso(perfiles integer[], pos integer) RETURNS void LANGUAGE sql AS $f$
	UPDATE dipei.perfil
	   SET perfil_control = overlay(rpad(perfil_control, GREATEST(length(perfil_control), pos), '0') PLACING '1' FROM pos FOR 1)
	 WHERE perfil_id = ANY (perfiles)
	   AND substr(rpad(perfil_control, pos, '0'), pos, 1) <> '1';
$f$;
SELECT pg_temp.dar_permiso(ARRAY(SELECT perfil_id FROM dipei.perfil WHERE substr(perfil_control, 9, 1) = '1'), p) FROM unnest(ARRAY[25, 150, 151]) p; -- 25 = menú padre
SELECT pg_temp.dar_permiso(ARRAY(SELECT perfil_id FROM dipei.perfil WHERE substr(perfil_control, 118, 1) = '1' AND substr(perfil_control, 150, 1) = '1'), 152);

DO $$
DECLARE r record;
BEGIN
	FOR r IN SELECT DISTINCT grantee FROM information_schema.role_table_grants
	          WHERE table_schema = 'dipei' AND table_name = 'prorroga' AND privilege_type = 'INSERT' AND grantee NOT IN ('PUBLIC', current_user) LOOP
		EXECUTE format('GRANT SELECT, INSERT, UPDATE ON dipei.prorroga_sede, dipei.traslado_sede TO %I', r.grantee);
		EXECUTE format('GRANT USAGE, SELECT, UPDATE ON SEQUENCE dipei.prorroga_sede_prorroga_sede_id_seq, dipei.traslado_sede_traslado_sede_id_seq TO %I', r.grantee);
		EXECUTE format('GRANT EXECUTE ON FUNCTION dipei.fn_sede_nombre(integer), dipei.fn_sedes_esperar(integer, integer), dipei.fn_prorroga_sede_nueva(integer, integer, integer), dipei.fn_traslado_sede_entregar(integer[], integer, integer, date, varchar, varchar), dipei.fn_traslado_sede_ingresar(integer, integer, date, numeric), dipei.fn_traslado_sede_recibir(integer, integer, integer, date, numeric, varchar), dipei.fn_traslado_sede_completar(integer, integer, integer, date, varchar), dipei.fn_traslado_sede_deshacer(integer, integer, integer, varchar), dipei.fn_traslado_sede_resolver(integer, integer, varchar, varchar) TO %I', r.grantee);
	END LOOP;
END
$$;

COMMIT;
