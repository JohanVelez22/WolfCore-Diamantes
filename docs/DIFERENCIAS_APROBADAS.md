# Diferencias aprobadas respecto a CodeIgniter

Registro único de **todo** lo que la versión Laravel hace distinto del original, a propósito. La verificación de cada módulo (`tests/Paridad`) solo acepta diferencias que estén aquí con estado **Aprobada**.

| Estado | Significado |
|---|---|
| Propuesta | Se detectó y se propone corregir. Mientras tanto Laravel se comporta igual que el original |
| Aprobada | El dueño del producto la aprobó. Se implementa en su propio commit, con prueba |
| Implementada | Está en el código; el commit y la prueba se citan en la fila |
| Rechazada | Se conserva el comportamiento original y se anota el motivo |

Cada fila indica: id, módulo, qué hacía el original, qué hace Laravel, por qué, quién aprobó y cuándo, commit y prueba.

| Id | Módulo | Original (CodeIgniter) | Laravel | Motivo | Estado | Aprobó / fecha | Commit / prueba |
|---|---|---|---|---|---|---|---|
| D-01 | Ola 0 (todas las pantallas) | Dollar no pone `nonce` en sus `<script>` en línea | Todos los `<script>` en línea llevan el nonce de la sesión (CSP sin `unsafe-inline`) | Seguridad V-15, ya vigente en Diamantes | Implementada | Plan aprobado 2026-11-17 (base D + correcciones) | `57e11c5` / `SeguridadTest::test_con_permiso_85_muestra_el_formulario_con_csp_nonce_y_escapado` |
| D-02 | Ola 0 (permisos) | Diamantes deja "No tiene permiso" en `flashdata('error')` | Aviso en `dl_aviso_pendiente` (sesión), como Dollar | Corrección de Dollar (ronda 13): el aviso no se pierde con AJAX intermedios | Implementada | Plan aprobado 2026-11-17 | `f9c5782` / `SeguridadTest::test_sin_permiso_85_va_al_dashboard_y_deja_el_aviso` |
| D-03 | Ola 0 (rutas) | Las rutas aceptan cualquier método HTTP | Las rutas migradas aceptan GET, HEAD y POST; con otro método responden 405 | Seguridad: evita saltarse el CSRF con PUT/`_method` | Implementada | Revisión de seguridad 2026-11-18 | `c6fe355` / `SeguridadTest::test_otros_metodos_no_llegan_a_las_rutas_migradas` |
| D-04 | Ola 0 (login) | Diamantes: `LOGIN_MAX_FALLOS_IP` vacío desactiva el límite por IP | Vacío = 30 (`0` explícito lo desactiva) | Seguridad: más estricto, nunca más débil | Implementada | Revisión de seguridad 2026-11-18 | `c6fe355` |
| D-05 | Informes › Acumulado por usuario | "Propio" filtra `u.fk_negocio_id NOT IN (ids de usuario del negocio)`. En Dollar sale siempre vacío | (pendiente) Filtrar por los usuarios del propio negocio | Error del original (H-01): las cifras no corresponden a lo que dice el informe | **Aprobada por el dueño (2026-12-21, Q-06 A)**: solo los usuarios de la sede donde se está. Ya aplicada en Proyectodiamantes 3.9.0 y en Laravel | Johan Velez | 2026-12-21 |
| D-06 | Ola 0 (login) | `admin == true` carga la lista de negocios para cualquier usuario | (pendiente) Solo administradores y cajeros invitados | Error del original (H-03) | Propuesta: se implementa al migrar "cambiar negocio" | — | — |
| D-07 | Ola 4 › Cierre de Caja | La etiqueta dice "(obligatoria si hay diferencia)" y el mínimo de 10 caracteres solo aparece al intentar guardar | La etiqueta dice "mínimo 10 caracteres" y un aviso en vivo muestra la diferencia y cuántos caracteres lleva; el campo se marca obligatorio para lectores de pantalla | Pedido del dueño (auditoría 2026-12-22, P4): avisar antes de guardar | Implementada | Dueño, 2026-12-22 | WCD-UX-001; WCD-UX-003/004 (Codex, integrado el 2026-12-22): al confirmar el cierre o la reapertura cuenta el texto útil como el controlador (espacios seguidos = uno, un carácter Unicode = uno) y las tablas con desplazamiento reciben foco. `CierreCajaTest`, `tests/Paridad/cierre-navegador.test.mjs`, paridad `4-cierre-caja` (normaliza solo esto) |
| D-08 | Ola 4 › Retroventas, abono a capital | Crea un contrato nuevo; con día 29, 30 o 31 la fecha podía pasarse al mes siguiente | Baja el capital del mismo contrato y conserva el día. Con el interruptor apagado sigue el contrato nuevo, con la fecha recortada al último día del mes | Q-02 B y pedido del usuario final | Implementada | Dueño, 2026-12-21 y 2026-12-22 | WCD-FIN-007 / `AbonoCapitalTest` |
| D-09 | Ola 4 › Renovaciones de otra sede | La plata se registra en la caja de la sede del contrato | Entra a la caja donde se pagó y queda por entregar; se registra la entrega al mensajero y la sede del contrato confirma lo que contó | Q-03 B y pedido del usuario final | Implementada | Dueño, 2026-12-21, 2026-12-22 y 2026-12-23 | WCD-FIN-008 y 009 / `CuentasSedesTest` |
| D-10 | Ola 4 › Meses a otra fecha (Renovaciones y Retroventas) | Al cambiar la fecha de pago resta fechas en PHP: del 31 de enero al 1 de marzo muestra 1 mes y la base cobra 2 | Los meses los cuenta la base | Error del original; regla del dueño sobre los días 29, 30 y 31 | Implementada | Dueño, 2026-12-23 (orden prioritaria de Renovaciones) | WCD-FIX-007 / `tests/Financiero/renovaciones.php` |
