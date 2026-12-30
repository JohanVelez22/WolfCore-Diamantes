# Ola 3 · Exportar a Plano, Parámetros Planos y Plan de Cuentas

| | |
|---|---|
| Estado | Verificado en Diamantes (laboratorio, copia anonimizada `diamond_app_prueba`) · sin activar en Nginx |
| Riesgo | Alto (archivos que recibe contabilidad; los parámetros y el catálogo cambian lo que sale en ellos) |
| Permisos | 73 Exportar a Plano · 81 Parámetros Planos · 90 Plan de Cuentas |

## 1. Origen (CodeIgniter, solo referencia: Proyectodiamantes 3.9.0)

* **Rutas:** `exportar_plano`, `getPrefijoContable`, `contables`, `descargar_plano` (73); `parametros`, `parametros_guardar`, `parametros_eliminar` (81) → `archivos_planos/C_Planos`. `plan_cuentas`, `plan_cuentas_guardar`, `_estado`, `_eliminar`, `_usos`, `_cuadre` (90) → `archivos_planos/C_PlanCuentas`.
* **Modelos:** `archivos_planos/M_Planos` (lee caja, factura, causaciones, compra, persona, negocio, info_factura, caja_tipo, cuenta_contable; escribe caja_parametros) y `M_PlanCuentas` (escribe cuenta_contable).
* **Helper:** `planos/planos_helper.php` (escritura de las líneas: `mekMenores`, `mekMayores`, `mekNiif`, cuentas fijas del generador).
* **Vistas:** `V_Planos` + `V_Script_Planos` (con la ventana de negocio), `V_ParametrosPlanos` + script, `V_PlanCuentas` + script.

## 2. Especificación (sin cambios de regla: el mismo SQL y el mismo generador)

* Tipos de archivo: 1 Menores, 2 Mayores, 3 NIIF, 4 NIIF todos los estados (igual a 3). Un comprobante por fecha: el consecutivo sube en 1 en cada fecha distinta.
* El archivo queda en `public/planos/<negocio>.csv` de la carpeta pública de CodeIgniter (la misma de hoy, configurada en `CI_RUTA_PUBLICA`), así las dos aplicaciones entregan el mismo archivo durante la convivencia. Sin registros no se toca el archivo y se avisa.
* Cada exportación con registros queda en `dipei.plano_exportacion` (Modificar Movimientos advierte si una corrección cae en un periodo exportado).
* El negocio elegido debe ser el de la sesión o uno de su lista; otro da el acceso negado de siempre.
* Parámetros: cuenta del Plan de Cuentas (subcuenta o auxiliar activa; una inactiva solo si el parámetro ya la tenía), archivo, lado y columna de caja; sin duplicados. Al modificar no cambian la operación ni el negocio.
* Plan de Cuentas: código PUC de 1, 2, 4, 6 u 8 dígitos sin 0 inicial, único; naturaleza D/C con aviso si no es la de su clase (hay que confirmar); una cuenta en uso o fija del generador no cambia de código ni se elimina (se puede inactivar). Revisión contable y cuadre débito = crédito por comprobante (hasta 92 días, en un archivo temporal).
* Las acciones AJAX sin AJAX dan la página 404.

## 3. Implementación (Laravel)

* **Rutas:** `routes/ci/3-planos.php`, `routes/ci/3-plan-cuentas.php`.
* **Controladores:** `app/Http/Controllers/Planos/PlanosController.php`, `PlanCuentasController.php`.
* **Servicios:** `app/Services/Planos/PlanosService.php` (M_Planos), `PlanCuentasService.php` (M_PlanCuentas).
* **Generador:** `app/Support/Planos/funciones_planos.php` (port del helper, mismas funciones globales) cargado por `App\Support\Planos\Planos::cargar()`.
* **Vistas:** `resources/views/planos/exportar.blade.php`, `parametros.blade.php`, `plan_cuentas.blade.php`; parcial `ci/parciales/alertas.blade.php` (V_Alertas).

## 4. Diferencias con el original

* WCD-FIX-045 (2026-12-30, en los dos programas): la causación del plano NIIF se calcula con el capital que tenía el contrato en la fecha de la causación, sumando los abonos activos posteriores (`dipei.abono_capital`). Sin abonos el resultado es el de siempre. Prueba: `tests/Financiero/planos_abono_y_sedes.php`.
* Fuera de eso, ninguna en las respuestas, en los archivos generados (byte a byte) ni en lo escrito (incluido el registro en `dipei.evento`).

## 5. Pruebas

* PHPUnit `tests/Feature/Planos/PlanosTest.php` (6): sin prefijo, negocio ajeno, descarga, solo AJAX y permisos 73/81/90, validaciones de cuenta y cuadre, jerarquía del PUC.
* Paridad `tests/Paridad/casos/3-planos.php` (72 casos): 14 planos comparados byte a byte (Menores, Mayores, NIIF y NIIF todos; negocios 13, 16, 18 Dollar, 19 y 22; con y sin consecutivo), descarga, parámetros y cuentas (crear, modificar, duplicados, inactivar, eliminar) con verificación de lo escrito, revisión contable y cuadre. Las escrituras se devuelven al estado inicial con una copia en tablas temporales de la conexión de la prueba. Nueva clave de caso `archivo` en `tests/Paridad/paridad.php`.

## 6. Verificación y activación

* **2026-12-21, Diamantes, laboratorio:** 144/144 iguales (72 respuestas + 14 archivos + 43 efectos en la base + 15 avisos).
