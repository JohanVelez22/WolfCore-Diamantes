{{-- WCD-FIX-056 · Diseño de siempre: envía el vencimiento que tenía cada contrato al agregarlo, igual que el diseño nuevo (WCD-FIX-017).
     Si se perdió la respuesta y se vuelve atrás a guardar, o si ya lo renovaron en otro equipo, el servidor avisa y no cobra otro mes. --}}
<script nonce="{!! csp_nonce() !!}">
	(function () {
		var lista = document.getElementById('datosRenovacion'), form = lista.closest('form') || document.querySelector('form[action$="guardar_renovacion"]');
		var guardado = 'wcVencimientosVistos', vistos = {};
		try { vistos = JSON.parse(sessionStorage.getItem(guardado)) || {}; } catch (x) { /* sin almacenamiento */ }
		function valor(id) { return (document.getElementById(id) || {}).value || ''; }
		function oculto(nombre, dato) {
			var campo = document.createElement('input');
			campo.type = 'hidden'; campo.name = nombre; campo.value = dato;
			form.appendChild(campo);
		}
		document.addEventListener('click', function (e) {
			var id = parseInt(valor('compra_id'), 10);
			if (!e.target.closest || !e.target.closest('#btnAgregar') || !id) { return; }
			// Ya está en la lista: vale lo que se vio al agregarlo, no lo que se consulte después
			if (lista.querySelector('input[name^="numContrato_"][value="' + id + '"]')) { return; }
			vistos[id] = valor('vencimiento');
			try { sessionStorage.setItem(guardado, JSON.stringify(vistos)); } catch (x) { /* sin almacenamiento */ }
		}, true);
		form.addEventListener('submit', function () {
			form.querySelectorAll('[name^="vencia_"], [name="verificar_vencimientos"]').forEach(function (campo) { campo.remove(); });
			oculto('verificar_vencimientos', '1');
			lista.querySelectorAll('input[name^="numContrato_"]').forEach(function (c) {
				if (vistos[c.value]) { oculto(c.name.replace('numContrato', 'vencia'), vistos[c.value]); }
			});
		}, true);
	})();
</script>
