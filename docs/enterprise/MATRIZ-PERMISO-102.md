# Permiso 102: descargar y administrar respaldos de la base (WCD-SEC-010)

El permiso 102 deja **descargar la copia completa de la base** (todos los clientes, contratos y movimientos) y también eliminar respaldos, aplicar la retención y probar restauraciones. Es el permiso más sensible del sistema. Este documento dice quién lo tiene, cómo se comprobó y qué debe revisar el dueño en producción. **No se cambió ningún permiso.**

> **2026-12-26 (R-010, WCD-SEC-014 y WCD-SEC-015):** el permiso 102 ya no deja descargar. Descargan los administradores y quien ellos autoricen (`docs/modulos/7-reglas-caja-bajas-permisos.md`). El 102 sigue para eliminar, retención y restaurar. Lo de abajo describe el estado anterior.

## 1. Cómo funciona

* Los permisos no son por usuario sino **por perfil**: cada perfil tiene una cadena `perfil_control` y el permiso N es la posición N (`1` = permitido). Al iniciar sesión, CodeIgniter y Laravel copian a la sesión la cadena del perfil (`M_Login.php`, `App\Support\Permisos`).
* **Modo mayores:** un usuario que entra en modo mayores recibe la cadena del perfil anterior (`fk_perfil - 1`). Por eso un perfil puede tener 102 solo en modo mayores aunque su propia cadena diga `0`.
* Pantalla Copias de Seguridad: ver la lista exige el permiso 100; descargar exige 100 y 102; eliminar, retención, restaurar y borrar la base de verificación exigen 102 (`docs/modulos/4-sistema.md` §8-§9). Igual en las dos aplicaciones.

## 2. Matriz por perfil

Fuente: tabla `dipei.perfil` de la copia de laboratorio, restaurada del respaldo de producción del 2026-12-19 (los perfiles no se anonimizaron; los usuarios sí, por eso solo se dan cantidades).

| Perfil | Nombre | 100 (ver respaldos) | 102 (descargar) | 102 en modo mayores | Usuarios activos en la copia |
|---|---|---|---|---|---|
| 1 | ADMINISTRADOR MAYORES | sí | **sí** | — | 6 |
| 2 | ADMINISTRADOR | sí | **sí** | **sí** (perfil 1) | 6 |
| 3 | ESTANDAR MAYORES | no | no | **sí** (perfil 2) | 0 |
| 4 | ESTANDAR | no | no | no | 4 |
| 5 | CAJERO MAYORES | no | no | no | 2 |
| 6 | CAJERO | no | no | no | 20 |
| 7 | CONSULTA MAYORES | no | no | no | 7 |
| 8 | CONSULTA | no | no | no | 7 |
| 9 | SOLO PLANOS | sin cadena | sin cadena | no | 1 |
| 11 | CAJERO INVITADO | sin cadena | sin cadena | — | 0 |
| 12 | CAJERO INVITADO MAYOR | sin cadena | sin cadena | — | 0 |
| 13 | CONSULTA INVENTARIO MAYOR | no | no | — | 0 |
| 14 | CONSULTA INVENTARIO | no | no | no | 1 |

Resultado: **12 usuarios activos** pueden descargar la base completa (perfiles 1 y 2). Además, un usuario del perfil 3 que entre en modo mayores recibiría el permiso 102 del perfil 2 (hoy no hay ninguno activo en la copia).

## 3. Comprobado en el laboratorio (2026-12-22)

Paridad `4-sistema`, 2.077/2.077 en la misma ejecución, CodeIgniter y Laravel iguales:

| Usuario de prueba | Perfil | Resultado |
|---|---|---|
| `prueba.admin` | 2 ADMINISTRADOR (administrador) | descarga el `.dump` y el `.zip` (casos `descargar_bd`, `descargar_archivos`) |
| usuario jefe de prueba | 2 ADMINISTRADOR, **sin** la marca de administrador | **también descarga** (caso `descargar_jefe_sin_102`; el nombre del caso es anterior a esta revisión: el perfil 2 sí tiene 102) |
| cajero de prueba | 6 CAJERO | no descarga: respuesta vacía y el contador de descargas no cambia (`descargar_cajero`); eliminar, verificar, crear y conservar responden 403 |

Cada descarga queda registrada en `dipei.respaldo` (`descargas`, `descargado_fecha`, `descargado_por`) y en Eventos.

## 4. Qué debe revisar el dueño en producción

Solo lectura; no cambia nada. La puede correr el dueño o alguien autorizado:

```sql
SELECT p.perfil_id, p.perfil_nombre,
       substr(p.perfil_control, 102, 1) AS tiene_102,
       (SELECT substr(m.perfil_control, 102, 1) FROM dipei.perfil m WHERE m.perfil_id = p.perfil_id - 1) AS tiene_102_en_mayores,
       count(u.*) FILTER (WHERE u.usuario_estado) AS usuarios_activos
FROM dipei.perfil p LEFT JOIN dipei.usuario u ON u.fk_perfil = p.perfil_id
GROUP BY 1, 2, 3 ORDER BY 1;

-- Quién descargó respaldos y cuándo
SELECT respaldo_id, descargas, descargado_fecha, descargado_por FROM dipei.respaldo WHERE descargas > 0 ORDER BY descargado_fecha DESC;
```

Decisiones que quedan para el dueño (no se tomaron aquí):

1. ¿Deben los 12 usuarios de los perfiles 1 y 2 poder descargar la base completa, o solo los dueños? Ninguna pantalla de las dos aplicaciones edita la cadena de un perfil: el cambio sería un script SQL sobre `dipei.perfil` (por ejemplo, un perfil nuevo con 102 y quitarlo de los perfiles 1 y 2), preparado y probado en el laboratorio y aplicado en producción solo con autorización.
2. ¿Está bien que el perfil 3 reciba 102 en modo mayores?
3. Revisar en la consulta de descargas que todas sean conocidas.
