{{-- WCD-UX-026 · Antes de cobrar: qué debía cada contrato de la lista, qué paga, qué queda debiendo y si sale de remate. Sirve en los
     dos diseños; la cuenta la hace la base (renovacion_resultado). --}}
<style nonce="{!! csp_nonce() !!}">
	.rr { margin: 0 1rem 1rem; padding: 16px 18px; overflow-wrap: anywhere; border: 2px solid #44546a; border-radius: 12px; font-size: 1.125rem; line-height: 1.5; }
	.rr[data-sale] { border-color: #157347; }
	.rr h3 { margin: 0 0 10px; font-size: 1.25rem; font-weight: 700; }
	.rr-contrato + .rr-contrato { margin-top: 16px; padding-top: 16px; border-top: 1px solid #c5d0dc; }
	.rr-contrato h4 { display: flex; flex-wrap: wrap; align-items: center; gap: 6px 10px; margin: 0 0 10px; font-size: 1.125rem; font-weight: 700; }
	.rr-estado { display: inline-block; padding: 4px 12px; border-radius: 999px; background: #175cd3; color: #fff; font-size: 1rem; font-weight: 700; }
	.rr-estado[data-e="REMATE"] { background: #b42318; } .rr-estado[data-e="CANDIDATO"] { background: #8a4b08; } .rr-estado[data-e="APLAZADO"] { background: #5b3f9e; }
	.rr-estado[data-e="DESBLOQUEADO"], .rr-estado[data-e="AL_DIA"] { background: #157347; }
	.rr dl { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 9.5rem), 1fr)); gap: 10px 20px; margin: 0; }
	.rr dt { font-size: 1rem; font-weight: 600; } .rr dd { margin: 0; font-size: 1.25rem; font-weight: 700; font-variant-numeric: tabular-nums; }
	.rr p { margin: 10px 0 0; } .rr-sale { font-weight: 700; color: #157347; }
	[data-tema="oscuro"] .rr-sale { color: #75d99c; }
</style>
<section class="rr" id="resultadoRenovacion" role="status" aria-label="Resultado de la renovación" hidden></section>
<script nonce="{!! csp_nonce() !!}">
	(function () {
		var caja = document.getElementById('resultadoRenovacion'), lista = document.getElementById('datosRenovacion'), dia = document.getElementById('fechaProrroga'), sede = document.getElementById('negocio_id');
		var vuelta = 0, reloj;
		var pesos = function (v) { return '$' + Math.round(v).toLocaleString('es-CO'); };
		var fecha = function (f) { return f.split('-').reverse().join('/'); };
		//Los textos entran siempre como texto, nunca como HTML
		function crear(etiqueta, clase, hijos) {
			var e = document.createElement(etiqueta);
			if (clase) { e.className = clase; }
			[].concat(hijos == null ? [] : hijos).forEach(function (h) { e.append(h); });
			return e;
		}
		function estado(codigo, nombre) { var e = crear('span', 'rr-estado', nombre); e.dataset.e = codigo; return e; }
		function contrato(c) {
			var pares = [['Meses que debía', c.debidos], ['Meses que paga', c.pagados], ['Valor de un mes', pesos(c.valor_mes)], ['Total de los meses', pesos(c.valor)], ['Queda debiendo', c.pendientes + (c.pendientes === 1 ? ' mes' : ' meses')]];
			if (c.habiles !== null) { pares.push(['Meses hábiles', c.habiles]); }
			var hijos = [crear('h4', '', ['Contrato ' + c.numero, estado(c.estado_antes, c.estado_antes_nombre), crear('span', '', 'pasa a'), estado(c.estado_despues, c.estado_despues_nombre)]),
				crear('dl', '', pares.map(function (p) { return crear('div', '', [crear('dt', '', p[0]), crear('dd', '', String(p[1]))]); }))];
			if (c.sale_remate) { hijos.push(crear('p', 'rr-sale', 'Este contrato saldrá automáticamente de remate al confirmar la renovación.')); }
			if (c.remate_desde) { hijos.push(crear('p', '', 'Fecha estimada de revisión para remate si no vuelve a pagar: ' + fecha(c.remate_desde) + '.')); }
			return crear('div', 'rr-contrato', hijos);
		}
		function seleccion() {
			var pagos = Array.prototype.map.call(lista.querySelectorAll('input[name^="numContrato_"]'), function (c) {
				var meses = lista.querySelector('input[name="numMeses_' + c.name.replace('numContrato_', '') + '"]');
				return c.value + ':' + (meses ? meses.value : 0);
			});
			return { contratos: pagos.join(','), tipo: @json((int) $tipo_compra), negocio_id: sede ? sede.value : '', fecha: dia.value };
		}
		function revisar() {
			var datos = seleccion(), mia = ++vuelta;
			if (!datos.contratos) { caja.hidden = true; return; }
			fetch(base_url('renovacion_resultado') + '?' + new URLSearchParams(datos),
				{ headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' }, credentials: 'same-origin' })
				.then(function (r) { return r.ok ? r.json() : {}; }).catch(function () { return {}; }).then(function (r) {
					if (mia !== vuelta) { return; }
					if (JSON.stringify(datos) !== JSON.stringify(seleccion())) { pronto(); return; }
					var filas = r && Array.isArray(r.contratos) ? r.contratos : [];
					//La respuesta debe traer toda la lista, en el orden pedido y con los mismos meses
					if (filas.map(function (c) { return c.id + ':' + c.pagados; }).join(',') !== datos.contratos) { filas = []; }
					caja.toggleAttribute('data-sale', filas.some(function (c) { return c.sale_remate; }));
					caja.replaceChildren.apply(caja, filas.length ? [crear('h3', '', 'Resultado de la renovación')].concat(filas.map(contrato))
						: [crear('p', '', 'No se pudo verificar la lista completa. Revise la sucursal, la fecha y los meses antes de cobrar.')]);
					caja.hidden = false;
				});
		}
		//Al cambiar algo, lo que estaba escrito deja de verse hasta tener la cuenta nueva (WCD-FIX-041)
		function pronto() {
			++vuelta;
			clearTimeout(reloj);
			caja.hidden = true;
			caja.removeAttribute('data-sale');
			caja.replaceChildren();
			reloj = setTimeout(revisar, 120);
		}
		new MutationObserver(pronto).observe(lista, { childList: true, subtree: true });
		$(dia).on('change input', pronto);
		$(sede).on('change', pronto);
		$(lista).on('change input', 'input[name^="numMeses_"], input[name^="numContrato_"]', pronto);
		pronto();
	})();
</script>
