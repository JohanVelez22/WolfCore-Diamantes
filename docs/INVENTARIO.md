# Inventario para la migración a Laravel

> Generado el 17-11-2026 leyendo (sin modificar) `C:\Proyectos\WolfCore Diamantes` (commit `c959d37`) y `C:\Proyectos\WolfCore Dollar` (commit `36781e1`).
> Métricas automáticas (líneas, métodos públicos, rutas en `routes.php`, escrituras, funciones `dipei.*`) + clasificación revisada a mano.
> "Diferencia D/L" = líneas distintas entre Diamantes y Dollar ignorando espacios y finales de línea.

## Resumen

| | Diamantes | Dollar | Unión |
|---|---:|---:|---:|
| Controladores | 73 | 72 | 73 (solo D: `C_ArticulosOtras`) |
| Modelos | 53 | 52 | 53 (solo D: `M_ArticulosOtras`) |
| Vistas | 158 | 156 | 159 |
| Archivos de `application/` distintos (sin SDK de AWS) | | | 182, de ellos 1 solo por espacios |
| Funciones PL/pgSQL en `dipei` (copia local) | 61 | 60 | se llaman, no se reescriben |
| Disparadores en `dipei` (copia local) | 205 | 193 | se conservan |
| Tablas en `dipei` | 75 | 75 | sin cambios de esquema |
| Usuarios / negocios (copia local) | 72 / 17 | 11 / 8 | negocios = datos, no código |

**Riesgo**: *Bajo* = solo lectura. *Medio* = escribe catálogos o configuración, o imprime documentos que deben salir idénticos, o expone datos sin sesión. *Alto* = escribe datos sensibles (usuarios, contabilidad, inventario) o seguridad. *Crítico* = mueve dinero o consecutivos, o factura.

**Olas**: se migra una ola solo cuando la anterior está verificada. Dentro de cada ola el orden es el de la tabla.

## Controladores (73)

| Ola | Controladores | Riesgo |
|---|---:|---|
| 0 · Base (sesión, layout, permisos) | 6 | 4 Bajo, 1 Alto, 1 Medio |
| 1 · Consultas e informes (solo lectura) | 17 | 17 Bajo |
| 2 · Impresiones y QR público | 5 | 5 Medio |
| 3 · Clientes, inventario y catálogos | 19 | 13 Medio, 2 Bajo, 4 Alto |
| 4 · Caja, contratos, abonos y remates | 19 | 5 Alto, 4 Medio, 10 Crítico |
| 5 · Integraciones y sistema | 7 | 1 Medio, 1 Crítico, 5 Alto |

### Ola 0 · Base (sesión, layout, permisos)

| Controlador | Repos | Diferencia D/L | Líneas | Métodos | Rutas | Riesgo | Qué hace / por qué |
|---|---|---|---:|---:|---:|---|---|
| `C_Index.php` | Ambas | igual | 20 | 1 | 2 | Bajo | Entrada: login o dashboard |
| `C_Error.php` | Ambas | igual | 44 | 3 | 3 | Bajo | Páginas 404/500/mantenimiento |
| `misc/C_Login.php` | Ambas | 13 líneas | 205 | 3 | 2 | Alto | Login con dipei.loguear, bloqueo por usuario/IP, sesión compartida |
| `misc/C_Sesion.php` | Ambas | igual | 37 | 1 | 1 | Bajo | Latido/estado de sesión (AJAX) |
| `misc/C_GlobalMisc.php` | Ambas | 24 líneas | 276 | 11 | 9 | Medio | Cambiar negocio/fecha (reescribe permisos en sesión) y búsquedas AJAX comunes |
| `misc/C_Notificaciones.php` | Ambas | 44 líneas | 237 | 1 | 1 | Bajo | Campana de avisos (solo lectura; lee pendientes Mekano) |

### Ola 1 · Consultas e informes (solo lectura)

| Controlador | Repos | Diferencia D/L | Líneas | Métodos | Rutas | Riesgo | Qué hace / por qué |
|---|---|---|---:|---:|---:|---|---|
| `misc/C_BusquedaGlobal.php` | Ambas | igual | 227 | 1 | 1 | Bajo | Buscador global (solo lectura) |
| `dashboard/C_Dashboard.php` | Ambas | 18 líneas | 234 | 2 | 2 | Bajo | Dashboard y cifras JSON (solo lectura) |
| `informes/C_InformesAcumuladoUsuario.php` | Ambas | igual | 72 | 1 | 1 | Bajo | **PILOTO**: informe de solo lectura, 1 consulta, permiso 85 |
| `informes/C_Informes.php` | Ambas | igual | 191 | 8 | 8 | Bajo | Formularios de informes (solo lectura) |
| `informes/C_InformesCaja.php` | Ambas | igual | 210 | 1 | 1 | Bajo | Informe de caja diario (solo lectura, cifras de dinero) |
| `informes/C_InformeInventario.php` | Ambas | espacios | 470 | 3 | 3 | Bajo | Inventario vigente/almacén (solo lectura) |
| `informes/C_InformesComprasVencidas.php` | Ambas | igual | 100 | 3 | 3 | Bajo | Listado de vencidos (solo lectura) |
| `informes/C_Facturacion.php` | Ambas | igual | 47 | 1 | 1 | Bajo | Informe de facturación (solo lectura) |
| `compras/C_ConsultaCompras.php` | Ambas | 23 líneas | 418 | 14 | 6 | Bajo | Consultas de contratos y almacén (solo lectura) |
| `compras/C_ArticulosOtras.php` | Solo Diamantes | — | 67 | 2 | 2 | Bajo | Solo Diamantes: artículos en otras compraventas del grupo |
| `clientes/C_FichaCliente.php` | Ambas | igual | 72 | 1 | 1 | Bajo | Ficha del cliente (solo lectura, datos personales) |
| `sistema/C_EstadoSistema.php` | Ambas | igual | 46 | 1 | 1 | Bajo | Estado del sistema (solo lectura, admin) |
| `admin/C_Admin.php` | Ambas | igual | 249 | 1 | 1 | Bajo | Eventos y auditoría (solo lectura) |
| `admin/C_SistemaDiseno.php` | Ambas | 2 líneas | 38 | 1 | 1 | Bajo | Página del sistema de diseño |
| `gerencia/C_Vitrina.php` | Ambas | igual | 131 | 4 | 4 | Bajo | Vitrina, exportar y etiquetas (lectura; etiquetas PDF) |
| `gerencia/C_FlujoCaja.php` | Ambas | igual | 88 | 3 | 3 | Bajo | Flujo de caja (solo lectura) |
| `gerencia/C_Gerencia.php` | Ambas | igual | 236 | 4 | 4 | Bajo | Tablero gerencial y PDF (lectura) |

