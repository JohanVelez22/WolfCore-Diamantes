# Fichas de trazabilidad por módulo

Cada módulo migrado tiene una ficha (`docs/modulos/<ola>-<modulo>.md`) que lo liga de punta a punta: **origen → especificación → código → diferencias → pruebas → verificación → activación**. La ficha se crea antes de escribir el código y se actualiza en cada commit del módulo.

## Plantilla

```markdown
# <Ola> · <Módulo>

| | |
|---|---|
| Estado | Especificado / En desarrollo / Verificado / Activo en Diamantes / Activo en Dollar |
| Riesgo | Bajo / Medio / Alto / Crítico (de INVENTARIO.md) |
| Permisos | nombre (posición en Diamantes / en Dollar) |

## 1. Origen (CodeIgniter, solo referencia)
Rutas, controladores::métodos, modelos::métodos, vistas y funciones/tablas dipei que usa; diferencias entre Diamantes y Dollar.

## 2. Especificación
Qué hace el módulo, en lenguaje del negocio: entradas, validaciones, consultas o funciones dipei que llama, salidas, casos límite, mensajes. Escrita leyendo el original y confirmada con su comportamiento real.

## 3. Implementación (Laravel)
Rutas, controlador, Form Request, servicio, vistas o componentes, configuración por instancia.

## 4. Diferencias con el original
Ids D-xx de DIFERENCIAS_APROBADAS.md (con su estado). Sin diferencias: "Ninguna".

## 5. Pruebas
PHPUnit (archivo::prueba), casos de paridad (tests/Paridad), E2E del repo original que aplican.

## 6. Verificación y activación
Fecha, instancia, resultado y commit (copiado de PARIDAD.md). Línea de Nginx con la que se activó y cómo revertir.
```

## Índice

