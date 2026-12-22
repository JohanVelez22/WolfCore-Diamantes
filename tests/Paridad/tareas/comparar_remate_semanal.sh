#!/bin/bash
# Compara "php index.php tareas remate_semanal" (CI) con "php artisan wolfcore:tareas remate_semanal --ejecutar" (Laravel)
# en la copia de laboratorio diamond_app_prueba, restaurando el estado entre corridas. Solo laboratorio.
set -u
: "${PGPASSWORD:?Defina PGPASSWORD (clave del usuario de laboratorio)}"
DB=${PARIDAD_BASE:-diamond_app_prueba}
Q="psql -h 127.0.0.1 -U ${PARIDAD_PG_USUARIO:-wolfcore} $DB -At -v ON_ERROR_STOP=1"
SU="sudo -u postgres psql $DB -At -v ON_ERROR_STOP=1"
FECHA=${1:-2026-12-22}
[[ $DB == *_prueba ]] || { echo "solo bases _prueba"; exit 1; }
$SU -c "DROP TABLE IF EXISTS public.wc_snap_compra, public.wc_snap_fr, public.wc_snap_cfg;
 CREATE TABLE public.wc_snap_compra AS SELECT compra_id, fk_estado_compra FROM dipei.compra WHERE fk_estado_compra IN (1,8);
 CREATE TABLE public.wc_snap_fr AS SELECT * FROM dipei.fecha_retiro;
 CREATE TABLE public.wc_snap_cfg AS SELECT clave, valor FROM dipei.configuracion WHERE clave='remate_lote_semanal';
 CREATE TABLE IF NOT EXISTS public.wc_snap_lote AS SELECT coalesce(max(lote_id),0) AS maxid, (SELECT last_value FROM dipei.remate_lote_lote_id_seq) AS seq FROM dipei.remate_lote;
 TRUNCATE public.wc_snap_lote; INSERT INTO public.wc_snap_lote SELECT coalesce(max(lote_id),0), (SELECT last_value FROM dipei.remate_lote_lote_id_seq) FROM dipei.remate_lote;
 UPDATE dipei.configuracion SET valor='1' WHERE clave='remate_lote_semanal';
 SELECT setval('dipei.evento_evento_id_seq', (SELECT last_value FROM dipei.evento_evento_id_seq));" >/dev/null
EV0=$($Q -c "select last_value from dipei.evento_evento_id_seq")
estado() {
  $SU -c "select 'remate', string_agg(compra_id::text, ',' order by compra_id) from dipei.compra where fk_estado_compra=8" \
     -c "select 'lotes', string_agg(fk_negocio||':'||fk_tipo_compra||':'||lote_contratos||':'||lote_estado||':'||coalesce(lote_fecha_vencidos::text,'-'), ',' order by fk_negocio, lote_id) from dipei.remate_lote where lote_id > (select maxid from public.wc_snap_lote) or lote_estado='A'" \
     -c "select 'fecha_retiro', string_agg(fk_negocio||':'||fk_tipo_compra||':'||fecha_retiro, ',' order by fk_negocio, fk_tipo_compra) from dipei.fecha_retiro" \
     -c "select 'eventos', count(*) from dipei.evento where evento_id > $EV0 and evento_id < 1000000000"
}
restaurar() {
  $SU -c "UPDATE dipei.compra c SET fk_estado_compra = s.fk_estado_compra FROM public.wc_snap_compra s WHERE s.compra_id = c.compra_id AND c.fk_estado_compra <> s.fk_estado_compra;
   DELETE FROM dipei.remate_lote WHERE lote_id > (SELECT maxid FROM public.wc_snap_lote);
   SELECT setval('dipei.remate_lote_lote_id_seq', (SELECT seq FROM public.wc_snap_lote));
   DELETE FROM dipei.fecha_retiro; INSERT INTO dipei.fecha_retiro SELECT * FROM public.wc_snap_fr;" >/dev/null
}
cd "${CI_DIR:?Defina CI_DIR (carpeta de Proyectodiamantes)}" && php index.php tareas remate_semanal $FECHA > /tmp/rs_ci.txt 2>&1; echo "CI salida=$?"
estado > /tmp/rs_ci_estado.txt; restaurar
cd "$(dirname "$0")/../../.." && WOLFCORE_INSTANCIA=diamantes php artisan wolfcore:tareas remate_semanal $FECHA --ejecutar > /tmp/rs_lv.txt 2>&1; echo "Laravel salida=$?"
estado > /tmp/rs_lv_estado.txt; restaurar
$SU -c "UPDATE dipei.configuracion c SET valor = s.valor FROM public.wc_snap_cfg s WHERE s.clave = c.clave;
 DROP TABLE public.wc_snap_compra, public.wc_snap_fr, public.wc_snap_cfg, public.wc_snap_lote;" >/dev/null
echo "--- salida"; diff /tmp/rs_ci.txt /tmp/rs_lv.txt && echo "salida IGUAL"
echo "--- estado"; diff <(cut -c1-2000 /tmp/rs_ci_estado.txt) <(cut -c1-2000 /tmp/rs_lv_estado.txt) && echo "estado IGUAL"
cat /tmp/rs_ci.txt | head -30; cut -c1-200 /tmp/rs_ci_estado.txt
