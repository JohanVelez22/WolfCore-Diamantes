{{-- WCD-FIN-007: con un abono en la operación, muestra cuánto se cobra y cómo queda el contrato antes de Terminar, y corrige
     el Total (retroventaInfo.js pone el del retiro completo). También imprime el tiquete al volver de guardar. --}}
@php $abonoGuardado = request()->query('abonoCapital'); @endphp
<div class="alert alert-info m-3" id="abonoPanel" role="status" aria-live="polite" hidden>
	<h3 class="h5"><i class="fa fa-piggy-bank" aria-hidden="true"></i> Abono a capital: el contrato NO se retira, sigue con el mismo número y la misma fecha</h3>
	<div id="abonoDetalle">
		<div class="row">
			<div class="col-md-4">Capital: <strong id="abAntes"></strong> → <strong id="abDespues"></strong></div>
			<div class="col-md-4">Valor del mes: <strong id="abMesAntes"></strong> → <strong id="abMesDespues"></strong></div>
			<div class="col-md-4">Intereses a hoy (<span id="abMeses"></span>): <strong id="abInteres"></strong></div>
		</div>
		<p class="mb-1 mt-2">El cliente paga <strong id="abTotal"></strong> y queda pago hasta el <strong id="abHasta"></strong>. Próximos cortes: <span id="abCortes"></span>.</p>
	</div>
	<p class="mb-0 text-danger font-weight-bold" id="abonoError" hidden></p>
	<a class="btn btn-secondary btn-sm" href="{{ base_url('abonos_capital') }}">Ver, imprimir o anular abonos</a>
</div>
@if (\App\Support\Interfaz::nueva())
<style nonce="{!! csp_nonce() !!}">
	/* Diamantes AI no tapa los botones del pie */
	@media (min-width: 768px) { .wc-ai-boton { bottom: 108px !important; } }
	/* WCD-UX-011 */
	#toggleAbono { width: 1.5rem; height: 1.5rem; }
	#abono { font-weight: 800; font-size: 1.15rem; }
	#abonoPanel { font-size: 1.1rem; color: var(--dl-texto); }
	#abonoGuia { padding: 1rem 1.25rem; border: 2px solid var(--dl-borde); border-radius: 14px; background: var(--dl-superficie-solida); color: var(--dl-texto); font-size: 1.1rem; }
	#abonoGuia h3 { font-size: 1.2rem; font-weight: 800; margin: 0 0 .25rem; }
	#abonoGuia label { font-weight: 800; display: block; margin: .75rem 0 .25rem; }
	#abonoTrae { max-width: 20rem; min-height: 52px; font-size: 1.35rem; font-weight: 800; }
	#abonoGuia dl { display: grid; grid-template-columns: repeat(auto-fit, minmax(12rem, 1fr)); gap: .75rem; margin: 1rem 0 .5rem; }
	#abonoGuia dl div { padding: .6rem .8rem; border-radius: 10px; background: rgba(27, 90, 155, .08); }
	#abonoGuia dt { font-weight: 600; } #abonoGuia dd { margin: 0; font-size: 1.25rem; font-weight: 800; }
	#abonoPanel h3 { font-size: 1.2rem; font-weight: 800; }
	#abonoPanel .btn { min-height: 48px; max-width: 100%; margin-top: .5rem; font-size: 1.05rem; white-space: normal; display: inline-flex; align-items: center; }
