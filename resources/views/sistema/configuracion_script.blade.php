{{-- sistema/V_Script_Configuracion (Proyectodiamantes 3.9.0), convertida literal. --}}
	<!--
		Opciones > Centro de Configuración (V_Configuracion.php). Comportamiento:
		  - Ajustes: habilita "Guardar" solo si algo cambió frente al valor guardado (data-original); Restablecer
		    pone el valor por defecto (data-defecto); confirma con la lista antes → después y envía
		    POST configuracion_guardar {ajuste[clave], motivo}; los errores se marcan en su campo.
		  - Plantilla del aviso: contador, chips que insertan {variables} donde está el cursor y vista previa
		    (POST configuracion_vista_previa) con dos contratos de ejemplo.
		  - Actualizar estado: GET configuracion_estado y vuelve a pintar las tarjetas del panel.
		  - Parámetros de vencidos: Editar lleva la fila al formulario; Guardar (configuracion_vencidos_guardar) y
		    Activar/Desactivar con confirmación (configuracion_vencidos_activo); los cruces los rechaza el servidor.
		  - Avisa si se sale de la página con cambios sin guardar.
		El token CSRF lo agrega assets/js/seguridad.js a todo AJAX de jQuery.
	-->
	<script nonce="{!! csp_nonce() !!}">
	(function ($) {
		'use strict';
		var URL_GUARDAR = '{!! base_url('configuracion_guardar') !!}';
		var URL_PREVIA  = '{!! base_url('configuracion_vista_previa') !!}';
		var URL_ESTADO  = '{!! base_url('configuracion_estado') !!}';
		var URL_VENC_GUARDAR = '{!! base_url('configuracion_vencidos_guardar') !!}';
		var URL_VENC_ACTIVO  = '{!! base_url('configuracion_vencidos_activo') !!}';
		var URL_CONC_GUARDAR = '{!! base_url('configuracion_conceptos_guardar') !!}';
		var URL_CONC_ACTIVO  = '{!! base_url('configuracion_conceptos_activo') !!}';
		var NIVELES = {
			error: ['danger', 'Urgente'], aviso: ['warning', 'Revisar'], ok: ['success', 'Correcto'], info: ['info', 'Información']
		};
		var ORDEN = { error: 0, aviso: 1, info: 2, ok: 3 };
		var guardado = false; //true al guardar: la recarga no pregunta por cambios sin guardar

		/* Texto seguro para insertar como HTML. */
		function esc(t) {
			return $('<div>').text(t === null || t === undefined ? '' : String(t)).html();
		}

		/* Valor actual del campo de un ajuste (los sí/no como '1'/'0'). */
		function valorDe($a) {
			var $c = $a.find('.cfg-campo');
			return $a.attr('data-tipo') === 'booleano' ? ($c.prop('checked') ? '1' : '0') : String($c.val());
		}

		/* Pone un valor en el campo de un ajuste. */
		function poner($a, v) {
			var $c = $a.find('.cfg-campo');
			if ($a.attr('data-tipo') === 'booleano') {
				$c.prop('checked', v === '1');
			} else {
				$c.val(v);
			}
			$c.trigger('input');
		}

		/* Ajustes que cambiaron en un formulario; actualiza Guardar y Restablecer. */
		function revisar($form) {
			var cambios = [];
			$form.find('.cfg-ajuste').each(function () {
				var $a = $(this);
				var v = valorDe($a);
				if (v !== $a.attr('data-original')) {
					cambios.push({ clave: $a.attr('data-clave'), nombre: $a.attr('data-nombre'), antes: $a.attr('data-original'), despues: v });
				}
				$a.find('.cfg-restablecer').prop('hidden', v === $a.attr('data-defecto'));
			});
			$form.find('.cfg-guardar').prop('disabled', cambios.length === 0);
			return cambios;
		}

		/* Texto corto para la confirmación. */
		function corto(t) {
			t = t === '' ? '(vacío)' : (t === '1' ? 'Sí' : (t === '0' ? '0 / No' : t));
			return t.length > 70 ? t.slice(0, 69) + '…' : t;
		}

		/* Contador de caracteres de las plantillas y vista previa (con espera de 400 ms). */
		var esperaPrevia = null;
		function vistaPrevia($a) {
			var $caja = $a.find('.cfg-ejemplos');
			if ( ! $caja.length) {
				return;
			}
			clearTimeout(esperaPrevia);
			esperaPrevia = setTimeout(function () {
				$.ajax({ type: 'POST', url: URL_PREVIA, dataType: 'json', data: { plantilla: valorDe($a) } }).done(function (r) {
					if ( ! r.ok) {
						$caja.html('<span class="text-danger">' + esc(r.mensaje) + '</span>');
						return;
					}
					var html = '';
					$.each(r.ejemplos, function (i, e) {
						var sms = e.caracteres <= 160 ? 1 : Math.ceil(e.caracteres / 153);
						html += '<p class="mb-2"><strong>' + esc(e.titulo) + '</strong> · ' + e.caracteres + ' caracteres (' + sms + ' SMS)<br>' + esc(e.texto) + '</p>';
					});
					$caja.html(html);
				}).fail(function () {
					$caja.html('<span class="text-danger">No se pudo armar la vista previa.</span>');
				});
			}, 400);
		}

		$(document).on('input change', '.cfg-campo', function () {
			var $a = $(this).closest('.cfg-ajuste');
			$a.find('.cfg-campo').removeClass('is-invalid');
			$a.find('.cfg-error').text('');
			$a.find('.cfg-contador').text(valorDe($a).length);
			if ($a.attr('data-tipo') === 'plantilla') {
				vistaPrevia($a);
			}
			revisar($(this).closest('form'));
		});

		//Chips de variables: insertan {variable} donde está el cursor de la plantilla
		$(document).on('click', '.cfg-variable', function () {
			var $c = $(this).closest('.cfg-ajuste').find('.cfg-campo');
			var el = $c.get(0);
			var v = $(this).attr('data-variable');
			var ini = el.selectionStart || 0;
			var fin = el.selectionEnd || 0;
			el.value = el.value.slice(0, ini) + v + el.value.slice(fin);
			el.focus();
			el.setSelectionRange(ini + v.length, ini + v.length);
			$c.trigger('input');
		});

		//Restablecer: valor por defecto (se guarda con el botón Guardar del grupo)
		$(document).on('click', '.cfg-restablecer', function () {
			var $a = $(this).closest('.cfg-ajuste');
			poner($a, $a.attr('data-defecto'));
			$a.find('.cfg-campo').focus();
		});

		//Guardar un grupo: confirmación con antes → después y envío
		$(document).on('submit', '.cfg-form', function (e) {
			e.preventDefault();
			var $form = $(this);
			var cambios = revisar($form);
			if ( ! cambios.length) {
				return;
			}
			var datos = { motivo: $form.find('.cfg-motivo').val() || '' };
			var lineas = [];
			$.each(cambios, function (i, c) {
				datos['ajuste[' + c.clave + ']'] = c.despues;
				lineas.push('• ' + c.nombre + ': ' + corto(c.antes) + ' → ' + corto(c.despues));
			});
			swal({
				title: cambios.length === 1 ? '¿Guardar el ajuste?' : '¿Guardar ' + cambios.length + ' ajustes?',
				text: lineas.join('\n') + '\n\nSe aplica desde la próxima pantalla que se abra y queda en el historial y en Eventos.',
				icon: 'warning',
				buttons: ['Cancelar', 'Guardar']
			}).then(function (si) {
				if ( ! si) {
					return;
				}
				var $btn = $form.find('.cfg-guardar').prop('disabled', true).addClass('dl-cargando');
				$.ajax({ type: 'POST', url: URL_GUARDAR, dataType: 'json', data: datos }).done(function (r) {
					if (r.ok) {
						try { window.sessionStorage.setItem('cfg.aviso', r.mensaje); } catch (x) { /* sin almacenamiento */ }
						guardado = true;
						window.location.hash = '#cfg-grupo-' + $form.attr('data-grupo');
						window.location.reload();
						return;
					}
					$.each(r.errores || {}, function (clave, texto) {
						var $a = $form.find('.cfg-ajuste[data-clave="' + clave + '"]');
						$a.find('.cfg-campo').addClass('is-invalid');
						$a.find('.cfg-error').text(texto);
					});
					swal('No se guardó', r.mensaje || 'Revise los valores marcados.', 'error');
					$btn.removeClass('dl-cargando');
					revisar($form);
				}).fail(function (x) {
					swal('No se guardó', x.status === 403 ? 'No tiene permiso para modificar la configuración.' : 'Sin conexión con el servidor. Intente de nuevo.', 'error');
					$btn.removeClass('dl-cargando');
					revisar($form);
				});
			});
		});

		/* Pinta las tarjetas del panel de estado (Actualizar estado). */
		function pintarEstado(r) {
			var items = r.items.slice().sort(function (a, b) { return ORDEN[a.nivel] - ORDEN[b.nivel]; });
			var html = '';
			$.each(items, function (i, it) {
				var n = NIVELES[it.nivel];
				html += '<div class="col-xl-4 col-md-6 d-flex mb-3"><article class="card dl-info w-100" data-tono="' + n[0] + '" data-item="' + esc(it.id) + '" data-nivel="' + it.nivel + '">'
					+ '<div class="card-body d-flex flex-column"><div class="dl-info-cab"><span class="dl-kpi-icono" aria-hidden="true"><i class="' + esc(it.icono) + '"></i></span>'
					+ '<div><h3 class="dl-info-titulo">' + esc(it.titulo) + '</h3><p class="dl-info-sub"><span class="badge badge-' + n[0] + '">' + n[1] + '</span></p></div></div>'
					+ '<p class="mb-1 font-weight-bold cfg-valor">' + esc(it.valor) + '</p><p class="small text-muted flex-grow-1 cfg-detalle">' + esc(it.detalle) + '</p>'
					+ (it.url ? '<a class="btn btn-sm btn-secondary align-self-start" href="' + esc(it.url) + '"><i class="fa fa-arrow-right" aria-hidden="true"></i> ' + esc(it.enlace) + '</a>'
						: '<span class="small text-muted">' + esc(it.enlace) + ' (sin permiso)</span>')
					+ '</div></article></div>';
			});
			$('#cfg-items').html(html);
			$.each(r.cuenta, function (nivel, cant) {
				$('#cfg-cuenta-' + nivel).text(cant);
			});
			$('#cfg-estado-hora').text('actualizado a las ' + r.hora);
		}
		$('#cfgActualizar').on('click', function () {
			var $b = $(this).prop('disabled', true).addClass('dl-cargando');
			$.ajax({ type: 'GET', url: URL_ESTADO, dataType: 'json' }).done(function (r) {
				pintarEstado(r);
				if (window.dlAviso) {
					window.dlAviso({ tipo: 'info', titulo: 'Panel de estado', texto: 'Actualizado a las ' + r.hora + '.', ms: 3000 });
				}
			}).fail(function () {
				swal('Sin conexión', 'No se pudo actualizar el panel de estado.', 'error');
			}).always(function () {
				$b.prop('disabled', false).removeClass('dl-cargando');
			});
		});

		/* Parámetros de vencidos: guarda o activa/desactiva por AJAX y recarga en la sección con el aviso. */
		function vencidos(url, datos, $btn, ancla) {
			$btn.prop('disabled', true).addClass('dl-cargando');
			$.ajax({ type: 'POST', url: url, dataType: 'json', data: datos }).done(function (r) {
				if (r.ok) {
					try { window.sessionStorage.setItem('cfg.aviso', r.mensaje); } catch (x) { /* sin almacenamiento */ }
					guardado = true;
					window.location.hash = ancla || '#cfg-vencidos';
					window.location.reload();
					return;
				}
				swal('No se guardó', r.mensaje || 'Revise la regla.', 'error');
			}).fail(function (x) {
				swal('No se guardó', x.status === 403 ? 'No tiene permiso para modificar la configuración.' : 'Sin conexión con el servidor. Intente de nuevo.', 'error');
			}).always(function () {
				$btn.prop('disabled', false).removeClass('dl-cargando');
			});
		}
		//Conceptos de remate: editar, guardar y activar/desactivar (mismo envío que las reglas de vencidos)
		$(document).on('click', '.cfg-conc-editar', function () {
			var $tr = $(this).closest('tr');
			$('#cfg-conc-id').val($tr.attr('data-id'));
			$('#cfg-conc-nombre').val($tr.attr('data-nombre'));
			$('#cfg-conc-orden').val($tr.attr('data-orden'));
			$('#cfg-conc-titulo').text('Editar concepto');
			$('#cfg-conc-cancelar').prop('hidden', false);
			$('#cfg-conc-nombre').focus();
		});
		$('#cfg-conc-cancelar').on('click', function () {
			$('#cfg-conc-id').val('0');
			$('#cfg-conc-nombre').val('');
			$('#cfg-conc-titulo').text('Agregar concepto');
			$(this).prop('hidden', true);
		});
		$('#cfg-form-conceptos').on('submit', function (e) {
			e.preventDefault();
			vencidos(URL_CONC_GUARDAR, { id: $('#cfg-conc-id').val(), nombre: $('#cfg-conc-nombre').val(), orden: $('#cfg-conc-orden').val() },
				$('#cfg-conc-guardar'), '#cfg-conceptos');
		});
		$(document).on('click', '.cfg-conc-activo', function () {
			var $b = $(this);
			vencidos(URL_CONC_ACTIVO, { id: $b.closest('tr').attr('data-id'), activo: $b.attr('data-activo') }, $b, '#cfg-conceptos');
		});

		//Editar: lleva la fila al formulario
		$(document).on('click', '.cfg-venc-editar', function () {
			var $tr = $(this).closest('tr');
			$('#cfg-venc-id').val($tr.attr('data-id'));
			$('#cfg-venc-tipo').val($tr.attr('data-tipo'));
			$('#cfg-venc-desde').val($tr.attr('data-desde'));
			$('#cfg-venc-hasta').val($tr.attr('data-hasta'));
			$('#cfg-venc-meses').val($tr.attr('data-meses'));
			$('#cfg-venc-titulo').text('Editar regla N° ' + $tr.attr('data-id'));
			$('#cfg-venc-cancelar').prop('hidden', false);
			$('#cfg-venc-desde').focus();
		});
		$('#cfg-venc-cancelar').on('click', function () {
			$('#cfg-venc-id').val('0');
			$('#cfg-venc-titulo').text('Agregar regla');
			$(this).prop('hidden', true);
		});
		$('#cfg-form-vencidos').on('submit', function (e) {
			e.preventDefault();
			vencidos(URL_VENC_GUARDAR, { id: $('#cfg-venc-id').val(), tipo: $('#cfg-venc-tipo').val(), desde: $('#cfg-venc-desde').val(),
				hasta: $('#cfg-venc-hasta').val(), meses: $('#cfg-venc-meses').val() }, $('#cfg-venc-guardar'));
		});
		//Activar / desactivar con confirmación (desactivar saca esos contratos del Proceso de Remate)
		$(document).on('click', '.cfg-venc-activo', function () {
			var $b = $(this);
			var activar = $b.attr('data-activo') === '1';
			swal({
				title: activar ? '¿Activar la regla?' : '¿Desactivar la regla?',
				text: activar ? 'Proceso de Remate volverá a usarla.' : 'Proceso de Remate, los informes y los mensajes de vencidos dejarán de usarla. Queda guardada para activarla de nuevo.',
				icon: 'warning',
				buttons: ['Cancelar', activar ? 'Activar' : 'Desactivar']
			}).then(function (si) {
				if (si) {
					vencidos(URL_VENC_ACTIVO, { id: $b.closest('tr').attr('data-id'), activo: activar ? '1' : '0' }, $b);
				}
			});
		});

		//Cambios sin guardar al salir de la página
		$(window).on('beforeunload', function () {
			if (guardado) {
				return;
			}
			var pendientes = 0;
			$('.cfg-form').each(function () { pendientes += revisar($(this)).length; });
			if (pendientes) {
				return 'Hay ajustes sin guardar.';
			}
		});

		//Al abrir: pestaña de la dirección (#cfg-grupo-x), aviso del guardado anterior y vistas previas
		$(function () {
			if (/^#cfg-grupo-[a-z_]+$/.test(window.location.hash)) {
				$('#cfg-pestanas a[href="' + window.location.hash + '"]').tab('show');
			}
			var aviso = null;
			try { aviso = window.sessionStorage.getItem('cfg.aviso'); window.sessionStorage.removeItem('cfg.aviso'); } catch (x) { /* sin almacenamiento */ }
			if (aviso && window.dlAviso) {
				window.dlAviso({ tipo: 'exito', titulo: 'Centro de Configuración', texto: aviso });
			}
			$('.cfg-ajuste[data-tipo="plantilla"]').each(function () { vistaPrevia($(this)); });
			$('.cfg-form').each(function () { revisar($(this)); });
		});
	})(jQuery);
	</script>
</body>
</html>
