{{-- WCD-CON-002 · Precontratos guardados (R-014): los que ya cumplieron los días del ajuste precontrato_dias_visible se ocultan y se pueden volver a ver y
     eliminar. La lista original (#listaPreContratos) sigue en la página: Abrir la usa para cargar el precontrato. --}}
<style nonce="{!! csp_nonce() !!}">
	.wc-pre-abrir { min-height: 48px; font-size: 1.0625rem; font-weight: 700; }
	.wc-pre { width: min(1180px, calc(100vw - 24px)); max-height: calc(100vh - 24px); padding: 0; border: 1px solid var(--dl-borde, #c5d0dc); border-radius: 14px; background: var(--dl-superficie-solida, #fff); color: var(--dl-texto, #172b3a); font-size: 1.0625rem; }
	.wc-pre::backdrop { background: rgba(12, 24, 36, .55); }
	.wc-pre-cabeza { position: sticky; top: 0; z-index: 1; display: flex; flex-wrap: wrap; gap: 8px 16px; align-items: center; justify-content: space-between; padding: 14px 20px; border-bottom: 1px solid var(--dl-borde, #c5d0dc); background: inherit; }
	.wc-pre-cabeza h2 { margin: 0; font-size: 1.375rem; font-weight: 700; }
	.wc-pre-cuerpo { padding: 14px 20px 20px; } .wc-pre-cuerpo > p { margin: 0 0 12px; }
	.wc-pre table { width: 100%; border-collapse: collapse; } .wc-pre th, .wc-pre td { padding: 10px 8px; border-bottom: 1px solid var(--dl-borde, #c5d0dc); text-align: left; vertical-align: middle; overflow-wrap: anywhere; }
	.wc-pre .wc-pre-valor { text-align: right; white-space: nowrap; font-weight: 700; } .wc-pre small { display: block; font-size: .9375rem; }
	.wc-pre .btn { min-height: 44px; font-size: 1rem; font-weight: 700; white-space: nowrap; } .wc-pre-acciones { display: flex; gap: 8px; align-items: center; justify-content: flex-end; } .wc-pre-acciones[data-pregunta] { flex-wrap: wrap; }
	.wc-pre-marca { display: block; font-weight: 700; } .wc-pre-marca[data-estado="aprobado"] { color: #157347; } .wc-pre-marca[data-estado="pendiente"] { color: #93370d; } .wc-pre-marca[data-estado="rechazada"], .wc-pre-marca[data-estado="fallida"] { color: #b42318; }
	.wc-pre :focus-visible, .wc-pre-abrir:focus-visible { outline: 3px solid #175cd3; outline-offset: 2px; }
	@media (max-width: 991.98px) {
		.wc-pre thead { display: none; } .wc-pre tr { display: block; padding: 10px 0; border-bottom: 2px solid var(--dl-borde, #c5d0dc); } .wc-pre td { display: block; padding: 4px 0; border: 0; }
		.wc-pre .wc-pre-valor { text-align: left; } .wc-pre-acciones { flex-wrap: wrap; justify-content: stretch; } .wc-pre-acciones .btn { flex: 1 1 8rem; }
	}
</style>
<div class="ml-auto">
	<button type="button" class="btn btn-outline-primary wc-pre-abrir" id="preAbrir" aria-haspopup="dialog"><i class="fa fa-folder-open" aria-hidden="true"></i> <span id="preConteo">Precontratos guardados</span></button>
</div>
<dialog class="wc-pre" id="preLista" aria-labelledby="preTitulo">
	<div class="wc-pre-cabeza">
		<h2 id="preTitulo">Precontratos guardados</h2>
		<button type="button" class="btn btn-secondary" id="preCerrar">Cerrar</button>
	</div>
	<div class="wc-pre-cuerpo">
		<p id="preAyuda" role="status" aria-live="polite"></p>
		<table id="preTabla">
			<thead><tr><th scope="col">Cliente</th><th scope="col">Artículos</th><th scope="col" class="wc-pre-valor">Valor</th><th scope="col">Guardado</th><th scope="col"><span class="sr-only">Acciones</span></th></tr></thead>
			<tbody></tbody>
		</table>
		<button type="button" class="btn btn-outline-secondary mt-3" id="preAnteriores" aria-pressed="false" hidden></button>
	</div>
</dialog>
<script nonce="{!! csp_nonce() !!}">
	document.addEventListener('DOMContentLoaded', function () {
		var DIAS = {{ (int) $diasPrecontrato }}, MARCAS = { aprobado: 'Aprobado: ya se puede guardar', pendiente: 'En revisión', rechazada: 'Rechazado', fallida: 'No aprobado' };
		var porId = function (id) { return document.getElementById(id); };
		var dialogo = porId('preLista'), cuerpo = porId('preTabla').tBodies[0], lista = [], verTodos = false;
		function crear(etiqueta, texto, clase) { var e = document.createElement(etiqueta); if (texto) { e.textContent = texto; } if (clase) { e.className = clase; } return e; }
		function boton(texto, clase, accion, nombre) { var b = crear('button', texto, 'btn ' + clase); b.type = 'button'; if (nombre) { b.setAttribute('aria-label', nombre); } b.addEventListener('click', accion); return b; }
		function hace(d) { return d === 0 ? 'hoy' : d === 1 ? 'ayer' : 'hace ' + d + ' días'; }

		function abrir(p) {
			var select = $('#listaPreContratos');
			if (!select.find('option[value="' + p.id + '"]').length) { select.append(new Option(p.cliente, p.id)); }
			select.val(String(p.id)).trigger('change');
			dialogo.close();
			porId('cedula').scrollIntoView({ block: 'center' });
		}
		function eliminar(p, celda) {
			celda.dataset.pregunta = '1';
			celda.replaceChildren(crear('strong', '¿Eliminar este precontrato?'), boton('Sí, eliminar', 'btn-danger', function () {
				this.disabled = true;
				$.ajax({ type: 'post', url: base_url() + 'compras/C_Compras/eliminarPreContrato', dataType: 'json', data: { preContratoEliminar: p.id, tipoCompra: porId('tipo_compra').value } })
					.done(function () {
						if (porId('idPreContrato').value === String(p.id)) { porId('idPreContrato').value = ''; }
						cargar('Se eliminó el precontrato de ' + p.cliente + '. Los números de los contratos no cambian.');
					})
					.fail(function () { cargar('No se eliminó. Revise la conexión e intente de nuevo.'); });
			}), boton('No, conservar', 'btn-secondary', function () { pintar(); }));
			celda.querySelector('.btn-secondary').focus();
		}
		function pintar(aviso) {
			var anteriores = lista.filter(function (p) { return p.anterior; }).length, recientes = lista.length - anteriores;
			var visibles = lista.filter(function (p) { return verTodos || !p.anterior; });
			porId('preConteo').textContent = 'Precontratos guardados (' + recientes + ')';
			porId('preAyuda').textContent = aviso || (visibles.length ? 'Son contratos sin terminar: todavía no tienen número. Pulse Abrir para continuar uno.' : 'No hay precontratos ' + (anteriores ? 'recientes.' : 'guardados.'));
			porId('preTabla').hidden = !visibles.length;
			cuerpo.replaceChildren.apply(cuerpo, visibles.map(function (p) {
				var fila = crear('tr'), cliente = crear('td'), celda = crear('td'), guardado = crear('td'), acciones = crear('div', '', 'wc-pre-acciones');
				cliente.append(crear('strong', p.cliente), crear('small', 'Documento ' + p.cedula));
				if (p.aprobacion) { var m = crear('span', MARCAS[p.aprobacion], 'wc-pre-marca'); m.dataset.estado = p.aprobacion; cliente.append(m); }
				guardado.append(p.fecha + ', ' + hace(p.dias), crear('small', p.usuario ? 'Por ' + p.usuario : ''));
				acciones.append(boton('Abrir', 'btn-primary', function () { abrir(p); }, 'Abrir el precontrato de ' + p.cliente), boton('Eliminar', 'btn-outline-danger', function () { eliminar(p, acciones); }, 'Eliminar el precontrato de ' + p.cliente));
				celda.append(acciones);
				fila.append(cliente, crear('td', p.articulos.length > 3 ? p.articulos.slice(0, 3).join(', ') + ' y ' + (p.articulos.length - 3) + ' más' : p.articulos.join(', ')),
					crear('td', '$ ' + p.valor.toLocaleString('es-CO'), 'wc-pre-valor'), guardado, celda);
				return fila;
			}));
			porId('preAnteriores').hidden = !anteriores;
			porId('preAnteriores').setAttribute('aria-pressed', verTodos);
			porId('preAnteriores').textContent = verTodos ? 'Ocultar los de ' + DIAS + ' días o más' : 'Ver los de ' + DIAS + ' días o más (' + anteriores + ')';
		}
		function cargar(aviso) {
			return fetch(base_url('precontratos_lista') + '?' + new URLSearchParams({ tipo: porId('tipo_compra').value }), { headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' }, credentials: 'same-origin' })
				.then(function (r) { return r.json(); }).then(function (d) { lista = d.precontratos; pintar(aviso); })
				.catch(function () { porId('preAyuda').textContent = 'No se pudo cargar la lista. Cierre e intente de nuevo.'; });
		}
		porId('preAbrir').addEventListener('click', function () { dialogo.showModal(); cargar(); });
		porId('preCerrar').addEventListener('click', function () { dialogo.close(); });
		porId('preAnteriores').addEventListener('click', function () { verTodos = !verTodos; pintar(); });
		//Guardar crea un precontrato sin recargar la página
		$(document).on('ajaxSuccess', function (e, r, o) { if (/compraTemporal$/.test(o.url)) { cargar(); } });
		cargar();
	});
</script>
