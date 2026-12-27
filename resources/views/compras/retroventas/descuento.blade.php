{{-- WCD-FIN-014 · Descuento de un retiro (R-007): lo aprueba un administrador. El cajero lo pide aquí con el motivo; al
     aprobarlo se pone solo en Descuento. La regla la aplica la base (dipei.fn_retiro_nuevo). --}}
<style nonce="{!! csp_nonce() !!}">
	.wc-dto { margin: 0 0 1rem; padding: 16px 18px; border: 1px solid var(--dl-borde, #c5d0dc); border-left: 8px solid #175cd3; border-radius: 12px; background: var(--dl-superficie-solida, #fff); color: var(--dl-texto, #172b3a); font-size: 1.125rem; }
	.wc-dto[data-estado="aprobado"] { border-left-color: #157347; } .wc-dto[data-estado="pendiente"] { border-left-color: #b54708; }
	.wc-dto p { margin: 0; overflow-wrap: anywhere; } .wc-dto summary { min-height: 48px; padding: 10px 0; font-weight: 700; cursor: pointer; }
	.wc-dto-campos { display: grid; grid-template-columns: minmax(0, 14rem) minmax(0, 1fr) auto; gap: 12px 16px; align-items: end; }
	.wc-dto-campos label { display: block; margin: 0 0 4px; font-weight: 700; justify-content: flex-start; }
	.wc-dto-campos .form-control { width: 100%; min-height: 52px; font-size: 1.125rem; }
	.wc-dto .btn { min-height: 52px; padding: 10px 20px; font-size: 1.125rem; font-weight: 700; white-space: normal; }
	.wc-dto :focus-visible { outline: 3px solid #175cd3; outline-offset: 2px; }
	.wc-dto-gracia { grid-column: 1 / -1; order: -1; } .wc-dto-campos .wc-dto-gracia label { display: flex; align-items: center; gap: 12px; min-height: 48px; margin: 0; } .wc-dto-gracia input { width: 26px; height: 26px; flex: none; }
	#descuento[readonly] { font-weight: 800; }
	@media (max-width: 991.98px) { .wc-dto-campos { grid-template-columns: minmax(0, 1fr); } .wc-dto .btn { width: 100%; } }
</style>
<section class="wc-dto" id="descuentoRetiro" aria-label="Descuento del retiro" hidden>
	<p id="dtoTexto" role="status" aria-live="polite"></p>
	<details id="dtoPedir" hidden>
		<summary>Pedir un descuento para este contrato</summary>
		<div class="wc-dto-campos">
			<div><label for="dtoValor">Descuento que pide</label><input type="text" class="form-control" id="dtoValor" inputmode="numeric" autocomplete="off" data-dl-keyup="autoFormato(this)"></div>
			<div class="wc-dto-gracia" id="dtoGraciaFila" hidden><label><input type="checkbox" id="dtoGracia"> <span id="dtoGraciaTexto"></span></label></div>
			<div><label for="dtoMotivo">Motivo</label><input type="text" class="form-control" id="dtoMotivo" maxlength="300" autocomplete="off"></div>
			<button type="button" class="btn btn-primary" id="dtoEnviar"><i class="fa fa-paper-plane" aria-hidden="true"></i> Pedir aprobación</button>
		</div>
		<p id="dtoFalla" class="text-danger font-weight-bold mt-2" role="alert"></p>
	</details>
</section>
<script nonce="{!! csp_nonce() !!}">
	document.addEventListener('DOMContentLoaded', function () {
		var porId = function (id) { return document.getElementById(id); };
		var caja = porId('descuentoRetiro'), campo = porId('descuento'), casilla = porId('toggleAbono'), falla = porId('dtoFalla'), enviar = porId('dtoEnviar');
		var visto = '', actual = null, vuelta = 0, reloj = null;
		function pesos(v) { return '$' + Math.round(v).toLocaleString('es-CO'); }
		function clave() { return porId('compra_id').value + '|' + porId('fechaRetiro').value; }

		//Un cajero no escribe el descuento: se pone el aprobado. Con abono a capital no hay descuento.
		function ponerDescuento() {
			if (!actual || actual.administrador) { campo.readOnly = false; return; }
			campo.readOnly = true;
			var valor = casilla && casilla.checked ? 0 : actual.aprobado;
			campo.value = numberFormat(valor, 0);
		}
		function pintar() {
			clearTimeout(reloj);
			ponerDescuento();
			caja.hidden = !actual;
			if (!actual) { return; }
			var p = actual.peticion, estado = '', texto = '';
			if (actual.administrador) {
				texto = 'Si da un descuento en este retiro, queda registrado como aprobado por usted.';
			} else if (actual.aprobado > 0) {
				estado = 'aprobado';
				texto = 'Descuento aprobado: ' + pesos(actual.aprobado) + '. Ya está puesto; pulse Agregar.';
			} else if (p && p.estado === 'pendiente') {
				estado = 'pendiente';
				texto = 'Petición N.º ' + p.id + ' en revisión: descuento de ' + pesos(p.valor) + '. Cuando un administrador la apruebe, aparecerá aquí. Sin descuento puede retirar ahora.';
				reloj = setTimeout(function () { consultar(true); }, 20000);
			} else if (!(actual.debe > 0)) {
				texto = 'Este contrato no debe sobrecosto: no hay de qué dar descuento.';
			} else {
				texto = 'El descuento de un retiro lo aprueba un administrador.' + (p && p.estado === 'rechazada' ? ' La petición N.º ' + p.id + ' fue rechazada: ' + (p.respuesta || 'sin motivo') + '.' : '');
			}
			caja.dataset.estado = estado;
			porId('dtoGraciaFila').hidden = actual.gracia == null;
			porId('dtoGraciaTexto').textContent = 'Es por días de gracia: el cliente se pasó ' + actual.gracia + (Number(actual.gracia) === 1 ? ' día' : ' días') + ' del corte. El administrador dice hasta cuándo sirve.';
			if (porId('dtoTexto').textContent !== texto) { porId('dtoTexto').textContent = texto; }
			porId('dtoPedir').hidden = actual.administrador || actual.aprobado > 0 || estado === 'pendiente' || !(actual.debe > 0);
		}
		function pideMotivo() { document.querySelector('label[for="dtoMotivo"]').textContent = porId('dtoGracia').checked ? 'Algo más que deba saber (opcional)' : 'Motivo'; }
		porId('dtoGracia').addEventListener('change', pideMotivo);
		function consultar(otraVez) {
			var esta = clave(), mia = ++vuelta;
			if (!otraVez) { actual = null; falla.textContent = ''; porId('dtoValor').value = porId('dtoMotivo').value = ''; porId('dtoPedir').open = porId('dtoGracia').checked = false; pideMotivo(); }
			visto = esta;
			if (!porId('compra_id').value) { pintar(); return; }
			if (!otraVez) { campo.readOnly = true; campo.value = 0; }
			fetch(base_url('retiro_descuento') + '?' + new URLSearchParams({ compra: porId('compra_id').value, fecha: porId('fechaRetiro').value }), {
				headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' }, credentials: 'same-origin'
			}).then(function (r) { return r.json(); }).then(function (d) {
				if (mia === vuelta) { actual = d.ok ? d : null; pintar(); }
			}).catch(function () { if (mia === vuelta && otraVez) { pintar(); } });
		}
		enviar.addEventListener('click', function () {
			falla.textContent = '';
			enviar.disabled = true;
			$.ajax({ type: 'POST', url: base_url('retiro_descuento_pedir'), dataType: 'json',
				data: { compra: porId('compra_id').value, fecha: porId('fechaRetiro').value, valor: porId('dtoValor').value, motivo: porId('dtoMotivo').value, gracia: porId('dtoGracia').checked ? 1 : 0 } })
				.done(function (d) { if (d.ok) { consultar(true); } else { falla.textContent = d.mensaje; } })
				.fail(function () { falla.textContent = 'No se pudo enviar la petición. Revise la conexión e intente de nuevo.'; })
				.always(function () { enviar.disabled = false; });
		});
		//El contrato lo carga consultaCompras.js; agregar a la lista devuelve el campo a 0
		$(document).on('ajaxComplete', function () { if (clave() !== visto) { consultar(false); } });
		porId('fechaRetiro').addEventListener('change', function () { consultar(false); });
		new MutationObserver(ponerDescuento).observe(porId('datosRetroventa'), { childList: true });
		if (casilla) { casilla.addEventListener('change', ponerDescuento); }
	});
</script>
