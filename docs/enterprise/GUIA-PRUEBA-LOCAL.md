# Guía para probar WolfCore en el equipo local

Para el dueño, en Windows (`C:\Proyectos`). Se prueba **siempre contra una copia `_prueba`** de la base, nunca contra producción.
Actualizada el 2026-12-22, después de fusionar WolfCore PR #1 y Proyectodiamantes PRs 1 a 10.

## 1. Traer lo último de GitHub

En una terminal (PowerShell o Git Bash):

```
cd C:\Proyectos\proyectodiamantes
git remote set-url origin https://github.com/JohanVelez22/Proyectodiamantes.git
git checkout main
git pull

cd C:\Proyectos\WolfCore-Diamantes
git checkout main
git pull
composer install
```

* La rama de trabajo de WolfCore ya está fusionada: lo vigente es `main` en los dos repositorios.
* Si `git pull` se queja de cambios locales, guárdalos con `git stash` antes. **No borres** la carpeta `.lab` ni los `.env*` locales.
* Proyectodiamantes no necesita `composer install`: el SDK de AWS va dentro del repositorio (ya con Guzzle 8.8.1).

## 2. Poner al día la base de prueba (solo `diamond_app_prueba`)

Dos migraciones nuevas de Proyectodiamantes. En producción **no** se aplican todavía, pero en la copia de prueba sí hacen falta para que todo funcione igual que en la nube:

```
psql -d diamond_app_prueba -f C:\Proyectos\proyectodiamantes\sql\2026-12_indice_retiro_movimiento.sql
psql -d diamond_app_prueba -f C:\Proyectos\proyectodiamantes\sql\2026-12_anular_retiro_vehiculo.sql
```

Las dos se pueden correr otra vez sin daño. Si `psql` pregunta la clave, es la del superusuario local de PostgreSQL.

### Abono a capital y prórrogas entre sedes (WCD-FIN-007, 008, 009, 011 y 012)

Desde `C:\Proyectos\WolfCore-Diamantes`, aplicar en `diamond_app_prueba` y volver a iniciar sesión para que salga el menú nuevo. **Si ya las corriste antes del 26 de diciembre, córrelas otra vez:** cambiaron y se pueden repetir.

```
psql -U postgres -v ON_ERROR_STOP=1 -d diamond_app_prueba -f database/sql/2026-12_abono_capital_mismo_contrato.sql
psql -U postgres -v ON_ERROR_STOP=1 -d diamond_app_prueba -f database/sql/2026-12_prorrogas_entre_sedes.sql
```

Meses adelantados, descuentos con aprobación, contratos de valor alto y precontratos (WCD-FIN-013 a 015 y WCD-CON-002), en este orden:

```
psql -U postgres -v ON_ERROR_STOP=1 -d diamond_app_prueba -f database/sql/2026-12_peticiones.sql
psql -U postgres -v ON_ERROR_STOP=1 -d diamond_app_prueba -f database/sql/2026-12_reglas_caja_bajas_permisos.sql
psql -U postgres -v ON_ERROR_STOP=1 -d diamond_app_prueba -f database/sql/2026-12_renovacion_adelantada.sql
psql -U postgres -v ON_ERROR_STOP=1 -d diamond_app_prueba -f database/sql/2026-12_descuento_retiro.sql
psql -U postgres -v ON_ERROR_STOP=1 -d diamond_app_prueba -f database/sql/2026-12_contrato_alto_y_precontratos.sql
psql -U postgres -v ON_ERROR_STOP=1 -d diamond_app_prueba -f database/sql/2026-12_contrato_valor_sugerido.sql
psql -U postgres -v ON_ERROR_STOP=1 -d diamond_app_prueba -f database/sql/2026-12_descuento_dias_gracia.sql
psql -U postgres -v ON_ERROR_STOP=1 -d diamond_app_prueba -f database/sql/2026-12_prorrogas_entre_sedes.sql
psql -U postgres -v ON_ERROR_STOP=1 -d diamond_app_prueba -f database/sql/2026-12_controles_contratos.sql
psql -U postgres -v ON_ERROR_STOP=1 -d diamond_app_prueba -f database/sql/2026-12_centro_remates.sql
```

Se prueba en Laravel (`http://127.0.0.1:8202/`), no en 8201:

