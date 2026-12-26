{{-- WCD-UX-018: acabados comunes a todas las pantallas del diseño nuevo (solo con la cookie wc_interfaz=nueva): nada cortado,
     encimado ni desalineado con letra de 18 px, y botones con icono y palabra. No cambia datos ni formularios. --}}
<style nonce="{{ csp_nonce() }}">
/* ---------- Asistente: siempre en la barra superior, con su nombre cuando cabe ---------- */
@media (min-width: 1500px) {
	.wc-nueva .dl-barra-der .wc-ai-boton { width: auto; padding: 0 1rem; font-size: 1rem; }
	.wc-nueva .dl-barra-der .wc-ai-boton > span { position: static; width: auto; height: auto; overflow: visible; clip-path: none; }
}

/* ---------- Encabezado de tarjeta: icono y título juntos, herramientas a la derecha ---------- */
.wc-nueva .card-header > a.float-right { margin-left: .25rem; }
.wc-nueva .card-header > :not(a) + a.float-right { margin-left: auto; }
.wc-nueva .card-header > strong:first-of-type { flex: 1 1 45%; min-width: 0; text-align: left; }
/* Encabezado de los informes: empresa, nombre del informe y fechas en tres columnas (quedaban pegados a la izquierda) */
.wc-nueva .card-header:has(> p ~ p) { display: grid !important; grid-template-columns: auto 1fr auto; align-items: center; gap: .5rem 1.5rem; }
.wc-nueva .card-header:has(> p ~ p)::before, .wc-nueva .card-header:has(> p ~ p)::after { content: none !important; display: none !important; }
.wc-nueva .card-header:has(> p ~ p) > p { margin: 0; }
.wc-nueva .card-header > p:not(:has(*)):empty, .wc-nueva .card-header:has(> p ~ p) > p:nth-of-type(n+4) { display: none; }
@media (max-width: 767.98px) { .wc-nueva .card-header:has(> p ~ p) { grid-template-columns: 1fr; } .wc-nueva .card-header:has(> p ~ p) > p { text-align: center !important; } }

/* ---------- Campos: misma altura para listas y cajas, y fechas completas ---------- */
html.wc-ui[data-wc-densidad="comoda"] .wrapper .content-wrapper input.form-control:not([type="file"]):not([type="color"]):not([type="range"]) { height: 3rem; padding-top: .25rem; padding-bottom: .25rem; }
html.wc-ui[data-wc-densidad="comoda"] .wrapper .content-wrapper .select2-container--dl .select2-selection--single { min-height: 3rem; display: flex; align-items: center; }
html.wc-ui[data-wc-densidad="comoda"] .wrapper .content-wrapper .select2-container--dl .select2-selection--single .select2-selection__rendered { flex: 1 1 auto; min-width: 0; }
.wc-nueva .content-wrapper input[type="date"].form-control { padding-left: .6rem; padding-right: .5rem; }
@media (min-width: 768px) {
	/* Columnas de 1 o 2 doceavos: la fecha necesita unos 11 rem; la fila sigue en el renglón siguiente si hace falta */
	.wc-nueva .content-wrapper .row > [class*="col-md-1"]:has(> input[type="date"]), .wc-nueva .content-wrapper .row > [class*="col-md-2"]:has(> input[type="date"]) { flex: 0 0 12rem; max-width: 12rem; }
}
@media (max-width: 575.98px) {
	.wc-nueva .content-wrapper :is(.row, .form-row) > .col-6:has(> input[type="date"], > input[type="month"]) { flex: 0 0 100%; max-width: 100%; }
	/* Rango de fechas: una debajo de la otra */
	.wc-nueva .content-wrapper .input-group:has(> input[type="date"] ~ input[type="date"]) { height: auto; flex-wrap: wrap; row-gap: .5rem; }
	.wc-nueva .content-wrapper .input-group:has(> input[type="date"] ~ input[type="date"]) > input[type="date"] { flex: 1 1 calc(100% - 4rem); }
}

/* ---------- Botones: al pasar a otro renglón quedan alineados a la izquierda ---------- */
@media (max-width: 767.98px) {
	html.wc-ui[data-wc-densidad] .wc-nueva .wrapper .content-wrapper :not(.btn-group):not(.input-group-append):not(.input-group-prepend):not(.card-footer):not(.dl-acciones):not(td):not(.dt-buttons):not(.dl-fechas-grid) > .btn:has(+ .btn),
	html.wc-ui[data-wc-densidad] .wc-nueva .wrapper .content-wrapper :not(.btn-group):not(.input-group-append):not(.input-group-prepend):not(.card-footer):not(.dl-acciones):not(td):not(.dt-buttons):not(.dl-fechas-grid) > .btn + .btn { margin: .25rem .5rem .25rem 0 !important; }
}
.wc-nueva .dl-fechas-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(10.5rem, 1fr)); gap: .6rem; }
.wc-nueva .wrapper .dl-fechas-grid > .btn.btn { margin: 0 !important; white-space: nowrap; }

