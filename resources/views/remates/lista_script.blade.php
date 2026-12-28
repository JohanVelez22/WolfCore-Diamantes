{{-- WCD-REQ-011 · Filtro de las listas de Remates: tarjetas (data-ver / data-grupo) y buscador, sin volver a consultar. --}}
<script nonce="{!! csp_nonce() !!}">
(function () {
	var filas = [].slice.call(document.querySelectorAll('.rm-tabla tbody tr')), botones = [].slice.call(document.querySelectorAll('[data-ver]')), buscar = document.getElementById('rmBuscar'), ver = '';
	function plano(t) { return t.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, ''); }
	filas.forEach(function (f) { f.rmTexto = plano(f.textContent); });
	function pintar() {
		var t = plano(buscar.value.trim()), n = 0;
		filas.forEach(function (f) { f.hidden = (ver !== '' && f.dataset.grupo !== ver) || f.rmTexto.indexOf(t) < 0; n += f.hidden ? 0 : 1; });
		botones.forEach(function (b) { b.setAttribute('aria-pressed', String(b.dataset.ver === ver)); });
		document.getElementById('rmCuenta').textContent = filas.length ? 'Se muestran ' + n + ' de ' + filas.length + '.' : 'No hay registros.';
	}
	botones.forEach(function (b) { b.addEventListener('click', function () { ver = ver === b.dataset.ver ? '' : b.dataset.ver; pintar(); }); });
	buscar.addEventListener('input', pintar);
	pintar();
})();
</script>