### Ola 2 · Impresiones y QR público

| Controlador | Repos | Diferencia D/L | Líneas | Métodos | Rutas | Riesgo | Qué hace / por qué |
|---|---|---|---:|---:|---:|---|---|
| `consulta_qr/C_info_contrato.php` | Ambas | 23 líneas | 298 | 3 | 3 | Medio | QR PÚBLICO del contrato (sin sesión, firma QR_FIRMA_DESDE) |
| `imprimibles/C_Imprimibles.php` | Ambas | 11 líneas | 391 | 9 | 10 | Medio | PDF de contratos y tirillas POS: deben salir idénticos |
| `imprimibles/C_Duplicados.php` | Ambas | 211 líneas | 262 | 3 | 3 | Medio | Duplicados de contrato/renovación/movimiento |
| `informes/C_ImprimirComprasVencidas.php` | Ambas | igual | 50 | 1 | 1 | Medio | Impresión de vencidos |
| `informes/C_ImprimirContratosVencidos.php` | Ambas | igual | 116 | 2 | 2 | Medio | PDF de contratos vencidos |

### Ola 3 · Clientes, inventario y catálogos

| Controlador | Repos | Diferencia D/L | Líneas | Métodos | Rutas | Riesgo | Qué hace / por qué |
|---|---|---|---:|---:|---:|---|---|
| `gerencia/C_Score.php` | Ambas | igual | 131 | 5 | 5 | Medio | Score de clientes; recalcular escribe (fn_cliente_score_recalcular) |
| `gerencia/C_Indicadores.php` | Ambas | igual | 110 | 3 | 3 | Medio | Indicadores y metas (escribe gerencia_meta) |
| `gerencia/C_Avaluo.php` | Ambas | igual | 148 | 4 | 4 | Medio | Avalúo de joyas y precios del oro (escribe precios e historial) |
| `imagenes/C_Imagenes.php` | Ambas | 7 líneas | 184 | 4 | 1 | Medio | Fotos de compras: servir solo con sesión, subir |
| `clientes/C_Clientes.php` | Ambas | 15 líneas | 179 | 5 | 5 | Medio | Crear/modificar clientes (datos personales) |
| `avaluadores/C_Avaluadores.php` | Ambas | igual | 53 | 1 | 1 | Bajo | Listado de avaluadores |
| `avaluadores/C_EditarAvaluadores.php` | Ambas | igual | 49 | 1 | 1 | Bajo | Formulario de edición |
| `avaluadores/C_GuardarAvaluadores.php` | Ambas | igual | 63 | 1 | 1 | Medio | Crear avaluador (escribe) |
| `avaluadores/C_ActualizarAvaluadores.php` | Ambas | igual | 100 | 3 | 3 | Medio | Actualizar/inhabilitar avaluador (escribe) |
| `usuarios/C_Usuarios.php` | Ambas | igual | 49 | 1 | 1 | Medio | Listado de usuarios |
| `usuarios/C_EditarUsuarios.php` | Ambas | igual | 75 | 2 | 2 | Medio | Formulario de usuario |
| `usuarios/C_GuardarUsuarios.php` | Ambas | igual | 84 | 1 | 1 | Alto | Crear usuario: clave bcrypt y cadena de permisos |
| `usuarios/C_ActualizarUsuarios.php` | Ambas | igual | 165 | 5 | 5 | Alto | Cambiar clave/permisos/estado de usuarios |
| `negocio/C_Negocios.php` | Ambas | igual | 81 | 1 | 1 | Medio | Datos del negocio |
| `negocio/C_GuardarNegocio.php` | Ambas | 24 líneas | 284 | 4 | 4 | Alto | Negocio y resoluciones de facturación (info_factura) |
| `almacen/C_PreciosAlmacen.php` | Ambas | igual | 188 | 4 | 4 | Medio | Precios de almacén (escribe en lote) |
| `archivos_planos/C_PlanCuentas.php` | Ambas | igual | 195 | 6 | 6 | Medio | Plan de cuentas (PUC) y parámetros de caja |
| `archivos_planos/C_Planos.php` | Ambas | igual | 247 | 7 | 7 | Alto | Archivos planos contables: deben ser idénticos byte a byte |
| `sistema/C_Configuracion.php` | Ambas | igual | 237 | 8 | 8 | Medio | Configuración del sistema (historial) |

### Ola 4 · Caja, contratos, abonos y remates

