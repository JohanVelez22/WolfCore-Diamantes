{{-- WCD-AI-001: panel de Diamantes AI (solo consulta) en la vista previa del diseño nuevo.
     Pregunta a GET diamantes_ai/consulta; todo el texto se pinta con textContent (nunca HTML de la respuesta). --}}
@php
	$aiAdmin = app(App\Support\CodeIgniter\SesionCi::class)->get('admin') === 't';
@endphp
{{-- WCD-UX-038: burbuja en forma de diamante. Mismo comportamiento que el asistente de WolfCore Dev: se arrastra, se pone
     traslúcida sobre lo que haya debajo y, sobre un botón o un campo, el clic pasa a lo de abajo. --}}
<svg width="0" height="0" style="position:absolute" aria-hidden="true" focusable="false">
	<symbol id="wc-ai-gema" viewBox="0 0 64 64">
		<g stroke-linejoin="round" stroke-width="1.2">
			<path d="M18 11 6 26h15z" fill="#8fdcec" stroke="#8fdcec"/><path d="M18 11h14L21 26z" fill="#d9f5fb" stroke="#d9f5fb"/>
			<path d="M32 11 21 26h22z" fill="#a9e6f3" stroke="#a9e6f3"/><path d="M32 11h14l-3 15z" fill="#d9f5fb" stroke="#d9f5fb"/>
			<path d="M46 11l12 15H43z" fill="#6fcbe0" stroke="#6fcbe0"/>
			<path d="M6 26h15l11 32z" fill="#1f86c9" stroke="#1f86c9"/><path d="M58 26H43L32 58z" fill="#0f4a86" stroke="#0f4a86"/>
			<path d="M21 26h22L32 58z" fill="#1766b0" stroke="#1766b0"/>
		</g>
	</symbol>
</svg>
<div class="wc-ai-flota" id="wc-ai-flota">
	<button type="button" class="wc-ai-boton" id="wc-ai-abrir" aria-haspopup="dialog" aria-controls="wc-ai-panel" aria-expanded="false" aria-describedby="wc-ai-mover">
		<svg class="wc-ai-gema" viewBox="0 0 64 64" aria-hidden="true" focusable="false">
			<use href="#wc-ai-gema"/>
			<g id="wc-ai-ojos" fill="#fff"><rect x="23.6" y="29.5" width="5.4" height="9" rx="2.7"/><rect x="35" y="29.5" width="5.4" height="9" rx="2.7"/></g>
		</svg>
		<span class="wc-ai-etiqueta">Diamantes AI</span>
		<span class="wc-ai-toque" id="wc-ai-toque" aria-hidden="true">@for ($i = 0; $i < 25; $i++)<i></i>@endfor</span>
	</button>
	<span class="sr-only" id="wc-ai-mover">Se puede mover con las flechas del teclado o arrastrándolo.</span>
