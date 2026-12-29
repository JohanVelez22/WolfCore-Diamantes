{{-- WCD-UX-026 · Diseño de siempre: meses, estado frente al remate y sus entradas y salidas, debajo del contrato consultado.
     Los datos salen de contrato_ficha, la misma consulta del diseño nuevo. --}}
<section class="card border-info mt-3" id="mesesContrato" aria-label="Meses y remate" hidden></section>
<script nonce="{!! csp_nonce() !!}">
	document.addEventListener('DOMContentLoaded', function () {
		var caja = document.getElementById('mesesContrato'), numero = document.getElementById('compra_compra'), vuelta = 0;
		var fecha = function (f) { return f ? f.split('-').reverse().join('/') : ''; };
		//Los textos entran siempre como texto, nunca como HTML
		function crear(etiqueta, clase, hijos) {
			var e = document.createElement(etiqueta);
			if (clase) { e.className = clase; }
			[].concat(hijos == null ? [] : hijos).forEach(function (h) { e.append(h); });
			return e;
		}
		function pintar(r) {
			var hoy = r.situacion, remates = r.remates || [], cuerpo = crear('div', 'card-body');
			if (!hoy && !remates.length) { return; }
			if (hoy) {
				var pagados = r.historial.reduce(function (n, h) { return n + (h.clase === 'RENOVACION' && h.activo ? h.meses : 0); }, 0);
				var pares = [['Estado actual', hoy.estado_antes_nombre], ['Meses transcurridos', r.contrato.meses], ['Meses pagados', pagados], ['Meses pendientes', hoy.debidos]];
				if (hoy.habiles !== null) { pares.push(['Meses hábiles', hoy.habiles + (hoy.habiles_hasta ? ' (estimado hasta el ' + fecha(hoy.habiles_hasta) + ')' : '')]); }
				pares.push(['Última renovación', fecha(hoy.ultima_renovacion) || 'Ninguna']);
				if (hoy.remate_desde) { pares.push(['Fecha estimada para remate', fecha(hoy.remate_desde)]); }
				cuerpo.append(crear('dl', 'row mb-0', pares.map(function (p) { return crear('div', 'col-sm-6 col-lg-3 mb-2', [crear('dt', '', p[0]), crear('dd', 'mb-0', String(p[1]))]); })));
			}
			if (remates.length) {
				cuerpo.append(crear('h4', 'mt-3', 'Entradas y salidas de remate'), crear('ul', 'mb-0', remates.map(function (m) {
					return crear('li', '', m.movimiento + ' el ' + fecha(m.fecha) + (m.motivo ? ': ' + m.motivo : '') + (m.pendientes === null ? '' : ' (' + m.pendientes + (m.pendientes === 1 ? ' mes pendiente)' : ' meses pendientes)')));
				})));
			}
			caja.replaceChildren(crear('div', 'card-header bg-info text-white', crear('strong', '', 'Meses y remate')), cuerpo);
			caja.hidden = false;
		}
		function ver() {
			var mia = ++vuelta;
			caja.hidden = true;
			if (!/^\d+$/.test(numero.value)) { return; }
			fetch(base_url('contrato_ficha') + '?' + new URLSearchParams({ numero: numero.value, tipo: @json((int) $tipo_compra) }), { headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' }, credentials: 'same-origin' })
				.then(function (r) { return r.ok ? r.json() : null; }).catch(function () { return null; }).then(function (r) { if (r && mia === vuelta) { pintar(r); } });
		}
		$(numero).on('change', ver);
		ver();
	});
</script>
