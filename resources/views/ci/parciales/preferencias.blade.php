{{-- WCD-UX-005 · Preferencias de visualización y paleta Diamantes (solo en el diseño nuevo). Pensado para personas mayores:
     letra de 17 px por omisión, campos y botones de 48 px o más, foco visible, alto contraste y menos movimiento.
     Las preferencias se guardan en este navegador (localStorage "wc-pref") y se aplican antes de pintar la página.
     Decisiones y fuentes: docs/enterprise/DISENO-ACCESIBLE.md. --}}
<script nonce="{{ csp_nonce() }}">
(function () {
	var raiz = document.documentElement, pref = {};
	try { pref = JSON.parse(localStorage.getItem('wc-pref') || '{}') || {}; } catch (e) { pref = {}; }
	raiz.classList.add('wc-ui');
	raiz.setAttribute('data-wc-letra', ['normal', 'grande', 'extragrande'].indexOf(pref.letra) >= 0 ? pref.letra : 'normal');
	raiz.setAttribute('data-wc-contraste', pref.contraste === 'alto' ? 'alto' : 'normal');
	raiz.setAttribute('data-wc-movimiento', pref.movimiento === 'reducido' ? 'reducido' : 'normal');
	raiz.setAttribute('data-wc-densidad', pref.densidad === 'compacta' ? 'compacta' : 'comoda');
})();
</script>
<style nonce="{{ csp_nonce() }}">
/* ---------- Tamaño de letra: 18 px normal, 20 px grande, 22 px extragrande (en %, para que el zoom del navegador siga sirviendo) ---------- */
html.wc-ui { font-size: 112.5%; }
html.wc-ui[data-wc-letra="grande"] { font-size: 125%; }
html.wc-ui[data-wc-letra="extragrande"] { font-size: 137.5%; }
html.wc-ui body { line-height: 1.5; }
/* El menú lateral tiene ancho fijo: con letra grande, las palabras largas se parten con guion, no a la mitad */
html.wc-ui .sidebar .nav span { hyphens: auto; -webkit-hyphens: auto; overflow-wrap: normal; word-break: normal; }

