-- WCD-FIN-007 · Abono a capital en el mismo contrato (respuesta Q-02 B del dueño, docs/enterprise/BUSINESS-RULES.md).
--
-- Antes: el abono retiraba el contrato y creaba otro por el saldo (compra_rel_abono), con fecha del ciclo siguiente.
-- Ahora: el contrato sigue siendo el mismo; solo baja el capital. compra_fechaco NO cambia, así que el contrato
-- conserva su día: uno del 31 de enero corta el 28 de febrero (29 en bisiesto), el 31 de marzo, el 30 de abril...
--
-- Reglas (las mismas del abono de siempre, sin fórmulas nuevas):
--   * Se cobra primero el interés pendiente, con el mes empezado completo y sobre el capital anterior
--     (dipei.fn_prorroga_nueva: factura, caja y vencimiento). El capital nuevo rige desde el corte siguiente.
--   * El abono es un ingreso a caja por capital (caja_operacion 0, como la retroventa: cancela cuenta por cobrar).
--   * Meses mínimos entre abonos: dipei.configuracion abono_capital_meses_min.
--   * Abono mínimo y capital que debe quedar (WCD-FIN-016, R-022): abono_capital_minimo y abono_capital_restante_min; 0 = sin mínimo.
--   * Lo pagado de más (interés adelantado, Q-01 B) se conserva en pesos.
--
-- Solo agrega objetos; no cambia ni una fila de contratos existentes. Se puede ejecutar varias veces.
-- Se apaga con dipei.configuracion abono_capital_mismo_contrato = 0 (vuelve el flujo de contrato nuevo).
-- Uso: psql -v ON_ERROR_STOP=1 -d <base> -f database/sql/2026-12_abono_capital_mismo_contrato.sql
-- El archivo está en UTF-8; en Windows psql asume otra codificación y dañaría las tildes.
SET client_encoding TO 'UTF8';
BEGIN;

CREATE TABLE IF NOT EXISTS dipei.abono_capital (
	abono_capital_id  serial PRIMARY KEY,
	fk_compra         integer NOT NULL REFERENCES dipei.compra (compra_id),
	fk_negocio        integer NOT NULL REFERENCES dipei.negocio (negocio_id),
	abono_numero      integer NOT NULL,                 -- consecutivo por negocio
	abono_fecha       date NOT NULL,
	abono_valor       numeric(16,2) NOT NULL CHECK (abono_valor > 0),
	capital_antes     numeric(16,2) NOT NULL,           -- compra_valactual
	capital_despues   numeric(16,2) NOT NULL CHECK (capital_despues > 0),
	valorico_antes    numeric(16,2) NOT NULL,           -- compra_valorico (se restaura al anular)
	valpro_antes      numeric(16,2) NOT NULL,           -- compra_valpro ya con el interés de este abono
	valpro_despues    numeric(16,2) NOT NULL,
	meses_cobrados    integer NOT NULL DEFAULT 0,       -- interés cobrado en la misma operación
	interes_cobrado   numeric(16,2) NOT NULL DEFAULT 0,
	vigente_desde     date NOT NULL,                    -- corte desde el que rige el capital nuevo
	ultima_prorroga   integer NOT NULL DEFAULT 0,       -- las prórrogas hasta esta son anteriores al abono
	articulos_antes   jsonb NOT NULL DEFAULT '[]',      -- [{deco_id, deco_valor}]
	fk_prorroga       integer REFERENCES dipei.prorroga (prorroga_id),
	fk_factura        integer REFERENCES dipei.factura (factura_id),
	fk_caja           integer REFERENCES dipei.caja (caja_id),
	fk_usuario        integer NOT NULL REFERENCES dipei.usuario (usuario_id),
	abono_activo      boolean NOT NULL DEFAULT true,
	abono_creado      timestamptz NOT NULL DEFAULT now(),
	fk_usuario_anula  integer REFERENCES dipei.usuario (usuario_id),
	abono_anulado     timestamptz,
	anulacion_motivo  varchar(200),
	CONSTRAINT abono_capital_cuadra CHECK (capital_antes = capital_despues + abono_valor),
	CONSTRAINT abono_capital_numero_uk UNIQUE (fk_negocio, abono_numero)
);
CREATE INDEX IF NOT EXISTS ix_abono_capital_compra ON dipei.abono_capital (fk_compra, abono_capital_id);
COMMENT ON TABLE dipei.abono_capital IS 'Abonos a capital sobre el mismo contrato (WCD-FIN-007). Los anteriores están en compra_rel_abono.';

