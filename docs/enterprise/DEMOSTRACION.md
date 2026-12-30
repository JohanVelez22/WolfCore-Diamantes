# Demostración de Contratos y Renovaciones

Con datos ficticios, en Windows y solo sobre `diamond_app_prueba` (WCD-DEMO-001). Dura unos 15 minutos. No envía mensajes ni toca producción.

## 1. Preparar

En PowerShell:

```
cd C:\Proyectos\proyectodiamantes
git checkout main
git pull
cd C:\Proyectos\WolfCore-Diamantes
git checkout main
git pull
composer install
$env:WOLFCORE_INSTANCIA = 'diamantes'
php artisan wolfcore:demostracion
.lab\iniciar.cmd
```

* Los dos repositorios son necesarios: las correcciones de los artículos (WCD-FIX-012 y 015) y del botón Quitar están repartidas entre los dos.
* Desde el 2026-12-24 el navegador toma solo los archivos nuevos. La primera vez, recargar la página con Ctrl + F5.
* La base debe tener las migraciones de [`GUIA-PRUEBA-LOCAL.md`](GUIA-PRUEBA-LOCAL.md) §2.
* El comando se niega a correr si el nombre de la base no termina en `_prueba`. Cada vez que se corre crea seis contratos más y muestra sus números; la primera vez empiezan en 10000001.
* Entrar en `http://127.0.0.1:8202/` con `prueba.admin` y abrir `http://127.0.0.1:8202/interfaz_nueva`.

| Contrato | Cliente | Cómo está |
|---|---|---|
| 10000001 | ANA DEMOSTRACION, 99000001 | Debe 2 meses de $100.000 |
| 10000002 | ANA DEMOSTRACION | Debe 4 meses de $60.000 |
| 10000003 | CARLOS DEMOSTRACION, 99000002 | Del día 31, al día, capital $3.500.000 |
| 10000004 | CARLOS DEMOSTRACION | Del día 31, ya abonó $500.000 |
| 10000001 de mayores | CARLOS DEMOSTRACION | Debe 1 mes de $800.000 |
| 10000001 de vehículos | CARLOS DEMOSTRACION | Debe 1 mes de $500.000 |

## 2. Contratos

| # | Dirección | Qué hacer | Qué debe pasar |
|---|---|---|---|
| 1 | `http://127.0.0.1:8202/compras` | Escribir una cédula nueva, los datos del cliente y un artículo con valor 0. Pulsar **Revisar y crear contrato** | Aviso rojo debajo del valor. No se pierde nada de lo escrito |
| 2 | La misma | Poner $100.000, agregar otros dos artículos de $200.000 y $300.000 y quitar el segundo | Quedan numerados 1 y 2, y el resumen dice $400.000 |
| 3 | La misma | **Revisar y crear contrato** y doble clic en **Confirmar** | Un solo contrato de $400.000 y se abre la impresión, con original y copia en una hoja |
| 4 | `http://127.0.0.1:8202/consulta_compras` | Buscar `10000004` | Lo que debe, lo que paga por retirar y su historia, con el abono y el valor inicial de $2.000.000 |
| 5 | `http://127.0.0.1:8202/consulta_compras_mayores` y `http://127.0.0.1:8202/consulta_compras_vehiculos` | Buscar `10000001` | Los mismos datos para mayores y para la moto. Para crear: `/compras_mayores` y `/compras_vehiculos` |

## 3. Renovaciones y abonos

| # | Dirección | Qué hacer | Qué debe pasar |
|---|---|---|---|
| 6 | `http://127.0.0.1:8202/consulta_compras` | Buscar `10000001` y pulsar **Renovar este contrato** | Llega a Renovaciones con el contrato cargado |
| 7 | `http://127.0.0.1:8202/renovacion_compras` | **Pagar 1 mes**; en «Otros contratos de este cliente» elegir 2 meses del 10000002 y **Agregar**; luego **Revisar y renovar** y confirmar | Un solo cobro de $220.000 y un comprobante con los dos contratos |
| 8 | La misma | Buscar `10000002` | Todavía debe 2 meses, así que no ofrece abonar a capital |
| 9 | La misma | Buscar `10000003`, **Abonar a capital**, escribir 9000000 y **Agregar** | Avisa que debe ser menor que $3.500.000 y deja el número como se escribió |
| 10 | La misma | Cambiarlo por 500000, **Agregar**, **Revisar y guardar el abono** y confirmar | Mismo número y misma fecha. Capital de $3.000.000, mes de $300.000 y los próximos cortes el 31, o el último día del mes si es más corto |