/* ---------- Paleta Diamantes (tema claro). Contrastes comprobados en DISENO-ACCESIBLE.md ---------- */
html.wc-ui:not([data-tema="oscuro"]) {
	--dl-fondo: #f3f6fa;
	--dl-fondo-capas:
		radial-gradient(1000px 560px at 6% -8%, rgba(23, 92, 211, .10), transparent 62%),
		radial-gradient(820px 560px at 106% 12%, rgba(8, 127, 120, .08), transparent 60%),
		linear-gradient(180deg, #f7f9fc 0%, #eef2f7 100%);
	--dl-texto: #172b3a;
	--dl-texto-suave: #44576a;
	--dl-titulo: #102c46;
	--dl-enlace: #175cd3;
	--dl-tx-primary: #175cd3;
	--dl-tx-success: #157347;
	--dl-tx-danger: #b42318;
	--dl-tx-green: #07706a;
	--dl-borde-campo: #6b7a88;
	--dl-lateral: linear-gradient(180deg, #102c46 0%, #092038 70%, #071a2e 100%);
	--dl-barra: linear-gradient(100deg, #092038 0%, #102c46 55%, #14395b 100%);
	--dl-foco: #092038;
	--dl-foco-halo: rgba(200, 155, 60, .55);
}

/* ---------- Foco siempre visible (WCAG 2.4.7 y 2.4.13): 3 px, separado del control ---------- */
html.wc-ui :focus-visible { outline: 3px solid var(--dl-foco) !important; outline-offset: 2px !important; box-shadow: 0 0 0 6px var(--dl-foco-halo) !important; }
html.wc-ui[data-tema="oscuro"] :focus-visible { outline-color: #ffdd50 !important; }
/* Un campo o una lista con icono: el borde de foco rodea todo el campo, no un pedazo corrido */
html.wc-ui .input-group .select2-selection:focus-visible, html.wc-ui .input-group > .form-control:focus-visible { outline: 0 !important; box-shadow: none !important; }
html.wc-ui .input-group:has(.select2-selection:focus-visible, > .form-control:focus-visible) { outline: 3px solid #175cd3; outline-offset: 2px; }
html.wc-ui[data-tema="oscuro"] .input-group:has(.select2-selection:focus-visible, > .form-control:focus-visible) { outline-color: #ffdd50; }
html.wc-ui .input-group > .form-control[readonly] { padding-right: .25rem !important; }
/* Los avisos se leen igual de grandes que la pantalla */
html.wc-ui .swal-title { font-size: 1.5rem; }
html.wc-ui .swal-text { font-size: 1.125rem; }
html.wc-ui .swal-button { min-height: 3rem; padding: .6rem 1.6rem; font-size: 1.125rem; }
/* Celular muy angosto: el icono de adorno cede su lugar para que el dato se lea completo */
@media (max-width: 340px) { html.wc-ui .input-group > .input-group-prepend:not(:has(input, button)) { display: none; } }

/* ---------- Vista cómoda (inicial): campos y botones de 48 px o más, etiquetas visibles y separadas ---------- */
html.wc-ui[data-wc-densidad="comoda"] .wrapper .form-control:not(textarea),
html.wc-ui[data-wc-densidad="comoda"] .wrapper .custom-select,
html.wc-ui[data-wc-densidad="comoda"] .wrapper select.form-control { min-height: 3rem; font-size: 1rem; }
html.wc-ui[data-wc-densidad="comoda"] .wrapper .input-group-text { min-height: 3rem; }
html.wc-ui[data-wc-densidad="comoda"] .wrapper .btn:not(.btn-sm):not(.btn-xs):not(.close) { min-height: 3rem; padding-left: 1.1rem; padding-right: 1.1rem; font-size: 1rem; font-weight: 600; }
html.wc-ui[data-wc-densidad="comoda"] .wrapper .btn-lg { min-height: 3.5rem; font-size: 1.1rem; }
html.wc-ui[data-wc-densidad="comoda"] .wrapper .btn-sm { min-height: 2.5rem; }
html.wc-ui[data-wc-densidad="comoda"] .wrapper :not(.btn-group):not(.input-group-append):not(.input-group-prepend) > .btn + .btn { margin-left: .5rem; }
html.wc-ui[data-wc-densidad="comoda"] .wrapper label { font-weight: 600; margin-bottom: .35rem; color: var(--dl-texto); }
html.wc-ui[data-wc-densidad="comoda"] .wrapper .form-group { margin-bottom: 1.15rem; }
html.wc-ui[data-wc-densidad="comoda"] .wrapper .table td, html.wc-ui[data-wc-densidad="comoda"] .wrapper .table th { padding: .7rem .75rem; }
html.wc-ui[data-wc-densidad="compacta"] .wrapper .form-control:not(textarea),
html.wc-ui[data-wc-densidad="compacta"] .wrapper .btn:not(.btn-sm):not(.btn-xs):not(.close) { min-height: 2.5rem; }
/* Valores de dinero: cifras del mismo ancho y más peso */
html.wc-ui .wrapper input[data-moneda], html.wc-ui .wrapper .dl-dinero, html.wc-ui .wrapper .wc-cifra { font-variant-numeric: tabular-nums; font-weight: 700; }
/* Importes alineados (USWDS/Carbon: números a la derecha, cifras del mismo ancho, sin partir la línea) */
html.wc-ui .wrapper .table .text-right, html.wc-ui .wrapper .table .wc-importe { font-variant-numeric: tabular-nums; white-space: nowrap; }
html.wc-ui .wrapper .table td.wc-importe, html.wc-ui .wrapper .table th.wc-importe { text-align: right; }
html.wc-ui .wrapper .dl-kpi-valor { font-variant-numeric: tabular-nums; font-weight: 800; }
/* Con letra de 18 px las tarjetas de cifras de 6 por fila quedan estrechas: 3 por fila hasta pantallas muy anchas */
@media (min-width: 1200px) and (max-width: 1699.98px) {
	html.wc-ui .wrapper .dl-kpis > .col-xl-2 { flex: 0 0 33.3333%; max-width: 33.3333%; }
	html.wc-ui .wrapper .dl-tablero:has(#tablaArqueo) .col-xl-7, html.wc-ui .wrapper .dl-tablero:has(#tablaArqueo) .col-xl-5 { flex: 0 0 100%; max-width: 100%; }
}
html.wc-ui .wrapper .dl-kpis > [class*="col-"] { margin-bottom: 1rem; }
/* Arqueo en el celular: cada denominación en su renglón, con cantidad y subtotal debajo, sin deslizar la tabla (WCD-UX-020) */
@media (max-width: 575.98px) {
	html.wc-ui .wrapper #tablaArqueo, html.wc-ui .wrapper #tablaArqueo tbody, html.wc-ui .wrapper #tablaArqueo tfoot { display: block; width: 100%; }
	html.wc-ui .wrapper #tablaArqueo thead { position: absolute; width: 1px; height: 1px; overflow: hidden; clip-path: inset(50%); }
	html.wc-ui .wrapper #tablaArqueo tr { display: grid; grid-template-columns: minmax(0, 2fr) minmax(0, 3fr); align-items: center; border-top: 1px solid var(--dl-borde); }
	html.wc-ui .wrapper #tablaArqueo td, html.wc-ui .wrapper #tablaArqueo th { display: block; border: 0; padding: .4rem .35rem; }
	html.wc-ui .wrapper #tablaArqueo tr > :first-child, html.wc-ui .wrapper #tablaArqueo [colspan] { grid-column: 1 / -1; }
	html.wc-ui .wrapper #tablaArqueo tfoot tr > :nth-child(2):empty { display: none; }
	html.wc-ui .wrapper #tablaArqueo tfoot tr > .text-right { grid-column: 1 / -1; white-space: normal; }
	html.wc-ui .wrapper #tablaArqueo input { min-width: 0; width: 100%; }
}
/* Estados con icono y palabra, nunca solo color */
html.wc-ui .wrapper .badge { font-size: .9rem; padding: .4em .7em; }
/* Mensajes de error junto al campo, legibles */
html.wc-ui .wrapper .invalid-feedback, html.wc-ui .wrapper .text-danger { font-size: .95rem; font-weight: 600; }

/* ---------- Alto contraste ---------- */
html.wc-ui[data-wc-contraste="alto"] {
	--dl-texto-suave: var(--dl-texto);
	--dl-placeholder: #3f464d;
	--dl-borde: #5b6670;
	--dl-borde-campo: #1a1e21;
	--dl-superficie: var(--dl-superficie-solida);
	--dl-fondo-capas: none;
}
html.wc-ui[data-wc-contraste="alto"][data-tema="oscuro"] { --dl-placeholder: #c9d2da; --dl-borde: #8a99a6; --dl-borde-campo: #e5e9ed; }
html.wc-ui[data-wc-contraste="alto"] body::before { display: none; }
html.wc-ui[data-wc-contraste="alto"] .wrapper a:not(.btn):not(.nav-link):not(.dropdown-item) { text-decoration: underline; }
html.wc-ui[data-wc-contraste="alto"] .card, html.wc-ui[data-wc-contraste="alto"] .wc-aut, html.wc-ui[data-wc-contraste="alto"] .wc-pet { border: 2px solid var(--dl-borde) !important; backdrop-filter: none !important; }
html.wc-ui[data-wc-contraste="alto"] .wrapper .form-control { border-width: 2px; }

/* ---------- Menos movimiento (también si el sistema lo pide) ---------- */
html.wc-ui[data-wc-movimiento="reducido"] *, html.wc-ui[data-wc-movimiento="reducido"] *::before, html.wc-ui[data-wc-movimiento="reducido"] *::after {
	animation-duration: .01ms !important; animation-iteration-count: 1 !important; transition-duration: .01ms !important; scroll-behavior: auto !important; }

/* ---------- Panel "Ver" de la barra superior ---------- */
.wc-pref-boton { display: inline-flex !important; align-items: center; gap: 6px; font-weight: 700; }
.wc-pref-boton .wc-pref-aa { font-size: 1.05rem; line-height: 1; }
/* En el celular la barra debe caber en una línea con letra de 18 px: el tema claro/oscuro ya está dentro de "Ver" */
@media (max-width: 575.98px) {
	html.wc-ui .topnavbar .navbar-nav > .dl-tema { display: none !important; }
	html.wc-ui .topnavbar .navbar-nav > .nav-item > .nav-link { padding-left: .4rem; padding-right: .4rem; }
}
@media (max-width: 767.98px) { .wc-pref-boton .wc-pref-texto { position: absolute; width: 1px; height: 1px; overflow: hidden; clip: rect(0 0 0 0); white-space: nowrap; } }
.wc-pref { width: min(560px, calc(100vw - 24px)); max-height: calc(100vh - 32px); border: 0; border-radius: 18px; padding: 0;
	background: var(--dl-superficie-solida); color: var(--dl-texto); box-shadow: var(--dl-sombra-alta); }
.wc-pref::backdrop { background: var(--dl-backdrop, rgba(0, 31, 61, .42)); }
.wc-pref-cabeza { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 18px 22px; border-bottom: 1px solid var(--dl-borde); }
.wc-pref-cabeza h2 { margin: 0; font-size: 1.25rem; font-weight: 800; color: var(--dl-titulo); }
.wc-pref-cuerpo { padding: 8px 22px 6px; overflow: auto; }
.wc-pref fieldset { margin: 14px 0; }
.wc-pref legend { font-size: 1rem; font-weight: 700; margin-bottom: 8px; color: var(--dl-texto); }
.wc-pref-opciones { display: grid; grid-template-columns: repeat(auto-fit, minmax(140px, 1fr)); gap: 8px; }
.wc-pref-opciones label { position: relative; display: flex; align-items: center; gap: 10px; min-height: 52px; margin: 0; padding: 10px 14px;
	border: 2px solid var(--dl-borde); border-radius: 12px; cursor: pointer; font-weight: 600; }
.wc-pref-opciones input { width: 22px; height: 22px; flex: none; accent-color: #175cd3; }
.wc-pref-opciones label:has(input:checked) { border-color: #175cd3; background: rgba(23, 92, 211, .08); }
.wc-pref-pie { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 10px; padding: 14px 22px 18px; border-top: 1px solid var(--dl-borde); }
.wc-pref-pie small { color: var(--dl-texto-suave); flex: 1 1 220px; align-self: center; }
</style>
<script nonce="{{ csp_nonce() }}">
// Marca como importe las celdas de tabla que solo tienen un valor en pesos, para alinearlas a la derecha
document.addEventListener('DOMContentLoaded', function () {
	var marcar = function (raiz) { (raiz.querySelectorAll ? raiz : document).querySelectorAll('.wrapper .table td, .wrapper .table tfoot th').forEach(function (c) {
		if (!c.classList.contains('wc-importe') && /^\s*-?\$\s?-?[\d.,]+\s*$/.test(c.textContent)) { c.classList.add('wc-importe'); } }); };
	marcar(document);
	if (window.MutationObserver) { new MutationObserver(function () { marcar(document); }).observe(document.body, { childList: true, subtree: true }); }
});
</script>

{{-- Panel de preferencias: se abre con el botón "Ver" de la barra superior (menu.blade.php) --}}
<dialog class="wc-pref" id="wc-pref" aria-labelledby="wc-pref-titulo">
	<form method="dialog">
		<div class="wc-pref-cabeza">
			<h2 id="wc-pref-titulo"><i class="fa fa-universal-access" aria-hidden="true"></i> Cómo quiere ver WolfCore</h2>
			<button type="submit" class="btn btn-outline-secondary" aria-label="Cerrar preferencias"><i class="fa fa-xmark" aria-hidden="true"></i> Cerrar</button>
		</div>
		<div class="wc-pref-cuerpo">
			@foreach (array(
				'letra' => array('Tamaño de la letra', array('normal' => 'Normal', 'grande' => 'Grande', 'extragrande' => 'Extragrande')),
				'tema' => array('Colores', array('claro' => 'Claro', 'oscuro' => 'Oscuro')),
				'contraste' => array('Contraste', array('normal' => 'Normal', 'alto' => 'Alto contraste')),
				'densidad' => array('Espacio entre elementos', array('comoda' => 'Vista cómoda', 'compacta' => 'Vista compacta')),
				'movimiento' => array('Animaciones', array('normal' => 'Normales', 'reducido' => 'Reducir movimiento')),
			) as $clave => $grupo)
				<fieldset>
					<legend>{{ $grupo[0] }}</legend>
					<div class="wc-pref-opciones">
						@foreach ($grupo[1] as $valor => $texto)
							<label><input type="radio" name="wc-pref-{{ $clave }}" value="{{ $valor }}" data-wc-pref="{{ $clave }}"> {{ $texto }}</label>
						@endforeach
					</div>
				</fieldset>
			@endforeach
		</div>
		<div class="wc-pref-pie">
			<small>Se guarda en este computador. Recomendado: letra normal, colores claros y vista cómoda.</small>
			<button type="button" class="btn btn-outline-primary" data-wc-pref-restablecer><i class="fa fa-rotate-left" aria-hidden="true"></i> Volver a lo recomendado</button>
		</div>
	</form>
</dialog>
<script nonce="{{ csp_nonce() }}">
(function () {
	var raiz = document.documentElement, dialogo = document.getElementById('wc-pref');
	if (!dialogo) { return; }
	var ATRIBUTO = { letra: 'data-wc-letra', contraste: 'data-wc-contraste', densidad: 'data-wc-densidad', movimiento: 'data-wc-movimiento' };
	function leer() { try { return JSON.parse(localStorage.getItem('wc-pref') || '{}') || {}; } catch (e) { return {}; } }
	function actual(clave) { return clave === 'tema' ? (raiz.getAttribute('data-tema') === 'oscuro' ? 'oscuro' : 'claro') : raiz.getAttribute(ATRIBUTO[clave]); }
	function marcar() { dialogo.querySelectorAll('[data-wc-pref]').forEach(function (r) { r.checked = actual(r.getAttribute('data-wc-pref')) === r.value; }); }
	function aplicar(clave, valor) {
		if (clave === 'tema') { raiz.setAttribute('data-tema', valor); try { localStorage.setItem('dl-tema', valor); } catch (e) {} return; }
		var pref = leer(); pref[clave] = valor; raiz.setAttribute(ATRIBUTO[clave], valor);
		try { localStorage.setItem('wc-pref', JSON.stringify(pref)); } catch (e) {}
	}
	dialogo.addEventListener('change', function (e) { var r = e.target; if (r && r.getAttribute('data-wc-pref')) { aplicar(r.getAttribute('data-wc-pref'), r.value); } });
	dialogo.querySelector('[data-wc-pref-restablecer]').addEventListener('click', function () {
		aplicar('letra', 'normal'); aplicar('contraste', 'normal'); aplicar('densidad', 'comoda'); aplicar('movimiento', 'normal'); aplicar('tema', 'claro'); marcar();
	});
	document.addEventListener('click', function (e) {
		var b = e.target && e.target.closest ? e.target.closest('[data-wc-pref-abrir]') : null;
		if (!b) { return; }
		e.preventDefault(); marcar();
		if (dialogo.showModal) { dialogo.showModal(); } else { dialogo.setAttribute('open', ''); }
	});
})();
</script>