</style>
@endif
<script nonce="{!! csp_nonce() !!}">
	document.addEventListener('DOMContentLoaded', function () {
		var filas = document.getElementById('datosRetroventa');
		var panel = document.getElementById('abonoPanel');
		var fecha = document.getElementById('fechaRetiro');
		var total = document.getElementById('Total');
		if (!filas || !panel) {
			return;
		}
		var formulario = filas.closest('form');
		var boton = Array.prototype.find.call(formulario.elements, function (e) { return e.type === 'submit'; });
		var consulta = 0, previo = null;
@if (\App\Support\Interfaz::nueva())
		//El botón dice lo que va a pasar: con un abono en la lista no se retira la prenda
		var textoTerminar = boton.innerHTML;
		new MutationObserver(function () {
			boton.innerHTML = panel.hidden ? textoTerminar : '<em class="fa fa-piggy-bank" aria-hidden="true"></em> Revisar y guardar el abono';
		}).observe(panel, { attributes: true, attributeFilter: ['hidden'] });
@endif
		function pesos(v) { return '$' + Number(v).toLocaleString('es-CO'); }
		function poner(id, texto) { document.getElementById(id).textContent = texto; }
		function campo(nombre) { var c = filas.querySelector('[name="' + nombre + '"]'); return c ? c.value : ''; }
		function mostrarError(texto) {
			panel.hidden = false;
			document.getElementById('abonoDetalle').hidden = true;
			document.getElementById('abonoError').hidden = false;
			poner('abonoError', texto);
			boton.disabled = true;
		}
		function revisar() {
			var esta = ++consulta;
			previo = null;
			boton.disabled = false;
			var abonos = Array.prototype.filter.call(filas.querySelectorAll('[name^="abonoCapital_"]'), function (c) { return Number(c.value.replace(/[^0-9]/g, '')) > 0; });
			if (!abonos.length) {
				panel.hidden = true;
				return;
			}
			if (filas.querySelectorAll('[name^="numContrato_"]').length > 1) {
				mostrarError('El abono a capital se registra de a un contrato por operación. Quite los demás contratos.');
				return;
			}
			if (Number(campo('descuentoContrato_1').replace(/[^0-9]/g, '')) > 0) {
				mostrarError('Un abono a capital no lleva descuento. Quite el contrato de la lista y agréguelo sin descuento.');
				return;
			}
			boton.disabled = true;
			fetch(base_url() + 'abono_capital_previo?' + new URLSearchParams({ compra: campo('numContrato_1'), abono: campo('abonoCapital_1'), fecha: fecha.value }), {
				headers: { 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin'
			}).then(function (r) { return r.json(); }).then(function (d) {
				if (esta !== consulta) {
					return;
				}
				if (!d.ok) {
					mostrarError(d.mensaje || 'No se pudo calcular el abono.');
					return;
				}
				document.getElementById('abonoDetalle').hidden = false;
				document.getElementById('abonoError').hidden = true;
				poner('abAntes', pesos(d.capital));
				poner('abDespues', pesos(d.capital_nuevo));
				poner('abMesAntes', pesos(d.valor_mes));
				poner('abMesDespues', pesos(d.valor_mes_nuevo));
				poner('abMeses', d.meses_cobrar + (Number(d.meses_cobrar) === 1 ? ' mes' : ' meses'));
				poner('abInteres', pesos(d.interes));
				poner('abTotal', pesos(d.total));
				poner('abHasta', d.pago_hasta);
				poner('abCortes', d.cortes.join(', '));
				total.value = numberFormat(d.total, 0);
				var celdas = filas.querySelector('tr').children;
				celdas[celdas.length - 2].textContent = pesos(d.total);
				//El pie de la lista suma el retiro completo: con un abono, el cliente paga solo esto
				var pie = document.querySelectorAll('#conteoContratos strong')[1];
				if (pie) { pie.textContent = '$ ' + Number(d.total).toLocaleString('es-CO'); }
				previo = d;
				panel.hidden = false;
				boton.disabled = false;
			}).catch(function () {
				if (esta === consulta) {
					mostrarError('No se pudo calcular el abono. Revise la conexión e intente de nuevo.');
				}
			});
		}
		new MutationObserver(revisar).observe(filas, { childList: true });
		fecha.addEventListener('change', revisar);
		revisar();
@if (\App\Support\Interfaz::nueva())
		//WCD-REN-003: revisar y confirmar el abono antes de guardar (mismo diálogo de Renovaciones, estilos en rediseno_contratos)
		var dialogo = document.createElement('dialog'), confirmado = false;
		dialogo.className = 'wc-confirmar';
		dialogo.setAttribute('aria-labelledby', 'abConfirmar');
		dialogo.innerHTML = '<header><h2 id="abConfirmar">¿Confirmar este abono a capital?</h2></header><div class="wc-confirmar-cuerpo"><div class="wc-resumen"><dl></dl></div></div>'
			+ '<footer><button type="button" class="btn btn-secondary"><i class="fa fa-arrow-left" aria-hidden="true"></i> Volver y corregir</button>'
			+ '<button type="button" class="btn btn-success"><i class="fa fa-check" aria-hidden="true"></i> Confirmar abono</button></footer>';
		document.body.appendChild(dialogo);
		//El cliente del contrato que se abona, no el de la ficha que esté abierta ahora
		var duenos = {};
		document.getElementById('btnAgregar').addEventListener('click', function () {
			duenos[document.getElementById('compra_compra').value] = document.getElementById('nombres').value + ' ' + document.getElementById('apellidos').value;
		}, true);
		function cliente(numero) {
			var deLaFicha = document.getElementById('compra_compra').value === numero ? document.getElementById('nombres').value + ' ' + document.getElementById('apellidos').value : '';
			return duenos[numero] || deLaFicha || 'Vea el contrato ' + numero;
		}
		var volver = dialogo.querySelectorAll('button')[0], confirmar = dialogo.querySelectorAll('button')[1];
		boton.addEventListener('click', function (e) {
			if (confirmado || !previo || !formulario.checkValidity()) { return; }
			e.preventDefault();
			e.stopImmediatePropagation();
			var medio = document.querySelector('input[name="medio_pago"]:checked'), banco = document.getElementById('dlValorBanco');
			var numero = filas.querySelector('tr').children[1].textContent.trim();
			var pares = [['Cliente', cliente(numero)], ['Contrato N.º', numero],
				['Capital', pesos(previo.capital) + ' → ' + pesos(previo.capital_nuevo)], ['Valor del mes', pesos(previo.valor_mes) + ' → ' + pesos(previo.valor_mes_nuevo)],
				['Abono a capital', pesos(previo.capital - previo.capital_nuevo)], ['Intereses que paga hoy', pesos(previo.interes)], ['Total a pagar', pesos(previo.total), 'wc-resumen-total'],
				['Cómo paga', medio ? medio.parentNode.textContent.trim() : ''], ['Próximos cortes', previo.cortes.join(', ')]];
			if (medio && medio.value === 'MIXTO' && banco) {
				var porBanco = Number(banco.value.replace(/[^0-9]/g, ''));
				pares.splice(8, 0, ['Por banco', pesos(porBanco)], ['En efectivo', pesos(previo.total - porBanco)]);
			}
			dialogo.querySelector('dl').replaceChildren.apply(dialogo.querySelector('dl'), pares.map(function (p) {
				var caja = document.createElement('div'), dt = document.createElement('dt'), dd = document.createElement('dd');
				caja.className = p[2] || '';
				dt.textContent = p[0];
				dd.textContent = p[1];
				caja.append(dt, dd);
				return caja;
			}));
			dialogo.querySelectorAll('.wc-falla').forEach(function (f) { f.remove(); });
			dialogo.showModal();
			volver.focus();
		}, true);
		volver.addEventListener('click', function () { dialogo.close(); boton.focus(); });
		confirmar.addEventListener('click', function () {
			window.wcComprobarServidor(dialogo, confirmar, function () {
				confirmar.disabled = true;
				confirmado = true;
				dialogo.close();
				boton.click();
				setTimeout(function () { confirmado = false; confirmar.disabled = false; }, 4000);
			});
		});
@endif
		//WCD-FIN-017 (R-021): los meses que debe y el abono se cobran juntos. compras.script todavía exige el contrato al día
		window.toggleInput = function () {
			var casilla = document.getElementById('toggleAbono'), valorAbono = document.getElementById('abono');
			valorAbono.disabled = !casilla.checked;
			if (!casilla.checked) { valorAbono.value = 0; }
			if (window.wcAbonoGuia) { window.wcAbonoGuia(); }
		};
@if (\App\Support\Interfaz::nueva())
		//WCD-FIN-017: el cajero escribe cuánto trae el cliente y la pantalla lo reparte: primero los intereses, el resto a capital
		var guia = document.createElement('section'), deuda = null, pedida = 0;
		guia.id = 'abonoGuia';
		guia.className = 'my-3';
		guia.hidden = true;
		guia.setAttribute('aria-labelledby', 'abonoGuiaTitulo');
		guia.innerHTML = '<h3 id="abonoGuiaTitulo"><i class="fa fa-piggy-bank" aria-hidden="true"></i> Abono a capital</h3>'
			+ '<p class="mb-0">Primero se pagan los intereses y lo demás baja el capital. El contrato sigue con el mismo número.</p>'
			+ '<label for="abonoTrae">¿Cuánto dinero trae el cliente en total?</label><input type="text" inputmode="numeric" autocomplete="off" class="form-control" id="abonoTrae" aria-describedby="abonoLimites">'
			+ '<dl aria-live="polite"><div><dt id="agMeses">Intereses que debe</dt><dd id="agInteres"></dd></div><div><dt>Abono a capital</dt><dd id="agAbono"></dd></div><div><dt>El capital queda en</dt><dd id="agQueda"></dd></div></dl>'
			+ '<p class="mb-0" id="abonoLimites"></p>';
		var renglonAbono = document.getElementById('abono') && document.getElementById('abono').closest('.form-inline');
		if (renglonAbono) { renglonAbono.after(guia); }
		var traeCampo = guia.querySelector('#abonoTrae');
		function cifra(c) { return Number(String(c.value).replace(/[^0-9]/g, '')) || 0; }
		function pintarGuia() {
			if (!deuda) { return; }
			var abonoAhora = cifra(document.getElementById('abono'));
			poner('agMeses', Number(deuda.meses_cobrar) ? 'Intereses que debe (' + deuda.meses_cobrar + (Number(deuda.meses_cobrar) === 1 ? ' mes)' : ' meses)') : 'Intereses: está al día');
			poner('agInteres', pesos(deuda.interes));
			poner('agAbono', abonoAhora ? pesos(abonoAhora) : 'Por definir');
			poner('agQueda', abonoAhora && abonoAhora < deuda.capital ? pesos(deuda.capital - abonoAhora) : pesos(deuda.capital));
		}
		window.wcAbonoGuia = function () {
			var esta = ++pedida;
			deuda = null;
			traeCampo.value = '';
			guia.hidden = true;
			if (!document.getElementById('toggleAbono').checked || !document.getElementById('compra_id').value) { return; }
			fetch(base_url() + 'abono_capital_previo?' + new URLSearchParams({ compra: document.getElementById('compra_id').value, fecha: fecha.value }), {
				headers: { 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin'
			}).then(function (r) { return r.json(); }).then(function (d) {
				if (esta !== pedida) { return; }
				if (!d.ok) { wcAvisarCampo(document.getElementById('abono'), d.mensaje); return; }
				deuda = d;
				poner('abonoLimites', (d.abono_minimo > 1 ? 'El abono a capital mínimo es de ' + pesos(d.abono_minimo) + '. ' : '')
					+ (d.capital_minimo > 1 ? 'Deben quedar al menos ' + pesos(d.capital_minimo) + ' de capital.' : ''));
				guia.hidden = false;
				pintarGuia();
				traeCampo.focus({ preventScroll: true });
				guia.scrollIntoView({ block: 'center' });
			}).catch(function () {
				if (esta === pedida) { wcAvisarCampo(document.getElementById('abono'), 'No se pudo consultar cuánto debe el contrato. Revise la conexión y marque el abono otra vez.'); }
			});
		};
		traeCampo.addEventListener('input', function () {
			var total = cifra(traeCampo), campoAbono = document.getElementById('abono');
			traeCampo.value = total ? total.toLocaleString('es-CO') : '';
			campoAbono.value = Math.max(0, total - Number(deuda.interes)).toLocaleString('en-US');
			var aviso = document.getElementById('wcFalla');
			if (aviso) { aviso.remove(); }
			pintarGuia();
		});
		traeCampo.addEventListener('keydown', function (e) {
			if (e.key === 'Enter') { e.preventDefault(); document.getElementById('btnAgregar').click(); }
		});
		if (document.getElementById('abono')) {
			document.getElementById('abono').addEventListener('input', function () {
				var valorAbono = cifra(this);
				if (deuda) { traeCampo.value = valorAbono ? (valorAbono + Number(deuda.interes)).toLocaleString('es-CO') : ''; pintarGuia(); }
			});
			fecha.addEventListener('change', window.wcAbonoGuia);
			//Al agregar a la lista o cambiar de contrato la casilla queda sin marcar
			new MutationObserver(function () { if (!document.getElementById('toggleAbono').checked) { window.wcAbonoGuia(); } }).observe(filas, { childList: true });
			document.getElementById('compra_compra').addEventListener('change', function () {
				document.getElementById('toggleAbono').checked = false;
				window.toggleInput();
			});
		}
		//WCD-FIX-013: la pantalla cambiaba en silencio un abono muy alto por el capital menos $50, y con la casilla marcada
		//y sin valor agregaba un retiro. Aquí se respeta lo escrito, se avisa y no se agrega.
		function porCorregir() {
			var numero = function (id) { return Number(document.getElementById(id).value.replace(/[^0-9]/g, '')) || 0; };
			var abono = numero('abono'), capital = numero('original');
			if (!document.getElementById('toggleAbono').checked) { return ''; }
			if (deuda && cifra(traeCampo) && !abono) {
				return 'El cliente debe ' + pesos(deuda.interes) + ' de intereses y trae ' + pesos(cifra(traeCampo)) + ': no queda nada para abonar a capital. Si solo va a pagar meses, hágalo en Renovaciones.';
			}
			if (!abono) { return 'Escriba cuánto abona el cliente. Si va a retirar la prenda, quite la marca de abono a capital.'; }
			if (deuda && abono < deuda.abono_minimo) { return 'El abono a capital mínimo es de ' + pesos(deuda.abono_minimo) + '.'; }
			if (deuda && abono < capital && capital - abono < deuda.capital_minimo) {
				return 'Deben quedar al menos ' + pesos(deuda.capital_minimo) + ' de capital. Baje el abono o haga la retroventa completa.';
			}
			return capital && abono >= capital ? 'El abono debe ser menor que el capital del contrato (' + pesos(capital) + '). Si el cliente paga todo, haga la retroventa.' : '';
		}
		document.addEventListener('input', function (e) {
			if (e.target.id !== 'abono') { return; }
			if (porCorregir()) { e.stopPropagation(); }
		}, true);
		document.getElementById('btnAgregar').addEventListener('click', function (e) {
			var falla = porCorregir(), campoAbono = document.getElementById('abono');
			if (falla) { e.stopImmediatePropagation(); e.preventDefault(); wcAvisarCampo(guia.hidden ? campoAbono : traeCampo, falla); }
		}, true);
		document.getElementById('toggleAbono').addEventListener('change', function () { var a = document.getElementById('wcFalla'); if (a) { a.remove(); } });
@endif
		//WCD-REN-001: viene de «Abonar a capital» en Renovaciones: marca la casilla cuando el contrato termina de cargar
		var pedido = sessionStorage.getItem('rnAbonar');
		sessionStorage.removeItem('rnAbonar');
		if (pedido && pedido === document.getElementById('compra_compra').value) {
			var valor = document.getElementById('abono'), casilla = document.getElementById('toggleAbono'), vueltas = 0;
			var espera = setInterval(function () {
				if (document.getElementById('sobrecosto').value !== '') {
					clearInterval(espera);
					casilla.checked = true;
					toggleInput();
					valor.scrollIntoView({ block: 'center' });
					valor.focus();
					valor.select();
				} else if (++vueltas > 50) {
					clearInterval(espera);
				}
			}, 200);
		}
	});
	@if (is_string($abonoGuardado) && ctype_digit($abonoGuardado))
	window.open('{!! base_url('abono_capital_tiquete?id='.$abonoGuardado) !!}', 'AbonoCapital', 'directories=no, location=no, menubar=no, status=no, toolbar=no, width=320, height=600');
	@endif
</script>
