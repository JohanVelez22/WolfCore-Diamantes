{{-- WCD-UI-004 / WCD-UX-006: inicio de sesión con el diseño nuevo (vista previa, cookie wc_interfaz=nueva).
     El formulario es EXACTAMENTE el de siempre (mismo HTML, centrado); solo cambia el fondo (decisión del dueño, 23-dic).
     Fondos en revisión (Johan, 23-dic): el ORIGINAL por omisión; ?fondo=a degradado azul petróleo; ?fondo=b diamantes
     facetados en los bordes, quietos, con un botón "Activar movimiento suave" que no aparece si la persona o el sistema
     piden reducir el movimiento. Recibe de index.blade.php: $fondoLogin ('original', 'a' o 'b'). --}}
<script nonce="{!! csp_nonce() !!}">
(function () {
	var pref = {};
	try { pref = JSON.parse(localStorage.getItem('wc-pref') || '{}') || {}; } catch (e) { pref = {}; }
	var raiz = document.documentElement;
	raiz.classList.add('wc-ui');
	raiz.setAttribute('data-wc-letra', ['normal', 'grande', 'extragrande'].indexOf(pref.letra) >= 0 ? pref.letra : 'normal');
	raiz.setAttribute('data-wc-movimiento', pref.movimiento === 'reducido' ? 'reducido' : 'normal');
})();
</script>
<style nonce="{!! csp_nonce() !!}">
html.wc-ui { font-size: 112.5%; }
html.wc-ui[data-wc-letra="grande"] { font-size: 125%; }
html.wc-ui[data-wc-letra="extragrande"] { font-size: 137.5%; }
.wc-login .wrapper { position: relative; z-index: 1; }
.wc-login .dl-login-escena.block-center { max-width: 440px; }
.wc-login .dl-login-tarjeta { position: relative; overflow: hidden; border-radius: 22px; }
.wc-login .dl-login-tarjeta label { font-size: 1rem; }
.wc-login .dl-login-escena .form-control { min-height: 3rem; font-size: 1.05rem; }
.wc-login .dl-login-escena .input-group-text, .wc-login .dl-login-ojo { min-width: 3rem; justify-content: center; }
.wc-login .dl-login-boton { min-height: 3.25rem; border-radius: 14px; font-size: 1.1rem; font-weight: 700; }
.wc-login .dl-login-titulo p { font-size: .95rem; }
.wc-login :focus-visible { outline: 3px solid #ffdd50 !important; outline-offset: 2px !important; }
.wc-login .dl-login-tarjeta :focus-visible { outline-color: #092038 !important; }
.wc-login-capa { position: fixed; inset: 0; z-index: 0; overflow: hidden; pointer-events: none; }
.wc-login-capa svg { position: absolute; }

/* ---------- A y B · degradado azul profundo, petróleo y turquesa con luz suave arriba ---------- */
body.wc-fondo-a::before, body.wc-fondo-b::before {
	background-image: radial-gradient(900px 520px at 50% 12%, rgba(255, 255, 255, .12), transparent 65%),
		linear-gradient(155deg, #092038 0%, #102c46 40%, #0b4560 72%, #087f78 100%) !important;
	background-size: 100% 100%, 100% 100% !important; background-repeat: no-repeat !important;
}
/* ---------- B · facetas en los bordes (0-18 % y 82-100 % del ancho) ---------- */
.wc-faceta { width: var(--w, 160px); opacity: var(--o, .7); transform: rotate(var(--g, 0deg)); }
.wc-f1 { left: -30px; top: 6%; --w: 190px; --g: -14deg; }
.wc-f2 { left: 4%; top: 44%; --w: 110px; --g: 10deg; --o: .5; }
.wc-f3 { left: -50px; bottom: -30px; --w: 240px; --g: 8deg; }
.wc-f4 { right: -40px; top: -20px; --w: 230px; --g: 172deg; }
.wc-f5 { right: 5%; top: 52%; --w: 120px; --g: -8deg; --o: .5; }
.wc-f6 { right: -20px; bottom: 4%; --w: 170px; --g: 16deg; }
html[data-wc-login-mov="si"] .wc-faceta { animation: wc-flotar 28s ease-in-out infinite alternate; }
html[data-wc-login-mov="si"] .wc-f2, html[data-wc-login-mov="si"] .wc-f5 { animation-duration: 36s; animation-delay: -9s; }
html[data-wc-login-mov="si"] .wc-f3, html[data-wc-login-mov="si"] .wc-f4 { animation-duration: 44s; animation-delay: -20s; }
@keyframes wc-flotar { from { transform: translateY(0) rotate(var(--g, 0deg)); } to { transform: translateY(-14px) rotate(calc(var(--g, 0deg) + 4deg)); } }
@media (prefers-reduced-motion: reduce) { .wc-faceta { animation: none !important; } }
html[data-wc-movimiento="reducido"] .wc-faceta { animation: none !important; }
@media (max-width: 575.98px) { .wc-f2, .wc-f5 { display: none; } .wc-faceta { --w: 120px; } }
.wc-login-mov { position: fixed; left: 16px; bottom: 16px; z-index: 2; display: inline-flex; align-items: center; gap: 8px; min-height: 48px;
	padding: 0 18px; border: 1px solid rgba(255, 255, 255, .5); border-radius: 999px; background: rgba(9, 32, 56, .6); color: #fff; font-weight: 600; font-size: 1rem; }
.wc-login-mov:hover { background: rgba(9, 32, 56, .85); }
.wc-login-mov[hidden] { display: none; }
.wc-login .dl-login-ojo { display: inline-flex; align-items: center; gap: 6px; font-weight: 600; }
</style>
<script nonce="{!! csp_nonce() !!}">
// GOV.UK "Password input": contraseña sin corrector ni mayúscula automática, se permite pegar, y el botón dice con palabras
// "Mostrar" u "Ocultar" (icono + texto). El campo se devuelve a tipo contraseña al enviar (skin-diamante.js).
document.addEventListener('DOMContentLoaded', function () {
	var clave = document.getElementById('password'), usuario = document.getElementById('usuario'), ojo = document.getElementById('dl-ver-clave');
	if (usuario) { usuario.setAttribute('autocapitalize', 'none'); usuario.setAttribute('spellcheck', 'false'); }
	if (clave) { clave.setAttribute('autocomplete', 'current-password'); clave.setAttribute('autocapitalize', 'none'); clave.setAttribute('spellcheck', 'false'); }
	if (!ojo) { return; }
	var texto = document.createElement('span'); texto.className = 'wc-ojo-texto'; ojo.appendChild(texto);
	var pintar = function () { texto.textContent = ojo.getAttribute('aria-pressed') === 'true' ? 'Ocultar' : 'Mostrar'; };
	new MutationObserver(pintar).observe(ojo, { attributes: true, attributeFilter: ['aria-pressed'] }); pintar();
});
</script>
