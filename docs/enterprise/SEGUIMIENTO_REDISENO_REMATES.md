# Seguimiento del rediseño de Remates

Corte: 29 de diciembre de 2026. Solo laboratorio, con una copia de prueba. Producción sin autorizar y sin tocar.

El porcentaje es la cantidad de requisitos verificados con una prueba dividida entre el total. Lo hecho sin comprobar y lo que depende de otra persona no suma.

| Componente | Remates |
|---|---|
| Funcionalidades | 🟢 100 % (17 de 17) |
| Reglas comerciales | 🟠 83 % (5 de 6) |
| Diseño visual | 🟠 83 % (5 de 6) |
| Matemáticas financieras | 🟢 100 % (4 de 4) |
| Inventario | 🟢 100 % (5 de 5) |
| Caja | 🟢 100 % (3 de 3) |
| Permisos | 🟠 75 % (3 de 4) |
| Historial | 🟢 100 % (4 de 4) |
| Impresión | 🟠 67 % (2 de 3) |
| Integraciones | 🟢 100 % (5 de 5) |
| Pruebas automatizadas | 🟢 100 % (2 de 2) |
| Pruebas en navegador | 🟢 100 % (2 de 2) |
| Rendimiento | 🟢 100 % (2 de 2) |
| Laboratorio Windows | 🟡 0 % (0 de 1) |
| Documentación | 🟢 100 % (5 de 5) |
| **AVANCE TOTAL** | **🟡 93 % (64 de 69)** |

## Requisitos y evidencia

### Funcionalidades

| Requisito | Estado | Evidencia |
|---|---|---|
| Preparar bajo demanda, con fecha de evaluación y sin calendario obligatorio | 🟢 Verificado | `tests/Financiero/remates.php` |
| Clasificación automática de todos los contratos, con el porqué de cada uno | 🟢 Verificado | `tests/Financiero/remates.php` |
| Cuatro meses de calendario, cinco de referencia y más de cinco como caso especial | 🟢 Verificado | `tests/Financiero/remates.php` |
| Aviso en la pantalla abierta cuando alguien paga mientras se prepara el remate | 🟢 Verificado | `tests/Interfaz/pago_durante_remate.cjs` |
| Elegir uno, varios o todos los elegibles, con totales al instante | 🟢 Verificado | `tests/Interfaz/centro_remates.cjs` |
| Diecinueve motivos de aplazamiento con observación, fecha de revisión y fechas rápidas | 🟢 Verificado | `tests/Financiero/remates.php` |
| Aplazar uno o varios a la vez | 🟢 Verificado | `tests/Financiero/remates.php` |
| Promesas de pago: vigente, cumplida y vencida | 🟢 Verificado | `tests/Financiero/remates.php` |
| Borrador que se recupera al volver | 🟢 Verificado | `tests/Interfaz/centro_remates.cjs` |
| Comparador de original, renovación y hoy, con línea de tiempo y fotos | 🟢 Verificado | `tests/Interfaz/recorrido_remate.cjs` |
| Actualizar la lista con el remate abierto | 🟢 Verificado | `tests/Interfaz/recorrido_remate.cjs` |
| Remate completo del contrato, todo o nada | 🟢 Verificado | `tests/Financiero/remates.php` |
| Compras posteriores de a uno o juntas, sin repetir artículos | 🟢 Verificado | `tests/Interfaz/recorrido_remate.cjs` |
| Configurar motivos, fechas y reglas, con historial | 🟢 Verificado | `tests/Financiero/remates.php` |
| Informes, gráficas, actas e historial | 🟢 Verificado | `tests/Interfaz/centro_remates.cjs` |
| Mayores y vehículos vencidos en el Centro, con su retiro ya escrito | 🟢 Verificado | `tests/Interfaz/remate_mayores.cjs` |
| Cambiar de sucursal desde el Centro | 🟢 Verificado | `tests/Interfaz/remate_mayores.cjs` |

### Reglas comerciales

| Requisito | Estado | Evidencia |
|---|---|---|
| Pagar al menos un mes saca el contrato de remate en la misma operación: los once casos | 🟢 Verificado | `tests/Financiero/salida_remate.php` |
| Queda debiendo lo que falta, con ese mismo número de meses hábiles, y el capital no cambia | 🟢 Verificado | `tests/Financiero/salida_remate.php` |
| Ninguna lista, nueva o de siempre, lo vuelve a incluir mientras tenga meses hábiles | 🟢 Verificado | `tests/Financiero/salida_remate.php` |
| Anular la renovación devuelve los meses y, si el remate sigue abierto, el contrato vuelve a él | 🟢 Verificado | `tests/Financiero/salida_remate.php` |
| Un pago rechazado, incompleto o interrumpido no saca el contrato de remate | 🟢 Verificado | `tests/Financiero/salida_remate.php` |
| Cómo bajan los meses hábiles con el tiempo | 🟠 Depende de otra persona | Pregunta 073. Mientras tanto bajan uno por mes |