## 4. Pago y cuadre entre sucursales

Usa el mes que le quedó por pagar al 10000001.

| # | Sucursal | Dirección | Qué hacer | Qué debe pasar |
|---|---|---|---|---|
| 11 | Otra, por ejemplo D05 (se cambia arriba a la derecha) | `http://127.0.0.1:8202/renovacion_compras` | Elegir D01 en la lista, buscar `10000001`, **Pagar 1 mes** y confirmar | Avisa que es de otra sucursal. Los $100.000 entran solo a la caja de D05 |
| 12 | D05 | `http://127.0.0.1:8202/cuentas_sedes` | Escribir quién lleva el dinero y **Registrar entrega** | Sale de la caja de D05 y queda en tránsito |
| 13 | D01 | `http://127.0.0.1:8202/cuentas_sedes?ver=recibir` | **Llegó menos dinero**: 80.000 y qué pasó | Entran $80.000 a D01 y quedan $20.000 en Diferencias pendientes |
| 14 | D01 | `http://127.0.0.1:8202/cuentas_sedes?ver=diferencias` | **Llegó el dinero que faltaba** | Entran los $20.000 y el traslado queda conciliado |
| 15 | Las dos | `http://127.0.0.1:8202/cierre_caja` | Revisar el cierre | D01 recibió $100.000 y D05 quedó en 0 por esta operación |

**Letra grande en celular:** F12, icono de celular, 390 px de ancho; **Aa Ver** › Extragrande. Repetir los pasos 1, 7, 10 y 13.

## 5. Resultados en el laboratorio (2026-12-23)

Recorridos en navegador sobre una copia limpia, en escritorio y en celular con letra extragrande. Todas las comprobaciones pasan.

| Módulo | Casos límite comprobados |
|---|---|
| Contratos | Formulario vacío, sin artículo, valor 0, valor negativo, correo malo, volver y corregir, sin conexión, doble clic, reenviar, recargar, volver atrás, sesión vencida, impresión; normal, mayores y vehículo de principio a fin; quitar un artículo del medio |
| Renovaciones | Búsqueda vacía, inexistente y con signos; dos contratos juntos; doble clic; recargar; abono mayor, igual, vacío y válido; doble clic en el abono; segundo abono en el mismo corte; abono con meses por pagar; sesión vencida |
| Entre sucursales | Doble clic al pagar, entregar, recibir, completar y anular; motivo corto; entrega anulada; decimales; más dinero del enviado; menos dinero; faltante que aparece; confirmación anulada. Las dos cajas cuadran después de cada paso |

## 6. Volver a empezar

Correr otra vez `php artisan wolfcore:demostracion` y usar los números nuevos que muestra. Para dejar la base como estaba, restaurar la copia `_prueba`.

## Reconteo de artículos (WCD-UX-015 y WCD-UX-016)

En `http://127.0.0.1:8202/compras`, con una cédula nueva. Cada artículo es una tarjeta con su número y su botón **Quitar**; **Agregar artículo** está debajo del último.

1. Escribir ANILLO por 100000, TELEVISOR por 200000, CADENA por 300000, CELULAR por 400000 y COMPUTADOR por 500000. Al pie: **5 artículos, $1.500.000**.
2. **Quitar** el televisor. Al pie: **4 artículos, $1.300.000**; las tarjetas quedan numeradas de 01 a 04 y conservan sus datos.
3. Pulsar **Deshacer**: el televisor vuelve a su lugar. Quitarlo otra vez.
4. Agregar RELOJ por 150000. Mientras falten datos, el pie dice cuáles. Al final: **5 artículos, $1.450.000**.
5. Crear el contrato. La consulta, el contrato impreso, la caja y el inventario muestran los mismos 5 artículos por $1.450.000.