INSERT INTO dipei.caja_tipo (caja_tipo_id, caja_tipo, caja_operacion)
SELECT (SELECT max(caja_tipo_id) + 1 FROM dipei.caja_tipo), 'ABONO A CAPITAL', 0
 WHERE NOT EXISTS (SELECT 1 FROM dipei.caja_tipo WHERE caja_tipo = 'ABONO A CAPITAL');
SELECT setval('dipei.caja_tipo_tipo_caja_id_seq', GREATEST((SELECT max(caja_tipo_id) FROM dipei.caja_tipo), (SELECT last_value FROM dipei.caja_tipo_tipo_caja_id_seq)));

INSERT INTO dipei.configuracion (clave, grupo, orden, nombre, descripcion, tipo, valor, valor_defecto)
VALUES ('abono_capital_mismo_contrato', 'operaciones', 6, 'Abono a capital en el mismo contrato',
	'El abono baja el capital y el contrato sigue con su número y su día. Apagado: se retira el contrato y se crea otro por el saldo.',
	'booleano', '1', '1')
ON CONFLICT (clave) DO NOTHING;
INSERT INTO dipei.configuracion (clave, grupo, orden, nombre, descripcion, tipo, valor, valor_defecto, minimo, maximo, unidad)
VALUES ('abono_capital_minimo', 'operaciones', 13, 'Abono a capital mínimo',
	'No se recibe un abono a capital menor que este valor. Con 0 se recibe cualquiera.',
	'entero', '10000', '10000', 0, 2000000000, 'pesos'),
	('abono_capital_restante_min', 'operaciones', 14, 'Capital mínimo que queda después de un abono',
	'Un abono no puede dejar el contrato con menos capital que este valor. Con 0 puede quedar cualquiera.',
	'entero', '10000', '10000', 0, 2000000000, 'pesos')
ON CONFLICT (clave) DO UPDATE SET nombre = EXCLUDED.nombre, descripcion = EXCLUDED.descripcion;

-- ------------------------------------------------------------------ 1. cálculo (solo lee)
-- Los meses que debe el contrato (el empezado cuenta completo) y su interés sobre el capital de hoy. Con esto la pantalla reparte
-- lo que trae el cliente: primero el interés y el resto a capital (R-021).
CREATE OR REPLACE FUNCTION dipei.fn_abono_capital_interes(comprax integer, fecha date, OUT meses_cobrar integer, OUT interes numeric)
 RETURNS record
 LANGUAGE plpgsql
 STABLE
AS $function$
DECLARE
	l record;
BEGIN
	SELECT * INTO l FROM dipei.fn_compra_liquidacion(comprax, fecha);
	meses_cobrar = 0;
	IF l.valor_mes > 0 THEN
		meses_cobrar = GREATEST(0, ceil(l.meses - l.pagado / l.valor_mes - 0.0001))::integer;
	END IF;
	interes = round(COALESCE(l.valor_mes, 0) * meses_cobrar);
END;
$function$;

-- Lo que pasaría con un abono: lo usan la vista previa y el guardado, para que siempre den lo mismo.
CREATE OR REPLACE FUNCTION dipei.fn_abono_capital_calcular(comprax integer, negocio integer, fecha date, abono numeric,
	OUT capital numeric, OUT capital_nuevo numeric, OUT valor_mes numeric, OUT valor_mes_nuevo numeric,
	OUT meses integer, OUT meses_cobrar integer, OUT interes numeric, OUT total numeric, OUT vigente_desde date)
 RETURNS record
 LANGUAGE plpgsql
 STABLE
AS $function$
DECLARE
	cx      dipei.compra;
	l       record;
	minimos integer;
	desde   date;
	cortes    integer;
	minimo  numeric;
