{{-- WCD-UX-036 · Orden y aire en todas las pantallas del diseño nuevo (se incluye de último, después de uniforme).
     Informes: membrete centrado, como en el papel. Tablas: botones a la izquierda y buscador a la derecha en un solo renglón,
     separados de la tabla. Formularios: la etiqueta va junto a su campo y las filas se separan parejo. Solo mueve y
     espacia lo que ya hay: no cambia datos, nombres de campos ni lo que hace cada botón. --}}
<style nonce="{{ csp_nonce() }}">
/* ---------- 1. Membrete de los informes ---------- */
body.wc-nueva .card-header.wc-membrete { display: flex !important; flex-direction: column; align-items: center; gap: 0; padding: 28px 24px 22px !important; text-align: center; background: var(--dl-superficie-solida); border-bottom: 1px solid var(--dl-borde); }
body.wc-nueva .card-header.wc-membrete::before, body.wc-nueva .card-header.wc-membrete::after { content: none !important; display: none !important; }
body.wc-nueva .card-header.wc-membrete > p { width: 100%; margin: 0; text-align: center !important; }
body.wc-nueva .card-header.wc-membrete > p:not(:has(*)):empty { display: none; }
body.wc-nueva .wc-membrete .wc-m-dueno { display: block; color: var(--dl-texto-suave); font-size: 1rem; font-weight: 600; }
body.wc-nueva .wc-membrete .wc-m-nombre { display: block; margin: 2px 0 6px; color: var(--dl-titulo); font-size: 1.55rem; font-weight: 750; line-height: 1.2; letter-spacing: -.02em; text-wrap: balance; }
body.wc-nueva .wc-membrete .wc-m-datos { display: flex; flex-wrap: wrap; justify-content: center; gap: 2px 26px; color: var(--dl-texto-suave); font-size: .98rem; }
body.wc-nueva .wc-membrete .wc-m-datos b { font-weight: 500; }
body.wc-nueva .wc-membrete .wc-m-lista { display: flex; flex-wrap: wrap; justify-content: center; gap: 8px; margin: 10px auto 0; max-width: 70rem; }
body.wc-nueva .wc-membrete .wc-m-lista b { padding: 5px 12px; border: 1px solid var(--dl-borde); border-radius: 999px; color: var(--dl-texto); font-size: .9rem; font-weight: 500; line-height: 1.3; }
body.wc-nueva .wc-membrete > p.wc-m-titulo { margin-top: 16px; padding-top: 16px; border-top: 1px solid var(--dl-borde); color: var(--dl-texto); font-size: 1.2rem; font-weight: 700; line-height: 1.3; }
body.wc-nueva .wc-membrete > p.wc-m-pie { margin-top: 6px; color: var(--dl-texto-suave); font-size: 1rem; }
body.wc-nueva .wc-membrete > p.wc-m-pie > span { display: inline-flex; flex-wrap: wrap; justify-content: center; gap: 2px .4em; }
body.wc-nueva .wc-membrete > p.wc-m-pie > span:has(> span) { column-gap: 26px; }
body.wc-nueva .wc-membrete > p.wc-m-pie b { color: var(--dl-texto); }
body.wc-nueva .wc-membrete br { display: none; }