### Diseño visual

| Requisito | Estado | Evidencia |
|---|---|---|
| Ocho tamaños de pantalla, de 360 × 800 a 1920 × 1080, sin nada cortado ni palabras partidas, en los dos diseños | 🟢 Verificado | `tests/Interfaz/centro_remates.cjs` |
| Aumento de 125, 150, 175 y 200 % | 🟢 Verificado | `tests/Interfaz/centro_remates.cjs` |
| Letra desde 16 px | 🟢 Verificado | `tests/Interfaz/centro_remates.cjs` |
| Confirmar siempre a la vista | 🟢 Verificado | `tests/Interfaz/centro_remates.cjs` |
| Uso con teclado y foco visible | 🟢 Verificado | `tests/Interfaz/centro_remates.cjs` |
| Revisión con usuarios mayores de la empresa | 🟠 Depende de otra persona | Necesita una persona de la sucursal |

### Matemáticas financieras

| Requisito | Estado | Evidencia |
|---|---|---|
| Aplazar no cambia capital, tasa, vencimiento ni pagos | 🟢 Verificado | `tests/Interfaz/recorrido_remate.cjs` |
| El remate deja el mismo retiro y la misma caja que la pantalla de siempre | 🟢 Verificado | `tests/Financiero/remates.php` |
| Fechas del 29, 30, 31 y año bisiesto | 🟢 Verificado | `tests/Financiero/remates.php` |
| El abono a capital no altera la antigüedad y baja el capital evaluado | 🟢 Verificado | `tests/Financiero/remates.php` |

### Inventario

| Requisito | Estado | Evidencia |
|---|---|---|
| Los cinco artículos quedan en remate a la vez | 🟢 Verificado | `tests/Interfaz/recorrido_remate.cjs` |
| Compras de dos, uno y dos juntos: quedan 5, 3, 2 y 0, con descripción, peso y categoría iguales | 🟢 Verificado | `tests/Interfaz/recorrido_remate.cjs` |
| Comprar dos veces el mismo artículo se rechaza | 🟢 Verificado | `tests/Interfaz/recorrido_remate.cjs` |
| Si falla un artículo no queda nada a medias | 🟢 Verificado | `tests/Financiero/remates.php` |
| Un remate con artículos ya comprados no se anula: primero la compra y después el remate | 🟢 Verificado | `tests/Interfaz/cierre_remates.cjs` |

### Caja

| Requisito | Estado | Evidencia |
|---|---|---|
| Un ingreso por contrato rematado | 🟢 Verificado | `tests/Interfaz/centro_remates.cjs` |
| Una salida por cada compra, por el costo de sus artículos | 🟢 Verificado | `tests/Interfaz/recorrido_remate.cjs` |
| Doble clic, dos personas y reintento no duplican dinero | 🟢 Verificado | `tests/Interfaz/centro_remates.cjs` |

### Permisos

| Requisito | Estado | Evidencia |
|---|---|---|
| La cajera consulta, prepara, marca y propone | 🟢 Verificado | `tests/Interfaz/recorrido_remate.cjs` |
| Solo la gerencia autoriza y confirma | 🟢 Verificado | `tests/Feature/Remates/CentroRematesTest.php` |
| Sin permiso no entra ni por la dirección | 🟢 Verificado | `tests/Feature/Remates/CentroRematesTest.php` |
| Quién compra los artículos: el perfil ADMINISTRADOR no tiene hoy ese permiso | 🟠 Depende de otra persona | Decide dirección; no se cambió |

### Historial

| Requisito | Estado | Evidencia |
|---|---|---|
| Entradas y salidas de remate de cada contrato, con el pago que lo sacó | 🟢 Verificado | `tests/Interfaz/pago_durante_remate.cjs` |
| Quién registró, quién autorizó, cuándo, motivo y próxima revisión | 🟢 Verificado | `tests/Interfaz/recorrido_remate.cjs` |
| Cambios de motivo y aplazamientos seguidos conservan lo anterior | 🟢 Verificado | `tests/Financiero/remates.php` |
| Cambios de configuración con fecha y persona | 🟢 Verificado | `tests/Financiero/remates.php` |

### Impresión

| Requisito | Estado | Evidencia |
|---|---|---|
| Resumen en PDF y Excel con los mismos totales de la pantalla | 🟢 Verificado | `tests/Interfaz/centro_remates.cjs` |
| Reimprimir el acta no repite movimientos | 🟢 Verificado | `tests/Interfaz/centro_remates.cjs` |
| Impresión en papel en la sucursal | 🟠 Depende de otra persona | Necesita la impresora de la sucursal |

### Integraciones