BEGIN
	SELECT * INTO cx FROM dipei.compra WHERE compra_id = comprax AND fk_negocio = negocio;
	IF NOT FOUND THEN
		RAISE EXCEPTION 'DL: El contrato no existe en esta sede.' USING ERRCODE = 'P0001';
	END IF;
	IF cx.fk_tipo_compra NOT IN (1, 3) THEN
		RAISE EXCEPTION 'DL: El abono a capital solo aplica a contratos con restricción normales o mayores.' USING ERRCODE = 'P0001';
	END IF;
	IF cx.fk_estado_compra NOT IN (1, 8) OR NOT cx.compra_estado THEN
		RAISE EXCEPTION 'DL: El contrato % no está vigente: no admite abono a capital.', cx.compra_compra USING ERRCODE = 'P0001';
	END IF;
	IF fecha IS NULL THEN
		RAISE EXCEPTION 'DL: Falta la fecha del abono a capital.' USING ERRCODE = 'P0001';
	END IF;
	IF abono IS NULL OR abono <= 0 OR abono >= cx.compra_valactual OR abono <> trunc(abono) THEN
		RAISE EXCEPTION 'DL: El abono a capital debe ser en pesos enteros, mayor que cero y menor que el capital del contrato (%).',
			replace(to_char(cx.compra_valactual, 'FM999,999,999,990'), ',', '.') USING ERRCODE = 'P0001';
	END IF;
	--Mínimos que configura el dueño (R-022)
	minimo = COALESCE((SELECT c.valor::numeric FROM dipei.configuracion c WHERE c.clave = 'abono_capital_minimo' AND c.valor ~ '^\d+$'), 0);
	IF abono < minimo THEN
		RAISE EXCEPTION 'DL: El abono a capital mínimo es de $%.', replace(to_char(minimo, 'FM999,999,999,990'), ',', '.') USING ERRCODE = 'P0001';
	END IF;
	minimo = COALESCE((SELECT c.valor::numeric FROM dipei.configuracion c WHERE c.clave = 'abono_capital_restante_min' AND c.valor ~ '^\d+$'), 0);
	IF cx.compra_valactual - abono < minimo THEN
		RAISE EXCEPTION 'DL: Después del abono deben quedar al menos $% de capital. Baje el abono o haga la retroventa completa.',
			replace(to_char(minimo, 'FM999,999,999,990'), ',', '.') USING ERRCODE = 'P0001';
	END IF;
	--WCD-FIX-060: el abono no puede ser anterior al contrato ni al último abono; desordenaría el capital de cada fecha
	IF fecha < cx.compra_fechaco THEN
		RAISE EXCEPTION 'DL: El contrato % es del %: no puede tener un abono con fecha anterior.', cx.compra_compra, to_char(cx.compra_fechaco, 'DD/MM/YYYY') USING ERRCODE = 'P0001';
	END IF;
	SELECT max(a.abono_fecha) INTO desde FROM dipei.abono_capital a WHERE a.fk_compra = comprax AND a.abono_activo;
	IF fecha < desde THEN
		RAISE EXCEPTION 'DL: El contrato % ya tiene un abono del %: el nuevo no puede tener una fecha anterior.', cx.compra_compra, to_char(desde, 'DD/MM/YYYY') USING ERRCODE = 'P0001';
	END IF;
	desde = NULL;
	--Meses mínimos desde que rige el abono anterior (o desde la fecha del contrato si nació de un abono con el flujo anterior)
	SELECT a.vigente_desde INTO desde FROM dipei.abono_capital a
	 WHERE a.fk_compra = comprax AND a.abono_activo ORDER BY a.abono_capital_id DESC LIMIT 1;
	IF desde IS NULL AND cx.sufijo > 1 THEN
		desde = cx.compra_fechaco;
	END IF;
	IF desde IS NOT NULL THEN
		minimos = COALESCE((SELECT c.valor::integer FROM dipei.configuracion c WHERE c.clave = 'abono_capital_meses_min' AND c.valor ~ '^\d+$'), 1);
		--El mes se cumple en el corte del contrato: del 29 al 31, el corte de enero al de febrero tiene menos de "un mes" de días (WCD-FIX-006)
		cortes = (date_part('year', desde) - date_part('year', cx.compra_fechaco)) * 12 + date_part('month', desde) - date_part('month', cx.compra_fechaco);
		IF minimos > 0 AND (fecha < desde OR fecha < LEAST((desde + make_interval(months => minimos))::date, (cx.compra_fechaco + make_interval(months => cortes + minimos))::date)) THEN
			RAISE EXCEPTION 'DL: Debe haber pasado al menos % desde el % (último abono) para realizar otro abono.',
				CASE WHEN minimos = 1 THEN '1 mes' ELSE minimos || ' meses' END, to_char(desde, 'DD/MM/YYYY') USING ERRCODE = 'P0001';
		END IF;
	END IF;
	SELECT * INTO l FROM dipei.fn_compra_liquidacion(comprax, fecha);
	capital         = cx.compra_valactual;
	capital_nuevo   = cx.compra_valactual - abono;
	valor_mes       = l.valor_mes;
	valor_mes_nuevo = capital_nuevo * cx.compra_sobre;
	meses           = l.meses;
	SELECT i.meses_cobrar, i.interes INTO meses_cobrar, interes FROM dipei.fn_abono_capital_interes(comprax, fecha) i;
	total         = interes + abono;
	vigente_desde = (cx.compra_fechaco + make_interval(months => l.meses))::date;
