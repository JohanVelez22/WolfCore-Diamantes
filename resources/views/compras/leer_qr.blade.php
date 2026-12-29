{{-- WCD-REQ-017 · Venta y Separar: llenar el número leyendo la etiqueta, con la cámara o con un lector USB en el mismo campo. --}}
<!-- WCD-REQ-017 -->
<style nonce="{!! csp_nonce() !!}">
	#qrVentana { width: min(600px, 94vw); padding: 20px; border: 0; border-radius: 16px; background: var(--dl-superficie-solida, #fff); color: var(--dl-texto, #172b3a); }
	#qrVentana::backdrop { background: rgba(10, 22, 34, .6); }
	#qrVentana h2 { color: inherit; margin: 0 0 14px; font-size: 1.375rem; font-weight: 700; }
	#qrVentana #qrCerrar { min-height: 52px; margin-top: 14px; padding: 10px 22px; font-size: 1.125rem; font-weight: 700; }
</style>
<button type="button" class="btn btn-secondary ml-2" id="qrAbrir"><i class="fa fa-qrcode" aria-hidden="true"></i> Leer QR</button>
<dialog id="qrVentana" aria-labelledby="qrTitulo">
	<h2 id="qrTitulo">Leer la etiqueta del artículo</h2>
	@include('ci.parciales.lector_qr')
	<button type="button" class="btn btn-secondary" id="qrCerrar">Cerrar</button>
</dialog>
<script nonce="{!! csp_nonce() !!}">
	document.addEventListener('DOMContentLoaded', function () {
		var campo = $('#compra_compra'), ventana = document.getElementById('qrVentana'), teclas = '', ultima = 0;
		document.body.appendChild(ventana); /* fuera del formulario de la venta */

		function resolver(codigo) {
			$.ajax({ type: 'POST', url: base_url() + 'qr_articulo', data: { codigo: codigo, tipo: $('#tipo_compra').val() }, dataType: 'JSON' }).done(function (r) {
				if (ventana.open) { ventana.close(); }
				if (r.error) {
					campo.val('').trigger('change');
					return swal('Revise la etiqueta', r.error, 'warning');
				}
				$('#compra_recibida').remove();
				if (r.recibido) {
					$('<input>', { type: 'hidden', id: 'compra_recibida', value: r.recibido, 'data-numero': r.numero }).appendTo('body');
				}
				campo.val(r.numero).trigger('change');
			}).fail(function () {
				if (ventana.open) { ventana.close(); }
				campo.val('');
				swal('Error', 'No se pudo consultar la etiqueta. Digite el número.', 'error');
			});
		}
		document.getElementById('qrAbrir').addEventListener('click', function () { ventana.showModal(); });
		document.getElementById('qrCerrar').addEventListener('click', function () { ventana.close(); });
		ventana.addEventListener('close', function () { window.lectorQr.apagar(); });
		document.addEventListener('qr:leido', function (e) { resolver(e.detail); });

		/* El lector USB escribe la dirección completa como si fuera un teclado, y este campo solo guarda números: se arma aparte */
		campo.on('keydown', function (e) {
			if (Date.now() - ultima > 500) { teclas = ''; }
			ultima = Date.now();
			if (e.key === 'Enter' || e.key === 'Tab') {
				if (/i[^a-z0-9]c[^a-z0-9]\d+$/i.test(teclas)) {
					e.preventDefault();
					resolver(teclas);
				}
				teclas = '';
			} else if (e.key && e.key.length === 1) {
				teclas += e.key;
			}
		});
	});
</script>
<!-- /WCD-REQ-017 -->