| Controlador | Repos | Diferencia D/L | Líneas | Métodos | Rutas | Riesgo | Qué hace / por qué |
|---|---|---|---:|---:|---:|---|---|
| `gerencia/C_OroDesuso.php` | Ambas | igual | 101 | 4 | 4 | Alto | Oro en desuso: da de baja en lote (fn_compra_baja) |
| `compras/C_Compras.php` | Ambas | igual | 405 | 11 | 7 | Medio | Formularios de compra (lectura, arma pantallas de contrato) |
| `compras/C_GuardarCompras.php` | Ambas | 4 líneas | 487 | 4 | 2 | Crítico | Nuevo contrato: fn_compra_nueva, fotos, consecutivo, POS |
| `compras/C_ModificarCompras.php` | Ambas | 9 líneas | 363 | 8 | 7 | Alto | Modificar/corregir contratos |
| `compras/C_RenovacionCompras.php` | Ambas | 2 líneas | 261 | 5 | 5 | Crítico | Renovación: fn_prorroga_nueva, factura Mekano |
| `compras/C_RetroventaCompras.php` | Ambas | 19 líneas | 787 | 10 | 10 | Crítico | Retroventa, abono a capital, vencidos: fn_retiro_* |
| `compras/C_SepararCompras.php` | Ambas | 8 líneas | 424 | 9 | 9 | Crítico | Separados y abonos: fn_separado_*, fn_abono_nuevo |
| `compras/C_VentaCompras.php` | Ambas | 5 líneas | 352 | 4 | 4 | Crítico | Venta de almacén y multipago: fn_venta_nueva, Mekano |
| `compras/C_BajaCompras.php` | Ambas | igual | 134 | 4 | 4 | Alto | Dar de baja: fn_compra_baja |
| `compras/C_AnularCompras.php` | Ambas | 12 líneas | 341 | 3 | 3 | Crítico | Anulaciones: fn_*_inactivar |
| `compras/C_ComprasVencidas.php` | Ambas | 19 líneas | 189 | 5 | 4 | Alto | Vencidas a almacén (retiro automático) |
| `informes/C_RetirarComprasVencidas.php` | Ambas | igual | 160 | 5 | 3 | Alto | Retirar vencidos (transacción) |
| `informes/C_Remates.php` | Ambas | 2 líneas | 253 | 6 | 6 | Crítico | Remates: lote, decisión SÍ/NO/APLAZAR, retirar, PDF |
| `movimientos/C_Movimientos.php` | Ambas | 3 líneas | 66 | 4 | 6 | Medio | Pantallas de movimientos |
| `movimientos/C_Ingresos.php` | Ambas | igual | 46 | 1 | 1 | Medio | Formulario de ingresos de caja |
| `movimientos/C_Egresos.php` | Ambas | igual | 46 | 1 | 1 | Medio | Formulario de egresos de caja |
| `movimientos/C_GuardarMovimientos.php` | Ambas | igual | 117 | 1 | 1 | Crítico | Guardar movimiento: fn_movimiento_nuevo |
| `movimientos/C_ModificarMovimientos.php` | Ambas | igual | 231 | 5 | 5 | Crítico | Modificar movimiento: fn_movimiento_modificar |
| `movimientos/C_CierreCaja.php` | Ambas | 6 líneas | 277 | 4 | 4 | Crítico | Cierre de caja y su PDF/POS |

### Ola 5 · Integraciones y sistema

| Controlador | Repos | Diferencia D/L | Líneas | Métodos | Rutas | Riesgo | Qué hace / por qué |
|---|---|---|---:|---:|---:|---|---|
| `gerencia/C_Prevencimientos.php` | Ambas | igual | 168 | 5 | 5 | Medio | Prevencimientos; envía avisos por WhatsApp/SMS |
| `facte/C_Facte.php` | Ambas | 4 líneas | 220 | 7 | 2 | Crítico | Facturación electrónica con Mekano |
| `facte/C_PendientesMekano.php` | Ambas | 82 líneas | 65 | 3 | 3 | Alto | Pendientes en Mekano, documento soporte, notas |
| `mensajes/C_Mensajes.php` | Ambas | igual | 242 | 11 | 8 | Alto | WhatsApp (Meta) y SMS (AWS SNS) |
| `mensajes/C_TareaAutomaticaWp.php` | Ambas | igual | 113 | 1 | 1 | Alto | Tarea automática de WhatsApp (API-Key, sin CSRF) |
| `sistema/C_Respaldos.php` | Ambas | igual | 238 | 10 | 10 | Alto | Copias de seguridad (pg_dump/pg_restore) |
| `sistema/C_Tareas.php` | Ambas | 64 líneas | 174 | 8 | 2 | Alto | Tareas por consola (respaldo, verificar, restaurar) |

## Modelos (53)

La ola de un modelo es la del primer controlador que lo usa. Los modelos compartidos (sobre todo `M_GlobalMisc`, 44 métodos) se migran por métodos: primero los de lectura y los de escritura cuando llega su ola.

