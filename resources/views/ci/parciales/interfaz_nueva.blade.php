@include('ci.parciales.preferencias')
@include('ci.parciales.rediseno_contratos')
@include('ci.parciales.acabados')
@include('ci.parciales.uniforme')
@include('ci.parciales.ordenado')
{{-- WCD-UI-002: estilos del diseño nuevo (solo con la cookie wc_interfaz=nueva). Usan las variables de la
     skin (--dl-*), así que siguen el tema claro/oscuro y la marca de cada instancia. --}}
<style nonce="{{ csp_nonce() }}">
/* ---------- Tonos ---------- */
.wc-nueva [data-tono="primary"] { --wc-tono: var(--dl-primary); }
.wc-nueva [data-tono="success"] { --wc-tono: var(--dl-success); }
.wc-nueva [data-tono="green"] { --wc-tono: var(--dl-green); }
.wc-nueva [data-tono="info"] { --wc-tono: var(--dl-info); }
.wc-nueva [data-tono="purple"] { --wc-tono: var(--dl-purple); }
.wc-nueva [data-tono="warning"] { --wc-tono: var(--dl-warning-dark, var(--dl-warning)); }
.wc-nueva [data-tono="danger"] { --wc-tono: var(--dl-danger); }
.wc-nueva [data-tono="inverse"] { --wc-tono: var(--dl-inverse); }

/* ---------- Tablero ---------- */
.wc-tablero { display: flex; flex-direction: column; gap: 22px; }
.wc-tablero .dl-kpi { position: static; display: block; gap: 0; width: auto; padding: 0; border: 0; border-radius: 0;
	background: none; box-shadow: none; transform: none; min-width: 0; }
.wc-tablero .dl-kpi:hover { transform: none; box-shadow: none; }
.wc-tablero .dl-kpi::before, .wc-tablero .dl-kpi::after { content: none; }

.wc-saludo { display: flex; flex-wrap: wrap; align-items: flex-end; justify-content: space-between; gap: 12px 24px; padding-top: 4px; }
.wc-saludo-fecha { display: inline-flex; align-items: center; gap: 8px; margin: 0 0 8px; padding: 4px 12px; border-radius: 999px;
	background: color-mix(in srgb, var(--dl-oro-400) 22%, transparent); color: var(--dl-texto); font-size: .875rem; }
.wc-saludo-titulo { margin: 0; font-size: clamp(1.5rem, 1.1rem + 1.4vw, 2.15rem); font-weight: 800; letter-spacing: -.02em; color: var(--dl-titulo, var(--dl-texto)); line-height: 1.15; }
.wc-saludo-sub { margin: 6px 0 0; color: var(--dl-texto-suave); font-size: 1rem; }
.wc-diseno { display: inline-flex; align-items: center; gap: 8px; min-height: 44px; padding: 0 14px; border-radius: 999px;
	border: 1px solid var(--dl-borde); color: var(--dl-texto-suave); font-size: .875rem; text-decoration: none; }
.wc-diseno:hover, .wc-diseno:focus-visible { color: var(--dl-texto); background: var(--dl-superficie); text-decoration: none; }

.wc-bloque { min-width: 0; }
.wc-bloque-titulo { display: flex; align-items: center; gap: 10px; margin: 0 0 12px; font-size: 1.05rem; font-weight: 700; color: var(--dl-texto); letter-spacing: 0; text-transform: none; }
.wc-bloque-titulo > i { color: var(--dl-oro-700); }
[data-tema="oscuro"] .wc-bloque-titulo > i { color: var(--dl-oro-300); }

/* Accesos frecuentes: botones grandes, fáciles de tocar */
.wc-accesos { display: grid; grid-template-columns: repeat(auto-fill, minmax(196px, 1fr)); gap: 12px; }
.wc-acceso { display: flex; align-items: center; gap: 12px; min-height: 72px; padding: 12px 14px; border-radius: 18px;
	background: var(--dl-superficie-solida); border: 1px solid var(--dl-borde); box-shadow: var(--dl-sombra-sm);
	color: var(--dl-texto); text-decoration: none; transition: transform .15s ease, box-shadow .15s ease, border-color .15s ease; }
