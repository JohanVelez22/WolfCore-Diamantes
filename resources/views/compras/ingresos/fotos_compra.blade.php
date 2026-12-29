{{-- compras/ingresos/V_Fotos_Compra de CodeIgniter (referencia), incluida por los formularios de compra --}}
@php /*
 * Cámara y fotos de la compra (hasta 3, foto_1..3): las guarda C_GuardarCompras en
 * public/imagen/<negocio>/compras/<id>. Se usa en Compras (contratos) y en Compras Almacén.
 */ @endphp
<!-- INICIO CÁMARA -->
<div class="form-inline mb-2">
	<label class="col-sm-2 col-md-2 col-lg-2 col-form-label font-weight-bold">Tomar
		Foto</label>
	<div class="col-sm-10 col-md-10 col-lg-10">
		<div>
			<button type="button" class="btn btn-warning mr-2" data-dl-click="abrirCamara()"
				id="btnAbrirCamara"><i class="fa fa-camera" aria-hidden="true"></i> Abrir cámara</button>
			<button type="button" class="btn btn-secondary dl-oculto-inicial" data-dl-click="cerrarCamara()"
				id="btnCerrarCamara"><i class="fa fa-times" aria-hidden="true"></i> Cerrar cámara</button>
		</div>

		<!-- Cámara -->
		<video id="video" width="320" height="240" autoplay class="dl-oculto-inicial"></video>
		<canvas id="canvas" width="320" height="240" class="dl-oculto-inicial"></canvas>

		<!-- Botón de captura -->
		<button type="button" class="btn btn-success mt-2 dl-oculto-inicial" data-dl-click="tomarFoto()"
			id="btnCapturar">Capturar</button>

		<!-- Sección de fotos guardadas -->
		<div id="contenedorFotos" class="mt-3"></div>

		<!-- Inputs ocultos para enviar las imágenes -->
		<input type="file" id="foto_1" name="foto_1" class="dl-oculto-inicial">
		<input type="file" id="foto_2" name="foto_2" class="dl-oculto-inicial">
		<input type="file" id="foto_3" name="foto_3" class="dl-oculto-inicial">
	</div>
</div>
<!-- FIN CÁMARA -->
<script nonce="{!! csp_nonce() !!}">
	let video = document.getElementById("video");
	let canvas = document.getElementById("canvas");
	let btnCapturar = document.getElementById("btnCapturar");
	let btnCerrarCamara = document.getElementById("btnCerrarCamara");
	let btnAbrirCamara = document.getElementById("btnAbrirCamara");
	let contenedorFotos = document.getElementById("contenedorFotos");
	let stream = null;
	let solicitudCamara = 0; // la que vale: una respuesta anterior o ya cancelada se apaga (WCD-FIX-039)
	let fotos = [];

	async function abrirCamara() {
		if (btnAbrirCamara.disabled || stream) { return; }
		// Sin conexión segura (https o el propio equipo) el navegador no ofrece la cámara (WCD-UX-028)
		if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
			camaraNoDisponible({ name: 'NotSupportedError' });
			return;
		}
		const solicitud = ++solicitudCamara;
		btnAbrirCamara.disabled = true;
		btnCerrarCamara.style.display = "block";
		try {
			const captura = await navigator.mediaDevices.getUserMedia({ video: true });
			if (solicitud !== solicitudCamara) {
				captura.getTracks().forEach(track => track.stop());
				return;
			}
			stream = captura;
			video.srcObject = stream;
			video.style.display = "block";
			btnCapturar.style.display = "block";
			btnAbrirCamara.style.display = "none";
		} catch (error) {
			if (solicitud !== solicitudCamara) { return; }
			cerrarCamara();
			camaraNoDisponible(error);
		}
	}

	function motivoCamara(error) {
		let motivos = {
			NotAllowedError: 'El navegador no tiene permiso para usar la cámara. Pulse el candado junto a la dirección, permita la cámara e intente de nuevo.',
			NotFoundError: 'No se encontró una cámara en este equipo. Revise que esté conectada.',
			NotReadableError: 'Otro programa está usando la cámara. Ciérrelo e intente de nuevo.',
			NotSupportedError: 'Este navegador no permite abrir la cámara en esta dirección.'
		};
		return motivos[error && error.name] || 'No se pudo abrir la cámara. Revise que esté conectada e intente de nuevo.';
	}

	function camaraNoDisponible(error) {
		swal('No se pudo abrir la cámara', motivoCamara(error) + ' Lo escrito se conserva; también puede guardar sin foto y subirla después.', 'warning');
	}

	function cerrarCamara() {
		++solicitudCamara;
		btnAbrirCamara.disabled = false;
		if (stream) {
			let tracks = stream.getTracks();
			tracks.forEach(track => track.stop());
			video.srcObject = null;
			stream = null;
		}
		video.style.display = "none";
		btnCapturar.style.display = "none";
		btnCerrarCamara.style.display = "none";
		btnAbrirCamara.style.display = "block";
	}
	window.addEventListener('pagehide', () => cerrarCamara());

	function tomarFoto() {
		if (fotos.length >= 3) {
			swal('Límite de fotos', 'Solo puede tomar hasta 3 fotos.', 'info');
			return;
		}

		let context = canvas.getContext("2d");
		context.drawImage(video, 0, 0, canvas.width, canvas.height);
		let fotoBase64 = canvas.toDataURL("image/jpeg");
		let file = base64toFile(fotoBase64, `foto_${fotos.length + 1}.jpg`);

		fotos.push(file);
		actualizarVistaFotos();
		actualizarInputs();
		cerrarCamara();
	}

	function actualizarVistaFotos() {
		contenedorFotos.innerHTML = "";
		fotos.forEach((file, index) => {
			let divFoto = document.createElement("div");
			divFoto.classList.add("d-inline-block", "mr-2");
			divFoto.innerHTML = `
				<img src="${URL.createObjectURL(file)}" width="100" height="100" class="border rounded" alt="Foto ${index + 1} por subir">
				<button type="button" class="btn btn-danger btn-sm d-block mt-1" data-dl-click="borrarFoto(${index})">Borrar</button>
			`;
			contenedorFotos.appendChild(divFoto);
		});
	}

	function borrarFoto(index) {
		fotos.splice(index, 1);
		actualizarVistaFotos();
		actualizarInputs();
	}

	function actualizarInputs() {
		for (let i = 0; i < 3; i++) {
			let input = document.getElementById(`foto_${i + 1}`);
			if (i < fotos.length) {
				let dataTransfer = new DataTransfer();
				dataTransfer.items.add(fotos[i]);
				input.files = dataTransfer.files;
			} else {
				input.value = ""; // Limpiar si no hay foto
			}
		}
	}

	function base64toFile(base64, filename) {
		let arr = base64.split(','),
			mime = arr[0].match(/:(.*?);/)[1],
			bstr = atob(arr[1]),
			n = bstr.length,
			u8arr = new Uint8Array(n);
		while (n--) { u8arr[n] = bstr.charCodeAt(n); }
		return new File([u8arr], filename, { type: mime });
	}
</script>
