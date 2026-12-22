# Ola 1 · Informes › Acumulado por usuario (piloto)

| | |
|---|---|
| Estado | Verificado en Diamantes y Dollar · **Activo en Diamantes** (`wolfcore-diamantes.test`) |
| Riesgo | Bajo (solo lectura) |
| Permisos | `acumulado_usuario` = 85 en las dos instancias |

## 1. Origen (CodeIgniter, solo referencia)

* **Rutas:**
  * `acumulado_usuario` → `informes/C_Informes::acumuladoUsuario` (formulario).
  * `informe_usuarios` → `informes/C_InformesAcumuladoUsuario::informeXUsuario` (resultado).
* **Modelo:** `informes/M_AcumuladoXUsuario::getAcumuladoPropio` y `::getAcumuladoAjeno`.
* **Vistas:** `informes/usuario/V_Acumulado_Usuario`, `V_AcumuladoXUsuario_data` y `V_Script_AcumuladoXUsuario`, más el layout.
* **Tablas:** `dipei.caja`, `dipei.usuario`, `dipei.negocio`, `dipei.info_factura`, `dipei.caja_tipo`. No usa funciones `dipei.*`.
* **Diamantes / Dollar:** el código es idéntico, salvo el `nonce` del `<script>` (D-01).

## 2. Especificación

* **Formulario:**
  * Origen: "Propio" (por defecto) o "Ajeno".
  * Tipo: "Menor" (1, por defecto) o "Mayor" (5). Solo se muestra si el perfil tiene la posición 5 de la cadena de control; si no, se envía 1 oculto.
  * Rango de fechas: desde (obligatoria, máximo la fecha de trabajo) y hasta. Las dos empiezan en la fecha de trabajo.
* **Resultado:** suma de `caja_ingreso` agrupada por usuario, negocio y tipo de caja, ordenada por negocio, usuario y tipo.
  * Tipo 1: solo `fk_tipo_compra` 1 y 2, y excluye las cajas de tipo 1, 2 y 3.
  * **Propio:** caja del negocio de la sesión (ver D-05).
  * **Ajeno:** caja de otros negocios, movida por usuarios de este negocio.
  * Sin fecha final: hasta el momento actual.
* **Sin fecha "desde", o sin datos POST:** vuelve al formulario (`Refresh`).
* **Fecha inválida:** error del servidor, como en el original. Pendiente de sanear: mostrar una validación.
* **Encabezado:** propietario (si es distinto del negocio), negocio, NIT, dirección, teléfono, título, fecha de impresión y rango. Tabla DataTables con exportación a Excel, PDF e impresión.

## 3. Implementación (Laravel)

* **Rutas:** `routes/ci.php`, con `ci.sesion` y `ci.permiso:acumulado_usuario`.
* **Controlador:** `app/Http/Controllers/Informes/AcumuladoUsuarioController.php`.
* **Servicio:** `app/Services/Informes/AcumuladoUsuarioService.php`, con consultas parametrizadas.
* **Vistas:** `resources/views/informes/usuario/formulario.blade.php` y `resultado.blade.php`, con el layout `resources/views/ci/*`.
* **Pendiente de sanear (ADR-001, sin cambiar el comportamiento):**
  * Form Request para las fechas: hoy se valida en el controlador, como el original.
  * Pasar las vistas a componentes Blade.

## 4. Diferencias con el original

* **D-01 (implementada):** `nonce` en los `<script>` también en Dollar.
* **D-05 (propuesta):** corregir el filtro del informe "Propio" (H-01). Mientras no se apruebe, se conserva el comportamiento original.

## 5. Pruebas

* PHPUnit `tests/Feature/SeguridadTest.php`:
  * Sin sesión, sin permiso, CSRF (incluso con `_method`), CSP con nonce y escapado.
  * Informe sin fecha y métodos no permitidos.
* Paridad `tests/Paridad/paridad.php`:
  * Formulario y 7 combinaciones del informe.
  * Sin fecha y por GET.
  * CSRF, sin sesión, sin permiso, AJAX.

## 5b. Alineación con Proyectodiamantes 3.9.0 (2026-12-21, WCD-FIX-001)

El original cambió después del piloto y Laravel se puso al día:
* Informe "Mayor" solo con el permiso 5 (otro valor = "Menor").
* Filtro de tipos con el criterio único de caja: "Menor" = tipos de compra 1 y 2 (ya no se quitan los tipos de caja 1, 2 y 3).
* "Propio": usuarios de este negocio (`u.fk_negocio_id = negocio`). Esto corrige H-01, así que D-05 queda resuelta en el original.
* Fechas inválidas: aviso "Las fechas del informe no son válidas." y vuelta al formulario (antes, error 500).
* Valores con `pesos()` (1.234.567) y formulario con `fieldset`/`legend` y `data-dl-reenviar`.

## 6. Verificación y activación

* **2026-12-21, contra Proyectodiamantes 3.9.0:** suite completa de paridad 41/41 igual en Diamantes (laboratorio).

* **Verificación:**
  * 2026-11-17: Diamantes 31/31 y Dollar 31/31 igual.
  * 2026-11-18, tras las correcciones de seguridad: 31/31 y 31/31 igual (commit `69de613`).
* **Activación en Diamantes:** 2026-11-18, `C:\Proyectos\_herramientas\nginx-diamantes.conf`, rutas `acumulado_usuario` e `informe_usuarios` (commit `51b3963`).
* **Revertir:** quitar las dos rutas de la lista del `location` y volver a activar el sitio.
* **Dollar:** sin activar todavía; hoy corre con `php -S` en el puerto 8090, sin el Nginx de FlyEnv.
