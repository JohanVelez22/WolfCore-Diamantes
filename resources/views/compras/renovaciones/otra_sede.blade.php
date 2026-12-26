{{-- WCD-FIN-008: si el contrato es de otra sede, avisa antes de cobrar que la plata queda aquí pero no es de esta sede. --}}
<div class="alert alert-warning m-3" id="avisoOtraSede" role="status" hidden>
	<i class="fa fa-people-arrows" aria-hidden="true"></i> <strong>El contrato es de <span id="avisoOtraSedeNombre"></span>.</strong>
	El efectivo que cobre queda en la caja de esta sucursal, pero no es suyo: aparecerá por entregar en Dinero entre sucursales. Lo que pague por banco no se entrega.
</div>
<script nonce="{!! csp_nonce() !!}">
	(function () {
		var sede = document.getElementById('negocio_id');
		var aviso = document.getElementById('avisoOtraSede');
		var pago = document.querySelector('.dl-medio-pago');
		if (!sede || !aviso) {
			return;
		}
		if (pago) {
			pago.parentNode.insertBefore(aviso, pago);
		}
		function revisar() {
			aviso.hidden = sede.value === @json((string) app(\App\Support\CodeIgniter\SesionCi::class)->get('negocioId'));
			document.getElementById('avisoOtraSedeNombre').textContent = sede.options[sede.selectedIndex].text.trim();
		}
		sede.addEventListener('change', revisar);
		revisar();
	})();
</script>
