{{-- movimientos/V_Script_Modificar_Movimientos (Proyectodiamantes 3.9.0), convertida literal. --}}
<script nonce="{!! csp_nonce() !!}">
	/*
	 * Modificar Movimientos: buscar (modificar_movimientos_buscar), abrir la ventana con el detalle
	 * (modificar_movimientos_detalle), buscar el tercero por documento (modificar_movimientos_tercero)
	 * y guardar (modificar_movimientos_guardar). Si el servidor pide autorización (periodo exportado
	 * o mes anterior) se muestran los avisos y, con el permiso, la casilla para confirmar.
	 * Todo texto del servidor se escapa con escaparHtml (assets/js/seguridad.js).
	 */
	$(document).ready(function(){
		var urlBase = base_url();
		var actual = null;      //movimiento abierto en la ventana
		var guardando = false;

		function pesos(v) { return '$ ' + Math.round(Number(v) || 0).toLocaleString('es-CO'); }
		function soloDigitos(v) { return String(v || '').replace(/[^0-9]/g, ''); }

		// ---------------------------------------------------------------- búsqueda
		function buscar() {
			var cuerpo = $('#tablaMovimientos tbody');
			cuerpo.html('<tr><td colspan="10" class="text-center text-muted"><i class="fa fa-spinner fa-spin"></i> Buscando…</td></tr>');
			$.ajax({ type: 'post', url: urlBase + 'modificar_movimientos_buscar', dataType: 'json', data: $('#formBuscarMov').serialize() })
			.done(function(r){
				$('#movTotal').text(r.filas.length);
				$('#movLimite').toggleClass('d-none', !r.limite);
				if (!r.filas.length) {
					cuerpo.html('<tr><td colspan="10" class="text-center text-muted">No hay movimientos con esos filtros.</td></tr>');
					return;
				}
				var html = '';
				$.each(r.filas, function(i, f){
					var estado = !f.activo ? '<span class="badge badge-danger">Anulado</span>'
						: (f.bloqueo ? '<span class="badge badge-warning" title="' + escaparHtml(f.bloqueo) + '">' + escaparHtml(f.bloqueo) + '</span>'
						: '<span class="badge badge-success">Editable</span>');
					if (f.modificaciones > 0) estado += ' <span class="badge badge-info" title="Modificado ' + f.modificaciones + ' vez/veces">Modificado</span>';
					html += '<tr data-id="' + f.id + '">'
						+ '<td>' + f.numero + (f.mayor ? ' <small class="text-muted">M</small>' : '') + '</td>'
						+ '<td>' + escaparHtml(f.clase) + '</td>'
						+ '<td>' + escaparHtml(f.fecha) + '</td>'
						+ '<td>' + escaparHtml(f.concepto) + '</td>'
						+ '<td>' + escaparHtml(f.tercero || '') + '<br><small class="text-muted">' + escaparHtml(f.cedula || '') + '</small></td>'
						+ '<td class="text-right">' + pesos(f.valor) + '</td>'
						+ '<td><small>' + escaparHtml(f.obs || '') + '</small></td>'
						+ '<td>' + escaparHtml(f.usuario || '') + '</td>'
						+ '<td>' + estado + '</td>'
						+ '<td class="text-nowrap"><button type="button" class="btn btn-sm btn-primary btn-abrir-mov" data-id="' + f.id + '">'
						+ (f.activo && !f.bloqueo ? '<i class="fa fa-edit"></i> Modificar' : '<i class="fa fa-eye"></i> Ver') + '</button></td>'
						+ '</tr>';
				});
				cuerpo.html(html);
			})
			.fail(function(){ cuerpo.html('<tr><td colspan="10" class="text-center text-danger">No se pudo consultar.</td></tr>'); });
		}
		$('#formBuscarMov').on('submit', function(e){ e.preventDefault(); buscar(); });
		$('#formBuscarMov').on('reset', function(){ setTimeout(buscar, 0); });
		buscar();

		// ---------------------------------------------------------------- ventana
		function resumenCaja() {
			if (!actual) return;
			var m = actual.movimiento;
			var nuevo = Number(soloDigitos($('#modValor').val())) || 0;
			var columna = m.clase === 'Ingreso' ? 'Ingreso' : 'Egreso';
			var cambio = nuevo - m.valor;
			$('#modCaja').html('<strong>Caja</strong> (registro ' + m.caja.id + '): ' + columna + ' ' + pesos(m.valor) + ' del ' + escaparHtml(m.caja.fecha)
				+ ' &rarr; <strong>' + pesos(nuevo) + '</strong> del <strong>' + escaparHtml($('#modFecha').val()) + '</strong>'
				+ (cambio !== 0 ? ' <span class="badge badge-' + (cambio > 0 ? 'info' : 'warning') + '">' + (cambio > 0 ? '+' : '−') + pesos(Math.abs(cambio)) + '</span>' : ''));
		}

		function historial(filas) {
			$('#modHistorialCaja').toggleClass('d-none', !filas.length);
			var html = '';
			$.each(filas, function(i, h){
				var c = h.evento_cambios || {}, a = c.antes || {}, d = c.despues || {}, partes = [];
				if (a.valor != d.valor) partes.push('Valor ' + pesos(a.valor) + ' → ' + pesos(d.valor));
				if (a.fecha != d.fecha) partes.push('Fecha ' + escaparHtml(a.fecha) + ' → ' + escaparHtml(d.fecha));
				if (a.concepto != d.concepto) partes.push('Concepto ' + escaparHtml(a.concepto_nombre) + ' → ' + escaparHtml(d.concepto_nombre));
				if (a.tercero != d.tercero) partes.push('Tercero cambiado');
				if ((a.descripcion || '') != (d.descripcion || '')) partes.push('Observación');
				if (c.autorizado) partes.push('<span class="badge badge-warning">Autorizado</span>');
				html += '<tr><td class="text-nowrap">' + escaparHtml(String(h.evento_fecha).substring(0, 16)) + '</td><td>' + escaparHtml(h.usuario || '') + '</td>'
					+ '<td><small>' + escaparHtml(h.motivo || '') + '</small></td><td><small>' + partes.join('<br>') + '</small></td></tr>';
			});
			$('#modHistorial').html(html);
		}

		function abrir(id) {
			$.ajax({ type: 'post', url: urlBase + 'modificar_movimientos_detalle', dataType: 'json', data: { id: id } })
			.done(function(r){
				if (!r.ok) { swal('Movimiento', r.mensaje, 'warning'); return; }
				actual = r;
				var m = r.movimiento, editable = m.activo && !r.bloqueo;
				$('#modalMovTitulo').text(m.clase + (m.mayor ? ' M' : '') + ' Nº ' + m.numero + ' · ' + m.fecha);
				$('#modId').val(m.id);
				$('#modPersona').val(m.personaId);
				var opciones = '';
				$.each(r.conceptos, function(i, c){ opciones += '<option value="' + c.id + '">' + escaparHtml(c.nombre) + '</option>'; });
				//Entre negocios: su concepto no está en la lista de elegibles, se agrega fijo
				if (!r.conceptos.some(function(c){ return Number(c.id) === m.concepto; })) {
					opciones = '<option value="' + m.concepto + '">' + escaparHtml(m.conceptoNombre) + '</option>' + opciones;
				}
				$('#modConcepto').html(opciones).val(m.concepto);
				$('#modCedula').val(m.cedula || '');
				$('#modTerceroNombre').text(m.tercero || '');
				$('#modValor').val(Math.round(m.valor).toLocaleString('es-CO'));
				$('#modFecha').val(m.fecha).attr({ min: r.fechaMin, max: r.fechaMax });
				$('#modRango').text('Permitido: ' + r.fechaMin + ' a ' + r.fechaMax);
				$('#modObs').val(m.obs || '');
				$('#modMotivo').val('');
				$('#modAutorizar').prop('checked', false);
				$('#modAutorizarGrupo, #modAvisos').addClass('d-none');
				$('#movBloqueo').toggleClass('d-none', editable).text(!m.activo ? 'Movimiento anulado: solo se puede consultar.' : (r.bloqueo ? 'No se puede modificar: ' + r.bloqueo + '.' : ''));
				$('#formModMov :input').not('[data-dismiss]').prop('disabled', !editable);
				$('#modConcepto, #modValor, #modFecha').prop('disabled', !editable || m.entreNegocios);
				$('#btnGuardarMov').toggleClass('d-none', !editable);
				$('#modImprimir').attr('href', r.imprimir);
				historial(r.historial || []);
				resumenCaja();
				$('#modalMovimiento').modal('show');
			})
			.fail(function(){ swal('Error', 'No se pudo abrir el movimiento.', 'error'); });
		}
		$('#tablaMovimientos').on('click', '.btn-abrir-mov', function(){ abrir($(this).data('id')); });
		$('#modValor').on('input', function(){
			var d = soloDigitos(this.value);
			this.value = d ? Number(d).toLocaleString('es-CO') : '';
			resumenCaja();
		});
		$('#modFecha').on('change', resumenCaja);
		$('#formModMov').on('input change', 'input, select', function(e){
			if (e.target.id !== 'modAutorizar') $('#modAutorizarGrupo, #modAvisos').addClass('d-none');
		});

		// Tercero por documento
		function buscarTercero() {
			var cedula = $.trim($('#modCedula').val());
			if (!cedula) return;
			$.ajax({ type: 'post', url: urlBase + 'modificar_movimientos_tercero', dataType: 'json', data: { cedula: cedula } })
			.done(function(r){
				if (r.ok) { $('#modPersona').val(r.personaId); $('#modTerceroNombre').text(r.nombre); }
				else { $('#modPersona').val(''); $('#modTerceroNombre').text(r.mensaje); }
			});
		}
		$('#btnTercero').on('click', buscarTercero);
		$('#modCedula').on('change', buscarTercero).on('keydown', function(e){ if (e.key === 'Enter') { e.preventDefault(); buscarTercero(); } });

		// ---------------------------------------------------------------- guardar
		$('#formModMov').on('submit', function(e){
			e.preventDefault();
			if (guardando || !actual) return;
			if (!$('#modPersona').val()) { swal('Tercero', 'Busque el tercero por su documento.', 'warning'); return; }
			if ($.trim($('#modMotivo').val()).length < 10) { swal('Motivo', 'Escriba el motivo de la modificación (mínimo 10 caracteres).', 'warning'); $('#modMotivo').focus(); return; }
			var datos = {
				id: $('#modId').val(), concepto: $('#modConcepto').val(), personaId: $('#modPersona').val(),
				valor: soloDigitos($('#modValor').val()), fecha: $('#modFecha').val(), obs: $('#modObs').val(),
				motivo: $('#modMotivo').val(), autorizar: $('#modAutorizar').is(':checked') ? '1' : '0'
			};
			swal({ title: '¿Guardar la corrección?', text: 'El movimiento y su registro de caja quedarán con los datos nuevos. Queda registrado con su usuario y el motivo.',
				icon: 'warning', buttons: ['Cancelar', 'Guardar'] })
			.then(function(ok){
				if (!ok) return;
				guardando = true;
				var boton = $('#btnGuardarMov').prop('disabled', true);
				$.ajax({ type: 'post', url: urlBase + 'modificar_movimientos_guardar', dataType: 'json', data: datos })
				.done(function(r){
					if (r.ok) {
						$('#modalMovimiento').modal('hide');
						swal({ title: '¡Listo!', text: 'Movimiento modificado. ¿Desea reimprimir el comprobante?', icon: 'success', buttons: ['No', 'Imprimir'] })
						.then(function(imprimir){ if (imprimir) window.open(r.imprimir, '_blank', 'noopener'); buscar(); });
						return;
					}
					if (r.codigo === 'requiere_autorizacion') {
						var lista = '<strong>Atención:</strong><ul class="mb-0">';
						$.each(r.avisos || [], function(i, a){ lista += '<li>' + escaparHtml(a.texto) + '</li>'; });
						$('#modAvisos').html(lista + '</ul>' + (r.puedeAutorizar ? '' : '<p class="mb-0 mt-1">' + escaparHtml(r.mensaje) + '</p>')).removeClass('d-none');
						$('#modAutorizarGrupo').toggleClass('d-none', !r.puedeAutorizar);
						swal('Requiere autorización', r.mensaje, 'warning');
						return;
					}
					swal('No se guardó', r.mensaje || 'Revise los datos.', 'warning');
				})
				.fail(function(x){ swal('Error', x.status === 403 ? 'No tiene permiso.' : 'No se pudo guardar.', 'error'); })
				.always(function(){ guardando = false; boton.prop('disabled', false); });
			});
		});
	});
</script>