/* ---------- 2. Barra y pie de las tablas ---------- */
body.wc-nueva .wc-tabla-barra, body.wc-nueva .wc-tabla-pie { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 12px 20px; }
body.wc-nueva .wc-tabla-barra { margin: 0 0 18px; } body.wc-nueva .wc-tabla-pie { margin: 16px 0 0; }
body.wc-nueva .wc-tabla-izq { flex: 0 1 auto; display: flex; flex-wrap: wrap; align-items: center; gap: 10px 16px; min-width: 0; }
body.wc-nueva .wc-tabla-izq:empty { display: none; }
body.wc-nueva .wc-tabla-barra .dt-buttons.btn-group { display: flex; flex-wrap: wrap; gap: 10px; width: auto; margin: 0; }
body.wc-nueva .wc-tabla-barra .dt-buttons.btn-group > .btn { display: inline-flex; align-items: center; justify-content: center; gap: 8px; min-height: 44px; margin: 0 !important; padding: 0 16px; border: 1px solid var(--dl-borde-campo, var(--dl-borde)) !important; border-radius: 12px !important; background: var(--dl-superficie-solida) !important; color: var(--dl-texto) !important; font-size: .95rem; font-weight: 600; box-shadow: none; transform: none; }
body.wc-nueva .wc-tabla-barra .dt-buttons.btn-group > .btn:is(:hover, :focus-visible) { border-color: var(--dl-primary) !important; background: color-mix(in srgb, var(--dl-primary) 8%, var(--dl-superficie-solida)) !important; }
body.wc-nueva .wc-tabla-barra .dt-buttons.btn-group > .btn :is(i, em) { font-size: 1.05em; }
body.wc-nueva .wc-tabla-barra .btn.buttons-excel :is(i, em) { color: var(--dl-tx-success, #1b7a43); } body.wc-nueva .wc-tabla-barra .btn.buttons-pdf :is(i, em) { color: var(--dl-tx-danger, #b42318); } body.wc-nueva .wc-tabla-barra .btn.buttons-print :is(i, em) { color: var(--dl-tx-info, #175cd3); }
body.wc-nueva .wc-tabla-barra .dataTables_filter { flex: 1 1 15rem; max-width: 24rem; margin: 0 0 0 auto; text-align: right; }
body.wc-nueva .wc-tabla-barra .dataTables_filter label { display: flex; align-items: center; justify-content: flex-end; gap: 10px; width: 100%; margin: 0; color: var(--dl-texto-suave); font-size: 0; }
body.wc-nueva .wc-tabla-barra .dataTables_filter input { flex: 1 1 auto; width: auto !important; min-width: 0; min-height: 44px; margin: 0 !important; font-size: 1rem; }
body.wc-nueva .wc-tabla-barra .dataTables_length { margin: 0; } body.wc-nueva .wc-tabla-barra .dataTables_length label { display: flex; align-items: center; gap: 8px; margin: 0; white-space: nowrap; }
body.wc-nueva .wc-tabla-pie .dataTables_info { margin: 0; padding: 0 !important; color: var(--dl-texto-suave); font-size: .95rem; }
body.wc-nueva .wc-tabla-pie .dataTables_paginate { margin: 0 0 0 auto; padding: 0; } body.wc-nueva .wc-tabla-pie .dataTables_paginate .pagination { flex-wrap: wrap; justify-content: flex-end; margin: 0; }
body.wc-nueva .wc-deslice { margin: 0 0 10px; }
body.wc-nueva .dataTables_wrapper table.dataTable { margin-top: 0 !important; margin-bottom: 0 !important; }
@media (max-width: 767.98px) {
	body.wc-nueva .card-header.wc-membrete { padding: 20px 16px 18px !important; } body.wc-nueva .wc-membrete .wc-m-nombre { font-size: 1.25rem; }
	body.wc-nueva .wc-tabla-izq, body.wc-nueva .wc-tabla-barra .dt-buttons.btn-group, body.wc-nueva .wc-tabla-barra .dataTables_filter { flex: 1 1 100%; width: 100%; max-width: none; }
	body.wc-nueva .wc-tabla-barra .dt-buttons.btn-group { display: grid; grid-template-columns: repeat(auto-fit, minmax(8.5rem, 1fr)); }
	body.wc-nueva .wc-tabla-barra .dataTables_filter label { flex-direction: column; align-items: stretch; gap: 6px; text-align: left; }
	body.wc-nueva .wc-tabla-pie { justify-content: center; text-align: center; } body.wc-nueva .wc-tabla-pie .dataTables_paginate { margin: 0 auto; } body.wc-nueva .wc-tabla-pie .dataTables_paginate .pagination { justify-content: center; }
}

/* ---------- Tablas de los informes: totales, grupos por fecha, sin datos y pie (WCD-UX-037) ---------- */
body.wc-nueva .wc-informe caption { display: none !important; }
body.wc-nueva .wc-informe :is(thead th, td.wc-cifra) { white-space: nowrap !important; }
body.wc-nueva .wc-informe td.wc-corto { white-space: nowrap; }
body.wc-nueva .wc-informe :is(th, td).wc-cifra { text-align: right !important; font-variant-numeric: tabular-nums; }
body.wc-nueva .wc-informe :is(th, td):not(.wc-cifra) { text-align: left !important; }
body.wc-nueva .wc-informe td.wc-largo { min-width: 13rem; }
body.wc-nueva .wc-informe tbody tr.wc-resumen > td { background: color-mix(in srgb, var(--dl-primary) 6%, var(--dl-superficie-solida)) !important; border-left-color: transparent !important; border-right-color: transparent !important; font-weight: 700; white-space: nowrap; }
body.wc-nueva .wc-informe tbody tr:not(.wc-resumen) + tr.wc-resumen > td { border-top: 2px solid var(--dl-borde-campo, var(--dl-borde)) !important; }
body.wc-nueva .wc-informe tbody tr.wc-grupo > td { background: color-mix(in srgb, var(--dl-primary) 3%, var(--dl-superficie-solida)) !important; border-left-color: transparent !important; border-right-color: transparent !important; color: var(--dl-titulo); font-weight: 700; }
body.wc-nueva .wc-informe tbody tr.wc-oculta { display: none; }
body.wc-nueva .wc-vacio { padding: 34px 20px; border: 1px solid var(--dl-borde); border-top: 0; border-radius: 0 0 12px 12px; color: var(--dl-texto-suave); text-align: center; }
body.wc-nueva .wc-vacio strong { display: block; margin-bottom: 4px; color: var(--dl-texto); font-size: 1.1rem; }
body.wc-nueva .wc-una-pagina .dataTables_paginate { display: none; }

/* ---------- 3. Formularios: etiqueta junto a su campo y filas parejas ---------- */
body.wc-nueva .content-wrapper .dl-campos.dl-campos { row-gap: 6px; margin-bottom: 20px !important; }
body.wc-nueva .content-wrapper .dl-campos.dl-campos > label.col-form-label { margin: 0 !important; }
body.wc-nueva .content-wrapper .dl-campos .input-group { margin-bottom: 0 !important; }
body.wc-nueva .content-wrapper .card-body > .dl-campos:last-child, body.wc-nueva .content-wrapper [class*="col-"] > .dl-campos:last-child { margin-bottom: 0 !important; }
/* Una casilla sola va al lado de su nombre, no debajo */
body.wc-nueva .content-wrapper .dl-campos:has(> [class*="col"] > .c-checkbox:only-child):not(:has(> label ~ label)) { display: flex !important; align-items: center; gap: 12px; min-height: 44px; }
body.wc-nueva .content-wrapper .dl-campos:has(> [class*="col"] > .c-checkbox:only-child):not(:has(> label ~ label)) > div[class*="col"] { order: -1; flex: none; width: auto; align-self: center; }
body.wc-nueva .content-wrapper .dl-campos:has(> [class*="col"] > .c-checkbox:only-child):not(:has(> label ~ label)) > label { align-self: center; }
body.wc-nueva .content-wrapper div:is(.c-checkbox, .c-radio):only-child:not(:has(label > :nth-child(3))) { min-height: 0; margin: 0; padding: 0; line-height: 1; } body.wc-nueva .content-wrapper div:is(.c-checkbox, .c-radio):only-child > label:only-child:not(:has(> :nth-child(3))) { display: block; min-height: 0; margin: 0; padding: 0; line-height: 1; } body.wc-nueva .content-wrapper div:is(.c-checkbox, .c-radio):only-child > label > span:last-child { margin: 0; }
/* Opciones de una sola respuesta: fichas del mismo tamaño que se tocan enteras */
body.wc-nueva .content-wrapper div:has(> .c-radio ~ .c-radio) { display: grid; grid-template-columns: repeat(auto-fill, minmax(14.5rem, 1fr)); gap: 10px; }
body.wc-nueva .content-wrapper div:has(> .c-radio ~ .c-radio) > .c-radio { min-width: 0; margin: 0; padding: 0; }
body.wc-nueva .content-wrapper div:has(> .c-radio ~ .c-radio) > .c-radio > label { display: flex; align-items: center; gap: 8px; width: 100%; min-height: 48px; margin: 0; padding: 6px 14px; border: 1px solid var(--dl-borde-campo, var(--dl-borde)); border-radius: 12px; background: var(--dl-superficie-solida); color: var(--dl-texto); font-weight: 600; line-height: 1.25; cursor: pointer; }
body.wc-nueva .content-wrapper div:has(> .c-radio ~ .c-radio) > .c-radio > label > span { flex: none; margin: 0 2px 0 0; }
body.wc-nueva .content-wrapper div:has(> .c-radio ~ .c-radio) > .c-radio > label:has(input:checked) { border-color: var(--dl-primary); box-shadow: inset 0 0 0 1px var(--dl-primary); background: color-mix(in srgb, var(--dl-primary) 7%, var(--dl-superficie-solida)); }
body.wc-nueva .content-wrapper fieldset > .row:has(> legend) { row-gap: 8px; margin: 0; } body.wc-nueva .content-wrapper fieldset > .row > legend { flex: 0 0 100%; max-width: 100%; margin: 0; padding: 0; text-align: left !important; font-size: var(--dl-etiqueta-fuente, .875rem); }
body.wc-nueva .content-wrapper fieldset > .row > div:has(> label.c-radio) { flex: 0 1 14.5rem; max-width: none; padding: 0 10px 0 0; } body.wc-nueva .content-wrapper fieldset > .row > div:has(> .c-radio ~ .c-radio) { flex: 0 0 100%; max-width: 100%; padding: 0; }
body.wc-nueva .content-wrapper fieldset label.c-radio { display: flex; align-items: center; gap: 8px; width: 100%; min-height: 48px; margin: 0; padding: 6px 14px; border: 1px solid var(--dl-borde-campo, var(--dl-borde)); border-radius: 12px; background: var(--dl-superficie-solida); color: var(--dl-texto); font-weight: 600; cursor: pointer; } body.wc-nueva .content-wrapper fieldset label.c-radio > span { flex: none; margin: 0 2px 0 0; }
body.wc-nueva .content-wrapper fieldset label.c-radio:has(input:checked) { border-color: var(--dl-primary); box-shadow: inset 0 0 0 1px var(--dl-primary); background: color-mix(in srgb, var(--dl-primary) 7%, var(--dl-superficie-solida)); }
/* Filas que no se podían repartir solas (número impar de campos o un botón al lado): cada etiqueta con su campo */
body.wc-nueva .content-wrapper .wc-linea { display: flex; flex-flow: row wrap; align-items: flex-end; gap: 18px 20px; margin: 0 0 20px !important; }
body.wc-nueva .wc-linea > .wc-par { flex: 0 1 calc(50% - 10px); min-width: 15rem; } body.wc-nueva .wc-linea > .wc-par > * { display: block; width: 100%; max-width: 100%; flex: none; margin: 0; padding: 0; text-align: left !important; }
body.wc-nueva .wc-linea > .wc-par > .col-form-label { justify-content: flex-start; margin-bottom: 6px !important; color: var(--dl-texto) !important; font-size: var(--dl-etiqueta-fuente, .875rem) !important; font-weight: 700; line-height: 1.3; }
body.wc-nueva .wc-linea .input-group { width: 100%; flex-wrap: nowrap; margin: 0 !important; } body.wc-nueva .wc-linea .input-group > :is(.form-control, .col-10) { flex: 1 1 0; width: 1%; min-width: 0; max-width: none; } body.wc-nueva .wc-linea > .btn { margin: 0 !important; }
@media (max-width: 767.98px) { body.wc-nueva .wc-linea > .wc-par { flex: 1 1 100%; min-width: 0; } }
/* Recuadros interiores a todo el ancho de su ficha */
body.wc-nueva .content-wrapper .card .row.justify-content-center > .col-lg-10.col-md-10:only-child { flex: 0 0 100%; max-width: 100%; }
body.wc-nueva .content-wrapper .card > form > .row.justify-content-center > .col-lg-10.col-md-10:only-child { padding-left: 34px; padding-right: 34px; }

/* ---------- 4. Filtros de inventario y de vencidos ---------- */
body.wc-nueva #inventarioVigente { display: grid; grid-template-columns: minmax(0, 1fr); gap: 22px 28px; }
body.wc-nueva #inventarioVigente > .form-group { margin: 0 !important; }
body.wc-nueva #inventarioVigente > .form-group.row:not(.dl-campos), body.wc-nueva #comprasVencidas > .form-row { display: flex; flex-wrap: wrap; align-items: center; gap: 6px 12px; margin: 0; }
body.wc-nueva #inventarioVigente > .form-group.row:not(.dl-campos) > label.col-form-label, body.wc-nueva #comprasVencidas > .form-row > label.col-form-label { flex: 0 0 100%; max-width: 100%; margin: 0; padding: 0; text-align: left !important; }
body.wc-nueva #inventarioVigente > .form-group.row:not(.dl-campos) > [class*="col"]:not(label) { flex: 1 1 0; width: auto; max-width: 100%; min-width: 0; padding: 0; }
body.wc-nueva #inventarioVigente > .form-group.row:not(.dl-campos) > [class*="col"]:has(> .c-checkbox) { flex: none; }
body.wc-nueva #inventarioVigente > .form-group.row > .row { flex: 1 1 100%; flex-wrap: nowrap; gap: 12px; margin: 0; } body.wc-nueva #inventarioVigente > .form-group.row > .row > .col { padding: 0; min-width: 0; }
body.wc-nueva #inventarioVigente > .form-group.row > .col:has(> small) { flex: 0 0 100%; } body.wc-nueva #inventarioVigente small.text-warning { color: var(--dl-texto-suave) !important; font-size: .88rem; line-height: 1.35; display: block; }
body.wc-nueva #inventarioVigente .input-group { margin-bottom: 0 !important; }
body.wc-nueva #inventarioVigente > .form-group.row > .row:has(> label) { display: grid; grid-template-columns: auto minmax(5rem, auto) minmax(0, 1fr); align-items: center; gap: 12px; }
body.wc-nueva #inventarioVigente > .form-group.row > .row:has(> label) > * { width: auto; max-width: none; margin: 0; padding: 0; text-align: left !important; }
body.wc-nueva #inventarioVigente > .form-group.row > .row > label:nth-of-type(1) { grid-area: 1 / 2; } body.wc-nueva #inventarioVigente > .form-group.row > .row > label:nth-of-type(1) + div { grid-area: 1 / 1; } body.wc-nueva #inventarioVigente > .form-group.row > .row > label:nth-of-type(1) + div + div { grid-area: 1 / 3; }
body.wc-nueva #inventarioVigente > .form-group.row > .row > label:nth-of-type(2) { grid-area: 2 / 2; } body.wc-nueva #inventarioVigente > .form-group.row > .row > label:nth-of-type(2) + div { grid-area: 2 / 1; } body.wc-nueva #inventarioVigente > .form-group.row > .row > label:nth-of-type(2) + div + div { grid-area: 2 / 3; }
@media (min-width: 768px) { body.wc-nueva .content-wrapper #opcionInventario { grid-template-columns: repeat(auto-fit, minmax(max(11.5rem, 30%), 1fr)); } }
body.wc-nueva #opcionInventario, body.wc-nueva #gruposVencidos { flex: 1 1 100%; max-width: 100%; padding: 0; }
@media (min-width: 992px) {
	body.wc-nueva #inventarioVigente { grid-template-columns: repeat(6, minmax(0, 1fr)); align-items: start; }
	body.wc-nueva #inventarioVigente > * { grid-column: span 6; }
	body.wc-nueva #inventarioVigente > .form-group:has(> .row > .col), body.wc-nueva #inventarioVigente > .form-group:has(#Plazo) { grid-column: span 2; order: 1; }
	body.wc-nueva #inventarioVigente > .form-group:has(> [class*="col"] > .c-checkbox):not(:has(#Plazo)) { grid-column: span 2; order: 2; }
}

body.wc-nueva .table-responsive > .table:has(> tbody > tr > td:last-child > :is(.btn, button, .btn-group)) { background: var(--dl-superficie-solida); }

/* La ficha plegable mide su alto antes de que llegue la tabla y la dejaba cortada */
body.wc-nueva .card-wrapper.collapse.show { max-height: none !important; overflow: visible !important; }

/* La tabla del artículo aparece solo al buscarlo: mientras tanto no deja un hueco entre los campos. Nunca se oculta un bloque con botones o campos: al quitar el último artículo del contrato debe seguir «Agregar» */
body.wc-nueva .content-wrapper .card-body > .row.mb-4:has(> div > .table-responsive > table > tbody):not(:has(tbody tr)):not(:has(button, input:not([type=hidden]), select, textarea, a.btn)) { display: none; }
body.wc-nueva .content-wrapper :is(.content-heading, .content-heading > .text-justify, h1, h2, h3) { text-align: left !important; }
@media (max-width: 767.98px) {
	body.wc-nueva .wc-tabla-barra .dt-buttons.btn-group { grid-template-columns: repeat(2, minmax(0, 1fr)); }
	body.wc-nueva .wc-tabla-barra .dt-buttons.btn-group > .btn { white-space: normal !important; display: flex; align-items: center; justify-content: flex-start; gap: 8px; min-width: 0; padding: 8px 10px; letter-spacing: -.01em; line-height: 1.2; text-align: left; font-size: .92rem; }
	body.wc-nueva .content-wrapper .card .card > .card-body { padding-left: 12px !important; padding-right: 12px !important; }
	body.wc-nueva .content-wrapper .card .card :is(#datosRenovacion, #datosRetroventa) > tr { padding-left: 14px !important; padding-right: 14px !important; }
	body.wc-nueva .wc-tabla-barra .dt-buttons.btn-group > .btn > span:only-child { display: flex; align-items: center; gap: 8px; }
	body.wc-nueva #inventarioVigente > .form-group.row > .row:has(> label) { grid-template-columns: auto minmax(0, 1fr); }
	body.wc-nueva #inventarioVigente > .form-group.row > .row > label:nth-of-type(1) + div + div { grid-area: 2 / 1 / auto / span 2; } body.wc-nueva #inventarioVigente > .form-group.row > .row > label:nth-of-type(2) { grid-area: 3 / 2; } body.wc-nueva #inventarioVigente > .form-group.row > .row > label:nth-of-type(2) + div { grid-area: 3 / 1; } body.wc-nueva #inventarioVigente > .form-group.row > .row > label:nth-of-type(2) + div + div { grid-area: 4 / 1 / auto / span 2; }
}

/* Botón suelto al pie de Venta: el pago en varios medios se abre desde «Medio(s) de pago(s)» */
body.wc-nueva .wrapper > button[data-target="#modalMultiPago"] { display: none; }
/* Tarjetas de resumen: renglones completos en pantalla grande, sin una suelta al final */
@media (min-width: 1500px) {
	body.wc-nueva .wc-accesos:has(> :nth-child(10):last-child) { grid-template-columns: repeat(5, minmax(0, 1fr)); }
	body.wc-nueva .rm-tarjetas:has(> :nth-child(8):last-child) { grid-template-columns: repeat(8, minmax(0, 1fr)); }
}

/* ---------- 5. Encabezado de pantalla: título a la izquierda y sus botones en el mismo renglón ---------- */
@media (min-width: 992px) {
	body.wc-nueva .content-heading:has(> .ml-auto) { flex-wrap: nowrap; align-items: flex-end; gap: 20px; }
	body.wc-nueva .content-heading:has(> .ml-auto) > div:first-child { flex: 1 1 auto; min-width: 0; }
	body.wc-nueva .content-heading > .ml-auto { flex: 0 0 auto; flex-wrap: nowrap !important; justify-content: flex-end; gap: 10px; } body.wc-nueva .content-heading > .ml-auto > .btn { margin: 0 !important; white-space: nowrap; }
}
body.wc-nueva .content-heading :is(label, .custom-control-label) { font-size: 1rem; font-weight: 600; line-height: 1.4; letter-spacing: 0; color: var(--dl-texto); }

/* ---------- 6. Ajustes de pantallas puntuales ---------- */
body.wc-nueva .card-header:not(.wc-membrete) > :is(h2, h3, h4, h5, .card-title, strong) { text-align: left; }
body.wc-nueva .card-header.justify-content-between { justify-content: flex-start !important; gap: 8px; } body.wc-nueva .card-header.justify-content-between > :nth-child(2) { margin-right: auto; }
body.wc-nueva .content-wrapper .card > .card-body:not([class*="p-"]):not([class*="py-"]), body.wc-nueva .content-wrapper .card > form > .card-body:not([class*="p-"]) { padding: 20px; }
body.wc-nueva .content-wrapper .card > .card-header:not(.wc-membrete) { background-color: transparent !important; }
body.wc-nueva .rm-tabla :is(th, td):first-child { padding-left: 18px; } body.wc-nueva .rm-tabla :is(th, td):last-child { padding-right: 18px; }
body.wc-nueva #formFechaCierre { gap: 10px; } body.wc-nueva #formFechaCierre > * { margin: 0 !important; } body.wc-nueva #formFechaCierre #ccFecha { width: 12.5rem; flex: none; }
/* Existencias de otras compraventas */
body.wc-nueva .dl-ao-negocios { gap: 10px; } body.wc-nueva .dl-ao-negocio.dl-ao-negocio { display: flex; align-items: center; gap: 10px; line-height: 1.3; min-height: 56px; margin: 0; } body.wc-nueva .dl-ao-negocio input { flex: none; align-self: center; margin: 0; }
body.wc-nueva .dl-ao-filtros { align-items: end; } body.wc-nueva .content-wrapper .dl-ao-filtros > .dl-ao-campo { margin: 0 !important; padding: 0 !important; align-self: end; } body.wc-nueva .dl-ao-rango > legend { float: left; width: 100%; } body.wc-nueva .dl-ao-rango > .dl-ao-par { clear: both; } body.wc-nueva .dl-ao-acciones { flex-wrap: nowrap; gap: 10px; } body.wc-nueva .content-wrapper .dl-ao-acciones > .btn { margin: 0 !important; padding: 0 18px; } body.wc-nueva .dl-ao-campo label, body.wc-nueva .dl-ao-campo legend { margin-bottom: 6px; }
/* Decisión de remate de Retirar vencidos: título arriba y los botones en un renglón */
body.wc-nueva #remateDecision { border-radius: 16px; box-shadow: var(--dl-sombra-sm); } body.wc-nueva #remateDecision .card-body { padding: 16px 18px !important; } body.wc-nueva #remateDecision .d-flex { gap: 10px; }
body.wc-nueva #remateDecision .d-flex > * { margin: 0 !important; } body.wc-nueva #remateDecision .d-flex > strong + span { flex: 1 0 100%; color: var(--dl-texto-suave); } body.wc-nueva #remateDecision .btn { min-height: 44px; padding: 0 14px; font-size: .95rem; } body.wc-nueva #remateResumen { margin-top: 12px !important; font-size: .95rem; }
/* Movimientos de caja mayores: la misma ficha que ingresos y egresos */
body.wc-nueva .card.bg-gray-light { background-color: var(--dl-superficie-solida) !important; border-color: var(--dl-borde) !important; } body.wc-nueva .card.bg-gray-light > :is(.card-footer, .card-header), body.wc-nueva .card.bg-gray-light form > .card-footer { background-color: transparent !important; }
/* Rango de fechas de Remates: el botón no se estira */
@media (min-width: 768px) { body.wc-nueva form.rm-mas:has(> div > input[type="date"]) { display: flex; flex-wrap: wrap; align-items: flex-end; } body.wc-nueva form.rm-mas:has(> div > input[type="date"]) > div { flex: 0 1 15rem; } body.wc-nueva form.rm-mas:has(> div > input[type="date"]) > div:has(> .rm-boton) { flex: 0 0 9rem; } }
/* Resumen gerencial */
@media (min-width: 992px) {
	body.wc-nueva #formPeriodo .form-row { display: grid; grid-template-columns: 12rem 12rem minmax(0, 1fr); gap: 14px 16px; margin: 0; align-items: end; }
	body.wc-nueva #formPeriodo .form-row > div { width: auto; max-width: none; padding: 0; margin: 0 !important; text-align: left !important; }
	body.wc-nueva #formPeriodo .form-row > div:last-child { grid-column: 1 / -1; display: flex; gap: 10px; } body.wc-nueva #formPeriodo .form-row > div:last-child > .btn { margin: 0 !important; }
}
body.wc-nueva #formPeriodo .btn-group { display: flex; gap: 8px; } body.wc-nueva #formPeriodo .btn-group > .btn { flex: 0 0 auto; margin: 0 !important; border-radius: 12px !important; min-height: 44px; }
/* Fichas de cifras: llenan el ancho aunque sean dos o tres */
@media (min-width: 992px) { body.wc-nueva .row.dl-kpis:not(:has(> :nth-child(4))) > [class*="col"] { flex: 1 1 0; max-width: none; } }
/* El título de un grupo va dentro del recuadro, no montado sobre el borde. Las cifras del abono no se parten en dos renglones */
body.wc-nueva .content-wrapper fieldset.dl-medio-pago > legend { float: left; width: 100%; margin: 0 0 10px; padding: 0; } body.wc-nueva .content-wrapper fieldset.dl-medio-pago > legend + * { clear: both; }
body.wc-nueva #abonoDetalle > .row { gap: 4px 28px; margin: 0; } body.wc-nueva #abonoDetalle > .row > div { flex: 0 1 auto; width: auto; max-width: 100%; padding: 0; }
/* WCD-UX-045. Revisión de todas las pantallas: nada pegado a la orilla, encimado ni cortado (se mide con tests/Interfaz/espaciado.cjs) */
/* Panel: «Ingresos del día» quedaba contra su línea */
body.wc-nueva .wc-tablero .wc-caja-dia { padding-top: 14px; }
/* Pie del menú: el nombre del usuario cabe completo */
body.wc-nueva .dl-menu-pie { gap: 8px; padding-right: 6px; padding-left: 10px; } body.wc-nueva .dl-menu-pie-texto strong { font-size: .9rem; letter-spacing: -.01em; }
/* Pestañas: las fichas de adentro quedan del mismo ancho que la barra de pestañas */
body.wc-nueva .content-wrapper .nav-tabs + .tab-content { padding: 16px 0 8px; }
body.wc-nueva .content-wrapper .nav-tabs { padding: 6px; gap: 4px; }
body.wc-nueva .content-wrapper .nav-tabs + .tab-content > .tab-pane:has(table):not(:has(.card)) { padding: 18px 20px; border: 1px solid var(--dl-borde); border-radius: var(--dl-r-xl, 22px); background: var(--dl-superficie-solida); box-shadow: var(--dl-sombra-sm); }
/* Las observaciones sin rayas: parecían texto tachado */
body.wc-nueva .content-wrapper textarea.note-editor { background-image: none !important; line-height: 1.5; padding: 10px 14px; }
/* Botones que bajan de renglón: con separación también hacia abajo */
body.wc-nueva .content-wrapper form [class*="col-"].text-md-right:has(> .btn ~ .btn) { display: flex; flex-wrap: wrap; justify-content: flex-end; align-items: flex-end; align-self: flex-end; gap: 8px; } body.wc-nueva .content-wrapper form [class*="col-"].text-md-right > .btn { margin: 0 !important; } body.wc-nueva .content-wrapper #formPeriodo [class*="col-"].text-md-right { justify-content: flex-start; }
body.wc-nueva .content-wrapper .dt-buttons > .btn { flex: 0 0 auto; width: auto; max-width: 100%; padding-right: 16px; padding-left: 16px; white-space: normal; }
body.wc-nueva #btnCrearRespaldo, body.wc-nueva #btnRetencion { margin: 8px 8px 0 0 !important; }
body.wc-nueva #btnTiposPago { margin-left: 8px !important; }
body.wc-nueva #gerComparado { display: block; margin-top: 8px; }
/* Ayuda dentro de los campos: si no cabe termina en puntos, no en media letra */
body.wc-nueva input:placeholder-shown { text-overflow: ellipsis; }
/* Existencias de otras compraventas: los rangos no tocan el borde de abajo */
body.wc-nueva .content-wrapper .dl-ao-filtros > .dl-ao-rango { min-width: 0; border: 0; background: none; box-shadow: none; }
/* Remates: aire arriba y abajo en la barra de la fecha, y cantidad y capital separados */
body.wc-nueva .rm-cabeza.rm-cabeza { padding-top: 10px; padding-bottom: 10px; }
/* Ficha del cliente: el buscador en su propio recuadro y separado del botón */
body.wc-nueva form.form-inline:has(> #fichaCedula) { gap: 10px; padding: 18px 20px; border: 1px solid var(--dl-borde); border-radius: var(--dl-r-xl, 22px); background: var(--dl-superficie-solida); box-shadow: var(--dl-sombra-sm); }
body.wc-nueva form.form-inline:has(> #fichaCedula) > * { margin: 0 !important; } body.wc-nueva #fichaCedula { flex: 0 1 18rem; }
/* Días hacia atrás: el resumen empieza donde empiezan los campos */
body.wc-nueva .content-wrapper #diasResumen { margin: 1rem 0; }
/* Automatizaciones: textos largos dentro de su ficha */
body.wc-nueva .wc-aut-kpis { grid-template-columns: repeat(auto-fit, minmax(min(100%, 11rem), 1fr)); } body.wc-nueva .wc-aut-rejilla { grid-template-columns: repeat(auto-fill, minmax(min(100%, 320px), 1fr)); } body.wc-nueva .wc-aut-kpi { min-width: 0; overflow-wrap: anywhere; } body.wc-nueva .wc-aut-pie code { min-width: 0; overflow-wrap: anywhere; word-break: normal; }
/* Fichas de cifras: el texto no llega a la orilla */
body.wc-nueva .content-wrapper .dl-kpi-pie, body.wc-nueva .content-wrapper .dl-kpi-titulo { overflow-wrap: anywhere; }
@media (max-width: 575.98px) { body.wc-nueva .content-wrapper .dt-buttons > .btn { padding-right: 8px !important; padding-left: 8px !important; } }
/* Información del Punto: las opciones empiezan en la misma línea que los campos y no van pegadas entre renglones */
body.wc-nueva .form-inline > fieldset.dl-grupo-radio { margin-bottom: 10px; } body.wc-nueva .form-inline > fieldset.dl-grupo-radio > legend { padding-left: 5px; text-align: left !important; }
/* Ventana «Cambios» de Eventos: el mismo encabezado claro de las demás ventanas */
body.wc-nueva #modalCambios .modal-header { background: transparent !important; color: var(--dl-titulo) !important; border-bottom: 1px solid var(--dl-borde); } body.wc-nueva #modalCambios .modal-header :is(.modal-title, .close) { color: inherit !important; text-shadow: none; }
/* Encabezado de una ficha en el celular: el icono va junto al título, no en un renglón aparte */
@media (max-width: 575.98px) { body.wc-nueva .content-wrapper .card-header.dl-ch-con-icono:not(:has(> :nth-child(2))) { flex-wrap: nowrap; } }
/* Avalúo de joyas: las cuatro columnas de precios caben, y la calculadora muestra grande el valor */
body.wc-nueva #tblPreciosOro th { white-space: normal; } body.wc-nueva #tblPreciosOro :is(th, td) { padding-right: 9px; padding-left: 9px; } body.wc-nueva #tblPreciosOro td .form-control { width: 7rem; min-width: 0; margin-left: auto; }
body.wc-nueva #tblCalLista :is(th, td) { padding-right: 6px; padding-left: 6px; } body.wc-nueva #tblCalLista { font-size: .9rem; }
body.wc-nueva .content-wrapper .card-body:has(#calPureza) { container-type: inline-size; } body.wc-nueva .card-body:has(#calPureza) .wc-deslice { margin-top: 12px; }
@container (max-width: 36rem) {
	body.wc-nueva .form-row > div:has(> #calPureza) { flex: 0 0 100%; max-width: 100%; } body.wc-nueva .form-row > div:has(> :is(#calPeso, #calPiedras)) { flex: 0 0 50%; max-width: 50%; }
	body.wc-nueva .dl-kpis:has(#calContrato) > .col-6 { flex: 0 0 100%; max-width: 100%; }
}
/* Eventos y Plan de cuentas: la tabla cabe sin que el botón de la derecha tape la descripción */
body.wc-nueva .ev-tabla :is(th, td) { padding-right: 7px !important; padding-left: 7px !important; } body.wc-nueva .ev-tabla td.ev-col-contrato { white-space: normal; min-width: 5.5rem; max-width: 6.2rem; } body.wc-nueva .ev-tabla td.ev-col-fecha { white-space: normal !important; min-width: 7rem; } body.wc-nueva .ev-tabla td.ev-col-desc { min-width: 12rem; } body.wc-nueva .ev-tabla td.ev-col-operacion { min-width: 7.5rem; }
body.wc-nueva :is(#tblCuentas, #tblPv) :is(th, td) { padding-right: 7px; padding-left: 7px; }
@media (min-width: 1200px) { body.wc-nueva #tblCuentas td:nth-child(2) { min-width: 12rem; } body.wc-nueva #tblCuentas thead > tr > th[class*="sorting"] { padding-right: 1.6rem !important; } }
/* La columna de botones que se queda fija se distingue de lo que pasa por debajo */
@media (min-width: 768px) { body.wc-nueva .table-responsive .table > tbody > tr > td:last-child:has(> .btn, > button, > .btn-group) { border-left: 1px solid var(--dl-borde); } }
/* Respaldos: la tabla de descargas con el aire de las demás */
body.wc-nueva .content-wrapper .card-body.p-0 :is(th, td):first-child { padding-left: 18px; } body.wc-nueva .content-wrapper .card-body.p-0 :is(th, td):last-child { padding-right: 18px; }
/* Informe sin datos: un solo aviso */
body.wc-nueva .wc-informe:has(> .wc-vacio) tr:has(> td.dataTables_empty) { display: none; }
/* «Aa Ver» en el celular y ficha del contrato: las palabras largas no se parten ni tocan la orilla */
@media (max-width: 575.98px) { body.wc-nueva .wc-pref-opciones label { gap: 8px; padding-right: 8px; padding-left: 10px; } body.wc-nueva .wc-pref-opciones { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
body.wc-nueva #dl-notif-panel { padding-bottom: 8px; }
/* Permiso para descargar copias: separación entre los dos campos */
body.wc-nueva #formAutorizar .form-control { margin-bottom: 14px !important; }
body.wc-nueva #tblDescargas { table-layout: auto; } body.wc-nueva .wc-registro #tblDescargas :is(th, td) { padding-right: 8px; padding-left: 8px; }
/* Tableta: las dos fechas del rango caben junto a su icono */
@media (min-width: 768px) and (max-width: 1023.98px) { body.wc-nueva .content-wrapper .input-group:has(> #fechaDesde ~ #fechaHasta) > :is(#fechaDesde, #fechaHasta).form-control { min-width: 0; padding-right: 26px; padding-left: 0; font-size: .875rem !important; letter-spacing: -.01em; } }
body.wc-nueva .content-wrapper .dl-info .btn { max-width: 100%; white-space: normal; }
/* Pantalla ancha: el nombre de la sucursal cabe completo en la barra de arriba */
@media (min-width: 1800px) { body.wc-nueva .dl-barra .dl-negocio-texto { max-width: 22rem; } }
/* Letra extragrande: opciones y botones crecen sin que el texto toque la orilla */
body.wc-nueva .wc-aut-datos dd { min-width: 0; overflow-wrap: anywhere; }
html[data-wc-letra="extragrande"] body.wc-nueva .content-wrapper fieldset.dl-grupo-radio label.c-radio { padding-right: 8px; padding-left: 8px; } html[data-wc-letra="extragrande"] body.wc-nueva .content-wrapper fieldset.dl-grupo-radio > div:has(> .c-radio) { flex: 0 0 auto; width: auto; max-width: none; }
@media (max-width: 575.98px) { html[data-wc-letra="extragrande"] body.wc-nueva .content-wrapper .dt-buttons.btn-group { grid-template-columns: minmax(0, 1fr); } body.wc-nueva .content-wrapper .badge { max-width: 100%; white-space: normal; } }
/* WCD-UX-046. Calendarios centrados bajo su campo, con las siete columnas iguales */
body.wc-nueva .datepicker.datepicker-dropdown { max-width: calc(100vw - 16px); }
body.wc-nueva .datepicker.datepicker-dropdown .datepicker-days table { table-layout: fixed; }
body.wc-nueva .datepicker.datepicker-dropdown table tr :is(th, td) { padding: 0 !important; text-align: center !important; vertical-align: middle; }
body.wc-nueva .datepicker.datepicker-dropdown .datepicker-days table tr :is(th, td) { width: auto !important; }
body.wc-nueva .datepicker.datepicker-dropdown :is(.prev, .next) { font-size: 0 !important; letter-spacing: 0; }
@media (max-width: 767.98px) { body.wc-nueva .daterangepicker { max-width: calc(100vw - 16px); } }
/* WCD-UX-048. Barra de acciones: salir o limpiar a la izquierda y la acción que guarda siempre de última, a la derecha */
body.wc-nueva .card-footer[class*="bg-"] .btn.wc-principal, body.wc-nueva .card-footer[class*="bg-"] .btn-primary { order: 2; }
@media (min-width: 768px) { body.wc-nueva .card-footer[class*="bg-"] .btn.wc-salida { order: -1; margin-right: auto !important; } body.wc-nueva .card-footer[class*="bg-"] > :only-child:has(> .btn.wc-salida) { display: flex; flex: 1 1 100%; flex-wrap: wrap; gap: 8px; } }
@media (max-width: 767.98px) { body.wc-nueva .card-footer[class*="bg-"] .btn.wc-salida { order: 3; } }
body.wc-nueva .card-footer[class*="bg-"] .btn-primary:not(:disabled) { background: #1f6fd0 !important; border-color: rgba(255, 255, 255, .38) !important; color: #fff !important; } body.wc-nueva .card-footer[class*="bg-"] .btn-primary:not(:disabled):hover { background: #2a7de0 !important; }
/* Visor de Eventos: con descripciones largas, la fecha y el usuario se leen desde el primer renglón */
body.wc-nueva #tblEventos > tbody > tr > td { vertical-align: top; }
@media (max-width: 480px) { body.wc-nueva .col-6 > input[type="date"] { font-size: 16px !important; letter-spacing: 0; padding-left: 8px !important; } }
</style>
<script nonce="{{ csp_nonce() }}">
(function () {
	var caja = function (clase) { var d = document.createElement('div'); d.className = clase; return d; };
	/** Encabezado de informe: <p>negocio</p><p>título</p><p>fechas</p><p>saldo</p>. Se reparte en nombre, datos, título y pie. */
	function membretes() {
		document.querySelectorAll('.content-wrapper .card-header:not(.wc-membrete)').forEach(function (h) {
			var p = h.querySelectorAll(':scope > p'); if (p.length < 3) { return; }
			var b = [].slice.call(p[0].querySelectorAll(':scope > b')); if (!b.length) { return; }
			var global = /:\s*$/.test(b[0].textContent), nombre = global ? b[0] : b[Math.max(0, b.length - 4)];
			var resto = b.slice(b.indexOf(nombre) + 1), grupo = caja(global ? 'wc-m-lista' : 'wc-m-datos');
			if (global) { nombre.textContent = nombre.textContent.trim().replace(/:$/, ''); }
			nombre.className = 'wc-m-nombre'; if (nombre !== b[0]) { b[0].className = 'wc-m-dueno'; }
			grupo.setAttribute('role', 'presentation');
			resto.forEach(function (x) { if (x.textContent.trim()) { grupo.appendChild(x); } else { x.remove(); } });
			var contenedor = document.createElement('span'); contenedor.className = grupo.className; while (grupo.firstChild) { contenedor.appendChild(grupo.firstChild); }
			p[0].appendChild(contenedor); p[1].classList.add('wc-m-titulo');
			for (var i = 2; i < p.length; i++) { p[i].classList.add('wc-m-pie'); p[i].querySelectorAll('span').forEach(parejas); }
			h.classList.add('wc-membrete');
		});
	}
	/** «<b>Impresión:</b> fecha <br> <b>Fecha:</b> …»: cada dato queda en su propio trozo para poder separarlos. */
	function parejas(span) {
		if (!span.querySelector('br')) { return; }
		var trozo = document.createElement('span'), trozos = [trozo];
		[].slice.call(span.childNodes).forEach(function (n) { if (n.nodeName === 'BR') { n.remove(); trozo = document.createElement('span'); trozos.push(trozo); } else { trozo.appendChild(n); } });
		trozos.forEach(function (t) { if (t.textContent.trim()) { span.appendChild(t); } });
	}
	/** Filas de etiquetas y campos que quedaron sin rejilla: se junta cada etiqueta con su campo. */
	function lineas() {
		document.querySelectorAll('.content-wrapper form .form-group.row:not(.dl-campos):not(.wc-linea), .content-wrapper .form-inline:not(.dl-campos):not(.wc-linea)').forEach(function (f) {
			if (f.closest('table, .modal, #inventarioVigente, .dataTables_wrapper, .content-heading, .dl-sin-rejilla') || !f.querySelector(':scope > .col-form-label')) { return; }
			[].slice.call(f.children).forEach(function (e) {
				var campo = e.nextElementSibling; if (!e.classList.contains('col-form-label') || !campo || campo.nodeName !== 'DIV') { return; }
				var par = caja('wc-par'); f.insertBefore(par, e); par.appendChild(e); par.appendChild(campo);
			});
			f.classList.add('wc-linea');
		});
	}
	/** Botones, cantidad de filas y buscador en una barra; información y páginas en el pie. La tabla se desliza sola, no toda la caja. */
	function tablas() {
		document.querySelectorAll('.content-wrapper .dataTables_wrapper:not(.wc-ordenada)').forEach(function (w) {
			var q = function (s) { return w.querySelector(s); }, tabla = q('.dataTables_scroll') || q('table.dataTable'); if (!tabla) { return; }
			var filtro = q('.dataTables_filter'), largo = q('.dataTables_length'), botones = q('.dt-buttons'), info = q('.dataTables_info'), paginas = q('.dataTables_paginate');
			w.classList.add('wc-ordenada');
			var fuera = w.parentNode.closest('.table-responsive');
			if (tabla.nodeName === 'TABLE' && !tabla.closest('.table-responsive .dataTables_wrapper .table-responsive')) {
				var desliz = tabla.parentNode.classList.contains('table-responsive') && w.contains(tabla.parentNode) ? tabla.parentNode : null;
				if (!desliz) { desliz = caja('table-responsive'); tabla.parentNode.insertBefore(desliz, tabla); desliz.appendChild(tabla); }
				var viejo = fuera && fuera.previousElementSibling; if (viejo && viejo.classList.contains('wc-deslice')) { viejo.remove(); }
				if (fuera && !/dl-desplazable/.test(fuera.className)) { fuera.classList.remove('table-responsive'); }
				tabla = desliz;
			}
			var filas = [].slice.call(w.querySelectorAll('.row')).filter(function (r) { return !tabla.contains(r) && !r.closest('.dt-button-collection'); });
			if (filtro || largo || botones) {
				var barra = caja('wc-tabla-barra'), izq = caja('wc-tabla-izq');
				if (botones) { izq.appendChild(botones); } if (largo) { izq.appendChild(largo); }
				barra.appendChild(izq); if (filtro) { barra.appendChild(filtro); } w.insertBefore(barra, w.firstChild);
			}
			if (info || paginas) { var pie = caja('wc-tabla-pie'); if (info) { pie.appendChild(info); } if (paginas) { pie.appendChild(paginas); } w.appendChild(pie); }
			filas.forEach(function (r) { if (!r.querySelector('table, input, button, .dataTables_processing') && !r.textContent.trim()) { r.remove(); } });
		});
		document.querySelectorAll('.wc-tabla-barra .dt-buttons .wc-nombre').forEach(function (s) { s.textContent = s.textContent.replace(/^\s*Exportar a\s+/i, ' '); });
		document.querySelectorAll('.wc-tabla-barra .buttons-page-length').forEach(function (b) { var s = b.querySelector('span') || b; if (/^\s*\d+\s*$/.test(s.textContent)) { s.textContent = s.textContent.trim() + ' filas'; } });
	}
	/** Informes: las filas de total no son registros. Se marcan, no se cuentan, y sin registros se dice en vez de dejar la tabla en blanco. */
	var RESUMEN = /^((total(es)?|registros|movimientos|recibidos|migrados)( (d[ií]a|registros|movimientos|recibidos))?\s*:|totales$|sub ?total\s*:|art[ií]culos\s*:|saldo final\s*:|promedio[^:]*:)/i;
	var CIFRAS = /^(valor( .*)?|utilidad|ingresos?|egresos?|total|sobrecosto|pr[oó]rrogas|por banco|por cobrar|pagado|debe|retiro|peso.*|costo|meses (pag|debe).*)$/i;
	/** Los PDF salen con el mismo orden de la pantalla: encabezado centrado, tabla al ancho de la hoja, cifras a la derecha y totales resaltados. */
	function hoja(doc) {
		var m = document.querySelector('.wc-membrete'), t = (doc.content || []).filter(function (x) { return x && x.table; })[0]; if (!m || !t) { return doc; }
		var lee = function (q) { return [].map.call(m.querySelectorAll(q), function (e) { return e.textContent.replace(/\s+/g, ' ').trim(); }).filter(Boolean); };
		var filas = t.table.body, cabeza = filas[0].map(function (c) { return String(c.text || '').trim(); }), cifra = cabeza.map(function (c) { return CIFRAS.test(c); }), ancho = cabeza.length > 8, tipo = [];
		var hay = /descripci/i.test(cabeza.join()), larga = cabeza.map(function (c) { return (hay ? /descripci|nombre/i : /nombre|negocio|avaluador|tipo/i).test(c); });
		t.table.widths = cabeza.map(function (c, i) { return larga[i] || larga.indexOf(true) < 0 ? '*' : 'auto'; });
		filas.forEach(function (f, i) {
			var con = f.filter(function (c) { return String(c.text || '').trim(); }), uno = con[0] ? String(con[0].text).trim() : '';
			tipo[i] = !i ? 'cabeza' : (!con.length || RESUMEN.test(uno) ? 'resumen' : (con.length === 1 && con[0] === f[0] && f.length > 2 ? 'grupo' : ''));
			f.forEach(function (c, j) {
				if (typeof c.text === 'string') { c.text = c.text.replace(/\s+/g, ' ').trim(); }
				delete c.style; c.alignment = cifra[j] ? 'right' : 'left'; c.bold = !!tipo[i]; c.fontSize = i ? 8 : 7.5; c.color = i ? '#1c2733' : '#ffffff'; c.noWrap = cifra[j] || String(c.text || '').length < 13;
				c.fillColor = tipo[i] === 'cabeza' ? '#0b2f52' : (tipo[i] === 'resumen' ? '#e6edf4' : (tipo[i] === 'grupo' ? '#f4f7fa' : null));
			});
		});
		var lleno = tipo.some(function (x) { return !x; });
		t.table.body = filas.filter(function (f, i) { return !i || (lleno && !f.every(function (c) { return !c.text; }) && !(tipo[i] === 'resumen' && /^registros:?\s*\d*$/i.test(f.map(function (c) { return c.text; }).join('')))); });
		t.table.headerRows = 1; t.margin = [0, 12, 0, 0];
		t.layout = { hLineWidth: function () { return 0.5; }, vLineWidth: function () { return 0; }, hLineColor: function () { return '#c9d3dd'; }, paddingLeft: function () { return 5; }, paddingRight: function () { return 5; }, paddingTop: function () { return 4; }, paddingBottom: function () { return 4; } };
		var linea = ancho ? 732 : 552, lista = lee('.wc-m-lista > *'), titulo = lee('.wc-m-titulo'), centro = function (texto, tam, negrita, arriba) { return { text: texto, fontSize: tam, bold: !!negrita, alignment: 'center', color: '#1c2733', margin: [0, arriba || 0, 0, 0] }; };
		doc.pageSize = 'LETTER'; doc.pageOrientation = ancho ? 'landscape' : 'portrait'; doc.pageMargins = [30, 30, 30, 40];
		doc.content = [centro(lee('.wc-m-dueno').join(''), 9), centro(lee('.wc-m-nombre').join(''), 15, true, 2), centro(lista.length ? lista.join(', ') : lee('.wc-m-datos > *').join('     '), lista.length ? 7 : 9, false, 3),
			{ canvas: [{ type: 'line', x1: 0, y1: 0, x2: linea, y2: 0, lineWidth: 0.7, lineColor: '#c9d3dd' }], margin: [0, 8, 0, 8] }, centro(titulo.join(' '), 11, true), centro(lee('.wc-m-pie').join('     ').replace(/ ?(Fecha:)/, '     $1'), 9, false, 3), t].concat(lleno ? [] : [centro('No hay registros para mostrar', 10, true, 18)]);
		doc.footer = function (n, de) { return { columns: [{ text: 'WolfCore Diamantes' }, { text: 'Página ' + n + ' de ' + de, alignment: 'right' }], margin: [30, 12, 30, 0], fontSize: 8, color: '#5b6875' }; };
		return doc;
	}
	function informes() {
		if (window.pdfMake && !pdfMake.wcHoja) { var crear = pdfMake.createPdf; pdfMake.wcHoja = true; pdfMake.createPdf = function (doc) { arguments[0] = hoja(doc); return crear.apply(pdfMake, arguments); }; }
		if (!window.jQuery || !jQuery.fn.dataTable) { return; }
		document.querySelectorAll('.content-wrapper .card:has(> .wc-membrete) .dataTables_wrapper.wc-ordenada:not(.wc-informe)').forEach(function (w) {
			var t = [].slice.call(w.querySelectorAll('table.dataTable')).filter(function (x) { return x.id && jQuery.fn.dataTable.isDataTable(x); })[0]; if (!t) { return; }
			var api = jQuery(t).DataTable(), filas = api.rows().nodes().toArray(), titulo = document.querySelector('.wc-m-titulo'), registros = 0, columnas = api.columns().count();
			w.classList.add('wc-informe'); [].forEach.call(w.querySelectorAll('.table-borderless'), function (x) { x.classList.replace('table-borderless', 'table-bordered'); }); if (titulo) { t.setAttribute('aria-label', titulo.textContent.trim()); }
			filas.forEach(function (r) {
				var c = [].slice.call(r.cells), con = c.filter(function (x) { return x.textContent.trim(); }), uno = con[0] ? con[0].textContent.trim() : '';
				c.forEach(function (x) { if (/^\s*\$\d/.test(x.textContent) && !x.firstElementChild) { x.textContent = x.textContent.trim().replace('$', '$ '); } });
				if (r.matches('.footer, .dl-fila-total') || !con.length || RESUMEN.test(uno)) {
					r.classList.add('wc-resumen'); c.forEach(function (x) { [].forEach.call(x.querySelectorAll('br'), function (b) { b.replaceWith(' / '); x.textContent = x.textContent.replace(/\s+/g, ' ').trim(); }); });
					c.slice(columnas).forEach(function (x) { if (!x.textContent.trim()) { x.remove(); } });
					if (con.length === 2 && columnas > 9 && c.indexOf(con[1]) === columnas - 1 && /^total:$/i.test(uno)) { c[c.indexOf(con[0]) + 1].textContent = con[1].textContent.trim(); con[1].textContent = ''; }
					if (!con.length || (con.length === 1 && /^registros:?\s*\d*$/i.test(uno))) { r.classList.add('wc-oculta'); } return;
				}
				if (con.length === 1 && c.length > 2 && con[0] === c[0]) { r.classList.add('wc-grupo'); } else { registros++; }
				c.forEach(function (x) {
					var s = x.textContent.trim(); if (!x.firstElementChild && /^\d{4}-\d\d-\d\d$/.test(s)) { x.textContent = s.split('-').reverse().join('/'); }
					if (s && s.length < 15) { x.classList.add('wc-corto'); } else if (s.length > 28) { x.classList.add('wc-largo'); }
				});
			});
			api.columns().every(function (i) {
				var h = jQuery(this.header()); if (!CIFRAS.test(h.text().trim())) { return; }
				h.addClass('wc-cifra'); this.nodes().to$().addClass('wc-cifra');
			});
			if (!api.settings()[0].oFeatures.bSort) { api.rows().invalidate('dom'); }
			var imprime = api.button && api.button('.buttons-print');
			if (imprime && imprime.length && window.pdfMake) {
				imprime.action(function () {
					var d = api.buttons.exportData({ columns: ':visible' }), celda = function (x) { return { text: x == null ? '' : String(x) }; };
					pdfMake.createPdf({ content: [{ table: { headerRows: 1, body: [d.header.map(celda)].concat(d.body.map(function (f) { return f.map(celda); })) } }] }).print();
				});
			}
			if (!registros) {
				filas.forEach(function (r) { r.classList.add('wc-oculta'); });
				var vacio = caja('wc-vacio'), fuerte = document.createElement('strong'), pie = w.querySelector('.wc-tabla-pie');
				fuerte.textContent = 'No hay registros para mostrar'; vacio.appendChild(fuerte); vacio.appendChild(document.createTextNode('Con «Atrás» puede elegir otras fechas u otras opciones.')); w.insertBefore(vacio, pie);
			}
			var cuenta = function () {
				var es = function (r) { return !/wc-(resumen|grupo)/.test(r.className); }, info = w.querySelector('.dataTables_info'), p = api.page.info(); if (!info) { return; }
				var todas = api.rows({ search: 'applied' }).nodes().toArray(), n = todas.filter(es).length, desde = todas.slice(0, p.start).filter(es).length, aqui = todas.slice(p.start, p.end).filter(es).length;
				w.classList.toggle('wc-una-pagina', p.pages < 2);
				info.textContent = !registros ? '' : (p.pages > 1 ? 'Del ' + (desde + 1) + ' al ' + (desde + aqui) + ' de ' : '') + n + (n === 1 ? ' registro' : ' registros') + (n < registros ? ' con esa búsqueda, de ' + registros + ' en total' : '');
			};
			jQuery(t).on('draw.dt', function () { setTimeout(cuenta, 0); }); api.columns.adjust().draw(false); cuenta();
		});
	}
	/**
	 * Una sola escritura en todo el programa (WCD-UX-047): fechas día/mes/año, horas «1:36 p. m.», signo antes del peso y un
	 * espacio que no se parte entre el peso y la cifra. Solo cambia lo que se lee: los campos y lo que se envía quedan igual.
	 */
	var MESES = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'],
		CRUDO = /\d{4}-\d\d|\$\s*[-\u2212]?\d|\d:\d\d(:\d\d)?\s*[ap]\.?m\b/i, SIN_FORMATO = 'script, style, textarea, select, code, pre, [contenteditable], .dl-cinta, .datepicker, .daterangepicker';
	function escribir(t) {
		return t.replace(/(^|[^\d-])(\d{4})-(\d\d)-(\d\d)(?![\d-])/g, '$1$4/$3/$2').replace(/\bde (20\d\d)-(0[1-9]|1[0-2])(?![\d-])/g, function (x, a, m) { return 'de ' + MESES[m - 1] + ' de ' + a; })
			.replace(/\b0?(\d{1,2}:\d\d)(?::\d\d)?\s*([ap])\.?m\b\.?/gi, function (x, h, m) { return h + ' ' + m.toLowerCase() + '. m.'; })
			.replace(/\$\s*([-\u2212])\s*(?=\d)/g, '$1$\u00a0').replace(/\$(?=\d)/g, '$\u00a0');
	}
	function textos(raiz) {
		raiz = raiz || document.body; if (!raiz || (raiz.nodeType === 1 && raiz.closest(SIN_FORMATO))) { return; }
		var paseo = document.createTreeWalker(raiz, NodeFilter.SHOW_TEXT), n = raiz.nodeType === 3 ? raiz : paseo.nextNode(), lista = [];
		for (; n; n = raiz.nodeType === 3 ? null : paseo.nextNode()) { if (CRUDO.test(n.nodeValue) && n.parentNode && !n.parentNode.closest(SIN_FORMATO)) { lista.push(n); } }
		lista.forEach(function (t) {
			var antes = t.nodeValue, ahora = escribir(antes); if (ahora !== antes) { t.nodeValue = ahora; }
			if (t.parentNode.tagName === 'TD' && /^\s*\d\d\/\d\d\/\d{4}\s*$/.test(ahora)) { t.parentNode.style.whiteSpace = 'nowrap'; }
		});
	}
	/** Lo que llega después (tablas, avisos, resultados) se escribe igual; y en las tablas se puede buscar la fecha como se ve. */
	function textosVivos() {
		if (window.MutationObserver) {
			new MutationObserver(function (cambios) { cambios.forEach(function (c) { [].forEach.call(c.addedNodes, function (n) { if ((n.nodeType === 1 || n.nodeType === 3) && n.isConnected) { textos(n.nodeType === 3 && n.parentNode.closest(SIN_FORMATO) ? null : n); } }); }); }).observe(document.body, { childList: true, subtree: true });
		}
		var dt = window.jQuery && jQuery.fn.dataTable; if (!dt) { return; }
		['date', 'string', 'html'].forEach(function (tipo) {
			var previa = dt.ext.type.search[tipo];
			dt.ext.type.search[tipo] = function (d) { var t = previa ? previa(d) : d; return typeof t === 'string' && /\d{4}-\d\d-\d\d/.test(t) ? t + ' ' + escribir(t) : t; };
		});
	}
	/**
	 * Color según lo que hace cada botón (WCD-UX-048): verde guarda o cobra, azul consulta o edita, blanco sale o limpia, naranja
	 * aparta o aplaza, rojo quita. Los informes no guardan nada, así que «Generar» pasa de verde a azul.
	 */
	function acciones() {
		var INFORMES = /\/(inventario_|inventarios_app|operaciones_diarias|acumulado_usuario|facturas|compras_vencidas|exportar_plano)/.test(location.pathname);
		var pintar = function (b, color) { b.classList.remove('btn-success', 'btn-warning', 'btn-info'); b.classList.add(color); };
		[].forEach.call(document.querySelectorAll('.content-wrapper .btn'), function (b) {
			var t = (b.textContent || '').trim().replace(/\s+/g, ' ').toLowerCase() || (b.getAttribute('aria-label') || b.title || '').toLowerCase(), pie = b.closest('.card-footer');
			if (INFORMES && pie && b.classList.contains('btn-success')) { pintar(b, 'btn-primary'); }
			if (t === 'abrir cámara' || (/^(modificar|editar)\b/.test(t) && b.classList.contains('btn-warning') && b.closest('td'))) { pintar(b, 'btn-primary'); }
			if (pie && /^(cancelar|limpiar)$/.test(t) && b.classList.contains('btn-secondary') && b.parentNode.querySelectorAll('.btn').length > 1) { b.classList.add('wc-salida'); }
			if (pie && b.classList.contains('btn-success')) { b.classList.add('wc-principal'); }
		});
	}
	function repasar() { membretes(); lineas(); tablas(); informes(); textos(); }
	/** Fecha y hora del menú del usuario, en español: el reloj de la plantilla la escribía en inglés. */
	function reloj() {
		var d = new Date(), h = d.getHours(), texto = d.toLocaleDateString('es-CO', { weekday: 'long', day: 'numeric', month: 'long' }).replace(',', '') + ', ' + (h % 12 || 12) + ':' + String(d.getMinutes()).padStart(2, '0') + (h < 12 ? ' a. m.' : ' p. m.');
		[].forEach.call(document.querySelectorAll('[data-wc-ahora]'), function (e) { e.textContent = texto.charAt(0).toUpperCase() + texto.slice(1); });
	}
	/** Calendarios de la fecha de trabajo y de los rangos: centrados bajo su campo y siempre dentro de la pantalla. */
	function calendarios() {
		if (!window.jQuery) { return; }
		var ORILLA = 8, abierto = null, izquierda = function (r, ancho) { return Math.round(Math.max(ORILLA, Math.min(r.left + (r.width - ancho) / 2, document.documentElement.clientWidth - ancho - ORILLA))); };
		var ubicar = function () {
			if (!abierto || !abierto.panel.offsetWidth) { return; }
			var p = abierto.panel, r = abierto.campo.getBoundingClientRect();
			p.style.right = 'auto'; p.style.left = izquierda(r, p.offsetWidth) + (abierto.fijo ? 0 : window.pageXOffset) + 'px';
			if (abierto.fijo) { p.style.position = 'fixed'; p.style.top = Math.round(r.bottom + 6) + 'px'; }
		};
		jQuery('#datetimepicker').on('show', function () {
			var p = document.querySelector('.datepicker.datepicker-dropdown'); if (p) { abierto = { panel: p, campo: this, fijo: true }; ubicar(); }
		}).on('hide', function () { abierto = null; });
		jQuery(document).on('show.daterangepicker showCalendar.daterangepicker', function (e, d) {
			if (d.locale.firstDay === 0) { d.locale.firstDay = 1; d.locale.daysOfWeek.push(d.locale.daysOfWeek.shift()); d.updateCalendars(); }
			d.container.find('li[data-range-key="1 meses"]').text('1 mes');
			abierto = { panel: d.container[0], campo: d.element.closest('.input-group')[0] || d.element[0], fijo: false }; ubicar();
		}).on('hide.daterangepicker', function () { abierto = null; });
		window.addEventListener('resize', function () { setTimeout(ubicar, 0); });
		window.addEventListener('scroll', ubicar, { passive: true });
	}
	/** En Retroventa las fechas del contrato venían como año-mes-día en un campo de texto; como campo de fecha se leen igual que en las demás pantallas y se envía lo mismo. */
	function fechasContrato() {
		if (!/\/(retroventa_compras|vencidos_compras)/.test(location.pathname)) { return; }
		[].forEach.call(document.querySelectorAll('input#fecha[type="text"][readonly], input#vencimiento[type="text"][readonly]'), function (c) { c.type = 'date'; });
	}
	document.addEventListener('DOMContentLoaded', function () {
		fechasContrato(); repasar(); reloj(); calendarios(); acciones(); textosVivos(); setInterval(reloj, 10000);
		if (window.jQuery) { jQuery(document).on('init.dt', function () { setTimeout(tablas, 0); setTimeout(function () { tablas(); informes(); }, 60); }).on('draw.dt ajaxComplete', function () { setTimeout(tablas, 0); }); }
		window.addEventListener('load', function () { repasar(); setTimeout(repasar, 400); });
	});
})();
</script>