| Requisito | Estado | Evidencia |
|---|---|---|
| Pagos, renovaciones y abonos sacan al contrato del remate | 🟢 Verificado | `tests/Financiero/remates.php` |
| Pago en otra sucursal: confirmado, por verificar y en conciliación | 🟢 Verificado | `tests/Financiero/remates.php` |
| Las pantallas de siempre siguen iguales al programa actual | 🟢 Verificado | Comparación con el programa actual sin diferencias: remates, compras vencidas, renovaciones y anular |
| Las pantallas de siempre respetan los aplazamientos | 🟢 Verificado | `tests/Financiero/remates.php` |
| Recorrido de un mismo contrato desde precontrato hasta la última compra | 🟢 Verificado | tests/Interfaz/recorrido_cliente.cjs y tests/Interfaz/recorrido_remate.cjs |

### Pruebas automatizadas

| Requisito | Estado | Evidencia |
|---|---|---|
| Los 65 casos de la orden | 🟢 Verificado | tests/Financiero/remates.php y tests/Interfaz/centro_remates.cjs |
| Pruebas completas del programa | 🟢 Verificado | 584 de 584 |

### Pruebas en navegador

| Requisito | Estado | Evidencia |
|---|---|---|
| Cajera, gerencia y administrador hacen el proceso completo | 🟢 Verificado | `tests/Interfaz/recorrido_remate.cjs` |
| Sin conexión, doble clic, dos personas y borrador | 🟢 Verificado | `tests/Interfaz/centro_remates.cjs` |

### Rendimiento

| Requisito | Estado | Evidencia |
|---|---|---|
| Medición con 100 y 500 contratos | 🟢 Verificado | `tests/Rendimiento/remates_antes_despues.cjs` |
| Clasificar todos los contratos de una sede en menos de dos segundos | 🟢 Verificado | `tests/Financiero/remates.php` |

### Laboratorio Windows

| Requisito | Estado | Evidencia |
|---|---|---|
| Instalado y probado en el equipo con Windows | 🟡 En curso | La base se instala en la copia de Windows y pasan las reglas de remate y las 574 pruebas del programa. Faltan las pantallas |

### Documentación

| Requisito | Estado | Evidencia |
|---|---|---|
| Ficha técnica del módulo | 🟢 Verificado | `docs/modulos/4-centro-remates.md` |
| Manual para la cajera y la gerencia | 🟢 Verificado | `docs/manuales/remates.md` |
| Comparación de procesos y ahorro medido | 🟢 Verificado | Informe ejecutivo en PDF |
| Reglas de contratos, renovaciones y remates | 🟢 Verificado | `docs/enterprise/REGLAS_COMERCIALES_CONTRATOS_RENOVACIONES_REMATES.md` |
| Plan de reversión, ensayado en la copia | 🟢 Verificado | `database/sql/reversion/2026-12_centro_remates_revertir.sql` |

## Tablero de la primera orden (19 componentes)

| Componente | Estado |
|---|---|
| Comparación con el sistema anterior | 🟢 |
| Pantalla única | 🟢 |
| Clasificación automática | 🟢 |
| Plantillas de aplazamiento | 🟢 |
| Aplazamiento individual | 🟢 |
| Aplazamiento masivo | 🟢 |
| Comparador de contrato y renovación | 🟢 |
| Promesas de pago | 🟢 |
| Pagos entre sucursales | 🟢 |
| Confirmación del remate | 🟢 |
| Inventario | 🟢 |
| Caja | 🟢 |
| Autorizaciones y permisos | 🟢 |
| Compras posteriores | 🟢 |
| Configuración | 🟢 |
| Reportes y gráficas | 🟢 |
| Actas e historial | 🟢 |
| Pruebas | 🟢 |
| Documentación | 🟢 |

## Medición: el mismo remate, antes y después

Contratos sintéticos de un artículo. Uno de cada diez se aplaza hasta fin de mes; el resto se remata.

| Contratos | Proceso | Clics | Datos escritos | Pantallas | Espera del programa |
|---|---|---|---|---|---|
| 100 | De siempre | 25 | 14 | 2 | 6,7 s |
| 100 | Centro de Remates | 9 | 11 | 2 | 2,5 s |
| 500 | De siempre | 65 | 54 | 2 | 10,7 s |
| 500 | Centro de Remates | 9 | 51 | 2 | 6,5 s |

La espera es lo que tarda el programa, medido una vez en el laboratorio. **No** incluye lo que tarda una persona en leer y decidir: eso hay que medirlo en una sucursal.

Comprar cada contrato rematado: en «Compras Vencidas Almacén» hay seis datos obligatorios en blanco (avaluador, contrato, detalle, peso, valor y valor mínimo). En «Artículos Rematados» se escribe uno, el precio de venta.

## Pendiente

* Pregunta 073: cómo bajan los meses hábiles después de pagar. Mientras tanto bajan uno por mes. Decide dirección.
* Quién compra los artículos rematados: el perfil ADMINISTRADOR no tiene hoy el permiso de compra (35). No se cambió.
* Mayores y vehículos: el Centro los lista y abre su retiro con el contrato escrito, uno por uno. La base no admite su retiro automático.
* Pantallas en el laboratorio de Windows (falta copiar allí Proyectodiamantes), impresión en papel y prueba con usuarios de una sucursal.
