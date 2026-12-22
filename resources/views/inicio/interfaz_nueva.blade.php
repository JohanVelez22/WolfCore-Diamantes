{{-- WCD-UI-004: inicio de sesión con el diseño nuevo (vista previa, cookie wc_interfaz=nueva). Panel de marca a la
     izquierda y el formulario de siempre a la derecha; en el celular la marca queda arriba y compacta. --}}
<style nonce="{!! csp_nonce() !!}">
body.dl-login.wc-login .wrapper { display: grid; grid-template-columns: minmax(0, 1.05fr) minmax(0, 1fr); align-items: stretch; min-height: 100vh; min-height: 100dvh; padding: 0; }
.wc-login-marca { position: relative; border-radius: 0 28px 28px 0; display: flex; flex-direction: column; justify-content: space-between; gap: 32px; padding: clamp(28px, 5vw, 72px); color: #fff; overflow: hidden;
	background: radial-gradient(600px 420px at 85% 10%, color-mix(in srgb, var(--dl-oro-400, #ffcf00) 34%, transparent), transparent 70%),
		radial-gradient(520px 380px at 0% 100%, rgba(255, 255, 255, .10), transparent 70%),
		linear-gradient(150deg, var(--dl-azul-900, #0b2440), var(--dl-azul-700, #12406e)); }
.wc-login-marca::after { content: ""; position: absolute; right: -80px; bottom: -80px; width: 320px; height: 320px; border-radius: 48px; transform: rotate(45deg);
	border: 2px solid rgba(255, 207, 0, .25); pointer-events: none; }
.wc-login-marca-cuerpo { position: relative; z-index: 1; max-width: 560px; margin: auto 0; }
.wc-login-producto { display: inline-flex; align-items: center; gap: 10px; margin: 0 0 18px; padding: 6px 14px; border-radius: 999px;
	background: rgba(255, 255, 255, .12); color: var(--dl-oro-300, #ffdd50); font-weight: 700; letter-spacing: .02em; }
.wc-login-lema { margin: 0 0 24px; font-size: clamp(1.9rem, 1.2rem + 2.2vw, 3rem); font-weight: 800; line-height: 1.1; letter-spacing: -.02em; color: #fff; }
.wc-login-puntos { list-style: none; margin: 0; padding: 0; display: grid; gap: 14px; }
.wc-login-puntos li { display: flex; align-items: center; gap: 14px; font-size: 1.05rem; color: rgba(255, 255, 255, .92); }
.wc-login-puntos i { flex: 0 0 40px; display: grid; place-items: center; width: 40px; height: 40px; border-radius: 12px; background: rgba(255, 255, 255, .12); color: var(--dl-oro-300, #ffdd50); }
.wc-login-marca-pie { position: relative; z-index: 1; margin: 0; color: rgba(255, 255, 255, .7); font-size: .875rem; }
.wc-login .dl-login-escena.block-center { align-self: center; width: min(440px, calc(100% - 40px)); max-width: none; margin: 32px auto !important; }
.wc-login .dl-login-tarjeta { border-radius: 24px; }
.wc-login .dl-login-boton { min-height: 52px; border-radius: 14px; font-size: 1.05rem; font-weight: 700; }
.wc-login .dl-login-escena .form-control { min-height: 48px; font-size: 1rem; }
@media (max-width: 991.98px) {
	body.dl-login.wc-login .wrapper { grid-template-columns: minmax(0, 1fr); grid-template-rows: auto 1fr; padding: 0; }
	.wc-login-marca { padding: 72px 22px 28px; gap: 0; border-radius: 0 0 28px 28px; }
	.wc-login-marca::after { width: 180px; height: 180px; right: -60px; bottom: -60px; }
	.wc-login-lema { margin-bottom: 0; font-size: 1.6rem; }
	.wc-login-puntos, .wc-login-marca-pie { display: none; }
	.wc-login .dl-login-marca { display: none; }
	.wc-login .dl-login-escena.block-center { align-self: start; margin: 20px auto 28px !important; }
}
</style>
