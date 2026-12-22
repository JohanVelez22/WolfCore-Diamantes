{{-- compras/ingresos/V_Pedir_Foto de CodeIgniter (referencia), incluida por los formularios de compra --}}
@php /* Pide la foto del artículo antes de guardar la compra (opcional). Vistas V_Compras_Vigentes y V_Compras_Almacen. */ @endphp
<script nonce="{!! csp_nonce() !!}">
	/*
	 * Foto del artículo (decisión del 13-11-2026): se pide al guardar, pero es opcional. Si la compra no
	 * lleva foto (ni de la cámara ni adjunta) se pregunta antes de guardar; "Guardar sin foto" sigue y el
	 * cierre de caja la pedirá después (ajuste fotos_minimas). El servidor no exige la foto al guardar.
	 */
	(function () {
		var form = document.querySelector('form[action$="guardar_compras"]');
		if (!form) return;
		var confirmado = false;
		form.addEventListener('submit', function (e) {
			var conFoto = ['foto_1', 'foto_2', 'foto_3'].some(function (id) {
				var i = document.getElementById(id);
				return i && i.files && i.files.length > 0;
			});
			if (confirmado || conFoto) return;
			e.preventDefault();
			e.stopImmediatePropagation();
			swal({
				title: 'La compra no tiene foto',
				text: 'Tome o adjunte la foto del artículo. Si guarda sin foto, al cerrar la caja se pedirá subirla.',
				icon: 'info',
				buttons: { tomar: { text: 'Tomar foto', value: 'tomar', className: 'btn-primary' }, sin: { text: 'Guardar sin foto', value: 'sin', className: 'btn-secondary' } }
			}).then(function (v) {
				if (v === 'sin') {
					confirmado = true;
					if (form.requestSubmit) form.requestSubmit(); else form.submit();
				} else if (v === 'tomar' && typeof abrirCamara === 'function') {
					abrirCamara();
				}
			});
		}, true);
	})();
</script>
