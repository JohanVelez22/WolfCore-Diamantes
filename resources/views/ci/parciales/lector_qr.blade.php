{{--
	WCD-REQ-017 · Lector de etiquetas con la cámara. Avisa cada código con el evento «qr:leido» del documento (detail = texto).
	Usa el lector del navegador si lo tiene (Android: QR y código de barras); si no, jsQR (iPhone y computador: solo QR).
	Sin HTTPS o sin permiso no hay cámara en vivo: queda «Tomar foto del código», que se lee en el mismo equipo. No se guarda ni se envía ninguna imagen.
--}}
<style nonce="{!! csp_nonce() !!}">
	.lq { display: grid; gap: 12px; }
	.lq [hidden] { display: none !important; }
	.lq-botones { display: flex; flex-wrap: wrap; gap: 12px; }
	.lq-botones .btn { display: inline-flex; align-items: center; justify-content: center; gap: 10px; min-height: 52px; margin: 0; padding: 10px 20px; font-size: 1.125rem; font-weight: 700; cursor: pointer; }
	.lq-foto:focus-within { outline: 3px solid #175cd3; outline-offset: 2px; }
	.lq-foto input { position: absolute; width: 1px; height: 1px; opacity: 0; }
	.lq video { width: 100%; max-width: 520px; max-height: 38vh; border-radius: 14px; background: #000; object-fit: cover; }
	.lq p { margin: 0; font-size: 1.125rem; }
</style>
<div class="lq" id="lectorQr" data-jsqr="{!! asset_v('vendor/jsqr/jsQR.js') !!}">
	<div class="lq-botones">
		<button type="button" class="btn btn-primary" id="lqCamara"><i class="fa fa-camera" aria-hidden="true"></i> <span>Leer con la cámara</span></button>
		<label class="btn btn-secondary lq-foto"><i class="fa fa-image" aria-hidden="true"></i> Tomar foto del código<input type="file" id="lqFoto" accept="image/*" capture="environment"></label>
	</div>
	<video id="lqVideo" muted playsinline hidden aria-label="Lo que ve la cámara"></video>
	<p id="lqEstado" role="status"></p>
</div>
<script nonce="{!! csp_nonce() !!}">
	(function () {
		var caja = document.getElementById('lectorQr'), video = document.getElementById('lqVideo'), boton = document.getElementById('lqCamara');
		var estado = document.getElementById('lqEstado'), foto = document.getElementById('lqFoto');
		var lienzo = document.createElement('canvas'), flujo = null, lector = null, ultimo = '', visto = 0, turno = 0;

		function decir(texto) { estado.textContent = texto; }

		function cargarJsqr() {
			return new Promise(function (listo, falla) {
				if (window.jsQR) { return listo(); }
				var s = document.createElement('script');
				s.src = caja.getAttribute('data-jsqr');
				s.onload = listo;
				s.onerror = falla;
				document.head.appendChild(s);
			});
		}
		/* Devuelve una función que recibe el lienzo y promete el texto leído, o cadena vacía */
		function prepararLector() {
			var propio = 'BarcodeDetector' in window ? BarcodeDetector.getSupportedFormats().catch(function () { return []; }) : Promise.resolve([]);
			return lector = lector || propio.then(function (formatos) {
				if (formatos.indexOf('qr_code') >= 0) {
					var detector = new BarcodeDetector({ formats: ['qr_code', 'code_128'].filter(function (f) { return formatos.indexOf(f) >= 0; }) });
					return function (c) { return detector.detect(c).then(function (r) { return r.length ? r[0].rawValue : ''; }); };
				}
				return cargarJsqr().then(function () {
					return function (c) {
						var d = c.getContext('2d', { willReadFrequently: true }).getImageData(0, 0, c.width, c.height);
						var r = window.jsQR(d.data, c.width, c.height);
						return Promise.resolve(r ? r.data : '');
					};
				});
			}).catch(function (e) { lector = null; throw e; });
		}
		function dibujar(origen, ancho, alto, maximo) {
			var escala = Math.min(1, maximo / Math.max(ancho, alto));
			lienzo.width = Math.round(ancho * escala);
			lienzo.height = Math.round(alto * escala);
			lienzo.getContext('2d', { willReadFrequently: true }).drawImage(origen, 0, 0, lienzo.width, lienzo.height);
		}
		function avisar(texto) { document.dispatchEvent(new CustomEvent('qr:leido', { detail: texto })); }

		/* Mientras la misma etiqueta siga frente a la cámara se avisa una sola vez */
		function mirar(leer, mio) {
			if (!flujo || mio !== turno) { return; }
			var seguir = function () { setTimeout(function () { mirar(leer, mio); }, 120); };
			if (!video.videoWidth) { return seguir(); }
			dibujar(video, video.videoWidth, video.videoHeight, 900);
			leer(lienzo).then(function (texto) {
				if (!flujo || mio !== turno || !texto) { return; }
				if (texto !== ultimo || Date.now() - visto > 3000) { avisar(texto); }
				ultimo = texto;
				visto = Date.now();
			}).catch(function () {}).then(seguir);
		}
		function apagar() {
			turno++;
			if (flujo) { flujo.getTracks().forEach(function (t) { t.stop(); }); }
			flujo = null;
			ultimo = '';
			video.hidden = true;
			video.srcObject = null;
			boton.querySelector('span').textContent = 'Leer con la cámara';
		}
		function encender() {
			if (!window.isSecureContext || !navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
				return decir('En esta dirección el navegador no deja usar la cámara en vivo (hace falta https). Use «Tomar foto del código» o digite el número.');
			}
			var mio = ++turno;
			boton.disabled = true;
			decir('Abriendo la cámara…');
			prepararLector().then(function (leer) {
				return navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment', width: { ideal: 1280 } }, audio: false }).then(function (s) {
					if (mio !== turno) { return s.getTracks().forEach(function (t) { t.stop(); }); }
					flujo = s;
					video.srcObject = s;
					video.hidden = false;
					boton.querySelector('span').textContent = 'Apagar la cámara';
					decir('Ponga el código frente a la cámara.');
					return video.play().then(function () { mirar(leer, mio); });
				});
			}).catch(function (e) {
				if (mio !== turno) { return; }
				apagar();
				decir(e && e.name === 'NotAllowedError' ? 'No hay permiso para usar la cámara. Actívelo en el navegador, use «Tomar foto del código» o digite el número.'
					: 'No se pudo abrir la cámara. Use «Tomar foto del código» o digite el número.');
			}).then(function () { boton.disabled = false; });
		}
		boton.addEventListener('click', function () {
			if (flujo) { apagar(); decir(''); } else { encender(); }
		});
		foto.addEventListener('change', function () {
			var archivo = foto.files[0];
			foto.value = '';
			if (!archivo) { return; }
			decir('Leyendo la foto…');
			var imagen = new Image(), url = URL.createObjectURL(archivo);
			imagen.onload = function () {
				prepararLector().then(function (leer) {
					/* Una foto grande a veces solo se lee más pequeña, y una etiqueta lejana solo más grande */
					return [1200, 2400, 700].reduce(function (antes, maximo) {
						return antes.then(function (texto) {
							if (texto) { return texto; }
							dibujar(imagen, imagen.naturalWidth, imagen.naturalHeight, maximo);
							return leer(lienzo);
						});
					}, Promise.resolve(''));
				}).then(function (texto) {
					decir(texto ? '' : 'No se encontró un código en la foto. Acérquese, con buena luz, e intente de nuevo.');
					if (texto) { avisar(texto); }
				}).catch(function () { decir('No se pudo leer la foto. Digite el número.'); }).then(function () { URL.revokeObjectURL(url); });
			};
			imagen.onerror = function () { URL.revokeObjectURL(url); decir('No se pudo abrir la foto. Intente de nuevo.'); };
			imagen.src = url;
		});
		document.addEventListener('visibilitychange', function () { if (document.hidden && flujo) { apagar(); decir('La cámara se apagó al salir de la pantalla.'); } });
		window.lectorQr = { apagar: function () { apagar(); decir(''); } };
	})();
</script>