.wc-nueva .modal-footer { flex-wrap: wrap; gap: .5rem; }
.wc-nueva .modal-footer > * { margin: 0 !important; }
/* Tipos de artículo del inventario: en columnas parejas (antes cada renglón arrancaba en un punto distinto) */
.wc-nueva #opcionInventario { display: grid; grid-template-columns: repeat(auto-fill, minmax(10.5rem, 1fr)); gap: .5rem .75rem; }
.wc-nueva #opcionInventario > .form-check-inline { margin: 0; }

/* ---------- Tablas ---------- */
/* Barra de botones de la tabla: separados y con borde propio (en grupo se partían a la mitad al bajar de renglón) */
.wc-nueva .dt-buttons.btn-group { display: flex; flex-wrap: wrap; justify-content: flex-start; gap: .5rem; margin: 0 0 .75rem; }
.wc-nueva .dt-buttons.btn-group > .btn { flex: 0 1 auto; margin: 0 !important; border-radius: 12px !important; font-size: .95rem; }
/* Flechas de orden: espacio propio a la derecha del título */
.wc-nueva.wc-nueva .wrapper table.dataTable thead > tr > th[class*="sorting"]:not(.sorting_disabled) { padding-right: 2.1rem !important; }
/* La última columna, si tiene botones, queda siempre a la vista aunque la tabla sea más ancha que la pantalla */
@media (min-width: 768px) {
	.wc-nueva .table-responsive .table > tbody > tr > td:last-child:has(> .btn, > button, > .btn-group) { position: sticky; right: 0; z-index: 1; white-space: nowrap;
		background: var(--dl-superficie-solida); box-shadow: -8px 0 10px -10px rgba(8, 31, 61, .45); }
	.wc-nueva .table-responsive .table:has(> tbody > tr > td:last-child > :is(.btn, button, .btn-group)) > thead th:last-child { right: 0; z-index: 3; }
}
.wc-nueva .dataTables_info { white-space: normal !important; }
.wc-deslice { display: flex; align-items: center; gap: .5rem; margin: .25rem 0 .5rem; color: var(--dl-texto-suave); font-size: .9rem; }
.wc-deslice[hidden] { display: none; }
</style>
<script nonce="{{ csp_nonce() }}">
(function () {
	/** Botones de solo icono en filtros y barras de tabla: se les escribe el nombre que ya tienen para el lector de pantalla. */
	function nombrar() {
		document.querySelectorAll('.content-wrapper .dt-buttons .btn, .content-wrapper form > .row .btn, .content-wrapper form .form-row .btn').forEach(function (b) {
			if (b.textContent.trim() || b.closest('.input-group, td, .modal') || b.querySelector('.wc-nombre')) { return; }
			var nombre = b.getAttribute('aria-label') || b.getAttribute('title') || b.getAttribute('data-original-title'); if (!nombre) { return; }
			var s = document.createElement('span'); s.className = 'wc-nombre'; s.textContent = ' ' + nombre;
			b.appendChild(s); b.style.whiteSpace = 'nowrap';
			var columna = b.parentNode.closest('[class*="col-md-1"]'); if (columna) { columna.style.flex = '0 0 auto'; columna.style.maxWidth = '100%'; }
		});
	}
	/** Aviso sobre las tablas que no caben a lo ancho: si no, parece que terminan en la última columna visible. */
	function avisarAncho() {
		document.querySelectorAll('.content-wrapper .table-responsive, .content-wrapper .dataTables_scrollBody').forEach(function (caja) {
			var destino = caja.closest('.dataTables_scroll') || caja, aviso = destino.previousElementSibling;
			if (!aviso || !aviso.classList.contains('wc-deslice')) {
				if (caja.scrollWidth <= caja.clientWidth + 8 || !caja.clientWidth) { return; }
				aviso = document.createElement('p'); aviso.className = 'wc-deslice';
				aviso.innerHTML = '<i class="fa fa-arrows-left-right" aria-hidden="true"></i> Deslice la tabla hacia los lados para ver todas las columnas.';
				destino.parentNode.insertBefore(aviso, destino);
			}
			aviso.hidden = caja.scrollWidth <= caja.clientWidth + 8;
		});
	}
	function repasar() { nombrar(); avisarAncho(); }
	document.addEventListener('DOMContentLoaded', function () {
		repasar();
		if (window.jQuery) { jQuery(document).on('init.dt draw.dt shown.bs.tab shown.bs.collapse', function () { setTimeout(repasar, 0); }); }
		window.addEventListener('load', repasar);
		var espera; window.addEventListener('resize', function () { clearTimeout(espera); espera = setTimeout(avisarAncho, 150); });
	});
})();
</script>
