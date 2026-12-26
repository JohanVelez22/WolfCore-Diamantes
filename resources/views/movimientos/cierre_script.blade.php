{{-- movimientos/V_Script_Cierre_Caja (Proyectodiamantes 3.9.0), convertida literal. --}}
<script nonce="{!! csp_nonce() !!}">
	/*
	 * Cierre de Caja: suma el arqueo mientras se escribe (subtotal por denominación, contado y
	 * diferencia contra el efectivo esperado), guarda con cierre_caja_guardar y reabre (permiso
	 * 108) con cierre_caja_reabrir. El servidor recalcula todas las cifras del sistema.
	 */
	$(document).ready(function(){
		var urlBase = base_url();
		function pesos(v) { return '$ ' + Math.round(Number(v) || 0).toLocaleString('es-CO'); }
		function digitos(v) { return String(v || '').replace(/[^0-9]/g, ''); }
		var esperado = Number($('#ccEsperado').data('esperado')) || 0;

		function recalcular() {
			var total = 0;
			$('.cc-cantidad').each(function(){
				var sub = (Number(digitos(this.value)) || 0) * Number($(this).data('valor'));
				total += sub;
				$(this).closest('tr').find('.cc-subtotal').text(pesos(sub));
			});
			total += Number(digitos($('#ccOtros').val())) || 0;
			var dif = total - esperado;
			$('#ccContado').text(pesos(total));
			var etiqueta = Math.abs(dif) < 1 ? '<span class="badge badge-success">Cuadrada</span>'
				: (dif > 0 ? '<span class="badge badge-info">Sobrante</span>' : '<span class="badge badge-danger">Faltante</span>');
			$('#ccDiferencia').html(etiqueta + ' ' + (dif < 0 ? '−' : '') + pesos(Math.abs(dif)));
			avisoObservacion(dif);
			return { total: total, dif: dif };
		}
		/* WCD-UX-001: con diferencia, avisa antes de guardar que la observación pide mínimo 10 caracteres y cuántos lleva. */
		function longitudMotivo(valor) {
			return Array.from(String(valor || '').replace(/\s+/gu, ' ').trim().toUpperCase()).length;
		}
		function avisoObservacion(dif) {
			var obs = $('#ccObservacion'), estado = $('#ccObsEstado');
			if (!obs.length) return;
			// WCD-UX-004: contar el texto útil como lo recibe el controlador, sin contar dos veces un carácter Unicode.
			var largo = longitudMotivo(obs.val());
			if (Math.abs(dif) < 1) {
				obs[0].setCustomValidity('');
				obs.removeClass('is-invalid is-valid').removeAttr('aria-required aria-invalid');
				estado.addClass('d-none').text('');
				return;
			}
			var falta = largo < 10;
			obs[0].setCustomValidity(falta ? 'Explique la diferencia con al menos 10 caracteres. Los espacios seguidos cuentan como uno.' : '');
			obs.attr({'aria-required': 'true', 'aria-invalid': String(falta)}).toggleClass('is-invalid', falta).toggleClass('is-valid', !falta);
			estado.removeClass('d-none text-danger text-success').addClass(falta ? 'text-danger' : 'text-success')
				.text(falta ? 'Hay una diferencia de ' + (dif < 0 ? '−' : '') + pesos(Math.abs(dif)) + ': explique en la observación con al menos 10 caracteres (lleva ' + largo + ').'
					: 'Observación suficiente (' + largo + ' caracteres).');
		}
		// Las tablas de cierre solo necesitan una parada de teclado cuando tienen desplazamiento.
		var tablas = $('#formFechaCierre').closest('.container-fluid').find('.table-responsive');
		function actualizarAccesoTablas() {
			tablas.each(function() {
				var nombre = $(this).closest('.card').find('.card-header').first().text().trim();
				if (this.scrollWidth > this.clientWidth && nombre) {
					$(this).attr({tabindex: '0', role: 'region', 'aria-label': nombre});
				} else {
					$(this).removeAttr('tabindex role aria-label');
				}
			});
		}
		actualizarAccesoTablas();
		if (window.ResizeObserver) {
			var observadorTablas = new ResizeObserver(actualizarAccesoTablas);
			tablas.each(function() { observadorTablas.observe(this); });
		} else {
			$(window).on('resize', actualizarAccesoTablas);
		}
		$('#formArqueo').on('input', '#ccObservacion', function(){ recalcular(); });
		$('#formArqueo').on('input', '.cc-cantidad, #ccOtros', function(){
			if (this.id === 'ccOtros') { var d = digitos(this.value); this.value = d ? Number(d).toLocaleString('es-CO') : ''; }
			recalcular();
		});
		if ($('#formArqueo').length) recalcular();

		$('#formArqueo').on('submit', function(e){
			e.preventDefault();
			var c = recalcular();
			if (Math.abs(c.dif) >= 1 && longitudMotivo($('#ccObservacion').val()) < 10) {
				swal('Observación', 'Hay una diferencia de ' + pesos(c.dif) + ': explique en la observación (mínimo 10 caracteres).', 'warning');
				$('#ccObservacion').focus();
				return;
			}
			swal({ title: '¿Cerrar la caja?', text: 'Contado ' + pesos(c.total) + ' · esperado ' + pesos(esperado) + '. Después del cierre no se podrán corregir movimientos de este día.',
				icon: 'warning', buttons: ['Cancelar', 'Cerrar caja'] })
			.then(function(ok){
				if (!ok) return;
				enviarCierre({});
			});
		});

		function enviarCierre(extra) {
			var boton = $('#btnCerrarCaja').prop('disabled', true);
			var datos = $('#formArqueo').serializeArray();
			$.each(datos, function(i, d){ if (d.name === 'otros') d.value = digitos(d.value); });
			$.each(extra, function(k, v){ datos.push({ name: k, value: v }); });
			$.ajax({ type: 'post', url: urlBase + 'cierre_caja_guardar', dataType: 'json', data: $.param(datos) })
			.done(function(r){
				if (r.ok) {
					swal({ title: r.aviso ? 'Cierre pendiente de aprobación' : '¡Caja cerrada!', text: (r.aviso ? r.aviso + ' ' : '') + '¿Desea imprimir el comprobante del cierre?', icon: r.aviso ? 'info' : 'success', buttons: ['No', 'Imprimir'] })
					.then(function(imp){ if (imp) window.open(r.imprimir, '_blank', 'noopener'); location.reload(); });
				} else if (r.codigo === 'fotos') {
					boton.prop('disabled', false);
					avisoFotos(r);
				} else {
					swal('No se cerró', r.mensaje, 'warning');
					boton.prop('disabled', false);
				}
			})
			.fail(function(x){
				var r = x.responseJSON || {};
				swal('Error', r.mensaje || 'No se pudo cerrar la caja.', 'error');
				boton.prop('disabled', false);
			});
		}

		/* P-3: compras del día sin fotos. Lista con enlace para subirlas; un administrador puede autorizar con motivo. */
		function avisoFotos(r) {
			var esc = function(t){ return $('<div>').text(t == null ? '' : String(t)).html(); };
			var caja = document.createElement('div');
			caja.className = 'text-left';
			caja.innerHTML = '<p class="mb-2">' + esc(r.mensaje) + '</p><ul class="mb-2 pl-3">'
				+ $.map(r.sinFotos || [], function(c){
					return '<li>Contrato <b>' + esc(c.contrato) + '</b> (' + esc(c.tipo) + '): ' + esc(c.fotos) + ' foto(s) · '
						+ '<a href="' + urlBase + 'subir_imagenes?idCompra=' + encodeURIComponent(c.id) + '" target="_blank" rel="noopener">Subir fotos</a></li>';
				}).join('') + '</ul>'
				+ (r.puedeAutorizar ? '<label for="ccMotivoFotos" class="mb-1">Autorizar el cierre sin las fotos: motivo (mínimo 10 caracteres)</label>'
					+ '<textarea id="ccMotivoFotos" class="form-control" rows="2" maxlength="300"></textarea>' : '<p class="mb-0 text-muted">Solo un administrador puede autorizar el cierre sin las fotos.</p>');
			swal({ title: 'Faltan fotos', content: caja, icon: 'warning',
				buttons: r.puedeAutorizar ? ['Volver', { text: 'Autorizar y cerrar', closeModal: true }] : ['Entendido', false] })
			.then(function(ok){
				if (!ok || !r.puedeAutorizar) return;
				enviarCierre({ autorizar_fotos: '1', motivo_fotos: $.trim($('#ccMotivoFotos').val()) });
			});
		}

		$('#btnReabrir').on('click', function(){
			var id = $(this).data('id');
			swal({ title: 'Reabrir el cierre', text: 'Escriba el motivo (mínimo 10 caracteres):', content: 'input', buttons: ['Cancelar', 'Reabrir'] })
			.then(function(motivo){
				if (motivo === null || motivo === undefined) return;
				if (longitudMotivo(motivo) < 10) { swal('Motivo', 'Escriba el motivo (mínimo 10 caracteres).', 'warning'); return; }
				$.ajax({ type: 'post', url: urlBase + 'cierre_caja_reabrir', dataType: 'json', data: { id: id, motivo: motivo } })
				.done(function(r){
					swal({ title: r.ok ? 'Cierre reabierto' : 'No se reabrió', text: r.mensaje, icon: r.ok ? 'success' : 'warning' })
					.then(function(){ if (r.ok) location.reload(); });
				})
				.fail(function(){ swal('Error', 'No se pudo reabrir.', 'error'); });
			});
		});
	});
</script>
</body>
</html>