| Modelo | Repos | Diferencia D/L | Líneas | Métodos | Escrituras | Funciones `dipei` | Lo usan | Ola |
|---|---|---|---:|---:|---:|---|---:|---:|
| `admin/M_Admin.php` | Ambas | igual | 330 | 8 | 0 | `evento` | 0 | — |
| `almacen/M_PreciosAlmacen.php` | Ambas | igual | 330 | 7 | 7 |  | 1 | 3 |
| `anular/M_Anular.php` | Ambas | igual | 130 | 10 | 0 | `fn_compra_inactivar`, `fn_movimiento_inactivar`, `fn_prorroga_factura_inactivar`, `fn_prorroga_inactivar`, `fn_retiro_factura_inactivar`, `fn_retiro_inactivar`, `fn_venta_inactivar`, `fn_venta_factura_inactivar`, `fn_separado_inactivar`, `fn_abono_inactivar` | 0 | — |
| `archivos_planos/M_PlanCuentas.php` | Ambas | igual | 382 | 11 | 3 | `cuenta_contable`, `caja_parametros` | 2 | 3 |
| `archivos_planos/M_Planos.php` | Ambas | 187 líneas | 430 | 15 | 3 | `caja_parametros` | 2 | 3 |
| `aws/M_AwsMessages.php` | Ambas | 4 líneas | 102 | 5 | 1 | `fn_clientes_vencidos`, `fn_clientes_proximos_vencer`, `evento` | 1 | 5 |
| `clientes/M_FichaCliente.php` | Ambas | igual | 115 | 8 | 0 |  | 1 | 1 |
| `compras/M_ArticulosOtras.php` | Solo Diamantes | — | 108 | 3 | 0 |  | 1 | 1 |
| `compras/M_BajaCompras.php` | Ambas | igual | 60 | 4 | 0 | `fn_compra_baja` | 1 | 4 |
| `compras/M_ComprasVencidas.php` | Ambas | 91 líneas | 164 | 8 | 2 | `fn_compras_vencidas`, `fn_compras_vencidas_retiro_automatico` | 0 | — |
| `compras/M_ConsultaCompras.php` | Ambas | igual | 537 | 13 | 0 |  | 3 | 1 |
| `compras/M_CorregirCompras.php` | Ambas | 2 líneas | 217 | 7 | 5 |  | 1 | 4 |
| `compras/M_Facturas.php` | Ambas | igual | 27 | 1 | 0 |  | 0 | — |
| `compras/M_GuardarCompras.php` | Ambas | igual | 138 | 8 | 5 | `fn_compra_nueva`, `fn_compra_modificar`, `evento` | 1 | 3 |
| `compras/M_IngresoCompras.php` | Ambas | igual | 89 | 1 | 0 |  | 1 | 4 |
| `compras/M_Renovaciones.php` | Ambas | igual | 82 | 3 | 0 | `fn_prorroga_nueva` | 0 | — |
| `compras/M_Retroventas.php` | Ambas | igual | 98 | 4 | 0 | `fn_retiro_nuevo`, `fn_compra_vencida_retiro_manual`, `fn_retiro_vencidos_tico1` | 0 | — |
| `compras/M_SeparadoCompras.php` | Ambas | igual | 138 | 7 | 0 | `fn_separado_nuevo`, `fn_abono_nuevo`, `fn_separado_cancelar` | 0 | — |
| `compras/M_VentaCompras.php` | Ambas | igual | 68 | 3 | 1 | `fn_venta_nueva` | 0 | — |
| `consulta_qr/M_vista_cliente.php` | Ambas | 10 líneas | 119 | 8 | 0 |  | 1 | 2 |
| `dashboard/M_Dashboard.php` | Ambas | igual | 118 | 6 | 0 |  | 1 | 1 |
| `facte/M_Facturas.php` | Ambas | 26 líneas | 337 | 10 | 0 |  | 1 | 5 |
| `facte/M_FacturasFE.php` | Ambas | igual | 481 | 13 | 3 |  | 5 | 4 |
| `facte/M_PendientesMekano.php` | Ambas | 148 líneas | 136 | 7 | 2 | `mekano_soporte_mes` | 3 | 0 |
| `gerencia/M_FlujoCaja.php` | Ambas | igual | 70 | 2 | 0 | `caja` | 1 | 1 |
| `gerencia/M_Gerencia.php` | Ambas | igual | 344 | 7 | 0 |  | 2 | 1 |
| `gerencia/M_Indicadores.php` | Ambas | igual | 136 | 6 | 2 | `gerencia_meta` | 1 | 3 |
| `gerencia/M_OroDesuso.php` | Ambas | igual | 140 | 4 | 2 | `fn_compra_baja`, `oro_desuso_lote`, `oro_desuso_detalle` | 1 | 4 |
| `gerencia/M_PreciosOro.php` | Ambas | igual | 179 | 8 | 8 | `oro_precio`, `oro_dolar`, `oro_precio_historial`, `oro_pureza_subgrupo` | 1 | 3 |
| `gerencia/M_Prevencimientos.php` | Ambas | igual | 96 | 2 | 0 |  | 2 | 3 |
| `gerencia/M_Score.php` | Ambas | igual | 111 | 4 | 0 | `fn_cliente_score_calcular`, `fn_cliente_score_recalcular` | 1 | 3 |
| `gerencia/M_Vitrina.php` | Ambas | igual | 97 | 3 | 0 |  | 1 | 1 |
| `imagenes/M_Imagenes.php` | Ambas | igual | 40 | 2 | 0 |  | 1 | 3 |
| `imprimibles/M_Imprimibles.php` | Ambas | igual | 349 | 13 | 0 |  | 2 | 2 |
| `informes/M_AcumuladoXUsuario.php` | Ambas | igual | 90 | 2 | 0 |  | 0 | — |
| `informes/M_CajaDiario.php` | Ambas | 18 líneas | 297 | 13 | 0 |  | 0 | — |
| `informes/M_Inventario.php` | Ambas | igual | 354 | 4 | 0 | `historial_estado_compra` | 0 | — |
| `informes/M_Remates.php` | Ambas | 4 líneas | 305 | 17 | 5 | `fn_remate_lote_actual`, `fn_remate_lote_abrir`, `fn_remate_decidir`, `fn_remate_retirar` | 2 | 3 |
| `informes/M_Vencidos.php` | Ambas | igual | 119 | 5 | 1 |  | 0 | — |
| `integrations/M_WhatsApp.php` | Ambas | igual | 1049 | 18 | 6 |  | 2 | 5 |
| `misc/M_BusquedaGlobal.php` | Ambas | igual | 59 | 2 | 0 |  | 1 | 1 |
| `misc/M_GlobalMisc.php` | Ambas | 64 líneas | 960 | 44 | 7 |  | 4 | 0 |
| `misc/M_Login.php` | Ambas | 23 líneas | 87 | 6 | 0 | `loguear`, `login_bloqueo_segundos` | 2 | 0 |
| `misc/M_Notificaciones.php` | Ambas | igual | 102 | 4 | 0 |  | 2 | 0 |
| `movimientos/M_CierreCaja.php` | Ambas | 8 líneas | 222 | 9 | 2 |  | 2 | 0 |
| `movimientos/M_ModificarMovimientos.php` | Ambas | igual | 224 | 9 | 0 | `fn_movimiento_modificar`, `fn_caja_cerrada` | 2 | 4 |
| `movimientos/M_Movimientos.php` | Ambas | 4 líneas | 155 | 7 | 0 | `fn_movimiento_nuevo` | 0 | — |
| `M_Negocio.php` | Ambas | igual | 222 | 10 | 5 | `negocio`, `info_factura` | 2 | 0 |
| `parametrizacion/M_Avaluadores.php` | Ambas | igual | 61 | 4 | 2 |  | 3 | 3 |
| `sistema/M_Configuracion.php` | Ambas | igual | 481 | 8 | 5 | `configuracion_historial`, `parametros_vencidos`, `fn_compras_vencidas` | 1 | 3 |
| `sistema/M_EstadoSistema.php` | Ambas | 29 líneas | 379 | 4 | 0 |  | 1 | 1 |
| `sistema/M_Respaldos.php` | Ambas | 11 líneas | 129 | 11 | 2 |  | 0 | — |
| `usuarios/M_Usuarios.php` | Ambas | igual | 155 | 10 | 2 | `usuario`, `menu` | 3 | 0 |