## Renovar varios contratos y quitar uno (WCD-UX-016)

1. En `http://127.0.0.1:8202/renovacion_compras`, agregar varios contratos del mismo cliente. Al pie: cuántos hay y el total por pagar.
2. **Quitar** uno: el total baja lo que valía ese contrato y los demás no cambian. **Deshacer** lo devuelve.
3. Recargar la página: la lista sigue igual.

## Modificar un contrato

En `http://127.0.0.1:8202/modificar_compras`, marcar **Modificar** en un artículo antes de escribir. Si el servidor no acepta el cambio, dice por qué, no guarda nada y lo escrito sigue en la pantalla.

## Recorrido de aceptación de 30 pasos (WCD-UX-017, 2026-12-24)

Los 30 pasos que pidió el dueño, en orden. `node tests/Interfaz/aceptacion_30.cjs` los hace solos (con `MOVIL=1`, en celular con letra extragrande) después de `php artisan wolfcore:demostracion`. Para hacerlos a mano:

1. Entrar, escoger la sucursal y crear un cliente de prueba.
2. Escribir los cinco artículos ($1.500.000), quitar el televisor ($1.300.000), agregar un reloj de $150.000 ($1.450.000), quitar la cadena ($1.150.000), subir el celular a $600.000 ($1.350.000) y quitar el anillo: **3 artículos, $1.250.000**.
3. Guardar como precontrato, recuperarlo y crear el contrato. Consultarlo e imprimirlo.
4. Renovar un contrato que debe meses: el mes vale el capital por su porcentaje y el vencimiento corre un mes.
5. Abonar $500.000 a capital en un contrato del día 31: baja el capital y conserva su número y su día.
6. Cambiar a la otra sucursal, renovar allá el mismo contrato ($100.000) y mirar Dinero entre sucursales en las dos.
7. Entregar al mensajero, volver a la sucursal del contrato y confirmar la recepción. La que cobró queda en $0.
8. Reimprimir y revisar el historial.

Para mostrar que no se pierde nada: desconectar la red antes de Confirmar, o cerrar la sesión en otra pestaña. La ventana avisa y el formulario sigue como estaba.

## 7. Demostración desde cero (WCD-OPS-011)

Para mostrar todo el proceso sobre un programa sin operaciones. La base se arma aparte y la copia de seguridad no se toca:

1. Crear la base de prueba con `tests/crear_base_prueba.sql` y `tests/crear_base_prueba_limpieza.sql` de Proyectodiamantes, y los SQL de WolfCore.
2. Correr `tests/crear_base_desde_cero.sql` de Proyectodiamantes. Borra clientes, contratos, ventas, compras, caja y eventos; deja los negocios, sus parámetros y tres avaluadores ficticios en cada uno. Se niega si el nombre de la base no termina en `_prueba`.
3. `php artisan wolfcore:demostracion --desde-cero`. Pone $20.000.000 en la caja de dos sucursales y crea cuatro contratos de meses anteriores.

| Contrato | Cliente | Cómo está | Para mostrar |
|---|---|---|---|
| 1001 | ANA MARIA LOPEZ CANO, 1000000001 | $1.000.000, debe 2 meses | Renovar |
| 1002 | CARLOS RAMIREZ SOTO, 1000000002 | $3.500.000, del día 31, al día | Abono a capital y retroventa |
| 1003 | JULIAN MEJIA ROJAS, 1000000003 | $800.000, más de 5 meses sin pagar | Centro de Remates |
| 2001, en otra sucursal | PAULA OSPINA VELEZ, 1000000004 | $1.200.000, debe 2 meses | Renovar desde la primera sucursal y mandar el dinero |

Contrato nuevo, cliente nuevo, compra directa, venta y cierre se hacen en el momento. `tests/Interfaz/recorrido_desde_cero.cjs` hace el mismo guion y compara la caja en cada paso.