END;
$function$;

-- ------------------------------------------------------------------ 2. registrar
CREATE OR REPLACE FUNCTION dipei.fn_abono_capital_nuevo(comprax integer, negocio integer, usuario integer, fecha date, abono numeric)
 RETURNS integer
 LANGUAGE plpgsql
AS $function$
DECLARE
	cx         dipei.compra;
	k          record;
	p          integer[];
	factura    integer;
	prorrogaId integer;
	abonoId    integer;
	cajaId     integer;
	numero     integer;
	valpro     numeric;
	reparto    numeric := 0;
	filas      integer;
	i          integer := 0;
	d          record;
	antes      jsonb;
	parte      numeric;
	obs        varchar(50);
BEGIN
	PERFORM dipei.fn_consecutivo_esperar(negocio);
	PERFORM dipei.fn_compra_bloquear(comprax, negocio, ARRAY[1, 8]);
	SELECT * INTO k FROM dipei.fn_abono_capital_calcular(comprax, negocio, fecha, abono);
	--1) Interés pendiente (mes empezado completo) sobre el capital anterior
	IF k.meses_cobrar > 0 THEN
		p = dipei.fn_prorroga_nueva(comprax, negocio, usuario, fecha, k.interes, k.meses_cobrar);
		factura = CASE WHEN p[1] > 0 THEN p[1] END;
		prorrogaId = (SELECT max(prorroga_id) FROM dipei.prorroga WHERE fk_compra = comprax);
	END IF;
	SELECT * INTO cx FROM dipei.compra WHERE compra_id = comprax;
	INSERT INTO dipei.historico(
	compra_id, fk_usuario, fk_avaluador, fk_persona, compra_compra, compra_sobre, compra_fechaco, compra_plazo,
	compra_fecvenci, compra_feculpago, compra_valorico, compra_valactual, compra_valpro, compra_ultprorroga,
	compra_valabon, compra_valsal, compra_fechaext, compra_obser, compra_fechaorig, compra_remate, compra_tipo,
	fk_tipo_compra, fk_estado_compra, compra_estado, fk_caja, fk_compra_origen, detalle)
	VALUES (cx.compra_id, cx.fk_usuario, cx.fk_avaluador, cx.fk_persona, cx.compra_compra, cx.compra_sobre, cx.compra_fechaco, cx.compra_plazo,
	cx.compra_fecvenci, cx.compra_feculpago, cx.compra_valorico, cx.compra_valactual, cx.compra_valpro, cx.compra_ultprorroga,
	cx.compra_valabon, cx.compra_valsal, cx.compra_fechaext, cx.compra_obser, cx.compra_fechaorig, cx.compra_remate, cx.compra_tipo,
	cx.fk_tipo_compra, cx.fk_estado_compra, cx.compra_estado, cx.fk_caja, cx.fk_compra_origen, 9);
	--2) Los meses transcurridos quedan pagos: compra_valpro se expresa con el valor del mes nuevo (la liquidación
	--   multiplica todos los meses por el capital actual). Lo pagado de más se conserva en pesos.
	valpro = ceil((k.meses * k.valor_mes_nuevo + cx.compra_valpro - k.meses * k.valor_mes) * 100) / 100;
	IF valpro < 0 THEN
		RAISE EXCEPTION 'DL: Los intereses pagados del contrato % no cuadran con sus meses. Informe al administrador; no se guardó el abono.',
			cx.compra_compra USING ERRCODE = 'P0001';
	END IF;
	--3) Artículos: el capital nuevo se reparte en la misma proporción (el último lleva el residuo)
	SELECT count(*), COALESCE(jsonb_agg(jsonb_build_object('deco_id', deco_id, 'deco_valor', deco_valor) ORDER BY deco_conse), '[]')
	  INTO filas, antes FROM dipei.deco WHERE fk_compra = comprax AND deco_estado;
	FOR d IN SELECT deco_id, deco_valor, sum(deco_valor) OVER () AS suma FROM dipei.deco WHERE fk_compra = comprax AND deco_estado ORDER BY deco_conse LOOP
		i = i + 1;
		parte = CASE WHEN i = filas THEN k.capital_nuevo - reparto
		             WHEN d.suma > 0 THEN trunc(k.capital_nuevo * d.deco_valor / d.suma, 2)
		             ELSE trunc(k.capital_nuevo / filas, 2) END;
		reparto = reparto + parte;
		UPDATE dipei.deco SET deco_valor = parte WHERE deco_id = d.deco_id;
	END LOOP;
	--4) Ingreso a caja (el disparador tr_caja_medio_pago pone el medio de pago)
	numero = COALESCE((SELECT max(abono_numero) FROM dipei.abono_capital WHERE fk_negocio = negocio), 0) + 1;
	obs = left('ABONO A CAPITAL CONTRATO ' || cx.compra_compra, 50);
	INSERT INTO dipei.abono_capital (fk_compra, fk_negocio, abono_numero, abono_fecha, abono_valor, capital_antes, capital_despues,
		valorico_antes, valpro_antes, valpro_despues, meses_cobrados, interes_cobrado, vigente_desde, ultima_prorroga, articulos_antes,
		fk_prorroga, fk_factura, fk_usuario)
	VALUES (comprax, negocio, numero, fecha, abono, k.capital, k.capital_nuevo, cx.compra_valorico, cx.compra_valpro, valpro,
		k.meses_cobrar, k.interes, k.vigente_desde, COALESCE((SELECT max(prorroga_id) FROM dipei.prorroga WHERE fk_compra = comprax), 0),
		antes, prorrogaId, factura, usuario)
	RETURNING abono_capital_id INTO abonoId;
	INSERT INTO dipei.caja(fk_negocio, fk_tipo_compra, caja_descripcion, caja_vinicial, caja_vsobre, caja_ingreso, caja_egreso,
		caja_fecha, caja_activa, caja_importado, cod_numero, cod_compra, fk_caja_tipo, fk_compra, fk_numero, fk_persona, fk_usuario)
	VALUES (negocio, cx.fk_tipo_compra, obs, abono, 0, abono, 0, fecha, true, false, numero, cx.compra_compra,
		(SELECT caja_tipo_id FROM dipei.caja_tipo WHERE caja_tipo = 'ABONO A CAPITAL'), comprax, abonoId, cx.fk_persona, usuario)
	RETURNING caja_id INTO cajaId;
	UPDATE dipei.abono_capital SET fk_caja = cajaId WHERE abono_capital_id = abonoId;
	--5) El contrato: baja el capital. compra_valorico también, porque remate, vencidos y cartera lo leen como capital
	--   (el valor original queda en abono_capital e historico). La fecha del contrato NO se toca.
	PERFORM set_config('dipei.abono_capital', 'on', true);
	UPDATE dipei.compra SET compra_valactual = k.capital_nuevo, compra_valorico = compra_valorico - abono, compra_valpro = valpro,
		compra_feculpago = fecha, fk_estado_compra = CASE WHEN fk_estado_compra = 8 THEN 1 ELSE fk_estado_compra END
	 WHERE compra_id = comprax;
	PERFORM set_config('dipei.abono_capital', '', true);
	INSERT INTO dipei.evento (fk_usuario, fk_negocio, evento_key, evento_tabla, evento_descripcion, evento_observacion, evento_operacion, evento_cambios)
	VALUES (usuario, negocio, abonoId, 'abono_capital', 'ABONO A CAPITAL', 'CONTRATO ' || cx.compra_compra, 'CREACION',
		jsonb_build_object('antes', jsonb_build_object('capital', k.capital), 'despues', jsonb_build_object('capital', k.capital_nuevo, 'abono', abono)));
	RETURN abonoId;