## Vistas (159 archivos distintos; Diamantes 158, Dollar 156)

Cada vista pasa a Blade cuando migra el controlador que la carga. Las `V_Script_*` son bloques JS que hoy llevan el nonce de la CSP; en Laravel pasan a `@push('scripts')` con el mismo nonce. Las del layout (`V_Header`, `V_Menu`, `V_Footer`, `V_Alertas`, `V_Modal_Negocio`) se migran en la ola 0.

<details><summary><b>(raíz: layout)</b> (5)</summary>

| Vista | Repos | Diferencia D/L | La carga | Ola |
|---|---|---|---|---:|
| `V_Alertas.php` | Ambas | 4 líneas | incluida por otra vista o JS | 0 |
| `V_Footer.php` | Ambas | 27 líneas | `C_Admin`, `C_SistemaDiseno`, `C_PreciosAlmacen` (+51) | 0 |
| `V_Header.php` | Ambas | 10 líneas | `C_Admin`, `C_SistemaDiseno`, `C_PreciosAlmacen` (+51) | 0 |
| `V_Menu.php` | Ambas | 65 líneas | `C_Admin`, `C_SistemaDiseno`, `C_PreciosAlmacen` (+50) | 0 |
| `V_Modal_Negocio.php` | Ambas | igual | `C_Admin`, `C_SistemaDiseno`, `C_Planos` (+32) | 0 |

</details>

<details><summary><b>admin</b> (3)</summary>

| Vista | Repos | Diferencia D/L | La carga | Ola |
|---|---|---|---|---:|
| `admin/V_Eventos.php` | Ambas | 32 líneas | `C_Admin` | 1 |
| `admin/V_Script_Eventos.php` | Ambas | 2 líneas | `C_Admin` | 1 |
| `admin/V_Sistema_Diseno.php` | Ambas | 30 líneas | `C_SistemaDiseno` | 1 |

</details>

<details><summary><b>almacen</b> (2)</summary>

| Vista | Repos | Diferencia D/L | La carga | Ola |
|---|---|---|---|---:|
| `almacen/V_PreciosAlmacen.php` | Ambas | 12 líneas | `C_PreciosAlmacen` | 3 |
| `almacen/V_Script_PreciosAlmacen.php` | Ambas | 2 líneas | `C_PreciosAlmacen` | 3 |

</details>

<details><summary><b>archivos_planos</b> (6)</summary>

| Vista | Repos | Diferencia D/L | La carga | Ola |
|---|---|---|---|---:|
| `archivos_planos/V_ParametrosPlanos.php` | Ambas | 28 líneas | `C_Planos` | 3 |
| `archivos_planos/V_PlanCuentas.php` | Ambas | 16 líneas | `C_PlanCuentas` | 3 |
| `archivos_planos/V_Planos.php` | Ambas | 2 líneas | `C_Planos` | 3 |
| `archivos_planos/V_Script_ParametrosPlanos.php` | Ambas | 2 líneas | `C_Planos` | 3 |
| `archivos_planos/V_Script_PlanCuentas.php` | Ambas | 2 líneas | `C_PlanCuentas` | 3 |
| `archivos_planos/V_Script_Planos.php` | Ambas | 2 líneas | `C_Planos` | 3 |

</details>

<details><summary><b>avaluadores</b> (4)</summary>

| Vista | Repos | Diferencia D/L | La carga | Ola |
|---|---|---|---|---:|
| `avaluadores/V_Avaluadores.php` | Ambas | 2 líneas | `C_Avaluadores` | 3 |
| `avaluadores/V_Editar_Avaluador.php` | Ambas | igual | `C_EditarAvaluadores` | 3 |
| `avaluadores/V_Modal_Avaluador.php` | Ambas | igual | `C_Avaluadores` | 3 |
| `avaluadores/V_Script_Avaluadores.php` | Ambas | 2 líneas | `C_Avaluadores`, `C_EditarAvaluadores` | 3 |

</details>

<details><summary><b>clientes</b> (4)</summary>

| Vista | Repos | Diferencia D/L | La carga | Ola |
|---|---|---|---|---:|
| `clientes/V_Clientes.php` | Ambas | 109 líneas | `C_Clientes` | 3 |
| `clientes/V_Ficha_Cliente.php` | Ambas | igual | `C_FichaCliente` | 1 |
| `clientes/V_Modificar_Clientes.php` | Ambas | 2 líneas | `C_Clientes` | 3 |
| `clientes/V_Script_Clientes.php` | Ambas | 2 líneas | `C_Clientes` | 3 |

</details>

<details><summary><b>compras</b> (23)</summary>

