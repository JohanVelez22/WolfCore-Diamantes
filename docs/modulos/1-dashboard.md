# Ola 1 · Tablero (Panel)

| | |
|---|---|
| Estado | Verificado en Diamantes (laboratorio, copia anonimizada `diamond_app_prueba`) · sin activar en Nginx |
| Riesgo | Bajo (solo lectura) |
| Permisos | Solo sesión. Cada bloque depende de permisos: cartera 52/9/3 (normales), 53/10/4 (mayores), 54/11/5 (vehículos); almacén 55/17/20 y 56/18/21; caja 58; 5 = suma todos los tipos de compra en caja; avisos de remate 29 o 38; avisos de Mekano 131 |

## 1. Origen (CodeIgniter, solo referencia: Proyectodiamantes 3.9.0, `54bbbcd`)

* **Rutas:** `dashboard` → `dashboard/C_Dashboard::dashboard`; `dashboard/estadisticas` (solo GET) → `::estadisticas`.
* **Modelos:** `dashboard/M_Dashboard` (cartera, vencimientosPorSemana, almacen, cajaMes, cajaPorDia, saldoCaja), `M_Negocio::getDatosNegocio`, `::getDatosResolucion`, `::obtenerDeudasPorGrupo`, `misc/M_Notificaciones::rematePendiente`, `facte/M_PendientesMekano::disponible` y `::recordatorios`.
* **Vistas:** `dashboard/V_Dashboard`, `dashboard/V_Script_Dashboard`, más el marco.
* **Tablas:** `dipei.compra`, `separado`, `caja`, `caja_tipo`, `negocio`, `info_factura`, `ciudad`, `estado`, `resolucion`, `factura`, `movimiento`, `remate_decision`, `remate_lote`, `mekano_soporte_mes`, `factura_nota_credito`, `usuario`, `configuracion`. No llama funciones `dipei.fn_*` ni escribe nada.

## 2. Especificación

* **Página:** encabezado con negocio y fecha de trabajo; avisos (remate sin decisión, documentos soporte y notas crédito de Mekano); contenedores de cifras según permisos; carrusel de gráficos; tarjetas de resolución de facturación (S y V) e información del punto; tabla de deudas entre negocios si el negocio factura y hay deudas abiertas.
* **Cifras (`dashboard/estadisticas`):** JSON con `cartera`, `almacen`, `caja` y `graficos`; los bloques sin permiso van en `null`. Fecha = fecha de trabajo de la sesión (si no es válida, hoy). Por vencer = 7 días desde la fecha; vencimientos en 6 semanas (también las vacías); caja del mes día por día.
* **Sin AJAX ni `Accept: application/json`:** 404 (`show_404`). **Por POST:** 404 (la ruta solo existe por GET). **Sin sesión:** como el resto del marco (Refresh al inicio, 401 JSON por AJAX).
* **Saldo en caja:** efectivo total del negocio hasta la fecha, sin filtro por tipo de compra (igual que el original, que enlaza `'t'` a propósito).

## 3. Implementación (Laravel)

* **Rutas:** `routes/ci/1-dashboard.php` con `ci.sesion`.
* **Controlador:** `app/Http/Controllers/Dashboard/DashboardController.php` (permisos y sumas, mismas constantes que el original).
* **Servicios:** `app/Services/Dashboard/CifrasTableroService.php` (M_Dashboard) y `PanelService.php` (negocio, resoluciones, deudas, avisos). SQL parametrizado; las listas de tipos son enteros fijos del código.
* **Vistas:** `resources/views/dashboard/panel.blade.php`, `kpi.blade.php` (tarjeta) y `script.blade.php` (JS original sin cambios, con nonce).
* **Marco común tocado por este módulo:** `pesos()` y `asset_v()` en `app/helpers/vista.php`; página 404 de CodeIgniter en `bootstrap/app.php`.

## 4. Diferencias con el original

