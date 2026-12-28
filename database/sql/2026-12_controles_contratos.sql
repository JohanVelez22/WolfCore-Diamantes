-- WCD-SEC-016 · Controles de la base en el retiro de vencidos y en la modificación de contratos.
--
-- Retiro manual de vencidos (fn_compra_vencida_retiro_manual) y factura de los retirados (fn_retiro_vencidos_tico1) guardaban lo
-- que enviaba el navegador. Ahora aplican lo mismo que fn_retiro_nuevo: el contrato es de la sede, sigue vigente o en remate, queda
-- bloqueado mientras se guarda, y el capital, el sobrecosto y los meses son los que calcula la base (fn_compra_liquidacion). Un
-- retiro se factura una sola vez, en su sede y con su fecha. Al modificar, la fecha del contrato no cambia: en la pantalla es de
-- solo lectura y de ella salen los intereses y el vencimiento.
--
-- Ninguna fórmula ni regla cambia y no toca nada guardado. Lo usan las dos aplicaciones. Se puede ejecutar varias veces.
-- Para deshacer: los dos controles de abajo se dejan vacíos (RETURN) o se reaplican las migraciones 2026-11 de Proyectodiamantes.
-- Uso: psql -v ON_ERROR_STOP=1 -d <base> -f database/sql/2026-12_controles_contratos.sql
-- El archivo está en UTF-8; en Windows psql asume otra codificación y dañaría las tildes.
SET client_encoding TO 'UTF8';
BEGIN;

CREATE OR REPLACE FUNCTION dipei.fn_retiro_vencido_revisar(comprax integer, negociox integer, fechax date, valorx numeric, mesesx integer, sobrex numeric)
 RETURNS void
 LANGUAGE plpgsql
AS $function$
DECLARE
	c dipei.compra;
	l record;
BEGIN
	c = dipei.fn_compra_bloquear(comprax, negociox, ARRAY[1, 8]);
	IF c.fk_tipo_compra NOT IN (1, 3, 4) THEN
		RAISE EXCEPTION 'DL: La compra % no es un contrato: no tiene retroventa.', c.compra_compra USING ERRCODE = 'P0001';
	END IF;
	SELECT * INTO l FROM dipei.fn_compra_liquidacion(comprax, fechax);
	IF valorx IS NULL OR abs(valorx - c.compra_valactual) > 1 THEN
		RAISE EXCEPTION 'DL: El capital del contrato % es %, no %. Vuelva a consultar el contrato.', c.compra_compra, c.compra_valactual, valorx USING ERRCODE = 'P0001';
	END IF;
	IF sobrex IS NULL OR NOT (abs(sobrex - round(l.debe)) <= 1 OR (l.meses = 0 AND sobrex BETWEEN 0 AND round(l.valor_mes))) THEN
		RAISE EXCEPTION 'DL: El sobrecosto del contrato % al % es %, no %. Vuelva a consultar el contrato con la fecha del retiro.',
			c.compra_compra, fechax, round(l.debe), sobrex USING ERRCODE = 'P0001';
	END IF;
	IF mesesx IS NULL OR mesesx < 0 OR mesesx > GREATEST(l.meses, 1) THEN
		RAISE EXCEPTION 'DL: Los meses del retiro (%) no corresponden al contrato (% meses).', mesesx, l.meses USING ERRCODE = 'P0001';
	END IF;
END;
$function$;

CREATE OR REPLACE FUNCTION dipei.fn_retiro_vencido_por_facturar(retirox integer, negociox integer, fechax date)
 RETURNS void
 LANGUAGE plpgsql
AS $function$
DECLARE
	r dipei.retiro;
BEGIN
	SELECT * INTO r FROM dipei.retiro WHERE retiro_id = retirox FOR UPDATE;
	IF NOT FOUND OR r.fk_negocio IS DISTINCT FROM negociox THEN
		RAISE EXCEPTION 'DL: Uno de los retiros no es de esta sede. Vuelva a buscarlos.' USING ERRCODE = 'P0001';
	END IF;
	IF r.retiro_tipo <> 'R' OR NOT COALESCE(r.retiro_estado, FALSE) THEN
		RAISE EXCEPTION 'DL: El retiro del contrato % ya se facturó o está anulado. Vuelva a buscarlos.', r.retiro_compra USING ERRCODE = 'P0001';
	END IF;
	IF r.retiro_fecha::date IS DISTINCT FROM fechax THEN
		RAISE EXCEPTION 'DL: El retiro del contrato % es del %, no del %. Busque los retiros con su fecha.', r.retiro_compra, r.retiro_fecha::date, fechax USING ERRCODE = 'P0001';
	END IF;
END;
$function$;

DO $parche$
DECLARE
	p      record;
	def    text;
BEGIN
	FOR p IN SELECT * FROM (VALUES
		('fn_compra_vencida_retiro_manual', 'fn_retiro_vencido_revisar', E'\tPERFORM dipei.fn_consecutivo_esperar(negocio);\n',
			E'\tPERFORM dipei.fn_consecutivo_esperar(negocio);\n\t--WCD-SEC-016: contrato, valores y meses los comprueba la base\n\tPERFORM dipei.fn_retiro_vencido_revisar(comprax, negocio, fecha, valor, meses, sobrecosto);\n'),
		('fn_retiro_vencidos_tico1', 'fn_retiro_vencido_por_facturar', E'\t\t--Id Compra desde retiro:\n',
			E'\t\t--WCD-SEC-016: de esta sede, con su fecha y sin facturar\n\t\tPERFORM dipei.fn_retiro_vencido_por_facturar(retiroId, negocio, fecha);\n\t\t--Id Compra desde retiro:\n'),
		('fn_compra_modificar', 'WCD-SEC-016', E'\tIF valor IS NOT NULL AND valor < 0 THEN\n',
			E'\t--WCD-SEC-016: la fecha del contrato no se modifica\n\tIF fechacompra IS DISTINCT FROM cx.compra_fechaco::date THEN\n\t\tRAISE EXCEPTION ''DL: La fecha del contrato % es % y no se puede cambiar. Vuelva a consultar el contrato.'', cx.compra_compra, cx.compra_fechaco::date USING ERRCODE = ''P0001'';\n\tEND IF;\n\tIF valor IS NOT NULL AND valor < 0 THEN\n')
	) AS v(funcion, marca, ancla, nuevo) LOOP
		def = replace(pg_get_functiondef((SELECT oid FROM pg_proc WHERE proname = p.funcion AND pronamespace = 'dipei'::regnamespace)), E'\r\n', E'\n');
		CONTINUE WHEN position(p.marca IN def) > 0;
		IF def IS NULL OR length(def) - length(replace(def, p.ancla, '')) <> length(p.ancla) THEN
			RAISE EXCEPTION 'dipei.% no es la versión esperada. No se aplicó nada.', p.funcion;
		END IF;
		EXECUTE replace(def, p.ancla, p.nuevo);
	END LOOP;
END
$parche$;

COMMIT;
