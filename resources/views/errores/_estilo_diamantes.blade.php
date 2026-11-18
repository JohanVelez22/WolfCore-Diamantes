{{-- Estilo de las páginas de error (copia de application/views/errors/html/_estilo_error.php de Diamantes) --}}
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="color-scheme" content="light dark">
<style>
	/* Escena y tarjeta */
	* { box-sizing: border-box; }
	body { margin: 0; min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 24px 16px;
		font: 15px/1.55 "Source Sans Pro", "Segoe UI", system-ui, -apple-system, sans-serif; color: #1a1e21;
		background: radial-gradient(ellipse at 15% 10%, rgba(78, 158, 228, .30), transparent 50%), radial-gradient(ellipse at 88% 18%, rgba(255, 221, 80, .26), transparent 46%), linear-gradient(160deg, #002d53 0%, #001f3d 45%, #003a6b 100%) fixed; }
	#container { width: 100%; max-width: 640px; background: rgba(255, 255, 255, .94); border: 1px solid rgba(255, 255, 255, .6); border-radius: 24px;
		box-shadow: 0 30px 70px -20px rgba(0, 0, 0, .55), inset 0 1.5px 0 #fff; padding: 28px 28px 18px; overflow-wrap: anywhere; }
	h1 { margin: 0 0 12px; font-size: 1.35rem; font-weight: 700; color: #003a6b; }
	p { margin: 0 0 12px; }
	a { color: #06467f; font-weight: 600; }
	code { display: block; margin: 12px 0; padding: 12px; border-radius: 12px; background: #f1f4f6; border: 1px solid #dbe1e6; font: 13px/1.5 Consolas, monospace; color: #0f1c28; white-space: pre-wrap; }
	.dl-pie { margin-top: 18px; padding-top: 12px; border-top: 1px solid #e0e5ea; font-size: 13px; color: #57616a; text-align: center; }
	@media (prefers-color-scheme: dark) {
		body { color: #e6ecf1; background: radial-gradient(ellipse at 15% 10%, rgba(78, 158, 228, .16), transparent 50%), linear-gradient(160deg, #040e16 0%, #04111c 50%, #051b2d 100%) fixed; }
		#container { background: rgba(15, 25, 33, .92); border-color: rgba(255, 255, 255, .12); box-shadow: 0 30px 80px -20px rgba(0, 0, 0, .8), inset 0 1.5px 0 rgba(255, 255, 255, .14); }
		h1 { color: #ffdd50; } a { color: #83bbec; }
		code { background: #0d151c; border-color: #202d38; color: #e6ecf1; }
		.dl-pie { border-color: #202d38; color: #a5b1bc; }
	}
</style>
