{{-- WCD-CON-001 · Consulta de contratos con el diseño nuevo: buscar por número, cédula o nombre, ver de un vistazo cliente,
     estado, capital y deuda, y la historia completa. Los datos salen de contrato_buscar y contrato_ficha; Renovar y Retirar
     usan las rutas de siempre. La ficha anterior queda plegada debajo. --}}
@php
	$permisos = app(\App\Support\Permisos::class);
	$negocioActual = (string) $sesion->get('negocioId');
	$sedes = (array) $sesion->get('negocios', []);
	$puedeRenovar = $permisos->tiene([1 => 9, 3 => 10, 4 => 11][$tipo_compra]);
	$puedeRetirar = $permisos->tiene([1 => 13, 3 => 14, 4 => 15][$tipo_compra]);
@endphp
<style nonce="{!! csp_nonce() !!}">
	.cf { font-size: 1.125rem; line-height: 1.5; margin-bottom: 20px; }
	.cf h2 label { font-size: 1.375rem !important; }
	.cf h2 { margin: 0 0 10px; font-size: 1.375rem; font-weight: 700; }
	.cf h3 { margin: 24px 0 10px; font-size: 1.1875rem; font-weight: 700; }
	.cf-caja { padding: 18px 20px; margin-bottom: 16px; border: 1px solid var(--dl-borde, #c5d0dc); border-radius: 14px; background: var(--dl-superficie-solida, #fff); color: var(--dl-texto, #172b3a); }
	#cfContrato { scroll-margin-top: 150px; }
	.cf-buscar { display: flex; flex-wrap: wrap; gap: 12px; align-items: center; }
	.cf-buscar input[type="search"] { flex: 2 1 340px; min-height: 56px; font-size: 1.25rem; }
	.cf-buscar select.form-control { flex: 0 1 auto; width: auto; min-width: 0; max-width: 100%; min-height: 56px; font-size: 1.125rem; text-overflow: ellipsis; }
	.cf-abiertos { display: inline-flex; align-items: center; gap: 10px; min-height: 44px; margin: 8px 0 0; cursor: pointer; }
	.cf-abiertos input { width: 24px; height: 24px; }
	.cf .cf-boton { display: inline-flex; align-items: center; justify-content: center; gap: 10px; min-height: 52px; padding: 10px 20px; font-size: 1.125rem; font-weight: 700; white-space: normal; }
	.cf-lista { display: grid; gap: 10px; margin: 14px 0 0; padding: 0; list-style: none; }
	.cf-fila { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: 6px 16px; align-items: center; width: 100%; min-height: 64px; padding: 12px 16px; text-align: left; font-size: 1.125rem;
		border: 2px solid var(--dl-borde, #c5d0dc); border-radius: 12px; background: transparent; color: inherit; }
	.cf-fila:hover, .cf-fila:focus-visible { border-color: #175cd3; }
	.cf-num { font-variant-numeric: tabular-nums; }
	.cf-derecha { text-align: right; }
	.cf-articulo { margin: 10px 0 12px; font-weight: 700; }
	.cf-articulo:empty { display: none; }
	.cf-cabeza { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: flex-start; gap: 12px; }
	.cf-estado { display: inline-block; padding: 6px 16px; border-radius: 999px; font-weight: 700; color: #fff; background: #44546a; }
	.cf-estado[data-estado="1"] { background: #175cd3; } .cf-estado[data-estado="2"] { background: #157347; }
	.cf-estado[data-estado="8"] { background: #8a4b08; } .cf-estado[data-estado="7"] { background: #b42318; }
	.cf-remate { display: inline-block; padding: 3px 12px; border-radius: 999px; background: #175cd3; color: #fff; font-weight: 700; }
	.cf-remate[data-e="REMATE"] { background: #b42318; } .cf-remate[data-e="CANDIDATO"] { background: #8a4b08; } .cf-remate[data-e="APLAZADO"] { background: #5b3f9e; } .cf-remate[data-e="DESBLOQUEADO"], .cf-remate[data-e="AL_DIA"] { background: #157347; }
	.cf-datos { display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: 12px 24px; margin: 0; }
	.cf-datos dt { font-size: 1rem; font-weight: 600; color: var(--dl-texto-suave, #44546a); } .cf-datos dd { margin: 0; overflow-wrap: anywhere; }
	.cf-cifras { margin-top: 16px; }
	.cf-cifras dd { font-size: 1.375rem; font-weight: 800; font-variant-numeric: tabular-nums; overflow-wrap: normal; }
	.cf-debe { margin: 16px 0 0; padding: 12px 16px; border-left: 8px solid #b54708; border-radius: 10px; background: rgba(181, 71, 8, .1); }
	.cf-debe.cf-bien { border-left-color: #157347; background: rgba(21, 115, 71, .1); }
	.cf-acciones { display: flex; flex-wrap: wrap; gap: 12px; margin-top: 18px; }
	.cf .cf-acciones .cf-boton { margin: 0 !important; }
	.cf-tabla table { width: 100%; font-size: 1.0625rem; }
	.cf-tabla th, .cf-tabla td { padding: 10px 12px; border-bottom: 1px solid var(--dl-borde, #c5d0dc); vertical-align: top; }
	.cf-tabla tr.cf-anulada td:not(:first-child) { text-decoration: line-through; }
	.cf :focus-visible { outline: 3px solid #175cd3; outline-offset: 2px; }
	.cf #cfContrato:focus, .cf #cfContrato:focus-visible { outline: none !important; box-shadow: none !important; }
	.cf-ver { min-height: 52px; margin-bottom: 16px; font-size: 1.125rem; font-weight: 700; white-space: normal; }
	.cf-plegada { display: none !important; }
	@media (max-width: 767.98px) {
		.cf-fila { grid-template-columns: minmax(0, 1fr); } .cf-derecha { text-align: left; } .cf-acciones .cf-boton { flex: 1 1 100%; }
		.cf-datos { grid-template-columns: repeat(auto-fit, minmax(7.6rem, 1fr)); gap: 12px 16px; } .cf-cifras dd { font-size: 1.25rem; }
		.cf-cifras { grid-template-columns: repeat(auto-fit, minmax(7.6rem, 1fr)); } /* con letra extragrande, una columna: un valor no se parte en dos renglones */
	}
	/* La historia se lee como tarjetas cuando la tabla no cabe: depende del espacio y del tamaño de letra, no del equipo */
	.cf-tabla { container-type: inline-size; }
	@container (max-width: 58rem) {
		.cf-tabla td { overflow-wrap: anywhere; }
		.cf-tabla thead { display: none; } .cf-tabla tr { display: block; padding: 10px 0; border-bottom: 1px solid var(--dl-borde, #c5d0dc); }
		.cf-tabla td { display: block; padding: 2px 0; border: 0; text-align: left; } .cf-tabla td:empty { display: none; }
		.cf-tabla td[data-t]::before { content: attr(data-t) ': '; font-weight: 600; } .cf-tabla td:first-child { font-weight: 700; }
	}
</style>
<section class="cf" id="consultaContrato" aria-label="Consultar un contrato">
	<div class="cf-caja">
		<h2><label for="cfTexto" class="mb-0">¿Qué contrato busca?</label></h2>
		<p class="mb-2" id="cfAyuda">Escriba el número del contrato, la cédula o el nombre del cliente.</p>
		<form class="cf-buscar" id="cfBuscar" role="search">
			@if (count($sedes) > 1)
				<select class="form-control" id="cfSede" data-dl-nativo aria-label="Sucursal del contrato">
					@foreach ($sedes as $id => $nombre)
						<option value="{{ $id }}" @selected((string) $id === $negocioActual)>{{ $nombre }}</option>
					@endforeach
				</select>
			@endif
			<input type="search" class="form-control" id="cfTexto" autocomplete="off" maxlength="60" aria-describedby="cfAyuda">
			<button type="submit" class="btn btn-primary cf-boton"><i class="fa fa-magnifying-glass" aria-hidden="true"></i> Buscar contrato</button>
		</form>
		<label class="cf-abiertos"><input type="checkbox" id="cfAbiertos"> Mostrar solo los contratos sin retirar</label>
		<div id="cfAviso" role="status" class="mt-2"></div>
		<ul class="cf-lista" id="cfResultados" hidden></ul>
	</div>
	<div class="cf-caja" id="cfContrato" tabindex="-1" hidden></div>
	{!! form_open('renovar_compras', 'id="cfRenovar" hidden') !!}
		<input type="hidden" name="tipoCompra" value="{{ $tipo_compra }}"><input type="hidden" name="numeroCompra"><input type="hidden" name="negocio_id">
	{!! form_close() !!}
	{!! form_open('retirar_compras', 'id="cfRetirar" hidden') !!}
		<input type="hidden" name="tipoCompra" value="{{ $tipo_compra }}"><input type="hidden" name="numeroCompra">
	{!! form_close() !!}
</section>
<script nonce="{!! csp_nonce() !!}">
	document.addEventListener('DOMContentLoaded', function () {
		var porId = function (id) { return document.getElementById(id); };
		var tipo = @json((int) $tipo_compra), propia = @json($negocioActual), puede = @json(['renovar' => $puedeRenovar, 'retirar' => $puedeRetirar]);
		var aviso = porId('cfAviso'), resultados = porId('cfResultados'), panel = porId('cfContrato'), sede = porId('cfSede'), vuelta = 0;
		var tarjeta = porId('comprasConsultas').closest('.card');
		var pesos = function (v) { return '$' + Math.round(v).toLocaleString('es-CO'); };
		var fecha = function (f) { return f ? f.split('-').reverse().join('/') : ''; };
		var meses = function (n) { return n + (n === 1 ? ' mes' : ' meses'); };
		var sedeElegida = function () { return sede ? sede.value : propia; };
		document.body.classList.add('wc-consulta');
		var guia = document.querySelector('.content-heading small');
		if (guia) { guia.textContent = 'Busque un contrato para ver lo que debe, sus artículos y toda su historia'; }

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
			return crear('dl', { class: 'cf-datos ' + clase }, pares.map(function (p) { return crear('div', {}, [crear('dt', {}, p[0]), crear('dd', {}, p[1] || 'Sin dato')]); }));
		}
		function tabla(nombre, titulos, filas) {
			return crear('div', { class: 'cf-tabla', tabindex: '0', role: 'region', 'aria-label': nombre }, crear('table', {}, [
				crear('thead', {}, crear('tr', {}, titulos.map(function (t) { return crear('th', { scope: 'col', class: t === 'Valor' ? 'cf-derecha' : '' }, t); }))),
				crear('tbody', {}, filas.map(function (f) {
					return crear('tr', { class: f.anulada ? 'cf-anulada' : '' }, f.celdas.map(function (c, i) { return crear('td', { 'data-t': i && c ? titulos[i] : null, class: titulos[i] === 'Valor' ? 'cf-num cf-derecha' : '' }, c || ''); }));
				}))]));
		}
		function pedir(ruta, parametros) {
			parametros.tipo = tipo;
			parametros.negocio_id = sedeElegida();
			return fetch(base_url(ruta) + '?' + new URLSearchParams(parametros), { headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' }, credentials: 'same-origin' })
				.then(function (r) { return r.status === 401 ? { error: 'Su sesión terminó. Actualice la página y vuelva a entrar.' } : r.json(); })
				.catch(function () { return { error: 'No se pudo consultar. Revise la conexión e intente de nuevo.' }; });
		}
		function enviar(formulario, numero) {
			var f = porId(formulario);
			f.elements.numeroCompra.value = numero;
			if (f.elements.negocio_id) { f.elements.negocio_id.value = sedeElegida(); }
			f.requestSubmit();
		}
		function abrir(ruta, nombre) { window.open(base_url(ruta), nombre); }

		function suceso(h) {
			var detalle = '';
			if (h.clase === 'RENOVACION') { detalle = meses(h.meses) + (h.vence ? ', hasta el ' + fecha(h.vence) : ''); }
			else if (h.clase === 'ABONO') { detalle = 'El capital quedó en ' + pesos(h.capital); }
			else if (h.clase === 'CONTRATO') { detalle = h.caja ? 'Egreso de caja de ' + pesos(h.caja.egreso) + (h.caja.activa ? '' : ' (anulado)') : 'Se creó el contrato'; }
			return { anulada: !h.activo, celdas: [h.titulo + ' N.º ' + h.numero + (h.activo ? '' : ' (anulado)'), fecha(h.fecha), detalle, pesos(h.valor), h.sede, h.usuario] };
		}
		function pintar(r) {
			var c = r.contrato, propio = sedeElegida() === propia;
			var hijos = [crear('div', { class: 'cf-cabeza' }, [crear('h2', {}, 'Contrato ' + c.numero + ' · ' + c.cliente), crear('span', { class: 'cf-estado', 'data-estado': c.estado_id }, c.estado)]),
				datos('', [['Cédula', c.cedula], ['Teléfono', c.telefono], ['Dirección', c.direccion], ['Avaluador', c.avaluador]]),
				crear('p', { class: 'cf-articulo' }, r.articulos.map(function (a) { return a.detalle; }).join(', ') || (r.vehiculo ? [r.vehiculo.Clase, r.vehiculo.Placa].filter(Boolean).join(' ') : '')),
				datos('cf-cifras', [['Capital', pesos(c.capital)], ['Interés de un mes', pesos(c.valor_mes) + ' (' + c.porcentaje.toLocaleString('es-CO') + '\u00a0%)'], ['Fecha del contrato', fecha(c.fecha)], ['Vence', fecha(c.vence)]]
					.concat(c.original !== c.capital || r.situacion ? [['Capital original', pesos(r.historial[r.historial.length - 1].valor)]] : []))];
			if (!c.abierto) {
				hijos.push(crear('p', { class: 'cf-debe cf-bien' }, 'Este contrato está ' + c.estado.toLowerCase().replace(/ada$/, 'ado') + '. No tiene meses por pagar.'));
			} else if (c.meses_debe) {
				hijos.push(crear('p', { class: 'cf-debe' }, ['Debe ', crear('strong', {}, meses(c.meses_debe) + ': ' + pesos(c.debe)), '. Para retirar hoy paga ', crear('strong', {}, pesos(c.retirar)), '.']));
			} else {
				hijos.push(crear('p', { class: 'cf-debe cf-bien' }, [icono('fa-circle-check'), ' Está al día. Para retirar hoy paga ', crear('strong', {}, pesos(c.retirar)), '.']));
			}
			//WCD-UX-026 · Meses, estado frente al remate y sus entradas y salidas (regla del 28-dic-2026)
			var hoy = r.situacion;
			if (hoy) {
				hijos.push(crear('h3', {}, 'Meses y remate'), datos('', [['Estado actual', crear('span', { class: 'cf-remate', 'data-e': hoy.estado_antes }, hoy.estado_antes_nombre)], ['Meses transcurridos', String(c.meses)],
					['Meses pagados', String(r.historial.reduce(function (n, h) { return n + (h.clase === 'RENOVACION' && h.activo ? h.meses : 0); }, 0))], ['Meses pendientes', String(hoy.debidos)]]
					.concat(hoy.habiles === null ? [] : [['Meses hábiles', hoy.habiles + (hoy.habiles_hasta ? ' (estimado hasta el ' + fecha(hoy.habiles_hasta) + ')' : '')]])
					.concat([['Última renovación', hoy.ultima_renovacion ? fecha(hoy.ultima_renovacion) : 'Ninguna']])
					.concat(hoy.remate_desde ? [['Fecha estimada para remate', fecha(hoy.remate_desde)]] : [])));
			}
			if (r.remates && r.remates.length) {
				hijos.push(crear('h3', {}, 'Entradas y salidas de remate'), tabla('Entradas y salidas de remate', ['Qué pasó', 'Fecha', 'Motivo', 'Meses pendientes', 'Sucursal', 'Usuario'], r.remates.map(function (m) {
					return { celdas: [m.movimiento, fecha(m.fecha), m.motivo, m.pendientes === null ? '' : String(m.pendientes), m.sede, m.usuario] };
				})));
			}
			var acciones = [];
			if (c.abierto && puede.renovar) { acciones.push(crear('button', { type: 'button', class: 'btn btn-primary cf-boton', click: function () { enviar('cfRenovar', c.numero); } }, [icono('fa-rotate'), ' Renovar este contrato'])); }
			if (c.abierto && puede.retirar && propio) { acciones.push(crear('button', { type: 'button', class: 'btn btn-success cf-boton', click: function () { enviar('cfRetirar', c.numero); } }, [icono('fa-upload'), ' Retirar'])); }
			if (c.estado_id !== 7) { acciones.push(crear('button', { type: 'button', class: 'btn btn-outline-primary cf-boton', click: function () { abrir((tipo === 4 ? 'contrato_vehiculo' : 'contrato') + '?idCompra=' + c.id, 'Contrato'); } }, [icono('fa-print'), ' Imprimir contrato'])); }
			if (propio) {
				acciones.push(crear('button', { type: 'button', class: 'btn btn-outline-primary cf-boton', click: function () { porId('compra_id').value = c.id; porId('btnImagenes').click(); } }, [icono('fa-images'), ' Fotos']),
					crear('button', { type: 'button', class: 'btn btn-outline-primary cf-boton', click: function () { porId('compra_id').value = c.id; porId('btnHistorialProrrogas').click(); } }, [icono('fa-clock-rotate-left'), ' Imprimir historial']));
			}
			hijos.push(crear('div', { class: 'cf-acciones' }, acciones));
			if (c.abierto && !propio) { hijos.push(crear('p', { class: 'mt-3 mb-0' }, 'El contrato es de otra sucursal: aquí lo puede renovar, pero se retira en la suya.')); }
			if (r.vehiculo) {
				hijos.push(crear('h3', {}, 'Vehículo'), datos('', Object.keys(r.vehiculo).map(function (k) { return [k, r.vehiculo[k]]; })));
			} else if (r.articulos.length) {
				hijos.push(crear('h3', {}, 'Artículos (' + r.articulos.length + ')'), tabla('Artículos del contrato', ['Artículo', 'Detalle', 'Peso', 'Valor'], r.articulos.map(function (a) {
					return { celdas: [a.item + '. ' + a.grupo, a.detalle, a.peso > 0 ? a.peso.toLocaleString('es-CO') + (a.estimado > 0 ? ' (estimado ' + a.estimado.toLocaleString('es-CO') + ')' : '') : '', pesos(a.valor)] };
				})));
			}
			if (c.observaciones) { hijos.push(crear('h3', {}, 'Observaciones'), crear('p', {}, c.observaciones)); }
			hijos.push(crear('h3', {}, 'Historia del contrato'), tabla('Historia del contrato', ['Qué pasó', 'Fecha', 'Resultado', 'Valor', 'Se pagó en', 'Usuario'], r.historial.map(suceso)));
			[['viene_de', 'Nació de un abono al contrato '], ['sigue_en', 'Siguió por abono en el contrato ']].forEach(function (p) {
				if (c[p[0]]) { hijos.push(crear('p', { class: 'mt-3 mb-0' }, crear('button', { type: 'button', class: 'btn btn-outline-primary cf-boton', click: function () { ver(c[p[0]]); } }, [icono('fa-link'), ' ' + p[1] + c[p[0]]]))); }
			});
			panel.replaceChildren.apply(panel, hijos);
			panel.hidden = false;
		}
		function ver(numero, sinFicha) {
			var mia = ++vuelta;
			resultados.hidden = true;
			pedir('contrato_ficha', { numero: numero }).then(function (r) {
				if (mia !== vuelta) { return; }
				aviso.textContent = r.error || '';
				panel.hidden = true;
				if (r.error) { return; }
				pintar(r);
				ver2.hidden = sedeElegida() !== propia;
				//La ficha anterior solo consulta la sucursal de la sesión
				if (sedeElegida() === propia && !sinFicha) { porId('compra_compra').value = numero; $('#compra_compra').trigger('change'); }
				panel.focus({ preventScroll: true });
				panel.scrollIntoView({ block: 'start' });
			});
		}
		porId('cfBuscar').addEventListener('submit', function (e) {
			e.preventDefault();
			var texto = porId('cfTexto').value.trim(), mia = ++vuelta;
			if (texto.length < (/^\d+$/.test(texto) ? 1 : 3)) { aviso.textContent = 'Escriba el número del contrato, la cédula o al menos 3 letras del nombre.'; return; }
			aviso.textContent = 'Buscando…';
			panel.hidden = true;
			pedir('contrato_buscar', { q: texto, abiertos: porId('cfAbiertos').checked ? 1 : 0 }).then(function (r) {
				if (mia !== vuelta) { return; }
				var filas = r.contratos || [];
				aviso.textContent = r.error || (filas.length ? '' : 'No hay contratos con esos datos en la sucursal elegida.');
				//El número exacto del contrato abre de una vez, aunque aparezca dentro de otras cédulas o números
				var exacta = filas.some(function (c) { return String(c.cedula) === texto; }) ? null : filas.find(function (c) { return String(c.numero) === texto; });
				if (exacta || filas.length === 1) { ver((exacta || filas[0]).numero); return; }
				resultados.replaceChildren.apply(resultados, filas.map(function (c) {
					return crear('li', {}, crear('button', { type: 'button', class: 'cf-fila', click: function () { ver(c.numero); } }, [
						crear('span', {}, [crear('strong', {}, 'Contrato ' + c.numero + ' · ' + c.cliente), crear('br'), 'Cédula ' + c.cedula + (c.articulos ? ' · ' + c.articulos : '')]),
						crear('span', { class: 'cf-derecha cf-num' }, [crear('strong', {}, pesos(c.capital)), crear('br'), c.abierto ? 'Vence el ' + fecha(c.vence) : c.estado])]));
				}));
				resultados.hidden = filas.length === 0;
				if (filas.length === @json(\App\Services\Compras\ConsultaContratoService::LIMITE)) { aviso.textContent = 'Se muestran los primeros ' + filas.length + '. Escriba más datos para encontrar los demás.'; }
			});
		});
		if (sede) { sede.addEventListener('change', function () { vuelta++; panel.hidden = true; resultados.hidden = true; aviso.textContent = ''; }); }
		//La ficha de siempre queda plegada debajo
		var ver2 = crear('button', { type: 'button', class: 'btn btn-outline-primary cf-ver', click: function () { plegar(!tarjeta.hidden); } });
		function plegar(si) {
			tarjeta.hidden = si;
			tarjeta.classList.toggle('cf-plegada', si);
			ver2.setAttribute('aria-expanded', String(!si));
			ver2.replaceChildren(icono(si ? 'fa-chevron-down' : 'fa-chevron-up'), si ? ' Ver la ficha anterior' : ' Ocultar la ficha anterior');
		}
		tarjeta.parentNode.insertBefore(ver2, tarjeta);
		plegar(true);
		var inicial = porId('compra_compra').value;
		if (inicial) { porId('cfTexto').value = inicial; ver(inicial, true); }
		else { window.addEventListener('load', function () { porId('cfTexto').focus(); }); }
	});
</script>