1. En D04, Renovaciones de un contrato de D01. El Panel de las dos sedes muestra el aviso.
2. En D04, Movimientos de Caja › Dinero entre sucursales: registrar la entrega e imprimir el comprobante.
3. En D01, la misma pantalla: contar y confirmar la recepción. Repetir con otra prórroga y "Llegó menos dinero" para ver la diferencia y, como administrador, "Cerrar la diferencia".
4. En D04, pagar por banco una prórroga de D01: no queda nada por entregar y aparece en "Pagadas por banco".
4. Cierre de Caja en las dos sedes: dinero propio, de otras sucursales, en tránsito y diferencias.
5. Retroventa de un contrato al día, casilla Abono: revisar los cortes y el tiquete.

| En Windows | Solo en el laboratorio de la nube |
|---|---|
| Todo el recorrido anterior con su impresión, el tamaño de celular (F12 en el navegador), las pruebas de §5 y `php tests/Financiero/abono_y_sedes.php` (92 comprobaciones; lee `.env.paridad`) | Varias peticiones a la vez contra el servidor (`http_doble_envio.php`: el servidor de PHP en Windows atiende de a una) y las capturas automáticas con doble clic |

## 3. Variables de entorno

No hay variables obligatorias nuevas. Dos opcionales, que **deben valer lo mismo** en las dos aplicaciones:

| Aplicación | Variable | Valor por defecto | Para qué |
|---|---|---|---|
| CodeIgniter (`proyectodiamantes\.env`) | `SESS_BORRAR_ROTADOS` | 1 (activa) | Sesión opción 2 |
| Laravel (`WolfCore-Diamantes\.env.diamantes`) | `CI_SESION_BORRAR_ROTADOS` | 1 (activa) | Sesión opción 2 |

Si no las escribes, quedan activas en las dos.

## 4. Arrancar

Con el lanzador del laboratorio: `C:\Proyectos\WolfCore-Diamantes\.lab\iniciar.cmd`. Deja CodeIgniter en `http://127.0.0.1:8201/` y Laravel en `http://127.0.0.1:8202/`. Las dos comparten la sesión: entras en una y la otra te reconoce.

Para ver la misma pantalla en las dos, cambia solo el puerto. Por ejemplo, `http://127.0.0.1:8201/anular` es CodeIgniter y `http://127.0.0.1:8202/anular` es Laravel. Deben verse y comportarse igual.

Usuarios de prueba (negocio 13): `prueba.admin`, `prueba.cajero` y `prueba.jefe`, con la clave de prueba que configuraste.

## 5. Pruebas automáticas (opcional)

Desde `C:\Proyectos\WolfCore-Diamantes`:

| Qué | Comando | Resultado esperado |
|---|---|---|
| PHPUnit | `php artisan test --compact` | todas pasan (287 en la nube; sin el rol `wolfcore_prueba` se omiten 13) |
| Comparación CI ↔ Laravel | `php tests/Paridad/paridad.php diamantes http://127.0.0.1:8201/ http://127.0.0.1:8202/` | `TODO IGUAL` (tarda unos 40 minutos; con `--modulo=4-anular` solo ese módulo) |
| Renovaciones | `php tests/Financiero/renovaciones.php` | `TODO CUADRA: 33 comprobaciones` |
| Dinero de principio a fin | `php tests/Financiero/e2e_operaciones.php` | `TODO CUADRA` (no correrla a la vez que la comparación) |

> Cierre el programa de prueba antes de correr `tests/Financiero/*.php` sobre la misma base. Esas pruebas devuelven los consecutivos a donde estaban y, si alguien está usando el programa, pueden chocar.

## 6. Qué revisar a mano (lo nuevo de hoy primero)

