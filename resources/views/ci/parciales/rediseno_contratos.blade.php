{{-- WCD-UX-008: rediseño de Contrato nuevo y Renovaciones (solo con la cookie wc_interfaz=nueva).
     Pedido del dueño (23-dic): pantallas claras para personas mayores, valores de dinero visibles, cliente fácil de
     identificar, resumen antes de confirmar y los mismos procedimientos de siempre. Aquí solo hay estilos y un guion
     que lee los campos existentes: no cambia nombres de campos, rutas, validaciones ni lo que se envía al servidor.
     El interés por mes usa la fórmula documentada (capital × porcentaje mensual, FINANCIAL-FORMULAS.md §1). La fecha
     exacta de vencimiento la calcula siempre el servidor (meses de calendario y día hábil). --}}
<style nonce="{{ csp_nonce() }}">
/* ---------- Pasos de la pantalla ---------- */
.wc-pasos { display: flex; flex-wrap: wrap; gap: .5rem; margin: 0 0 1rem; padding: 0; list-style: none; counter-reset: paso; }
.wc-pasos li { display: flex; align-items: center; gap: .55rem; padding: .55rem 1rem; border-radius: 999px; font-weight: 700;
	background: var(--dl-superficie-solida, #fff); border: 2px solid var(--dl-borde, #d5dde6); color: var(--dl-texto); }
.wc-pasos li::before { counter-increment: paso; content: counter(paso); display: inline-grid; place-items: center; width: 1.7rem; height: 1.7rem;
	border-radius: 50%; background: #102c46; color: #fff; font-size: .9rem; }
.wc-pasos li.wc-paso-listo { border-color: #157347; }
.wc-pasos li.wc-paso-listo::before { content: "✓"; background: #157347; }

/* ---------- Artículos: la rejilla y el botón Quitar son compartidos (assets/css/skin/_operaciones.css, WCD-UX-014) ---------- */
.wc-contrato #tablaArticulos input[name^="Precioso_Oro"], .wc-contrato #tablaArticulos input[name^="Peso_Articulo"] { text-align: right; }
.wc-contrato #tablaArticulos input[name^="Valor_Articulo"] { text-align: right; font-size: 1.15rem; font-weight: 800; font-variant-numeric: tabular-nums; border-width: 2px; }
.wc-contrato #plazo, .wc-contrato #porcentaje, .wc-contrato #valor1 { font-weight: 700; font-variant-numeric: tabular-nums; }

/* ---------- Vehículo: cada dato con su nombre encima, en rejilla (WCD-UX-010) ---------- */
.wc-contrato .wc-vehiculo { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 13rem), 1fr)); gap: .9rem 1rem; background: none; }
.wc-contrato .wc-vehiculo thead { display: none; }
.wc-contrato .wc-vehiculo tbody, .wc-contrato .wc-vehiculo tr { display: contents; }
.wc-contrato .wc-vehiculo td { display: block; border: 0; padding: 0 !important; text-align: left; }
.wc-contrato .wc-vehiculo td::before { content: attr(data-wc-etiqueta); display: block; margin-bottom: .3rem; font-weight: 700; }
.wc-contrato .wc-vehiculo input { min-height: 3.25rem; text-transform: uppercase; }
.wc-contrato #valor1 { font-size: 1.3rem; font-weight: 800; }

/* ---------- Letra y nombres conocidos (WCD-UX-022) ----------
   Los nombres de los campos medían 15 px junto a datos de 18: se igualan para leerlos sin esfuerzo. Los pesos llevan también la
   palabra del programa anterior: Peso Oro y Peso Total */
.wc-letra .content-wrapper label.col-form-label, .wc-letra .content-wrapper .form-inline label:not(.sr-only), .wc-letra #tablaArticulos > tbody > tr > td::before { font-size: 1rem !important; }
.wc-letra .content-wrapper table thead th { font-size: .95rem !important; }
.wc-letra #tablaArticulos > tbody > tr > td:has([name^="Precioso_Oro"])::before { content: "Peso estimado (oro)"; }
.wc-letra #tablaArticulos > tbody > tr > td:has([name^="Peso_Articulo"])::before { content: "Peso real (total)"; }

/* ---------- Fotos del contrato ---------- */
.wc-contrato #btnAbrirCamara, .wc-contrato #btnCerrarCamara, .wc-contrato #btnCapturar, .wc-contrato .wc-cupo .btn { min-height: 3.25rem; font-weight: 700; }
.wc-contrato .btn.dl-oculto-inicial:not([style*="block"]) { display: none !important; }
.wc-contrato #video { max-width: 100%; border-radius: 12px; }
.wc-cupos { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 13rem), 1fr)); gap: 1rem; }
.wc-cupo { display: flex; flex-direction: column; gap: .5rem; padding: .9rem; border: 2px dashed var(--dl-borde); border-radius: 14px; background: var(--dl-superficie-solida); color: var(--dl-texto); }
.wc-cupo strong { font-size: 1.1rem; } .wc-cupo-lista { border: 2px solid #1e7b34; }
.wc-cupo-marco { height: 9rem; display: flex; align-items: center; justify-content: center; border-radius: 10px; background: rgba(27, 90, 155, .08); font-size: 2.2rem; overflow: hidden; }
.wc-cupo-marco img { width: 100%; height: 100%; object-fit: contain; }
.wc-contrato .wc-cupo .btn { margin: auto 0 0 !important; } .wc-contrato .wc-cupo .btn + .btn { margin-top: 0 !important; } .wc-contrato #btnCerrarCamara { margin-left: 0 !important; }
.wc-cupo-rotulo { font-size: 1.15rem; font-weight: 800; margin: 1rem 0 .5rem; }

/* La tarjeta fijaba su alto al cargar y cortaba los campos con letra grande o con el aviso del historial del cliente */
.wc-contrato .card-wrapper:not([style*="max-height: 0"]) { max-height: none !important; }
/* El texto de las listas queda centrado como en los demás campos */
.wc-contrato .input-group .select2-container .selection { height: 100% !important; }
/* En el celular con letra grande el botón de borrar precontrato quedaba cortado */
.wc-contrato #listaPreContratos + .select2-container { flex: 1 1 0; min-width: 0; width: auto !important; }

/* ---------- Agregar a la lista (renovación, retiro y abono): cada dato con su nombre encima (WCD-UX-011) ----------
   Antes el abono quedaba partido en dos renglones y, con letra grande, la fecha se salía de su campo */
.wc-nueva .form-inline:has(> #btnAgregar) > label { flex: none; width: 100%; max-width: none; padding: 0; justify-content: flex-start; text-align: left; margin: .5rem 0 .25rem !important; }
.wc-nueva .form-inline:has(> #btnAgregar) > div { flex: none; width: 100%; max-width: none; padding: 0; margin: 0 !important; }
.wc-nueva .form-inline:has(> #btnAgregar) > div .form-control { min-width: 0; }
.wc-nueva .form-inline:has(> #btnAgregar) .input-group, .wc-nueva #btnAgregar { margin-bottom: .5rem !important; }
.wc-nueva #btnAgregar { min-height: 3.5rem; }
@media (max-width: 991.98px) { .wc-nueva #btnAgregar { width: 100%; margin-top: .5rem; } }
@media (min-width: 992px) {
	.wc-nueva .form-inline:has(> #btnAgregar) { display: grid; grid-template-rows: auto auto; grid-auto-flow: column; grid-auto-columns: minmax(0, 1fr); column-gap: 1rem; align-items: end; }
	.wc-nueva #btnAgregar { grid-row: 2; }
}

/* El estado y el abono de la consulta y la renovación eran letra blanca sobre fondo claro */
.wc-nueva #estado_compra, .wc-nueva input#abono, .wc-nueva #observaciones { color: var(--dl-texto) !important; }
.wc-nueva #estado_compra { padding-left: .75rem !important; }
/* "Automatizaciones" cabe en una línea del menú */
.wc-nueva .sidebar > .sidebar-nav > li > a[data-dl-tip="Automatizaciones"] { padding-right: 4px; }

/* ---------- Resumen vivo (contrato y renovación) ---------- */
.wc-resumen { margin: 1rem 0; padding: 1.1rem 1.25rem; border-radius: 16px; border: 2px solid #102c46; background: var(--dl-superficie-solida, #fff); color: var(--dl-texto); }
.wc-resumen h2 { margin: 0 0 .75rem; font-size: 1.2rem; font-weight: 800; color: var(--dl-titulo); }
.wc-resumen dl { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 11rem), 1fr)); gap: .75rem 1.25rem; margin: 0; }
.wc-resumen dl > * { min-width: 0; }
.wc-resumen dt { font-size: .9rem; font-weight: 600; color: var(--dl-texto-suave); }
.wc-resumen dd { margin: 0; font-size: 1.15rem; font-weight: 800; font-variant-numeric: tabular-nums; overflow-wrap: anywhere; }
.wc-resumen .wc-resumen-total dd { font-size: 1.6rem; color: #102c46; }
.wc-resumen .wc-resumen-adelanto { padding: 10px 12px; border-left: 8px solid #b54708; border-radius: 10px; background: rgba(181, 71, 8, .12); }
[data-tema="oscuro"] .wc-resumen { border-color: #8fb3e8; }
[data-tema="oscuro"] .wc-resumen .wc-resumen-total dd { color: #ffdd50; }
.wc-resumen-nota { margin: .75rem 0 0; font-size: .92rem; color: var(--dl-texto-suave); }

/* ---------- Ficha del cliente en la renovación ---------- */
.wc-renovacion #nombres, .wc-renovacion #apellidos, .wc-renovacion #cedula { font-weight: 700; }
.wc-renovacion #valor, .wc-renovacion #Total, .wc-renovacion #renova_debe, .wc-renovacion #retroventa { font-weight: 800; font-variant-numeric: tabular-nums; text-align: right; }
.wc-renovacion #Total { font-size: 1.3rem; }
.wc-menos-gracia { margin: 12px 0; padding: 12px 16px; border-left: 8px solid #157347; border-radius: 10px; background: rgba(21, 115, 71, .1); font-size: 1.1875rem; font-weight: 700; }
.wc-renovacion #vencimiento, .wc-renovacion #fechaProrroga { font-weight: 700; }

/* ---------- Botones del pie: confirmar a la derecha, limpiar lejos y distinto ---------- */
.wc-contrato .dl-acciones, .wc-renovacion .dl-acciones { display: flex !important; flex-wrap: wrap; align-items: center; justify-content: flex-end; gap: .75rem; width: 100%; }
.wc-nueva.wc-contrato .card-footer .dl-acciones > button[type="reset"], .wc-nueva.wc-renovacion .card-footer .dl-acciones > button[type="reset"] { order: -1; margin-right: auto !important; margin-left: 0 !important;
	background: transparent; color: #fff; border: 2px solid rgba(255, 255, 255, .7); }
.wc-nueva.wc-contrato .card-footer .dl-acciones > button[type="submit"], .wc-nueva.wc-renovacion .card-footer .dl-acciones > button[type="submit"] { order: 9; min-width: min(100%, 16rem); max-width: 100%; white-space: normal; font-size: 1.15rem; }

/* Diamantes AI no tapa campos ni acciones de la operación (WCD-UX-014 y 016): en estas pantallas va en la barra superior.
   El lector de pantalla sigue leyendo su nombre. */
.dl-barra-der .wc-ai-boton { position: static; flex: none; width: 2.75rem; height: 2.75rem; min-width: 44px; min-height: 44px; margin: 0 .25rem; padding: 0; justify-content: center; font-size: 1.1rem; box-shadow: none; }
.dl-barra-der .wc-ai-boton > span { position: absolute; width: 1px; height: 1px; overflow: hidden; clip-path: inset(50%); white-space: nowrap; }
/* Barra angosta (tableta, o mucho aumento): el buscador no se aplasta. Accesos está en Frecuentes y el tema en «Aa Ver» */
@media (min-width: 768px) and (max-width: 819.98px) {
	body.wc-nueva .dl-barra .wc-pref-boton span + span { display: none; }
	body.wc-nueva .dl-barra .dl-fecha { font-size: 1rem; padding-left: .5rem; padding-right: .5rem; }
	body.wc-nueva .dl-barra .dl-fecha-item em, body.wc-nueva .dl-barra .dl-fecha-item i, body.wc-nueva .dl-barra .dl-fecha-item svg { display: none; }
}
/* Celular angosto o tableta con letra grande: medidas fijas para que el perfil no quede cortado. Accesos sigue en el menú */
@media (max-width: 419.98px), (min-width: 768px) and (max-width: 819.98px) {
	body.wc-nueva .dl-barra .dl-accesos-item { display: none !important; }
	body.wc-nueva .dl-barra-der .wc-ai-boton { width: 44px; height: 44px; margin: 0 2px; }
	body.wc-nueva .dl-barra .dl-buscar-item { flex: 0 0 48px; min-width: 48px; }
	body.wc-nueva.wc-nueva .topnavbar .dl-barra .dl-buscar { width: 48px; min-width: 0; margin: 0; padding: 0; justify-content: center; }
}
/* Las opciones del menú, al desplazarse, no quedan debajo del logo */
@media (min-width: 768px) { body.wc-nueva .wrapper .aside-container .aside-inner { padding-top: calc(var(--dl-alto-nav) + var(--dl-gap-nav) * 2 + 1rem); } }
body.wc-nueva .dl-barra .dl-buscar-item { min-width: 3rem; }
/* Los avisos salen arriba: abajo tapaban Guardar, justo cuando se pierde la conexión */
body.wc-nueva .dl-avisos { top: 6.5rem; bottom: auto; }
/* Celular: la barra cabe en un solo renglón, para dejarle más pantalla al contrato */
@media (max-width: 575.98px) {
	body.wc-nueva .topnavbar { padding: 0 4px; }
	body.wc-nueva .dl-barra { padding: 0; }
	body.wc-nueva .topnavbar .navbar-header { width: 38px; min-width: 0; }
	body.wc-nueva .topnavbar .navbar-header .brand-logo-collapsed { padding: 4px 0; }
	body.wc-nueva .dl-barra .dl-buscar-item { flex: 0 0 44px; min-width: 44px; }
}
@media (max-width: 359.98px) { body.wc-nueva .topnavbar .navbar-header { display: none; } }
@media (min-width: 768px) { body.wc-nueva .dl-barra > .dl-barra-der { flex: 1 1 0; } }
@media (min-width: 768px) and (max-width: 959.98px) {
	body.wc-nueva .dl-barra .dl-accesos-item, body.wc-nueva .dl-barra .dl-tema { display: none !important; }
	body.wc-nueva .dl-barra .dl-buscar .dl-buscar-texto, body.wc-nueva .dl-barra .dl-buscar kbd { display: none !important; }
	.wc-nueva.wc-nueva .topnavbar .dl-barra .dl-buscar { justify-content: center; padding: 0; }
}

.wc-aviso-guardado { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem; font-size: 1.05rem; border-width: 2px; }
.wc-aviso-guardado .btn { min-height: 3rem; display: inline-flex; align-items: center; gap: .4rem; font-weight: 700; }

/* En el celular el pie no flota: con tres botones grandes taparía el formulario. Queda al final, debajo del resumen */
@media (max-width: 767.98px) {
	body.wc-nueva.wc-contrato .card-footer.bg-primary, body.wc-nueva.wc-renovacion .card-footer.bg-primary, body.wc-nueva:has(#datosRetroventa) .card-footer[class*="bg-"] { position: static; margin-bottom: 5.5rem; }
	body.wc-nueva.wc-contrato .card-footer .dl-acciones > button, body.wc-nueva.wc-renovacion .card-footer .dl-acciones > button, body.wc-nueva:has(#datosRetroventa) .card-footer .dl-acciones > button { flex: 1 1 100%; min-width: 0; margin-right: 0 !important; }
}

/* ---------- Diálogo de confirmación ---------- */
.wc-confirmar { width: min(620px, calc(100vw - 24px)); border: 0; border-radius: 18px; padding: 0; background: var(--dl-superficie-solida, #fff); color: var(--dl-texto); box-shadow: 0 30px 80px -20px rgba(0, 0, 0, .55); }
.wc-confirmar::backdrop { background: rgba(9, 32, 56, .55); }
.wc-confirmar header { padding: 1.1rem 1.4rem; border-bottom: 1px solid var(--dl-borde, #d5dde6); }
.wc-confirmar header h2 { margin: 0; font-size: 1.3rem; font-weight: 800; color: var(--dl-titulo); }
.wc-confirmar .wc-confirmar-cuerpo { padding: 1rem 1.4rem; flex: 1 1 auto; min-height: 0; overflow: auto; }
.wc-confirmar { max-height: calc(100vh - 32px); max-height: calc(100dvh - 32px); overflow: hidden; }
.wc-confirmar[open] { display: flex; flex-direction: column; }
.wc-confirmar header, .wc-confirmar footer { flex: none; }
.wc-falla { width: 100%; margin: .5rem 0 0; padding: .6rem .9rem; border-left: 6px solid #b42318; border-radius: 8px; background: #fdecea; color: #7a1710; font-size: 1.125rem; font-weight: 700; text-align: left; }
.wc-confirmar .wc-resumen { margin: 0; border-width: 1px; }
@media (max-width: 400px) { .wc-confirmar .wc-resumen { padding: 0; border: 0; } }
.wc-confirmar footer { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 1rem; padding: 1rem 1.4rem 1.3rem; border-top: 1px solid var(--dl-borde, #d5dde6); }
.wc-confirmar footer .btn { min-height: 3.25rem; font-size: 1.05rem; font-weight: 700; }

/* ---------- Totales a la vista, listas en un renglón y ventanas más claras (WCD-UX-024) ----------
   1. El total del resumen y de la confirmación va primero y en su franja: antes quedaba en medio de los demás datos */
.wc-resumen .wc-resumen-total { grid-column: 1 / -1; order: -1; display: flex; flex-wrap: wrap; align-items: baseline; gap: .1rem 1.25rem; padding: .6rem 1rem; border-radius: 12px; background: rgba(23, 92, 211, .09); }
.wc-resumen .wc-resumen-total dt { font-size: 1.1rem; font-weight: 700; color: var(--dl-texto); }
.wc-resumen .wc-resumen-total dd { font-size: 1.75rem; line-height: 1.25; }
[data-tema="oscuro"] .wc-resumen .wc-resumen-total { background: rgba(143, 179, 232, .16); }
/* Varios contratos: uno por renglón y su valor a la derecha */
.wc-resumen .wc-resumen-renglon { grid-column: 1 / -1; display: flex; flex-wrap: wrap; align-items: baseline; gap: .1rem .9rem; max-width: 52rem; padding-bottom: .5rem; border-bottom: 1px solid var(--dl-borde, #d5dde6); font-variant-numeric: tabular-nums; }
.wc-resumen .wc-resumen-renglon dt { flex: 0 0 auto; font-size: 1rem; color: var(--dl-texto); }
.wc-resumen .wc-resumen-renglon dd { flex: 1 1 16rem; display: flex; flex-wrap: wrap; justify-content: space-between; gap: .1rem .5rem; font-size: 1.0625rem; font-weight: 600; }
.wc-resumen .wc-resumen-renglon dd strong { margin-left: auto; font-size: 1.15rem; font-weight: 800; white-space: nowrap; }
.content-wrapper .wc-resumen { margin: 1rem 1.25rem; }
@media (min-width: 576px) and (max-width: 1199.98px) { .content-wrapper .wc-resumen dl { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
@media (min-width: 1200px) { .content-wrapper .wc-resumen dl { grid-template-columns: repeat(4, minmax(0, 1fr)); } }
@media (max-width: 575.98px) {
	.content-wrapper .wc-resumen { margin: 1rem .75rem; padding: 1rem; }
	/* Celular: cada dato en un renglón, nombre a la izquierda y dato a la derecha. La ventana cabe sin desplazarse tanto */
	.wc-resumen dl { grid-template-columns: minmax(0, 1fr); gap: .35rem; }
	.wc-resumen dl > div:not(.wc-resumen-total, .wc-resumen-renglon, .wc-resumen-adelanto) { display: flex; flex-wrap: wrap; align-items: baseline; justify-content: space-between; gap: 0 1rem; }
	.wc-resumen dl > div:not(.wc-resumen-total, .wc-resumen-renglon, .wc-resumen-adelanto) > dd { margin-left: auto; font-size: 1.0625rem; text-align: right; }
	.wc-confirmar header { padding: .8rem 1.1rem; } .wc-confirmar .wc-confirmar-cuerpo { padding: .8rem 1.1rem; }
	.wc-confirmar footer { gap: .6rem; padding: .8rem 1.1rem 1rem; } .wc-confirmar footer .btn { flex: 1 1 100%; }
}
body.wc-renovacion .wc-confirmar { width: min(780px, calc(100vw - 24px)); }
.wc-confirmar .wc-resumen .wc-resumen-renglon { padding-bottom: .3rem; }
@media (min-width: 576px) { .wc-resumen .wc-resumen-renglon dd { flex-wrap: nowrap; } .wc-confirmar .wc-resumen .wc-resumen-renglon dd { font-size: 1rem; } .wc-confirmar .wc-resumen dl { grid-template-columns: repeat(auto-fit, minmax(min(100%, 13rem), 1fr)); gap: .55rem 1.25rem; } }
/* «Volver y corregir» se veía como texto suelto: borde visible */
.wc-confirmar footer .btn-outline-secondary { border: 2px solid var(--dl-borde-campo, #6b7a88) !important; }

/* 2. El total también en la barra de abajo, al lado del botón de guardar, mientras se escribe o se elige (repite lo que ya se lee en la pantalla) */
.wc-pie-total { display: none; margin: 0 .5rem; color: #fff; line-height: 1.2; text-align: right; white-space: nowrap; }
.wc-pie-total span { display: block; font-size: .95rem; font-weight: 600; }
.wc-pie-total strong { display: block; font-size: 1.4rem; font-weight: 800; font-variant-numeric: tabular-nums; }
@media (min-width: 1200px) { html[data-wc-letra="normal"] .wc-pie-total:not([hidden]) { display: block; } }
@media (min-width: 1700px) { .wc-pie-total:not([hidden]) { display: block; } }

/* 3. Barra de botones igual en contratos, renovación, retroventa y modificar: limpiar o cancelar a la izquierda y guardar a la derecha.
   En retroventa y modificar el último botón era Limpiar o Cancelar, justo donde las otras pantallas tienen el de guardar */
body.wc-nueva:is(:has(#datosRetroventa), :has(#btnCorregirDatos)) .card-footer .dl-acciones { display: flex !important; flex-wrap: wrap; align-items: center; justify-content: flex-end; gap: .75rem; width: 100%; }
body.wc-nueva:is(:has(#datosRetroventa), :has(#btnCorregirDatos)) .card-footer .dl-acciones > .btn { margin: 0 !important; }
body.wc-nueva:is(:has(#datosRetroventa), :has(#btnCorregirDatos)) .card-footer .dl-acciones > .btn-secondary { order: -1; margin-right: auto !important; }
body.wc-nueva:is(:has(#datosRetroventa), :has(#btnCorregirDatos)) .card-footer .dl-acciones > button[type="submit"] { order: 9; min-width: min(100%, 13rem); }
@media (max-width: 767.98px) { body.wc-nueva:has(#btnCorregirDatos) .card-footer .dl-acciones > .btn.btn { flex: 1 1 100%; min-width: 0; margin: 0 !important; } }
/* Tableta: tres renglones de botones tapaban la cuarta parte de la pantalla; quedan dos */
@media (min-width: 768px) and (max-width: 991.98px) {
	body.wc-nueva:is(.wc-contrato, .wc-renovacion, :has(#datosRetroventa)) .card-footer .dl-acciones { display: grid !important; grid-template-columns: auto minmax(0, 1fr); gap: .5rem; }
	body.wc-nueva:is(.wc-contrato, .wc-renovacion, :has(#datosRetroventa)) .card-footer .dl-acciones > .btn { width: 100%; min-width: 0; margin: 0 !important; padding-left: .6rem; padding-right: .6rem; font-size: 1rem; white-space: normal; }
	body.wc-nueva:is(.wc-contrato, .wc-renovacion, :has(#datosRetroventa)) .card-footer .dl-acciones > button[type="submit"] { grid-column: 1 / -1; }
}

/* 4. Lista de contratos por renovar: un renglón por contrato. Quitar ocupaba otro renglón, con un recuadro vacío al lado */
.wc-nueva :is(#datosRenovacion, #datosRetroventa) > tr > td:last-child { position: static; background: none; box-shadow: none; }
.wc-nueva .table:has(> #datosRenovacion) > thead th:nth-child(5), .wc-nueva #datosRenovacion > tr > .dl-importe { text-align: right; }
.wc-nueva .table:has(> #datosRetroventa) > thead th:is(:nth-child(4), :nth-child(5), :nth-child(6), :nth-child(7)), .wc-nueva #datosRetroventa > tr > .dl-importe { text-align: right; }
@container operacion (max-width: 58rem) {
	.wc-nueva :is(#datosRenovacion, #datosRetroventa) > tr { grid-template-columns: repeat(auto-fit, minmax(min(100%, 6.5rem), 1fr)); column-gap: .6rem; margin-bottom: .75rem; padding: .85rem 1rem; }
	.wc-nueva :is(#datosRenovacion, #datosRetroventa) > tr > td { white-space: nowrap; }
	.wc-nueva :is(#datosRenovacion, #datosRetroventa) > tr > .dl-importe { text-align: left; }
}
@container operacion (max-width: 24rem) { .wc-nueva :is(#datosRenovacion, #datosRetroventa) > tr { grid-template-columns: minmax(0, 1.08fr) minmax(0, 1fr); column-gap: .5rem; } }
@container operacion (max-width: 15rem) { .wc-nueva :is(#datosRenovacion, #datosRetroventa) > tr { grid-template-columns: minmax(0, 1fr); } }
@container operacion (min-width: 38rem) and (max-width: 58rem) {
	.wc-nueva #datosRenovacion > tr { grid-template-columns: 1.3fr .6fr 1.2fr 1fr auto; align-items: center; }
	.wc-nueva #datosRenovacion > tr > .dl-importe { text-align: right; }
	.wc-nueva #datosRenovacion > tr > td:last-child { grid-column: auto; padding: 0 0 0 1rem; border-top: 0; }
}
.wc-nueva.wc-renovacion .card:has(> .card-body #datosRenovacion) .row:has(#datosRenovacion) { margin-bottom: 0 !important; }
.wc-nueva.wc-renovacion #comprasVigentesProrrogasRetiros { padding-bottom: 0; }

/* 5. Avisos de dinero entre sucursales: el botón a la derecha. Tres avisos sacaban de la pantalla la búsqueda del contrato */
@media (min-width: 992px) {
	.wc-nueva .content-wrapper .alert:has(> a.btn[href*="cuentas_sedes"]) { position: relative; margin-bottom: .6rem; padding: .7rem 14rem .7rem 1.25rem; min-height: 4.1rem; display: flow-root; }
	.wc-nueva .content-wrapper .alert > a.btn[href*="cuentas_sedes"] { position: absolute; right: .9rem; top: 50%; transform: translateY(-50%); width: 12rem; white-space: normal; }
}
@media (min-width: 1600px) { .wc-nueva .content-wrapper .alert:has(> a.btn[href*="cuentas_sedes"]) { padding-top: 1.15rem; padding-bottom: 1.15rem; } }

/* 6. Artículos en pantalla ancha: el nombre del peso cabe en una línea y todos los campos quedan a la misma altura */
@container operacion (min-width: 78rem) {
	.wc-letra #tablaArticulos > tbody > tr:not(:has([name^="ValorMinimo_Articulo"])) { grid-template-columns: 2.2fr 2fr 3.9fr 10.25rem 8.75rem 2fr; }
}
/* La casilla de sugerir el valor era un punto de color: ahora es una casilla con su chulo */
.wc-contrato .custom-switch { min-height: 2.75rem; padding-left: 2.4rem; display: flex; align-items: center; }
.wc-contrato .custom-switch .custom-control-label { min-height: 2.75rem; display: flex; align-items: center; font-size: 1rem; cursor: pointer; }
.wc-contrato .custom-switch .custom-control-label::before { left: -2.4rem; top: .55rem; width: 1.65rem; height: 1.65rem; border: 2px solid var(--dl-borde-campo, #6b7a88); border-radius: 7px; }
.wc-contrato .custom-switch .custom-control-label::after { left: -2.4rem; top: .55rem; width: 1.65rem; height: 1.65rem; background: none; transform: none !important; }
.wc-contrato .custom-switch .custom-control-input:checked ~ .custom-control-label::after { content: "✓"; display: grid; place-items: center; color: #fff; font-size: 1.15rem; font-weight: 800; line-height: 1; }
/* Observaciones: sin las rayas que se confundían con texto tachado */
.wc-letra textarea.form-control, .wc-nueva:has(#btnCorregirDatos) textarea.form-control { background-image: none !important; line-height: 1.5; min-height: 5rem; }

/* 7. El número del contrato es lo que más se compara con el papel: más grande que los demás datos (medía menos) */
.wc-nueva .content-wrapper .input-group > :is(#compra_compra, #numero).form-control { font-size: 1.25rem !important; font-weight: 800; font-variant-numeric: tabular-nums; }
.wc-nueva:has(#btnCorregirDatos) .content-wrapper label.col-form-label, .wc-letra .dl-medio-banco label, .wc-letra #abonoGuia label { font-size: 1rem !important; }

/* 8. Fotos: los dos botones juntos y el recuadro vacío más bajo */
.wc-cupo-botones { display: flex; flex-wrap: wrap; gap: .5rem; margin-top: auto; }
.wc-contrato .wc-cupo .wc-cupo-botones .btn, .wc-contrato .wc-cupo .wc-cupo-botones .btn + .btn { flex: 1 1 7.5rem; margin: 0 !important; padding-left: .3rem !important; padding-right: .3rem !important; white-space: nowrap; }
.wc-cupo:not(.wc-cupo-lista) .wc-cupo-marco { height: 5.5rem; }

/* 9. El contrato encontrado recibe el foco para el lector de pantalla, pero no es un campo: sin el marco negro alrededor de toda la ficha */
html.wc-ui #rnContrato:focus-visible, html.wc-ui #cfContrato:focus-visible { outline: 0 !important; box-shadow: none !important; }
/* El último botón de la consulta quedaba encima del pie de página */
body.wc-nueva:has(#cfContrato) .content-wrapper { padding-bottom: 3.5rem; }
/* «Buscar en el menú» se cortaba detrás de la tecla «/» */
.wc-nueva .dl-menu-buscar > .dl-kbd { display: none; }
/* Letra extragrande: las palabras largas del menú caben enteras y la tecla no tapa el buscador (WCD-UX-033) */
html[data-wc-letra="extragrande"] body.wc-nueva .aside-container li > a > span { font-size: 16.5px !important; letter-spacing: 0 !important; }
@media (max-width: 1599.98px) { html[data-wc-letra="extragrande"] .wc-nueva .dl-barra .dl-buscar .dl-kbd { display: none !important; } }
.wc-nueva .dl-menu-buscar .dl-menu-buscar-campo { padding-right: .35rem; font-size: .8125rem; }
</style>
<script nonce="{{ csp_nonce() }}">
(function () {
	'use strict';
	/** Lee un valor en pesos escrito con puntos de miles ("1.250.000") y devuelve el entero. */
	function pesos(texto) { var d = String(texto || '').replace(/[^0-9-]/g, ''); return d ? parseInt(d, 10) : 0; }
	function formato(n) { return '$\u00a0' + Math.round(n).toLocaleString('es-CO'); }
	function valor(id) { var c = document.getElementById(id); return c ? String(c.value || '').trim() : ''; }
	function texto(id) { var c = document.getElementById(id); if (!c) { return ''; } if (c.tagName === 'SELECT') { var o = c.options[c.selectedIndex]; return o ? o.text.trim() : ''; } return String(c.value || '').trim(); }
	function esc(s) { var d = document.createElement('div'); d.textContent = s; return d.innerHTML; }
	function filas(pares) { return pares.map(function (p) { return '<div' + (p[2] ? ' class="' + p[2] + '"' : '') + '><dt>' + esc(p[0]) + '</dt><dd>' + esc(p[1] || '—') + (p[3] ? ' <strong>' + esc(p[3]) + '</strong>' : '') + '</dd></div>'; }).join(''); }

	/** Total en la barra de abajo (WCD-UX-024). El lector de pantalla no lo repite: ya lo lee en el resumen. */
	function totalEnLaBarra(boton, nombre) {
		var acciones = boton && boton.closest('.dl-acciones'); if (!acciones) { return function () {}; }
		var p = document.createElement('p'), rotulo = document.createElement('span'), cifra = document.createElement('strong');
		p.className = 'wc-pie-total'; p.setAttribute('aria-hidden', 'true'); p.hidden = true; rotulo.textContent = nombre; p.append(rotulo, cifra); acciones.appendChild(p);
		return function (dice) { p.hidden = !dice; if (cifra.textContent !== dice) { cifra.textContent = dice; } };
	}

	/** Mensaje grande debajo del campo por corregir; se quita al escribir. También lo usa el abono a capital. */
	function avisarCampo(campo, mensaje) {
		var grupo = campo.closest('.input-group') || campo, falla = document.getElementById('wcFalla') || document.createElement('p');
		falla.id = 'wcFalla'; falla.className = 'wc-falla'; falla.setAttribute('role', 'alert'); falla.textContent = mensaje;
		var rejilla = campo.closest('.form-inline:has(> #btnAgregar)');
		(rejilla || grupo).insertAdjacentElement('afterend', falla);
		campo.setAttribute('aria-invalid', 'true'); campo.setAttribute('aria-describedby', 'wcFalla');
		campo.focus({ preventScroll: true }); campo.scrollIntoView({ block: 'center' });
		campo.addEventListener('input', function () { falla.remove(); campo.removeAttribute('aria-invalid'); campo.removeAttribute('aria-describedby'); }, { once: true });
	}
	window.wcAvisarCampo = avisarCampo;

	/**
	 * Antes de enviar: ¿responde el servidor, sigue la sesión y es la misma sucursal? Enviar sin eso llevaba a la página de
	 * error del navegador o al inicio de sesión, y se perdía lo escrito (WCD-FIX-017). También lo usa el abono a capital.
	 */
	var sucursal = {{ (int) app(\App\Support\CodeIgniter\SesionCi::class)->get('negocioId') }}, usuario = {{ (int) app(\App\Support\CodeIgniter\SesionCi::class)->get('usuarioId') }};
	function comprobarServidor(dialogo, boton, seguir) {
		var cuerpo = dialogo.querySelector('.wc-confirmar-cuerpo'), anterior = cuerpo.querySelector('.wc-falla'); if (anterior) { anterior.remove(); }
		function falla(mensaje, enlace) {
			var p = document.createElement('p'); p.className = 'wc-falla'; p.setAttribute('role', 'alert'); p.textContent = mensaje;
			if (enlace) { var a = document.createElement('a'); a.href = '{{ base_url() }}'; a.target = '_blank'; a.rel = 'noopener'; a.style.textDecoration = 'underline'; a.textContent = enlace; p.append(' ', a); }
			cuerpo.appendChild(p); p.scrollIntoView({ block: 'nearest' }); boton.disabled = false; boton.focus();
		}
		// Volver, o Escape, mientras se comprueba: se cancela de verdad y no se envía nada
		var espera = new AbortController(), cancelado = false, ocupado = false, reloj = setTimeout(function () { ocupado = true; espera.abort(); }, 30000);
		function cancelar() { cancelado = true; espera.abort(); boton.disabled = false; }
		dialogo.addEventListener('close', cancelar, { once: true });
		var nota = document.createElement('p'); nota.className = 'wc-resumen-nota'; nota.setAttribute('role', 'status'); nota.textContent = 'Comprobando la conexión…';
		boton.disabled = true; cuerpo.appendChild(nota);
		fetch('{{ base_url('operacion_lista') }}', { headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' }, cache: 'no-store', credentials: 'same-origin', signal: espera.signal })
			.then(function (r) {
				if (r.status >= 500) { throw new Error(); }
				if (r.status === 404) { return { ok: true, negocio: sucursal, usuario: usuario }; } // nginx aún sin esta ruta: se envía como siempre
				return r.json().catch(function () { return {}; });
			}).then(function (r) {
				if (cancelado) { return; }
				if (!r.ok) { falla('La sesión terminó. No se guardó nada y lo que escribió sigue aquí. Entre de nuevo en la otra pestaña, vuelva y confirme otra vez.', 'Entrar en otra pestaña'); }
				else if (r.negocio !== sucursal) { falla('Ahora está trabajando en otra sucursal: la cambió en otra pestaña o al entrar de nuevo. No se guardó nada. Vuelva allá a la sucursal de esta operación y confirme otra vez.'); }
				else if (r.usuario !== usuario) { falla('Ahora está adentro otro usuario: entró en otra pestaña. No se guardó nada, porque quedaría a nombre de esa persona. Entre allá con el usuario de esta operación y confirme otra vez.'); }
				else { dialogo.removeEventListener('close', cancelar); seguir(); }
			}).catch(function () {
				if (cancelado) { return; }
				falla(ocupado ? 'El sistema está ocupado con otra consulta. No se guardó nada y lo que escribió sigue aquí. Espere un momento y confirme otra vez.' : 'No hay conexión con el servidor. No se guardó nada y lo que escribió sigue aquí. Cuando vuelva la conexión, confirme otra vez.');
			}).then(function () { clearTimeout(reloj); nota.remove(); dialogo.removeEventListener('close', cancelar); });
	}
	window.wcComprobarServidor = comprobarServidor;

	/** Los demás formularios: sin red no se envían, para no caer en la página de error del navegador. */
	window.addEventListener('submit', function (e) {
		if (navigator.onLine !== false || String(e.target.method).toLowerCase() !== 'post') { return; }
		e.preventDefault(); e.stopImmediatePropagation();
		window.swal({ title: 'Sin conexión', text: 'No se guardó nada y lo que escribió sigue aquí. Intente de nuevo cuando vuelva la conexión.', icon: 'warning', button: 'Aceptar' });
	}, true);

	/** Diálogo "revisar y confirmar" antes de enviar. Usa el mismo botón del formulario para no saltar validaciones. */
	function confirmarAntes(boton, titulo, textoConfirmar, resumen, porCorregir) {
		var form = boton.form; if (!form) { return; }
		var dialogo = document.createElement('dialog');
		dialogo.className = 'wc-confirmar'; dialogo.setAttribute('aria-labelledby', 'wcConfirmarTitulo');
		dialogo.innerHTML = '<header><h2 id="wcConfirmarTitulo"></h2></header><div class="wc-confirmar-cuerpo"></div>'
			+ '<footer><button type="button" class="btn btn-outline-secondary" data-wc-volver><i class="fa fa-arrow-left" aria-hidden="true"></i> Volver y corregir</button>'
			+ '<button type="button" class="btn btn-success" data-wc-confirmar><i class="fa fa-check" aria-hidden="true"></i> <span></span></button></footer>';
		dialogo.querySelector('h2').textContent = titulo;
		dialogo.querySelector('[data-wc-confirmar] span').textContent = textoConfirmar;
		document.body.appendChild(dialogo);
		var confirmado = false;
		boton.addEventListener('click', function (e) {
			if (confirmado) { return; }
			if (typeof form.checkValidity === 'function' && !form.checkValidity()) { return; } // que la pantalla muestre sus avisos de siempre
			var falla = porCorregir ? porCorregir() : null;
			if (falla) { e.preventDefault(); e.stopImmediatePropagation(); avisarCampo(falla[0], falla[1]); return; }
			e.preventDefault(); e.stopImmediatePropagation();
			dialogo.querySelector('.wc-confirmar-cuerpo').innerHTML = '<div class="wc-resumen"><dl>' + resumen() + '</dl></div>';
			dialogo.showModal(); dialogo.querySelector('[data-wc-volver]').focus();
		}, true);
		dialogo.querySelector('[data-wc-volver]').addEventListener('click', function () { dialogo.close(); boton.focus(); });
		dialogo.querySelector('[data-wc-confirmar]').addEventListener('click', function () {
			var confirmar = this;
			comprobarServidor(dialogo, confirmar, function () {
				confirmar.disabled = true; confirmado = true; dialogo.close(); boton.click();
				setTimeout(function () { confirmado = false; confirmar.disabled = false; }, 4000);
			});
		});
	}

	function pasos(contenedor, nombres) {
		var ol = document.createElement('ol'); ol.className = 'wc-pasos'; ol.setAttribute('aria-label', 'Pasos');
		nombres.forEach(function (n) { var li = document.createElement('li'); li.textContent = n; ol.appendChild(li); });
		contenedor.parentNode.insertBefore(ol, contenedor); return ol.children;
	}

	/** La tabla del vehículo trae dos encabezados con sus dos filas: cada campo toma el nombre de su columna. */
	function vehiculo() {
		var placa = document.getElementById('placa'), tabla = placa ? placa.closest('table') : null; if (!tabla) { return; }
		tabla.classList.add('wc-vehiculo'); tabla.setAttribute('role', 'presentation');
		tabla.closest('[class*="col-lg-10"]').className = 'col-12';
		Array.prototype.forEach.call(tabla.tBodies, function (cuerpo) {
			var titulos = cuerpo.previousElementSibling.querySelectorAll('th');
			cuerpo.querySelectorAll('td').forEach(function (td, i) { td.setAttribute('data-wc-etiqueta', titulos[i].textContent.trim()); });
		});
	}

	/**
	 * Fotos: un recuadro por foto dice qué debe salir en cada una (WCD-UX-021, regla R-016). Basta con una. Se toman con la cámara
	 * o se adjuntan; se achican aquí para que suban rápido y las valida el servidor.
	 */
	function fotosDelContrato(form, esVehiculo) {
		var abrir = document.getElementById('btnAbrirCamara'), video = document.getElementById('video'), lienzo = document.getElementById('canvas');
		if (!abrir || !video || !lienzo || typeof fotos === 'undefined') { return; }
		var CUPOS = esVehiculo
			? [['El vehículo completo', 'Que se vea entero.'], ['Otra foto', 'Opcional.'], ['Otra foto', 'Opcional.']]
			: [['Todos los artículos', 'Juntos, que se vean completos.'], ['En la gramera', 'Que se lea el peso.'], ['Otra foto', 'Opcional: un detalle o una marca.']];
		var activo = 0, hayCamara = !!(navigator.mediaDevices && navigator.mediaDevices.getUserMedia), abrirOriginal = window.abrirCamara, urls = [];
		var archivos = document.createElement('input'); archivos.type = 'file'; archivos.accept = 'image/jpeg,image/png'; archivos.multiple = true; archivos.hidden = true;
		var aviso = document.createElement('p'); aviso.className = 'wc-resumen-nota'; aviso.setAttribute('role', 'status'); aviso.textContent = 'Hasta 3 fotos. Con una basta.';
		var rotulo = document.createElement('p'); rotulo.className = 'wc-cupo-rotulo'; rotulo.hidden = true; rotulo.setAttribute('role', 'status');
		var cupos = document.createElement('div'); cupos.className = 'wc-cupos';
		var etiqueta = abrir.closest('.form-inline').querySelector('label'); etiqueta.textContent = 'Fotos';
		abrir.hidden = true;
		abrir.parentNode.append(cupos, archivos, aviso);
		video.before(rotulo);
		document.getElementById('btnCapturar').after(document.getElementById('btnCerrarCamara'));
		document.getElementById('btnCerrarCamara').classList.add('mt-2');
		document.getElementById('contenedorFotos').hidden = true;
		document.getElementById('btnCapturar').innerHTML = '<i class="fa fa-camera" aria-hidden="true"></i> Tomar la foto';
		function en(cupo) { return fotos.find(function (f) { return f.wcCupo === cupo; }); }
		function libre() { return [0, 1, 2].find(function (n) { return !en(n); }); }
		function boton(texto, icono, clase, accion) {
			var b = document.createElement('button'); b.type = 'button'; b.className = 'btn ' + clase;
			b.innerHTML = '<i class="fa ' + icono + '" aria-hidden="true"></i> ' + esc(texto);
			b.addEventListener('click', accion);
			return b;
		}
		function poner(archivo, cupo) {
			archivo.wcCupo = cupo; fotos.push(archivo);
			fotos.sort(function (a, b) { return a.wcCupo - b.wcCupo; });
		}
		function pintar() {
			urls.splice(0).forEach(function (u) { URL.revokeObjectURL(u); });
			cupos.replaceChildren.apply(cupos, CUPOS.map(function (c, n) {
				var caja = document.createElement('div'), foto = en(n), titulo = document.createElement('strong'), ayuda = document.createElement('span'), marco = document.createElement('div'), nombre = 'foto ' + (n + 1) + ', ' + c[0].toLowerCase();
				caja.className = 'wc-cupo' + (foto ? ' wc-cupo-lista' : ''); caja.setAttribute('role', 'group'); caja.setAttribute('aria-label', 'Foto ' + (n + 1) + ': ' + c[0]);
				titulo.textContent = (n + 1) + '. ' + c[0]; ayuda.textContent = foto ? 'Lista' : c[1]; marco.className = 'wc-cupo-marco';
				caja.append(titulo, ayuda, marco);
				if (foto) {
					var img = document.createElement('img'); urls.push(img.src = URL.createObjectURL(foto)); img.alt = 'Vista de la ' + nombre; marco.append(img);
					caja.append(boton('Quitar', 'fa-times-circle', 'btn-outline-danger', function () { window.borrarFoto(fotos.indexOf(foto)); aviso.textContent = 'Se quitó la foto ' + (n + 1) + '.'; }));
				} else {
					marco.innerHTML = '<i class="fa fa-camera" aria-hidden="true"></i>';
					var botones = document.createElement('div'); botones.className = 'wc-cupo-botones';
					if (hayCamara) { botones.append(boton('Tomar foto', 'fa-camera', 'btn-primary', function () { activo = n; abrirOriginal(); rotular(); })); }
					botones.append(boton('Adjuntar', 'fa-paperclip', 'btn-outline-primary', function () { activo = n; archivos.click(); }));
					caja.append(botones);
				}
				return caja;
			}));
		}
		function rotular() {
			rotulo.textContent = 'Foto ' + (activo + 1) + ': ' + CUPOS[activo][0] + '. ' + CUPOS[activo][1]; rotulo.hidden = false;
			video.addEventListener('playing', function () { document.getElementById('btnCapturar').scrollIntoView({ block: 'center' }); }, { once: true });
		}
		// Sin permiso, ocupada o desconectada: se dice junto a los recuadros y siempre queda Adjuntar (WCD-UX-028)
		window.camaraNoDisponible = function (error) {
			rotulo.hidden = true;
			if (error && error.name === 'NotFoundError') { hayCamara = false; pintar(); }
			aviso.textContent = window.motivoCamara(error) + ' También puede adjuntar las fotos.';
			aviso.scrollIntoView({ block: 'center' });
		};
		// La pregunta «La compra no tiene foto» abre la cámara sin decir cuál: es la primera que falte
		window.abrirCamara = function () { if (libre() === undefined) { return; } activo = libre(); if (!hayCamara) { archivos.click(); return; } abrirOriginal(); rotular(); };
		var cerrarOriginal = window.cerrarCamara;
		window.cerrarCamara = function () { cerrarOriginal(); rotulo.hidden = true; };
		window.actualizarVistaFotos = function () {
			fotos.forEach(function (f) { if (f.wcCupo === undefined) { f.wcCupo = en(activo) ? libre() : activo; } });
			fotos.sort(function (a, b) { return a.wcCupo - b.wcCupo; });
			pintar();
			if (fotos.length) { aviso.textContent = 'Fotos listas: ' + fotos.length + ' de 3.' + (libre() === undefined ? '' : ' Puede agregar otra o seguir.'); }
		};
		// La cámara guardaba a 320 × 240: se usa el tamaño que entregue
		video.addEventListener('loadedmetadata', function () { if (video.videoWidth) { lienzo.width = video.videoWidth; lienzo.height = video.videoHeight; } });
		if (!hayCamara) { aviso.textContent = 'Este navegador no permite abrir la cámara aquí. Adjunte hasta 3 fotos; con una basta.'; }
		function achicar(archivo) {
			return createImageBitmap(archivo).then(function (imagen) {
				var escala = Math.min(1, 1600 / Math.max(imagen.width, imagen.height)), c = document.createElement('canvas');
				c.width = Math.round(imagen.width * escala); c.height = Math.round(imagen.height * escala);
				c.getContext('2d').drawImage(imagen, 0, 0, c.width, c.height);
				return new Promise(function (listo) { c.toBlob(listo, 'image/jpeg', .85); });
			}).then(function (b) { return new File([b], 'foto.jpg', { type: 'image/jpeg' }); });
		}
		archivos.addEventListener('change', function () {
			var elegidos = Array.prototype.slice.call(archivos.files), caben = elegidos.slice(0, 3 - fotos.length); archivos.value = '';
			Promise.all(caben.map(function (a) { return achicar(a).catch(function () { return null; }); })).then(function (listas) {
				var buenas = listas.filter(Boolean);
				buenas.slice(0, 3 - fotos.length).forEach(function (f) { poner(f, en(activo) ? libre() : activo); });
				window.actualizarVistaFotos(); actualizarInputs();
				if (buenas.length < caben.length) { aviso.textContent = 'Un archivo no es una imagen y no se adjuntó.'; }
				else if (elegidos.length > caben.length) { aviso.textContent = 'Solo caben 3 fotos: las demás no se adjuntaron.'; }
			});
		});
		form.addEventListener('reset', function () { fotos.length = 0; pintar(); aviso.textContent = 'Hasta 3 fotos. Con una basta.'; setTimeout(actualizarInputs); });
		pintar();
	}

	/* ---------------- Pantalla de contratos (compras, compras_mayores, compras_vehiculos) ---------------- */
	function contrato() {
		var boton = document.getElementById('guardarContrato');
		if (!boton || !document.getElementById('cedula') || !document.getElementById('plazo')) { return; }
		document.body.classList.add('wc-contrato');
		var tarjeta = document.getElementById('informacionCliente');
		var marcas = pasos(tarjeta ? tarjeta.closest('.card') : boton.form, ['Cliente', 'Artículos y valores', 'Revisar y crear el contrato']);
		var tabla = document.getElementById('tablaArticulos'), esVehiculo = !tabla;
		if (esVehiculo) { marcas[1].textContent = 'Vehículo y valor'; vehiculo(); }
		fotosDelContrato(boton.form, esVehiculo);
		var guia = document.querySelector('.content-heading small'); if (guia) { guia.textContent = 'Complete los tres pasos y revise el resumen antes de crear el contrato'; }
		function etiquetar() {
			if (!tabla) { return; }
			var titulos = Array.prototype.map.call(tabla.querySelectorAll('thead th'), function (th) { return th.textContent.trim(); });
			tabla.querySelectorAll('tbody tr').forEach(function (tr) { Array.prototype.forEach.call(tr.children, function (td, i) { if (i > 0 && titulos[i]) { td.setAttribute('data-wc-etiqueta', titulos[i]); } }); });
		}
		function datos() {
			var total = 0, articulos = 0;
			document.querySelectorAll('input[name^="Valor_Articulo"]').forEach(function (c) { var v = pesos(c.value); if (v > 0) { total += v; articulos++; } });
			var porcentaje = parseFloat(valor('porcentaje').replace(',', '.')) || 0;
			return { cliente: (valor('nombres') + ' ' + valor('apellidos')).trim(), cedula: valor('cedula'), articulos: articulos, total: total,
				plazo: parseInt(valor('plazo'), 10) || 0, porcentaje: porcentaje, interes: total * porcentaje / 100, fecha: valor('fecha').split('-').reverse().join('/'),
				avaluador: texto('avaluador'), vehiculo: [valor('placa'), valor('marca'), valor('linea'), valor('modelo')].filter(Boolean).join(' ').toUpperCase() };
		}
		function resumen() {
			var d = datos();
			return filas([['Cliente', d.cliente], ['Documento', d.cedula], [esVehiculo ? 'Vehículo' : 'Artículos', esVehiculo ? d.vehiculo : String(d.articulos)],
				['Valor del contrato', formato(d.total), 'wc-resumen-total'], ['Porcentaje mensual', d.porcentaje ? d.porcentaje.toLocaleString('es-CO') + ' %' : ''],
				['Interés por mes', d.total && d.porcentaje ? formato(d.interes) : ''], ['Plazo', d.plazo ? d.plazo + (d.plazo === 1 ? ' mes' : ' meses') : ''],
				['Fecha', d.fecha], ['Avaluador', /^seleccione/i.test(d.avaluador) ? '' : d.avaluador]]);
		}
		/** Lo mismo que rechaza ComprasController::validar(), pero antes de enviar: así no se pierde lo escrito (WCD-FIX-011). */
		function porCorregir() {
			var campos = document.querySelectorAll('input[name^="Valor_Articulo"]'), porcentaje = document.getElementById('porcentaje'), plazo = document.getElementById('plazo');
			for (var i = 0; i < campos.length; i++) {
				if (pesos(campos[i].value) <= 0) { return [campos[i], esVehiculo ? 'Escriba el valor del contrato: debe ser mayor que cero.' : 'Escriba el valor del artículo ' + (i + 1) + ': debe ser mayor que cero. Si no va en el contrato, quite la fila.']; }
			}
			var p = porcentaje.value.trim().replace(',', '.');
			if (!/^(0?[4-9]|10)(\.0+)?$/.test(p)) { return [porcentaje, 'El porcentaje debe ser un número entero del 4 al 10, sin decimales.']; }
			if (!/^\d+$/.test(plazo.value.trim()) || Number(plazo.value) > 120) { return [plazo, 'El plazo debe ser un número de meses entre 0 y 120.']; }
			return null;
		}
		var enLaBarra = totalEnLaBarra(boton, 'Valor del contrato');
		var caja = document.createElement('section'); caja.className = 'wc-resumen'; caja.setAttribute('aria-live', 'polite'); caja.setAttribute('aria-labelledby', 'wcResumenContrato');
		caja.innerHTML = '<h2 id="wcResumenContrato"><i class="fa fa-file-signature" aria-hidden="true"></i> Resumen del contrato</h2><dl></dl>'
			+ '<p class="wc-resumen-nota">El vencimiento exacto lo calcula el sistema al guardar: si cae en domingo o festivo pasa al siguiente día hábil.</p>';
		var pie = boton.closest('.card-footer'); (pie || boton.form).parentNode.insertBefore(caja, pie || null);
		function pintar() {
			etiquetar(); caja.querySelector('dl').innerHTML = resumen();
			var d = datos(); marcas[0].classList.toggle('wc-paso-listo', !!(d.cedula && d.cliente)); marcas[1].classList.toggle('wc-paso-listo', d.total > 0);
			enLaBarra(d.total ? formato(d.total) : '');
		}
		boton.form.addEventListener('input', pintar); boton.form.addEventListener('change', pintar);
		if (tabla && window.MutationObserver) { new MutationObserver(pintar).observe(tabla.tBodies[0], { childList: true }); }
		setInterval(pintar, 2500); // los datos del cliente llegan por AJAX al buscar la cédula
		pintar();
		boton.innerHTML = '<em class="fa fa-file-signature" aria-hidden="true"></em> Revisar y crear contrato';
		var pre = document.getElementById('btnPrecontrato'); if (pre) { pre.innerHTML = '<em class="fas fa-clock" aria-hidden="true"></em> Guardar como precontrato'; }
		var limpiar = boton.form.querySelector('button[type="reset"]'); if (limpiar) { limpiar.innerHTML = '<em class="fa fa-eraser" aria-hidden="true"></em> Borrar lo escrito'; }
		confirmarAntes(boton, '¿Crear este contrato?', 'Confirmar y crear contrato', resumen, porCorregir);
	}

	/* ---------------- Renovación (renovacion_compras, _mayores, _vehiculos) ---------------- */
	function renovacion() {
		var lista = document.getElementById('datosRenovacion'); if (!lista) { return; }
		// El HTML heredado anida formularios: el botón Terminar queda fuera del <form> en el DOM, pero sigue asociado a él (button.form)
		var boton = Array.prototype.filter.call(document.querySelectorAll('.card-footer button[type="submit"]'), function (b) { return b.form && /guardar_renovacion/.test(b.form.action); })[0];
		var form = boton ? boton.form : null; if (!form) { return; }
		document.body.classList.add('wc-renovacion');
		// Lo que se vio de cada contrato al agregarlo a la lista: vencimiento y cliente
		var vistos = {}; try { vistos = JSON.parse(sessionStorage.getItem('wcVistos') || '{}'); } catch (x) { /* sin almacenamiento */ }
		// WCD-FIN-019: descuentos por días de gracia aprobados, por contrato ({valor, meses}); los anota la búsqueda de contratos
		try { window.wcDescuentos = JSON.parse(sessionStorage.getItem('wcDescuentos') || '{}'); } catch (x) { window.wcDescuentos = {}; }
		function descuentos() {
			return Array.prototype.map.call(document.querySelectorAll('input[name^="numContrato_"]'), function (c) {
				var n = c.name.replace('numContrato_', ''), d = window.wcDescuentos[c.value], de = function (k) { return parseFloat((document.querySelector('input[name="' + k + n + '"]') || {}).value) || 0; };
				return { item: n, valor: d && de('numMeses_') >= d.meses ? Math.min(d.valor, de('valor_')) : 0 }; // solo si queda al día
			}).filter(function (d) { return d.valor > 0; });
		}
		var marcas = pasos(document.getElementById('asistenteRenovacion') || document.getElementById('comprasVigentesProrrogasRetiros').closest('.card'), ['Buscar el contrato', 'Elegir los meses', 'Revisar y confirmar la renovación']);
		/** Fechas siempre como dd/mm/aaaa: la lista puede traer "01/01/2027" o texto de fecha de JavaScript (versiones viejas de renovacionInfo.js) y el campo Vencimiento trae aaaa-mm-dd. */
		function fecha(t) {
			t = String(t || '').trim(); var iso = /^(\d{4})-(\d{2})-(\d{2})$/.exec(t);
			if (iso) { return iso[3] + '/' + iso[2] + '/' + iso[1]; }
			if (!t || /^\d{1,2}\/\d{1,2}\/\d{4}$/.test(t)) { return t; }
			var f = new Date(t); if (isNaN(f.getTime())) { return t; }
			return ('0' + f.getDate()).slice(-2) + '/' + ('0' + (f.getMonth() + 1)).slice(-2) + '/' + f.getFullYear();
		}
		/** Filas de #datosRenovacion: Item, Contrato, Meses, Vencimiento, Valor, Quitar (renovacionInfo.js). Puede traer varios contratos del cliente. */
		function renglones() {
			var r = [];
			lista.querySelectorAll('tr').forEach(function (tr) { var c = tr.children; if (c.length >= 5) {
				r.push({ contrato: c[1].textContent.trim(), meses: parseInt(c[2].textContent, 10) || 0, vence: fecha(c[3].textContent), valor: c[4].textContent.trim(), adelanto: parseInt(tr.getAttribute('data-adelanto'), 10) || 0 }); } });
			return r;
		}
		function datos() {
			var r = renglones(), meses = 0; r.forEach(function (x) { meses += x.meses; });
			var medio = document.querySelector('input[name="medio_pago"]:checked');
			var menos = descuentos().reduce(function (s, x) { return s + x.valor; }, 0);
			return { descuento: menos, contrato: valor('compra_compra'), cliente: (valor('nombres') + ' ' + valor('apellidos')).trim(), cedula: valor('cedula'),
				capital: valor('valor'), porcentaje: valor('porcentaje'), vencia: fecha(valor('vencimiento')), renglones: r, meses: meses,
				total: pesos(valor('Total')), medio: medio ? medio.parentNode.textContent.trim() : '', banco: valor('dlValorBanco') };
		}
		function resumen() {
			var d = datos();
			// El cliente de lo que se cobra, no el de la ficha que esté abierta ahora
			var primero = document.querySelector('input[name^="numContrato_"]'), dueno = primero && vistos[primero.value] || { cliente: d.cliente, cedula: d.cedula };
			var pares = [['Cliente', dueno.cliente], ['Documento', dueno.cedula]];
			if (d.renglones.length > 1) {
				d.renglones.forEach(function (x) { pares.push(['Contrato ' + x.contrato, x.meses + (x.meses === 1 ? ' mes' : ' meses') + ' · nuevo vencimiento ' + x.vence, 'wc-resumen-renglon', formato(pesos(x.valor))]); });
			} else {
				var x = d.renglones[0] || {}, enPantalla = !x.contrato || x.contrato === d.contrato; // el agregado puede ser otro contrato del cliente
				pares.push(['Contrato N.º', x.contrato || d.contrato]);
				if (enPantalla) {
					pares.push(['Capital', d.capital ? formato(pesos(d.capital)) : ''], ['Porcentaje mensual', d.porcentaje ? d.porcentaje.replace('.', ',').replace(/\s*%?$/, ' %') : ''], ['Vencía', d.vencia]);
				}
				pares.push(
					['Meses que renueva', x.meses ? String(x.meses) : ''], ['Nuevo vencimiento', x.vence || '']);
			}
			var adelanto = d.renglones.reduce(function (n, x) { return n + x.adelanto; }, 0); // no se devuelven (WCD-FIN-013)
			if (adelanto) { pares.push(['Meses adelantados', adelanto + (adelanto === 1 ? ' mes. No se devuelve' : ' meses. No se devuelven'), 'wc-resumen-adelanto']); }
			var neto = d.total - d.descuento;
			if (d.descuento) { pares.push(['Valor de los meses', formato(d.total)], ['Descuento por días de gracia', '−' + formato(d.descuento)]); }
			pares.push(['Total a pagar', d.total ? formato(neto) : '', 'wc-resumen-total'], ['Cómo paga', d.medio]);
			if (d.banco) { pares.push(['Por banco', formato(pesos(d.banco))], ['En efectivo', formato(neto - pesos(d.banco))]); }
			return filas(pares);
		}
		var caja = document.createElement('section'); caja.className = 'wc-resumen'; caja.setAttribute('aria-live', 'polite'); caja.setAttribute('aria-labelledby', 'wcResumenRenovacion');
		caja.innerHTML = '<h2 id="wcResumenRenovacion"><i class="fa fa-rotate" aria-hidden="true"></i> Resumen de la renovación</h2><dl></dl>'
			+ '<p class="wc-resumen-nota">El nuevo vencimiento definitivo lo calcula el sistema al guardar y sale en el comprobante.</p>';
		var pie = boton.closest('.card-footer'); pie.parentNode.insertBefore(caja, pie);
		var enLaBarra = totalEnLaBarra(boton, 'Total a pagar');
		var menos = document.createElement('p'); menos.className = 'wc-menos-gracia'; menos.id = 'wcMenosGracia'; menos.hidden = true; menos.setAttribute('role', 'status');
		lista.closest('table').parentNode.insertAdjacentElement('afterend', menos);
		function pintar() {
			caja.querySelector('dl').innerHTML = resumen(); var d = datos();
			menos.hidden = !d.descuento;
			var dice = d.descuento ? 'Descuento por días de gracia: −' + formato(d.descuento) + '. El cliente paga ' + formato(d.total - d.descuento) + '.' : '';
			if (menos.textContent !== dice) { menos.textContent = dice; }
			caja.hidden = !d.cliente && !d.renglones.length; // sin contrato solo mostraría rayas
			marcas[0].classList.toggle('wc-paso-listo', !!(d.contrato && d.cliente)); marcas[1].classList.toggle('wc-paso-listo', d.meses > 0);
			enLaBarra(d.total ? formato(d.total - d.descuento) : '');
		}
		document.addEventListener('input', pintar); document.addEventListener('change', pintar);
		if (window.MutationObserver) { new MutationObserver(pintar).observe(lista, { childList: true, subtree: true }); }
		setInterval(pintar, 2500);
		pintar();
		window.wcPintarRenovacion = pintar;
		boton.innerHTML = '<em class="fa fa-rotate" aria-hidden="true"></em> Revisar y renovar';
		// Vencimiento de cada contrato al agregarlo: si cambió en otra pestaña o equipo, el servidor no cobra otro mes (WCD-FIX-017)
		document.addEventListener('click', function (e) {
			if (!e.target.closest || !e.target.closest('#btnAgregar') || !valor('compra_id')) { return; }
			// Ya está en la lista: vale lo que se vio al agregarlo, no lo que se consulte después
			if (document.querySelector('input[name^="numContrato_"][value="' + parseInt(valor('compra_id'), 10) + '"]')) { return; }
			var b = document.getElementById('btnAgregar');
			vistos[valor('compra_id')] = { vence: valor('vencimiento'), numero: valor('compra_compra'), cedula: valor('cedula'), cliente: b.dataset.wcCliente || (valor('nombres') + ' ' + valor('apellidos')).trim() };
			try { sessionStorage.setItem('wcVistos', JSON.stringify(vistos)); } catch (x) { /* sin almacenamiento */ }
		}, true);
		form.addEventListener('submit', function () {
			form.querySelectorAll('[name^="vencia_"], [name^="descuento_"], [name="verificar_vencimientos"]').forEach(function (c) { c.remove(); });
			descuentos().forEach(function (d) { var h = document.createElement('input'); h.type = 'hidden'; h.name = 'descuento_' + d.item; h.value = d.valor; form.appendChild(h); });
			var todos = document.createElement('input'); todos.type = 'hidden'; todos.name = 'verificar_vencimientos'; todos.value = '1'; form.appendChild(todos);
			document.querySelectorAll('input[name^="numContrato_"]').forEach(function (c) {
				if (!vistos[c.value] || !vistos[c.value].vence) { return; }
				var h = document.createElement('input'); h.type = 'hidden'; h.name = c.name.replace('numContrato', 'vencia'); h.value = vistos[c.value].vence; form.appendChild(h);
			});
		}, true);
		confirmarAntes(boton, '¿Confirmar esta renovación?', 'Confirmar renovación', resumen);
	}

	/* ---------------- Aviso claro después de guardar (la impresión se abre en otra ventana y el navegador puede bloquearla) ---------------- */
	function avisoGuardado() {
		var q = new URLSearchParams(location.search), base = typeof window.base_url === 'function' ? window.base_url() : (location.origin + '/');
		var titulo = '', enlaces = [];
		if ((q.get('print') === 'contrato' || q.get('print') === 'contrato_vehiculo') && q.get('idCompra')) {
			titulo = 'Contrato guardado';
			enlaces.push(['Imprimir el contrato', q.get('print') + '?idCompra=' + encodeURIComponent(q.get('idCompra'))]);
		} else if ((q.get('tipo') === 'PRORROGA' || q.get('tipo') === 'Renovación') && q.get('idTipo')) {
			titulo = 'Renovación registrada';
			var tico = (document.getElementById('tipo_compra') || {}).value || '';
			enlaces.push(['Imprimir el comprobante', 'comprobantePOS?idTipo=' + encodeURIComponent(q.get('idTipo')) + '&tipo=PRORROGA&tico=' + encodeURIComponent(tico) + (q.get('negocioId') ? '&n=' + encodeURIComponent(q.get('negocioId')) : '')]);
			if (q.get('clase') === 'factura' && q.get('idFactura')) { enlaces.push(['Imprimir la factura', 'facturaPOS?idFactura=' + encodeURIComponent(q.get('idFactura')) + '&tipo=PRORROGA']); }
		}
		else if (/^\d+$/.test(q.get('abonoCapital') || '')) {
			titulo = 'Abono a capital registrado';
			enlaces.push(['Imprimir el comprobante', 'abono_capital_tiquete?id=' + q.get('abonoCapital')]);
		}
		if (!titulo) { return; }
		// Al cambiar de sucursal la página se recarga con la misma dirección: el aviso de la otra sucursal ya no aplica
		var sede = (document.querySelector('.dl-negocio-texto') || {}).textContent || '';
		try { var vista = 'wcGuardado' + location.search, antes = sessionStorage.getItem(vista); if (antes !== null && antes !== sede) { return; } sessionStorage.setItem(vista, sede); } catch (x) { /* sin almacenamiento */ }
		var destino = document.querySelector('.content-heading'); if (!destino) { return; }
		var aviso = document.createElement('div'); aviso.className = 'alert alert-success wc-aviso-guardado'; aviso.setAttribute('role', 'status');
		aviso.innerHTML = '<strong><i class="fa fa-circle-check" aria-hidden="true"></i> </strong> <span>Si la impresión no se abrió sola, use: </span>';
		aviso.querySelector('strong').appendChild(document.createTextNode(titulo + '.'));
		enlaces.forEach(function (e) { var a = document.createElement('a'); a.className = 'btn btn-outline-success ml-2'; a.href = base + e[1]; a.target = '_blank'; a.rel = 'noopener';
			a.innerHTML = '<i class="fa fa-print" aria-hidden="true"></i> '; a.appendChild(document.createTextNode(e[0])); aviso.appendChild(a); });
		destino.parentNode.insertBefore(aviso, destino.nextSibling);
	}

	function asistenteEnLaBarra() {
		var boton = document.getElementById('wc-ai-abrir'), barra = document.querySelector('.dl-barra-der');
		if (!boton || !barra) { return; } // WCD-UX-018: en todas las pantallas; flotando tapaba la paginación y los botones de las tablas
		var lugar = document.createElement('li'); lugar.className = 'nav-item d-flex align-items-center'; lugar.appendChild(boton);
		barra.insertBefore(lugar, barra.firstChild);
	}

	document.addEventListener('DOMContentLoaded', function () {
		document.body.classList.toggle('wc-letra', !!document.querySelector('#guardarContrato, #datosRenovacion, #datosRetroventa'));
		contrato(); renovacion(); avisoGuardado(); asistenteEnLaBarra(); });
})();
</script>