| Ola | Módulo | Ficha | Estado |
|---|---|---|---|
| 0 | Sesión, inicio y cierre de sesión, layout, seguridad | [0-base.md](0-base.md) | Activo en Diamantes |
| 1 | Informes › Acumulado por usuario (piloto) | [1-acumulado-usuario.md](1-acumulado-usuario.md) | Activo en Diamantes · alineado con Proyectodiamantes 3.9.0 (D-05 ya corregida en el original) |
| 1 | Tablero (Panel) | [1-dashboard.md](1-dashboard.md) | Verificado en laboratorio |
| 1 | Informes › Caja (Operaciones Diarias) | [1-informe-caja.md](1-informe-caja.md) | Verificado en laboratorio |
| 1 | Búsqueda global (Ctrl+K) | [1-busqueda-global.md](1-busqueda-global.md) | Verificado en laboratorio |
| 1 | Vencidos › Proceso de remate (pantallas) | [1-compras-vencidas.md](1-compras-vencidas.md) | Verificado en laboratorio |
| 1 | Informes › Inventario | [1-inventario.md](1-inventario.md) | Verificado en laboratorio |
| 1 | Consultas › Compras | [1-consulta-compras.md](1-consulta-compras.md) | Verificado en laboratorio |
| 1 | Vencidos › Imprimir vencidos e Informes › Facturación | [1-imprimir-vencidos-facturas.md](1-imprimir-vencidos-facturas.md) | Verificado en laboratorio |
| 1 | Consultas › Ficha del Cliente | [1-ficha-cliente.md](1-ficha-cliente.md) | Verificado en laboratorio |
| 1 | Consultas › Otras Compraventas | [1-articulos-otras.md](1-articulos-otras.md) | Verificado en laboratorio |
| 1 | Gerencia › Flujo de Caja | [1-flujo-caja.md](1-flujo-caja.md) | Verificado en laboratorio |
| 1 | Gerencia › Vitrina y Etiquetas | [1-vitrina.md](1-vitrina.md) | Verificado en laboratorio |
| 1 | Gerencia › Pre-vencimientos | [1-prevencimientos.md](1-prevencimientos.md) | Verificado en laboratorio |
| 1 | Gerencia › Oro en Desuso | [1-oro-desuso.md](1-oro-desuso.md) | Verificado en laboratorio |
| 1 | Gerencia › Score de Clientes | [1-score.md](1-score.md) | Verificado en laboratorio |
| 1 | Gerencia › Indicadores y Metas | [1-indicadores.md](1-indicadores.md) | Verificado en laboratorio |
| 1 | Gerencia › Herramientas Gerenciales | [1-herramientas-gerenciales.md](1-herramientas-gerenciales.md) | Verificado en laboratorio |
| 1 | Gerencia › Avalúo de Joyas (lectura) | [1-avaluo.md](1-avaluo.md) | Verificado en laboratorio |
| 1 | Administración › Eventos | [1-eventos.md](1-eventos.md) | Verificado en laboratorio |
| 1 | Administración › Sistema de diseño | [1-eventos.md](1-eventos.md) | Verificado en laboratorio |
| 4 | Movimientos › Ingresos, egresos y movimientos M | [4-movimientos.md](4-movimientos.md) | Verificado en laboratorio |
| 4 | Modificar › Movimientos | [4-modificar-movimientos.md](4-modificar-movimientos.md) | Verificado en laboratorio |
| 4 | Movimientos › Cierre de Caja | [4-cierre-caja.md](4-cierre-caja.md) | Verificado en laboratorio |
| 4 | Compras › Contratos y compra directa | [4-contratos.md](4-contratos.md) | Verificado en laboratorio |
| 4 | Compras › Renovaciones | [4-renovaciones.md](4-renovaciones.md) | Verificado en laboratorio (factura sin enviar a Mekano) |
| 4 | Compras › Retroventas | [4-retroventas.md](4-retroventas.md) | Verificado en laboratorio (factura sin enviar a Mekano; retiro automático de vencidos sigue en CI) |
| 4 | Compras › Separados y abonos | [4-separados.md](4-separados.md) | Verificado en laboratorio (factura sin enviar a Mekano; A-1 decidida: opción 3, WCD-FIN-005) |
| 4 | Compras › Venta de compra directa | [4-ventas.md](4-ventas.md) | Verificado en laboratorio (factura sin enviar a Mekano) |
| 4 | Compras › Anular | [4-anular.md](4-anular.md) | Verificado en laboratorio (retiro de vehículo requiere la migración SQL, sin aplicar en producción; A-1 opción 3, WCD-FIN-005) |
| 4 | Operaciones › Dar de baja | [4-baja.md](4-baja.md) | Verificado en laboratorio |
| 4 | Vencidos › botones de Proceso de remate | [4-compras-vencidas.md](4-compras-vencidas.md) | Verificado en laboratorio |
| 4 | Vencidos › Retirar vencidos y decisión de remate | [4-remates.md](4-remates.md) | Verificado en laboratorio |
| 4 | Operaciones › Modificar compras y Corregir datos | [4-modificar-compras.md](4-modificar-compras.md) | Verificado en laboratorio |
| 4 | Consultas AJAX de una compra | [4-consultas-compra.md](4-consultas-compra.md) | Verificado en laboratorio |
| 4 | Consultas AJAX compartidas y cambio de negocio y de fecha | [4-global-misc.md](4-global-misc.md) | Verificado en laboratorio |
| 4 | Retiro automático de vencidos y consultas sueltas | [4-retroventa-automatica.md](4-retroventa-automatica.md) | Verificado en laboratorio |
| 4 | Informes › Inventario con la app móvil | [4-inventario-app-movil.md](4-inventario-app-movil.md) | Verificado en laboratorio |
| 4 | Páginas de error y mantenimiento | [4-errores.md](4-errores.md) | Verificado en laboratorio |
| 4 | Herramientas › Copias de Seguridad (lectura y escritura) y Estado del Sistema | [4-sistema.md](4-sistema.md) | Verificado en laboratorio |
| 0 | Pantalla de inicio de sesión | [1-inicio.md](1-inicio.md) | Verificado en laboratorio |
| 3 | Gerencia › Retirar oro en desuso | [3-oro-desuso-retirar.md](3-oro-desuso-retirar.md) | Verificado en laboratorio |
| 3 | Gerencia › PDF del resumen ejecutivo y etiquetas | [3-gerencia-pdf.md](3-gerencia-pdf.md) | Verificado en laboratorio |
| 3 | Gerencia › Exportaciones a Excel | [3-gerencia-excel.md](3-gerencia-excel.md) | Verificado en laboratorio |
| 3 | Compras › Imágenes | [3-imagenes.md](3-imagenes.md) | Verificado en laboratorio |
| 3 | Gerencia › Escrituras (Score, metas, precios del oro) | [3-gerencia-escrituras.md](3-gerencia-escrituras.md) | Verificado en laboratorio |
| 3 | Herramientas › Exportar a Plano, Parámetros y Plan de Cuentas | [3-planos.md](3-planos.md) | Verificado en laboratorio |
| 3 | Centro de Configuración | [3-configuracion.md](3-configuracion.md) | Verificado en laboratorio |
| 3 | Precios Almacén | [3-precios-almacen.md](3-precios-almacen.md) | Verificado en laboratorio |
| 3 | Información del Punto | [3-negocio.md](3-negocio.md) | Verificado en laboratorio |
| 4 | Informes › Inventario › Contar con QR | [9-conteo-qr.md](9-conteo-qr.md) | Verificado en laboratorio |
| 3 | Clientes (consulta y actualización) | [3-clientes.md](3-clientes.md) | Verificado en laboratorio |
| 3 | Administración › Usuarios | [3-usuarios.md](3-usuarios.md) | Verificado en laboratorio |
| 3 | Administración › Avaluadores | [3-avaluadores.md](3-avaluadores.md) | Verificado en laboratorio |
| 2 | Imprimibles › PDF (FPDF) | [2-impresiones.md](2-impresiones.md) | Verificado en laboratorio |
| 2 | Imprimibles › Tiquetes POS | [2-impresiones.md](2-impresiones.md) | Verificado en laboratorio |
| 2 | Consulta pública por QR | [2-impresiones.md](2-impresiones.md) | Verificado en laboratorio |
| 2 | Imprimibles › Duplicados | [2-impresiones.md](2-impresiones.md) | Verificado en laboratorio |
| 2 | Vencidos › Imprimir contratos vencidos (fechas) | [2-impresiones.md](2-impresiones.md) | Verificado en laboratorio |