| Vista | Repos | Diferencia D/L | La carga | Ola |
|---|---|---|---|---:|
| `compras/V_Medio_Pago.php` | Ambas | 11 líneas | incluida por otra vista o JS | — |
| `compras/V_Script_Compras.php` | Ambas | 103 líneas | `C_Clientes`, `C_BajaCompras`, `C_Compras` (+6) | 1 |
| `compras/anular/V_Anular.php` | Ambas | 2 líneas | `C_AnularCompras` | 4 |
| `compras/anular/V_Script_Anular.php` | Ambas | 2 líneas | `C_AnularCompras` | 4 |
| `compras/baja/V_Baja_Compras_Almacen.php` | Ambas | 10 líneas | `C_BajaCompras` | 4 |
| `compras/baja/V_Constancia_Baja.php` | Ambas | 4 líneas | `C_BajaCompras` | 4 |
| `compras/consultas/V_Articulos_Otras.php` | Solo Diamantes | — | `C_ArticulosOtras` | 1 |
| `compras/consultas/V_Consulta_Compras_Almacen.php` | Ambas | 16 líneas | `C_ConsultaCompras` | 1 |
| `compras/consultas/V_Consulta_Compras_Vigentes.php` | Ambas | 25 líneas | `C_ConsultaCompras` | 1 |
| `compras/ingresos/V_Compras_Almacen.php` | Ambas | 41 líneas | `C_Compras` | 4 |
| `compras/ingresos/V_Compras_Vigentes.php` | Ambas | 190 líneas | `C_Compras` | 4 |
| `compras/ingresos/V_Fotos_Compra.php` | Solo Diamantes | — | incluida por otra vista o JS | — |
| `compras/ingresos/V_Pedir_Foto.php` | Solo Diamantes | — | incluida por otra vista o JS | — |
| `compras/modificar/V_Corregir_Datos.php` | Ambas | 2 líneas | incluida por otra vista o JS | — |
| `compras/modificar/V_Modificar_Compras_Almacen.php` | Ambas | 12 líneas | `C_ModificarCompras` | 4 |
| `compras/modificar/V_Modificar_Compras_Vigentes.php` | Ambas | 12 líneas | `C_ModificarCompras` | 4 |
| `compras/renovaciones/V_Renovacion_Compras_Vigentes.php` | Ambas | 42 líneas | `C_RenovacionCompras` | 4 |
| `compras/retroventas/V_Retroventa_Compras_Vigentes.php` | Ambas | 50 líneas | `C_RetroventaCompras` | 4 |
| `compras/separados/V_Abono_Compras_Almacen.php` | Ambas | 30 líneas | `C_SepararCompras` | 4 |
| `compras/separados/V_Separar_Compras_Almacen.php` | Ambas | 32 líneas | `C_SepararCompras` | 4 |
| `compras/vencidos/V_Compras_Vencidas_Almacen.php` | Ambas | 34 líneas | `C_Compras` | 4 |
| `compras/vencidos/V_Retroventa_Compras_Vigentes_Vencidas.php` | Ambas | 38 líneas | `C_RetroventaCompras` | 4 |
| `compras/ventas/V_Venta_Compras_Almacen.php` | Ambas | 30 líneas | `C_VentaCompras` | 4 |

</details>

<details><summary><b>consulta_qr</b> (2)</summary>

| Vista | Repos | Diferencia D/L | La carga | Ola |
|---|---|---|---|---:|
| `consulta_qr/V_consulta_cedula_qr.php` | Ambas | igual | `C_info_contrato` | 2 |
| `consulta_qr/V_datos_contrato.php` | Ambas | 12 líneas | `C_info_contrato` | 2 |

</details>

<details><summary><b>dashboard</b> (2)</summary>

| Vista | Repos | Diferencia D/L | La carga | Ola |
|---|---|---|---|---:|
| `dashboard/V_Dashboard.php` | Ambas | 15 líneas | `C_Dashboard` | 1 |
| `dashboard/V_Script_Dashboard.php` | Ambas | 8 líneas | `C_Dashboard` | 1 |

</details>

<details><summary><b>errors</b> (12)</summary>

| Vista | Repos | Diferencia D/L | La carga | Ola |
|---|---|---|---|---:|
| `errors/V_Error_Pagina.php` | Ambas | 4 líneas | `C_Error` | 0 |
| `errors/cli/error_404.php` | Ambas | igual | incluida por otra vista o JS | — |
| `errors/cli/error_db.php` | Ambas | igual | incluida por otra vista o JS | — |
| `errors/cli/error_exception.php` | Ambas | igual | incluida por otra vista o JS | — |
| `errors/cli/error_general.php` | Ambas | igual | incluida por otra vista o JS | — |
| `errors/cli/error_php.php` | Ambas | igual | incluida por otra vista o JS | — |
| `errors/html/_estilo_error.php` | Ambas | 24 líneas | incluida por otra vista o JS | — |
| `errors/html/error_404.php` | Ambas | 2 líneas | incluida por otra vista o JS | — |
| `errors/html/error_db.php` | Ambas | 2 líneas | incluida por otra vista o JS | — |
| `errors/html/error_exception.php` | Ambas | igual | incluida por otra vista o JS | — |
| `errors/html/error_general.php` | Ambas | 2 líneas | incluida por otra vista o JS | — |
| `errors/html/error_php.php` | Ambas | igual | incluida por otra vista o JS | — |

</details>

<details><summary><b>facte</b> (8)</summary>

| Vista | Repos | Diferencia D/L | La carga | Ola |
|---|---|---|---|---:|
| `facte/V_Facte_Comun_Script.php` | Ambas | 2 líneas | `C_Facte` | 5 |
| `facte/V_Facte_Modal.php` | Ambas | igual | `C_Facte` | 5 |
| `facte/V_Factura.php` | Ambas | 2 líneas | `C_Facte` | 5 |
| `facte/V_Factura_Script.php` | Ambas | 6 líneas | `C_Facte` | 5 |
| `facte/V_Factura_estado.php` | Ambas | 123 líneas | `C_Facte` | 5 |
| `facte/V_Factura_estado_Script.php` | Ambas | 6 líneas | `C_Facte` | 5 |
| `facte/V_Pendientes_Mekano.php` | Ambas | 120 líneas | `C_PendientesMekano` | 5 |
| `facte/V_Pendientes_Mekano_Script.php` | Solo Dollar | — | `C_PendientesMekano` | 5 |

</details>

<details><summary><b>gerencia</b> (16)</summary>