END;
$function$;

-- ------------------------------------------------------------------ 3. anular (el último primero)
-- Devuelve el capital y desactiva el ingreso del abono. El interés cobrado en la misma operación es una prórroga
-- normal: sigue vigente y, si también debe anularse, se anula después en Anular.
CREATE OR REPLACE FUNCTION dipei.fn_abono_capital_anular(abonoid integer, usuarioid integer, negocioid integer, obs character varying)
 RETURNS integer
 LANGUAGE plpgsql
AS $function$
DECLARE
	a  dipei.abono_capital;
	cx dipei.compra;
BEGIN
	PERFORM dipei.fn_consecutivo_esperar(negocioid);
	SELECT * INTO a FROM dipei.abono_capital WHERE abono_capital_id = abonoid AND fk_negocio = negocioid;
	IF NOT FOUND THEN
		RAISE EXCEPTION 'DL: El abono a capital no existe en esta sede.' USING ERRCODE = 'P0001';
	END IF;
	cx = dipei.fn_compra_bloquear(a.fk_compra, negocioid, ARRAY[1, 8]);
	SELECT * INTO a FROM dipei.abono_capital WHERE abono_capital_id = abonoid FOR UPDATE;
	IF NOT a.abono_activo THEN
		RAISE EXCEPTION 'DL: El abono a capital ya estaba anulado.' USING ERRCODE = 'P0001';
	END IF;
	IF COALESCE(btrim(obs), '') = '' THEN
		RAISE EXCEPTION 'DL: Escriba el motivo de la anulación.' USING ERRCODE = 'P0001';
	END IF;
	IF EXISTS (SELECT 1 FROM dipei.abono_capital x WHERE x.fk_compra = a.fk_compra AND x.abono_activo AND x.abono_capital_id > abonoid) THEN
		RAISE EXCEPTION 'DL: El contrato % tiene un abono a capital posterior. Anule primero el último.', cx.compra_compra USING ERRCODE = 'P0001';
	END IF;
	IF EXISTS (SELECT 1 FROM dipei.prorroga p WHERE p.fk_compra = a.fk_compra AND p.prorroga_activa AND p.prorroga_id > a.ultima_prorroga) THEN
		RAISE EXCEPTION 'DL: El contrato % tiene renovaciones posteriores al abono, liquidadas con el capital nuevo. Anúlelas primero.', cx.compra_compra USING ERRCODE = 'P0001';
	END IF;
	IF cx.compra_valactual <> a.capital_despues THEN
		RAISE EXCEPTION 'DL: El capital del contrato % cambió después del abono. Informe al administrador; no se anuló nada.', cx.compra_compra USING ERRCODE = 'P0001';
	END IF;
	INSERT INTO dipei.historico(
	compra_id, fk_usuario, fk_avaluador, fk_persona, compra_compra, compra_sobre, compra_fechaco, compra_plazo,
	compra_fecvenci, compra_feculpago, compra_valorico, compra_valactual, compra_valpro, compra_ultprorroga,
	compra_valabon, compra_valsal, compra_fechaext, compra_obser, compra_fechaorig, compra_remate, compra_tipo,
	fk_tipo_compra, fk_estado_compra, compra_estado, fk_caja, fk_compra_origen, detalle)
	VALUES (cx.compra_id, cx.fk_usuario, cx.fk_avaluador, cx.fk_persona, cx.compra_compra, cx.compra_sobre, cx.compra_fechaco, cx.compra_plazo,
	cx.compra_fecvenci, cx.compra_feculpago, cx.compra_valorico, cx.compra_valactual, cx.compra_valpro, cx.compra_ultprorroga,
	cx.compra_valabon, cx.compra_valsal, cx.compra_fechaext, cx.compra_obser, cx.compra_fechaorig, cx.compra_remate, cx.compra_tipo,
	cx.fk_tipo_compra, cx.fk_estado_compra, cx.compra_estado, cx.fk_caja, cx.fk_compra_origen, 9);
	UPDATE dipei.caja SET caja_activa = false WHERE caja_id = a.fk_caja;
	UPDATE dipei.deco SET deco_valor = v.deco_valor
	  FROM jsonb_to_recordset(a.articulos_antes) AS v(deco_id integer, deco_valor numeric) WHERE deco.deco_id = v.deco_id;
	UPDATE dipei.abono_capital SET abono_activo = false, fk_usuario_anula = usuarioid, abono_anulado = now(), anulacion_motivo = left(upper(btrim(obs)), 200)
	 WHERE abono_capital_id = abonoid;
	PERFORM set_config('dipei.abono_capital', 'on', true);
	UPDATE dipei.compra SET compra_valactual = a.capital_antes, compra_valorico = a.valorico_antes, compra_valpro = a.valpro_antes,
		compra_feculpago = COALESCE((SELECT max(p.prorroga_fecha) FROM dipei.prorroga p WHERE p.fk_compra = a.fk_compra AND p.prorroga_activa), compra_fechaco)
	 WHERE compra_id = a.fk_compra;
	PERFORM set_config('dipei.abono_capital', '', true);
	INSERT INTO dipei.evento (fk_usuario, fk_negocio, evento_key, evento_tabla, evento_descripcion, evento_observacion, evento_operacion, evento_cambios)
	VALUES (usuarioid, negocioid, abonoid, 'abono_capital', 'ANULA ABONO A CAPITAL', left(upper(btrim(obs)), 200), 'ANULACION',
		jsonb_build_object('antes', jsonb_build_object('capital', a.capital_despues), 'despues', jsonb_build_object('capital', a.capital_antes, 'abono', a.abono_valor)));
	RETURN abonoid;
