{{-- compras/V_Script_Compras de CodeIgniter (referencia): scripts comunes de las pantallas de compras.
     Necesita $sesion (SesionCi) definido por la vista que lo incluye. --}}
<!--SCRIPTS VISTAS DE COMPRAS-->
<script nonce="{!! csp_nonce() !!}">
	//Verificar Numero de compra
	function consultarNumeroCompra(numeroCompra) {
		var tipoCompra = $("#tipo_compra").val();
		if (numeroCompra.length >= 3) {
			var consulta = $.ajax({
				type: 'POST',
				url: base_url('misc/C_GlobalMisc/consultarNumeroCompra'),
				data: { compra: numeroCompra, tipo: tipoCompra },
				dataType: 'JSON'
			});
			consulta.done(function (data) {
				if (data != undefined) {
					swal('Número ya usado', 'La compra número ' + data.compra_compra + ' ya ha sido ingresada el ' + data.compra_fechaco + ' por $' + numberFormat(data.compra_valactual, 0) + '. Verifique el número.', 'info');
					$("#numero").val('');
				}
			});
			consulta.fail(function (data) {
				$('#sweet_alert').html('');
				return false;
			});
		}
	}
	$(document).ready(function () {
		if (typeof estado !== 'undefined' && estado == 'ERROR') {
			swal('La venta no se realizó', 'El precio de venta es menor que el mínimo fijado por la administración. Suba el valor o pida autorización.', 'warning')
		}
		if (typeof estado2 !== 'undefined' && estado2 == 'exito') {
			swal('¡Modificado!', 'La modificación se guardó correctamente.', 'success')
		}
		if ($('#subgrupo1').length) { SubGrupo.ajaxSubgrupo('{!! base_url() !!}consultar_subgrupo', 1, 3, 47); }
		//La búsqueda del cliente por cédula la hace consultaClientes.js (ruta consultarCliente);
		//aquí se llamaba además a 'consultar_clientes', una ruta que no existe (404 en cada búsqueda).
		$(function () {
			$('#tablaArticulos >tbody >tr >td >input').keyup(function () {
				recalcularValorTotal();
			});
		});
	});
	$(document).on('change', '#idEstado', function (event) {
		var estado = $(this).val();
		if (estado > 0) {
			Ciudad.ajaxCiudad('{!! base_url() !!}consultar_ciudad', estado);
		}
	});


	function agregarFila(tipoCompra) {
		document.onkeypress = function (e) {
			var key = e.which || e.keyCode;
			if (key == '13') {
				agregarArticulo(tipoCompra);
			}
		};
	}
	$(function () {
		$(document).on('click', '#Agregar', function (event) {
			event.preventDefault();
			agregarArticulo();
		});
		// Al agregar, se sigue escribiendo en el artículo nuevo
		$(document).on('click', '.dl-agregar-articulo button', function () {
			setTimeout(function () {
				var fila = $('#tablaArticulos > tbody > tr').last();
				if (!fila.length) { return; }
				fila.find('[name^="Grupo_Articulo"]').focus();
				fila[0].scrollIntoView({ block: 'nearest' });
			}, 60);
		});
	});

	/* Reconteo de artículos y dinero (WCD-UX-015). Va aquí y no en diamond.js para que valga aunque el navegador o la
	 * instalación conserven un diamond.js anterior. Siempre se recalcula desde las filas que hay en la pantalla. */
	var conteoArticulos = (function () {
		var CAMPOS = [['Grupo', 'el grupo'], ['Subgrupo', 'el subgrupo'], ['Detalle', 'el detalle'], ['Precioso', 'el peso estimado'], ['Peso', 'el peso real'], ['Valor', 'el valor'], ['ValorMinimo', 'el valor de venta']];
		var ultimo = '';

		function pesos(texto) { return parseInt(String(texto || '').replace(/[^0-9]/g, ''), 10) || 0; }
		function campo(fila, nombre) { return $(fila).find('[name^="' + (nombre === 'Precioso' ? 'Precioso_Oro' : nombre + '_Articulo') + '"]'); }
		function filas() { return $('#tablaArticulos > tbody > tr, #bodyDetallesCompra > tr').filter(function () { return campo(this, 'Valor').length > 0; }); }

		/**
		 * WCD-FIX-055: un subgrupo que lleva peso siempre lo pide. Al salir del grupo o del subgrupo antes de que llegaran sus listas, o
		 * al pasar de «Agregar» directo al detalle, los pesos quedaban bloqueados con «oro» elegido: el artículo se guardaba sin peso y sin
		 * pedir la aprobación del valor sugerido (R-015). Solo habilita; quien bloquea sigue siendo quitarPeso() y habilitarPeso().
		 */
		function pedirPesos() {
			$('#tablaArticulos > tbody > tr').each(function () {
				if (String(campo(this, 'Grupo').val()) !== '3' || !subgrupoLlevaPeso(campo(this, 'Subgrupo').val())) { return; } // Al cambiar de grupo, el subgrupo anterior sigue puesto hasta que llega su lista
				campo(this, 'Precioso').add(campo(this, 'Peso')).filter(':disabled').prop({ disabled: false, required: true });
			});
		}

		/** Lo que le falta a una fila; un peso deshabilitado no se pide en ese subgrupo. */
		function faltantes(fila) {
			return CAMPOS.filter(function (c) {
				var control = campo(fila, c[0]);
				if (!control.length || (control.prop('disabled') && c[0] !== 'Valor')) { return false; }
				if (c[0] === 'Valor') { return pesos(control.val()) <= 0; }
				var valor = $.trim(control.val() || '');
				return valor === '' || (c[0] === 'Subgrupo' && valor === '0');
			});
		}

		function leer() {
			var modificar = $('#bodyDetallesCompra').length > 0;
			var datos = { cantidad: 0, total: 0, incompletos: [], quitados: 0 };
			filas().each(function (i) {
				var valor = pesos(campo(this, 'Valor').val());
				if (modificar && valor === 0) { datos.quitados++; return; } // En Modificar, $0 en una fila marcada es quitar el artículo
				datos.cantidad++;
				datos.total += valor;
				var falta = modificar ? [] : faltantes(this);
				if (falta.length) { datos.incompletos.push({ numero: i + 1, falta: falta.map(function (c) { return c[1]; }) }); }
			});
			return datos;
		}

		/** Deja las filas con números seguidos: con un hueco o un número repetido el servidor recibía menos artículos. */
		function renumerar() {
			var lista = $('#tablaArticulos > tbody > tr');
			lista.each(function (i) {
				var nuevo = i + 1;
				$(this).children('td').first().text(nuevo);
				$(this).find('*').each(function () {
					var control = this;
					['name', 'id'].forEach(function (a) {
						var actual = control.getAttribute(a) || '';
						if (/^(Grupo_|Subgrupo_|Detalle_|Peso_|Valor_|ValorMinimo_)Articulo\d+$|^Precioso_Oro\d+$|^(grupo|subgrupo|detalle|peso|precioso|valor|valorMinimo)\d+$/.test(actual)) { control.setAttribute(a, actual.replace(/\d+$/, nuevo)); }
					});
					var etiqueta = control.getAttribute('aria-label') || '';
					if (/artículo \d+$/.test(etiqueta)) { control.setAttribute('aria-label', etiqueta.replace(/\d+$/, nuevo)); }
					['data-dl-blur', 'data-dl-change'].forEach(function (a) {
						var accion = control.getAttribute(a) || '';
						if (/^(habilitarPeso|consultarSubgrupo|quitarPeso|validarPreciosoVsPeso)\(\d+\)$/.test(accion)) { control.setAttribute(a, accion.replace(/\d+/, nuevo)); }
					});
				});
			});
			$('#TotalFilas').val(lista.length > 1 ? lista.length : '');
		}

		/** Todas las filas se pueden quitar (la primera no traía botón) y Agregar queda debajo de la lista (WCD-UX-016). */
		function preparar() {
			var tabla = $('#tablaArticulos');
			if (!tabla.length) { return; }
			var agregar = tabla.find('> thead button');
			if (agregar.length) {
				agregar.removeClass('btn-sm').removeAttr('aria-label').removeAttr('title').html('<em class="fa fa-plus-circle" aria-hidden="true"></em> Agregar artículo');
				$('<div class="dl-agregar-articulo"></div>').append(agregar).insertAfter(tabla.closest('.dl-tabla-envuelta').length ? tabla.closest('.dl-tabla-envuelta') : tabla);
			}
			tabla.find('> tbody > tr').each(function (i) {
				var boton = $(this).find('[id="EliminarFila"]');
				if (!boton.length) {
					boton = $('<button id="EliminarFila" type="button" class="btn btn-danger"><em class="fa fa-times-circle" aria-hidden="true"></em> Quitar</button>');
					$('<td></td>').append(boton).appendTo(this);
				}
				var nombre = 'Quitar el artículo ' + (i + 1) + detalle(this);
				if (boton.attr('aria-label') !== nombre) { boton.attr({ 'aria-label': nombre, title: nombre }); }
			});
		}

		function detalle(fila) { var t = $.trim(campo(fila, 'Detalle').val() || ''); return t ? ': ' + t : ''; }

		/** Datos que se envían para que el servidor compruebe que recibió lo mismo que se veía. */
		function oculto(nombre, valor) {
			var formulario = $('#tablaArticulos').closest('form');
			if (!formulario.length || !$('#TotalFilas').length) { return; }
			var control = formulario.find('input[name="' + nombre + '"]');
			if (!control.length) { control = $('<input type="hidden">').attr('name', nombre).appendTo(formulario); }
			control.val(valor);
		}

		function actualizar() {
			var tabla = $('#tablaArticulos').length ? $('#tablaArticulos') : $('#bodyDetallesCompra').closest('table');
			if (!tabla.length || (!$('#tablaArticulos').length && !filas().length)) { return; }
			preparar();
			pedirPesos();
			var datos = leer();
			oculto('Conteo_Articulos', datos.cantidad);
			oculto('Conteo_Total', datos.total);
			var firma = JSON.stringify(datos);
			var pie = $('#conteoArticulos');
			if (firma === ultimo && pie.length) { return; }
			ultimo = firma;
			if (!pie.length) {
				pie = $('<div id="conteoArticulos" class="dl-conteo" role="status" aria-live="polite"><p class="dl-conteo-cifras"><span>Artículos registrados</span> <strong data-conteo="cantidad"></strong></p><p class="dl-conteo-cifras"><span>Valor total</span> <strong data-conteo="total"></strong></p><p class="dl-conteo-estado"></p></div>');
				var envoltura = tabla.closest('.dl-tabla-envuelta, .table-responsive');
				var agregar = $('.dl-agregar-articulo');
				(agregar.length ? agregar : envoltura.length ? envoltura : tabla).after(pie);
			}
			pie.find('[data-conteo="cantidad"]').text(datos.cantidad);
			pie.find('[data-conteo="total"]').text('$ ' + Dl.pesos(datos.total));
			var estado = datos.quitados ? (datos.quitados === 1 ? 'Se quita 1 artículo al guardar.' : 'Se quitan ' + datos.quitados + ' artículos al guardar.') : 'Todos los artículos están completos.';
			if (datos.incompletos.length) {
				estado = 'Por completar: ' + datos.incompletos.map(function (f) { return 'artículo ' + f.numero + ' (' + f.falta.join(', ') + ')'; }).join('; ') + '.';
			} else if (!datos.cantidad) { estado = 'No hay artículos: agregue al menos uno.'; }
			pie.toggleClass('dl-conteo-pendiente', datos.incompletos.length > 0 || !datos.cantidad).find('.dl-conteo-estado').text(estado);
		}

		$(function () {
			if (!$('#tablaArticulos, #bodyDetallesCompra').length) { return; }
			actualizar();
			$(document).on('input change click reset', function (e) { if (e.type === 'reset') { avisoQuitado.olvidar(); } setTimeout(actualizar, 0); });
			// Un contrato sin artículos no se envía: el servidor lo rechaza y se perderían las fotos elegidas
			document.addEventListener('click', function (e) {
				var boton = e.target.closest && e.target.closest('button[type="submit"]');
				if (boton) { pedirPesos(); }
				if (!boton || !boton.form || !$('#tablaArticulos').length || $('#tablaArticulos').closest('form')[0] !== boton.form || leer().cantidad) { return; }
				e.preventDefault(); e.stopImmediatePropagation();
				swal('No hay artículos', 'Agregue al menos un artículo con su valor antes de continuar.', 'warning');
			}, true);
			setInterval(actualizar, 700); // El precontrato, los grupos y el contrato consultado se llenan por AJAX, sin eventos
		});

		return { leer: leer, renumerar: renumerar, actualizar: actualizar, detalle: detalle, campo: campo };
	})();

	/* Lo último que se quitó se puede recuperar igual a como estaba, en su mismo lugar (WCD-UX-016). Lo usan los artículos
	 * de un contrato y los contratos de una renovación o una retroventa. */
	var avisoQuitado = (function () {
		var pila = [];
		function pintar(lugar) {
			$('#avisoQuitado').remove();
			var ultimo = pila[pila.length - 1];
			if (!ultimo) { return; }
			var caja = $('<div id="avisoQuitado" class="dl-quitado"><p role="status"></p><button type="button" class="btn btn-outline-primary"><em class="fa fa-undo" aria-hidden="true"></em> Deshacer</button></div>');
			$(lugar || ultimo.lugar).last().after(caja);
			setTimeout(function () { caja.find('p').text('Se quitó ' + ultimo.texto + '.' + (pila.length > 1 ? ' Puede recuperar ' + pila.length + ', uno por uno.' : '')); }, 0);
			caja.find('button').attr('aria-label', 'Deshacer: recuperar ' + ultimo.texto).on('click', function () {
				pila.pop();
				ultimo.deshacer();
				pintar();
			});
		}
		return {
			mostrar: function (lugar, texto, deshacer) { pila.push({ lugar: lugar, texto: texto, deshacer: deshacer }); pintar(); },
			olvidar: function () { pila = []; pintar(); }
		};
	})();

	/* WCD-FIX-054: el contrato se guardó pero la respuesta no llegó, la persona vuelve con «Atrás» y guarda otra vez. La página se
	   arma de nuevo y assets/js/seguridad.js le daba otro identificador: quedaba un segundo contrato con su salida de caja. El
	   identificador se deja anotado en esta página del historial y al volver a ella se usa el mismo, que el servidor ya conoce. */
	(function () {
		var formulario = document.querySelector('form[action$="guardar_compras"]');
		if (!formulario || !window.history.replaceState || !window.performance || !performance.getEntriesByType) { return; }
		var entrada = performance.getEntriesByType('navigation')[0];
		var anotado = history.state && history.state.dlEnvioCompra;
		if (anotado && entrada && entrada.type === 'back_forward') { formulario.dlEnvio = anotado; }
		formulario.addEventListener('formdata', function (e) {
			var envio = e.formData.get('dl_envio');
			if (envio) { history.replaceState(Object.assign({}, history.state, { dlEnvioCompra: envio }), ''); }
		});
	})();

	/* Compra que el servidor no guardó: se vuelve a poner lo escrito para corregirlo (WCD-UX-015). */
	function restaurarCompraDevuelta(datos) {
		if (!datos || String(datos.tipo_compra) !== String($('#tipo_compra').val())) { return; }
		var formulario = $('#guardarContrato, #tablaArticulos').first().closest('form');
		var directa = datos.tipo_compra == 2 || datos.tipo_compra == 5;
		var articulos = [];
		$.each(datos, function (nombre) {
			var numero = /^Valor_Articulo(\d+)$|^Detalle_Articulo(\d+)$/.exec(nombre);
			numero = numero ? parseInt(numero[1] || numero[2], 10) : 0;
			if (numero && articulos.indexOf(numero) < 0) { articulos.push(numero); }
		});
		articulos.sort(function (a, b) { return a - b; });
		if ($('#tablaArticulos').length && articulos.length) {
			$('#tablaArticulos > tbody').html('');
			var lista = articulos.map(function (n) {
				var d = function (campo) { return datos[campo + n] || ''; };
				return { grupo: d('Grupo_Articulo'), subgrupo: d('Subgrupo_Articulo'), detalle: d('Detalle_Articulo'), peso: d('Peso_Articulo'), precioso: d('Precioso_Oro'), valor: d('Valor_Articulo'), minimo: d('ValorMinimo_Articulo') };
			});
			pintarArticulos(lista, directa ? datos.tipo_compra : 0);
		}
		$.each(datos, function (nombre, valor) {
			if (/^(TotalFilas|Conteo_|tipo_compra|rutaCompras)|_Articulo\d+$|^Precioso_Oro\d+$/.test(nombre) && !($('#tablaArticulos').length === 0 && nombre === 'Valor_Articulo1')) { return; }
			var control = formulario.find('[name]').filter(function () { return this.name === nombre; });
			if (!control.length || control.is('[type="file"]')) { return; }
			if (control.is('[type="radio"], [type="checkbox"]')) { control.filter(function () { return this.value === valor; }).prop('checked', true); return; }
			if (nombre === 'Numero_Compra' && control.val() !== '') { return; } // El consecutivo lo da el sistema
			control.val(valor).trigger('change.select2');
		});
		if (directa) { recalcularValorTotal(); }
		conteoArticulos.actualizar();
	}
