{{-- WCD-UI-004: inicio de sesión con el diseño nuevo (vista previa, cookie wc_interfaz=nueva). Formulario centrado
     sobre el degradado de siempre, con diamantes que suben despacio detrás y un brillo que recorre la tarjeta.
     Con "reducir movimiento" del sistema los diamantes quedan quietos. --}}
<style nonce="{!! csp_nonce() !!}">
.wc-login .wrapper { position: relative; z-index: 1; }
.wc-login-diamantes { position: fixed; inset: 0; z-index: 0; overflow: hidden; pointer-events: none; }
.wc-diamante { position: absolute; bottom: -80px; display: block; color: var(--dl-oro-400, #ffcf00); opacity: 0;
	filter: drop-shadow(0 0 12px rgba(255, 207, 0, .45)); animation: wc-subir var(--t, 22s) linear var(--r, 0s) infinite; }
.wc-diamante i { display: block; font-size: var(--s, 22px); animation: wc-girar calc(var(--t, 22s) / 3) ease-in-out infinite alternate; }
@keyframes wc-subir {
	0% { transform: translate3d(0, 0, 0); opacity: 0; }
	10% { opacity: var(--o, .35); }
	85% { opacity: var(--o, .35); }
	100% { transform: translate3d(var(--x, 30px), calc(-100vh - 160px), 0); opacity: 0; }
}
@keyframes wc-girar { from { transform: rotate(-14deg) scale(.92); } to { transform: rotate(14deg) scale(1.06); } }
.wc-d1 { left: 4%; --s: 18px; --t: 24s; --r: -3s; --o: .30; }
.wc-d2 { left: 11%; --s: 34px; --t: 30s; --r: -14s; --o: .22; --x: -40px; }
.wc-d3 { left: 19%; --s: 14px; --t: 19s; --r: -8s; --o: .40; }
.wc-d4 { left: 27%; --s: 26px; --t: 27s; --r: -20s; --o: .26; --x: 50px; }
.wc-d5 { left: 35%; --s: 12px; --t: 17s; --r: -5s; --o: .45; }
.wc-d6 { left: 44%; --s: 20px; --t: 25s; --r: -17s; --o: .22; --x: -30px; }
.wc-d7 { left: 53%; --s: 40px; --t: 34s; --r: -9s; --o: .16; }
.wc-d8 { left: 61%; --s: 16px; --t: 21s; --r: -2s; --o: .38; --x: 40px; }
.wc-d9 { left: 68%; --s: 28px; --t: 29s; --r: -23s; --o: .24; }
.wc-d10 { left: 75%; --s: 13px; --t: 18s; --r: -11s; --o: .42; --x: -50px; }
.wc-d11 { left: 82%; --s: 22px; --t: 26s; --r: -6s; --o: .30; }
.wc-d12 { left: 88%; --s: 36px; --t: 32s; --r: -19s; --o: .18; --x: -20px; }
.wc-d13 { left: 94%; --s: 15px; --t: 20s; --r: -13s; --o: .36; }
.wc-d14 { left: 48%; --s: 11px; --t: 16s; --r: -1s; --o: .45; --x: 60px; }
/* Tarjeta: más aire, borde con brillo dorado que la recorre cada pocos segundos */
.wc-login .dl-login-tarjeta { position: relative; overflow: hidden; border-radius: 24px; }
.wc-login .dl-login-tarjeta::after { content: ""; position: absolute; inset: 0; pointer-events: none;
	border-radius: inherit; background: linear-gradient(115deg, transparent 40%, rgba(255, 221, 80, .20) 50%, transparent 60%) no-repeat;
	background-size: 300% 100%; background-position: 150% 0; animation: wc-brillo 7s ease-in-out 1.2s infinite; }
@keyframes wc-brillo { 0%, 70% { background-position: 150% 0; } 100% { background-position: -50% 0; } }
.wc-login .dl-login-escena.block-center { max-width: 420px; }
.wc-login .dl-login-marca img { animation: wc-aparecer .8s ease-out both; }
.wc-login .dl-login-tarjeta { animation: wc-aparecer .8s .12s ease-out both; }
@keyframes wc-aparecer { from { opacity: 0; transform: translateY(14px); } to { opacity: 1; transform: none; } }
.wc-login .dl-login-boton { min-height: 52px; border-radius: 14px; font-size: 1.05rem; font-weight: 700; }
.wc-login .dl-login-escena .form-control { min-height: 48px; font-size: 1rem; }
@media (max-width: 575.98px) { .wc-d2, .wc-d7, .wc-d9, .wc-d12 { display: none; } }
@media (prefers-reduced-motion: reduce) {
	.wc-diamante, .wc-diamante i, .wc-login .dl-login-tarjeta::after, .wc-login .dl-login-marca img, .wc-login .dl-login-tarjeta { animation: none; }
	.wc-diamante { opacity: var(--o, .3); bottom: auto; top: calc(var(--s, 20px) * 3); }
}
</style>
