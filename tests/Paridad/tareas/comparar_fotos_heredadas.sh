#!/bin/bash
# Compara "php index.php tareas fotos_heredadas" (CI) con "php artisan wolfcore:tareas fotos_heredadas --ejecutar" (Laravel):
# misma salida y mismas fotos copiadas (nombre y md5). Borra las fotos nuevas después de cada corrida. Solo laboratorio.
set -u
IMG="${CI_DIR:?Defina CI_DIR (carpeta de Proyectodiamantes)}/public/imagen"
lista() { find "$IMG" -type f -name '*.jpg' | sort; }
# Fotos sintéticas en el contrato de origen 234738 (negocio 19) para que la compra 666382 tenga qué heredar
SINT=$IMG/19/compras/234738
mkdir -p $SINT && printf 'FOTO SINTETICA 1' > $SINT/234738_1.jpg && printf 'FOTO SINTETICA 2' > $SINT/234738_2.jpg && printf 'x' > $SINT/234738_x.jpg
lista > /tmp/fh_antes.txt
nuevas() { comm -13 /tmp/fh_antes.txt <(lista); }
limpiar() { nuevas | xargs -r rm -f; find "$IMG" -type d -empty -delete; }
cd "${CI_DIR:?Defina CI_DIR (carpeta de Proyectodiamantes)}" && php index.php tareas fotos_heredadas ${1:-} > /tmp/fh_ci.txt 2>&1; echo "CI salida=$?"
nuevas | xargs -r md5sum > /tmp/fh_ci_fotos.txt; limpiar
cd "$(dirname "$0")/../../.." && WOLFCORE_INSTANCIA=diamantes php artisan wolfcore:tareas fotos_heredadas ${1:-} --ejecutar > /tmp/fh_lv.txt 2>&1; echo "Laravel salida=$?"
nuevas | xargs -r md5sum > /tmp/fh_lv_fotos.txt; limpiar
diff /tmp/fh_ci.txt /tmp/fh_lv.txt && echo "salida IGUAL"
diff /tmp/fh_ci_fotos.txt /tmp/fh_lv_fotos.txt && echo "fotos IGUALES ($(wc -l < /tmp/fh_ci_fotos.txt))"
diff /tmp/fh_antes.txt <(lista) >/dev/null && echo "carpeta restaurada"
rm -rf $SINT; rmdir $IMG/19/compras $IMG/19 2>/dev/null; true
cat /tmp/fh_ci.txt
