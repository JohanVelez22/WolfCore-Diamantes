{{-- WCD-REQ-011 · Lista, aplazamientos, comparador y confirmación. Todo texto de la base entra con textContent. --}}
<script nonce="{!! csp_nonce() !!}">
(function () {
	'use strict';
	var $ = function (id) { return document.getElementById(id); };
	var datos = JSON.parse($('rmDatos').textContent), fijos = JSON.parse($('rmFijos').textContent);
	var PAGINA = 60, visibles = PAGINA, abierto = null, marcados = new Set(), lista = [], fichas = {}, pendiente = null, huella = null;
	var ICONOS = { LISTO: 'fa-check', APLAZADO: 'fa-calendar', REVISAR: 'fa-triangle-exclamation', ATENCION: 'fa-clock', RENOVADO: 'fa-rotate', VIGENTE: 'fa-minus', PROCESADO: 'fa-box-archive' };
	var filtro = { ver: '', texto: '', categoria: '', orden: '', desde: '', hasta: '', min: '', max: '' };

	// ---- Ayudas
	function el(tipo, clase, texto) {
		var e = document.createElement(tipo);
		if (clase) { e.className = clase; }
		for (var i = 2; i < arguments.length; i++) { if (arguments[i] !== null && arguments[i] !== undefined) { e.append(arguments[i]); } }
		return e;
	}
	function icono(n) { var i = el('i', 'fa ' + n); i.setAttribute('aria-hidden', 'true'); return i; }
	function boton(texto, clase, accion, ico) { var b = el('button', 'btn rm-boton ' + clase, ico ? icono(ico) : null, texto); b.type = 'button'; b.addEventListener('click', accion); return b; }
	function pesos(n) { return '$' + Dl.pesos(Number(n) || 0); }
	function fecha(f) { return f ? f.slice(8, 10) + '/' + f.slice(5, 7) + '/' + f.slice(0, 4) : 'Sin fecha'; }
	function plural(n, uno, varios) { return Number(n).toLocaleString('es-CO') + ' ' + (n === 1 ? uno : varios); }
	function limpio(t) { return String(t || '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, ''); }
	function mas(dias) { var d = new Date(datos.hoy + 'T12:00:00'); d.setDate(d.getDate() + dias); return d.toISOString().slice(0, 10); }
	function pares(lista) { var dl = el('dl', 'rm-datos'); lista.forEach(function (p) { if (p[1] !== null && p[1] !== '') { dl.append(el('div', '', el('dt', '', p[0]), el('dd', '', p[1]))); } }); return dl; }
	function tono(f) { return f.codigo === 'PROMESA_VENCIDA' || f.codigo === 'PLAZO_VENCIDO' ? 'ATENCION' : f.grupo; }
	function estado(f) { return el('span', 'rm-estado rm-c-' + tono(f), icono(ICONOS[tono(f)]), fijos.casos[f.codigo] || f.codigo); }
	function avisar(titulo, texto, clase) { return window.swal ? window.swal(titulo, texto, clase) : null; }
	function pedir(ruta, cuerpo) {
		var op = { headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' }, credentials: 'same-origin' };
		if (cuerpo) {
			var f = new FormData();
			f.append(document.querySelector('meta[name=csrf-name]').content, document.querySelector('meta[name=csrf-token]').content);
			Object.keys(cuerpo).forEach(function (k) { [].concat(cuerpo[k]).forEach(function (v) { f.append(Array.isArray(cuerpo[k]) ? k + '[]' : k, v === null ? '' : v); }); });
			op.method = 'POST';
			op.body = f;
		}
		return fetch(base_url(ruta), op).then(function (r) {
			if (r.status === 401) { return { error: 'Su sesión terminó. Actualice la página y vuelva a entrar.' }; }
			return r.json().catch(function () { return { error: 'El programa no respondió bien. Actualice la lista antes de seguir.' }; });
		}).catch(function () { return { error: 'No hay conexión. Lo guardado hasta ahora no se perdió: revise la red e intente de nuevo.' }; }).then(function (r) {
			if (r.datos) { recibir(r.datos); }
			return r;
		});
	}
	// Un botón que ya se oprimió no vuelve a enviar hasta que responda
	function ocupar(b, promesa) { b.disabled = true; b.setAttribute('aria-busy', 'true'); return promesa.then(function (r) { b.disabled = false; b.removeAttribute('aria-busy'); return r; }); }
	function recibir(nuevos) { var y = window.scrollY; datos = nuevos; fichas = {}; marcados.forEach(function (id) { if (!datos.filas.some(function (f) { return f.id === id; })) { marcados.delete(id); } }); preparar(); pintar(); window.scrollTo(0, y); }

	// ---- Encabezado, pasos y tarjetas
	function preparar() {
		datos.filas.forEach(function (f, i) { f.orden = i; f.busca = limpio([f.numero, f.cliente, f.documento, f.renovacion].concat(f.articulos.map(function (a) { return a.id + ' ' + a.texto + ' ' + a.tipo; })).join(' ')); });
		var cats = {}, actual = filtro.categoria;
		datos.filas.forEach(function (f) { f.articulos.forEach(function (a) { cats[a.grupo] = 1; }); });
		$('rmCategoria').replaceChildren(new Option('Todas', ''));
		Object.keys(cats).sort().forEach(function (c) { $('rmCategoria').add(new Option(c, c, false, c === actual)); });
	}
	function cabeza() {
		var l = datos.lote, r = datos.resumen, pend = r.REVISAR.contratos;
		$('rmCabeza').replaceChildren();
		[['Fecha del remate', fecha(l ? l.fecha : datos.hoy)], ['Periodo', l && l.anterior ? 'Desde el ' + fecha(l.anterior) : 'Último mes'], ['Responsable', l ? l.responsable : 'Sin preparar'], ['Estado', !l ? 'Vista previa' : pend ? 'En revisión' : 'Listo para confirmar'], ['Última actualización', datos.actualizado]]
			.forEach(function (p) { $('rmCabeza').append(el('div', '', el('dt', '', p[0]), el('dd', '', p[1]))); });
		$('rmActualizar').querySelector('span').textContent = 'Actualizar';
		$('rmPrevia').hidden = !!l;
		var paso = !l || pend ? 0 : 2;
		if (l && pend) { paso = 1; }
		[].forEach.call($('rmPasos').children, function (li, i) { li.classList.toggle('rm-hecho', i < paso); if (i === paso) { li.setAttribute('aria-current', 'step'); } else { li.removeAttribute('aria-current'); } });
		$('rmTarjetas').replaceChildren();
		[['', 'TOTAL', 'Evaluados', 'VIGENTE'], ['LISTO', 'LISTO', 'Listos', 'LISTO'], ['APLAZADO', 'APLAZADO', 'Aplazados', 'APLAZADO'], ['RENOVADO', 'RENOVADO', 'Renovados', 'RENOVADO'], ['REVISAR', 'REVISAR', 'Por revisar', 'REVISAR']].forEach(function (t) {
			var x = r[t[1]], b = el('button', 'rm-tarjeta rm-c-' + t[3], el('span', '', t[2]), el('b', '', x.contratos.toLocaleString('es-CO')), el('small', '', pesos(x.capital)), el('small', '', plural(x.clientes, 'cliente', 'clientes') + ', ' + x.articulos.toLocaleString('es-CO') + ' art.'));
			b.type = 'button';
			b.dataset.ver = t[0];
			b.setAttribute('aria-pressed', String(filtro.ver === t[0]));
			b.addEventListener('click', function () { filtro.ver = t[0]; $('rmVer').value = t[0]; visibles = PAGINA; pintar(); guardarSolo(); $('rmTarjetas').querySelector('[data-ver="' + t[0] + '"]').focus(); });
			$('rmTarjetas').append(b);
		});
		$('rmConfirmar').disabled = !l || !r.LISTO.contratos || !!$('rmConfirmar').dataset.sinPermiso;
		$('rmConfirmar').title = $('rmConfirmar').dataset.sinPermiso ? 'Su usuario no tiene permiso para confirmar remates' : '';
		$('rmBorrador').disabled = !l;
		$('rmGuardado').textContent = !l ? '' : datos.borrador ? 'Guardado: ' + datos.borrador.guardado : 'Los aplazamientos se guardan al instante.';
	}

	// ---- Lista
	function pasa(f) {
		var v = filtro.ver, x = limpio(filtro.texto).trim();
		if (x) { return x.split(/\s+/).every(function (p) { return f.busca.indexOf(p) >= 0; }) && otros(f); } // quien busca un contrato lo encuentra, esté donde esté
		if (v === 'PENDIENTES' ? f.grupo !== 'REVISAR' : v === 'PROMESAS' ? !(f.compromiso && f.aplazamiento) : v === 'PROMESA_VENCIDA' ? f.codigo !== 'PROMESA_VENCIDA' : v === 'ORIGINALES' ? f.pagados > 0 : v === 'RENOVACIONES' ? f.pagados === 0 : v === 'PAGO_RECIENTE' ? !(f.grupo === 'LISTO' && f.pago_reciente) : v === 'OTRA_SEDE' ? !f.otra_sede : v && f.grupo !== v) { return false; }
		return otros(f);
	}
	function numero(t) { return Number(String(t).replace(/\D/g, '')); }
	function otros(f) {
		return !(filtro.categoria && !f.articulos.some(function (a) { return a.grupo === filtro.categoria; })) && !(filtro.desde && f.vence < filtro.desde) && !(filtro.hasta && f.vence > filtro.hasta)
			&& !(numero(filtro.min) && f.capital < numero(filtro.min)) && !(numero(filtro.max) && f.capital > numero(filtro.max));
	}
	function puedeAplazar(f) { return f.grupo === 'LISTO' || f.grupo === 'APLAZADO' || f.grupo === 'REVISAR'; }
	function pintar() {
		cabeza();
		lista = datos.filas.filter(pasa);
		var o = filtro.orden;
		if (o) { lista.sort(function (a, b) { return o === 'cliente' ? a.cliente.localeCompare(b.cliente) : o === 'numero' ? a.numero - b.numero : b[o] - a[o]; }); }
		var cuerpo = document.createDocumentFragment();
		lista.slice(0, visibles).forEach(function (f) { cuerpo.append(fila(f)); if (abierto === f.id) { cuerpo.append(detalle(f)); } });
		if (!lista.length) { var td = el('td', '', 'Ningún contrato coincide. Cambie el filtro o lo que escribió en Buscar.'); td.colSpan = 8; cuerpo.append(el('tr', '', td)); }
		$('rmFilas').replaceChildren(cuerpo);
		$('rmCuenta').textContent = 'Se muestran ' + Math.min(visibles, lista.length).toLocaleString('es-CO') + ' de ' + plural(lista.length, 'contrato', 'contratos') + ' por ' + pesos(lista.reduce(function (s, f) { return s + f.capital; }, 0)) + '.';
		$('rmVerMas').hidden = lista.length <= visibles;
		$('rmVerMas').textContent = 'Mostrar ' + Math.min(PAGINA, lista.length - visibles) + ' más';
		barra();
	}
	function fila(f) {
		var caja = el('input'), tr = el('tr', marcados.has(f.id) ? 'rm-marcada' : ''), num = el('button', 'rm-numero', String(f.numero)), arts = f.articulos;
		tr.dataset.id = f.id;
		caja.type = 'checkbox';
		caja.checked = marcados.has(f.id);
		caja.disabled = !puedeAplazar(f);
		caja.setAttribute('aria-label', 'Marcar el contrato ' + f.numero);
		caja.addEventListener('change', function () { marcados[caja.checked ? 'add' : 'delete'](f.id); tr.classList.toggle('rm-marcada', caja.checked); barra(); });
		num.type = 'button';
		num.title = 'Ver los datos del contrato';
		num.setAttribute('aria-expanded', String(abierto === f.id));
		num.addEventListener('click', function () { abrir(f.id); });
		var acciones = el('div', 'rm-acciones');
		if (f.grupo === 'LISTO' || f.codigo === 'PROMESA_VENCIDA' || f.codigo === 'PLAZO_VENCIDO' || f.codigo === 'INCONSISTENTE') { acciones.append(boton('Aplazar', 'btn-warning', function () { ventanaAplazar([f]); })); }
		if (f.grupo === 'APLAZADO') { acciones.append(boton('Cambiar', 'rm-suave', function () { ventanaAplazar([f]); })); }
		if (f.codigo === 'POR_VERIFICAR') { acciones.append(boton('Ya se verificó', 'btn-primary', function () { ventanaIncluir(f); })); }
		if (f.codigo === 'PROMESA_VENCIDA' || f.codigo === 'PLAZO_VENCIDO') { acciones.append(boton('Incluir', 'rm-suave', function () { ventanaIncluir(f); })); }
		acciones.append(boton('Comparar', 'rm-suave', function () { ventanaComparar(f); }));
		var celda = function (t, clase, contenido) { var td = el('td', clase, contenido); if (t) { td.dataset.t = t; } return td; };
		tr.append(celda('Marcar', '', caja), celda('Contrato', '', num), celda('', '', el('div', '', f.cliente)),
			celda('', '', el('div', '', arts.length ? arts[0].texto : 'Sin artículos', arts.length > 1 ? el('small', 'd-block', 'y ' + (arts.length - 1) + ' más') : null)),
			celda('Capital', 'rm-num', pesos(f.capital)), celda('Días vencido', 'rm-num', String(f.dias)),
			celda('', '', el('div', '', estado(f), f.compromiso ? el('small', 'd-block', 'Hasta el ' + fecha(f.compromiso)) : null, f.grupo === 'LISTO' && f.pago_reciente ? el('small', 'rm-ojo', 'Pagó hace poco') : null)), celda('', '', acciones));
		return tr;
	}
	function abrir(id) {
		abierto = abierto === id ? null : id;
		pintar();
		var b = $('rmFilas').querySelector('tr[data-id="' + id + '"] .rm-numero');
		if (b) { b.focus({ preventScroll: true }); }
	}
	function detalle(f) {
		var td = el('td'), tr = el('tr', 'rm-detalle', td), caja = el('div', '', 'Consultando…');
		td.colSpan = 8;
		td.append(el('p', 'rm-porque rm-c-' + tono(f), el('strong', '', 'Por qué: '), f.explicacion), caja);
		ficha(f.id).then(function (c) {
			if (c.error) { caja.replaceChildren(el('p', 'rm-error', c.error)); return; }
			var ult = c.aplazamientos[0];
			caja.replaceChildren(pares([['Documento', c.contrato.documento], ['Teléfono', c.contrato.telefono], ['Contrato original', c.contrato.numero + ' del ' + fecha(c.contrato.original)], ['Última renovación', c.ultima ? 'N.º ' + c.ultima.numero + ' del ' + fecha(c.ultima.fecha) : 'Nunca ha renovado'],
				['Vencimiento', fecha(c.contrato.vence)], ['Días vencido', String(f.dias)], ['Meses sin pagar', f.meses + (f.regla ? ' (la regla pide ' + f.regla + ')' : '')], ['Capital inicial', pesos(c.original.capital)], ['Capital actual', pesos(c.contrato.capital)],
				['Artículos', c.articulos.map(function (a) { return a.texto; }).join('; ') || 'Sin artículos'], ['Aplazamientos anteriores', String(c.aplazamientos.length)], ['Última observación', ult ? (ult.texto + ' ' + (ult.observacion || '')).trim() : c.contrato.observacion], ['Sucursal', c.contrato.sede], ['Responsable', c.contrato.responsable]]));
			if (datos.alerta && f.aplazamientos >= datos.alerta) { caja.prepend(el('p', 'rm-error', 'Lleva ' + f.aplazamientos + ' aplazamientos seguidos sin que el cliente pague.')); }
		});
		return tr;
	}
	function ficha(id) { fichas[id] = fichas[id] || pedir('centro_remates_contrato?id=' + id); return fichas[id]; }
	function barra() {
		var n = marcados.size, cap = datos.filas.reduce(function (s, f) { return s + (marcados.has(f.id) ? f.capital : 0); }, 0);
		$('rmMarcados').textContent = n ? plural(n, 'marcado', 'marcados') + ' por ' + pesos(cap) : 'Listos para rematar: ' + datos.resumen.LISTO.contratos.toLocaleString('es-CO') + ' por ' + pesos(datos.resumen.LISTO.capital);
		$('rmAplazarVarios').hidden = !n || !(fijos.varios || n === 1);
		var ver = lista.slice(0, visibles).filter(puedeAplazar);
		$('rmTodos').checked = ver.length > 0 && ver.every(function (f) { return marcados.has(f.id); });
		$('rmTodos').disabled = !ver.length;
	}

	// ---- Ventanas. <dialog> devuelve el foco y la lista queda donde estaba.
	document.querySelectorAll('[data-cerrar]').forEach(function (b) { b.addEventListener('click', function () { b.closest('dialog').close(); }); });
	document.querySelectorAll('#rm dialog').forEach(function (d) { d.addEventListener('click', function (e) { if (e.target === d) { d.close(); } }); });

	function ventanaAplazar(filas) {
		pendiente = filas;
		$('rmFAplazar').reset();
		$('rmVAplazarT').textContent = filas.length === 1 ? 'Aplazar el contrato ' + filas[0].numero : 'Aplazar ' + filas.length + ' contratos';
		$('rmADatos').replaceChildren(filas.length === 1 ? pares([['Cliente', filas[0].cliente], ['Artículos', filas[0].articulos.map(function (a) { return a.texto; }).join('; ')], ['Capital', pesos(filas[0].capital)], ['Venció', fecha(filas[0].vence)], ['Veces aplazado', String(filas[0].aplazamientos)]])
			: el('p', '', 'Suman ' + pesos(filas.reduce(function (s, f) { return s + f.capital; }, 0)) + '. Cada contrato guarda su propio registro.'));
		$('rmADatos').append(el('hr'));
		$('rmAProximo').hidden = !(datos.proximo && datos.proximo > datos.hoy);
		$('rmARevision').replaceChildren();
		campos();
		$('rmVAplazar').showModal();
	}
	function motivo() { var m = $('rmFAplazar').querySelector('[name=plantilla]:checked'); return m ? fijos.plantillas[m.value] : null; }
	function campos(cambio) {
		var p = motivo(), si = function (k) { return !!p && p[k] === 't'; };
		$('rmAFecha').hidden = !si('pide_fecha');
		$('rmASede').hidden = !si('pide_sucursal');
		$('rmAResp').hidden = !si('pide_responsable');
		$('rmAFechaI').min = datos.hoy;
		$('rmAFechaI').required = si('pide_fecha');
		$('rmASedeI').required = si('pide_sucursal');
		$('rmARespI').required = si('pide_responsable');
		$('rmAObs').required = si('pide_observacion');
		$('rmAObsT').textContent = si('pide_observacion') ? 'Escriba el motivo (obligatorio)' : 'Agregar algo más (opcional)';
		if (cambio && p) {
			var dia = new Date(datos.hoy + 'T12:00:00').getDay();
			$('rmAFechaI').value = p.plazo === 'HOY' ? datos.hoy : p.plazo === 'MANANA' ? mas(1) : p.plazo === 'SEMANA' ? mas((6 - dia + 7) % 7) : '';
		}
		var sede = $('rmASedeI').selectedOptions[0];
		$('rmATexto').textContent = !p ? 'Elija el motivo y el texto se escribe solo.' : (p.texto || $('rmAObs').value || 'Lo que escriba abajo.').replace('{fecha}', $('rmAFechaI').value ? fecha($('rmAFechaI').value) : '(elija la fecha)')
			.replace('{sucursal}', $('rmASedeI').value ? sede.textContent : '(elija la sucursal)').replace('{responsable}', $('rmARespI').value || '(escriba quién)');
	}
	$('rmFAplazar').addEventListener('input', function (e) { campos(e.target.name === 'plantilla'); });
	$('rmFAplazar').addEventListener('click', function (e) {
		var b = e.target.closest('[data-dias]');
		if (b || e.target.id === 'rmAProximo') { $('rmAFechaI').value = b ? mas(Number(b.dataset.dias)) : datos.proximo; campos(); }
	});
	$('rmFAplazar').addEventListener('submit', function (e) {
		e.preventDefault();
		var p = motivo(), ids = pendiente.map(function (f) { return f.id; });
		ocupar($('rmAGuardar'), pedir('centro_remates_aplazar', { compras: ids, plantilla: p.codigo, fecha: p.pide_fecha === 't' ? $('rmAFechaI').value : '', sucursal: $('rmASedeI').value, responsable: $('rmARespI').value, observacion: $('rmAObs').value })).then(function (r) {
			var no = (r.filas || []).filter(function (f) { return !f.guardado; }), avisos = (r.filas || []).filter(function (f) { return f.guardado && /seguido/.test(f.mensaje); });
			if (r.error || no.length) {
				$('rmARevision').replaceChildren(el('p', 'rm-error', r.error || r.mensaje));
				no.forEach(function (f) { $('rmARevision').append(el('p', 'mb-1', el('strong', '', 'Contrato ' + (f.numero || f.compra_id) + ': '), f.mensaje)); });
				$('rmARevision').scrollIntoView({ block: 'nearest' });
				return;
			}
			ids.forEach(function (id) { marcados.delete(id); });
			$('rmVAplazar').close();
			pintar();
			$('rmCuenta').textContent = r.mensaje + ' ' + $('rmCuenta').textContent;
			if (avisos.length) { avisar('Aplazado', avisos.map(function (f) { return 'Contrato ' + f.numero + ': ' + f.mensaje; }).join('\n'), 'warning'); }
		});
	});

	function ventanaIncluir(f) {
		pendiente = [f];
		$('rmFIncluir').reset();
		$('rmVIncluirT').textContent = 'Contrato ' + f.numero;
		$('rmIPorque').textContent = f.explicacion;
		$('rmVIncluir').showModal();
	}
	$('rmFIncluir').addEventListener('submit', function (e) {
		e.preventDefault();
		ocupar(e.submitter || this.querySelector('[type=submit]'), pedir('centro_remates_incluir', { compra: pendiente[0].id, nota: $('rmINota').value })).then(function (r) {
			if (r.error) { avisar('No se pudo', r.error, 'error'); return; }
			$('rmVIncluir').close();
		});
	});

	function ventanaComparar(f) {
		var c = $('rmCComparar');
		$('rmVCompararT').textContent = 'Contrato ' + f.numero + ' · ' + f.cliente;
		c.replaceChildren('Consultando…');
		$('rmVComparar').showModal();
		c.scrollTop = 0;
		ficha(f.id).then(function (d) {
			if (d.error) { c.replaceChildren(el('p', 'rm-error', d.error)); return; }
			var o = d.original, u = d.ultima, col = function (titulo, filas) {
				var dl = el('dl');
				filas.forEach(function (p) { dl.append(el('dt', '', p[0]), el('dd', p[2] ? 'rm-cambio' : '', p[1])); });
				return el('section', '', el('h3', '', titulo), dl);
			};
			var tres = el('div', 'rm-tres rm-c-' + tono(f), col('Contrato original', [['Fecha', fecha(o.fecha)], ['Capital', pesos(o.capital)], ['Vencía', fecha(o.vence)], ['Tasa', Number(d.contrato.tasa * 100).toLocaleString('es-CO') + ' % mensual']]),
				u ? col('Última renovación', [['Fecha', fecha(u.fecha) + ' (N.º ' + u.numero + ')'], ['Capital', pesos(u.capital), u.capital !== o.capital], ['Vencía', fecha(u.vence)], ['Pagó', pesos(u.valor) + ' por ' + plural(u.meses, 'mes', 'meses') + ' en ' + u.sede]]) : col('Última renovación', [['Renovaciones', 'Nunca ha renovado']]),
				col('Hoy', [['Estado', fijos.casos[f.codigo]], ['Capital', pesos(d.contrato.capital), d.contrato.capital != (u ? u.capital : o.capital)], ['Vence', fecha(d.contrato.vence), u ? d.contrato.vence !== u.vence : d.contrato.vence !== o.vence], ['Meses sin pagar', f.meses + (f.regla ? ' (la regla pide ' + f.regla + ')' : '')]]));
			var fotos = el('div', 'rm-fotos');
			d.fotos.forEach(function (n) { var a = el('a'), i = el('img'); i.src = base_url('imagenes/C_Imagenes/foto?idCompra=' + f.id + '&n=' + n); i.alt = 'Foto ' + (n || 1) + ' del contrato ' + f.numero; i.loading = 'lazy'; a.href = i.src; a.target = '_blank'; a.rel = 'noopener'; a.append(i); fotos.append(a); });
			var linea = el('ol', 'rm-linea');
			d.linea.slice().reverse().forEach(function (l) { linea.append(el('li', 'rm-l-' + l.clase, el('strong', '', fecha(l.fecha) + ' · ' + l.que), el('br'), l.detalle)); });
			var tabla = el('table', 'rm-lista mb-3', el('caption', 'sr-only', 'Artículos')), cab = el('tr');
			[['Artículo', ''], ['Categoría', ''], ['Peso', 'rm-num'], ['Valor', 'rm-num']].forEach(function (t) { var th = el('th', t[1], t[0]); th.scope = 'col'; cab.append(th); });
			tabla.append(el('thead', '', cab), el('tbody', ''));
			d.articulos.forEach(function (a) { tabla.tBodies[0].append(el('tr', '', el('td', '', a.texto), el('td', '', a.tipo), el('td', 'rm-num', Number(a.peso) ? Number(a.peso).toLocaleString('es-CO') + ' g' : ''), el('td', 'rm-num', pesos(a.valor)))); });
			c.replaceChildren(el('p', 'rm-porque rm-c-' + tono(f), el('strong', '', 'Por qué: '), f.explicacion), tres, el('h3', 'h5', 'Artículos'), tabla, d.fotos.length ? fotos : el('p', '', 'Este contrato no tiene fotos.'), el('h3', 'h5 mt-4', 'Historia, de lo más nuevo a lo más viejo'), linea);
		});
	}

	// ---- Resumen y confirmación
	function recientes(filas) {
		var n = filas.filter(function (f) { return f.grupo === 'LISTO' && f.pago_reciente; }).length;
		return n ? el('p', 'rm-observa', plural(n, 'contrato listo tuvo', 'contratos listos tuvieron') + ' un pago hace poco, pero no ' + (n === 1 ? 'se puso' : 'se pusieron') + ' al día. Mírelos con el filtro «Listos que pagaron hace poco» antes de confirmar.') : '';
	}
	function ventanaResumen(confirmar) {
		var b = confirmar ? $('rmConfirmar') : $('rmResumen');
		ocupar(b, pedir('centro_remates_resumen')).then(function (r) {
			cabeza();
			if (r.error) { avisar('No se pudo', r.error, 'error'); return; }
			huella = r.huella;
			var s = r.resumen, cat = el('table', 'rm-lista', el('thead', '', el('tr', '', el('th', '', 'Categoría'), el('th', 'rm-num', 'Contratos'), el('th', 'rm-num', 'Artículos'), el('th', 'rm-num', 'Capital')))), tb = el('tbody'), no = el('ul');
			r.categorias.forEach(function (g) { tb.append(el('tr', '', el('td', '', g.categoria), el('td', 'rm-num', String(g.contratos)), el('td', 'rm-num', String(g.articulos)), el('td', 'rm-num', pesos(g.capital)))); });
			cat.append(tb);
			[['APLAZADO', 'aplazado', 'aplazados'], ['REVISAR', 'por revisar', 'por revisar'], ['RENOVADO', 'renovado', 'renovados']].forEach(function (g) { no.append(el('li', '', plural(s[g[0]].contratos, g[1], g[2]) + ' por ' + pesos(s[g[0]].capital))); });
			$('rmRCuerpo').replaceChildren(el('p', 'rm-porque rm-c-LISTO', el('strong', '', 'Se rematan ' + plural(s.LISTO.contratos, 'contrato', 'contratos') + ' de ' + plural(s.LISTO.clientes, 'cliente', 'clientes') + ', con ' + plural(s.LISTO.articulos, 'artículo', 'artículos') + ', por ' + pesos(s.LISTO.capital) + ' de capital.')),
				cat, el('p', 'mt-3 mb-1', el('strong', '', 'No se rematan:')), no,
				recientes(r.filas), r.sin_verificar ? el('p', 'rm-error', plural(r.sin_verificar, 'contrato sigue', 'contratos siguen') + ' por revisar. Si confirma así, quedan por fuera de este remate y vuelven a estar vigentes.') : null || '');
			$('rmRConfirma').hidden = !confirmar;
			$('rmRConfirmar').hidden = !confirmar;
			$('rmRCancelarLote').hidden = !r.lote || $('rmConfirmar').dataset.sinPermiso === '1';
			$('rmRSeguro').checked = false;
			$('rmRConfirmar').disabled = true;
			$('rmRConfirmar').textContent = 'Confirmar remate de ' + plural(s.LISTO.contratos, 'contrato', 'contratos');
			$('rmVResumenT').textContent = confirmar ? 'Confirmar el remate' : 'Resumen del remate';
			if (!$('rmVResumen').open) { $('rmVResumen').showModal(); }
		});
	}
	$('rmRSeguro').addEventListener('change', function () { $('rmRConfirmar').disabled = !this.checked; });
	$('rmFResumen').addEventListener('submit', function (e) {
		e.preventDefault();
		if ($('rmRConfirmar').disabled || !datos.lote) { return; }
		ocupar($('rmRConfirmar'), pedir('centro_remates_confirmar', { lote: datos.lote.lote_id, huella: huella, observacion: $('rmRNota').value })).then(function (r) {
			if (r.acta) { window.location = base_url('remates_acta?id=' + r.acta); return; }
			ventanaResumen(true);
			avisar('No se confirmó', r.error, 'warning');
		});
	});
	$('rmRCancelarLote').addEventListener('click', function () {
		if (this.dataset.seguro !== '1') { this.dataset.seguro = '1'; this.textContent = 'Sí, cancelar la preparación'; return; }
		ocupar(this, pedir('centro_remates_cancelar', { lote: datos.lote.lote_id })).then(function (r) { if (r.error) { avisar('No se pudo', r.error, 'error'); return; } $('rmVResumen').close(); avisar('Listo', r.mensaje, 'success'); });
	});
	$('rmVResumen').addEventListener('close', function () { $('rmRCancelarLote').dataset.seguro = ''; $('rmRCancelarLote').textContent = 'Cancelar la preparación'; });

	// ---- Botones y filtros
	function alPreparar() { ocupar(this, pedir('centro_remates_preparar', {})).then(function (r) { avisar(r.error ? 'No se pudo' : 'Listo', r.error || r.mensaje, r.error ? 'error' : 'success'); }); }
	$('rmPreparar').addEventListener('click', alPreparar);
	$('rmActualizar').addEventListener('click', function () { if (datos.lote) { alPreparar.call(this); return; } ocupar(this, pedir('centro_remates_datos')).then(function (r) { if (r.error) { avisar('No se pudo', r.error, 'error'); } else { recibir(r); } }); });
	$('rmResumen').addEventListener('click', function () { ventanaResumen(false); });
	$('rmConfirmar').addEventListener('click', function () { ventanaResumen(true); });
	$('rmAplazarVarios').addEventListener('click', function () { ventanaAplazar(datos.filas.filter(function (f) { return marcados.has(f.id); })); });
	$('rmVerMas').addEventListener('click', function () { visibles += PAGINA; pintar(); });
	$('rmTodos').addEventListener('change', function () { var si = this.checked; lista.slice(0, visibles).filter(puedeAplazar).forEach(function (f) { marcados[si ? 'add' : 'delete'](f.id); }); pintar(); });
	var CAMPOS = { rmVer: 'ver', rmBuscar: 'texto', rmCategoria: 'categoria', rmOrden: 'orden', rmDesde: 'desde', rmHasta: 'hasta', rmMin: 'min', rmMax: 'max' }, espera;
	Object.keys(CAMPOS).forEach(function (id) { $(id).addEventListener('input', function () { filtro[CAMPOS[id]] = this.value; visibles = PAGINA; clearTimeout(espera); espera = setTimeout(function () { pintar(); guardarSolo(); }, id === 'rmBuscar' ? 150 : 0); }); });
	$('rmMas').addEventListener('click', function () { var m = $('rmFiltrosMas'); m.hidden = !m.hidden; this.setAttribute('aria-expanded', String(!m.hidden)); });
	$('rmLimpiar').addEventListener('click', function () { ponerFiltro({}); pintar(); });
	function ponerFiltro(f) { Object.keys(CAMPOS).forEach(function (id) { filtro[CAMPOS[id]] = f[CAMPOS[id]] || ''; $(id).value = filtro[CAMPOS[id]]; }); }

	// ---- Borrador: filtro y marcados. Los aplazamientos no dependen de él: ya quedaron guardados.
	var solo;
	function guardar(b) {
		if (!datos.lote) { return; }
		$('rmGuardado').textContent = 'Guardando…';
		var p = pedir('centro_remates_borrador', { lote: datos.lote.lote_id, datos: JSON.stringify({ filtro: filtro, marcados: Array.from(marcados) }) });
		(b ? ocupar(b, p) : p).then(function (r) { if (r.guardado) { datos.borrador = { guardado: r.guardado }; } $('rmGuardado').textContent = r.error ? 'Sin guardar: ' + r.error : 'Guardado: ' + r.guardado; });
	}
	function guardarSolo() { clearTimeout(solo); solo = setTimeout(function () { guardar(); }, 4000); }
	$('rmBorrador').addEventListener('click', function () { guardar(this); });
	$('rmFilas').addEventListener('change', guardarSolo);

	function tope() { var h = document.querySelector('.topnavbar-wrapper'); var fijo = h && /fixed|sticky/.test(getComputedStyle(h).position); $('rm').style.setProperty('--rm-tope', (fijo ? Math.max(0, h.getBoundingClientRect().bottom) : 0) + 'px'); }
	addEventListener('resize', tope);
	tope();
	preparar();
	var guardado = datos.borrador && datos.borrador.datos, pedido = fijos.filtro || new URLSearchParams(location.search).get('ver');
	if (guardado) { ponerFiltro(guardado.filtro || {}); (guardado.marcados || []).forEach(function (id) { var f = datos.filas.find(function (x) { return x.id === id; }); if (f && puedeAplazar(f)) { marcados.add(id); } }); } else { ponerFiltro({ ver: datos.resumen.REVISAR.contratos ? '' : 'LISTO' }); }
	if (pedido) { ponerFiltro({ ver: pedido }); }
	if (new URLSearchParams(location.search).get('buscar')) { ponerFiltro({ buscar: new URLSearchParams(location.search).get('buscar') }); }
	pintar();
})();
</script>
