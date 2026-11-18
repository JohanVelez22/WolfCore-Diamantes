{{-- Estilo de las páginas de error (copia de application/views/errors/html/_estilo_error.php de Dollar) --}}
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="color-scheme" content="light dark">
<style>
	/* Escena y tarjeta */
	* { box-sizing: border-box; }
	body { margin: 0; min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 24px 16px;
		font: 15px/1.55 "Source Sans Pro", "Segoe UI", system-ui, -apple-system, sans-serif; color: #1b201b;
		background: radial-gradient(ellipse at 15% 10%, rgba(95, 211, 165, .30), transparent 50%), radial-gradient(ellipse at 88% 18%, rgba(236, 196, 99, .26), transparent 46%), linear-gradient(160deg, #0d4735 0%, #0a3a2b 45%, #0f5a41 100%) fixed; }
	#container { width: 100%; max-width: 640px; background: rgba(255, 255, 255, .94); border: 1px solid rgba(255, 255, 255, .6); border-radius: 24px;
		box-shadow: 0 30px 70px -20px rgba(0, 0, 0, .55), inset 0 1.5px 0 #fff; padding: 28px 28px 18px; overflow-wrap: anywhere; }
	h1 { margin: 0 0 12px; font-size: 1.35rem; font-weight: 700; color: #0f5a41; }
	p { margin: 0 0 12px; }
	a { color: #12704f; font-weight: 600; }
	code { display: block; margin: 12px 0; padding: 12px; border-radius: 12px; background: #f3f5f2; border: 1px solid #dfe4dd; font: 13px/1.5 Consolas, monospace; color: #13261f; white-space: pre-wrap; }
	.dl-pie { margin-top: 18px; padding-top: 12px; border-top: 1px solid #e4e8e2; font-size: 13px; color: #5b665e; text-align: center; }
	@media (prefers-color-scheme: dark) {
		body { color: #e8efe9; background: radial-gradient(ellipse at 15% 10%, rgba(95, 211, 165, .16), transparent 50%), linear-gradient(160deg, #06150f 0%, #071a13 50%, #0a2a1f 100%) fixed; }
		#container { background: rgba(18, 30, 25, .92); border-color: rgba(255, 255, 255, .12); box-shadow: 0 30px 80px -20px rgba(0, 0, 0, .8), inset 0 1.5px 0 rgba(255, 255, 255, .14); }
		h1 { color: #ecc463; } a { color: #8fe0bf; }
		code { background: #0f1a16; border-color: #24342d; color: #e8efe9; }
		.dl-pie { border-color: #24342d; color: #a9b8b0; }
	}
</style>