| Vista | Repos | Diferencia D/L | La carga | Ola |
|---|---|---|---|---:|
| `gerencia/V_Avaluo.php` | Ambas | 10 líneas | `C_Avaluo` | 3 |
| `gerencia/V_FlujoCaja.php` | Ambas | igual | `C_FlujoCaja` | 1 |
| `gerencia/V_Gerencia.php` | Ambas | igual | `C_Gerencia` | 1 |
| `gerencia/V_Indicadores.php` | Ambas | 4 líneas | `C_Indicadores` | 3 |
| `gerencia/V_OroDesuso.php` | Ambas | igual | `C_OroDesuso` | 4 |
| `gerencia/V_Prevencimientos.php` | Ambas | 6 líneas | `C_Prevencimientos` | 5 |
| `gerencia/V_Score.php` | Ambas | 6 líneas | `C_Score` | 3 |
| `gerencia/V_Script_Avaluo.php` | Ambas | 2 líneas | `C_Avaluo` | 3 |
| `gerencia/V_Script_FlujoCaja.php` | Ambas | 2 líneas | `C_FlujoCaja` | 1 |
| `gerencia/V_Script_Gerencia.php` | Ambas | 4 líneas | `C_Gerencia` | 1 |
| `gerencia/V_Script_Indicadores.php` | Ambas | 2 líneas | `C_Indicadores` | 3 |
| `gerencia/V_Script_OroDesuso.php` | Ambas | 2 líneas | `C_OroDesuso` | 4 |
| `gerencia/V_Script_Prevencimientos.php` | Ambas | 2 líneas | `C_Prevencimientos` | 5 |
| `gerencia/V_Script_Score.php` | Ambas | 2 líneas | `C_Score` | 3 |
| `gerencia/V_Script_Vitrina.php` | Ambas | 2 líneas | `C_Vitrina` | 1 |
| `gerencia/V_Vitrina.php` | Ambas | 2 líneas | `C_Vitrina` | 1 |

</details>

<details><summary><b>herramientas</b> (2)</summary>

| Vista | Repos | Diferencia D/L | La carga | Ola |
|---|---|---|---|---:|
| `herramientas/V_Busqueda_Global.php` | Ambas | igual | `C_FichaCliente`, `C_CierreCaja`, `C_ModificarMovimientos` | 1 |
| `herramientas/V_Inactividad.php` | Ambas | igual | incluida por otra vista o JS | — |

</details>

<details><summary><b>imagenes</b> (1)</summary>

| Vista | Repos | Diferencia D/L | La carga | Ola |
|---|---|---|---|---:|
| `imagenes/V_Imagenes.php` | Ambas | 4 líneas | `C_Imagenes` | 3 |

</details>

<details><summary><b>imprimibles</b> (9)</summary>

| Vista | Repos | Diferencia D/L | La carga | Ola |
|---|---|---|---|---:|
| `imprimibles/V_Duplicados.php` | Ambas | 2 líneas | `C_Duplicados` | 2 |
| `imprimibles/V_Duplicados_Modal.php` | Ambas | 4 líneas | `C_Duplicados` | 2 |
| `imprimibles/V_Script_Duplicados.php` | Ambas | 2 líneas | `C_Duplicados` | 2 |
| `imprimibles/plantillas/comprobante.php` | Ambas | 8 líneas | `C_Imprimibles` | 2 |
| `imprimibles/plantillas/diario.php` | Ambas | 4 líneas | `C_Imprimibles` | 2 |
| `imprimibles/plantillas/factura.php` | Ambas | 6 líneas | `C_Imprimibles` | 2 |
| `imprimibles/plantillas/facturaVencidos.php` | Ambas | 6 líneas | `C_RetroventaCompras` | 4 |
| `imprimibles/plantillas/historial.php` | Ambas | 8 líneas | `C_Imprimibles` | 2 |
| `imprimibles/plantillas/zetaDiario.php` | Ambas | 4 líneas | `C_Imprimibles` | 2 |

</details>

<details><summary><b>index</b> (3)</summary>

| Vista | Repos | Diferencia D/L | La carga | Ola |
|---|---|---|---|---:|
| `index/V_Header_Index.php` | Ambas | 6 líneas | `C_Error`, `C_Index` | 0 |
| `index/V_Index.php` | Ambas | 10 líneas | `C_Index` | 0 |
| `index/V_Script_Index.php` | Ambas | 2 líneas | `C_Index` | 0 |

</details>

<details><summary><b>informes</b> (34)</summary>

| Vista | Repos | Diferencia D/L | La carga | Ola |
|---|---|---|---|---:|
| `informes/caja/V_CajaDiario.php` | Ambas | igual | incluida por otra vista o JS | — |
| `informes/caja/V_CajaDiarioAcumulado.php` | Ambas | 2 líneas | incluida por otra vista o JS | — |
| `informes/caja/V_CajaDiarioAcumuladoFechas.php` | Ambas | 2 líneas | incluida por otra vista o JS | — |
| `informes/caja/V_CajaDiarioDetallado.php` | Ambas | 8 líneas | incluida por otra vista o JS | — |
| `informes/caja/V_CajaOperaciones.php` | Ambas | igual | incluida por otra vista o JS | — |
| `informes/caja/V_CajaOperacionesMovimientos.php` | Ambas | 8 líneas | incluida por otra vista o JS | — |
| `informes/caja/V_CajaOperacionesRecibidos.php` | Ambas | 12 líneas | incluida por otra vista o JS | — |
| `informes/caja/V_CajaOperacionesRenovaciones.php` | Ambas | 14 líneas | incluida por otra vista o JS | — |
| `informes/caja/V_CajaOperacionesRetroventas.php` | Ambas | 10 líneas | incluida por otra vista o JS | — |
| `informes/caja/V_CajaOperacionesVentas.php` | Ambas | 12 líneas | incluida por otra vista o JS | — |
| `informes/caja/V_DetalladoGramo.php` | Ambas | 6 líneas | incluida por otra vista o JS | — |
| `informes/caja/V_InformesCaja.php` | Ambas | igual | `C_Informes` | 1 |
| `informes/caja/V_Script_Caja.php` | Ambas | 4 líneas | `C_Informes`, `C_InformesCaja` | 1 |
| `informes/facturacion/V_Facturacion.php` | Ambas | igual | `C_Facturacion` | 1 |
| `informes/facturacion/V_Script_Facturacion.php` | Ambas | 2 líneas | `C_Facturacion` | 1 |
| `informes/inventario/V_Informe_Inventario.php` | Ambas | igual | `C_InformeInventario` | 1 |
| `informes/inventario/V_Inventario_Acumulado.php` | Ambas | 8 líneas | incluida por otra vista o JS | — |
| `informes/inventario/V_Inventario_Almacen.php` | Ambas | 6 líneas | `C_Informes` | 1 |
| `informes/inventario/V_Inventario_App_Movil_Tabla.php` | Ambas | 10 líneas | incluida por otra vista o JS | — |
| `informes/inventario/V_Inventario_Descripcion.php` | Ambas | 12 líneas | incluida por otra vista o JS | — |
| `informes/inventario/V_Inventario_Detallado.php` | Ambas | 12 líneas | incluida por otra vista o JS | — |
| `informes/inventario/V_Inventario_Vehiculo_Descripcion.php` | Ambas | 10 líneas | incluida por otra vista o JS | — |
| `informes/inventario/V_Inventario_Vehiculo_Detallado.php` | Ambas | 10 líneas | incluida por otra vista o JS | — |
| `informes/inventario/V_Inventario_Vigente.php` | Ambas | 6 líneas | `C_Informes` | 1 |
| `informes/inventario/V_Inventarios_App_Movil.php` | Ambas | igual | `C_Informes` | 1 |
| `informes/inventario/V_Script_Inventarios.php` | Ambas | 6 líneas | `C_InformeInventario`, `C_Informes` | 1 |
| `informes/usuario/V_AcumuladoXUsuario_data.php` | Ambas | igual | `C_InformesAcumuladoUsuario` | 1 |
| `informes/usuario/V_Acumulado_Usuario.php` | Ambas | igual | `C_Informes` | 1 |
| `informes/usuario/V_Script_AcumuladoXUsuario.php` | Ambas | 2 líneas | `C_InformesAcumuladoUsuario` | 1 |
| `informes/vencidos/V_Buscar_Fechas_Vencidos.php` | Ambas | 4 líneas | `C_ImprimirContratosVencidos` | 2 |
| `informes/vencidos/V_Compras_Vencidas.php` | Ambas | 22 líneas | `C_InformesComprasVencidas` | 1 |
| `informes/vencidos/V_Imprimir_Vencidos.php` | Ambas | 4 líneas | `C_ImprimirComprasVencidas` | 2 |
| `informes/vencidos/V_Retirar_Vencidos.php` | Ambas | 4 líneas | `C_RetirarComprasVencidas` | 4 |
| `informes/vencidos/V_Script_Vencidos.php` | Ambas | 20 líneas | `C_ImprimirComprasVencidas`, `C_ImprimirContratosVencidos`, `C_InformesComprasVencidas` (+1) | 1 |