</div>
<section class="wc-ai-panel" id="wc-ai-panel" role="dialog" aria-modal="false" aria-labelledby="wc-ai-titulo" hidden data-url="{!! base_url('diamantes_ai/consulta') !!}">
	<header class="wc-ai-cabecera">
		<span class="wc-ai-insignia" aria-hidden="true"><svg viewBox="0 0 64 64" width="32" height="32"><use href="#wc-ai-gema"/><g fill="#fff"><rect x="23.6" y="29.5" width="5.4" height="9" rx="2.7"/><rect x="35" y="29.5" width="5.4" height="9" rx="2.7"/></g></svg></span>
		<div>
			<h2 id="wc-ai-titulo">Diamantes AI</h2>
			<p>Solo consulta · usa sus permisos · no hace operaciones</p>
		</div>
		<button type="button" class="wc-ai-cerrar" id="wc-ai-cerrar" aria-label="Cerrar Diamantes AI"><em class="fa fa-xmark" aria-hidden="true"></em></button>
	</header>
	<div class="wc-ai-conversacion" id="wc-ai-conversacion" aria-live="polite">
		<div class="wc-ai-mensaje wc-ai-de-ia">
			<p>Hola. Puedo decirle la caja, los contratos y las renovaciones {{ $aiAdmin ? 'de cada sucursal' : 'de esta sucursal' }} por fechas, qué contratos vencen y cómo está el almacén. También busco un cliente o un contrato y explico pasos de los manuales.</p>
			<p>Si lo quiere en archivo, escriba "en Excel", "en PDF" o "en TXT".</p>
		</div>
		<div class="wc-ai-sugerencias" id="wc-ai-sugerencias">
			@if ($aiAdmin)
			<button type="button" data-pregunta="Caja de hoy de todas las sucursales">Caja por sucursal</button>
			<button type="button" data-pregunta="¿Cuántos contratos y renovaciones hizo cada sucursal este mes?">Contratos y renovaciones</button>
			@else
			<button type="button" data-pregunta="¿Cuál es el saldo en caja?">Saldo en caja</button>
			<button type="button" data-pregunta="¿Cuántos contratos y renovaciones hicimos ayer?">Contratos de ayer</button>
			@endif
			<button type="button" data-pregunta="¿Cuántos contratos vencen esta semana?">Vencen esta semana</button>
			<button type="button" data-pregunta="¿Cómo renuevo un contrato?">Cómo renovar</button>
			<button type="button" data-pregunta="¿Cómo hago el cierre de caja?">Cierre de caja</button>
		</div>
	</div>
	<form class="wc-ai-formulario" id="wc-ai-formulario" autocomplete="off">
		<label class="sr-only" for="wc-ai-pregunta">Pregunta para Diamantes AI</label>
		<input id="wc-ai-pregunta" type="text" maxlength="200" placeholder="Escriba su pregunta…" required>
		<button type="submit" aria-label="Preguntar"><em class="fa fa-paper-plane" aria-hidden="true"></em></button>
	</form>
	<p class="wc-ai-pie" id="wc-ai-pie">Responde con los datos del sistema, sin conexión externa. Cada consulta queda registrada.</p>
</section>
<style nonce="{{ csp_nonce() }}">
/* Por debajo de las ventanas de confirmación (1040 en adelante): nunca tapa una */
.wc-ai-flota { position: fixed; right: 20px; bottom: 20px; z-index: 1035; width: 60px; height: 60px; pointer-events: none; transition: opacity .18s ease; }
.wc-ai-boton { position: relative; display: block; width: 60px; height: 60px; padding: 0; border: 0; border-radius: 18px; background: transparent; cursor: grab; touch-action: none;
	-webkit-user-select: none; user-select: none; filter: drop-shadow(0 0 5px rgba(34, 190, 220, .5)) drop-shadow(0 3px 5px rgba(8, 31, 61, .4)); transition: transform .18s ease, filter .18s ease; }
