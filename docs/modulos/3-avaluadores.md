# Ola 3 · Administración › Avaluadores

| | |
|---|---|
| Estado | Verificado en Diamantes (laboratorio, copia anonimizada `diamond_app_prueba`) · sin activar en Nginx |
| Riesgo | Medio (primer módulo que escribe: crea, edita, habilita y deshabilita avaluadores) |
| Permisos | 77 (todas las rutas) |

## 1. Origen (CodeIgniter, solo referencia: Proyectodiamantes 3.9.0)

* **Rutas:** `avaluadores`, `editar_avaluador` → `avaluadores/C_Avaluadores`, `C_EditarAvaluadores`; `crear_avaluador` → `C_GuardarAvaluadores`; `actualizar_avaluador`, `habilitar_avaluador`, `deshabilitar_avaluador` → `C_ActualizarAvaluadores`.
* **Modelo:** `parametrizacion/M_Avaluadores` (`avaluadores`, `editarAvaluador`, `guardarAvaluadores`, `actualizarAvaluadores`) sobre `dipei.avaluador`.
* **Vistas:** `avaluadores/V_Avaluadores`, `V_Modal_Avaluador`, `V_Editar_Avaluador`, `V_Script_Avaluadores`.
* **Auditoría:** `dipei.avaluador` tiene `tr_auditoria_insert/update/delete` (`dipei.fn_auditoria`), que toma usuario, negocio, IP, petición y ruta de `set_config('diamond.*')`, fijados por `core/MY_Loader::contexto_auditoria()` al abrir la conexión.

## 2. Especificación

* Listado: avaluadores del negocio de la sesión (id, fecha de creación, nombre, dirección, teléfono, código del negocio, estado) y ventana para crear uno.
* Crear: exige negocio, nombres, apellidos, teléfono y dirección (`required` de CodeIgniter: sin POST o con un campo vacío o de solo espacios falla). Guarda nombre = nombres + " " + apellidos, activo. Alerta `avaluador_guardado()` o `avaluador_error()`.
* Editar: `?idAvaluador=` (vacío o "0" vuelve al listado). Actualizar exige id, negocio, nombres, teléfono y dirección; alerta `usuario_actualizado()` o `usuario_error()`.
* Habilitar / deshabilitar: solo POST con `idAvaluador` numérico (V-02 de la auditoría de seguridad); si no, vuelve sin cambiar nada. Alertas `usuario_activo()` / `usuario_inactivo()`.
* Todas las acciones responden `Refresh: 0;url=.../avaluadores`, como `redirect('avaluadores', 'refresh')`.
* Detalle heredado (se conserva): `admin` llega de la base como `'t'`/`'f'`, así que en la ventana de crear el negocio siempre se puede elegir (de los negocios de la sesión) y en el formulario de editar siempre queda bloqueado (va oculto).

## 3. Implementación (Laravel)

* **Rutas:** `routes/ci/3-avaluadores.php`.
* **Controlador:** `app/Http/Controllers/Parametrizacion/AvaluadoresController.php`.
* **Servicio:** `app/Services/Parametrizacion/AvaluadoresService.php` (mismo SQL; el insert usa `RETURNING avaluador_id`).
* **Vistas:** `resources/views/avaluadores/{listado,editar}.blade.php` (convertidas).
* **Auditoría:** `app/Support/ContextoAuditoria.php`, escuchando `ConnectionEstablished` (registrado en `AppServiceProvider`): mismo `set_config` que `MY_Loader`, para que lo que escriba Laravel quede en Eventos con el usuario, el negocio, la IP y la ruta, igual que CodeIgniter. Aplica a todas las pantallas de Laravel.

## 4. Diferencias con el original

* Ninguna en las respuestas ni en lo escrito (incluido el registro en `dipei.evento`).

## 5. Pruebas

* PHPUnit `tests/Feature/Parametrizacion/AvaluadoresTest.php` (5): lo que se guarda al crear, campos vacíos o de espacios sin escritura, habilitar/deshabilitar solo por POST con id numérico, sin permiso 77 no escribe, y el contexto de auditoría de la conexión.
* Paridad `tests/Paridad/casos/3-avaluadores.php` (17 casos, 11 con verificación de lo escrito): el comparador ahora acepta casos de escritura (`antes`, `efecto`, `despues`; solo contra una base `_prueba`). Avaluador sintético 990001.

## 6. Verificación y activación

* **2026-12-21, Diamantes, laboratorio:** 28/28 iguales (17 respuestas + 11 efectos en la base).
