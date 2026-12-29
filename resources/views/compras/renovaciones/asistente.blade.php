{{-- WCD-REN-001 · Buscar, liquidar y elegir meses para renovar (diseño nuevo). Los datos salen de renovacion_buscar y
     renovacion_liquidar; agregar usa el mismo #btnAgregar de la pantalla. Letra desde 18 px y controles de 52 px. --}}
<style nonce="{!! csp_nonce() !!}">
	.rn { font-size: 1.125rem; line-height: 1.5; margin-bottom: 20px; }
	.rn h2 { font-size: 1.375rem; font-weight: 700; margin: 0 0 10px; }
	.rn h2 label { font-size: inherit !important; font-weight: inherit; }
	.rn h3 { font-size: 1.1875rem; font-weight: 700; margin: 20px 0 10px; }
	.rn-caja { padding: 18px 20px; margin-bottom: 16px; border: 1px solid var(--dl-borde, #c5d0dc); border-radius: 14px; background: var(--dl-superficie-solida, #fff); color: var(--dl-texto, #172b3a); }
	.rn-buscar { display: flex; flex-wrap: wrap; gap: 12px; }
	.rn-buscar select.form-control { flex: 0 1 auto; width: auto; min-width: 0; max-width: 100%; min-height: 56px; text-overflow: ellipsis; }
	#rnContrato, #rnAviso { scroll-margin-top: 150px; }
	.rn-buscar input { flex: 2 1 340px; min-width: 0; min-height: 56px; font-size: 1.25rem; }
	.rn .rn-boton { display: inline-flex; align-items: center; justify-content: center; gap: 10px; min-height: 52px; padding: 10px 20px; font-size: 1.125rem; font-weight: 700; white-space: normal; }
	.rn-lista { display: grid; gap: 10px; margin: 14px 0 0; padding: 0; list-style: none; }
	.rn-fila { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: 6px 16px; align-items: center; width: 100%; min-height: 64px; padding: 12px 16px; text-align: left; font-size: 1.125rem;
		border: 2px solid var(--dl-borde, #c5d0dc); border-radius: 12px; background: transparent; color: inherit; }
	button.rn-fila:hover, button.rn-fila:focus-visible { border-color: #175cd3; }
	.rn-num { font-variant-numeric: tabular-nums; white-space: nowrap; }
	.rn-derecha { text-align: right; }
	.rn-datos { display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: 12px 24px; margin: 0; }
	.rn-datos dt { font-weight: 600; } .rn-datos dd { margin: 0; font-size: 1.25rem; font-weight: 700; overflow-wrap: anywhere; }
	.rn-cliente dd { font-size: 1.125rem; font-weight: 400; } .rn-cliente { margin-bottom: 14px; }
	.rn-debe { margin: 16px 0 0; padding: 12px 16px; border-left: 8px solid #b54708; border-radius: 10px; background: rgba(181, 71, 8, .1); }
	.rn-debe.rn-aldia { border-left-color: #157347; background: rgba(21, 115, 71, .1); }
	.rn-meses { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(230px, 100%), 1fr)); gap: 12px; }
	.rn-mes { min-width: 0; overflow-wrap: anywhere; display: flex; flex-direction: column; min-height: 104px; padding: 12px 16px; text-align: left; font-size: 1.125rem; border: 2px solid #175cd3; border-radius: 12px; background: transparent; color: inherit; }
	.rn-mes strong { display: block; white-space: normal; font-size: 1.3125rem; }
	.rn-mes:hover:not(:disabled) { background: rgba(23, 92, 211, .1); }
	.rn-mes:disabled { border-color: var(--dl-borde, #c5d0dc); border-style: dashed; }
	.rn-mes-aldia { border-color: #157347; border-width: 3px; background: rgba(21, 115, 71, .08); }
	.rn-cuenta { margin-top: 14px; padding-top: 14px; border-top: 1px solid var(--dl-borde, #c5d0dc); }
	.rn-neto { color: #157347; font-weight: 700; } [data-tema="oscuro"] .rn-neto { color: #75d99c; }
	.rn-adelanto { margin-top: 6px; font-weight: 700; }
	.rn select.form-control { min-height: 52px; font-size: 1.125rem; width: auto; }
	.rn-otro .form-control { min-width: 0; max-width: 100%; }
	.rn-otro { display: flex; flex-wrap: wrap; justify-content: flex-end; gap: 10px; }
	.rn-tabla { overflow-x: auto; } .rn-tabla table { width: 100%; font-size: 1.125rem; }
	.rn-tabla th, .rn-tabla td { padding: 10px 12px; border-bottom: 1px solid var(--dl-borde, #c5d0dc); vertical-align: top; }
	.rn-anulada td { text-decoration: line-through; } .rn-anulada td:first-child { text-decoration: none; }
	.rn summary { min-height: 52px; padding: 12px 0; font-size: 1.1875rem; font-weight: 700; cursor: pointer; }
	.rn-estado { display: inline-block; margin-left: 8px; padding: 4px 14px; border-radius: 999px; background: #175cd3; color: #fff; font-size: 1.0625rem; font-weight: 700; vertical-align: middle; }
	.rn-estado[data-e="REMATE"] { background: #b42318; } .rn-estado[data-e="CANDIDATO"] { background: #8a4b08; } .rn-estado[data-e="APLAZADO"] { background: #5b3f9e; } .rn-estado[data-e="DESBLOQUEADO"], .rn-estado[data-e="AL_DIA"] { background: #157347; }
	.rn-gracia { border-left: 8px solid #175cd3; scroll-margin-top: 150px; } .rn-gracia[data-estado="aprobado"] { border-left-color: #157347; } .rn-gracia[data-estado="pendiente"] { border-left-color: #b54708; }
	.rn-gracia-campos { display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 12px 20px; align-items: end; margin-top: 14px; } .rn-gracia-campos[hidden] { display: none; }
	.rn-gracia-campos label { display: block; margin: 0 0 4px; font-weight: 700; } .rn-gracia-campos .form-control { min-height: 52px; font-size: 1.1875rem; }
	#rnGraciaPaga { grid-column: 1 / -1; margin: 0; min-height: 1.5em; font-weight: 700; } .rn-gracia-campos .rn-boton { justify-self: start; }
	#rnContrato:focus { outline: none; box-shadow: none; }
	.rn :focus-visible { outline: 3px solid #175cd3; outline-offset: 2px; }
	#fechaProrroga { min-width: 11rem; }
	#datosRenovacion { font-size: 1.125rem; }
	.wc-renovacion #comprasVigentesProrrogasRetiros .card { scroll-margin-top: 150px; }
	.rn-plegada { display: none !important; }
	.rn-ver { min-height: 52px; font-size: 1.125rem; font-weight: 700; white-space: normal; }
	@media (max-width: 991px) { .rn-fila { grid-template-columns: minmax(0, 1fr); } .rn-derecha { text-align: left; } .rn-otro { justify-content: flex-start; } }
</style>
<section class="rn" id="asistenteRenovacion" aria-label="Renovar un contrato">
	<div class="rn-caja">
		<h2><label for="rnTexto" class="mb-0">¿Qué contrato va a renovar?</label></h2>
		<p class="mb-2" id="rnAyuda">Escriba el número del contrato, la cédula o el nombre del cliente.</p>
		<form class="rn-buscar" id="rnBuscar" role="search">
			<select class="form-control" id="rnSede" data-dl-nativo aria-label="Sucursal del contrato" hidden></select>
			<input type="search" class="form-control" id="rnTexto" autocomplete="off" maxlength="60" aria-describedby="rnAyuda">
			<button type="submit" class="btn btn-primary rn-boton"><i class="fa fa-magnifying-glass" aria-hidden="true"></i> Buscar contrato</button>
		</form>
		<div id="rnAviso" role="status" class="mt-2"></div>
		<ul class="rn-lista" id="rnResultados" hidden></ul>
	</div>
	<div class="rn-caja" id="rnContrato" tabindex="-1" hidden></div>
	{{-- WCD-FIN-019 · Descuento por días de gracia (R-019): lo pide el cajero y lo aprueba un administrador --}}
	<section class="rn-caja rn-gracia" id="rnGracia" aria-labelledby="rnGraciaTitulo" hidden>
		<h2 id="rnGraciaTitulo">Descuento por días de gracia</h2>
		<p id="rnGraciaTexto" role="status" class="mb-0"></p>
		<form id="rnGraciaPedir" class="rn-gracia-campos" hidden>
			<div><label for="rnGraciaValor" id="rnGraciaValorTitulo"></label><input type="text" class="form-control" id="rnGraciaValor" inputmode="numeric" autocomplete="off" required data-dl-keyup="autoFormato(this)" aria-describedby="rnGraciaPaga"></div>
			<div id="rnGraciaDiasCampo" hidden><label for="rnGraciaDias">¿Cuántos días de gracia le da?</label><input type="number" class="form-control" id="rnGraciaDias" min="1" max="365" step="1" inputmode="numeric" aria-describedby="rnGraciaPaga"></div>
			<div id="rnGraciaMotivoCampo"><label for="rnGraciaMotivo">Algo más que deba saber el administrador (opcional)</label><input type="text" class="form-control" id="rnGraciaMotivo" maxlength="280" autocomplete="off"></div>
			<p id="rnGraciaPaga" role="status"></p>
			<button type="submit" class="btn btn-primary rn-boton" id="rnGraciaEnviar"></button>
		</form>
		<p id="rnGraciaFalla" class="text-danger font-weight-bold mb-0 mt-2" role="alert"></p>
	</section>
	@if ($abonoMismoContrato && app(\App\Support\Permisos::class)->tiene([1 => 13, 3 => 14][$tipo_compra] ?? 0))
		{{-- El abono a capital se registra en Retroventa (casilla Abono); aquí solo se abre con el contrato puesto --}}
		<form method="post" action="{!! base_url('retirar_compras') !!}" id="rnAbonar" hidden>
			<input type="hidden" name="tipoCompra" value="{{ $tipo_compra }}"><input type="hidden" name="numeroCompra">
		</form>
	@endif
</section>
<script nonce="{!! csp_nonce() !!}">
	document.addEventListener('DOMContentLoaded', function () {
		var porId = function (id) { return document.getElementById(id); };
		var tipo = @json((int) $tipo_compra), actual = null, agregado = null, vuelta = 0;
		var guia = document.querySelector('.content-heading small');
		if (guia) { guia.textContent = 'Busque el contrato, elija los meses y revise antes de confirmar'; }
		var aviso = porId('rnAviso'), resultados = porId('rnResultados'), panel = porId('rnContrato'), lista = porId('datosRenovacion'), sede = porId('negocio_id');
		var pesos = function (v) { return '$' + Math.round(v).toLocaleString('es-CO'); };
		var fecha = function (f) { return f ? f.split('-').reverse().join('/') : ''; };
		var meses = function (n) { return n + (n === 1 ? ' mes' : ' meses'); };

		//Crea un elemento: los textos de la base entran siempre como texto, nunca como HTML
		function crear(etiqueta, atributos, hijos) {
			var e = document.createElement(etiqueta);
			Object.keys(atributos || {}).forEach(function (k) {
				if (k === 'click') { e.addEventListener('click', atributos[k]); }
				else if (atributos[k] !== false && atributos[k] != null) { e.setAttribute(k, atributos[k] === true ? '' : atributos[k]); }
			});
			[].concat(hijos == null ? [] : hijos).forEach(function (h) { e.append(h); });
			return e;
		}
		function icono(nombre) { return crear('i', { class: 'fa ' + nombre, 'aria-hidden': 'true' }); }
		function datos(clase, pares) {
			return crear('dl', { class: 'rn-datos ' + clase }, pares.map(function (p) { return crear('div', {}, [crear('dt', {}, p[0]), crear('dd', {}, p[1] || 'Sin dato')]); }));
		}
		function pedir(ruta, parametros) {
			parametros.tipo = tipo;
			parametros.negocio_id = sede ? sede.value : '';
			parametros.fecha = porId('fechaProrroga').value;
			return fetch(base_url(ruta) + '?' + new URLSearchParams(parametros), { headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' }, credentials: 'same-origin' })
				.then(function (r) { return r.status === 401 ? { error: 'Su sesión terminó. Actualice la página y vuelva a entrar; no se guardó ningún pago.' } : r.json(); })
				.catch(function () { return { error: 'No se pudo consultar. Revise la conexión e intente de nuevo.' }; });
		}
		function enLista(id) { return !!lista.querySelector('input[name^="numContrato_"][value="' + id + '"]'); }

		//Agrega con el botón de siempre: escribe los datos liquidados, pulsa Agregar y deja la pantalla como estaba
		function agregar(contrato, n) {
			var campos = { compra_id: contrato.id, compra_compra: contrato.numero, cedula: contrato.cedula, valor: contrato.capital, porcentaje: contrato.porcentaje,
				vencimiento: contrato.vence, renova_debe: contrato.debe_neto, mesesVencidos: contrato.meses_debe, mesesRenovar: n };
			var antes = {}, vence = porId('vencimiento'), original = vence.getAttribute('data-fechaco');
			Object.keys(campos).forEach(function (k) { antes[k] = porId(k).value; porId(k).value = campos[k]; });
			vence.setAttribute('data-fechaco', contrato.fecha);
			porId('btnAgregar').dataset.wcCliente = contrato.cliente || (actual ? actual.contrato.cliente : '');
			porId('btnAgregar').click();
			delete porId('btnAgregar').dataset.wcCliente;
			Object.keys(campos).forEach(function (k) { porId(k).value = k === 'mesesRenovar' ? '' : antes[k]; });
			vence.setAttribute('data-fechaco', original || contrato.fecha);
			//Con meses adelantados entra a la lista cuando se acepta el aviso (renovacionInfo.js)
			agregado = { id: contrato.id, texto: 'Contrato ' + contrato.numero + ' agregado: ' + meses(n) + '. Revise el total y la forma de pago.' };
			confirmarAgregado();
		}
		function confirmarAgregado() {
			if (agregado && enLista(agregado.id)) { aviso.textContent = agregado.texto; agregado = null; }
		}
		function adelantados(n) { return n + (n === 1 ? ' mes adelantado' : ' meses adelantados'); }

		function opcion(c, o) {
			var alDia = c.meses_debe > 0 && o.meses === c.meses_debe;
			return crear('button', { type: 'button', class: 'rn-mes' + (alDia ? ' rn-mes-aldia' : ''), disabled: enLista(c.id), click: function () { agregar(c, o.meses); } },
				[crear('strong', {}, 'Pagar ' + meses(o.meses)), crear('strong', { class: 'rn-num' }, pesos(o.valor)),
					c.descuento && o.meses >= c.meses_debe ? crear('strong', { class: 'rn-num rn-neto' }, 'Con el descuento: ' + pesos(o.valor - Math.min(c.descuento.valor, o.valor))) : '', alDia ? crear('span', { class: 'd-block rn-adelanto' }, [icono('fa-circle-check'), ' Queda al día']) : '',
					o.resultado && o.resultado.sale_remate ? crear('span', { class: 'd-block rn-adelanto' }, [icono('fa-lock-open'), ' Sale de remate']) : '',
					o.resultado && o.resultado.pendientes ? crear('span', { class: 'd-block' }, 'Queda debiendo ' + meses(o.resultado.pendientes) + (o.resultado.habiles === null ? '' : ' · ' + o.resultado.habiles + (o.resultado.habiles === 1 ? ' mes hábil' : ' meses hábiles'))) : '', 'Queda hasta el ' + fecha(o.corte),
					o.vence === o.corte ? '' : crear('span', { class: 'd-block' }, 'Es domingo o festivo: vence el ' + fecha(o.vence)),
					o.adelanto ? crear('span', { class: 'd-block rn-adelanto' }, 'Incluye ' + adelantados(o.adelanto) + ': no se devuelve' + (o.adelanto === 1 ? '' : 'n')) : '']);
		}
		function otro(c) {
			var cuantos = crear('select', { class: 'form-control', 'data-dl-nativo': '', 'aria-label': 'Meses del contrato ' + c.numero, disabled: enLista(c.id) },
				Array.from({ length: c.meses_max }, function (_, i) { return crear('option', { value: i + 1 }, meses(i + 1) + ' · ' + pesos(c.valores[i]) + (i < c.meses_debe ? '' : ' (' + adelantados(i + 1 - c.meses_debe) + ')')); }));
			return crear('li', { class: 'rn-fila' }, [
				crear('div', {}, [crear('strong', {}, 'Contrato ' + c.numero), crear('div', {}, c.articulos || ''), 'Vence el ' + fecha(c.vence) + ' · debe ' + pesos(c.debe),
					c.descuento ? crear('div', { class: 'rn-neto' }, 'Tiene un descuento aprobado de ' + pesos(c.descuento.valor) + ' si queda al día') : '']),
				crear('div', { class: 'rn-otro' }, enLista(c.id) ? 'Ya está en la lista' : [cuantos,
					crear('button', { type: 'button', class: 'btn btn-primary rn-boton', click: function () { agregar(c, Number(cuantos.value)); } }, [icono('fa-plus'), ' Agregar'])])]);
		}
		function historial(filas) {
			var cuerpo = filas.map(function (h) {
				var abono = h.clase === 'ABONO';
				return crear('tr', { class: h.activo ? '' : 'rn-anulada' }, [
					crear('td', {}, (abono ? 'Abono a capital' : 'Renovación') + ' N.º ' + h.numero + (h.activo ? '' : ' (anulado)')), crear('td', { class: 'rn-num' }, fecha(h.fecha)),
					crear('td', {}, abono ? 'Capital: ' + pesos(h.capital) : meses(h.meses) + (h.vence ? ', hasta el ' + fecha(h.vence) : '')),
					crear('td', { class: 'rn-num rn-derecha' }, h.descuento ? [pesos(h.valor), crear('br'), 'Descuento ' + pesos(h.descuento)] : pesos(h.valor)), crear('td', {}, h.sede || ''), crear('td', {}, h.usuario || '')]);
			});
			return crear('details', {}, [crear('summary', {}, 'Historial de renovaciones y abonos (' + filas.length + ')'),
				filas.length ? crear('div', { class: 'rn-tabla', tabindex: '0', role: 'region', 'aria-label': 'Historial del contrato' }, crear('table', {}, [
					crear('thead', {}, crear('tr', {}, ['Operación', 'Fecha', 'Resultado', 'Valor', 'Se pagó en', 'Usuario'].map(function (t) { return crear('th', { scope: 'col', class: t === 'Valor' ? 'rn-derecha' : '' }, t); }))),
					crear('tbody', {}, cuerpo)])) : 'Este contrato no tiene renovaciones ni abonos.']);
		}
		function pintar() {
			if (!actual) { panel.hidden = dg.hidden = true; vueltaG++; clearTimeout(relojG); return; }
			var c = actual.contrato, abierto = panel.querySelector('details[open]');
			var hoy = c.situacion;
			var hijos = [crear('h2', {}, ['Contrato ' + c.numero + ' · ' + c.cliente, hoy ? crear('span', { class: 'rn-estado', 'data-e': hoy.estado_antes }, hoy.estado_antes_nombre) : '']),
				datos('rn-cliente', [['Cédula', c.cedula], ['Teléfono', c.telefono], ['Artículos', c.articulos], ['Estado', c.estado]]),
				datos('', [['Capital', pesos(c.capital)], ['Interés de un mes', pesos(c.valor_mes) + ' (' + c.porcentaje.toLocaleString('es-CO') + '\u00a0%)'], ['Fecha del contrato', fecha(c.fecha)], ['Vence', fecha(c.vence)]]),
				//Los mismos nombres de la pantalla de siempre (WCD-UX-022)
				datos('rn-cuenta', [['Meses transcurridos', String(c.meses)], ['Renovaciones pagadas', pesos(c.pagado)], ['Renovaciones por pagar', pesos(Math.max(0, c.debe))], ['Total si retira hoy', pesos(c.capital + Math.max(0, c.debe))]])];
			if (!actual.renovable) {
				hijos.push(crear('p', { class: 'rn-debe' }, 'Este contrato no se puede renovar porque su estado es ' + c.estado + '.'));
			} else {
				hijos.push(c.meses_debe
					? crear('p', { class: 'rn-debe' }, ['Debe ', crear('strong', {}, meses(c.meses_debe) + ': ' + pesos(c.debe)), ' a la fecha de pago.', hoy && (hoy.estado_antes === 'REMATE' || hoy.estado_antes === 'CANDIDATO') ? crear('span', { class: 'd-block' }, hoy.estado_antes === 'REMATE' ? 'Está en remate. Con pagar un mes sale automáticamente.' : 'Ya puede entrar a remate. Con pagar un mes queda protegido.') : ''])
					: crear('p', { class: 'rn-debe rn-aldia' }, [icono('fa-circle-check'), ' El contrato está al día. No tiene meses por pagar a esta fecha.' + (c.adelantados ? ' Ya tiene ' + adelantados(c.adelantados) + '.' : '')]));
			}
			if (estadoG && estadoG.puede && estadoG.id === c.id) {
				hijos.push(crear('button', { type: 'button', class: 'btn btn-outline-primary rn-boton mt-3', id: 'rnGraciaVer', click: function () { dg.scrollIntoView({ block: 'start' }); } },
					[icono('fa-calendar-day'), estadoG.aprobado ? ' Ver el descuento aprobado' : ' Se pasó ' + dias(estadoG.dias) + ': descuento por días de gracia']));
			}
			if (actual.opciones.length) {
				var tope = c.meses_max - c.meses_debe;
				hijos.push(crear('h3', {}, enLista(c.id) ? 'Este contrato ya está en la lista' : '¿Cuántos meses paga el cliente?'),
					tope > 0 ? crear('p', {}, 'Puede pagar hasta ' + adelantados(tope) + '. Ese dinero no se devuelve aunque retire la prenda antes.') : '',
					crear('div', { class: 'rn-meses' }, actual.opciones.map(function (o) { return opcion(c, o); })));
			}
			if (lista.querySelector('input[name^="numContrato_"]')) {
				hijos.push(crear('button', { type: 'button', class: 'btn btn-success rn-boton mt-3', click: function () {
					lista.closest('.card').scrollIntoView({ block: 'start' });
					var medio = document.querySelector('input[name="medio_pago"]:checked');
					if (medio) { medio.focus({ preventScroll: true }); }
				} }, [icono('fa-arrow-down'), ' Continuar con el pago']));
			}
			if (actual.otros.length) {
				hijos.push(crear('h3', {}, 'Otros contratos de este cliente con meses por pagar'), crear('ul', { class: 'rn-lista' }, actual.otros.map(otro)));
			}
			var abonar = porId('rnAbonar');
			if (abonar && actual.renovable && (!sede || sede.value === @json((string) app(\App\Support\CodeIgniter\SesionCi::class)->get('negocioId')))) {
				hijos.push(crear('h3', {}, 'Abono a capital'), crear('p', {}, c.meses_debe
						? 'Si el cliente trae más dinero, puede pagar los meses que debe y abonar a capital en una sola operación.'
						: 'Baja el capital y el valor de cada mes. El contrato sigue con el mismo número.'), crear('button', { type: 'button', class: 'btn btn-primary rn-boton', click: function () {
						abonar.elements.numeroCompra.value = c.numero;
						sessionStorage.setItem('rnAbonar', c.numero);
						abonar.requestSubmit();
					} }, [icono('fa-piggy-bank'), c.meses_debe ? ' Pagar los meses y abonar a capital' : ' Abonar a capital']));
			}
			hijos.push(historial(actual.historial));
			panel.replaceChildren.apply(panel, hijos);
			if (abierto) { panel.querySelector('details').open = true; }
			panel.hidden = false;
		}
		function liquidar(numero, enfocar) {
			var mia = ++vuelta;
			pedir('renovacion_liquidar', { numero: numero }).then(function (r) {
				if (mia !== vuelta) { return; }
				actual = r.error ? null : r;
				if (actual) { [actual.contrato].concat(actual.otros).forEach(anotarDescuento); }
				gracia(false);
				aviso.textContent = r.error || '';
				pintar();
				if (enfocar && actual) { panel.focus({ preventScroll: true }); panel.scrollIntoView({ block: 'start' }); }
			});
		}
		//Descuento por días de gracia: lo aprobado se usa solo al agregar el contrato (rediseno_contratos lo resta y lo envía)
		var dg = porId('rnGracia'), estadoG = null, relojG = null, vueltaG = 0;
		function anotarDescuento(c) {
			if (c.descuento) { window.wcDescuentos[c.id] = { valor: c.descuento.valor, meses: c.meses_debe }; } else { delete window.wcDescuentos[c.id]; }
			try { sessionStorage.setItem('wcDescuentos', JSON.stringify(window.wcDescuentos)); } catch (x) { /* sin almacenamiento */ }
			if (window.wcPintarRenovacion) { window.wcPintarRenovacion(); }
		}
		function propia() { return !sede || sede.value === @json((string) app(\App\Support\CodeIgniter\SesionCi::class)->get('negocioId')); }
		function numero(t) { return Number(String(t).replace(/\D/g, '')) || 0; }
		function dias(n) { return n + (Number(n) === 1 ? ' día' : ' días'); }
		function preguntar(id) { return pedir('renovacion_gracia', { compra: id }); }
		function gracia(otraVez) {
			clearTimeout(relojG);
			var mia = ++vueltaG, c = actual && actual.contrato;
			if (!c || !actual.renovable || !propia() || !(c.debe > 0)) { dg.hidden = true; estadoG = null; return; }
			if (!otraVez) { dg.hidden = true; porId('rnGraciaPedir').reset(); porId('rnGraciaFalla').textContent = ''; }
			preguntar(c.id).then(function (d) {
				if (mia !== vueltaG) { return; }
				if (d.error) { if (otraVez && estadoG) { relojG = setTimeout(function () { gracia(true); }, 20000); } return; }
				var llego = d.aprobado && !c.descuento;
				d.id = Number(d.id); estadoG = d;
				if (llego) { liquidar(c.numero, false); return; }
				pintarGracia();
				pintar();
			});
		}
		function pintarGracia() {
			var d = estadoG, p = d.peticion, estado = '', lleva, texto;
			dg.hidden = !d.puede;
			if (!d.puede) { return; }
			lleva = 'El último mes que debe empezó el ' + fecha(d.corte) + ' y el cliente lleva ' + dias(d.dias) + '. ';
			if (d.aprobado) {
				estado = 'aprobado';
				texto = 'Descuento aprobado: ' + pesos(d.aprobado.valor) + '. Sirve hasta el ' + fecha(d.aprobado.vence) + ' y se usa una sola vez. Elija los meses que debe y se descuenta solo.';
			} else if (p && p.estado === 'pendiente') {
				estado = 'pendiente';
				texto = 'Petición N.º ' + p.id + ' en revisión: descuento de ' + pesos(p.valor) + '. Cuando un administrador la apruebe, aparecerá aquí. Si no quiere esperar, puede renovar sin descuento.';
				relojG = setTimeout(function () { gracia(true); }, 20000);
			} else {
				texto = lleva + (d.administrador ? 'Usted puede darle un descuento y decidir hasta cuándo sirve.' : 'Si le van a dar un descuento por esos días, pídalo aquí: lo aprueba un administrador.')
					+ (p && p.estado === 'rechazada' ? ' La petición N.º ' + p.id + ' fue rechazada: ' + (p.respuesta || 'sin motivo') + '.' : '');
			}
			dg.dataset.estado = estado;
			if (porId('rnGraciaTexto').textContent !== texto) { porId('rnGraciaTexto').textContent = texto; }
			porId('rnGraciaPedir').hidden = estado !== '';
			porId('rnGraciaValorTitulo').textContent = d.administrador ? '¿Cuánto le descuenta?' : '¿Cuánto descuento pide?';
			porId('rnGraciaDiasCampo').hidden = !d.administrador;
			porId('rnGraciaDias').required = d.administrador;
			porId('rnGraciaDias').min = d.dias;
			porId('rnGraciaMotivoCampo').hidden = d.administrador;
			porId('rnGraciaEnviar').replaceChildren(icono(d.administrador ? 'fa-check' : 'fa-paper-plane'), d.administrador ? ' Dar el descuento' : ' Pedir aprobación');
			cuenta();
		}
		function cuenta() {
			var v = numero(porId('rnGraciaValor').value), n = Number(porId('rnGraciaDias').value), p, hasta, dice = '';
			if (!estadoG || !v) { porId('rnGraciaPaga').textContent = ''; return; }
			if (v > estadoG.debe) { dice = 'El descuento no puede pasar de lo que debe: ' + pesos(estadoG.debe) + '.'; }
			else {
				dice = 'Debe ' + pesos(estadoG.debe) + ', se le descuentan ' + pesos(v) + ' y paga ' + pesos(estadoG.debe - v) + '.';
				if (estadoG.administrador && n >= estadoG.dias) {
					p = estadoG.corte.split('-'); hasta = new Date(p[0], p[1] - 1, Number(p[2]) + n);
					dice += ' Sirve hasta el ' + ('0' + hasta.getDate()).slice(-2) + '/' + ('0' + (hasta.getMonth() + 1)).slice(-2) + '/' + hasta.getFullYear() + '.';
				}
			}
			porId('rnGraciaPaga').textContent = dice;
		}
		porId('rnGraciaPedir').addEventListener('input', cuenta);
		porId('rnGraciaPedir').addEventListener('submit', function (e) {
			e.preventDefault();
			var boton = porId('rnGraciaEnviar'), falla = porId('rnGraciaFalla');
			falla.textContent = '';
			boton.disabled = true;
			$.ajax({ type: 'POST', url: base_url('renovacion_gracia_pedir'), dataType: 'json', data: { compra: actual.contrato.id, fecha: porId('fechaProrroga').value,
				valor: porId('rnGraciaValor').value, dias: porId('rnGraciaDias').value, motivo: porId('rnGraciaMotivo').value } })
				.done(function (d) { if (d.ok) { gracia(true); } else { falla.textContent = d.mensaje; } })
				.fail(function () { falla.textContent = 'No se pudo enviar. Revise la conexión e intente de nuevo.'; })
				.always(function () { boton.disabled = false; });
		});
		//Después de recargar la página, lo anotado se confirma: el descuento pudo vencer o usarse en otro equipo
		window.addEventListener('load', function () {
			Object.keys(window.wcDescuentos).forEach(function (id) {
				if (!enLista(id)) { anotarDescuento({ id: id }); return; }
				preguntar(id).then(function (d) { if (!d.error && !d.aprobado) { anotarDescuento({ id: id }); } });
			});
		});
		function elegir(numero) {
			resultados.hidden = true;
			porId('compra_compra').value = numero;
			$('#compra_compra').trigger('change');
			porId('rnContrato').focus();
		}
		porId('rnBuscar').addEventListener('submit', function (e) {
			e.preventDefault();
			var texto = porId('rnTexto').value.trim();
			if (texto.length < (/^\d+$/.test(texto) ? 1 : 3)) { aviso.textContent = 'Escriba el número del contrato, la cédula o al menos 3 letras del nombre.'; return; }
			aviso.textContent = 'Buscando…';
			//Al buscar otro contrato, el anterior deja de verse: así no se renueva el que no es
			var mia = ++vuelta;
			actual = null; porFecha = '';
			resultados.hidden = true;
			pintar();
			pedir('renovacion_buscar', { q: texto }).then(function (r) {
				if (mia !== vuelta) { return; }
				var filas = r.contratos || [];
				aviso.textContent = r.error || (filas.length ? '' : 'No hay contratos por renovar con esos datos en la sucursal elegida.');
				//El número exacto del contrato abre de una vez, aunque aparezca dentro de otras cédulas o números
				var exacta = filas.some(function (c) { return String(c.cedula) === texto; }) ? null : filas.find(function (c) { return String(c.numero) === texto; });
				if (exacta || filas.length === 1) { elegir((exacta || filas[0]).numero); return; }
				resultados.replaceChildren.apply(resultados, filas.map(function (c) {
					return crear('li', {}, crear('button', { type: 'button', class: 'rn-fila', click: function () { elegir(c.numero); } }, [
						crear('span', {}, [crear('strong', {}, 'Contrato ' + c.numero + ' · ' + c.cliente), crear('br'), 'Cédula ' + c.cedula + (c.articulos ? ' · ' + c.articulos : '')]),
						crear('span', { class: 'rn-derecha rn-num' }, [crear('strong', {}, c.meses_debe ? 'Debe ' + pesos(c.debe) : 'Al día'), crear('br'), 'Vence el ' + fecha(c.vence)])]));
				}));
				resultados.hidden = filas.length === 0;
				if (filas.length === {{ \App\Services\Compras\LiquidacionRenovacionService::LIMITE }}) { aviso.textContent = 'Se muestran los primeros ' + filas.length + '. Escriba más datos para encontrar los demás.'; }
			});
		});
		var pedido = '';
		$('#compra_compra').on('change', function () { pedido = this.value; if (pedido) { liquidar(pedido, true); } });
		//Con otra fecha cambian los meses que debe: lo anterior se quita y vuelve con la cuenta nueva (WCD-FIX-041)
		var porFecha = '';
		$('#fechaProrroga').on('change', function () {
			if (actual) { porFecha = actual.contrato.numero; }
			if (!porFecha || (porId('compra_compra').value && String(porId('compra_compra').value) !== String(porFecha))) { return; }
			actual = null;
			pintar();
			aviso.textContent = 'Calculando con la fecha nueva…';
			liquidar(porFecha, false);
		});
		//Una operación es de una sola sucursal: con contratos en la lista no se cambia
		if (sede) {
			var elegida = sede.value, copia = porId('rnSede');
			copia.replaceChildren.apply(copia, Array.from(sede.options, function (o) { return new Option(o.text.trim(), o.value, false, o.selected); }));
			copia.hidden = false;
			copia.addEventListener('change', function () { sede.value = copia.value; sede.dispatchEvent(new Event('change', { bubbles: true })); copia.value = sede.value; });
			sede.addEventListener('change', function (e) {
				if (sede.value !== elegida && lista.querySelector('input[name^="numContrato_"]')) {
					e.stopImmediatePropagation();
					sede.value = elegida;
					aviso.textContent = 'La lista ya tiene contratos de esta sucursal. Termine esa renovación o pulse Limpiar antes de cambiar de sucursal.';
					aviso.scrollIntoView({ block: 'center' });
					return;
				}
				elegida = copia.value = sede.value;
				vuelta++; //Lo que venga en camino es de la otra sucursal
				actual = null; porFecha = ''; resultados.hidden = true; aviso.textContent = '';
				pintar();
			}, true);
		}
		//Lo que ya muestra la liquidación queda plegado; se abre con el botón o si falta un dato de ahí
		var cuerpo = porId('comprasVigentesProrrogasRetiros').querySelector('form') || porId('comprasVigentesProrrogasRetiros');
		var ficha = Array.from(cuerpo.children).filter(function (e) { return e.matches('div') && !e.contains(lista); });
		//Los meses se eligen arriba: el campo y el botón de siempre salen con la ficha, para que no haya dos maneras a la vista (WCD-UX-022)
		var manual = [document.querySelector('label[for="mesesRenovar"]'), porId('mesesRenovar').closest('.form-inline > div'), porId('btnAgregar')].filter(Boolean);
		var ver = crear('button', { type: 'button', class: 'btn btn-outline-primary rn-ver mb-3', click: function () { plegar(!ficha[0].hidden); } });
		function plegar(si) {
			ficha.forEach(function (e) { e.hidden = si; e.classList.toggle('rn-plegada', si); });
			manual.forEach(function (e) { e.classList.toggle('rn-plegada', si); });
			ver.setAttribute('aria-expanded', String(!si));
			ver.replaceChildren(icono(si ? 'fa-chevron-down' : 'fa-chevron-up'), si ? ' Ver la ficha completa del contrato' : ' Ocultar la ficha del contrato');
		}
		if (ficha.length) {
			cuerpo.insertBefore(ver, ficha[0]);
			plegar(true);
			cuerpo.addEventListener('invalid', function (e) {
				if (!e.target.closest('.rn-plegada')) { return; }
				if (lista.querySelector('input[name^="numContrato_"]')) { plegar(false); return; }
				e.preventDefault();
				aviso.textContent = 'Primero busque el contrato y elija los meses que paga el cliente.';
				porId('rnTexto').focus();
			}, true);
		}
		new MutationObserver(function () { pintar(); confirmarAgregado(); }).observe(lista, { childList: true });
		if (porId('compra_compra').value) { liquidar(porId('compra_compra').value, false); }
		else { window.addEventListener('load', function () { porId('rnTexto').focus(); }); }
	});
</script>