| # | Dónde | Qué hacer | Qué debe pasar |
|---|---|---|---|
| 0 | **Diseño nuevo del tablero y del menú** (vista previa) | Con sesión iniciada en Laravel (8202) abre `http://127.0.0.1:8202/interfaz_nueva`; para volver, el botón «Volver al diseño anterior» o `/interfaz_actual` | Tablero con saludo, «¿Qué vas a hacer?» con los accesos de tu perfil, caja de hoy, «Requiere atención» y gráficos a la vista; en el celular, barra inferior. Las cifras son las mismas del diseño actual. Solo cambia tu navegador |
| 0b | **Inicio de sesión, barra superior y Diamantes AI** (misma vista previa) | Con la vista previa activa, cierra sesión: el inicio de sesión sale con el diseño nuevo. Ya dentro, el buscador ancho de arriba y el botón «Diamantes AI» abajo a la derecha | Pregunta «¿Cuál es el saldo en caja?», «¿Cómo renuevo un contrato?» o «buscar el contrato 123». Si pides una operación («anula el contrato 123») responde que solo consulta. Cada consulta queda en `storage/logs/asistente-*.log` |
| 0b2 | **Reglas de caja, bajas, D14 y descargas** | Aplica `database/sql/2026-12_peticiones.sql` y `2026-12_reglas_caja_bajas_permisos.sql` y `2026-12_dias_atras.sql` en tu base `_prueba`, y vuelve a entrar. Cierra la caja con una diferencia y pide la baja de un artículo | El cierre y la baja quedan pendientes. Un administrador los resuelve en **Peticiones** (los suyos también, escribiendo por qué); la baja aprobada sale en **Informes › Bajas de Artículos**. En **Opciones › Sedes en Consulta** se habilita D14 y en **Copias de Seguridad** un administrador decide quién más descarga. En **Opciones › Días hacia Atrás** amplía los 3 días de una sede y quita la ampliación |
| 0b4 | **Controles de Contratos** | Aplica `database/sql/2026-12_controles_contratos.sql` en tu base `_prueba`, después de todas las demás de diciembre. Crea un precontrato de $1.200.000, ábrelo, agrega un artículo de $80.000 y guárdalo. Luego renueva, abona a capital y consulta el contrato | El total es $1.280.000. Cada operación entra una sola vez a la caja aunque des doble clic |
| 0b3 | **Traslado de artículos y faltantes** | Aplica `database/sql/2026-12_inventario_traslados_faltantes.sql` en tu base `_prueba`, y vuelve a entrar. En Informes › Inventario › Traslado de Artículos entrega dos a otra sede, entra con un usuario de esa sede, recibe uno, escribe qué pasó con el otro y vende el que llegó. En Artículos que Faltan anota y cierra uno del último conteo | En camino no se vende en ninguna sede. Al recibirlo lo vende la otra sede y su caja recibe el dinero. El faltante no cambia el artículo y solo lo cierra un administrador |
| 0b5 | **Etiquetas con QR y conteo del almacén** | Aplica `database/sql/2026-12_conteo_qr.sql` en tu base `_prueba` y otra vez `rol_aplicacion.sql`, y vuelve a entrar. En Vitrina y Etiquetas imprime tres con la opción Código QR. En Informes › Inventario › Contar con QR empieza un conteo de almacén, lee dos con la cámara, digita un número cualquiera y cierra. En Venta usa «Leer QR» | Dice «Contado» en cada una y avisa si el número no es de la sede. Al cerrar, el resto queda en Artículos que Faltan. Venta trae el artículo leído |
| 0c | **Peticiones, avisos y Diamantes AI por WhatsApp/Telegram** (simulados) | Aplica `database/sql/2026-12_peticiones.sql` en tu base `_prueba` y pon `WOLFCORE_PETICIONES=1` en el `.env`. Con la vista previa activa entra con un usuario sin permiso 86 y abre **Con aprobación › Actualizar datos de un cliente** | Cambia el teléfono de un cliente de prueba y pulsa **Enviar a revisión**; entra como administrador, aprueba en **Peticiones** y revisa que el dato cambió, que Eventos dice quién pidió y quién aprobó y que al usuario le aparece la respuesta en la campana. Para los mensajes simulados: `php artisan wolfcore:avisos --en-seco` y `php artisan wolfcore:ai-canal telegram <número de prueba> "caja"` (detalle en docs/modulos/7-avisos-peticiones.md §7) |
| 0d | **Centro de Automatizaciones y más Diamantes AI** | Con la vista previa activa entra como administrador y abre **Automatizaciones** en el menú (`http://127.0.0.1:8202/automatizaciones`) | Ves cada tarea con su estado y su próxima ejecución; **Simular** muestra lo que haría sin cambiar nada y queda en el historial. En Diamantes AI pregunta «Compara las ventas de este mes con el anterior» o «Genera un informe gerencial del mes» |
| 0e | **Login y diseño para personas mayores** | Con la vista previa activa cierra sesión y abre `http://127.0.0.1:8202/` (diamantes facetados, la elegida), luego `/?fondo=original` y `/?fondo=a` para comparar. Inicia sesión, pulsa **Aa Ver** en la barra y prueba letra Extragrande y Alto contraste; abre **Cierre de Caja** | El formulario es el mismo en las tres; en la B el botón «Activar movimiento suave» mueve los diamantes muy despacio y «Detener movimiento» los para. En la caja la letra crece, los importes quedan alineados a la derecha y todo se maneja con Tab |
| 0f | **Contratos y Renovaciones rediseñados** | Con la vista previa activa abre `http://127.0.0.1:8202/compras`, escribe una cédula de prueba, llena un artículo y pulsa **Revisar y crear contrato**; luego en `http://127.0.0.1:8202/renovacion_compras` escribe ese número de contrato, agrega 1 mes y pulsa **Revisar y renovar** | Ves los pasos arriba, el resumen con el valor y el interés por mes, y una ventana para confirmar o volver a corregir. Al guardar aparece «Contrato guardado» o «Renovación registrada» con el botón de imprimir |
| 0g | **Renovaciones** (trae los dos repositorios, §1) | Con la vista previa activa abre `http://127.0.0.1:8202/renovacion_compras`. Busca por número, cédula o nombre, elige los meses, agrega otro contrato del mismo cliente, elige Mixto y pulsa **Terminar** | Cada botón de meses dice el valor y hasta cuándo queda. Se guarda una sola renovación con todos los contratos y el historial la muestra. Para cobrar un contrato de otra sucursal cámbiala antes de buscar. Mayores: `/renovacion_compras_mayores`; vehículos: `/renovacion_compras_vehiculos` |
| 0h | **Consulta, mayores y vehículos** (trae los dos repositorios, §1) | Con la vista previa activa abre `http://127.0.0.1:8202/consulta_compras`, busca por número, cédula o nombre y pulsa **Renovar este contrato**. Para crear: `/compras_mayores` y `/compras_vehiculos` | Se ve lo que debe, lo que paga por retirar y toda la historia; el resumen del vehículo muestra su valor y se pueden adjuntar fotos |
| 0i | **Demostración de Contratos y Renovaciones** (trae los dos repositorios, §1) | `php artisan wolfcore:demostracion` crea seis contratos ficticios en tu base `_prueba` | Sigue el guion de [`DEMOSTRACION.md`](DEMOSTRACION.md) |
| 1 | Anular › Separado | Busca un separado activo (con su primer pago) | Aviso «Separado con abonos»: no deja anularlo y explica cancelar o anular antes los abonos |
| 2 | Separados › Cancelar | Cancela ese mismo separado | Se registra el egreso de devolución por lo abonado y el separado queda cerrado |
| 3 | Anular › Abono y luego Anular › Separado | Anula cada abono de otro separado y después el separado | Cada abono reversa su caja; después el separado sí se anula |
| 4 | Cerrar sesión | Con dos pestañas abiertas, cierra sesión en una y haz clic en cualquier menú de la otra | Pide iniciar sesión. Lo nuevo (que las llaves viejas de la sesión también dejen de servir) no se ve a simple vista: lo comprueba `tests/seguridad/ids_rotados.sh` de Proyectodiamantes |
| 5 | Anular › Retroventa de un vehículo | Anula el retiro de un vehículo | El contrato vuelve a vigente **y** el ingreso a caja queda anulado; el comprobante muestra el total real |
| 6 | Modificar › Movimientos | Busca movimientos | Responde rápido (antes de la migración del índice podía tardar más de 30 s) |
| 7 | Sistema › Copias de Seguridad | Crear, verificar y probar restauración | Igual en las dos aplicaciones; solo con el permiso 102 |
| 8 | Contratos, renovaciones, retroventas, ventas, separados, movimientos y cierre de caja | Haz una operación de cada una en Laravel (8202) | Mismo comprobante, misma caja y mismo cierre que en CodeIgniter |

## 7. Si algo no coincide

Escríbeme en el hilo con:

1. La pantalla (o la dirección completa, con el puerto).
2. El usuario de prueba con el que estabas.
3. Los pasos que hiciste.
4. Qué esperabas y qué viste, con una captura (sin datos reales de clientes).

Con eso lo reproduzco en el laboratorio de la nube, lo corrijo con su prueba y te aviso cuando esté en GitHub.

## 8. Lo que todavía no está en Laravel

Facturación electrónica, Mekano y DIAN (al final, por tu decisión); envíos reales de SMS y WhatsApp (apagados); `remate_semanal` y `fotos_heredadas` en las tareas programadas. Esas partes siguen funcionando en CodeIgniter.
