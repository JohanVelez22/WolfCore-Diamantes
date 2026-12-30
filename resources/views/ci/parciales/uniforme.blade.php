{{-- WCD-UX-035 · Un solo aspecto en todas las pantallas del diseño nuevo. Contratos, Renovaciones, Dinero entre sucursales y
     Remates se hicieron por separado y cada uno traía su recuadro, su botón, su título y su etiqueta. Aquí solo se igualan medidas
     y colores: ninguna regla cambia lo que hace una pantalla. Las reglas empiezan por body.wc-nueva porque los estilos propios de
     cada pantalla se cargan después. Tres medidas de esquina: recuadro 22 px, ficha 16 px, botón y campo 12 px. --}}
<style nonce="{{ csp_nonce() }}">
/* Recuadros, fichas y botones */
body.wc-nueva :is(.rn-caja, .cf-caja, .ds-tarjeta, .ds-vacio, .rm-bloque, .rm-grafica, .rm-cabeza) { border-radius: var(--dl-r-xl, 22px); box-shadow: var(--dl-sombra-sm); }
body.wc-nueva .rm-tabla { border-radius: var(--dl-r-xl, 22px); }
body.wc-nueva .rm-tabla thead th:first-child { border-top-left-radius: 21px; } body.wc-nueva .rm-tabla thead th:last-child { border-top-right-radius: 21px; }
body.wc-nueva .rm-tabla tbody tr:last-child > td { border-bottom: 0; }
body.wc-nueva :is(.ds-menu a, .rm-tarjeta, .rm-aviso, .cf-fila, .rn-fila, .rn-mes) { border-radius: 16px; }
body.wc-nueva :is(.ds-menu a, .rm-tarjeta) { box-shadow: var(--dl-sombra-sm); }
body.wc-nueva .rm-tarjeta[aria-pressed=true] { box-shadow: 0 0 0 2px var(--c); }
body.wc-nueva .ds-menu a[aria-current] { box-shadow: inset 6px 0 0 #175cd3, var(--dl-sombra-sm); }
body.wc-nueva :is(.rm .rm-boton, .rm-ventana .rm-boton, .rn .rn-boton, .cf .cf-boton, .ds .ds-boton) { border-radius: 12px; }
body.wc-nueva .rm-ventana:not(.rm-lado) { border-radius: var(--dl-r-xl, 22px); }
body.wc-nueva .ds-vacio { background: var(--dl-superficie-solida, #fff); border-style: solid; }
body.wc-nueva :is(.rm label, .rm legend, .rm-ventana label) { font-size: 1rem !important; } body.wc-nueva :is(.rm-bloque, .rm-mas, .rm-filtros, .rm-cuerpo) > div > label { font-weight: 700; }

/* Remates: mismo título, mismos pasos y misma barra de acciones que las demás pantallas */
body.wc-nueva .rm-titulo { align-items: flex-end; margin: 0 0 20px; padding: 16px 0 4px; }
body.wc-nueva .rm-titulo h1 { color: var(--dl-titulo); font-size: 1.6rem; font-weight: 750; line-height: 1.2; letter-spacing: -.02em; }
body.wc-nueva .rm-titulo h1 > i { margin-left: 6px; font-size: .7em; color: var(--dl-tx-warning); vertical-align: .1em; }
body.wc-nueva .rm-titulo .rm-guia { display: block; margin: 6px 0 0; color: var(--dl-texto-suave); font-size: .9rem; font-weight: 400; }
body.wc-nueva .content-wrapper .content-heading small { font-size: .9rem; }
body.wc-nueva .rm-pasos { gap: .5rem; } body.wc-nueva .rm-pasos li { gap: .55rem; padding: .4rem 1rem .4rem .5rem; border-radius: 999px; }
body.wc-nueva .rm-pasos li::before { width: 1.7rem; height: 1.7rem; border-color: #102c46; background: #102c46; color: #fff; font-size: .9rem; }
body.wc-nueva .rm-pasos li[aria-current]::before { border-color: #175cd3; background: #175cd3; } body.wc-nueva .rm-pasos li.rm-hecho::before { border-color: var(--rm-listo); background: var(--rm-listo); }
body.wc-nueva .rm-barra { padding: 12px 18px; border: 0; border-radius: 18px; background: linear-gradient(135deg, var(--dl-azul-700, #12406e), var(--dl-azul-900, #0b2440)); color: #fff; box-shadow: var(--dl-sombra-flotante); }
body.wc-nueva .rm-barra :is(p, strong, label) { color: #fff; }
body.wc-nueva .rm-barra .rm-boton:disabled { border-color: transparent; background: rgba(255, 255, 255, .18); color: #fff; opacity: .8; }
body.wc-nueva .rm-tarjeta:not(:has(small)) > span { grid-row: 1 / span 2; }
/* Icono y texto de los botones de Remates, centrados y a la misma distancia */
body.wc-nueva .rm-boton > i { font-size: .95em; line-height: 1; }
@media (max-width: 1279.98px) { body.wc-nueva .rm-titulo h1 { font-size: 1.4rem; } body.wc-nueva .rm-tabla tr { border-radius: 16px; } body.wc-nueva .rm-tabla { box-shadow: none; } }
@media (max-width: 767.98px) { body.wc-nueva .rm-titulo { margin: 0 0 12px; padding-top: 8px; } body.wc-nueva .rm-titulo h1 { font-size: 1.25rem; } body.wc-nueva .rm-titulo > .rm-acciones { flex: 1 1 100%; } body.wc-nueva .rm-titulo > .rm-acciones > .btn, body.wc-nueva .rm-titulo > .btn { flex: 1 1 auto; } }
@media (max-width: 767.98px) {
	body.wc-nueva .rm-titulo strong { display: inline-block; margin-top: 4px; } body.wc-nueva .rm-pasos { flex-wrap: nowrap; } body.wc-nueva .rm-pasos li { padding: .4rem .6rem .4rem .4rem; } body.wc-nueva .rm-pasos li:not([aria-current]) { padding-right: .4rem; }
	body.wc-nueva form.rm-mas > div:last-child:nth-child(odd) { grid-column: 1 / -1; }
	body.wc-nueva .rm-barra:has(> #rmComprar) > p { flex: 1 1 0; } body.wc-nueva .rm-barra > #rmComprar { flex: 0 0 auto; }
	body.wc-nueva :is(.rn-boton, .cf-boton)[type=submit], body.wc-nueva .wc-pre-abrir { flex: 1 1 100%; width: 100%; }
	body.wc-nueva .dl-barra .dl-cinta { padding-right: 12px; }
}
/* Celular bajito: la barra va al final, como la de los demás formularios, y no tapa la lista */
@media (max-width: 767.98px) and (max-height: 600px) { body.wc-nueva .rm-barra { position: static; } }
/* Lista del remate: el tiempo sin pagar en dos renglones y los dos botones del mismo ancho */
@media (min-width: 1360px) {
	html:not([data-wc-letra*="grande"]) body.wc-nueva #rmFilas td[data-t="Sin pagar"] { min-width: 10.4rem; }
	html:not([data-wc-letra*="grande"]) body.wc-nueva #rmFilas td[data-t="Sin pagar"] small { font-size: .94rem; }
}
@media (min-width: 1280px) {
	html:not([data-wc-letra="extragrande"]) body.wc-nueva #rmFilas .rm-acciones { flex-direction: column; align-items: stretch; }
	html:not([data-wc-letra="extragrande"]) body.wc-nueva #rmFilas .rm-boton { padding: 6px 8px; }
	html:not([data-wc-letra="extragrande"]) body.wc-nueva #rmFilas .rm-estado { white-space: normal; border-radius: 16px; line-height: 1.25; }
}
body.wc-nueva #rmFiltrosMas { align-items: end; }
/* Configuración de remates: las mismas columnas en todas las filas y la etiqueta siempre en un renglón encima de su campo */
body.wc-nueva .rm-mas label:has(> .form-control) { display: block; width: 100%; margin: 0; } body.wc-nueva .rm-mas label > .form-control { width: 100%; margin-top: 4px; font-weight: 400; }
body.wc-nueva .rm-mas > div > .rm-boton { width: 100%; }
body.wc-nueva .rm-marca { display: flex; align-items: center; gap: 10px; min-height: 48px; margin: 0; } body.wc-nueva .rm-marca + .rm-marca { min-height: 34px; } body.wc-nueva .rm-marca:not(:only-child) { min-height: 34px; }
@media (min-width: 1200px) {
	body.wc-nueva :is(.rm-fila-regla, .rm-fila-fecha, .rm-fila-motivo) { gap: 12px 16px; padding: 14px 0; margin: 0; border-top: 1px solid var(--rm-linea); }
	body.wc-nueva .rm-fila-regla { grid-template-columns: minmax(0, 1.2fr) minmax(0, 1fr) 8.5rem minmax(0, 1.7fr) 6rem 8rem; }
	body.wc-nueva .rm-fila-regla > .rm-doble { grid-column: span 2; }
	body.wc-nueva .rm-fila-fecha { grid-template-columns: minmax(0, 1.5fr) 11rem 10rem minmax(0, 1.4fr) 8rem; }
	body.wc-nueva .rm-fila-motivo { grid-template-columns: minmax(0, 1fr) minmax(0, 1.6fr) 13rem 8rem; }
}

/* Buscar contrato en el mismo renglón que el campo, también en pantallas de 1366 px */
@media (min-width: 1200px) { body.wc-nueva :is(.rn-buscar, .cf-buscar) { flex-wrap: nowrap; } body.wc-nueva :is(.rn-buscar input, .cf-buscar input[type="search"]) { flex: 1 1 12rem; min-width: 0; } body.wc-nueva :is(.rn-buscar, .cf-buscar) select.form-control { flex: 0 0 auto; } body.wc-nueva :is(.rn-boton, .cf-boton)[type=submit] { flex: none; } }

body.wc-nueva .cf-cifras { gap: 12px 16px; } body.wc-nueva .cf-cifras dd { font-size: 1.25rem; } body.wc-nueva :is(.cf-remate, .rn-remate) { border-radius: 16px; line-height: 1.3; }

/* Fila convertida en ficha: sus botones no llevan el fondo de la columna fija de las tablas */
html:not([data-wc-letra="extragrande"]) body.wc-nueva .table-responsive .ac-tabla > tbody > tr > td.ac-acciones:last-child { position: static; background: transparent; box-shadow: none; }
@media (max-width: 1339.98px) { html body.wc-nueva .table-responsive .ac-tabla > tbody > tr > td.ac-acciones:last-child:last-child { position: static; background: transparent; box-shadow: none; } }
@media (min-width: 1340px) and (max-width: 1599.98px) { body.wc-nueva .ac-tabla :is(td, th) { padding-left: .5rem !important; padding-right: .5rem !important; } html[data-wc-letra="grande"] body.wc-nueva .ac-tabla :is(td, th) { padding-left: .25rem !important; padding-right: .25rem !important; } }
/* Dinero entre sucursales: icono arriba y valor abajo, a la misma altura en las cuatro fichas */
@media (min-width: 768px) { body.wc-nueva .ds-menu a > span { display: flex; flex-direction: column; justify-content: center; } }

/* Barra superior: el número de avisos deja ver la campana, los botones de precios son redondos y la tecla va centrada */
body.wc-nueva .dl-barra .dl-notif-cuenta { top: -4px; right: -6px; }
body.wc-nueva .dl-cinta .btn-xs { display: inline-grid; place-items: center; flex: none; width: 28px !important; min-width: 28px !important; height: 28px !important; min-height: 0 !important; padding: 0 !important; line-height: 1; }
body.wc-nueva .dl-barra .dl-buscar .dl-kbd { display: inline-flex !important; align-items: center; line-height: 1; }
@media (max-width: 1279.98px) { body.wc-nueva .dl-barra .dl-buscar .dl-kbd { display: none !important; } }
@media (max-width: 1599.98px) { html[data-wc-letra="extragrande"] body.wc-nueva .dl-barra .dl-buscar .dl-kbd { display: none !important; } }

/* Tercer nivel del menú: las palabras largas (Aplazamientos, Configuración) caben enteras aunque la barra de desplazamiento ocupe ancho, como en Windows */
body.wc-nueva .sidebar-subnav .sidebar-subnav { margin-left: 0; } body.wc-nueva .sidebar-subnav .sidebar-subnav > li > a { padding-right: 4px; letter-spacing: 0; }

/* El cuerpo gris de las fichas heredadas dibujaba una mancha clara arriba */
body.wc-nueva .card-body.bg-secondary { background-image: none !important; }

/* «Volver y corregir» se lee igual en claro y en oscuro */
body.wc-nueva .wc-confirmar footer .btn-outline-secondary { background: var(--dl-superficie-solida, #fff); color: var(--dl-texto) !important; }

/* El foco del teclado, igual en todas partes: azul en claro y amarillo en oscuro */
html.wc-ui:not([data-tema="oscuro"]) body.wc-nueva :focus-visible { outline-color: #175cd3 !important; }
html.wc-ui body.wc-nueva :focus-visible { box-shadow: none !important; }
</style>
