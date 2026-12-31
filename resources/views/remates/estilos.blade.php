{{-- WCD-REQ-011 · Estilo de las pantallas de Remates. Letra desde 16 px, botones de 48 px y el color siempre con su palabra. --}}
@include('ci.parciales.ds_estilos')
<style nonce="{!! csp_nonce() !!}">
	.rm { font-size: 1.0625rem; line-height: 1.45; padding-bottom: 96px; }
	.rm [hidden] { display: none !important; }
	.rm { --rm-listo: #157347; --rm-aplazado: #b54708; --rm-revisar: #b42318; --rm-atencion: #8a6100; --rm-renovado: #175cd3; --rm-gris: #55636f; --rm-especial: #6b3fa0; --rm-linea: var(--dl-borde, #c5d0dc); --rm-fondo: var(--dl-superficie-solida, #fff); }
	[data-tema="oscuro"] .rm { --rm-listo: #1d8a55; --rm-aplazado: #c05a14; --rm-revisar: #cf3a2d; --rm-atencion: #946b0a; --rm-renovado: #3b78e0; --rm-gris: #687784; --rm-especial: #8a5cc7; }
	/* Encabezado */
	.rm-titulo { display: flex; flex-wrap: wrap; gap: 8px 20px; align-items: center; justify-content: space-between; margin: 0 0 10px; } .rm-sede { min-height: 44px; padding: 4px 8px; font-size: 1rem; font-weight: 600; text-decoration: underline; } .rm-titulo h1 { margin: 0; font-size: 1.75rem; font-weight: 800; letter-spacing: -.01em; }
	.rm-cabeza { display: flex; flex-wrap: wrap; gap: 8px 32px; align-items: center; margin-bottom: 10px; padding: 8px 16px; border: 1px solid var(--rm-linea); border-radius: 14px; background: var(--rm-fondo); }
	.rm-cabeza dl { flex: 1 1 420px; display: flex; flex-wrap: wrap; justify-content: space-between; gap: 4px 20px; margin: 0; }
	.rm-cabeza dt { font-size: 1rem; font-weight: 400; } .rm-cabeza dd { margin: 0; font-weight: 700; }
	.rm-pasos { display: flex; flex-wrap: wrap; flex: 0 1 auto; gap: 8px; margin: 0; padding: 0; list-style: none; counter-reset: p; }
	.rm-pasos li { counter-increment: p; display: flex; align-items: center; gap: 8px; padding: 4px 10px; border: 2px solid var(--rm-linea); border-radius: 12px; background: var(--rm-fondo); }
	.rm-pasos li::before { content: counter(p); display: grid; place-items: center; flex: none; width: 26px; height: 26px; border-radius: 50%; border: 2px solid currentColor; font-weight: 700; line-height: 1; }
	.rm-pasos li[aria-current] { border-color: #175cd3; } .rm-pasos li[aria-current]::before { background: #175cd3; border-color: #175cd3; color: #fff; }
	.rm-pasos li.rm-hecho::before { content: "\2713"; background: var(--rm-listo); border-color: var(--rm-listo); color: #fff; }
	/* Tarjetas que filtran */
	.rm-tarjetas { display: grid; grid-template-columns: repeat(auto-fit, minmax(230px, 1fr)); gap: 8px; margin-bottom: 10px; }
	.rm-tarjeta { --c: var(--rm-gris); display: grid; min-height: 48px; grid-template-columns: minmax(0, 1fr) auto; align-items: center; gap: 0 10px; min-width: 0; padding: 4px 12px 6px; border: 2px solid var(--rm-linea); border-left: 7px solid var(--c); border-radius: 12px; background: var(--rm-fondo); color: var(--dl-texto, #172b3a); text-align: left; font: inherit; cursor: pointer; }
	.rm-tarjeta:hover { color: inherit; text-decoration: none; border-color: var(--c); }
	.rm-tarjeta[aria-pressed=true] { border-color: var(--c); box-shadow: 0 0 0 2px var(--c); }
	.rm-tarjeta b { font-size: 1.625rem; line-height: 1.15; grid-row: 1 / span 2; grid-column: 2; font-variant-numeric: tabular-nums; }
	.rm-tarjeta span { display: block; font-weight: 600; } .rm-tarjeta small { grid-column: 1; font-size: 1rem; }
	.rm-c-LISTO, .rm-c-CANDIDATO { --c: var(--rm-listo) !important; } .rm-c-ESPECIAL { --c: var(--rm-especial) !important; } .rm-c-APLAZADO { --c: var(--rm-aplazado) !important; } .rm-c-REVISAR { --c: var(--rm-revisar) !important; } .rm-c-ATENCION { --c: var(--rm-atencion) !important; }
	.rm-c-RENOVADO { --c: var(--rm-renovado) !important; } .rm-c-VIGENTE, .rm-c-PROCESADO { --c: var(--rm-gris) !important; }
	.rm-cuenta { display: flex; flex-wrap: wrap; gap: 8px 16px; align-items: center; justify-content: space-between; margin-bottom: 8px; } .rm-cuenta p { margin: 0; }
	#rmFechaCaja label { margin: 0; font-weight: 400; } .rm-fija { white-space: nowrap; } #rmFecha { width: 10.5rem; }
	/* Búsqueda y filtros */
	.rm-filtros { display: grid; grid-template-columns: minmax(180px, 1fr) repeat(3, minmax(150px, max-content)) auto; gap: 10px; align-items: end; margin-bottom: 12px; }
	.rm label, .rm legend { font-weight: 600; margin-bottom: 2px; font-size: 1.0625rem !important; } .rm .h4 { font-size: 1.25rem !important; } .rm .h5 { font-size: 1.125rem !important; font-weight: 700; }
	.rm .form-control { min-height: 48px; font-size: 1.0625rem; }
	.rm-mas { display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: 10px; margin-bottom: 12px; }
	.rm-mas.rm-ancho { grid-template-columns: repeat(auto-fit, minmax(min(100%, 15.5rem), 1fr)); }
	.rm .rm-boton { display: inline-flex; align-items: center; justify-content: center; gap: 8px; min-height: 48px; padding: 8px 18px; border-radius: 10px; font-size: 1.0625rem; font-weight: 700; white-space: normal; }
	.rm .rm-suave { border: 2px solid var(--rm-linea); background: var(--rm-fondo); color: var(--dl-texto, #172b3a); } .rm .rm-suave:hover { border-color: #175cd3; }
	/* Tabla */
	.rm-tabla { width: 100%; border-collapse: separate; border-spacing: 0; border: 1px solid var(--rm-linea); border-radius: 12px; background: var(--rm-fondo); }
	.rm-tabla th { position: sticky; top: var(--rm-tope, 0); z-index: 5; padding: 12px 6px; background: var(--dl-superficie-2, #e9eef4); border-bottom: 2px solid var(--rm-linea); font-weight: 700; white-space: nowrap; }
	.rm-tabla td { padding: 8px 6px; border-bottom: 1px solid var(--rm-linea); vertical-align: middle; overflow-wrap: break-word; } /* ni un número ni una palabra se parten por la mitad */
	.rm-tabla td[data-t=Contrato], .rm-tabla td[data-t=Acta] { white-space: nowrap; }
	.rm-otros { margin-top: 16px; } .rm-otros summary { min-height: 44px; padding: 10px 0; font-weight: 700; cursor: pointer; }
	.rm-tabla tr.rm-marcada > td { background: rgba(23, 92, 211, .1); }
	.rm-num { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
	.rm-tabla input[type=checkbox], .rm-caja { width: 24px; height: 24px; }
	.rm-numero { padding: 6px 2px; border: 0; background: none; color: inherit; font: inherit; font-weight: 700; text-decoration: underline; text-underline-offset: 3px; cursor: pointer; min-height: 44px; }
	.rm-estado { --c: var(--rm-gris); display: inline-flex; align-items: center; gap: 8px; padding: 4px 12px; border-radius: 999px; background: var(--c); color: #fff; font-weight: 700; font-size: 1rem; }
	.rm-estado { white-space: nowrap; } .rm-ojo { display: block; margin-top: 4px; font-weight: 700; color: var(--rm-aplazado); }
	.rm .btn, .rm-ventana .btn { margin-left: 0 !important; margin-right: 0 !important; } .rm-pasos { font-size: 1rem; } .rm .rm-barra > .rm-boton { padding: 8px 14px !important; font-size: 1rem !important; } .rm-tabla .rm-boton { min-height: 44px; padding: 6px 12px; font-size: 1rem; white-space: nowrap; } .rm-tabla .rm-acciones { gap: 6px; }
	.rm-tabla small, .rm small { font-size: 1rem; }
	.rm-detalle > td { padding: 0 14px 16px; background: var(--dl-superficie-2, #f3f6fa); }
	.rm-porque { margin: 14px 0; padding: 12px 16px; border-left: 6px solid var(--c, var(--rm-gris)); border-radius: 8px; background: var(--rm-fondo); }
	.rm-datos { display: grid; grid-template-columns: repeat(auto-fill, minmax(150px, 1fr)); gap: 8px 22px; margin: 0; } .rm-datos dt { font-weight: 400; } .rm-datos dd { margin: 0; font-weight: 700; }
	.rm-acciones { display: flex; flex-wrap: wrap; gap: 8px; }
	/* Barra de siempre a la vista */
	.rm-barra { position: sticky; bottom: 0; z-index: 30; display: flex; flex-wrap: wrap; gap: 8px 12px; align-items: center; margin-top: 14px; padding: 10px 14px; border: 1px solid var(--rm-linea); border-radius: 14px; background: var(--rm-fondo); box-shadow: 0 -6px 24px rgba(10, 30, 60, .16); }
	.rm-avance { display: block; width: 100%; height: 14px; accent-color: #157347; } .rm-precio { min-width: 130px; } .rm-junta { display: flex; align-items: center; gap: 8px; margin: 0; }
	.rm-lado .rm-cuerpo { scrollbar-gutter: stable; }
	.rm-barra > p { flex: 1 1 180px; margin: 0; }
	/* Ventanas */
	.rm-ventana { width: min(980px, calc(100vw - 24px)); max-height: calc(100vh - 24px); padding: 0; border: 0; border-radius: 16px; background: var(--rm-fondo, #fff); color: var(--dl-texto, #172b3a); box-shadow: 0 24px 80px rgba(0, 0, 0, .4); font-size: 1.0625rem; }
	.rm-ventana::backdrop { background: rgba(8, 20, 38, .55); }
	.rm-lado { width: min(1040px, 100vw); height: 100vh; max-height: 100vh; margin: 0 0 0 auto; border-radius: 16px 0 0 16px; }
	.rm-ventana > form, .rm-ventana > div { display: flex; flex-direction: column; max-height: inherit; }
	.rm-ventana header { display: flex; justify-content: space-between; align-items: center; gap: 12px; padding: 14px 20px; border-bottom: 1px solid var(--rm-linea, #c5d0dc); }
	.rm-ventana h2 { margin: 0; font-size: 1.375rem; }
	.rm-cuerpo { flex: 1 1 auto; min-height: 0; overflow: auto; padding: 16px 20px; }
	.rm-ventana footer { display: flex; flex-wrap: wrap; justify-content: flex-end; gap: 10px; padding: 12px 20px; border-top: 1px solid var(--rm-linea, #c5d0dc); }
	.rm-motivos { display: grid; grid-template-columns: repeat(auto-fill, minmax(215px, 1fr)); gap: 6px 8px; margin: 0; padding: 0; border: 0; }
	.rm-motivos label { display: flex; align-items: center; gap: 8px; min-height: 46px; margin: 0; padding: 4px 10px; line-height: 1.2; font-size: 1rem; border: 2px solid var(--rm-linea); border-radius: 10px; cursor: pointer; }
	.rm-motivos label:has(:checked) { border-color: #175cd3; background: rgba(23, 92, 211, .1); } .rm-motivos input { flex: none; width: 20px; height: 20px; }
	.rm-observa { margin: 14px 0; padding: 12px 16px; border-left: 6px solid var(--rm-aplazado); border-radius: 8px; background: rgba(181, 71, 8, .08); }
	.rm-tres { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 12px; margin-bottom: 18px; }
	.rm-tres section { padding: 14px 16px; border: 1px solid var(--rm-linea); border-top: 6px solid var(--rm-gris); border-radius: 12px; } .rm-tres section:nth-child(2) { border-top-color: var(--rm-renovado); } .rm-tres section:nth-child(3) { border-top-color: var(--c, var(--rm-gris)); }
	.rm-tres h3 { margin: 0 0 10px; font-size: 1.125rem; font-weight: 700; } .rm-tres dl { margin: 0; } .rm-tres dt { font-weight: 400; } .rm-tres dd { margin: 0 0 8px; font-weight: 700; } .rm-cambio { text-decoration: underline; text-decoration-thickness: 3px; text-underline-offset: 3px; text-decoration-color: var(--rm-aplazado); }
	.rm-linea { margin: 0; padding: 0 0 0 22px; list-style: none; border-left: 3px solid var(--rm-linea); } .rm-linea li { position: relative; padding-bottom: 14px; }
	.rm-linea li::before { content: ""; position: absolute; left: -31px; top: 5px; width: 15px; height: 15px; border-radius: 50%; background: var(--rm-gris); } .rm-linea .rm-l-pago::before { background: var(--rm-renovado); } .rm-linea .rm-l-aplazado::before { background: var(--rm-aplazado); }
	.rm-fotos { display: flex; flex-wrap: wrap; gap: 10px; } .rm-fotos img { width: 170px; height: 128px; object-fit: cover; border-radius: 10px; border: 1px solid var(--rm-linea); }
	/* Gráficas: barra + número, legible sin color e impresa igual */
	.rm-graficas { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 460px), 1fr)); gap: 16px; } .rm-grafica { padding: 14px 16px; border: 1px solid var(--rm-linea); border-radius: 12px; background: var(--rm-fondo); } .rm-grafica h2 { font-size: 1.1875rem; margin: 0; }
	.rm-grafica table { width: 100%; } .rm-grafica th, .rm-grafica td { padding: 6px 6px 6px 0; } .rm-grafica td:last-child, .rm-grafica thead th:last-child { padding-left: 8px; } .rm-grafica tbody th { font-weight: 600; } .rm-grafica svg { display: block; width: 100%; min-width: 40px; height: 18px; } .rm-grafica rect { fill: #2a78d6; } [data-tema="oscuro"] .rm-grafica rect { fill: #3987e5; } .rm-grafica tfoot { border-top: 2px solid var(--rm-linea); font-weight: 700; }
	.rm-bloque { margin-bottom: 18px; padding: 14px 18px; border: 1px solid var(--rm-linea); border-radius: 12px; background: var(--rm-fondo); } .rm-bloque > h2 { font-size: 1.25rem; margin: 0 0 8px; }
	.rm-error { padding: 12px 16px; border-left: 6px solid var(--rm-revisar); border-radius: 8px; background: rgba(180, 35, 24, .08); }
	.rm-aviso { display: flex; flex-wrap: wrap; gap: 8px 20px; align-items: center; justify-content: space-between; margin-bottom: 10px; padding: 8px 14px; border: 2px solid #175cd3; border-radius: 12px; background: rgba(23, 92, 211, .08); } .rm-aviso p { flex: 1 1 380px; margin: 0; }
	.rm-lista { width: 100%; } .rm-lista th, .rm-lista td { padding: 8px 6px; border-bottom: 1px solid var(--rm-linea); vertical-align: top; }
	.rm :focus-visible, .rm-ventana :focus-visible { outline: 3px solid #175cd3; outline-offset: 2px; }
	@media (min-width: 1100px) { #rmFechaCaja { display: flex; align-items: center; gap: 10px; } .rm-cabeza { padding: 4px 16px; } .rm-cabeza .form-control { min-height: 44px; } .rm-cabeza { flex-wrap: nowrap; } .rm-cabeza dl { flex: 1 1 0; } .rm-cuenta { flex-wrap: nowrap; } .rm-cuenta .rm-acciones { flex: none; } .rm-titulo { margin-bottom: 6px; } .rm-titulo > div { line-height: 1.25; } .rm-filtros { margin-bottom: 8px; } }
	@media (max-width: 1099.98px) {
		.rm-tarjetas { grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); } .rm-filtros { grid-template-columns: repeat(2, minmax(0, 1fr)); } .rm-filtros > :first-child { grid-column: 1 / -1; }
	}
	/* Por debajo de 1280 px (o con la pantalla ampliada) las tablas pasan a fichas: así nada queda por fuera */
	@media (max-width: 1279.98px) {
		.rm-tabla, .rm-tabla tbody, .rm-tabla tr, .rm-tabla td { display: block; width: 100%; } .rm-tabla { border: 0; background: none; } .rm-tabla thead { position: absolute; width: 1px; height: 1px; overflow: hidden; clip-path: inset(50%); }
		.rm-tabla tr { margin-bottom: 10px; padding: 8px 14px; border: 1px solid var(--rm-linea); border-radius: 12px; background: var(--rm-fondo); } .rm-tabla td { padding: 4px 0; border: 0; text-align: left; white-space: normal; }
		.rm-tabla td[data-t] { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 2px 14px; align-items: center; } .rm-tabla td[data-t]::before { content: attr(data-t); }
		.rm-tabla tr.rm-detalle { margin-top: -12px; } .rm-detalle > td { background: none; }
	}
	@media (max-width: 767.98px) {
		.rm-tres { grid-template-columns: 1fr; } .rm-lado { border-radius: 0; } .rm-barra { padding: 8px; } .rm-barra > p { flex-basis: 100%; } .rm-barra .rm-boton { flex: 1 1 auto; padding: 8px 10px; } .rm-pasos { flex-basis: 100%; } .rm-pasos li { flex: 1 1 auto; } .rm-pasos li:not([aria-current]) strong { position: absolute; width: 1px; height: 1px; overflow: hidden; clip-path: inset(50%); } .rm-pasos li:not([aria-current]) { flex: 0 0 auto; }
		.wc-nueva .rm-barra { bottom: 82px; } .rm-ventana footer .rm-boton { flex: 1 1 auto; } .rm-tarjetas { grid-template-columns: repeat(2, minmax(0, 1fr)); } .rm-tarjeta b { font-size: 1.375rem; grid-row: 1; } .rm-tarjeta small { grid-column: 1 / -1; }
		.rm .rm-barra > .rm-boton { flex: 1 1 0; padding: 6px 8px !important; } .rm-tarjeta { padding: 4px 8px; } .rm-tarjeta span { font-size: 1rem; }
	}
	/* En celulares angostos queda el número; la barra no cabe */
	@media (max-width: 480px) { .rm-grafica { padding: 10px; } .rm-grafica table { font-size: 1rem; } .rm-grafica th, .rm-grafica td { padding: 6px 4px 6px 0; letter-spacing: normal; } .rm-grafica thead { display: none; } .rm-grafica tr { display: flex; flex-wrap: wrap; justify-content: space-between; border-bottom: 1px solid var(--rm-linea); } .rm-grafica :is(td, th):first-child { flex: 1 0 100%; padding-bottom: 0; } .rm-grafica :is(td, th):has(svg), .rm-grafica :is(td, th):not(:first-child):empty { display: none; } .rm-grafica td[data-t]::before { content: attr(data-t) ": "; } }
	/* Pantalla baja o muy aumentada: la barra no tapa la lista */
	@media (max-height: 520px) { .rm-barra { position: static; } }
	@media (max-width: 400px) { html[data-wc-letra="extragrande"] .rm-tarjetas { grid-template-columns: 1fr; } html[data-wc-letra="extragrande"] .rm-tabla td { overflow-wrap: anywhere; } html[data-wc-letra="extragrande"] .rm-estado { white-space: normal; } }
	@media (max-width: 767.98px) and (max-height: 640px) { html:not([data-wc-letra="normal"]) .rm .rm-barra { position: static; } }
	/* Con letra extragrande las tablas pasan a fichas también en el computador del mostrador (WCD-UX-033) */
	@media (min-width: 1280px) and (max-width: 1599.98px) {
		html[data-wc-letra="extragrande"] .rm-graficas { grid-template-columns: 1fr; }
		html[data-wc-letra="extragrande"] :is(.rm-tabla, .rm-tabla tbody, .rm-tabla tr, .rm-tabla td) { display: block; width: 100%; }
		html[data-wc-letra="extragrande"] .rm-tabla { border: 0; background: none; } html[data-wc-letra="extragrande"] .rm-tabla thead { position: absolute; width: 1px; height: 1px; overflow: hidden; clip-path: inset(50%); }
		html[data-wc-letra="extragrande"] .rm-tabla tr { margin-bottom: 10px; padding: 8px 14px; border: 1px solid var(--rm-linea); border-radius: 12px; background: var(--rm-fondo); } html[data-wc-letra="extragrande"] .rm-tabla td { padding: 4px 0; border: 0; text-align: left; white-space: normal; }
		html[data-wc-letra="extragrande"] .rm-tabla td[data-t] { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 2px 14px; align-items: center; } html[data-wc-letra="extragrande"] .rm-tabla td[data-t]::before { content: attr(data-t); }
		html[data-wc-letra="extragrande"] .rm-tabla tr.rm-detalle { margin-top: -12px; } html[data-wc-letra="extragrande"] .rm-detalle > td { background: none; }
	}
	@media print { .rm-barra, .rm-filtros, .rm-acciones { display: none !important; } }
</style>