@if ($sesion->flashdata('compra_devuelta'))
	$(document).ready(function () {
		restaurarCompraDevuelta({!! json_encode($sesion->flashdata('compra_devuelta'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE) !!});
	});
@endif

	// Un solo guardado a la vez: con la red lenta, el segundo clic repetía el precontrato o el cliente (WCD-FIX-028)
	var precontratoEnCurso = false, consultaPrecontrato = 0;
	function ocuparPrecontrato(ocupado) {
		if (ocupado) { consultaPrecontrato++; } // Uno que se estuviera abriendo ya no cambia lo que se guarda
		precontratoEnCurso = ocupado;
		$('#btnPrecontrato, #listaPreContratos').prop('disabled', ocupado);
	}
	document.addEventListener('click', function (e) {
		if (precontratoEnCurso && $(e.target).closest('#guardarContrato').length) {
			e.preventDefault();
			e.stopImmediatePropagation();
			swal('Se está guardando el precontrato', 'Espere la confirmación antes de guardar el contrato.', 'info');
		}
	}, true);
	function precontratoSinGuardar(respuesta) {
		// El servidor no guardó nada: el formulario queda como estaba
		swal('El precontrato no se guardó', respuesta.status == 409 ? respuesta.responseText : 'No hubo respuesta del sistema. Lo escrito sigue en la pantalla. Revise la lista de precontratos antes de intentar de nuevo.', 'warning');
	}
	function enviarPrecontrato(idCliente) {
		var envio = guardarTemporal(idCliente);
		if (!envio) { ocuparPrecontrato(false); return; }
		ocuparPrecontrato(true);
		envio.done(function () {
			// Lo que sigue es otro contrato: no hereda ni el cliente ni el precontrato que estaba abierto
			$('#idCliente').val('');
			$('#idPreContrato').val('0');
			$('#listaPreContratos').val('0').trigger('change.select2');
		}).fail(precontratoSinGuardar).always(function () { ocuparPrecontrato(false); });
	}

	//Al precionar el boton guardar, se crea el preContrato
	$('#btnPrecontrato').click(function () {
		if (precontratoEnCurso) { return; }
		let idCliente = $('#idCliente').val();
		let cedula = $('#cedula').val();
		let nombres = $('#nombres').val();
		let apellidos = $('#apellidos').val();
		let idCiudad = $('#idCiudad').val();
		let direccion = $('#direccion').val();
		let telefono = $('#telefono').val();
		let email = $('#email').val();
		let dpto = $('#idEstado').val();
		if (idCliente == '') {
			if (cedula != '' && telefono != '' && nombres != '' && apellidos != '' && direccion != '' && email != '' && dpto != '' && idCiudad != '') {
				ocuparPrecontrato(true);
				$.ajax({
					type: 'post',
					url: base_url() + 'compras/C_GuardarCompras/crearPersonaPreContrato',
					data: { cedula, nombres, apellidos, idCiudad, direccion, telefono, email }
				}).done(function (data) {
					$('#idCliente').val(data);
					enviarPrecontrato(data);
				}).fail(function (respuesta) {
					ocuparPrecontrato(false);
					precontratoSinGuardar(respuesta);
				});
			} else {
				swal('Faltan datos', 'Complete los campos obligatorios (marcados en rojo) antes de continuar.', 'warning');
			}
		} else {
			var bool = false;
			// Solo el formulario del contrato: la caja vacía del asistente impedía guardar (WCD-FIX-028)
			$('#cedula').closest('form').find('input, select').each(function (e) {
				if ($(this).attr('required') == 'required' && $(this).val() == '') {
					bool = true;
				}
			});
			if (!bool) {
				enviarPrecontrato(idCliente);
				actualizarDatosCliente(idCliente, cedula, idCiudad, nombres, apellidos, direccion, telefono, email);
			} else {
				swal('Faltan datos', 'Complete los campos obligatorios (marcados en rojo) antes de continuar.', 'warning');
			}
		}

	});

	// Modifica los datos del cliente por si se llega a actualizar alguno, no modifica ni la cedula ni la fecha de creación del cliente y tampoco el tipo de documento
	function actualizarDatosCliente(idCliente, cedula, idCiudad, nombre, apellido, direccion, telefono, email) {
		$.ajax({
			type: 'post',
			url: base_url() + 'compras/C_GuardarCompras/actualizarDatosCliente',
			data: { idCliente, cedula, idCiudad, nombre, apellido, direccion, telefono, email }
		}).done(function (data) {
		});
	}

	//Guarda los datos de las compras, temporamente en la tabla compra_tmp. Devuelve el envío, o nada si faltan datos
	function guardarTemporal(idCliente) {
		if ($('#cedula').val() != '' && idCliente != '' && $('#avaluador').val() != '' && $('#tipo_compra').val() != '' && $('#plazo').val() && $('#porcentaje').val() && $('#valor1').val() != '') {
			var fechaContrato = $('#fecha').val();
			var avaluador = $('#avaluador').val();
			var plazo = $('#plazo').val();
			var porcentaje = $('#porcentaje').val();
			var observacion = $('#Observacion_Compra').val();
			conteoArticulos.renumerar();
			var totalFilas = Math.max(1, $('#tablaArticulos > tbody > tr').length);
			var tipoCompra = $('#tipo_compra').val();
			var valor = $('#valor1').val();
			if (tipoCompra == 4 || tipoCompra == '4') {
				if ($('#placa').val() != '' && $('#clase').val() != '' && $('#marca').val() != '' && $('#servicio').val() != '' && $('#modelo').val() != '' && valor != '' && $('#linea').val() != '' && $('#ciudad').val() != '' && $('#cilindraje').val() != '' && $('#motor').val() != '' && $('#chasis').val() != '' && $('#kilometraje').val() != '') {
					placa = $('#placa').val();
					clase = $('#clase').val();
					marca = $('#marca').val();
					servicio = $('#servicio').val();
					modelo = $('#modelo').val();
					color = $('#valor').val();
					linea = $('#linea').val();
					ciudad = $('#ciudad').val();
					cilindraje = $('#cilindraje').val();
					motor = $('#motor').val();
					chasis = $('#chasis').val();
					kilometraje = $('#kilometraje').val();

					var objDecoV = {
						'item': 1,
						'placa': placa.toUpperCase(),
						'clase': clase.toUpperCase(),
						'marca': marca.toUpperCase(),
						'servicio': servicio.toUpperCase(),
						'modelo': modelo.toUpperCase(),
						'color': color.toUpperCase(),
						'linea': linea.toUpperCase(),
						'ciudad': ciudad.toUpperCase(),
						'cilindraje': cilindraje.toUpperCase(),
						'motor': motor.toUpperCase(),
						'chasis': chasis.toUpperCase(),
						'kilometraje': kilometraje.toUpperCase()
					};
					artVehiculo = [];
					artVehiculo.push(objDecoV);

					return $.ajax({
						type: 'post',
						url: base_url() + 'compras/C_Compras/compraTemporal',
						data: { idCliente, fechaContrato, avaluador, plazo, porcentaje, observacion, artVehiculo, valor, tipoCompra }
					}).done(function (data) {
						swal('Precontrato guardado', 'Puede retomarlo desde la lista de precontratos de esta pantalla.', 'success');

						$('#cedula').val('');
						$('#nombres').val('');
						$('#apellidos').val('');
						$('#direccion').val('');
						$('#telefono').val('');
						$('#email').val('');

						$('#avaluador').val('');
						$('#Observacion_Compra').val('');
						$('#valor1').val('');

						$('#placa').val('');
						$('#clase').val('');
						$('#marca').val('');
						$('#servicio').val('');
						$('#modelo').val('');
						$('#valor').val('');
						$('#linea').val('');
						$('#ciudad').val('');
						$('#cilindraje').val('');
						$('#motor').val('');
						$('#chasis').val('');
						$('#kilometraje').val('');
					});
				} else {
					swal('Faltan datos', 'Complete los campos obligatorios (marcados en rojo) antes de continuar.', 'warning');

				}
			} else {
				// El grupo solo se avisa al pie: un borrador se puede guardar sin elegirlo, como siempre
				var sinDatos = conteoArticulos.leer().incompletos.filter(function (fila) { return fila.falta.join() !== 'el grupo'; });
				if (sinDatos.length) {
					swal('Faltan datos', 'Complete el artículo ' + sinDatos[0].numero + ': ' + sinDatos[0].falta.join(', ') + '. No se guardó el precontrato.', 'warning');
					return;
				}
				var objDeco = {};
				articulos = [];
				valorArticulos = [];
				for (let index = 0; index < totalFilas; index++) {
					objDeco = {
						'item': index + 1,
						'grupo': $('#grupo' + (index + 1)).val(),
						'subgrupo': $('#subgrupo' + (index + 1)).val(),
						'detalle': $('#detalle' + (index + 1)).val(),
						'precioso': ($('#precioso' + (index + 1)).val() != '') ? $('#precioso' + (index + 1)).val() : 'n/a', 				// SEBAS
						'peso': ($('#peso' + (index + 1)).val() != '') ? $('#peso' + (index + 1)).val() : 'n/a',
						'valor': $('#valor' + (index + 1)).val()
					};
					articulos.push(objDeco);//Guarda los detalles de los articulos como grupo,subgrupo, detalle, peso y valor
					valorArticulos.push($('#valor' + (index + 1)).val());
				}
				return $.ajax({
					type: 'post',
					url: base_url() + 'compras/C_Compras/compraTemporal',
					data: { idCliente, fechaContrato, avaluador, plazo, porcentaje, observacion, totalFilas, articulos, valorArticulos, tipoCompra }
				}).done(function (data) {
					swal('Precontrato guardado', 'Puede retomarlo desde la lista de precontratos de esta pantalla.', 'success');
					avisoQuitado.olvidar();
					$('#cedula').val('');
					$('#nombres').val('');
					$('#apellidos').val('');
					$('#direccion').val('');
					$('#telefono').val('');
					$('#email').val('');

					$('#avaluador').val('');
					$('#Observacion_Compra').val('');
					if (totalFilas > 1) {
						for (let index = 0; index < totalFilas; index++) {
							$('#grupo' + (index + 1)).val('');
							$('#subgrupo' + (index + 1)).val('');
							$('#detalle' + (index + 1)).val('');
							$('#precioso' + (index + 1)).val('');			// SEBAS
							$('#peso' + (index + 1)).val('');
							$('#valor' + (index + 1)).val('');
						}
					} else {
						$('#grupo1').val('');
						$('#subgrupo1').val('');
						$('#detalle1').val('');
						$('#precioso1').val('');							// SEBAS
						$('#peso1').val('');
						$('#valor1').val('');
					}
				});
			}
		} else {
			swal('Faltan datos', 'Complete los campos obligatorios (marcados en rojo) antes de continuar.', 'warning');
		}

	}

	//lista en un select el nombre y la fecha de cada uno de los pre contratos dependiendo el tipo de compra
	// Se carga al abrir la pantalla y cada vez que se despliega: el select se convierte en select2
	// (assets/js/controles.js) y el "click" del select original ya no llega.
	function cargarPreContratos() {
		var tipoCompra = $('#tipo_compra').val();
		var elegido = $('#listaPreContratos').val();
		$.ajax({
			type: 'post',
			url: base_url() + 'compras/C_Compras/listadoPreContratos',
			data: { tipoCompra }
		}).done(function (data) {
			let datos = JSON.parse(data);
			let cad = '<option value="0" >Precontratos</option>';
			for (var row in datos) {
				//Nombre del cliente escapado: .html() de jQuery ejecutaba un script escrito en el nombre (AUDITORIA_SEGURIDAD V-13)
				cad += `<option value="${escaparHtml(datos[row].compra_tmp_id)}" >${escaparHtml(((datos[row].persona_nombre || '') + ' ' + (datos[row].persona_apellido || '') + ' - ' + datos[row].compra_fechaco).replace(/\s+/g, ' ').trim())}</option>`;
			}
			// Solo si la lista cambió: se recarga al abrir el desplegable, y reemplazar las opciones mientras se
			// escribe en el buscador borraba el filtro y la opción resaltada.
			// (se comparan valor y texto: select2 agrega atributos propios a cada <option>)
			var firma = function (opciones) { return $.map(opciones, function (o) { return o.value + '\u0001' + o.text; }).join('\u0002'); };
			if (firma($('#listaPreContratos option')) !== firma($('<select>').html(cad).find('option'))) { $('#listaPreContratos').html(cad); }
			if (elegido && $('#listaPreContratos option[value="' + String(elegido).replace(/\D/g, '') + '"]').length) { $('#listaPreContratos').val(elegido); }
		});
	}
	if ($('#listaPreContratos').length) {
		cargarPreContratos();
		$('#listaPreContratos').on('click select2:opening', function (e) { if (e.type === 'click' && $(this).data('select2')) { return; } cargarPreContratos(); });
	}

	//Guarda el id_preContrato y al precionar clicl en este boton lo elimina
	$('#eliminarPreContrato').click(function () {
		var preContratoEliminar = $('#idPreContrato').val() != '' ? $('#idPreContrato').val() : '0';
		var tipoCompra = $('#tipo_compra').val();

		$.ajax({
			type: 'post',
			url: base_url() + 'compras/C_Compras/eliminarPreContrato',
			data: { preContratoEliminar, tipoCompra }
		}).done(function (data) {
			let resultado = JSON.parse(data);
			if (resultado.resultado == 'true') {
				swal('Precontrato eliminado', 'Se eliminó el precontrato.', 'success');
				if (tipoCompra == '4' || tipoCompra == '4') {

					$('#cedula').val('');
					$('#nombres').val('');
					$('#apellidos').val('');
					$('#direccion').val('');
					$('#telefono').val('');
					$('#email').val('');

					$('#avaluador').val('');
					$('#Observacion_Compra').val('');
					$('#valor1').val('');

					$('#placa').val('');
					$('#clase').val('');
					$('#marca').val('');
					$('#servicio').val('');
					$('#modelo').val('');
					$('#valor').val('');
					$('#linea').val('');
					$('#ciudad').val('');
					$('#cilindraje').val('');
					$('#motor').val('');
					$('#chasis').val('');
					$('#kilometraje').val('');

				} else {
					var totalFilas = $('#TotalFilas').val() == '' ? 1 : $('#TotalFilas').val();
					$('#cedula').val('');
					$('#nombres').val('');
					$('#apellidos').val('');
					$('#direccion').val('');
					$('#telefono').val('');
					$('#email').val('');

					$('#avaluador').val('');
					$('#valor1').val('');
					$('#detalle1').val('');
					$('#peso1').val('');
					$('#Observacion_Compra').val('');
					if (totalFilas > 1) {
						for (let index = 0; index < totalFilas; index++) {
							$('#grupo' + (index + 1)).val('');
							$('#subgrupo' + (index + 1)).val('');
							$('#valor' + (index + 1)).val('');
							$('#detalle' + (index + 1)).val('');
							$('#peso' + (index + 1)).val('');
						}
					}
				}
			}
		});
	});

	/* Pone en la tabla los artículos de un precontrato o de una compra que el servidor devolvió. */
	var pintadaArticulos = 0;
	function pintarArticulos(articulos, tipoCompra) {
		var pintada = ++pintadaArticulos;
		avisoQuitado.olvidar();
		articulos.forEach(function (articulo, index) {
			// Una fila sin grupo elegido muestra los subgrupos de joyería (3), como al agregarla (WCD-FIX-015)
			agregarArticulo(tipoCompra, articulo.grupo || '3', articulo.subgrupo);
			$('#detalle' + (index + 1)).val(articulo.detalle);
			$('#valor' + (index + 1)).val(articulo.valor);
			$('#valorMinimo' + (index + 1)).val(articulo.minimo);
		});
		var grupos = articulos.map(function (articulo) { return articulo.grupo || '3'; });
		listarSubGrupos('', grupos.toString()).then(function (data) {
			if (pintada !== pintadaArticulos) { return; } // Ya se abrió otro: estos subgrupos y pesos no son suyos
			let subGrupos = JSON.parse(data);
			for (var row in subGrupos) {
				let grupos_sub = subGrupos[row];
				let cad = '<option value="">Seleccione el Sub grupo</option>';
				for (var row2 in grupos_sub) {
					cad += `<option value="${escaparHtml(grupos_sub[row2].subgrupo_id)}">${escaparHtml(grupos_sub[row2].subgrupo_nombre)}</option>`;
				}
				$('#subgrupo' + (parseInt(row) + 1)).html(cad);
			}
			articulos.forEach(function (articulo, index) {
				$('#subgrupo' + (index + 1)).val(articulo.subgrupo);
				// Los pesos solo se piden en los subgrupos que los llevan; se conservan los que traía
				quitarPeso(index + 1);
				$('#peso' + (index + 1)).val(articulo.peso == 'n/a' ? '' : articulo.peso);
				$('#precioso' + (index + 1)).val(articulo.precioso == 'n/a' ? '' : articulo.precioso);
			});
			conteoArticulos.actualizar();
		});
	}

	//Al momento de seleccionar cualquier option, pinta los datos del precontrato. 
	$(document).ready(function () {
		$('#listaPreContratos').change(function () {
			if (precontratoEnCurso) { // El botón Abrir de la lista también llega aquí
				$(this).val('0').trigger('change.select2');
				swal('Se está guardando el precontrato', 'Espere la confirmación antes de abrir otro.', 'info');
				return;
			}
			var consulta = ++consultaPrecontrato;
			var compraTmpId = $('#listaPreContratos').val() != '' ? $('#listaPreContratos').val() : '0';
			var tipoCompra = $('#tipo_compra').val();
			$('#idPreContrato').val('0'); // Hasta que lleguen sus datos no hay precontrato abierto (WCD-FIX-028)
			//Esa variable valor hace referencial compra_id_tmp de la tabla compra_tmp. Se requiere que se envie ese valor para consultar todos los datos asociados a la compra_id_tmp

			$.ajax({
				type: 'post',
				url: base_url() + 'compras/C_Compras/listarPreContrato',
				data: { compraTmpId, tipoCompra }
			}).done(function (data) {
				if (consulta !== consultaPrecontrato) { return; } // Respuesta atrasada de otro precontrato

				var preContrato = JSON.parse(data);

				// El contrato es del dueño del precontrato, no del cliente que estaba escrito
				$('#idCliente').val(preContrato.idCliente);
				$('#idPreContrato').val(compraTmpId);
				$('#cedula').val(preContrato.cedula);
				$('#telefono').val(preContrato.telefono);
				$('#nombres').val(preContrato.nombres);
				$('#apellidos').val(preContrato.apellidos);
				$('#direccion').val(preContrato.direccion);
				$('#email').val(preContrato.email);
				$('#idEstado').val(preContrato.estado);
				$('#idCiudad').val(preContrato.ciudad);
				if (tipoCompra == 4 || tipoCompra == '4') {
					if (preContrato.articulos != '') {
						let articulos = JSON.parse(preContrato.articulos);
						$('#placa').val(articulos.Vehiculo[0].placa);
						$('#clase').val(articulos.Vehiculo[0].clase);
						$('#marca').val(articulos.Vehiculo[0].marca);
						$('#servicio').val(articulos.Vehiculo[0].servicio);
						$('#modelo').val(articulos.Vehiculo[0].modelo);
						$('#valor').val(articulos.Vehiculo[0].color); //color, pero id es valor
						$('#linea').val(articulos.Vehiculo[0].linea);
						$('#ciudad').val(articulos.Vehiculo[0].ciudad);
						$('#cilindraje').val(articulos.Vehiculo[0].cilindraje);
						$('#motor').val(articulos.Vehiculo[0].motor);
						$('#chasis').val(articulos.Vehiculo[0].chasis);
						$('#kilometraje').val(articulos.Vehiculo[0].kilometraje);
						$('#valor1').val(preContrato.valor);
					}
				} else {
					if (preContrato.articulos != '') {
						let articulos = JSON.parse(preContrato.articulos);
						$('#tablaArticulos tbody').html('');
						pintarArticulos(articulos.Articulos, 0);
					}
				}

				$('#plazo').val(preContrato.plazo);
				$('#porcentaje').val(preContrato.porcentaje);
				$('#avaluador').val(preContrato.avaluador);
				$('#Observacion_Compra').val(preContrato.observacn);
			}).fail(function () {
				if (consulta === consultaPrecontrato) { swal('No se abrió el precontrato', 'No hubo respuesta del sistema. Elíjalo de nuevo en la lista.', 'warning'); }
			});
		})
	});

	function listarSubGrupos(grupo_id, gruposId) {
		return new Promise(function (resolve, reject) {
			$.ajax({
				type: 'post',
				url: base_url() + 'consultar_subgrupo',
				data: { grupo_id, gruposId }
			}).then(function (data) {

				resolve(data);
			});
		});
	}


	function agregarArticulo(tipoCompra = 0, grupoSelect = 0, subGrupoSelect = 47) {
		return new Promise(function (resolve, reject) {
			conteoArticulos.renumerar();
			var ContarTrs = $("#tablaArticulos > tbody > tr").length + 1;
			Agregar.agregarFila($('#tablaArticulos'), ContarTrs, tipoCompra, grupoSelect, subGrupoSelect);
			conteoArticulos.actualizar();
			resolve(true);
		});
	}
	$(function () {
		$(document).on('click', '#EliminarFila', function (event) {
			event.preventDefault();
			var fila = $(this).closest('tr'), indice = fila.index();
			var valor = conteoArticulos.campo(fila, 'Valor').val();
			var texto = 'el artículo ' + (indice + 1) + conteoArticulos.detalle(fila) + (valor ? ' ($ ' + Number(valor.replace(/\D/g, '')).toLocaleString('es-CO') + ')' : '');
			function recontar() {
				conteoArticulos.renumerar();
				if ($('#venta').length) { recalcularValorTotal(); } // Compra directa: sus totales de costo y venta
				conteoArticulos.actualizar();
			}
			fila.detach(); // Se guarda con sus datos por si se deshace
			recontar();
			avisoQuitado.mostrar('.dl-agregar-articulo', texto, function () {
				var filas = $('#tablaArticulos > tbody > tr');
				if (indice < filas.length) { filas.eq(indice).before(fila); } else { $('#tablaArticulos > tbody').append(fila); }
				recontar();
				fila.find('[id="EliminarFila"]').focus();
			});
			if (!$('#tablaArticulos > tbody > tr').length) { setTimeout(function () { $('.dl-agregar-articulo button').focus(); }, 0); }
		});
	});

	function consultarSubgrupo(controlID) {
		var grupo_id = $('#grupo' + controlID).val();
		SubGrupo.ajaxSubgrupo('{!! base_url() !!}consultar_subgrupo', controlID, grupo_id);
	};

	function operar(valor) {
		valor = valor.replace(/,/g, '');
		valor = valor.replace(',', '');
		return parseInt(valor);
	};

	function recalcularValorTotal() {
		var sumValor = 0;
		var sumVenta = 0;
		$('.subtotal_valor').each(function () {
			sumValor += operar($(this).val()) || 0;
		});
		$('.subtotal_venta').each(function () {
			sumVenta += operar($(this).val()) || 0;
		});
		$('#valor').val(numberFormat(sumValor, 0));
		$('#venta').val(numberFormat(sumVenta, 0));
	};

	function recalcularTotal() {
		var sumValor = 0;
		var sumVenta = 0;
		$('.subtotal_valor').each(function () {
			subtotal = operar($(this).val());
			subtotal = operar($(this).val());
			sumValor += subtotal || 0;
		});
		$('.subtotal_venta').each(function () {
			subtotal = operar($(this).val());
			subtotal = operar($(this).val());
			sumVenta += subtotal || 0;
		});
		$('#valor').val(numberFormat(sumValor, 0));
		$('#venta').val(numberFormat(sumVenta, 0));
	};

	function guardarDetalle() {
		var detalleJson = DetalleJson.generarJsonDetalle($("#tablaArticulos tbody tr"));
		$('#detalleCompra_Json').val(JSON.stringify(detalleJson));
		Session.limpiarSession();
	};

	/** Subgrupos que llevan peso (los mismos de siempre). */
	function subgrupoLlevaPeso(subgrupo) {
		return ['5', '6', '38', '46', '47', '48', '49', '50', '51', '52', '64', '68'].indexOf(String(subgrupo)) >= 0;
	}

	function quitarPeso(id) {
		subgrupo = $('#subgrupo' + id).val();
		if (!subgrupo || subgrupo === '0') { return; } // La lista todavía está cargando: mientras tanto manda el grupo (WCD-FIX-055)
		if (subgrupoLlevaPeso(subgrupo)) {
			$('#peso' + id).removeAttr('disabled', 'ok');
			$('#peso' + id).prop('required', 'ok');
			$('#peso' + id).val('');
			$('#precioso' + id).removeAttr('disabled', 'ok');
			$('#precioso' + id).prop('required', 'ok');
			$('#precioso' + id).val('');
		} else {
			$('#peso' + id).removeAttr('required', 'ok');
			$('#peso' + id).prop('disabled', 'ok');
			$('#peso' + id).val('');
			$('#precioso' + id).removeAttr('required', 'ok');
			$('#precioso' + id).prop('disabled', 'ok');
			$('#precioso' + id).val('');
		}
	}

	function habilitarPeso(id) {
		grupo = $('#grupo' + id).val();
		if (!grupo) { return; } // Igual: sin lista no se sabe el grupo
		if (grupo == 3) {
			$('#peso' + id).removeAttr('disabled', 'ok');
			$('#peso' + id).prop('required', 'ok');
			$('#peso' + id).val('');
			$('#precioso' + id).removeAttr('disabled', 'ok');
			$('#precioso' + id).prop('required', 'ok');
			$('#precioso' + id).val('');
		} else {
			$('#peso' + id).removeAttr('required', 'ok');
			$('#peso' + id).prop('disabled', 'ok');
			$('#peso' + id).val('');
			$('#precioso' + id).removeAttr('required', 'ok');
			$('#precioso' + id).prop('disabled', 'ok');
			$('#precioso' + id).val('');
		}
	}

	function soloNumeros(id) {
		$('#peso' + id).on('input', function () {
			var valor = $(this).val();
			var valorSoloNumeros = valor.replace(/[^0-9]/g, '');
			$(this).val(valorSoloNumeros);
		})
		$('#precioso' + id).on('input', function () {
			var valor = $(this).val();
			var valorSoloNumeros = valor.replace(/[^0-9]/g, '');
			$(this).val(valorSoloNumeros);
		})
	}

	function validarPreciosoVsPeso(id) {
		precioso = parseFloat($('#precioso' + id).val())
		peso = parseFloat($('#peso' + id).val())
		valor = $('#valor' + id)
		// precioso > peso ? valor.prop('disabled', 'ok') : valor.removeAttr('disabled', 'ok')
		if (precioso > peso) {
			valor.prop('disabled', 'ok')
			swal('Revise los pesos', 'El peso estimado no puede ser mayor que el peso real del artículo.', 'warning')
			valor.val('')
			$('#guardarContrato').prop('disabled', 'ok')
		} else {
			valor.removeAttr('disabled', 'ok')
			// Solo si no queda otro artículo con los pesos mal: su valor está bloqueado y no se enviaría (WCD-FIX-015)
			if (!$('#tablaArticulos input[name^="Valor_Articulo"]:disabled').length) {
				$('#guardarContrato').removeAttr('disabled', 'ok')
			}
		}
	}

</script>
@if (isset($consultasCompras) && $consultasCompras == true)
	<!-- Consulta Compras JavaScript -->
	<script nonce="{!! csp_nonce() !!}">
		$(document).ready(function () {
			$('#compra_compra').focus();
			var compra_numero = $("#compra_compra").val();
			var tipo_compra = $("#tipo_compra").val();
			var negocioId = $("#negocio_id").val();
			if (tipo_compra == 1 || tipo_compra == 3 || tipo_compra == 4) {
				if (compra_compra != undefined) {
					consultaComprasVigentes(compra_numero, tipo_compra, negocioId);
				}
			} else {
				if (compra_compra != undefined) {
					consultaComprasAlmacen(compra_numero, tipo_compra, negocioId);
				}
			}

			$("#btnHistorialProrrogas").click(function () {
				var compraId = $("#compra_id").val();
				if (compraId != undefined && compraId != '') {
					var myWindow = window.open(base_url() + 'historialPOS?compraId=' + compraId, 'Historial', 'directories=no, location=no, menubar=no, status=no, toolbar=no, width=320, height=600');
				}
			})
		});
		$(function () {
			$('#comprasConsultas').on('change', '#compra_compra', function () {
				var compra_numero = $("#compra_compra").val();
				var tipo_compra = $("#tipo_compra").val();
				consultaComprasVigentes(compra_numero, tipo_compra);
			})
		});
		$(function () {
			$('#comprasAlmacenConsultas').on('change', '#compra_compra', function () {
				var compra_numero = $("#compra_compra").val();
				var tipo_compra = $("#tipo_compra").val();
				consultaComprasAlmacen(compra_numero, tipo_compra);
			});
		});
	</script>
@endif
@if (isset($bajaCompras) && $bajaCompras == true)
	<!-- Dar de baja compras directas -->
	<script nonce="{!! csp_nonce() !!}">
		//R-009: con la regla prendida la baja es una solicitud que aprueba un administrador
		var bajaConAprobacion = {{ empty($bajaConAprobacion) ? 'false' : 'true' }};
		$('#btnDarBaja').click(function () {
			var compra_numero = $('#compra_compra').val();
			var tipo_compra = $('#tipo_compra').val();
			if (compra_numero == '' || $('#estado_compra').val() == '') {
				swal('Falta el número', 'Digite el número de la compra.', 'info');
				return false;
			}
			//Solo lo que está PARA VENTA (el servidor lo vuelve a validar)
			if ($('#estado_compra').val().trim().toUpperCase() !== 'PARA VENTA') {
				swal('No se puede dar de baja', 'La compra ' + compra_numero + ' está ' + $('#estado_compra').val() + ': solo se da de baja lo que está PARA VENTA en el almacén.', 'warning');
				return false;
			}
			swal({
				title: (bajaConAprobacion ? '¿Solicitar la baja de la compra ' : '¿Dar de baja la compra ') + compra_numero + '?',
				text: bajaConAprobacion ? 'Escriba el motivo. Un administrador debe aprobarla para que salga del inventario.' : 'Escriba el motivo de la baja. La compra saldrá del inventario.',
				icon: 'warning',
				content: { element: 'input', attributes: { placeholder: 'Motivo (mínimo 10 caracteres)', maxlength: 200 } },
				buttons: {
					cancel: { text: 'Atrás', value: null, visible: true, className: 'btn-secondary', closeModal: true },
					confirm: { text: bajaConAprobacion ? 'Enviar solicitud' : 'Dar de baja', value: true, visible: true, className: 'btn-danger', closeModal: false }
				}
			}).then(function (observacion) {
				if (observacion === null || observacion === false) {
					return false;
				}
				$('#btnDarBaja').prop('disabled', true);
				$.ajax({
					type: 'POST',
					url: base_url('dar_baja_compra'),
					data: { compra: compra_numero, tipo: tipo_compra, observacion: observacion },
					dataType: 'JSON'
				}).done(function (data) {
					if (data.solicitud != undefined) {
						swal('Solicitud enviada', data.exito, 'success');
					} else if (data.exito != undefined) {
						//Constancia imprimible de la baja (constancia_baja)
						swal({ title: '¡Hecho!', text: data.exito, icon: 'success',
							buttons: { cancel: { text: 'Cerrar', visible: true }, confirm: { text: 'Imprimir constancia', className: 'btn-primary' } } })
						.then(function (imprimir) {
							if (imprimir && data.compra_id) {
								window.open(base_url('constancia_baja') + '?compra=' + data.compra_id);
							}
						});
						consultaComprasAlmacen(compra_numero, tipo_compra);
					} else {
						swal('No se pudo dar de baja', data.error, 'error');
					}
				}).fail(function () {
					swal('No se pudo dar de baja', 'No se pudo dar de baja la compra. Verifique la conexión e intente de nuevo.', 'error');
				}).always(function () {
					$('#btnDarBaja').prop('disabled', false);
				});
			});
		});
		$('#btnCancelarBaja').click(function () {
			$('#compra_compra').val('');
			limpiarDatosCompraAlmacen();
			$('#compra_compra').focus();
		});
	</script>
@endif
@if (isset($renovacionCompras) && $renovacionCompras == true)
	<!--Este archivo será global a todas las renovaciones-->
	<script nonce="{!! csp_nonce() !!}">
		//Consulta de contratos para renovaciones
		$(document).ready(function () {
			$('#compra_compra').focus();
			var compra_numero = $("#compra_compra").val();
			var tipo_compra = $("#tipo_compra").val();
			if (compra_compra != undefined) {
				operarCompraVigente(compra_numero, tipo_compra);
			}
		});
		$(function () {
			$('#comprasVigentesProrrogasRetiros').on('change', '#compra_compra', function () {
				var compra_numero = $("#compra_compra").val();
				var tipo_compra = $("#tipo_compra").val();
				var negocioId = $("#negocio_id").val() ?? null;
				operarCompraVigente(compra_numero, tipo_compra, negocioId);
			})
		});
		$(document).ready(function () {
			$('#comprasVigentesProrrogasRetiros').on('blur change', '#fechaProrroga', function () {
				var fecha_final = $("#fechaProrroga").val();
				var compra_numero = $("#compra_compra").val();
				var tipo_compra = $("#tipo_compra").val();
				obtenerMesesVencidos(compra_numero, tipo_compra, fecha_final);
			})
		});
	</script>
	<script nonce="{!! csp_nonce() !!}">var DL_VENCIMIENTO = {!! reglas_vencimiento_js() !!};</script>
	<script src="{!! asset_v('assets/js/renovacionInfo.js') !!}"></script>
	@if ($tipo_compra == 1)
		<script nonce="{!! csp_nonce() !!}">
			var objLocal = {
				nombreItem: 'renovacionCompra'
			};
		</script>
	@elseif ($tipo_compra == 3)
		<script nonce="{!! csp_nonce() !!}">
			var objLocal = {
				nombreItem: 'renovacionCompraMay'
			};
		</script>
	@elseif ($tipo_compra == 4)
		<script nonce="{!! csp_nonce() !!}">
			var objLocal = {
				nombreItem: 'renovacionCompraVeh'
			};
		</script>
	@endif
@endif
@if (isset($retroventaCompras) && $retroventaCompras == true)
	<!--Este archivo será global a todas las retroventas-->
	<script nonce="{!! csp_nonce() !!}">
		//Consulta de contratos para retroventas
		$(document).ready(function () {
			$('#compra_compra').focus();
			var compra_numero = $("#compra_compra").val();
			var tipo_compra = $("#tipo_compra").val();
			if (compra_compra != undefined) {
				operarCompraVigente(compra_numero, tipo_compra);
			}
		});
		$(function () {
			$('#comprasVigentesProrrogasRetiros').on('change', '#compra_compra', function () {
				var compra_numero = $("#compra_compra").val();
				var tipo_compra = $("#tipo_compra").val();
				operarCompraVigente(compra_numero, tipo_compra);
			})
		});
		$(document).ready(function () {
			$('#comprasVigentesProrrogasRetiros').on('blur change', '#fechaRetiro', function () {
				var fecha_final = $("#fechaRetiro").val();
				var compra_numero = $("#compra_compra").val();
				var tipo_compra = $("#tipo_compra").val();
				obtenerMesesVencidos(compra_numero, tipo_compra, fecha_final);
			})
		});
	</script>
	<script src="{!! asset_v('assets/js/retroventaInfo.js') !!}"></script>
	@if ($tipo_compra == 1)
		<script nonce="{!! csp_nonce() !!}">
			var objLocal = {
				nombreItem: 'retroventaCompra'
			};
		</script>
	@elseif ($tipo_compra == 3)
		<script nonce="{!! csp_nonce() !!}">
			var objLocal = {
				nombreItem: 'retroventaCompraMay'
			};
		</script>
	@elseif ($tipo_compra == 4)
		<script nonce="{!! csp_nonce() !!}">
			var objLocal = {
				nombreItem: 'retroventaCompraVeh'
			};
		</script>
	@endif
@endif
@if (isset($ventasCompras) && $ventasCompras == true)
	<!--Este archivo será global a todas las ventas-->
	<script nonce="{!! csp_nonce() !!}">
		//Consulta de contratos para ventas
		$(document).ready(function () {
			$('#compra_compra').focus();
			var compra_numero = $("#compra_compra").val();
			var tipo_compra = $("#tipo_compra").val();
			if (compra_compra != undefined) {
				ventaCompraAlmacen(compra_numero, tipo_compra);
			}
		});
		$(function () {
			$('#comprasAlmacenVentas').on('change', '#compra_compra', function () {
				var compra_numero = $("#compra_compra").val();
				var tipo_compra = $("#tipo_compra").val();
				ventaCompraAlmacen(compra_numero, tipo_compra);
			})
		});
	</script>
	<script src="{!! asset_v('assets/js/ventaInfo.js') !!}"></script>
	@if ($tipo_compra == 2)
		<script nonce="{!! csp_nonce() !!}">
			var objLocal = {
				nombreItem: 'ventasCompra'
			};
		</script>
	@elseif ($tipo_compra == 5)
		<script nonce="{!! csp_nonce() !!}">
			var objLocal = {
				nombreItem: 'ventasCompraMay'
			};
		</script>
	@endif
@endif
@if (isset($separarCompras) && $separarCompras == true)
	<!--Este archivo será global a todos separados-->
	<script nonce="{!! csp_nonce() !!}">
		//Consulta de compras para separados
		$(document).ready(function () {
			$('#compra_compra').focus();
			var compra_numero = $("#compra_compra").val();
			var tipo_compra = $("#tipo_compra").val();
			if (compra_compra != undefined) {
				ventaCompraAlmacen(compra_numero, tipo_compra);
			}
		});
		$(function () {
			$('#comprasAlmacenVentas').on('change', '#compra_compra', function () {
				var compra_numero = $("#compra_compra").val();
				var tipo_compra = $("#tipo_compra").val();
				ventaCompraAlmacen(compra_numero, tipo_compra);
			})
		});
		$(document).ready(function () {
			$('#informacionSeparado').on('change', '#valorSeparado', function () {
				var compraSeparado = $('#compra_id').val();
				$('#compraSeparado').val(compraSeparado);
				if (compraSeparado > 0) {
					var valorSeparado = $('#valorSeparado').val();
					valorSeparado = valorSeparado.replace(/,/g, '');
					valorSeparado = valorSeparado.replace('.', '');
					var valorCompra = $('#valor').val();
					valorCompra = valorCompra.replace(/,/g, '');
					valorCompra = valorCompra.replace('.', '');
					var valorVenta = $('#venta').val();
					valorVenta = valorVenta.replace(/,/g, '');
					valorVenta = valorVenta.replace('.', '');
					if (parseInt(valorCompra) > parseInt(valorSeparado)) {
						swal('Revise el valor', 'El valor del separado debe ser mayor que el valor de compra.', 'info');
					} else if (parseInt(valorVenta) > parseInt(valorSeparado)) { //igual al valor de venta es válido, como dice el aviso
						swal('Revise el valor', 'El valor del separado debe ser igual o mayor que el valor de venta.', 'info');
					}
				} else {
					$('#valorSeparado').val('');
					swal('Falta la compra', 'Busque primero la compra por su número.', 'warning');
				}
			});
			$('#informacionSeparado').on('change', '#Total', function () {
				var valorSeparado = $('#valorSeparado').val();
				valorSeparado = valorSeparado.replace(/,/g, '');
				valorSeparado = valorSeparado.replace('.', '');
				var valorAbono = $('#Total').val();
				valorAbono = valorAbono.replace(/,/g, '');
				valorAbono = valorAbono.replace('.', '');
				if (valorSeparado > 0 && valorAbono > 0) {
					var totalSaldo = parseInt(valorSeparado) - parseInt(valorAbono);
					totalSaldo = numberFormat(totalSaldo, 0);
					$('#totalSaldo').val(totalSaldo);
				}
			});
		});
	</script>
@endif
@if (isset($abonarCompras) && $abonarCompras == true)
	<!--Este archivo será global a todas los abonos-->
	<script nonce="{!! csp_nonce() !!}">
		//Consulta de contratos para abonos
		$(document).ready(function () {
			$('#compra_compra').focus();
			var compra_numero = $("#compra_compra").val();
			var tipo_compra = $("#tipo_compra").val();
			if (compra_compra != undefined) {
				abonoCompraAlmacen(compra_numero, tipo_compra);
			}
		});
		$(function () {
			$('#comprasAlmacenAbonos').on('change', '#compra_compra', function () {
				var compra_numero = $("#compra_compra").val();
				var tipo_compra = $("#tipo_compra").val();
				abonoCompraAlmacen(compra_numero, tipo_compra);
			})
		});
		$(document).ready(function () {
			$('#informacionAbono').on('change', '#Total', function () {
				var compraAbono = $('#compra_id').val();
				if (compraAbono > 0) {
					var separadoID = $('#separadoID').val();
					$('#compraAbono').val(compraAbono);
					var separadoValor = numberFormat($('#separadoValor').val());
					separadoValor = separadoValor.replace(/,/g, '');
					separadoValor = separadoValor.replace('.', '');
					var separadoSaldo = numberFormat($('#separadoSaldo').val());
					separadoSaldo = separadoSaldo.replace(/,/g, '');
					separadoSaldo = separadoSaldo.replace('.', '');
					var separadoAbono = $('#Total').val();
					separadoAbono = separadoAbono.replace(/,/g, '');
					separadoAbono = separadoAbono.replace('.', '');
					if (separadoAbono > 0) {
						var nuevoSaldo = parseInt(separadoSaldo) - parseInt(separadoAbono);
						var nuevoPagado = parseInt(separadoValor) - parseInt(nuevoSaldo);
						var totalSaldo = numberFormat(nuevoSaldo, 0);
						var totalPagado = numberFormat(nuevoPagado, 0);
						$('#totalSaldo').val(totalSaldo);
						$('#totalPagado').val(totalPagado);
					} else {
						$('#Total').val('');
						$('#totalSaldo').val('');
						$('#totalPagado').val('');
						swal('Revise el valor', 'El abono inicial del separado debe ser mayor que $0.', 'warning');
					}
				} else {
					$('#valorSeparado').val('');
					swal('Falta la compra', 'Busque primero la compra por su número.', 'warning');
				}
			});
		});
	</script>
@endif
<script nonce="{!! csp_nonce() !!}">
	function calculadora() {
		var valorTotal = $('#Total').val();
		valorTotal = valorTotal.replace(/,/g, '').replace('.', '');
		if (valorTotal > 0) {
			total = numberFormat(valorTotal, 0)
			$('#valorTotal').val(total);
			$("#modalCalculadora").modal("show");
		}
		$('#modalCalculadora').on('keyup', '#valorCliente', function () {
			var valorCliente = $('#valorCliente').val();
			valorCliente = valorCliente.replace(/,/g, '').replace('.', '');
			if (valorCliente > 0) {
				dineroVuelta = parseInt(valorCliente) - parseInt(valorTotal);
				vueltas = numberFormat(dineroVuelta, 0);
				$('#dineroVuelta').val(vueltas);
			}
		});
	};

	$("#btnRenovar").click(function () {
		var tipoCompra = $('#tipo_compra').val();
		var numeroCompra = $('#compra_compra').val();
		$('#tipoCompraRenovacion').val(tipoCompra);
		$('#numeroCompraRenovacion').val(numeroCompra);
		$('#renovarCompra').submit();
	});

	$("#btnRetirar").click(function () {
		var tipoCompra = $('#tipo_compra').val();
		var numeroCompra = $('#compra_compra').val();
		$('#tipoCompraRetiro').val(tipoCompra);
		$('#numeroCompraRetiro').val(numeroCompra);
		$('#retirarCompra').submit();
	});

	$("#btnSeparar").click(function () {
		var tipoCompra = $('#tipo_compra').val();
		var numeroCompra = $('#compra_compra').val();
		$('#tipoCompraSeparado').val(tipoCompra);
		$('#numeroCompraSeparado').val(numeroCompra);
		$('#separarCompra').submit();
	});

	$("#btnAbonar").click(function () {
		var tipoCompra = $('#tipo_compra').val();
		var numeroCompra = $('#compra_compra').val();
		$('#tipoCompraAbono').val(tipoCompra);
		$('#numeroCompraAbono').val(numeroCompra);
		$('#abonarCompra').submit();
	});

	$("#btnVender").click(function () {
		var tipoCompra = $('#tipo_compra').val();
		var numeroCompra = $('#compra_compra').val();
		$('#tipoCompraVenta').val(tipoCompra);
		$('#numeroCompraVenta').val(numeroCompra);
		$('#venderCompra').submit();
	});

	$("#btnCancelar").click(function () {
		swal({
			title: '¿Cancelar separado?',
			text: 'Al cancelar el separado, deberá contactar al administrador del sistema para recuperarlo',
			icon: 'info',
			buttons: {
				confirmar: {
					text: 'Cancelar Cliente',
					className: 'btn-success',
					value: 1,
					visible: true,
					closeModal: false
				},
				denegar: {
					text: 'Cancelar Negocio',
					className: 'btn-primary',
					value: 2,
					visible: true,
					closeModal: false
				},
				cancelar: {
					text: 'Atrás',
					className: 'btn-danger',
					value: 0,
					visible: true,
					closeModal: true
				},
			},
		})
			.then((value) => {
				if (value == 1 || value == 2) {
					$.ajax({
						type: 'POST',
						url: base_url('compras/C_SepararCompras/cancelarSeparados'),
						data: {
							idCompra: $('#compra_id').val(),
							tipoCompra: $('#tipo_compra').val(),
							tipoCancelado: value
						},
						dataType: 'JSON',
						success: function (data) {
							if (data > 0) {
								var myWindow = window.open(base_url() + 'movimiento?idMovimiento=' + data, 'Comprobante', 'directories=no, location=no, menubar=no, status=no, toolbar=no');
								swal('¡Hecho!', 'El separado fue cancelado exitosamente.', 'success');
								$('#compra_compra').trigger('change');
							} else {
								swal('No se canceló', 'El separado no se pudo cancelar. Intente de nuevo.', 'error');
							}
						},
						error: function (error) {
							console.error('Cancelar separado:', error.status, error.statusText);
						}
					});
				}
			});
	});

	$("#btnImagenes").click(function () {
		var compra_id = $('#compra_id').val();
		$("#anclaImagen").prop('href', '');
		var imagenes = 0;
		if (compra_id != '') {
			$.ajax({
				type: 'GET',
				url: base_url() + 'imagenes/C_Imagenes/contar',
				data: { idCompra: compra_id },
				success: function (data) {
					imagenes = data;
					if (imagenes > 0) {
						//Las fotos se piden a foto_compra (con sesión): public/imagen ya no se sirve por URL
						var ruta = '{!! base_url('foto_compra') !!}?idCompra=' + encodeURIComponent(compra_id) + '&n=';
						var i = 0;
						var cad = '<div class="row h-100">';
						let directorioImagen = '';
						let posicion;
						for (i = 0; i < imagenes; i++) {
							posicion = i == 0 ? '' : i;
							directorioImagen = ruta + posicion;
							cad += '<div class="col-sm-4 col-md-4 col-lg-4">\
										<a data-fancybox="gallery" data-type="image" href="'+ directorioImagen + '">\
											<img src="' + directorioImagen + '" class="img-thumbnail" alt="Foto ' + (i + 1) + ' de la compra">\
										</a>\
									</div>';
						}
						cad += '</div>'; // Cierra la fila de imágenes
						cad += '<div class="modal-footer">\
								<p><a href="{!! base_url("subir_imagenes?idCompra=") !!}' + compra_id + '" id="anclaImagenVisor"\
										target="_blank">Subir Imagen</a></p>\
								<button class="btn btn-primary btn-lg" type="button" data-dismiss="modal">\
									<i class="fa fa-times-circle"></i> Cerrar\
								</button>\
							</div>';
						$("#verImagenCompra").html(cad);
						$('#visorImagenes').modal('show');
					} else {
						Codigo.ajaxCodigo(compra_id, 'subirImagenesQR', 'codigoQR');
						$("#anclaImagen").prop('href', '{!! base_url() !!}subir_imagenes?idCompra=' + compra_id);
					}
				}, error: function (e) {
					console.error('Imágenes de la compra:', e.status, e.statusText);
				}
			});
		} else {
			swal('Falta la compra', 'Consulte primero una compra para ver sus imágenes.', 'warning');
		}
	});
	@php $consulta = request()->query->all(); @endphp
	@if (isset($consulta['print']))
		@php $tipoImpresion = $consulta['print']; @endphp

		@if ($tipoImpresion == 'contrato' || $tipoImpresion == 'contrato_vehiculo')
			ventana = window.open("{!! js_texto($tipoImpresion . '?idCompra=' . rawurlencode(isset($consulta['idCompra']) ? $consulta['idCompra'] : '')) !!}", '_blank', 'noopener,noreferrer');
		@endif

		Codigo.ajaxCodigo('{!! js_texto(isset($consulta['idCompra']) ? $consulta['idCompra'] : '') !!}', 'subirImagenesQR', 'codigoQR');
	@endif
</script>
<!-- Modal Calculadora-->
<!--Script para imprimir factura o comprobante-->
@php $get = fn (string $clave) => $consulta[$clave] ?? null; @endphp
@if ($get('clase') == 'factura')
	@php
		$idFactura = rawurlencode((string) $get('idFactura'));
		$negocio = rawurlencode((string) (! empty($get('negocioId')) ? $get('negocioId') : $sesion->get('negocioId')));
		$tipo = rawurlencode((string) $get('tipo'));
	@endphp
	<script nonce="{!! csp_nonce() !!}">
		var myWindow = window.open('{!! base_url("facturaPOS?idFactura=$idFactura&tipo=$tipo") !!}', 'Factura', 'directories=no, location=no, menubar=no, status=no, toolbar=no, width=320, height=600');
	</script>
	@if ($tipo == 'PRORROGA')
		@php $idTipo = rawurlencode((string) $get('idTipo')); @endphp
		<script nonce="{!! csp_nonce() !!}">
			var tico = $("#tipo_compra").val();
			var randomKey1 = Math.floor(Math.random() * 1000000); // Genera un valor aleatorio para la primera ventana
			var randomKey2 = Math.floor(Math.random() * 1000000); // Genera un valor aleatorio para la segunda ventana

			// Abre la primera ventana
			var myWindow1 = window.open(
				'{!! base_url("comprobantePOS?idTipo=$idTipo&tipo=$tipo") !!}&tico=' + tico + '&key=' + randomKey1 + '&n={!! $negocio !!}',
				'Comprobante1',
				'directories=no, location=no, menubar=no, status=no, toolbar=no, width=320, height=600'
			);

			// Abre la segunda ventana
			setTimeout(function () {
				var myWindow2 = window.open(
					'{!! base_url("comprobantePOS?idTipo=$idTipo&tipo=$tipo") !!}&tico=' + tico + '&key=' + randomKey2 + '&n={!! $negocio !!}',
					'Comprobante2',
					'directories=no, location=no, menubar=no, status=no, toolbar=no, width=320, height=600'
				);
			}, 2000);

		</script>
	@endif

@elseif ($get('clase') == 'comprobante' || $get('tipo') == 'PRORROGA')
	@php
		$idTipo = rawurlencode((string) $get('idTipo'));
		$negocio = rawurlencode((string) (! empty($get('negocioId')) ? $get('negocioId') : $sesion->get('negocioId')));
		$tipo = rawurlencode((string) $get('tipo'));
	@endphp
	<script nonce="{!! csp_nonce() !!}">
		var tico = $("#tipo_compra").val();
		var randomKey1 = Math.floor(Math.random() * 1000000);
		var randomKey2 = Math.floor(Math.random() * 1000000);

		var myWindow1 = window.open(
			'{!! base_url("comprobantePOS?idTipo=$idTipo&tipo=$tipo") !!}&tico=' + tico + '&key=' + randomKey1 + '&n={!! $negocio !!}',
			'Comprobante1',
			'directories=no, location=no, menubar=no, status=no, toolbar=no, width=320, height=600'
		);

		setTimeout(function () {
			var myWindow2 = window.open(
				'{!! base_url("comprobantePOS?idTipo=$idTipo&tipo=$tipo") !!}&tico=' + tico + '&key=' + randomKey2 + '&n={!! $negocio !!}',
				'Comprobante2',
				'directories=no, location=no, menubar=no, status=no, toolbar=no, width=320, height=600'
			);
		}, 2000);

	</script>
@endif
<!--Fin Script para imprimir factura o comprobante-->
<!--Script para imprimir el egreso si es el caso:-->
@if ($get('movimiento') == 'ok')
	@php $movimiento = rawurlencode((string) $get('idMovimiento')); @endphp
	<script nonce="{!! csp_nonce() !!}">
		var myWindowMov = window.open('{!! base_url("imprimir_movimientos?idMovimiento=$movimiento") !!}', 'Movimiento', 'directories=no, location=no, menubar=no, status=no, toolbar=no');
	</script>
@endif
<!--Fin Script para imprimir el egreso-->
<div class="modal fade" id="modalCalculadora" role="dialog" aria-labelledby="myModalLabel">
	<div class="modal-dialog modal-dialog-centered modal-lg" role="document">
		<div class="modal-content">
			<div class="modal-header">
				<h4 class="modal-title" id="myModalLabel">
					<i class="fa fa-calculator" aria-hidden="true"></i> Calcular el vuelto
				</h4>
				<button class="close" type="button" data-dismiss="modal" aria-label="Cerrar">
					<span aria-hidden="true">×</span>
				</button>
			</div>

			<div class="modal-body form-horizontal">
				<div class="form-inline">
					<label for="valorTotal"
						class="col-sm-4 col-md-4 col-lg-4 col-form-label font-weight-bold text-right"> Valor a Pagar
					</label>
					<div class="col-sm-8 col-md-8 col-lg-8">
						<div class="input-group mb-1">
							<div class="input-group-prepend">
								<div class="input-group-text">
									<i class="fa fa-money-bill"></i>
								</div>
							</div>
								{!! form_input($valorTotal = array(
									'type' => 'text',
									'id' => 'valorTotal',
									'name' => 'valorTotal',
									'class' => 'form-control',
									'required' => 'ok'
								)) !!}
						</div>
					</div>
				</div>
				<div class="form-inline">
					<label for="valorCliente"
						class="col-sm-4 col-md-4 col-lg-4 col-form-label font-weight-bold text-right"> Dinero Entregado
					</label>
					<div class="col-sm-8 col-md-8 col-lg-8">
						<div class="input-group mb-1">
							<div class="input-group-prepend">
								<div class="input-group-text">
									<i class="fa fa-hand-holding-usd"></i>
								</div>
							</div>
								{!! form_input($valorCliente = array(
									'type' => 'text',
									'id' => 'valorCliente',
									'name' => 'valorCliente',
									'data-dl-keyup' => 'autoFormato(this)',
									'data-dl-change' => 'autoFormato(this)',
									'class' => 'form-control'
								)) !!}
						</div>
					</div>
				</div>
				<div class="form-inline">
					<label for="dineroVuelta"
						class="col-sm-4 col-md-4 col-lg-4 col-form-label font-weight-bold text-right"> Dinero a Regresar
					</label>
					<div class="col-sm-8 col-md-8 col-lg-8">
						<div class="input-group mb-1">
							<div class="input-group-prepend">
								<div class="input-group-text">
									<i class="fa fa-money-bill-wave"></i>
								</div>
							</div>
								{!! form_input($dineroVuelta = array(
									'type' => 'text',
									'id' => 'dineroVuelta',
									'name' => 'dineroVuelta',
									'class' => 'form-control'
								)) !!}
						</div>
					</div>
				</div>
			</div>
			<div class="modal-footer">
				<button class="btn btn-secondary" type="button" data-dismiss="modal">
					<i class="fa fa-arrow-left"></i> Atrás
				</button>
			</div>
		</div>
	</div>
</div>
<div class="modal fade" id="subirImagenesQR" tabindex="-1" role="dialog" aria-hidden="true">
	<div class="modal-dialog modal-dialog-centered modal-lg" role="dialog">
		<div class="modal-content">
			<nav>
				<div class="nav nav-tabs" id="nav-tab" role="tablist">
					<a class="nav-link active" id="nav-home-tab" data-toggle="tab" href="#nav-home" role="tab"
						aria-controls="nav-home" aria-selected="true">
						<h4 class="modal-title">
							Código QR de la Compra <i class="fas fa-qrcode"></i>
						</h4>
					</a>
					<a class="nav-link" id="nav-profile-tab" data-toggle="tab" href="#nav-profile" role="tab"
						aria-controls="nav-profile" aria-selected="false">
						<h4 class="modal-title">
							QR Etiquetas <i class="fas fa-print"></i>
						</h4>
					</a>
				</div>
			</nav>
			<div class="tab-content" id="nav-tabContent">
				<div class="tab-pane fade show active" id="nav-home" role="tabpanel" aria-labelledby="nav-home-tab">
					<div class="modal-body">
						<div class="text-center" id="codigoQR">
						</div>
					</div>
					<div class="modal-footer">
						<p><a href="{!! base_url("subir_imagenes?idCompra={compra_id}") !!}" id="anclaImagen"
								target="_blank">Subir Imagen</a></p>
						<button class="btn btn-primary btn-lg" type="button" data-dismiss="modal">
							<i class="fa fa-times-circle"></i> Cerrar
						</button>
					</div>
				</div>
				<div class="tab-pane fade" id="nav-profile" role="tabpanel" aria-labelledby="nav-profile-tab">
					<div class="modal-body">
						<div class="text-center">
							<img src="{!! base_url('assets/img/Estiquer.jpg') !!}" alt="Ejemplo de la etiqueta QR impresa">
						</div>
					</div>
					<div class="modal-footer">
						<button class="btn btn-secondary btn-lg" data-dl-click="imprimirEtiqueta()" type="button">
							<i class="fas fa-print"></i> Imprimir
						</button>
						<button class="btn btn-primary btn-lg" type="button" data-dismiss="modal">
							<i class="fa fa-times-circle"></i> Cerrar
						</button>
					</div>
				</div>
			</div>
		</div>
	</div>
</div>

<script nonce="{!! csp_nonce() !!}">
	function imprimirEtiqueta() {
		var compraId = $('#idCompra').val();
		var tipoCompra = $('#tipo_compra').val();
		if (compraId == undefined || compraId == 'false') {
			compraId = $('#compra_id').val();
		}
		if (compraId != '') {
			var myWindow = window.open(base_url('estiquer?idCompra=' + compraId + '&tipoCompra=' + tipoCompra), 'mi_ventana');
		} else {
			swal('Falta la compra', 'Consulte primero una compra para imprimir su etiqueta.', 'warning');
		}
		var compraCompraQr = $("#compraCompraQr").val();
		if (compraCompraQr != '') {
			$('#compra_compra').val(compraCompraQr);
		}
	}

	$(document).ready(function () {
		let tipoCompra = $('#tipo_compra').val();
		let compraQR = $("#compraCompraQr").val();
		if (tipoCompra == 2 || tipoCompra == 5) {
			//Solo en pantallas con el campo del QR y la consulta cargada (antes: error en venta/separado/abono de almacén)
			if (compraQR && typeof consultaComprasAlmacen === 'function') {
				$('#compra_compra').val(compraQR);
				consultaComprasAlmacen(compraQR, tipoCompra);
			}
		}
	});
</script>

<!-- Visor de imágenes (fancybox 3): una hoja <link> en el cuerpo es válida en HTML5 y solo la cargan las pantallas de compras -->
<link rel="stylesheet" href="{!! asset_v('assets/css/fancybox.min.css') !!}">
<script src="{!! asset_v('assets/js/jquery.fancybox.min.js') !!}"></script>

<div class="modal fade" id="visorImagenes" tabindex="-1" role="dialog" aria-hidden="true">
	<div class="modal-dialog modal-dialog-centered modal-lg">
		<div class="modal-content">
			<div class="modal-header">
				<h4 class="modal-title">
					Imágenes de la compra <i class="fas fa-images"></i>
				</h4>
				<button class="close" type="button" data-dismiss="modal" aria-label="Cerrar">
					<span aria-hidden="true">×</span>
				</button>
			</div>
			<div class="modal-body" id="verImagenCompra">

			</div>
		</div>
	</div>
</div>

<script nonce="{!! csp_nonce() !!}">
	// Función que habilita o deshabilita el ibnput dependiendo del estado del checkox
	function toggleInput() {
		var checkbox = document.getElementById('toggleAbono');
		var inputField = document.getElementById('abono');

		if ($('#sobrecosto').val() == '0' && $('#mesesVencidos').val() == '0') {
			if (checkbox.checked) {
				inputField.disabled = false;
			} else {
				inputField.disabled = true;
				inputField.value = 0;
			}
		} else {
			swal('Abono no permitido', 'No se puede abonar a capital mientras el contrato tenga sobrecosto de retiro y meses vencidos: primero póngalo al día.', 'warning');
			checkbox.checked = false;
		}
	}

	$('#abono').on('input', function () {
		let valor_original = $("#original").val();
		valor_original = parseFloat(valor_original.replace(/,/g, ''));					// Eliminar cualquier coma en valor_original

		let value = $(this).val();
		value = value.replace(/,/g, '');												// Eliminar cualquier coma antes de la validación

		let abono_value = parseFloat(value);
		if (isNaN(abono_value)) { 														// Asegurarse de que el valor es un número válido (y no un string vacío)
			return; 																	// Si no es un número, no hacer nada
		}

		if (abono_value >= valor_original) {			// Validar que el value no supere el valor_original
			$("#ttAlert").text("El abono no puede superar el total de retroventa.");	// Si el abono es mayor o que valor_original, mostramos un mensaje o limitamos el valor
			$(this).val(valor_original - 50);											// Setear el valor de total_abono al máximo permitido
			abono_value = valor_original - 50;
		}
	})

	$(document).ready(function () {
		// Verificar si hay datos en sessionStorage
		let mediosPagoGuardados = sessionStorage.getItem('jsonmediospago');

		if (mediosPagoGuardados) {
			// Convertir JSON a objeto
			let pagos = JSON.parse(mediosPagoGuardados);

			if (Object.keys(pagos).length > 0) {
				// Mostrar el botón con el ojo
				$('#btnTiposPago').show();

				// Forzar el cambio del selector a 7 para activar multipago
				$('#tipo_pago').val(7).trigger('change');
			}
		}

		// Evento para mostrar el modal con los datos guardados
		$('#btnTiposPago').on('click', function () {
			const Total = $("#Total").val();
			modalMP(Total, true);
		});

		// Evento cuando cambia el tipo de pago
		$('#tipo_pago').on('change', function () {
			const tipo = $(this).val();

			if (Number(tipo) === 7) {

				const Total = Number($('#Total').val().replace(/,/g, '')) || 0;

				if (Total > 0 && !isNaN(Total)) {
					modalMP(Total);
				} else {
					swal('Falta el valor', 'Para usar el multipago agregue primero el artículo con su valor.', 'info');
					$(this).val(1).trigger('change');
				}
			}
		});
	});


	const modalMP = (Total, edit = false) => {
		let content = document.createElement('div');
		content.id = 'medios_pago';

		const $tiposPago = JSON.parse('{!! json_encode($tiposPago ?? [], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}');

		let html = '';
		Object.entries($tiposPago).forEach(([key, nombre]) => {
			if (Number(key) !== 7) {
				let valor = '';

				if (edit) {
					const data = JSON.parse(sessionStorage.getItem('jsonmediospago')) || {};
					valor = data[key] || '';
				}

				html += `
					<label>${nombre}:</label>
					<input id="input_${key}" class="form-control inputMedioPago" type="number" placeholder="Ingrese cantidad de ${nombre}" min="0" value="${valor}">
				`;
			}
		});

		content.innerHTML = html;

		swal({
			title: `Ingrese los montos, no puedes superar ${Total}`,
			content: content,
			buttons: {
				guardar: {
					text: 'Guardar',
					className: 'btn-success',
					value: 'guardar',
					closeModal: true
				},
				cancelar: {
					text: 'Cancelar',
					className: 'btn-danger',
					value: 'cancelar',
					closeModal: true
				},
			},
		}).then((btnValue) => {
			if (btnValue === 'cancelar') {
				// Acción de cancelación
				sessionStorage.removeItem('jsonmediospago');
				$("#tipo_pago").val(1).trigger('change');
				$("#jsonMediosPago").val();
				$('#btnTiposPago').hide();
			} else if (btnValue === 'guardar') {
				// Acción de guardar
				let pagos = {};
				let totalPagos = 0;
				let totalPermitido = parseFloat($("#Total").val().replace(/[.,]/g, '')) || 0;

				// Obtener valores de los inputs y calcular totalPagos
				document.querySelectorAll('#medios_pago input').forEach(input => {
					let id = input.id.replace('input_', '');
					let valor = parseFloat(input.value.replace(/[.,]/g, '')) || 0;
					if (valor > 0) {
						pagos[id] = valor;
						totalPagos += valor;
					}
				});

				if (totalPagos !== totalPermitido) {
					swal("Error", "La suma de los medios de pago debe ser igual al total de la venta.", "error");
					$("#tipo_pago").val(1).trigger('change');
				} else {
					// Si pasa las validaciones, guarda los datos
					sessionStorage.setItem('jsonmediospago', JSON.stringify(pagos));
					$("#jsonMediosPago").val(JSON.stringify(pagos));
					swal("Correcto", "Los medios de pago quedaron registrados correctamente.", "success");
					$('#btnTiposPago').show();
				}
			}
		});


		if (window.multipagoEscuchando) return; //el listener se registra una sola vez
		window.multipagoEscuchando = true;
		document.addEventListener('input', function (event) {
			const Total = parseFloat($("#Total").val().replace(/[.,]/g, '')); //"2,800,000" -> 2800000
			if (event.target.classList.contains('inputMedioPago')) {
				// Solo permite números
				event.target.value = event.target.value.replace(/\D/g, '');

				// Obtener la sumatoria de todos los valores de inputs con la clase 'inputMedioPago'
				let sum = 0;
				const inputs = document.querySelectorAll('.inputMedioPago');
				inputs.forEach(function (input) {
					sum += parseFloat(input.value) || 0; // Sumar los valores, si el valor no es un número, se toma como 0
				});

				// Verificar si la suma supera el total
				if (sum > Total) {
					event.target.value = event.target.value.substring(0, event.target.value.length - 1); // Elimina el último caracter
					alert('La suma no puede superar el total.');
				}
			}
		});



	}

	$(document).ready(function () {
		$('[data-toggle="tooltip"]').tooltip();
	});


</script>

<!-- Ronda 7: chip del score del cliente al cargarlo y ayuda de avalúo por peso/subgrupo (solo sugerencia, no escribe campos) -->
<script src="{!! asset_v('assets/js/score-cliente.js') !!}" defer></script>
<script src="{!! asset_v('assets/js/avaluo-compras.js') !!}" defer></script>
</body>

</html>