.wc-acceso:hover, .wc-acceso:focus-visible { transform: translateY(-2px); box-shadow: var(--dl-sombra-tarjeta); border-color: color-mix(in srgb, var(--wc-tono) 45%, transparent); color: var(--dl-texto); text-decoration: none; }
.wc-acceso-icono { flex: 0 0 44px; display: grid; place-items: center; width: 44px; height: 44px; border-radius: 14px;
	background: var(--wc-tono); color: #fff; font-size: 1.15rem; box-shadow: 0 6px 14px -6px var(--wc-tono); }
.wc-acceso-texto { display: flex; flex-direction: column; min-width: 0; line-height: 1.25; }
.wc-acceso-texto strong { font-size: 1rem; font-weight: 700; overflow-wrap: break-word; hyphens: auto; }
.wc-acceso-texto small { color: var(--dl-texto-suave); font-size: .8125rem; }

/* Caja de hoy + Requiere atención */
.wc-rejilla { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 340px), 1fr)); gap: 22px; align-items: start; }
.wc-caja-cuerpo { display: grid; gap: 14px; padding: 22px; border-radius: 22px; color: #fff;
	background: radial-gradient(420px 220px at 100% 0%, color-mix(in srgb, var(--dl-oro-400) 30%, transparent), transparent 70%),
		linear-gradient(135deg, var(--dl-azul-900, #0b2440), var(--dl-azul-700, #12406e));
	box-shadow: var(--dl-sombra-tarjeta); }
.wc-caja .wc-etiqueta { color: rgba(255, 255, 255, .82); }
.wc-cifra-grande { margin: 2px 0 0; font-size: clamp(2rem, 1.6rem + 1.6vw, 2.75rem); font-weight: 800; letter-spacing: -.02em; font-variant-numeric: tabular-nums; line-height: 1.1; color: #fff; }
.wc-caja .wc-cifra { color: #fff; }
.wc-caja .wc-cifra-pie { color: rgba(255, 255, 255, .8); }
.wc-caja-dia { padding-top: 14px; border-top: 1px solid rgba(255, 255, 255, .18) !important; }

.wc-lista { list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; gap: 8px; }
.wc-tablero .wc-fila { display: flex; flex-direction: row; align-items: center; text-align: left; gap: 12px; min-height: 60px; padding: 10px 14px; border-radius: 16px;
	background: var(--dl-superficie-solida); border: 1px solid var(--dl-borde); color: var(--dl-texto); text-decoration: none; }
.wc-tablero a.wc-fila:hover, .wc-tablero a.wc-fila:focus-visible { border-color: var(--dl-oro-400); color: var(--dl-texto); text-decoration: none; box-shadow: var(--dl-sombra-sm); }
.wc-fila-urgente { border-left: 4px solid var(--dl-danger) !important; }
.wc-fila-icono { flex: 0 0 38px; display: grid; place-items: center; width: 38px; height: 38px; border-radius: 12px;
	background: color-mix(in srgb, var(--wc-tono, var(--dl-danger)) 14%, transparent); color: var(--wc-tono, var(--dl-danger)); }
.wc-fila-texto { flex: 1 1 auto; display: flex; flex-direction: column; min-width: 0; line-height: 1.3; }
.wc-fila-texto strong { font-weight: 600; }
.wc-fila-texto small { color: var(--dl-texto-suave); font-size: .8125rem; }
.wc-fila-cifra { font-size: 1.35rem; font-weight: 800; font-variant-numeric: tabular-nums; }
.wc-fila-ir { color: var(--dl-texto-suave); }
.wc-vacio { padding: 14px; color: var(--dl-texto-suave); }

/* Cifras */
.wc-cifras { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 210px), 1fr)); gap: 12px; }
.wc-tablero .wc-cifra-tarjeta { display: block; text-align: left; position: relative; padding: 16px 16px 14px 68px; min-height: 96px; border-radius: 18px;
	background: var(--dl-superficie-solida); border: 1px solid var(--dl-borde); box-shadow: var(--dl-sombra-sm); }
.wc-cifra-icono { position: absolute; left: 16px; top: 16px; display: grid; place-items: center; width: 40px; height: 40px; border-radius: 12px;
	background: color-mix(in srgb, var(--wc-tono) 14%, transparent); color: var(--wc-tono); }
.wc-etiqueta { margin: 0; font-size: .8125rem; font-weight: 600; color: var(--dl-texto-suave); text-transform: none; letter-spacing: 0; }
.wc-cifra { margin: 2px 0 0; font-size: 1.5rem; font-weight: 800; letter-spacing: -.01em; font-variant-numeric: tabular-nums; line-height: 1.2; color: var(--dl-texto); overflow-wrap: anywhere; }
.wc-cifra-pie { margin: 2px 0 0; font-size: .8125rem; color: var(--dl-texto-suave); }
.wc-tablero .dl-kpi:not(.dl-kpi-listo) :is(.wc-cifra, .wc-cifra-grande, .wc-fila-cifra) { opacity: .55; }

/* Gráficos a la vista */
.wc-graficos { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 16px; }
.wc-grafico { margin: 0; padding: 16px; border-radius: 18px; background: var(--dl-superficie-solida); border: 1px solid var(--dl-borde); box-shadow: var(--dl-sombra-sm); min-width: 0; }
.wc-grafico figcaption { display: flex; justify-content: space-between; gap: 8px; margin-bottom: 8px; font-weight: 700; color: var(--dl-texto); }
.wc-grafico figcaption span { font-weight: 400; font-size: .8125rem; color: var(--dl-texto-suave); }
.wc-lienzo { position: relative; height: 260px; }
@media (min-width: 1600px) { .wc-graficos { grid-template-columns: repeat(3, minmax(0, 1fr)); } .wc-grafico-ancho { grid-column: 1 / -1; } }
@media (max-width: 991.98px) { .wc-graficos { grid-template-columns: minmax(0, 1fr); } .wc-lienzo { height: 220px; } }

/* Punto y facturación (plegable) */
.wc-punto { padding: 14px 16px; border-radius: 18px; background: var(--dl-superficie-solida); border: 1px solid var(--dl-borde); }
.wc-punto > summary { margin: 0; min-height: 32px; cursor: pointer; list-style: none; }
.wc-punto > summary::-webkit-details-marker { display: none; }
.wc-punto > summary::after { content: "\f078"; font-family: "Font Awesome 6 Free", "Font Awesome 5 Free"; font-weight: 900; margin-left: auto; font-size: .8rem; color: var(--dl-texto-suave); transition: transform .2s; }
.wc-punto[open] > summary::after { transform: rotate(180deg); }
.wc-punto > summary span { font-weight: 400; color: var(--dl-texto-suave); font-size: .875rem; }
.wc-punto-cuerpo { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 260px), 1fr)); gap: 16px; margin-top: 12px; }
.wc-ficha-titulo { margin: 0 0 6px; font-size: .9375rem; font-weight: 700; color: var(--dl-texto); }
.wc-ficha dl { margin: 0; }
.wc-ficha dl > div { display: flex; justify-content: space-between; gap: 12px; padding: 6px 0; border-bottom: 1px solid var(--dl-borde); }
.wc-ficha dt { font-weight: 400; color: var(--dl-texto-suave); }
.wc-ficha dd { margin: 0; text-align: right; font-weight: 600; overflow-wrap: anywhere; }