* Ninguna en el resultado.
* **Nota técnica:** un POST sin token a `dashboard/estadisticas` da 404 en Laravel y 403 en CodeIgniter (allí el CSRF se revisa antes de buscar la ruta). En ninguno de los dos se procesa nada.

## 5. Pruebas

* PHPUnit `tests/Feature/Dashboard/DashboardTest.php` (9): 404 sin AJAX y por POST, bloques según permisos, sumas de cartera y semanas vacías, caja con y sin permiso 5, fecha inválida, secciones y avisos de la página, resoluciones y deudas.
* Paridad `tests/Paridad/casos/1-dashboard.php` (9): página (administrador, cajero, POST, sin sesión), cifras (administrador, cajero), 404 sin AJAX y por POST, sin sesión.

## 6. Verificación y activación

* **2026-12-21, Diamantes, laboratorio:** 9/9 iguales (cuerpo completo) contra Proyectodiamantes 3.9.0 sobre `diamond_app_prueba`; suite completa 41/41. Repetido con los usuarios de prueba en perfiles 1 (administrador de mayores) y 4 (estándar): 9/9.
* **Activación:** agregar `dashboard` y `dashboard/estadisticas` a la lista del `location` de Laravel en Nginx, después de desplegar las migraciones de WolfCore (sin ellas, las tablas de remate y Mekano no existen en producción).
* **Revertir:** quitar las dos rutas del `location`.

## 7. Diseño nuevo (WCD-UI-002, vista previa)

* **Qué es:** el tablero reorganizado para el trabajo del día: saludo y fecha de trabajo, «¿Qué vas a hacer?» (hasta 8 accesos de operación y 2 de gerencia, tomados del menú que el perfil ya tiene en la sesión), «Caja de hoy» (saldo, ingresos y egresos del día), «Requiere atención» (avisos, vencen esta semana, vencidos sin procesar y en remate, con enlace solo si el perfil tiene esa pantalla), cartera y almacén, operaciones del mes, gráficos a la vista sin carrusel y «Punto y facturación» plegable. El menú suma la sección «Frecuentes» y, en el celular, una barra inferior (inicio, acción principal, buscar, caja y menú).
* **Cómo se activa:** cada usuario en su navegador con `GET interfaz_nueva` (cookie `wc_interfaz=nueva`, un año); `GET interfaz_actual` la quita. `WOLFCORE_INTERFAZ_NUEVA=0` la apaga para todos. Son rutas solo de Laravel y exigen sesión.
* **Qué no cambia:** permisos, consultas, cifras (`dashboard/estadisticas` y `dashboard.script` son los mismos), rutas y el HTML de quien no la active (la paridad compara sin la cookie).
* **Pruebas:** PHPUnit `DashboardTest` (6 nuevas: sin cookie igual a CodeIgniter, ids de cifras y permisos, accesos solo del menú del perfil, apagado por configuración, activar y quitar, sin sesión). Revisión en navegador en 7 resoluciones (1920×1080 a 360×800) con administrador, jefe y cajero: sin desborde horizontal, sin textos cortados, sin errores de JavaScript ni HTTP, axe 0 fallas en 1366 y 390. Capturas con cifras sintéticas en `capturas/2026-12-22/rediseno-tablero/` de la carpeta del proyecto.
* **Bloque 2 (WCD-UI-003):** con la misma cookie, estilos para todas las pantallas: opciones de radio como tarjetas, pestañas como segmentos neutros, encabezado fijo en tablas con desplazamiento, etiquetas alineadas a la izquierda y barra de acciones fija al bajar. Capturas en `capturas/2026-12-22/rediseno-bloque2/`.
* **Bloque 3 (WCD-UI-004):** barra superior con el buscador como campo ancho junto al botón del menú y la cinta de precios en una franja propia (desde 768 px). El inicio de sesión tiene su propia vista previa: ver `docs/modulos/1-inicio.md`.
* **Siguiente:** cuando el dueño lo apruebe, pasarlo a diseño por defecto (y anotar la diferencia aprobada en `docs/DIFERENCIAS_APROBADAS.md`), y seguir con caja, contratos y clientes.
