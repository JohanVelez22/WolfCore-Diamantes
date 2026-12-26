{{-- WCD-AI-001: panel de Diamantes AI (solo consulta) en la vista previa del diseño nuevo.
     Pregunta a GET diamantes_ai/consulta; todo el texto se pinta con textContent (nunca HTML de la respuesta). --}}
@php
	$aiAdmin = app(App\Support\CodeIgniter\SesionCi::class)->get('admin') === 't';
@endphp
<button type="button" class="wc-ai-boton" id="wc-ai-abrir" aria-haspopup="dialog" aria-controls="wc-ai-panel" aria-expanded="false">
	<em class="fa fa-wand-magic-sparkles" aria-hidden="true"></em><span>Diamantes AI</span>
</button>
<section class="wc-ai-panel" id="wc-ai-panel" role="dialog" aria-modal="false" aria-labelledby="wc-ai-titulo" hidden data-url="{!! base_url('diamantes_ai/consulta') !!}">
	<header class="wc-ai-cabecera">
		<span class="wc-ai-insignia" aria-hidden="true"><em class="fa fa-wand-magic-sparkles"></em></span>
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
.wc-ai-boton { position: fixed; right: 20px; bottom: 20px; z-index: 1040; display: inline-flex; align-items: center; gap: 8px; height: 48px; padding: 0 18px;
	border: 0; border-radius: 999px; color: #fff; font-weight: 700; box-shadow: 0 10px 28px rgba(8, 31, 61, .35);
	background: linear-gradient(135deg, var(--dl-azul-700, #12406e), var(--dl-azul-900, #0b2440)); }
.wc-ai-boton em { color: var(--dl-oro-300, #ffdd50); }
.wc-ai-boton:focus-visible { outline: 3px solid var(--dl-oro-400, #ffcf00); outline-offset: 3px; }
.wc-ai-panel { position: fixed; right: 20px; bottom: 80px; z-index: 1045; display: flex; flex-direction: column; width: min(420px, calc(100vw - 24px));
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
	.wc-ai-boton { bottom: 92px; right: 14px; height: 46px; width: 46px; padding: 0; justify-content: center; }
	.wc-ai-boton span { position: absolute; width: 1px; height: 1px; overflow: hidden; clip: rect(0 0 0 0); }
	.wc-ai-boton[aria-expanded="true"] { display: none; }
	.wc-ai-panel { right: 8px; left: 8px; bottom: 84px; width: auto; height: calc(100vh - 160px); height: calc(100dvh - 160px); }
}
@media print { .wc-ai-boton, .wc-ai-panel { display: none !important; } }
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
		if (visible) { campo.focus(); } else { abrir.focus(); }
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
	abrir.addEventListener('click', function () { mostrar(panel.hidden); });
	cerrar.addEventListener('click', function () { mostrar(false); });
	panel.addEventListener('keydown', function (e) { if (e.key === 'Escape') { mostrar(false); } });
	formulario.addEventListener('submit', function (e) { e.preventDefault(); preguntar(campo.value); campo.value = ''; });
	document.getElementById('wc-ai-sugerencias').addEventListener('click', function (e) {
		var b = e.target.closest('button[data-pregunta]'); if (b) { preguntar(b.getAttribute('data-pregunta')); }
	});
	if (pie) { pie.setAttribute('data-listo', '1'); }
})();
</script>