/* ---------- Menú lateral ---------- */
.wc-nueva .wc-frecuentes-titulo span { color: var(--dl-oro-300, #ffdd50); }
.wc-nueva .wc-frecuente > a > em { color: var(--dl-oro-300, #ffdd50); }

/* ---------- Barra inferior del celular ---------- */
.wc-barra-movil { display: none; }
@media (max-width: 767.98px) {
	.wc-barra-movil { position: fixed; z-index: 1040; left: 10px; right: 10px; bottom: calc(10px + env(safe-area-inset-bottom, 0px));
		display: flex; justify-content: space-around; gap: 2px; padding: 6px; border-radius: 22px;
		background: color-mix(in srgb, var(--dl-azul-900, #0b2440) 92%, transparent); backdrop-filter: blur(14px); -webkit-backdrop-filter: blur(14px);
		box-shadow: 0 14px 30px -10px rgba(0, 0, 0, .45); }
	.wc-barra-movil a { flex: 1 1 0; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 3px; min-height: 52px; min-width: 0;
		border-radius: 16px; color: rgba(255, 255, 255, .86); font-size: .6875rem; font-weight: 600; text-decoration: none; }
	.wc-barra-movil a em { font-size: 1.15rem; }
	.wc-barra-movil a span { max-width: 100%; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
	.wc-barra-movil a:hover, .wc-barra-movil a:focus-visible { color: #fff; background: rgba(255, 255, 255, .1); text-decoration: none; }
	.wc-barra-movil a.wc-activo { color: var(--dl-azul-900, #0b2440); background: var(--dl-oro-400, #ffcf00); }
	.wc-nueva .wrapper { padding-bottom: 84px; }
	.wc-nueva.aside-toggled .wc-barra-movil { display: none; }
	.wc-accesos { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px; }
	.wc-acceso { min-height: 64px; padding: 10px; gap: 10px; }
	.wc-acceso-icono { flex-basis: 40px; width: 40px; height: 40px; }
	.wc-acceso-texto small { display: none; }
	.wc-acceso-texto strong { font-size: .9375rem; }
	.wc-diseno { order: 2; }
}

/* ---------- Pantallas (bloque 2): formularios, opciones, pestañas, tablas y barra de acciones ---------- */
/* Etiquetas alineadas con su campo (antes centradas) */
.wc-nueva .col-form-label.text-center { text-align: left !important; }
/* Opciones de radio como tarjetas: área de toque grande y la elegida resaltada */
.wc-nueva fieldset label.c-radio, .wc-nueva fieldset .c-radio > label { display: flex; align-items: center; gap: 10px; width: 100%; min-height: 48px; margin: 0;
	padding: 10px 14px; border: 1px solid var(--dl-borde); border-radius: 14px; background: var(--dl-superficie-solida); cursor: pointer;
	transition: border-color .15s ease, box-shadow .15s ease, background-color .15s ease; }
.wc-nueva fieldset div.c-radio { margin: 0; }
.wc-nueva fieldset label.c-radio:hover, .wc-nueva fieldset .c-radio > label:hover { border-color: color-mix(in srgb, var(--dl-primary) 45%, transparent); }
.wc-nueva fieldset label.c-radio:has(input:checked), .wc-nueva fieldset .c-radio > label:has(input:checked) { border-color: var(--dl-primary); font-weight: 600;
	background: color-mix(in srgb, var(--dl-primary) 7%, var(--dl-superficie-solida)); box-shadow: 0 0 0 3px color-mix(in srgb, var(--dl-primary) 16%, transparent); }
.wc-nueva fieldset label.c-radio:has(input:focus-visible), .wc-nueva fieldset .c-radio > label:has(input:focus-visible) { outline: 3px solid var(--dl-foco, var(--dl-primary)); outline-offset: 2px; }
.wc-nueva #cajaDiario { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 230px), 1fr)); gap: 10px; }
/* Pestañas: una sola fila de segmentos neutros (antes un botón de cada color); en el celular se desplazan */
.wc-nueva .nav-tabs { display: flex; flex-wrap: nowrap; gap: 6px; padding: 6px; overflow-x: auto; border: 0; border-radius: 16px; background: var(--dl-superficie-2); scrollbar-width: thin; }
.wc-nueva .nav-tabs .nav-item { margin: 0; flex: 0 0 auto; }
.wc-nueva .nav-tabs .nav-link, .wc-nueva .nav-tabs .nav-link[class*="bg-"] { display: flex; align-items: center; gap: 8px; min-height: 44px; margin: 0; padding: 8px 14px; border: 0 !important;
	border-radius: 12px; background: transparent !important; color: var(--dl-texto) !important; font-weight: 600; white-space: nowrap; box-shadow: none; }
.wc-nueva .nav-tabs .nav-link:hover { background: color-mix(in srgb, var(--dl-superficie-solida) 70%, transparent) !important; }
.wc-nueva .nav-tabs .nav-link.active, .wc-nueva .nav-tabs .nav-link[aria-selected="true"] { background: var(--dl-superficie-solida) !important; color: var(--dl-primary) !important; box-shadow: var(--dl-sombra-sm); }
[data-tema="oscuro"] .wc-nueva .nav-tabs .nav-link.active, [data-tema="oscuro"] .wc-nueva .nav-tabs .nav-link[aria-selected="true"] { color: var(--dl-oro-300) !important; }
/* Tablas con desplazamiento: el encabezado queda visible */
@media (min-width: 768px) { .wc-nueva .nav-tabs { flex-wrap: wrap; overflow-x: visible; } }
.wc-nueva .table-responsive thead th { position: sticky; top: 0; z-index: 2; background: var(--dl-superficie-2); }
/* Barra de acciones (Guardar, Generar, Cancelar...) siempre a la vista al bajar en formularios largos. Vale para todos los
   colores del pie (bg-primary, bg-info...): antes solo la de bg-primary y cada pantalla se comportaba distinto (WCD-UX-018) */
.wc-nueva .card:has(> .card-footer[class*="bg-"], form > .card-footer[class*="bg-"]) { overflow: visible; }
.wc-nueva .card-footer[class*="bg-"] { position: sticky; bottom: 0; z-index: 20; display: flex; flex-wrap: wrap; justify-content: flex-end; gap: 8px;
	background: linear-gradient(135deg, var(--dl-azul-700, #12406e), var(--dl-azul-900, #0b2440)) !important; border-radius: 18px !important; box-shadow: var(--dl-sombra-flotante); }
.wc-nueva .card-footer[class*="bg-"] > .btn, .wc-nueva .card-footer[class*="bg-"] > * > .btn { margin: 0 !important; }
/* En el celular, o con la pantalla baja o muy aumentada (150 % o más), la barra va al final y no tapa los campos (WCD-UX-016 y 018) */
@media (max-width: 767.98px), (max-height: 600px) { body.wc-nueva .card-footer[class*="bg-"] { position: static !important; } }
@media (max-width: 767.98px) {
	.wc-nueva .card-footer[class*="bg-"] { justify-content: stretch; }
	.wc-nueva .card-footer[class*="bg-"] > .btn { flex: 1 1 auto; }
}
@media (prefers-reduced-motion: reduce) { .wc-acceso, .wc-punto > summary::after, .wc-nueva fieldset label.c-radio, .wc-nueva fieldset .c-radio > label { transition: none; } }
/* WCD-UI-004: barra superior. El buscador pasa a ser un campo ancho junto al botón del menú y la cinta de precios
   baja a una franja propia debajo, para que ninguno de los dos quede recortado. */
@media (min-width: 768px) {
	.wc-nueva .dl-barra { flex-wrap: wrap; }
	.wc-nueva .dl-barra > .dl-cinta { order: 9; flex: 1 0 100%; max-width: none; margin-left: 0; padding: 2px 6px 6px; }
	.wc-nueva .dl-barra > .dl-barra-der { flex: 1 1 auto; min-width: 0; }
	.wc-nueva .dl-barra .dl-buscar-item { flex: 1 1 auto; min-width: 0; max-width: 560px; margin-right: auto; }
	.wc-nueva.wc-nueva .topnavbar .dl-barra .dl-buscar { width: 100%; min-width: 0; padding: 0 8px 0 14px; border: 1px solid var(--dl-borde); background-color: var(--dl-campo); border-radius: var(--dl-r-pill); }
	.wc-nueva .dl-barra .dl-buscar .dl-buscar-texto { display: inline !important; overflow: hidden; text-overflow: ellipsis; font-weight: 500; }
}
@media (min-width: 1280px) {
	.wc-nueva .dl-barra .dl-buscar .dl-kbd { display: inline-block !important; }
}
/* WCD-UX-034: en tableta el menú lateral deja unos 440 px y las columnas de escritorio apretaban opciones, fechas y botones
   hasta cortarlos. Cada columna conserva un ancho mínimo que se lee y baja a otra fila si no cabe. */
@media (min-width: 576px) and (max-width: 1199.98px) {
	body.wc-nueva :is(fieldset .row, fieldset .form-row, fieldset.dl-grupo-radio) > legend, body.wc-nueva :is(fieldset .row, fieldset .form-row, fieldset.dl-grupo-radio) > .col-form-label { flex: 0 0 100%; max-width: 100%; }
	body.wc-nueva :is(fieldset .row, fieldset .form-row, fieldset.dl-grupo-radio) > [class*="col-"]:has(> .c-radio) { flex: 1 1 150px; max-width: 100%; margin-bottom: 8px; }
}
@media (min-width: 768px) and (max-width: 1199.98px) {
	.wc-nueva .dl-tablero form .form-row > [class*="col-md-"], .wc-nueva .dl-tablero form.form-row > [class*="col-md-"] { flex: 1 1 170px; max-width: 100%; text-align: left !important; }
	.wc-nueva #actualizarResoluciones .card-wrapper > [class*="col-"], .wc-nueva #actualizarResolucionesFe .card-wrapper > [class*="col-"] { flex: 0 0 100%; max-width: 100%; }
}
.wc-nueva #actualizarResoluciones .form-row > .form-group, .wc-nueva #actualizarResolucionesFe .form-row > .form-group { flex: 1 1 260px; max-width: 100%; }
.wc-nueva #actualizarResoluciones .form-inline > *, .wc-nueva #actualizarResolucionesFe .form-inline > * { flex: 0 0 100%; max-width: 100%; justify-content: flex-start; }
/* Tarjetas de cifras: de dos en dos mientras el título no quepa en cuatro columnas */
@media (min-width: 992px) and (max-width: 1199.98px) { .wc-nueva .dl-tablero .row > [class*="col-"]:has(> .dl-kpi) { flex: 0 0 50%; max-width: 50%; } }
/* Períodos rápidos: botones sueltos y parejos, no una tira partida */
.wc-nueva #formPeriodo .btn-group { gap: 8px; }
.wc-nueva #formPeriodo .btn-group > .btn { flex: 0 0 auto; margin: 0; border-radius: var(--dl-r-pill, 999px) !important; }
.wc-nueva #formPeriodo .text-md-right { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; }
.wc-nueva button.dl-chip.cfg-variable, .wc-nueva button.dl-filtro-chip { min-height: 44px; }
.wc-nueva #dsObs { min-height: 48px; }
/* Buscador de las tablas: en el celular, también con la letra más grande, ocupa el ancho disponible sin salirse */
@media (max-width: 575.98px) {
	.wc-nueva .dataTables_wrapper .dataTables_filter, .wc-nueva .dataTables_wrapper .dataTables_filter label { width: 100%; margin-left: 0; margin-right: 0; }
	.wc-nueva #frmFiltrosEventos .d-flex { flex-wrap: wrap; gap: 8px; }
	.wc-nueva .dataTables_wrapper .dataTables_filter input { flex: 1 1 0; width: 100%; min-width: 0; max-width: none; }
}
</style>