</details>

<details><summary><b>mensajes</b> (2)</summary>

| Vista | Repos | Diferencia D/L | La carga | Ola |
|---|---|---|---|---:|
| `mensajes/V_Mensajes.php` | Ambas | 8 líneas | `C_Mensajes` | 5 |
| `mensajes/V_Script_Mensajes.php` | Ambas | 12 líneas | `C_Mensajes` | 5 |

</details>

<details><summary><b>movimientos</b> (8)</summary>

| Vista | Repos | Diferencia D/L | La carga | Ola |
|---|---|---|---|---:|
| `movimientos/V_Cierre_Caja.php` | Ambas | 7 líneas | `C_CierreCaja` | 4 |
| `movimientos/V_Egresos.php` | Ambas | 6 líneas | `C_Egresos` | 4 |
| `movimientos/V_Ingresos.php` | Ambas | 6 líneas | `C_Ingresos` | 4 |
| `movimientos/V_Modificar_Movimientos.php` | Ambas | 2 líneas | `C_ModificarMovimientos` | 4 |
| `movimientos/V_Movimientos.php` | Ambas | 4 líneas | `C_Movimientos` | 4 |
| `movimientos/V_Script_Cierre_Caja.php` | Ambas | 2 líneas | `C_CierreCaja` | 4 |
| `movimientos/V_Script_Modificar_Movimientos.php` | Ambas | 2 líneas | `C_ModificarMovimientos` | 4 |
| `movimientos/V_Script_Movimientos.php` | Ambas | 2 líneas | `C_Egresos`, `C_Ingresos`, `C_Movimientos` | 4 |

</details>

<details><summary><b>negocio</b> (2)</summary>

| Vista | Repos | Diferencia D/L | La carga | Ola |
|---|---|---|---|---:|
| `negocio/V_Negocios.php` | Ambas | 28 líneas | `C_Negocios` | 3 |
| `negocio/V_Script_Negocios.php` | Ambas | 2 líneas | `C_Negocios` | 3 |

</details>

<details><summary><b>parciales</b> (1)</summary>

| Vista | Repos | Diferencia D/L | La carga | Ola |
|---|---|---|---|---:|
| `parciales/V_Cinta_Precios.php` | Ambas | igual | incluida por otra vista o JS | — |

</details>

<details><summary><b>sistema</b> (5)</summary>

| Vista | Repos | Diferencia D/L | La carga | Ola |
|---|---|---|---|---:|
| `sistema/V_Configuracion.php` | Ambas | 19 líneas | `C_Configuracion` | 3 |
| `sistema/V_EstadoSistema.php` | Ambas | 16 líneas | `C_EstadoSistema` | 1 |
| `sistema/V_Respaldos.php` | Ambas | 2 líneas | `C_Respaldos` | 5 |
| `sistema/V_Script_Configuracion.php` | Ambas | 2 líneas | `C_Configuracion` | 3 |
| `sistema/V_Script_Respaldos.php` | Ambas | 2 líneas | `C_Respaldos` | 5 |

</details>

<details><summary><b>usuarios</b> (5)</summary>

| Vista | Repos | Diferencia D/L | La carga | Ola |
|---|---|---|---|---:|
| `usuarios/V_Editar_Password.php` | Ambas | 4 líneas | `C_EditarUsuarios` | 3 |
| `usuarios/V_Editar_Usuarios.php` | Ambas | 2 líneas | `C_EditarUsuarios` | 3 |
| `usuarios/V_Modal_Usuario.php` | Ambas | 4 líneas | `C_Usuarios` | 3 |
| `usuarios/V_Script_Usuarios.php` | Ambas | 4 líneas | `C_EditarUsuarios`, `C_Usuarios` | 3 |
| `usuarios/V_Usuarios.php` | Ambas | 12 líneas | `C_Usuarios` | 3 |

</details>