.wc-ai-gema { display: block; width: 60px; height: 60px; pointer-events: none; }
#wc-ai-ojos { transition: transform .12s ease-out; }
.wc-ai-boton:hover, .wc-ai-boton:focus-visible { transform: scale(1.06); }
.wc-ai-boton:focus { outline: 0; }
.wc-ai-boton:focus-visible { outline: 3px solid var(--dl-primary, #175cd3); outline-offset: 1px; box-shadow: 0 0 0 3px #fff inset; }
.wc-ai-agarrado .wc-ai-boton { transform: scale(1.1); cursor: grabbing; filter: drop-shadow(0 0 11px rgba(34, 190, 220, .95)) drop-shadow(0 3px 5px rgba(8, 31, 61, .4)); }
/* Traslúcida: sobre un cuadro, sobre un botón o campo, y casi transparente sobre texto para que se lea */
.wc-ai-flota.wc-ai-sobre { opacity: .4; }
.wc-ai-flota.wc-ai-sobre-control { opacity: .25; }
.wc-ai-flota.wc-ai-sobre-texto { opacity: .15; }
/* Sin ratón no hay cómo devolverle el color al acercarse: queda un poco más visible */
@media (hover: none) { .wc-ai-flota.wc-ai-sobre-control, .wc-ai-flota.wc-ai-sobre-texto { opacity: .35; } }
/* Zona que recibe el clic: 25 cuadros; se apagan solo los que están encima de un control */
.wc-ai-toque { position: absolute; inset: 0; display: grid; grid-template: repeat(5, 1fr) / repeat(5, 1fr); }
.wc-ai-toque i { pointer-events: auto; }
.wc-ai-toque i.wc-ai-pasa { pointer-events: none; }
.wc-ai-despierto .wc-ai-toque i { pointer-events: auto; }
.wc-ai-etiqueta { position: absolute; top: 50%; right: calc(100% + 8px); transform: translateY(-50%); padding: 8px 14px; border-radius: 999px; white-space: nowrap; font-size: 1rem; font-weight: 700;
	color: #fff; background: var(--dl-azul-900, #0b2440); opacity: 0; pointer-events: none; transition: opacity .15s ease; }
.wc-ai-izquierda .wc-ai-etiqueta { right: auto; left: calc(100% + 8px); }
.wc-ai-boton:hover .wc-ai-etiqueta, .wc-ai-boton:focus-visible .wc-ai-etiqueta { opacity: 1; }
.wc-ai-agarrado .wc-ai-etiqueta.wc-ai-etiqueta, .wc-ai-boton[aria-expanded="true"] .wc-ai-etiqueta.wc-ai-etiqueta { opacity: 0; }
@media (prefers-reduced-motion: reduce) { .wc-ai-flota, .wc-ai-boton, #wc-ai-ojos, .wc-ai-etiqueta { transition: none; } }
.wc-ai-panel { position: fixed; right: 20px; bottom: 90px; z-index: 1036; display: flex; flex-direction: column; width: min(420px, calc(100vw - 24px));
	height: min(620px, calc(100vh - 120px)); border-radius: 22px; overflow: hidden; background: var(--dl-superficie-solida, #fff); color: var(--dl-texto, #1b2430);
	border: 1px solid var(--dl-borde, #d9e0e8); box-shadow: 0 24px 60px rgba(8, 31, 61, .30); }
.wc-ai-panel[hidden] { display: none; }
.wc-ai-cabecera { display: flex; align-items: center; gap: 12px; padding: 14px 14px 14px 16px; color: #fff;
	background: linear-gradient(135deg, var(--dl-azul-700, #12406e), var(--dl-azul-900, #0b2440)); }
.wc-ai-cabecera h2 { margin: 0; font-size: 1.05rem; font-weight: 800; color: #fff; }
.wc-ai-cabecera p { margin: 0; font-size: .8rem; color: rgba(255, 255, 255, .85); }
.wc-ai-insignia { display: grid; place-items: center; width: 38px; height: 38px; border-radius: 12px; background: rgba(255, 255, 255, .14); color: var(--dl-oro-300, #ffdd50); }
.wc-ai-cerrar { margin-left: auto; width: 40px; height: 40px; border: 0; border-radius: 12px; background: rgba(255, 255, 255, .12); color: #fff; }
.wc-ai-conversacion { flex: 1 1 auto; overflow-y: auto; padding: 16px; display: flex; flex-direction: column; gap: 10px; }
.wc-ai-mensaje { max-width: 92%; padding: 10px 14px; border-radius: 16px; line-height: 1.45; font-size: .9375rem; }
.wc-ai-mensaje p { margin: 0; }
.wc-ai-mensaje ul { margin: 8px 0 0; padding-left: 18px; }
.wc-ai-mensaje li + li { margin-top: 4px; }
.wc-ai-de-ia { align-self: flex-start; background: var(--dl-superficie-2, #eef2f6); border-bottom-left-radius: 6px; }
.wc-ai-de-usuario { align-self: flex-end; background: var(--dl-azul-700, #12406e); color: #fff; border-bottom-right-radius: 6px; }
.wc-ai-fuente { display: block; margin-top: 6px; font-size: .75rem; opacity: .75; }
.wc-ai-sugerencias { display: flex; flex-wrap: wrap; gap: 8px; }
.wc-ai-sugerencias button { min-height: 36px; padding: 0 12px; border-radius: 999px; border: 1px solid var(--dl-borde, #d9e0e8); background: transparent; color: inherit; font-size: .85rem; font-weight: 600; }
.wc-ai-archivos { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 10px; }
.wc-ai-archivos span { flex: 1 0 100%; font-weight: 700; }
.wc-ai-archivos a { display: inline-flex; align-items: center; gap: 6px; min-height: 48px; padding: 0 14px; border-radius: 12px; border: 2px solid currentColor; color: inherit; font-weight: 700; }
.wc-ai-mensaje p + p { margin-top: 6px; }
.wc-ai-formulario { display: flex; gap: 8px; padding: 12px; border-top: 1px solid var(--dl-borde, #d9e0e8); }
.wc-ai-formulario input { flex: 1 1 auto; min-width: 0; min-height: 46px; padding: 0 14px; border-radius: 14px; border: 1px solid var(--dl-borde-campo, #b9c4d0); background: var(--dl-campo, #fff); color: inherit; font-size: 1rem; }
.wc-ai-formulario button { width: 46px; border: 0; border-radius: 14px; background: var(--dl-azul-700, #12406e); color: #fff; }
.wc-ai-pie { margin: 0; padding: 0 14px 12px; font-size: .75rem; color: var(--dl-texto-suave, #5b6878); }
[data-tema="oscuro"] .wc-ai-de-ia { background: rgba(255, 255, 255, .07); }
@media (max-width: 767.98px) {
	.wc-ai-flota { right: 14px; bottom: 92px; }
	.wc-ai-flota:has(.wc-ai-boton[aria-expanded="true"]) { display: none; }
	.wc-ai-panel { right: 8px; left: 8px; bottom: 84px; width: auto; height: calc(100vh - 160px); height: calc(100dvh - 160px); }
}
@media print { .wc-ai-flota, .wc-ai-panel { display: none !important; } }
</style>
<script nonce="{{ csp_nonce() }}">
(function () {
	var abrir = document.getElementById('wc-ai-abrir'), panel = document.getElementById('wc-ai-panel');
	if (!abrir || !panel) { return; }
	var cerrar = document.getElementById('wc-ai-cerrar'), formulario = document.getElementById('wc-ai-formulario');
	var campo = document.getElementById('wc-ai-pregunta'), conversacion = document.getElementById('wc-ai-conversacion');
	var pie = document.getElementById('wc-ai-pie');
	function mostrar(visible) {
		panel.hidden = !visible; abrir.setAttribute('aria-expanded', visible ? 'true' : 'false');
		if (visible) { ubicarPanel(); campo.focus(); } else { abrir.focus(); }
	}
	function mensaje(clase) {
		var div = document.createElement('div'); div.className = 'wc-ai-mensaje ' + clase;
		conversacion.appendChild(div); conversacion.scrollTop = conversacion.scrollHeight; return div;
	}
	function pintar(div, r) {
		div.textContent = '';
		var p = document.createElement('p'); p.textContent = r.texto || 'Sin respuesta.'; div.appendChild(p);
		if (r.puntos && r.puntos.length) {
			var ul = document.createElement('ul');
			r.puntos.forEach(function (punto) {
				var li = document.createElement('li');
				if (punto.url && /^https?:\/\//.test(punto.url)) {
					var a = document.createElement('a'); a.href = punto.url; a.textContent = punto.texto; li.appendChild(a);
				} else { if (punto.titulo) { var t = document.createElement('strong'); t.textContent = punto.titulo; li.appendChild(t); if (punto.texto) { li.appendChild(document.createElement('br')); } }
					li.appendChild(document.createTextNode(punto.texto)); }
				ul.appendChild(li);
			});
			div.appendChild(ul);
		}
		if (r.archivos && r.archivos.length) {
			var caja = document.createElement('div'); caja.className = 'wc-ai-archivos'; caja.setAttribute('role', 'group'); caja.setAttribute('aria-label', 'Descargar la respuesta');
			var rotulo = document.createElement('span'); rotulo.textContent = 'Descargar en:'; caja.appendChild(rotulo);
			r.archivos.forEach(function (archivo) {
				var b = document.createElement('a'), icono = document.createElement('em'); b.href = archivo.url; b.setAttribute('download', ''); b.setAttribute('aria-label', 'Descargar en ' + archivo.nombre);
				icono.className = 'fa fa-download'; icono.setAttribute('aria-hidden', 'true'); b.appendChild(icono); b.appendChild(document.createTextNode(' ' + archivo.nombre));
				caja.appendChild(b); if (r.descargar === archivo.formato) { setTimeout(function () { b.click(); }, 0); }
			});
			div.appendChild(caja);
		}
		if (r.proveedor) { var f = document.createElement('small'); f.className = 'wc-ai-fuente'; f.textContent = 'Fuente: datos del sistema con sus permisos · ' + r.proveedor; div.appendChild(f); }
		// Una respuesta larga se lee desde el principio
		conversacion.scrollTop += div.getBoundingClientRect().top - conversacion.getBoundingClientRect().top - 8;
	}
	function preguntar(texto) {
		texto = (texto || '').trim(); if (texto.length < 2) { return; }
		mensaje('wc-ai-de-usuario').textContent = texto;
		var respuesta = mensaje('wc-ai-de-ia'); respuesta.textContent = 'Consultando…';
		fetch(panel.getAttribute('data-url') + '?q=' + encodeURIComponent(texto), { headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }, credentials: 'same-origin' })
			.then(function (r) { if (!r.ok) { throw new Error(r.status); } return r.json(); })
			.then(function (r) { pintar(respuesta, r); })
			.catch(function () { pintar(respuesta, { texto: 'No se pudo consultar. Revise la conexión o vuelva a iniciar sesión.' }); });
	}

	// ---------- Burbuja (WCD-UX-038) ----------
	var flota = document.getElementById('wc-ai-flota'), ojos = document.getElementById('wc-ai-ojos'), cuadros = document.getElementById('wc-ai-toque').children;
	var TAMANO = 60, BORDE = 8, LLAVE = 'wc-ai-lugar', angosta = window.matchMedia('(max-width: 767.98px)');
	var CONTROLES = 'button, a[href], input, select, textarea, summary, label, [role="button"], [role="switch"], [role="tab"], [role="menuitem"], [role="checkbox"], [role="radio"], .select2-selection, [data-toggle]';
	var derecha = 20, abajo = 20, propio = false, arrastre = null, ignorarClic = false, enUso = false, conTeclado = false, despierto = false, reloj = null, espera = null;

	function ancho() { return document.documentElement.clientWidth; }
	function colocar(d, a) {
		var barra = document.querySelector('.wc-barra-movil'), caja = barra ? barra.getBoundingClientRect() : null;
		var minimo = caja && caja.height ? Math.max(BORDE, window.innerHeight - caja.top + BORDE) : BORDE;
		derecha = Math.max(BORDE, Math.min(d, ancho() - TAMANO - BORDE));
		abajo = Math.max(minimo, Math.min(a, window.innerHeight - TAMANO - BORDE));
		flota.style.right = derecha + 'px'; flota.style.bottom = abajo + 'px';
		flota.classList.toggle('wc-ai-izquierda', derecha > ancho() / 2);
	}
	/** Mientras nadie la mueva, sale en la esquina, por encima de la barra de Guardar o Confirmar si la pantalla tiene una. */
	function lugarInicial() {
		var alto = 0;
		document.querySelectorAll('.card-footer[class*="bg-"], .rm-barra').forEach(function (b) {
			if (b.offsetHeight && getComputedStyle(b).position === 'sticky') { alto = Math.max(alto, b.offsetHeight); }
		});
		return { d: angosta.matches ? 14 : 20, a: alto && alto < window.innerHeight / 3 ? alto + 16 : 20 };
	}
	function guardarLugar() { propio = true; try { localStorage.setItem(LLAVE, JSON.stringify({ d: derecha, a: abajo })); } catch (e) {} }
	function ubicar() {
		var l = null; try { l = JSON.parse(localStorage.getItem(LLAVE)); } catch (e) {}
		propio = !!l && isFinite(l.d) && isFinite(l.a); if (!propio) { l = lugarInicial(); }
		colocar(+l.d, +l.a);
	}
	/** El panel se abre hacia donde hay sitio; en el celular ocupa el ancho (lo fija el estilo). */
	function ubicarPanel() {
		['left', 'right', 'top', 'bottom', 'height'].forEach(function (p) { panel.style[p] = ''; });
		if (angosta.matches) { return; }
		var b = flota.getBoundingClientRect(), barra = document.querySelector('.topnavbar-wrapper'), alto = window.innerHeight;
		var techo = Math.max(BORDE, barra ? barra.getBoundingClientRect().bottom + BORDE : BORDE), w = panel.offsetWidth;
		var arriba = b.top - 10 - techo, debajo = alto - BORDE - b.bottom - 10, h = Math.min(620, Math.max(arriba, debajo)), x = b.right - w, y;
		if (h >= 360) { y = arriba >= debajo ? b.top - 10 - h : b.bottom + 10; } else { // a media altura en una pantalla baja: al lado
			h = Math.min(620, alto - BORDE - techo); y = Math.max(techo, Math.min(b.top, alto - BORDE - h)); x = b.left > ancho() / 2 ? b.left - 10 - w : b.right + 10;
		}
		panel.style.right = panel.style.bottom = 'auto'; panel.style.height = h + 'px'; panel.style.top = y + 'px';
		panel.style.left = Math.max(BORDE, Math.min(x, ancho() - w - BORDE)) + 'px';
	}

	/** Lo que se ve bajo ese punto, sin contar la burbuja. */
	function bajoPunto(x, y) { return document.elementsFromPoint(x, y).find(function (e) { return !flota.contains(e); }) || null; }
	function esControl(e) { return !!e && !!e.closest(CONTROLES); }
	function limite(e) { return e.closest('.content-wrapper') || document.body; }
	function esTexto(e) {
		for (var raiz = limite(e); e && e !== raiz; e = e.parentElement) {
			if (/^(IMG|CANVAS|VIDEO)$/i.test(e.tagName)) { return true; }
			for (var n = e.firstChild; n; n = n.nextSibling) { if (n.nodeType === 3 && n.nodeValue.trim() !== '') { return true; } }
		}
		return false;
	}
	function esContenido(e) {
		if (!e.closest('.content-wrapper')) { return !!e.closest('svg'); }
		for (var raiz = limite(e); e && e !== raiz; e = e.parentElement) {
			var s = getComputedStyle(e);
			if (/^svg$/i.test(e.tagName) || !/^(transparent|rgba\(.*, 0\))$/.test(s.backgroundColor) || s.backgroundImage !== 'none' || parseFloat(s.borderTopWidth) > 0 || parseFloat(s.borderLeftWidth) > 0) { return true; }
		}
		return false;
	}
	function pintarFlota(control, texto, contenido) {
		flota.classList.toggle('wc-ai-sobre-control', control);
		flota.classList.toggle('wc-ai-sobre-texto', texto && !control);
		flota.classList.toggle('wc-ai-sobre', contenido && !texto && !control);
	}
	/** Mira 25 puntos bajo la burbuja: decide la transparencia y qué cuadros dejan pasar el clic. */
	function revisar() {
		if (document.hidden) { return; }
		if (!propio && !arrastre && panel.hidden) { var l = lugarInicial(); if (l.d !== derecha || l.a !== abajo) { colocar(l.d, l.a); } }
		var caja = flota.getBoundingClientRect(), paso = TAMANO / 5, vistos = [];
		if (!caja.width) { return; }
		for (var i = 0; i < 25; i++) {
			var e = bajoPunto(caja.left + (i % 5 + .5) * paso, caja.top + (Math.floor(i / 5) + .5) * paso);
			cuadros[i].className = esControl(e) ? 'wc-ai-pasa' : '';
			if (e && vistos.indexOf(e) < 0) { vistos.push(e); }
		}
		if (!panel.hidden || (enUso && !arrastre)) { pintarFlota(false, false, false); return; }
		var control = vistos.some(esControl), texto = vistos.some(esTexto);
		// Mientras se arrastra solo cambia la transparencia, sin perderla de vista
		if (arrastre) { pintarFlota(false, false, control || texto || vistos.some(esContenido)); } else { pintarFlota(control, texto, vistos.some(esContenido)); }
	}
	function programar() { if (!espera) { espera = setTimeout(function () { espera = null; revisar(); }, 80); } }
	function noDespertar() { clearTimeout(reloj); reloj = null; }
	function usar(si) {
		noDespertar(); enUso = si; if (!si) { despierto = false; flota.classList.remove('wc-ai-despierto'); }
		revisar();
	}
	function mirar(x, y) {
		var b = flota.getBoundingClientRect(), dx = x - b.left - TAMANO / 2, dy = y - b.top - TAMANO / 2, m = Math.hypot(dx, dy) || 1, f = Math.min(1, m / 160) * 2.6;
		ojos.style.transform = 'translate(' + (dx / m * f).toFixed(2) + 'px,' + (dy / m * f).toFixed(2) + 'px)';
	}
	var cuadroOjos = 0;
	document.addEventListener('pointermove', function (e) {
		if (e.pointerType === 'touch') { return; }
		conTeclado = false;
		if (!cuadroOjos && document.documentElement.getAttribute('data-wc-movimiento') !== 'reducido' && !window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
			cuadroOjos = requestAnimationFrame(function () { cuadroOjos = 0; mirar(e.clientX, e.clientY); });
		}
		if (arrastre || !panel.hidden) { return; }
		var b = flota.getBoundingClientRect();
		if (e.clientX < b.left || e.clientY < b.top || e.clientX > b.right || e.clientY > b.bottom) { if (enUso || reloj) { usar(false); } return; }
		if (despierto) { return; }
		noDespertar();
		if (esControl(bajoPunto(e.clientX, e.clientY))) {
			// El clic pasa a lo de abajo; si el puntero se detiene encima, la burbuja despierta y se puede abrir o mover
			if (enUso) { enUso = false; revisar(); }
			reloj = setTimeout(function () { despierto = true; flota.classList.add('wc-ai-despierto'); usar(true); }, 800);
		} else if (!enUso) { usar(true); }
	}, { passive: true });
	document.documentElement.addEventListener('pointerleave', function () { if (!arrastre) { usar(false); } });
	document.addEventListener('pointerdown', noDespertar, { capture: true, passive: true });
	document.addEventListener('keydown', function () { conTeclado = true; }, { capture: true, passive: true });
	abrir.addEventListener('focus', function () { if (conTeclado) { usar(true); } });
	abrir.addEventListener('blur', function () { if (!arrastre) { usar(false); } });

	abrir.addEventListener('pointerdown', function (e) {
		ignorarClic = false; if (e.button !== 0) { return; }
		arrastre = { x: e.clientX, y: e.clientY, d: derecha, a: abajo, movido: false, umbral: e.pointerType === 'touch' ? 10 : 4 };
		abrir.setPointerCapture(e.pointerId);
	});
	abrir.addEventListener('pointermove', function (e) {
		if (!arrastre) { return; }
		var dx = e.clientX - arrastre.x, dy = e.clientY - arrastre.y;
		if (!arrastre.movido && Math.hypot(dx, dy) < arrastre.umbral) { return; }
		arrastre.movido = true; flota.classList.add('wc-ai-agarrado');
		colocar(arrastre.d - dx, arrastre.a - dy); programar();
	});
	function soltar() {
		if (!arrastre) { return; }
		ignorarClic = arrastre.movido; arrastre = null; flota.classList.remove('wc-ai-agarrado');
		if (ignorarClic) { guardarLugar(); if (!panel.hidden) { ubicarPanel(); } }
		programar();
	}
	// WCD-FIX-059: con un enlace debajo, el navegador empezaba a arrastrar el enlace y soltaba la burbuja a medio camino
	document.addEventListener('dragstart', function (e) { if (arrastre) { e.preventDefault(); } }, true);
	abrir.addEventListener('pointerup', soltar);
	abrir.addEventListener('pointercancel', soltar);
	abrir.addEventListener('click', function () { if (ignorarClic) { ignorarClic = false; return; } mostrar(panel.hidden); usar(false); });
	abrir.addEventListener('keydown', function (e) {
		var paso = e.shiftKey ? 64 : 16, m = { ArrowLeft: [paso, 0], ArrowRight: [-paso, 0], ArrowUp: [0, paso], ArrowDown: [0, -paso] }[e.key];
		if (!m) { return; }
		e.preventDefault(); colocar(derecha + m[0], abajo + m[1]); guardarLugar(); if (!panel.hidden) { ubicarPanel(); }
	});
	window.addEventListener('resize', function () { ubicar(); if (!panel.hidden) { ubicarPanel(); } programar(); });
	document.addEventListener('scroll', programar, { capture: true, passive: true });
	new MutationObserver(function (m) { if (m.some(function (x) { return !flota.contains(x.target) && !panel.contains(x.target); })) { programar(); } }).observe(document.body, { childList: true, subtree: true });
	setInterval(revisar, 1000);
	ubicar(); programar();
	cerrar.addEventListener('click', function () { mostrar(false); usar(false); });
	panel.addEventListener('keydown', function (e) { if (e.key === 'Escape') { mostrar(false); usar(true); } });
	formulario.addEventListener('submit', function (e) { e.preventDefault(); preguntar(campo.value); campo.value = ''; });
	document.getElementById('wc-ai-sugerencias').addEventListener('click', function (e) {
		var b = e.target.closest('button[data-pregunta]'); if (b) { preguntar(b.getAttribute('data-pregunta')); }
	});
	if (pie) { pie.setAttribute('data-listo', '1'); }
})();
</script>
