# Ola 4 · Consultas AJAX compartidas y cambio de negocio y de fecha

| | |
|---|---|
| Estado | Verificado en Diamantes (laboratorio, copia anonimizada `diamond_app_prueba`) · sin activar en Nginx |
| Riesgo | Medio (solo leen, salvo cambiar de negocio y de fecha de trabajo, que cambian la sesión compartida) |
| Permisos | Sesión; datos de clientes y contratos además un permiso operativo (V-17); cambiar de negocio solo administradores y cajeros invitados |

## 1. Origen (CodeIgniter, solo referencia: Proyectodiamantes 3.9.0)

* **Rutas:** `consultar_estado_cliente`, `consultar_ciudad_cliente`, `consultar_ciudad`, `consultar_grupo`, `consultar_subgrupo`, `cambiar_negocio`, `consultarCliente`, `consultarInformacionCompras`, `consultarInformacionRetiros` y, por ruteo automático, `misc/C_GlobalMisc/cambiarFecha` y `misc/C_GlobalMisc/consultarNumeroCompra`.
* **Controlador:** `misc/C_GlobalMisc`. **Modelos:** `misc/M_GlobalMisc` (`getestados`, `getciudad`, `getciudades`, `getGrupos`, `getSubgrupos`, `consultarCliente`, `consultarComprasCliente`, `consultarRetirosCliente`, `consultarNumeroCompra`, `getControlCajeroInvitado`), `M_Negocio::getDatosNegocio`, `misc/M_Login::adquirirMenu`.

## 2. Especificación

* Catálogos (departamentos, ciudades, grupos, subgrupos) y número de compra: solo AJAX; sin AJAX, respuesta vacía. Sin filas, `null` donde CI no inicializa la lista.
* `consultarCliente`: datos del cliente por cédula o `{"error":""}`; sin cédula, el script `cedula_no_enviada()`.
* `consultarInformacionCompras` / `Retiros`: contratos vigentes o en remate (con artículos o vehículo según el tipo) y retiros activos del cliente en el negocio de la sesión.
* `cambiar_negocio`: solo administradores (`admin = 't'`) o cajeros invitados, y a un negocio de su lista; cambia los datos del negocio en la sesión y la llave; al cajero invitado le pone el perfil 11 (12 si es mayor) y su menú, y al volver a su punto sus permisos originales. Siempre responde el script que recarga.
* `cambiarFecha`: fecha AAAA-MM-DD válida entre `fechaMin` y `fechaMax`; responde `cambiar_fecha('…')` o `error_fecha()`.

## 3. Implementación (Laravel)

* `routes/ci/4-global-misc.php`, `app/Http/Controllers/Misc/GlobalMiscController.php`, `app/Services/Misc/GlobalMiscService.php`; reutiliza `ClientesService` (departamentos, ciudades, cliente), `ComprasService::grupos`, `NegocioService::datos` e `IngresoService::adquirirMenu`.

## 4. Diferencias con el original

* Ninguna en lo comparado.

## 5. Pruebas

* PHPUnit `tests/Feature/Misc/GlobalMiscTest.php` (3): usuario sin permiso de cambiar de punto, cajero invitado (perfil, menú y regreso) y rango de la fecha de trabajo.
* Paridad `tests/Paridad/casos/4-global-misc.php` (38): catálogos con y sin AJAX, cliente, contratos de los tipos 1 a 4 y almacén, retiros, número de compra, cambiar de negocio (permitido, no permitido, cajero, sin AJAX y una consulta posterior en el negocio nuevo), cambiar fecha (hoy, fuera de rango, mal escrita, sin AJAX), sin sesión; y comparación de la sesión que deja `cambiar_negocio` en cada aplicación (mismas claves y valores).

### Interruptor «M» (WCD-UX-040)

`POST ver_mayores` (`encender`, `pantalla`) cambia los permisos de la sesión y vuelve a la misma pantalla si sigue permitida; si no, al panel. `App\Support\Mayores` calcula los dos juegos al ingresar: encendido es el perfil propio más su perfil de mayores (el anterior en la lista, solo si se llama igual con «MAYORES»); apagado quita los permisos de mayores y vehículos. No guarda nada en la base. Pruebas: `InterruptorMayoresTest` y `tests/Interfaz/interruptor_mayores.cjs`.

## 6. Verificación y activación

* **2026-12-22, Diamantes, laboratorio:** 38/38 iguales; PHPUnit 3/3 del módulo.
* Activación: agregar las rutas de §1 al bloque de Laravel en Nginx. Reversión: quitarlas.
