{{-- compras/V_Medio_Pago de CodeIgniter (referencia): efectivo, banco o mixto --}}
@php /*
 * ¿Cómo pagó el cliente? Efectivo, banco o mixto (sql/2026-11_diamante_medio_pago.sql, helper pagos).
 * Se incluye antes del pie de los formularios de renovación, retroventa, separado y abono. En mixto se
 * escribe solo lo que entró por banco; el resto es efectivo. Lo de banco no cuenta como efectivo en el
 * cierre de caja. El servidor revisa los valores.
 */ @endphp
<fieldset class="dl-medio-pago" aria-describedby="dlMedioPagoAyuda">
	<legend>¿Cómo pagó el cliente?</legend>
	<div class="dl-medio-opciones" role="radiogroup">
		<label class="dl-medio-opcion"><input type="radio" name="medio_pago" value="EFECTIVO" checked> <span><i class="fa fa-money-bill-wave" aria-hidden="true"></i> Efectivo</span></label>
		<label class="dl-medio-opcion"><input type="radio" name="medio_pago" value="BANCO"> <span><i class="fa fa-building-columns" aria-hidden="true"></i> Banco</span></label>
		<label class="dl-medio-opcion"><input type="radio" name="medio_pago" value="MIXTO"> <span><i class="fa fa-scale-balanced" aria-hidden="true"></i> Mixto</span></label>
	</div>
	<div class="dl-medio-banco" hidden>
		<label for="dlValorBanco">¿Cuánto pagó por banco?</label>
		<div class="input-group">
			<div class="input-group-prepend"><span class="input-group-text">$</span></div>
			<input type="text" class="form-control" id="dlValorBanco" name="valor_banco" inputmode="numeric" autocomplete="off" placeholder="0">
		</div>
	</div>
	<p class="dl-medio-ayuda" id="dlMedioPagoAyuda">Banco = transferencia, consignación o tarjeta. En mixto, el resto se recibe en efectivo.</p>
</fieldset>
<script nonce="{!! csp_nonce() !!}">
	(function () {
		var caja = document.currentScript.previousElementSibling;
		var banco = caja.querySelector('.dl-medio-banco');
		var valor = caja.querySelector('#dlValorBanco');
		function mostrar() {
			var mixto = caja.querySelector('input[name="medio_pago"]:checked').value === 'MIXTO';
			banco.hidden = !mixto;
			valor.required = mixto;
			if (!mixto) valor.value = '';
		}
		caja.addEventListener('change', function (e) { if (e.target.name === 'medio_pago') mostrar(); });
		valor.addEventListener('input', function () {
			//Igual que los demás valores de la pantalla (Total, descuento: numberFormat de diamond.js); el servidor lee el entero
			var d = this.value.replace(/[^0-9]/g, '');
			this.value = d ? numberFormat(d, 0) : '';
		});
		mostrar();
	})();
</script>