END;
$function$;

-- ------------------------------------------------------------------ 4. protección (vale para Laravel y CodeIgniter)
-- Con un abono activo no se cambian el capital, el porcentaje ni la fecha del contrato por otra vía, ni se anula el
-- contrato, ni se anula una prórroga anterior al abono (se liquidó con el capital de antes).
CREATE OR REPLACE FUNCTION dipei.fn_abono_capital_proteger_compra()
 RETURNS trigger
 LANGUAGE plpgsql
AS $function$
BEGIN
	IF COALESCE(current_setting('dipei.abono_capital', true), '') <> 'on'
	   AND EXISTS (SELECT 1 FROM dipei.abono_capital WHERE fk_compra = OLD.compra_id AND abono_activo) THEN
		RAISE EXCEPTION 'DL: El contrato % tiene un abono a capital: anule primero el abono para modificar o anular el contrato.', OLD.compra_compra USING ERRCODE = 'P0001';
	END IF;
	RETURN NEW;
END;
$function$;
DROP TRIGGER IF EXISTS tr_abono_capital_compra ON dipei.compra;
CREATE TRIGGER tr_abono_capital_compra BEFORE UPDATE ON dipei.compra FOR EACH ROW
	WHEN (OLD.fk_estado_compra IN (1, 8) AND (NEW.fk_estado_compra = 7 OR NOT NEW.compra_estado OR (NEW.fk_estado_compra IN (1, 8)
		AND (OLD.compra_valactual, OLD.compra_valorico, OLD.compra_sobre, OLD.compra_fechaco)
		    IS DISTINCT FROM (NEW.compra_valactual, NEW.compra_valorico, NEW.compra_sobre, NEW.compra_fechaco))))
	EXECUTE FUNCTION dipei.fn_abono_capital_proteger_compra();

