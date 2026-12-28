{{-- Estilo de las pantallas entre sedes (dinero, artículos y faltantes): letra desde 18 px y botones de 52 px. --}}
<style nonce="{!! csp_nonce() !!}">
	.ds { font-size: 1.125rem; line-height: 1.5; padding-bottom: 1.5rem; }
	.ds h2 { font-size: 1.375rem; font-weight: 700; margin: 0 0 12px; }
	.ds h3 { font-size: 1.1875rem; font-weight: 700; margin: 0; }
	.ds-menu { display: grid; grid-template-columns: repeat(auto-fit, minmax(230px, 1fr)); gap: 12px; margin: 0 0 24px; padding: 0; list-style: none; }
	.ds-menu a { display: flex; align-items: center; gap: 12px; min-height: 72px; height: 100%; padding: 12px 16px; border: 2px solid var(--dl-borde, #c5d0dc); border-radius: 14px;
		background: var(--dl-superficie-solida, #fff); color: var(--dl-texto, #172b3a); text-decoration: none; }
	.ds-menu a:hover, .ds-menu a:focus-visible { border-color: #175cd3; }
	.ds-menu a[aria-current] { border-color: #175cd3; box-shadow: inset 5px 0 0 #175cd3; }
	.ds-menu i { flex: none; font-size: 1.375rem; width: 32px; text-align: center; }
	.ds-menu strong { display: block; font-size: 1.25rem; font-variant-numeric: tabular-nums; }
	.ds-tarjeta { --ds: #5b6b7b; margin-bottom: 20px; padding: 18px 20px; border: 1px solid var(--dl-borde, #c5d0dc); border-left: 8px solid var(--ds); border-radius: 14px; background: var(--dl-superficie-solida, #fff); }
	.ds-entregar { --ds: #b54708; } .ds-recibir { --ds: #175cd3; } .ds-transito { --ds: #6d3fc4; } .ds-conciliado { --ds: #157347; } .ds-diferencia { --ds: #b42318; }
	.ds-cabeza { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 10px; margin-bottom: 14px; }
	.ds-estado { display: inline-flex; align-items: center; gap: 8px; padding: 5px 14px; border-radius: 999px; background: var(--ds); color: #fff; font-weight: 700; }
	.ds-datos { display: grid; grid-template-columns: repeat(auto-fit, minmax(190px, 1fr)); gap: 12px 24px; margin: 0 0 14px; }
	.ds-datos dt { font-weight: 600; } .ds-datos dd { margin: 0; overflow-wrap: anywhere; }
	.ds-ancho { grid-column: 1 / -1; }
	.ds-valor { font-size: 1.375rem; font-weight: 700; font-variant-numeric: tabular-nums; }
	.ds-falta { text-decoration: underline; }
	.ds table, .ds .btn-secondary { font-size: 1.125rem; } .ds td, .ds th { vertical-align: middle; } .ds .ds-num { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
	.ds input[type=checkbox] { width: 24px; height: 24px; }
	.ds .form-control { min-height: 52px; font-size: 1.125rem; }
	.ds label { font-weight: 600; margin-bottom: 4px; }
	.ds-form { display: grid; gap: 10px; max-width: 520px; margin-top: 14px; }
	.ds-campos { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 14px 20px; margin: 14px 0; }
	.ds .ds-boton { display: inline-flex; align-items: center; justify-content: center; gap: 10px; min-height: 52px; padding: 10px 22px; font-size: 1.125rem; font-weight: 700; white-space: normal; }
	.ds summary.ds-boton { border: 2px solid currentColor; border-radius: 10px; cursor: pointer; font-weight: 600; }
	.ds-acciones { display: flex; flex-wrap: wrap; align-items: flex-start; gap: 16px 28px; }
	.ds-vacio { padding: 20px; border: 1px dashed var(--dl-borde, #c5d0dc); border-radius: 14px; }
	/* En pantallas angostas cada fila es una tarjeta con sus títulos: nada queda por fuera a la derecha */
	@media (max-width: 1099.98px) {
		.ds .ds-tabla, .ds .ds-tabla tbody, .ds .ds-tabla tfoot, .ds .ds-tabla tr, .ds .ds-tabla th[scope=row], .ds .ds-tabla td { display: block; width: 100%; }
		.ds .ds-tabla thead { position: absolute; width: 1px; height: 1px; overflow: hidden; clip-path: inset(50%); }
		.ds .ds-tabla tr { margin-bottom: 12px; padding: 8px 14px; border: 1px solid var(--dl-borde, #c5d0dc); border-radius: 12px; }
		.ds .ds-tabla td, .ds .ds-tabla th[scope=row] { padding: 6px 0; border: 0; text-align: left; white-space: normal; overflow-wrap: anywhere; }
		.ds .ds-tabla td[data-t] { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 4px 16px; }
		.ds .ds-tabla td[data-t]::before { content: attr(data-t); font-weight: 600; }
		.ds .ds-tabla td.ds-num { font-weight: 700; }
	}
	/* WCD-UX-024, diseño nuevo: valores a la misma altura aunque el nombre ocupe dos renglones, letra de 18 px y menú en dos filas parejas */
	.wc-nueva .ds-datos > div { display: flex; flex-direction: column; }
	.wc-nueva .ds-datos:not(:has(dd:not(.ds-valor))) > div { justify-content: space-between; }
	.wc-nueva .ds label { font-size: 1rem !important; }
	@media (min-width: 1500px) { html:not([data-wc-letra="extragrande"]) .wc-nueva .ds .ds-tabla td { font-size: 1rem !important; } }
	/* Por debajo de 1500 px las ocho columnas se acercan para que el valor no quede por fuera a la derecha */
	@media (min-width: 1100px) and (max-width: 1499.98px) {
		.wc-nueva .ds .ds-tabla :is(td, th) { padding-left: .35rem !important; padding-right: .35rem !important; }
		.wc-nueva .ds .ds-tabla th { letter-spacing: 0; white-space: normal; }
		/* Con la letra más grande no caben: cada fila pasa a tarjeta, igual que en pantallas angostas */
		html[data-wc-letra="extragrande"] .wc-nueva .ds .ds-tabla, html[data-wc-letra="extragrande"] .wc-nueva .ds .ds-tabla :is(tbody, tfoot, tr, th[scope=row], td) { display: block; width: 100%; }
		html[data-wc-letra="extragrande"] .wc-nueva .ds .ds-tabla thead { position: absolute; width: 1px; height: 1px; overflow: hidden; clip-path: inset(50%); }
		html[data-wc-letra="extragrande"] .wc-nueva .ds .ds-tabla tr { margin-bottom: 12px; padding: 8px 14px; border: 1px solid var(--dl-borde, #c5d0dc); border-radius: 12px; }
		html[data-wc-letra="extragrande"] .wc-nueva .ds .ds-tabla :is(td, th[scope=row]) { padding: 6px 0; border: 0; text-align: left; white-space: normal; }
		html[data-wc-letra="extragrande"] .wc-nueva .ds .ds-tabla td[data-t] { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 4px 16px; }
		html[data-wc-letra="extragrande"] .wc-nueva .ds .ds-tabla td[data-t]::before { content: attr(data-t); font-weight: 600; }
	}
	@media (min-width: 1200px) { .wc-nueva .ds-menu { grid-template-columns: repeat(4, minmax(0, 1fr)); } }
	.ds :focus-visible { outline: 3px solid #175cd3; outline-offset: 2px; }
</style>
