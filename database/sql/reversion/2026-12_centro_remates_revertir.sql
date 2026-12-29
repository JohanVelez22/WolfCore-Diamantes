-- WCD-REQ-011 · Apaga el Centro de Remates. Las pantallas de siempre (Con Restricción y Retirar Vencidos) siguen funcionando igual.
--
-- No borra datos: aplazamientos, actas y artículos rematados quedan guardados. Los remates, retiros y compras ya hechos son los mismos
-- registros de siempre y no cambian. Un remate abierto también se conserva: se termina o se cancela en «Retirar Vencidos».
-- OJO: sin los disparadores, las pantallas de siempre dejan de respetar los aplazamientos del Centro y los meses hábiles de quien renovó
-- (WCD-REQ-012). Por eso avisa cuántos aplazamientos hay vigentes.
-- Para volver a encenderlo: correr otra vez database/sql/2026-12_centro_remates.sql. Idempotente. Como postgres.
SET client_encoding TO 'UTF8';
BEGIN;

DO $$
DECLARE
	n integer;
BEGIN
	SELECT count(*) INTO n FROM dipei.remate_aplazamiento WHERE estado IN ('VIGENTE', 'PROPUESTO');
	IF n > 0 THEN
		RAISE NOTICE 'Quedan % aplazamientos vigentes. Las pantallas de siempre no los respetan: apártelos a mano al retirar', n;
	END IF;
END
$$;

DROP TRIGGER IF EXISTS tr_remate_promesa_cumplida ON dipei.prorroga;
DROP TRIGGER IF EXISTS tr_remate_promesa_reabrir ON dipei.prorroga;
DROP TRIGGER IF EXISTS tr_remate_promesa_cumplida ON dipei.abono_capital;
DROP TRIGGER IF EXISTS tr_remate_promesa_cumplida ON dipei.retiro;
DROP TRIGGER IF EXISTS tr_remate_proteger_aplazado ON dipei.retiro;
DROP TRIGGER IF EXISTS tr_remate_arrastrar_aplazados ON dipei.remate_lote;
DROP TRIGGER IF EXISTS tr_remate_a_renovacion ON dipei.prorroga;
DROP TRIGGER IF EXISTS tr_remate_a_renovacion_anular ON dipei.prorroga;
DROP TRIGGER IF EXISTS tr_remate_renovacion_proteger ON dipei.prorroga;
DROP TRIGGER IF EXISTS tr_remate_proteger_habiles ON dipei.compra;
DROP TRIGGER IF EXISTS tr_remate_retiro_proteger ON dipei.retiro;
-- La lista de vencidos de siempre vuelve a su versión original
DO $$
BEGIN
	EXECUTE replace(pg_get_functiondef('dipei.fn_compras_vencidas(date,integer,integer,integer,integer,integer,integer,date,boolean)'::regprocedure),
		' AND dipei.fn_remate_habiles_hasta(compra_id, fechaReal) IS NULL', '');
END
$$;

-- La llave de 2026-11 vuelve como estaba (sin validar lo anterior). Ojo: con ella no se pueden comprar los contratos cuyo número no existe como id
ALTER TABLE dipei.compra DROP CONSTRAINT IF EXISTS fk_compra_origen;
ALTER TABLE dipei.compra ADD CONSTRAINT fk_compra_origen FOREIGN KEY (fk_compra_origen) REFERENCES dipei.compra (compra_id) NOT VALID;

UPDATE dipei.menu SET menu_estado = false WHERE menu_id BETWEEN 159 AND 167;
-- Los permisos también se retiran: sin esto, quien sepa la dirección de la pantalla seguiría entrando
UPDATE dipei.perfil SET perfil_control = overlay(perfil_control PLACING repeat('0', LEAST(length(perfil_control), 169) - 158) FROM 159 FOR LEAST(length(perfil_control), 169) - 158)
 WHERE length(perfil_control) >= 159;

COMMIT;
