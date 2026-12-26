{{-- sistema/V_Script_Respaldos (referencia) --}}
<script nonce="{!! csp_nonce() !!}">
	/*
	 * Copias de Seguridad: tabla de respaldos (GET respaldos_lista), crear ahora, verificar,
	 * conservar, eliminar (escribiendo ELIMINAR), aplicar retención, descargar (formulario POST
	 * con el permiso por persona, R-010), probar la restauración en una base nueva y borrarla. Respuestas JSON
	 * {ok, mensaje}; todo texto del servidor pasa por escaparHtml (assets/js/seguridad.js).
	 */
	$(document).ready(function(){
		var urlBase = base_url();
		var filas = {};
		var tabla = null;
		var esc = function (t) { return escaparHtml(t === null || t === undefined ? '' : String(t)); };

		//Etiqueta de color de la skin para un estado
		function etiqueta(texto, tono) { return '<span class="badge badge-' + tono + '">' + esc(texto) + '</span>'; }
		function fechaCorta(f) { return f ? f.substr(8, 2) + '/' + f.substr(5, 2) + '/' + f.substr(0, 4) + ' ' + f.substr(11, 5) : ''; }

		/* Pide la lista y redibuja la tabla, el espacio usado y la alerta del automático. */
		function cargar() {
			$.ajax({ url: urlBase + 'respaldos_lista', dataType: 'json' }).done(function (r) {
				filas = {};
				var html = '';
				$.each(r.filas, function (i, f) {
					filas[f.id] = f;
					var estado = { OK: etiqueta('Correcto', 'success'), ERROR: etiqueta('Error', 'danger'), EN_CURSO: etiqueta('En curso', 'info'), ELIMINADO: etiqueta('Eliminado', 'secondary') }[f.estado];
					var integ = !f.verificado ? '<small class="text-muted">Sin verificar</small>'
						: (f.verificado.ok ? etiqueta('Verificado', 'success') : etiqueta('Falla', 'danger')) + '<br><small class="text-muted">' + esc(fechaCorta(f.verificado.fecha)) + '</small>';
					if (f.restaurado && f.restaurado.ok !== null) {
						integ += '<br>' + (f.restaurado.ok ? etiqueta('Restauración probada', 'info') : etiqueta('Restauración con diferencias', 'warning'));
					}
					var ret = f.estado !== 'OK' ? '<small class="text-muted">' + esc(f.eliminado) + '</small>'
						: (f.retencion ? '<small>' + esc(f.retencion) + '</small>' : etiqueta('Se eliminará', 'warning'));
					if (f.conservar) ret = '<i class="fa fa-thumbtack" aria-hidden="true"></i> ' + ret;
					var tam = esc(f.tamano) + (f.archivos ? '<br><small class="text-muted"><i class="fa fa-images" aria-hidden="true"></i> ' + esc(f.archivos) + '</small>' : '');
					var acciones = '<button type="button" class="btn btn-secondary btn-sm btnDetalle" data-id="' + f.id + '" title="Detalle y acciones" aria-label="Detalle del respaldo ' + f.id + '"><i class="fa fa-ellipsis"></i></button>';
					if (f.estado === 'OK') {
						acciones += ' <button type="button" class="btn btn-info btn-sm btnVerificar" data-id="' + f.id + '" title="Verificar integridad" aria-label="Verificar respaldo ' + f.id + '"><i class="fa fa-check-double"></i></button>';
						if (resPuedeDescargar) acciones += ' <button type="button" class="btn btn-success btn-sm btnDescargar" data-id="' + f.id + '" data-parte="bd" title="Descargar base" aria-label="Descargar respaldo ' + f.id + '"><i class="fa fa-download"></i></button>';
					}
					html += '<tr data-id="' + f.id + '"><td data-order="' + f.id + '">' + f.id + '</td>'
						+ '<td data-order="' + esc(f.fecha) + '">' + esc(fechaCorta(f.fecha)) + (f.duracion !== null ? '<br><small class="text-muted">' + esc(f.duracion) + ' s</small>' : '') + '</td>'
						+ '<td>' + (f.tipo === 'AUTOMATICO' ? etiqueta('Automático', 'purple') : etiqueta('Manual', 'primary')) + '</td>'
						+ '<td>' + estado + (f.estado === 'ERROR' ? '<br><small class="text-danger">' + esc(f.mensaje).substr(0, 120) + '</small>' : '') + '</td>'
						+ '<td data-order="' + f.bytes + '">' + tam + '</td><td>' + integ + '</td><td>' + ret + '</td>'
						+ '<td>' + esc(f.usuario) + '</td><td class="text-nowrap">' + acciones + '</td></tr>';
				});
				if (tabla) { tabla.destroy(); }
				$('#tblRespaldos tbody').html(html);
				if ($.fn.DataTable) {
					tabla = $('#tblRespaldos').DataTable({ order: [[0, 'desc']], pageLength: 25, language: { url: urlBase + 'assets/js/spanish.json' },
						columnDefs: [{ targets: -1, orderable: false, searchable: false }] });
				}
				$('#resEspacio').text(r.espacio + (r.eliminaria ? ' · la retención eliminaría ' + r.eliminaria : ''));
				$('#resAlerta').prop('hidden', !r.alerta);
				$('#resAlertaTexto').text(r.alerta || '');
			}).fail(function () {
				swal({ title: 'Error', text: 'No se pudo cargar la lista de respaldos.', icon: 'error' });
			});
		}

		/* POST con botón en espera y aviso del resultado. */
		function enviar(url, datos, boton, alTerminar) {
			var b = boton ? $(boton).prop('disabled', true).addClass('dl-cargando') : null;
			return $.ajax({ type: 'post', url: urlBase + url, data: datos, dataType: 'json' }).done(function (r) {
				swal({ title: r.ok ? '¡Listo!' : 'Atención', text: r.mensaje, icon: r.ok ? 'success' : 'warning' });
				if (alTerminar) alTerminar(r);
				cargar();
			}).fail(function (x) {
				swal({ title: 'Error', text: x.status === 403 ? 'No tiene permiso para esta acción.' : 'No se pudo completar la acción (' + x.status + ').', icon: 'error' });
			}).always(function () { if (b) b.prop('disabled', false).removeClass('dl-cargando'); });
		}

		$('#btnCrearRespaldo').on('click', function () {
			var boton = this;
			swal({ title: 'Crear copia de seguridad', text: 'Se respaldará la base de datos' + ($('#resArchivos').is(':checked') ? ' y las fotos y planos' : '') + '. Puede tardar unos minutos; la caja sigue funcionando.',
				icon: 'info', buttons: ['Cancelar', 'Crear ahora'] }).then(function (si) {
				if (!si) return;
				swal({ title: 'Creando respaldo...', text: 'No cierre esta ventana.', icon: 'info', buttons: false, closeOnClickOutside: false, closeOnEsc: false });
				enviar('respaldos_crear', { archivos: $('#resArchivos').is(':checked') ? '1' : '0' }, boton);
			});
		});

		$('#btnRetencion').on('click', function () {
			var boton = this;
			swal({ title: 'Aplicar retención', text: 'Se borrarán los archivos de los respaldos marcados "Se eliminará". Los marcados para conservar, los manuales recientes y el último correcto nunca se borran.',
				icon: 'warning', buttons: ['Cancelar', 'Aplicar'], dangerMode: true }).then(function (si) {
				if (si) enviar('respaldos_retencion', { confirmar: '1' }, boton);
			});
		});

		$('#tblRespaldos').on('click', '.btnVerificar', function () { enviar('respaldos_verificar', { id: $(this).data('id') }, this); });
		$(document).on('click', '.btnDescargar', function () {
			$('#desId').val($(this).data('id'));
			$('#desParte').val($(this).data('parte'));
			$('#formDescarga').trigger('submit');
		});

		/* Detalle: archivos, SHA-256, verificación, prueba de restauración, comandos y acciones. */
		$('#tblRespaldos').on('click', '.btnDetalle', function () {
			var f = filas[$(this).data('id')];
			var h = '<dl class="row mb-2">'
				+ '<dt class="col-sm-4">Fecha</dt><dd class="col-sm-8">' + esc(fechaCorta(f.fecha)) + ' · ' + (f.tipo === 'AUTOMATICO' ? 'Automático' : 'Manual') + ' · ' + esc(f.usuario) + (f.ip ? ' (' + esc(f.ip) + ')' : '') + '</dd>'
				+ '<dt class="col-sm-4">Archivo de la base</dt><dd class="col-sm-8"><code>' + esc(f.archivo) + '</code> ' + esc(f.tamano) + '</dd>'
				+ '<dt class="col-sm-4">SHA-256</dt><dd class="col-sm-8"><code class="text-break">' + esc(f.sha256) + '</code></dd>'
				+ (f.archivos ? '<dt class="col-sm-4">Fotos y planos</dt><dd class="col-sm-8">' + esc(f.archivos) + '</dd>' : '')
				+ '<dt class="col-sm-4">Verificación</dt><dd class="col-sm-8">' + (f.verificado ? esc(fechaCorta(f.verificado.fecha)) + ': ' + esc(f.verificado.mensaje) : 'Sin verificar') + '</dd>'
				+ (f.mensaje ? '<dt class="col-sm-4">Mensaje</dt><dd class="col-sm-8">' + esc(f.mensaje) + '</dd>' : '')
				+ '<dt class="col-sm-4">Descargas</dt><dd class="col-sm-8">' + f.descargas + '</dd>';
			if (f.restaurado) {
				var d = f.restaurado.detalle || {};
				h += '<dt class="col-sm-4">Prueba de restauración</dt><dd class="col-sm-8">' + esc(fechaCorta(f.restaurado.fecha)) + ' en <code>' + esc(f.restaurado.base) + '</code>'
					+ (f.restaurado.borrada ? ' (borrada)' : ' (sigue creada)') + '<br>'
					+ (f.restaurado.ok === null ? 'En curso o interrumpida' : (f.restaurado.ok ? 'Correcta: ' : 'Con diferencias: ') + esc(d.iguales) + ' de ' + esc(d.tablas) + ' tablas iguales, ' + esc(d.filas) + ' filas')
					+ (d.diferentes && d.diferentes.length ? '<br>' + $.map(d.diferentes, function (x) { return esc(x.tabla) + ': ' + esc(x.respaldo) + ' → ' + esc(x.restaurada); }).join('<br>') : '')
					+ (d.avisos ? '<br><small class="text-muted">' + esc(d.avisos).substr(0, 400) + '</small>' : '') + '</dd>';
			}
			h += '</dl>';
			if (f.comandos) {
				h += '<p class="mb-1"><strong>Restaurar a mano</strong> en una base nueva (<code>' + esc(f.comandos.nueva) + '</code>), con la contraseña en <code>PGPASSWORD</code> o cuando la pida:</p>'
					+ '<pre class="border rounded p-2 mb-1">' + esc(f.comandos.crear) + '\n' + esc(f.comandos.restaurar) + '</pre>'
					+ '<p class="small text-muted">Luego, con el sitio detenido, cambie <code>DB_NAME</code> en el <code>.env</code> a la base restaurada. La base anterior queda intacta para volver atrás. Leer el contenido: <code>' + esc(f.comandos.listar) + '</code></p>';
			}
			var pie = '';
			if (f.estado === 'OK') {
				pie += '<button type="button" class="btn btn-secondary btnConservar" data-id="' + f.id + '" data-conservar="' + (f.conservar ? '0' : '1') + '"><i class="fa fa-thumbtack"></i> ' + (f.conservar ? 'Quitar "Conservar"' : 'Conservar') + '</button>';
				if (resPuedeDescargar) {
					if (f.archivos) pie += '<button type="button" class="btn btn-success btnDescargar" data-id="' + f.id + '" data-parte="archivos"><i class="fa fa-images"></i> Descargar fotos y planos</button>';
				}
				if (resPuedeAdministrar) {
					pie += '<button type="button" class="btn btn-info btnRestaurar" data-id="' + f.id + '"><i class="fa fa-flask"></i> Probar restauración</button>';
				}
				pie += '<button type="button" class="btn btn-danger btnEliminar" data-id="' + f.id + '"><i class="fa fa-trash"></i> Eliminar</button>';
			}
			if (resPuedeAdministrar && f.restaurado && !f.restaurado.borrada) {
				pie += '<button type="button" class="btn btn-warning btnBorrarBase" data-id="' + f.id + '"><i class="fa fa-eraser"></i> Borrar base de verificación</button>';
			}
			pie += '<button type="button" class="btn btn-secondary" data-dismiss="modal">Cerrar</button>';
			$('#modalRespaldoTitulo').text('Respaldo #' + f.id);
			$('#modalRespaldoCuerpo').html(h);
			$('#modalRespaldoPie').html(pie);
			$('#modalRespaldo').modal('show');
		});

		var cerrar = function () { $('#modalRespaldo').modal('hide'); };
		$('#modalRespaldo').on('click', '.btnConservar', function () {
			enviar('respaldos_conservar', { id: $(this).data('id'), conservar: String($(this).data('conservar')) }, this, cerrar);
		});
		$('#modalRespaldo').on('click', '.btnEliminar', function () {
			var id = $(this).data('id');
			cerrar();
			swal({ title: 'Eliminar respaldo #' + id, text: 'Se borrarán sus archivos del servidor y no se podrán recuperar. Escriba ELIMINAR para confirmar.',
				icon: 'warning', content: 'input', buttons: ['Cancelar', 'Eliminar'], dangerMode: true }).then(function (texto) {
				if (texto === null || texto === undefined || texto === false) return;
				if (String(texto).trim().toUpperCase() !== 'ELIMINAR') { swal({ title: 'No se eliminó', text: 'Debe escribir ELIMINAR.', icon: 'info' }); return; }
				enviar('respaldos_eliminar', { id: id, confirmar: 'ELIMINAR' }, null);
			});
		});
		$('#modalRespaldo').on('click', '.btnRestaurar', function () {
			var id = $(this).data('id');
			cerrar();
			swal({ title: 'Probar restauración del #' + id, text: 'Se creará una base NUEVA de verificación, se restaurará el respaldo en ella y se compararán las filas de cada tabla. La base en uso no se toca. Puede tardar varios minutos.',
				icon: 'info', buttons: ['Cancelar', 'Probar'] }).then(function (si) {
				if (!si) return;
				swal({ title: 'Restaurando en una base de verificación...', text: 'No cierre esta ventana.', icon: 'info', buttons: false, closeOnClickOutside: false, closeOnEsc: false });
				enviar('respaldos_restaurar', { id: id }, null);
			});
		});
		$('#modalRespaldo').on('click', '.btnBorrarBase', function () {
			var id = $(this).data('id');
			cerrar();
			swal({ title: 'Borrar la base de verificación', text: 'Solo se borra la base de prueba creada para este respaldo; la base en uso no se toca.',
				icon: 'warning', buttons: ['Cancelar', 'Borrar'], dangerMode: true }).then(function (si) {
				if (si) enviar('respaldos_borrar_base', { id: id }, null);
			});
		});

		cargar();
	});
</script>
