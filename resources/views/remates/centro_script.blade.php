{{-- WCD-REQ-011 · Lista, aplazamientos, comparador y confirmación. Todo texto de la base entra con textContent. --}}
<script nonce="{!! csp_nonce() !!}">
(function () {
	'use strict';
	var $ = function (id) { return document.getElementById(id); };
	var datos = JSON.parse($('rmDatos').textContent), fijos = JSON.parse($('rmFijos').textContent);
	var PAGINA = 60, visibles = PAGINA, abierto = null, marcados = new Set(), lista = [], fichas = {}, pendiente = null, modo = '', huella = null;
	var ICONOS = { CANDIDATO: 'fa-check', ESPECIAL: 'fa-star', APLAZADO: 'fa-calendar', REVISAR: 'fa-triangle-exclamation', ATENCION: 'fa-clock', RENOVADO: 'fa-rotate', VIGENTE: 'fa-minus', PROCESADO: 'fa-box-archive' };
	var filtro = { ver: '', texto: '', categoria: '', orden: '', motivo: '', desde: '', hasta: '', min: '', max: '' };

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
	function iso(a, m, d) { return new Date(Date.UTC(a, m, d)).toISOString().slice(0, 10); }
	// Suma meses de calendario como la base: del 31 de octubre, cuatro meses después es el 28 o 29 de febrero
	function sumarMeses(f, n) { var a = Number(f.slice(0, 4)), m = Number(f.slice(5, 7)) - 1 + n; return iso(a, m, Math.min(Number(f.slice(8, 10)), Number(iso(a, m + 1, 0).slice(8, 10)))); }
	function plazo(cual, filas) {
		var h = datos.hoy, a = Number(h.slice(0, 4)), m = Number(h.slice(5, 7)) - 1, d = Number(h.slice(8, 10)), fin = iso(a, m + 1, 0) > h ? iso(a, m + 1, 0) : iso(a, m + 2, 0);
		if (cual === 'MES') { return filas[0].siguiente > h ? filas[0].siguiente : sumarMeses(h, 1); } // el siguiente mes del contrato: de 4 pasa a 5
		if (cual === 'QUINTO') { return referencia(filas[0]); }
		if (cual === 'UNMES') { return sumarMeses(h, 1); }
		return cual === 'HOY' ? h : cual === 'MANANA' ? iso(a, m, d + 1) : cual === 'SEMANA' ? iso(a, m, d + (6 - new Date(h + 'T12:00:00Z').getUTCDay() + 7) % 7) : cual === 'QUINCENA' ? (d < 15 ? iso(a, m, 15) : fin) : cual === 'FINMES' ? fin : '';
	}
	function tiempo(f) { return plural(f.meses, 'mes', 'meses') + (f.sueltos > 0 ? ' y ' + plural(f.sueltos, 'día', 'días') : ''); }
	function referencia(f) { return sumarMeses(f.original, f.pagados + datos.referencia); }
	function edad(f) { return f.grupo !== 'CANDIDATO' ? '' : f.codigo === 'ESPECIAL' ? 'MAS' : f.codigo === 'PRIORITARIO' ? 'M5' : 'M4'; }
	function elegidos() { return datos.filas.filter(function (f) { return marcados.has(f.id) && f.grupo === 'CANDIDATO'; }); }
	function capital(filas) { return filas.reduce(function (s, f) { return s + f.capital; }, 0); }
	function cuantosArticulos(filas) { return filas.reduce(function (s, f) { return s + f.articulos.length; }, 0); }
	function pares(lista) { var dl = el('dl', 'rm-datos'); lista.forEach(function (p) { if (p[1] !== null && p[1] !== '') { dl.append(el('div', '', el('dt', '', p[0]), el('dd', '', p[1]))); } }); return dl; }
	function tono(f) { return f.codigo === 'PROMESA_VENCIDA' || f.codigo === 'PLAZO_VENCIDO' || f.codigo === 'PRIORITARIO' ? 'ATENCION' : f.codigo === 'ESPECIAL' ? 'ESPECIAL' : f.grupo; }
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
	function recibir(nuevos) {
		var y = window.scrollY, pagaron = [];
		datos = nuevos; fichas = {};
		marcados.forEach(function (id) {
			var f = datos.filas.find(function (x) { return x.id === id; });
			if (!f || f.grupo === 'RENOVADO') { marcados.delete(id); if (f) { pagaron.push(f.numero); } }
		});
		if (pagaron.length) { $('rmPagaron').hidden = false; $('rmPagaron').textContent = (pagaron.length === 1 ? 'El contrato ' + pagaron[0] + ' renovó y salió de remate. Se quitó de la selección.' : 'Los contratos ' + pagaron.join(', ') + ' renovaron y salieron de remate. Se quitaron de la selección.'); }
		preparar(); pintar(); window.scrollTo(0, y);
	}
	// Mientras se prepara el remate, avisa si alguien paga en cualquier sucursal. No interrumpe una ventana abierta: la confirmación también lo comprueba.
	setInterval(function () {
		if (!datos.lote || document.hidden || document.querySelector('dialog[open]')) { return; }
		pedir('centro_remates_datos?pagos=1').then(function (r) {
			if (r.error || r.pagos === datos.pagos) { return; }
			pedir('centro_remates_datos').then(function (d) { if (!d.error && !document.querySelector('dialog[open]')) { recibir(d); } });
		});
	}, 30000);

	// ---- Encabezado, pasos y tarjetas
	function preparar() {
		datos.filas.forEach(function (f, i) { f.orden = i; f.busca = limpio([f.numero, f.cliente, f.documento, f.renovacion].concat(f.articulos.map(function (a) { return a.id + ' ' + a.texto + ' ' + a.tipo; })).join(' ')); });
		var cats = {}, actual = filtro.categoria, motivos = {};
		datos.filas.forEach(function (f) { f.articulos.forEach(function (a) { cats[a.grupo] = 1; }); if (f.motivo) { motivos[f.motivo] = 1; } });
		$('rmMotivo').replaceChildren(new Option('Todos', ''));
		Object.keys(motivos).sort().forEach(function (m) { $('rmMotivo').add(new Option(m, m, false, m === filtro.motivo)); });
		$('rmCategoria').replaceChildren(new Option('Todas', ''));
		Object.keys(cats).sort().forEach(function (c) { $('rmCategoria').add(new Option(c, c, false, c === actual)); });
	}
	function cabeza() {
		var l = datos.lote, r = datos.resumen, sel = elegidos(), futura = datos.fecha > datos.hoy;
		$('rmCabeza').replaceChildren();
		[['Último remate', l && l.anterior ? fecha(l.anterior) : ''], ['Responsable', l ? l.responsable : 'Sin preparar'], ['Estado', !l ? 'Solo consulta' : r.REVISAR.contratos ? 'En revisión' : sel.length ? 'Listo para confirmar' : 'Falta seleccionar'], ['Actualizado', datos.actualizado.slice(11)]]
			.forEach(function (p) { if (p[1]) { $('rmCabeza').append(el('div', '', el('dt', '', p[0]), el('dd', '', p[1]))); } });
		$('rmFecha').value = datos.fecha;
		$('rmFecha').disabled = !!l;
		$('rmFecha').title = l ? 'La fecha quedó fija al preparar este remate' : '';
		$('rmActualizar').querySelector('span').textContent = l ? 'Actualizar lista' : 'Actualizar';
		$('rmPrevia').hidden = !!l;
		$('rmPreviaT').replaceChildren(el('strong', '', futura ? 'Así estarán los contratos el ' + fecha(datos.fecha) + '.' : 'Esto es una consulta: todavía no hay un remate preparado.'), futura ? ' Con una fecha futura solo se consulta.' : ' Prepárelo cuando la gerencia lo decida. Nada se remata hasta confirmar.');
		$('rmPreparar').hidden = futura;
		var paso = !l ? 0 : r.REVISAR.contratos || !sel.length ? 1 : 2;
		[].forEach.call($('rmPasos').children, function (li, i) { li.classList.toggle('rm-hecho', i < paso); if (i === paso) { li.setAttribute('aria-current', 'step'); } else { li.removeAttribute('aria-current'); } });
		$('rmTarjetas').replaceChildren();
		[['CANDIDATO', 'Candidatos', 'CANDIDATO'], ['M4', '4 meses', 'CANDIDATO'], ['M5', '5 meses', 'ATENCION'], ['MAS', 'Más de 5 meses', 'ESPECIAL'], ['APLAZADO', 'Aplazados', 'APLAZADO'], ['PROMESA_VENCIDA', 'Promesas vencidas', 'ATENCION'], ['REVISAR', 'Por revisar', 'REVISAR']].forEach(function (t) {
			var x = datos.filas.filter(function (f) { return esDe(f, t[0]); }), b = el('button', 'rm-tarjeta rm-c-' + t[2], el('span', '', t[1].replace('5', datos.referencia)), el('b', '', x.length.toLocaleString('es-CO')), el('small', '', pesos(capital(x))));
			b.type = 'button';
			b.dataset.ver = t[0];
			b.setAttribute('aria-pressed', String(filtro.ver === t[0]));
			b.addEventListener('click', function () { var v = filtro.ver === t[0] ? '' : t[0]; filtro.ver = v; $('rmVer').value = v; visibles = PAGINA; pintar(); guardarSolo(); $('rmTarjetas').querySelector('[data-ver="' + t[0] + '"]').focus(); });
			$('rmTarjetas').append(b);
		});
		var compra = el('a', 'rm-tarjeta rm-c-RENOVADO', el('span', '', 'Artículos por comprar'), el('b', '', datos.por_comprar.toLocaleString('es-CO')), el('small', '', 'Ver artículos'));
		compra.href = base_url('remates_articulos');
		$('rmTarjetas').append(compra);
		var o = datos.otros;
		$('rmOtros').hidden = !o.filas.length;
		$('rmOtrosT').textContent = 'Aparte de este remate hay vencidos: ' + [o.mayores && plural(o.mayores, 'contrato mayor', 'contratos mayores'), o.vehiculos && plural(o.vehiculos, 'contrato de vehículo', 'contratos de vehículos')].filter(Boolean).join(' y ');
		$('rmOtrosF').replaceChildren.apply($('rmOtrosF'), o.filas.map(function (f) {
			var mayor = Number(f.tipo) === 3, url = fijos.enlaces[mayor ? 'mayores' : 'vehiculos'], accion = url ? el('a', 'btn rm-boton rm-suave', 'Retirar') : 'Sin permiso para retirarlo';
			if (url) { accion.href = url + '?numero=' + f.numero; accion.setAttribute('aria-label', 'Retirar el contrato ' + f.numero); }
			var tr = el('tr');
			[['Contrato', el('strong', '', f.numero)], ['Tipo', mayor ? 'Mayores' : 'Vehículo'], ['Cliente', f.cliente], ['Venció', f.vence], ['Capital', pesos(Number(f.capital)), 'rm-num'], ['Acción', accion]].forEach(function (c) { var td = el('td', c[2] || '', c[1]); td.dataset.t = c[0]; tr.append(td); });
			return tr;
		}));
		$('rmBorrador').disabled = !l;
	}
	function botones() {
		var l = datos.lote, sel = elegidos(), falta = $('rmConfirmar').dataset.sinPermiso;
		$('rmConfirmar').disabled = !l || !sel.length || !!falta;
		$('rmConfirmar').title = falta ? 'Solo la gerencia o un administrador confirma el remate' : !l ? 'Primero prepare el remate' : !sel.length ? 'Seleccione los contratos que se van a rematar' : '';
		$('rmGuardado').textContent = falta && l ? 'Lo confirma la gerencia.' : !l ? '' : datos.borrador ? 'Guardado: ' + datos.borrador.guardado : 'Los aplazamientos se guardan al instante.';
	}

	// ---- Lista
	function esDe(f, v) {
		return v === '' ? ['CANDIDATO', 'APLAZADO', 'REVISAR', 'PROCESADO'].indexOf(f.grupo) >= 0 : v === 'TODOS' ? true : v === 'M4' || v === 'M5' || v === 'MAS' ? edad(f) === v : v === 'SELECCION' ? marcados.has(f.id) : v === 'PENDIENTES' ? f.grupo === 'REVISAR'
			: v === 'PROMESAS' ? !!(f.compromiso && f.aplazamiento && !f.propuesto) : v === 'PROMESA_VENCIDA' || v === 'POR_AUTORIZAR' ? f.codigo === v : v === 'ORIGINALES' ? f.grupo === 'CANDIDATO' && f.pagados === 0 : v === 'RENOVACIONES' ? f.grupo === 'CANDIDATO' && f.pagados > 0
			: v === 'PAGO_RECIENTE' ? f.grupo === 'CANDIDATO' && f.pago_reciente : v === 'OTRA_SEDE' ? f.otra_sede : f.grupo === v;
	}
	function pasa(f) {
		var x = limpio(filtro.texto).trim();
		return (x ? x.split(/\s+/).every(function (p) { return f.busca.indexOf(p) >= 0; }) : esDe(f, filtro.ver)) && otros(f); // quien busca un contrato lo encuentra, esté donde esté
	}
	function numero(t) { return Number(String(t).replace(/\D/g, '')); }
	function otros(f) {
		return !(filtro.motivo && f.motivo !== filtro.motivo) && !(filtro.categoria && !f.articulos.some(function (a) { return a.grupo === filtro.categoria; })) && !(filtro.desde && f.vence < filtro.desde) && !(filtro.hasta && f.vence > filtro.hasta)
			&& !(numero(filtro.min) && f.capital < numero(filtro.min)) && !(numero(filtro.max) && f.capital > numero(filtro.max));
	}
	function puedeAplazar(f) { return f.grupo === 'CANDIDATO' || f.grupo === 'APLAZADO' || f.grupo === 'REVISAR'; }
	function pintar() {
		cabeza();
		lista = datos.filas.filter(pasa);
		var o = filtro.orden;
		if (o) { lista.sort(function (a, b) { return o === 'cliente' ? a.cliente.localeCompare(b.cliente) : o === 'numero' ? a.numero - b.numero : b[o] - a[o]; }); }
		var cuerpo = document.createDocumentFragment();
		lista.slice(0, visibles).forEach(function (f) { cuerpo.append(fila(f)); if (abierto === f.id) { cuerpo.append(detalle(f)); } });
		if (!lista.length) { var td = el('td', '', 'Ningún contrato coincide. Cambie el filtro o lo que escribió en Buscar.'); td.colSpan = 8; cuerpo.append(el('tr', '', td)); }
		$('rmFilas').replaceChildren(cuerpo);
		$('rmCuenta').textContent = 'Se muestran ' + Math.min(visibles, lista.length).toLocaleString('es-CO') + ' de ' + plural(lista.length, 'contrato', 'contratos') + ', con ' + plural(cuantosArticulos(lista), 'artículo', 'artículos') + ', por ' + pesos(capital(lista)) + '.';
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
		caja.setAttribute('aria-label', 'Seleccionar el contrato ' + f.numero);
		caja.addEventListener('change', function () { marcados[caja.checked ? 'add' : 'delete'](f.id); tr.classList.toggle('rm-marcada', caja.checked); cabeza(); barra(); });
		num.type = 'button';
		num.title = 'Ver los datos del contrato';
		num.setAttribute('aria-expanded', String(abierto === f.id));
		num.addEventListener('click', function () { abrir(f.id); });
		var acciones = el('div', 'rm-acciones');
		if (f.codigo === 'POR_AUTORIZAR' && datos.gerencia) {
			acciones.append(boton('Autorizar', 'btn-primary', function () { ocupar(this, pedir('centro_remates_autorizar', { aplazamientos: [f.aplazamiento], aprueba: 1 })).then(function (r) { if (r.error) { avisar('No se pudo', r.error, 'error'); } }); }), boton('No autorizar', 'rm-suave', function () { ventanaNota(f, 'rechazar'); }));
		} else if (f.grupo === 'CANDIDATO' || ['PROMESA_VENCIDA', 'PLAZO_VENCIDO', 'INCONSISTENTE', 'FUERA_DEL_LOTE'].indexOf(f.codigo) >= 0) { acciones.append(boton('Aplazar', 'btn-warning', function () { ventanaAplazar([f]); }));
		} else if (f.grupo === 'APLAZADO' && datos.gerencia || f.codigo === 'POR_AUTORIZAR') { acciones.append(boton('Cambiar', 'rm-suave', function () { ventanaAplazar([f]); })); }
		if (f.codigo === 'POR_VERIFICAR' && datos.gerencia) { acciones.append(boton('Ya se verificó', 'btn-primary', function () { ventanaNota(f, 'verificar'); })); }
		if (datos.lote && datos.gerencia && ['PROMESA_VENCIDA', 'PLAZO_VENCIDO', 'APLAZADO', 'NO_REMATAR'].indexOf(f.codigo) >= 0) { acciones.append(boton('Incluir', 'rm-suave', function () { ventanaNota(f, 'incluir'); })); }
		acciones.append(boton('Comparar', 'rm-suave', function () { ventanaComparar(f); }));
		var celda = function (t, clase, contenido) { var td = el('td', clase, contenido); if (t) { td.dataset.t = t; } return td; };
		tr.append(celda('Seleccionar', '', caja), celda('Contrato', '', num), celda('', '', el('div', '', f.cliente)),
			celda('', '', el('div', '', arts.length ? arts[0].texto : 'Sin artículos', arts.length > 1 ? el('small', 'd-block', 'y ' + (arts.length - 1) + ' más') : null)),
			celda('Capital', 'rm-num', pesos(f.capital)), celda('Sin pagar', '', el('div', '', tiempo(f), el('small', 'd-block', f.dias ? 'Venció hace ' + plural(f.dias, 'día', 'días') : 'Vence el ' + fecha(f.vence)))),
			celda('', '', el('div', '', estado(f), f.compromiso ? el('small', 'd-block', 'Hasta el ' + fecha(f.compromiso)) : null, f.grupo === 'CANDIDATO' && f.pago_reciente ? el('small', 'rm-ojo', 'Pagó hace poco') : null)), celda('', '', acciones));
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
				['Vencimiento', fecha(c.contrato.vence)], ['Días vencido', String(f.dias)], ['Tiempo sin pagar', tiempo(f)], [f.meses >= datos.referencia ? 'Cumplió ' + datos.referencia + ' meses' : 'Cumple ' + datos.referencia + ' meses', fecha(referencia(f))], ['Capital inicial', pesos(c.original.capital)], ['Capital actual', pesos(c.contrato.capital)],
				['Artículos', c.articulos.map(function (a) { return a.texto; }).join('; ') || 'Sin artículos'], ['Aplazamientos anteriores', String(c.aplazamientos.length)], ['Última observación', ult ? (ult.texto + ' ' + (ult.observacion || '')).trim() : c.contrato.observacion], ['Sucursal', c.contrato.sede], ['Responsable', c.contrato.responsable]]));
			if (datos.alerta && f.aplazamientos >= datos.alerta) { caja.prepend(el('p', 'rm-error', 'Lleva ' + f.aplazamientos + ' aplazamientos seguidos sin que el cliente pague.')); }
		});
		return tr;
	}
	function ficha(id) { fichas[id] = fichas[id] || pedir('centro_remates_contrato?id=' + id); return fichas[id]; }
	// Los que pasaron de la referencia se seleccionan uno por uno: piden una justificación
	function elegible(f) { return f.grupo === 'CANDIDATO' && f.codigo !== 'ESPECIAL'; }
	function barra() {
		var sel = elegidos(), otrosM = marcados.size - sel.length;
		$('rmMarcados').textContent = sel.length ? 'Para rematar: ' + plural(sel.length, 'contrato', 'contratos') + ', ' + plural(cuantosArticulos(sel), 'artículo', 'artículos') + ', ' + pesos(capital(sel)) : 'Ningún contrato seleccionado para rematar';
		if (otrosM) { $('rmMarcados').textContent += '. Otros ' + otrosM + ' seleccionados son aplazados o por revisar: no se rematan'; }
		$('rmAplazarVarios').hidden = !marcados.size || !(fijos.varios || marcados.size === 1);
		$('rmElegibles').textContent = marcados.size ? 'Quitar la selección' : 'Seleccionar elegibles';
		$('rmElegibles').disabled = !marcados.size && !lista.some(elegible);
		botones();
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
		$('rmADatos').replaceChildren(filas.length === 1 ? pares([['Cliente', filas[0].cliente], ['Artículos', filas[0].articulos.map(function (a) { return a.texto; }).join('; ')], ['Capital', pesos(filas[0].capital)], ['Venció', fecha(filas[0].vence)], ['Tiempo sin pagar', tiempo(filas[0])], [filas[0].meses >= datos.referencia ? 'Cumplió ' + datos.referencia + ' meses' : 'Cumple ' + datos.referencia + ' meses', fecha(referencia(filas[0]))], ['Veces aplazado', String(filas[0].aplazamientos)]])
			: el('p', '', 'Suman ' + pesos(filas.reduce(function (s, f) { return s + f.capital; }, 0)) + '. Cada contrato guarda su propio registro.'));
		$('rmADatos').append(el('hr'));
		// Con varios contratos cada uno tiene su fecha: para eso está el motivo «Dar un mes adicional»
		$('rmAQuinto').hidden = filas.length > 1 || referencia(filas[0]) <= datos.hoy;
		$('rmAQuinto').textContent = 'Hasta los ' + datos.referencia + ' meses';
		$('rmAQuien').textContent = datos.gerencia ? 'Queda autorizado con su usuario.' : 'Queda registrado con su usuario y falta que la gerencia lo autorice.';
		$('rmARevision').replaceChildren();
		campos();
		$('rmVAplazar').showModal();
	}
	function motivo() { var m = $('rmFAplazar').querySelector('[name=plantilla]:checked'); return m ? fijos.plantillas[m.value] : null; }
	function campos(cambio) {
		var p = motivo(), si = function (k) { return !!p && p[k] === 't'; };
		$('rmAFecha').hidden = !si('pide_fecha');
		$('rmASede').hidden = !si('pide_sucursal');
		$('rmAFechaT').textContent = p && p.clase === 'VERIFICACION' ? '¿Qué día se revisa?' : '¿Hasta qué fecha?';
		$('rmAFechaI').min = datos.hoy;
		var cadaUno = !!p && p.plazo === 'MES' && pendiente.length > 1;
		$('rmAFechaI').required = si('pide_fecha') && !cadaUno;
		$('rmASedeI').required = si('pide_sucursal');
		$('rmAObs').required = si('pide_observacion');
		$('rmAObsT').textContent = si('pide_observacion') ? 'Escriba el motivo (obligatorio)' : 'Agregar algo más (opcional)';
		if (cambio && p) { $('rmAFechaI').value = cadaUno ? '' : plazo(p.plazo, pendiente); }
		var elegida = $('rmAFechaI').value, pasan = elegida ? pendiente.filter(function (f) { return elegida > referencia(f); }).length : 0;
		$('rmAFechaN').textContent = cadaUno && !elegida ? 'Sin fecha, cada contrato queda hasta su siguiente mes contractual.' : pasan ? (pendiente.length === 1 ? 'A esa fecha pasa' : plural(pasan, 'contrato pasa', 'contratos pasan') + ' a esa fecha') + ' de los ' + datos.referencia + ' meses. Se puede: quedará como plazo autorizado por la gerencia.' : pendiente.length === 1 && elegida === referencia(pendiente[0]) ? 'Ese día cumple ' + datos.referencia + ' meses sin pagar.' : '';
		var sede = $('rmASedeI').selectedOptions[0];
		$('rmATexto').textContent = !p ? 'Elija el motivo y el texto se escribe solo.' : (p.texto || $('rmAObs').value || 'Lo que escriba abajo.').replace('{fecha}', $('rmAFechaI').value ? fecha($('rmAFechaI').value) : cadaUno ? 'siguiente mes de cada contrato' : '(elija la fecha)')
			.replace('{sucursal}', $('rmASedeI').value ? sede.textContent : '(elija la sucursal)').replace('{responsable}', datos.gerencia ? 'usted' : 'quien lo autorice');
	}
	$('rmFAplazar').addEventListener('input', function (e) { campos(e.target.name === 'plantilla'); });
	$('rmFAplazar').addEventListener('click', function (e) {
		var b = e.target.closest('[data-plazo]');
		if (b) { $('rmAFechaI').value = plazo(b.dataset.plazo, pendiente); campos(); }
	});
	$('rmFAplazar').addEventListener('submit', function (e) {
		e.preventDefault();
		var p = motivo(), ids = pendiente.map(function (f) { return f.id; });
		ocupar($('rmAGuardar'), pedir('centro_remates_aplazar', { compras: ids, plantilla: p.codigo, fecha: p.pide_fecha === 't' ? $('rmAFechaI').value : '', sucursal: $('rmASedeI').value, observacion: $('rmAObs').value })).then(function (r) {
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

	var NOTAS = { incluir: ['¿Por qué se quita el aplazamiento?', 'Quitar el aplazamiento'], verificar: ['¿Qué se verificó?', 'Guardar la verificación'], rechazar: ['¿Por qué no se autoriza?', 'No autorizar'] };
	function ventanaNota(f, que) {
		pendiente = [f];
		modo = que;
		$('rmFIncluir').reset();
		$('rmVIncluirT').textContent = 'Contrato ' + f.numero;
		$('rmIPorque').textContent = f.explicacion;
		$('rmINotaT').textContent = NOTAS[que][0];
		$('rmIGuardar').textContent = NOTAS[que][1];
		$('rmVIncluir').showModal();
	}
	$('rmFIncluir').addEventListener('submit', function (e) {
		e.preventDefault();
		var nota = $('rmINota').value;
		ocupar($('rmIGuardar'), modo === 'rechazar' ? pedir('centro_remates_autorizar', { aplazamientos: [pendiente[0].aplazamiento], aprueba: 0, nota: nota }) : pedir('centro_remates_incluir', { compra: pendiente[0].id, nota: nota })).then(function (r) {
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
			var o = d.original, u = d.ultima, tasa = Number(d.contrato.tasa * 100).toLocaleString('es-CO') + ' % mensual', col = function (titulo, filas) {
				var dl = el('dl');
				filas.forEach(function (p) { dl.append(el('dt', '', p[0]), el('dd', p[2] ? 'rm-cambio' : '', p[1])); });
				return el('section', '', el('h3', '', titulo), dl);
			};
			var tres = el('div', 'rm-tres rm-c-' + tono(f), col('Contrato original', [['Fecha', fecha(o.fecha)], ['Capital', pesos(o.capital)], ['Vencía', fecha(o.vence)], ['Tasa', tasa], ['Abonos', pesos(0)], ['Sucursal', d.contrato.sede]]),
				u ? col('Última renovación', [['Fecha', fecha(u.fecha) + ' (N.º ' + u.numero + ')'], ['Capital', pesos(u.capital), u.capital !== o.capital], ['Vencía', fecha(u.vence)], ['Tasa', tasa], ['Abonos', pesos(u.abonos), u.abonos > 0], ['Pagó', pesos(u.valor) + ' por ' + plural(u.meses, 'mes', 'meses') + ' en ' + u.sede]]) : col('Última renovación', [['Renovaciones', 'Nunca ha renovado']]),
				col('Hoy', [['Estado', fijos.casos[f.codigo]], ['Capital', pesos(d.contrato.capital), d.contrato.capital != (u ? u.capital : o.capital)], ['Vence', fecha(d.contrato.vence), u ? d.contrato.vence !== u.vence : d.contrato.vence !== o.vence], ['Tasa', tasa], ['Abonos', pesos(d.abonos), d.abonos !== (u ? u.abonos : 0)], ['Artículos', String(d.articulos.length)], ['Sin pagar', tiempo(f)]].concat(!d.meses ? [] : [['Debe', d.meses.pendientes ? plural(d.meses.pendientes, 'mes', 'meses') + ' (el empezado cuenta)' : 'Al día'],
					['Meses hábiles', d.meses.habiles === null ? 'No aplica' : d.meses.habiles + (d.meses.habiles_hasta ? ', estimado hasta el ' + fecha(d.meses.habiles_hasta) : '')], ['Fecha estimada para remate', d.meses.remate_desde ? fecha(d.meses.remate_desde) : 'No aplica']])));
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
		var n = filas.filter(function (f) { return f.pago_reciente; }).length;
		return n ? el('p', 'rm-observa', plural(n, 'contrato seleccionado tuvo', 'contratos seleccionados tuvieron') + ' un pago hace poco, pero no ' + (n === 1 ? 'se puso' : 'se pusieron') + ' al día. Mírelos con el filtro «Pagaron hace poco» antes de confirmar.') : '';
	}
	function ids() { return elegidos().map(function (f) { return f.id; }); }
	function ventanaResumen(confirmar) {
		ocupar(confirmar ? $('rmConfirmar') : $('rmResumen'), pedir('centro_remates_resumen', { compras: ids() })).then(function (r) {
			botones();
			if (r.error) { avisar('No se pudo', r.error, 'error'); return; }
			huella = r.huella;
			confirmar = confirmar && r.total.contratos > 0;
			var s = r.resumen, t = r.total, cat = el('table', 'rm-lista', el('thead', '', el('tr', '', el('th', '', 'Categoría'), el('th', 'rm-num', 'Contratos'), el('th', 'rm-num', 'Artículos'), el('th', 'rm-num', 'Capital')))), tb = el('tbody'), no = el('ul'), especiales = r.rematar.filter(function (f) { return f.codigo === 'ESPECIAL'; }).length;
			r.categorias.forEach(function (g) { tb.append(el('tr', '', el('td', '', g.categoria), el('td', 'rm-num', String(g.contratos)), el('td', 'rm-num', String(g.articulos)), el('td', 'rm-num', pesos(g.capital)))); });
			cat.append(tb);
			no.append(el('li', '', plural(s.CANDIDATO.contratos - t.contratos, 'candidato que no se seleccionó', 'candidatos que no se seleccionaron') + ' por ' + pesos(s.CANDIDATO.capital - t.capital)));
			[['APLAZADO', 'aplazado', 'aplazados'], ['REVISAR', 'por revisar', 'por revisar'], ['RENOVADO', 'renovado', 'renovados']].forEach(function (g) { no.append(el('li', '', plural(s[g[0]].contratos, g[1], g[2]) + ' por ' + pesos(s[g[0]].capital))); });
			$('rmRCuerpo').replaceChildren(el('p', 'rm-porque rm-c-CANDIDATO', el('strong', '', t.contratos ? 'Se rematan ' + plural(t.contratos, 'contrato completo', 'contratos completos') + ' de ' + plural(t.clientes, 'cliente', 'clientes') + ', con ' + plural(t.articulos, 'artículo', 'artículos') + ', por ' + pesos(t.capital) + ' de capital.' : 'Todavía no hay contratos seleccionados para rematar.')),
				r.ya_no ? el('p', 'rm-error', plural(r.ya_no, 'contrato seleccionado ya no se puede', 'contratos seleccionados ya no se pueden') + ' rematar: algo cambió. ' + (r.ya_no === 1 ? 'Quedó' : 'Quedaron') + ' por fuera.') : '',
				t.contratos ? cat : '', el('p', 'mt-3 mb-1', el('strong', '', 'No se rematan:')), no,
				recientes(r.rematar), r.sin_verificar ? el('p', 'rm-error', r.sin_verificar === 1 ? '1 contrato sigue por revisar. Si confirma así, queda por fuera de este remate y vuelve a estar vigente.' : plural(r.sin_verificar, '', 'contratos siguen') + ' por revisar. Si confirma así, quedan por fuera de este remate y vuelven a estar vigentes.') : '');
			$('rmRNotaT').textContent = especiales ? plural(especiales, 'contrato tiene', 'contratos tienen') + ' más de ' + datos.referencia + ' meses sin pagar. Escriba la justificación (obligatoria)' : 'Nota para el acta (opcional)';
			$('rmRNota').required = especiales > 0;
			$('rmRConfirma').hidden = !confirmar;
			$('rmRConfirmar').hidden = !confirmar;
			$('rmRCancelarLote').hidden = !r.lote || $('rmConfirmar').dataset.sinPermiso === '1';
			$('rmRSeguro').checked = false;
			$('rmRConfirmar').disabled = true;
			$('rmRConfirmar').textContent = 'Confirmar remate de ' + plural(t.contratos, 'contrato', 'contratos');
			$('rmVResumenT').textContent = confirmar ? 'Confirmar el remate' : 'Resumen del remate';
			$('rmVResumen').dataset.elegidos = JSON.stringify(r.elegidos);
			if (!$('rmVResumen').open) { $('rmVResumen').showModal(); }
		});
	}
	// El PDF y el Excel llevan la misma selección que se ve en el resumen
	$('rmVResumen').querySelectorAll('[data-formato]').forEach(function (b) {
		b.addEventListener('click', function () {
			var f = el('form'), campo = function (n, v) { var i = el('input'); i.type = 'hidden'; i.name = n; i.value = v; f.append(i); };
			f.method = 'post';
			f.action = base_url('centro_remates_resumen');
			f.target = b.dataset.formato === 'pdf' ? '_blank' : '_self';
			campo(document.querySelector('meta[name=csrf-name]').content, document.querySelector('meta[name=csrf-token]').content);
			campo('formato', b.dataset.formato);
			JSON.parse($('rmVResumen').dataset.elegidos).forEach(function (id) { campo('compras[]', id); });
			document.body.append(f);
			f.submit();
			f.remove();
		});
	});
	$('rmRSeguro').addEventListener('change', function () { $('rmRConfirmar').disabled = !this.checked; });
	$('rmFResumen').addEventListener('submit', function (e) {
		e.preventDefault();
		if ($('rmRConfirmar').disabled || !datos.lote) { return; }
		ocupar($('rmRConfirmar'), pedir('centro_remates_confirmar', { lote: datos.lote.lote_id, compras: JSON.parse($('rmVResumen').dataset.elegidos), huella: huella, observacion: $('rmRNota').value })).then(function (r) {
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
	function alPreparar() { ocupar(this, pedir('centro_remates_preparar', { fecha: $('rmFecha').value })).then(function (r) { avisar(r.error ? 'No se pudo' : 'Listo', r.error || r.mensaje, r.error ? 'error' : 'success'); }); }
	$('rmPreparar').addEventListener('click', alPreparar);
	$('rmActualizar').addEventListener('click', function () { if (datos.lote) { alPreparar.call(this); return; } ocupar(this, pedir('centro_remates_datos?fecha=' + $('rmFecha').value)).then(function (r) { if (r.error) { avisar('No se pudo', r.error, 'error'); } else { recibir(r); } }); });
	$('rmFecha').addEventListener('change', function () { if (this.value) { ocupar(this, pedir('centro_remates_datos?fecha=' + this.value)).then(function (r) { if (r.error) { avisar('No se pudo', r.error, 'error'); } else { recibir(r); } }); } });
	$('rmElegibles').addEventListener('click', function () { if (marcados.size) { marcados.clear(); } else { lista.filter(elegible).forEach(function (f) { marcados.add(f.id); }); } pintar(); guardarSolo(); });
	$('rmResumen').addEventListener('click', function () { ventanaResumen(false); });
	$('rmConfirmar').addEventListener('click', function () { ventanaResumen(true); });
	$('rmAplazarVarios').addEventListener('click', function () { ventanaAplazar(datos.filas.filter(function (f) { return marcados.has(f.id); })); });
	// Para apartar varios seguidos sin soltar el teclado: escribir el número, Enter lo marca y queda listo para el siguiente
	$('rmBuscar').addEventListener('keydown', function (e) {
		if (e.key !== 'Enter') { return; }
		e.preventDefault(); clearTimeout(espera); filtro.texto = this.value; visibles = PAGINA; pintar();
		var escrito = this.value.trim(), exactos = lista.filter(function (x) { return String(x.numero) === escrito; }); // el número exacto manda aunque otros lo contengan
		var f = exactos.length === 1 ? exactos[0] : lista.length === 1 && escrito !== '' ? lista[0] : null;
		if (!f || !puedeAplazar(f)) { $('rmBuscarNota').textContent = f ? 'El contrato ' + f.numero + ' no se puede marcar.' : lista.length ? 'Hay ' + lista.length + ' contratos. Escriba el número completo para marcar uno.' : 'No se encontró.'; return; }
		var si = !marcados.has(f.id); marcados[si ? 'add' : 'delete'](f.id); pintar(); guardarSolo(); this.select();
		$('rmBuscarNota').textContent = 'Contrato ' + f.numero + (si ? ' marcado.' : ' sin marcar.');
	});
	$('rmVerMas').addEventListener('click', function () { visibles += PAGINA; pintar(); });
	$('rmTodos').addEventListener('change', function () { var si = this.checked; lista.slice(0, visibles).filter(puedeAplazar).forEach(function (f) { marcados[si ? 'add' : 'delete'](f.id); }); pintar(); guardarSolo(); });
	var CAMPOS = { rmVer: 'ver', rmBuscar: 'texto', rmCategoria: 'categoria', rmOrden: 'orden', rmMotivo: 'motivo', rmDesde: 'desde', rmHasta: 'hasta', rmMin: 'min', rmMax: 'max' }, espera;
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
	if (guardado) { ponerFiltro(guardado.filtro || {}); (guardado.marcados || []).forEach(function (id) { var f = datos.filas.find(function (x) { return x.id === id; }); if (f && puedeAplazar(f)) { marcados.add(id); } }); } else { ponerFiltro({}); }
	if (pedido) { ponerFiltro({ ver: pedido === 'PENDIENTES' ? 'REVISAR' : pedido }); }
	if (new URLSearchParams(location.search).get('buscar')) { ponerFiltro({ texto: new URLSearchParams(location.search).get('buscar') }); }
	pintar();
})();
</script>
