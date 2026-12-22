# Ola 4 · Vencidos › botones de Proceso de remate

| | |
|---|---|
| Estado | Verificado en Diamantes (laboratorio, copia anonimizada `diamond_app_prueba`) · sin activar en Nginx |
| Riesgo | Alto (rematar y cancelar cambian el estado de todos los contratos del negocio; el retiro automático crea retiros y caja) |
| Permisos | listar y rematar 29; retirar 29 o 38; cancelar 29, 38 o 60 |

## 1. Origen (CodeIgniter, solo referencia: Proyectodiamantes 3.9.0)

* **Rutas:** `listar_vencidas`, `rematar`, `retirar_vencidas`, `cancelar_remate` → `compras/C_ComprasVencidas`.
* **Modelos:** `compras/M_ComprasVencidas`, `informes/M_Remates` (abrir y cancelar lotes). **PDF:** `detalladoVencidos` de `documentos_helper`.
* **Base:** `dipei.fn_compras_vencidas` (con `modificar_tabla` fija `dipei.fecha_retiro`), `dipei.fn_remate_lote_abrir`, `dipei.fn_compras_vencidas_retiro_automatico` (solo tipo 1: retiro R, caja tipo 22, estado 2; otro tipo -999).

## 2. Especificación

* **Listar:** PDF de descarga con los contratos vencidos al día anterior a la fecha, por parámetro de vencimiento y grupo (electro, oro, todos, vehículos); corte el 17 del mes anterior. Sin contratos vuelve a `compras_vencidas_restriccion?respuesta=0`.
* **Rematar:** todo o nada: devuelve a vigentes lo que estaba en remate, pasa a estado 8 los vencidos del tipo (todos los grupos) y abre el lote de decisiones. Avisa si no hay vencidos.
* **Retirar:** retiro automático de los contratos en estado 8 del tipo con la fecha de trabajo; avisa cuántos, o que solo aplica a compras normales.
* **Cancelar:** solo por POST (por GET responde 405 sin tocar nada); devuelve a vigentes todo lo que está en remate y cancela el lote abierto.

## 3. Implementación (Laravel)

* `routes/ci/4-compras-vencidas.php`, `app/Http/Controllers/Compras/ComprasVencidasController.php`, `app/Services/Compras/ComprasVencidasService.php`, `App\Support\Pdf\Documentos::descarga` (Output 'D' de FPDF).

## 4. Diferencias con el original

* Ninguna en lo comparado. Si la base falla dentro del proceso de remate, Laravel deshace todo y avisa "No hay contratos vencidos" (lo mismo que CodeIgniter en producción; el CodeIgniter del laboratorio, con `db_debug`, muestra el error).

## 5. Observaciones para el dueño (sin cambiar)

* Rematar sin vencidos igual deja fijada la fecha de retiro del tipo (lo hace `fn_compras_vencidas` antes de buscar).
* "No hay remate para cancelar" nunca aparece: la actualización siempre responde verdadero, haya o no contratos en remate.

## 6. Pruebas

* PHPUnit `tests/Feature/Compras/ComprasVencidasTest.php` (4): cancelar por GET, aviso sin vencidos, retiro no habilitado para mayores, conteo de retirados.
* Paridad `tests/Paridad/casos/4-compras-vencidas.php` (20 casos): 5 PDF, 2 sin contratos, rematar (normal, mayores, repetido, sin vencidos), retiro automático (normal, mayores, sin contratos), cancelar (con remate, sin remate, por GET) y cajero sin permiso. Corre en el negocio 24 (sin contratos vigentes) con contratos sintéticos fijos 990100–990103, comparando estados, fecha de retiro, lotes, retiros y caja.

## 7. Verificación y activación

* **2026-12-22, Diamantes, laboratorio:** 32/32 iguales (20 casos); PHPUnit 4/4 del módulo.
* Activación: agregar las rutas de §1 al bloque de Laravel en Nginx. Reversión: quitarlas.