CREATE OR REPLACE FUNCTION dipei.fn_abono_capital_proteger_prorroga()
 RETURNS trigger
 LANGUAGE plpgsql
AS $function$
BEGIN
	IF EXISTS (SELECT 1 FROM dipei.abono_capital WHERE fk_compra = OLD.fk_compra AND abono_activo AND ultima_prorroga >= OLD.prorroga_id) THEN
		RAISE EXCEPTION 'DL: Esta renovación es anterior a un abono a capital del contrato. Anule primero el abono.' USING ERRCODE = 'P0001';
	END IF;
	RETURN NEW;
END;
$function$;
DROP TRIGGER IF EXISTS tr_abono_capital_prorroga ON dipei.prorroga;
CREATE TRIGGER tr_abono_capital_prorroga BEFORE UPDATE ON dipei.prorroga FOR EACH ROW
	WHEN (OLD.prorroga_activa AND NOT NEW.prorroga_activa) EXECUTE FUNCTION dipei.fn_abono_capital_proteger_prorroga();

-- WCD-FIX-060 · Después de un abono el mes puede valer pesos con centavos ($26.666,70) y se cobra en pesos enteros ($26.667 o $26.666).
-- Esos centavos se acumulaban en compra_valpro y al cabo de unos meses el contrato al día aparecía debiendo un mes más, que el abono
-- siguiente cobraba. Si lo pagado queda a menos de un peso de completar meses exactos, se anotan los meses exactos. Solo toca contratos
-- cuyo mes tiene centavos: los que valen pesos exactos (todos los vigentes de la copia del 19/12/2026) quedan como estaban. La caja y las facturas no cambian.
CREATE OR REPLACE FUNCTION dipei.fn_compra_meses_exactos()
 RETURNS trigger
 LANGUAGE plpgsql
AS $function$
DECLARE
	mes    numeric := NEW.compra_valactual * NEW.compra_sobre;
	exacto numeric;
BEGIN
	IF mes > 10 AND mes <> trunc(mes) THEN
		exacto = round(NEW.compra_valpro / mes) * mes;
		IF abs(exacto - NEW.compra_valpro) <= 1 THEN
			NEW.compra_valpro = exacto;
		END IF;
	END IF;
	RETURN NEW;
END;
$function$;
DROP TRIGGER IF EXISTS tr_compra_meses_exactos ON dipei.compra;
CREATE TRIGGER tr_compra_meses_exactos BEFORE UPDATE OF compra_valpro ON dipei.compra FOR EACH ROW
	WHEN (NEW.fk_tipo_compra IN (1, 3) AND NEW.compra_valpro IS DISTINCT FROM OLD.compra_valpro) EXECUTE FUNCTION dipei.fn_compra_meses_exactos();

DROP TRIGGER IF EXISTS tr_auditoria_insert ON dipei.abono_capital;
DROP TRIGGER IF EXISTS tr_auditoria_update ON dipei.abono_capital;
DROP TRIGGER IF EXISTS tr_auditoria_delete ON dipei.abono_capital;
CREATE TRIGGER tr_auditoria_insert AFTER INSERT ON dipei.abono_capital FOR EACH ROW EXECUTE FUNCTION dipei.fn_auditoria('abono_capital_id', '', 'fk_compra,abono_numero,abono_valor,abono_fecha');
CREATE TRIGGER tr_auditoria_update AFTER UPDATE ON dipei.abono_capital FOR EACH ROW EXECUTE FUNCTION dipei.fn_auditoria('abono_capital_id', '', 'fk_compra,abono_numero,abono_valor,abono_fecha');
CREATE TRIGGER tr_auditoria_delete AFTER DELETE ON dipei.abono_capital FOR EACH ROW EXECUTE FUNCTION dipei.fn_auditoria('abono_capital_id', '', 'fk_compra,abono_numero,abono_valor,abono_fecha');
DROP TRIGGER IF EXISTS tr_negocio_solo_consulta ON dipei.abono_capital;
CREATE TRIGGER tr_negocio_solo_consulta BEFORE INSERT OR DELETE OR UPDATE ON dipei.abono_capital FOR EACH ROW EXECUTE FUNCTION dipei.fn_negocio_solo_consulta('fk_negocio');

-- La aplicación usa la tabla nueva con los mismos permisos que ya tiene sobre las prórrogas (sin DELETE)
DO $$
DECLARE r record;
BEGIN
	FOR r IN SELECT DISTINCT grantee FROM information_schema.role_table_grants
	          WHERE table_schema = 'dipei' AND table_name = 'prorroga' AND privilege_type = 'INSERT' AND grantee NOT IN ('PUBLIC', current_user) LOOP
		EXECUTE format('GRANT SELECT, INSERT, UPDATE ON dipei.abono_capital TO %I', r.grantee);
		EXECUTE format('GRANT USAGE, SELECT, UPDATE ON SEQUENCE dipei.abono_capital_abono_capital_id_seq TO %I', r.grantee);
		EXECUTE format('GRANT EXECUTE ON FUNCTION dipei.fn_abono_capital_calcular(integer, integer, date, numeric), dipei.fn_abono_capital_nuevo(integer, integer, integer, date, numeric), dipei.fn_abono_capital_anular(integer, integer, integer, varchar) TO %I', r.grantee);
	END LOOP;
END
$$;

COMMIT;
