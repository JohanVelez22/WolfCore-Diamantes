{{-- movimientos/V_Script_Movimientos (Proyectodiamantes 3.9.0), convertida literal. --}}
	<!-- =============== CONSULT CLIENT AND CITY ===============-->
	<script nonce="{!! csp_nonce() !!}">
		$(document).on('change', '#idEstado', function(event) {
			var estado = $(this).val();
			if (estado > 0) {
				Ciudad.ajaxCiudad('{!! base_url() !!}consultar_ciudad', estado);
			}
		});
		$(document).on('change', '#idMovimiento', function(event) {
			var movimiento = $(this).val();
			if (movimiento != '') {
				ConceptosMovimientos.ajaxConceptosMovimientos('{!! base_url() !!}obtener_movimientos', movimiento);
				$('#divConceptoNegocios').hide();
				$('#conceptoNegocios').val('');
			} else {
				$('#conceptosMovimientos').html('<option value="">Primero debe elegir el tipo de movimiento</option>');
				$('#divConceptoNegocios').hide();
				$('#conceptoNegocios').val('');
			}
		});
		$(document).on('change', '#conceptosMovimientos', function(event) {
			var movimiento = $(this).val();
			if (movimiento == 127) {
				$('#divConceptoNegocios').show();
				ConceptosNegocios.ajaxConceptosNegocios('{!! base_url() !!}obtener_negocios_egreso');
			} else if (movimiento == 128) {
				$('#divConceptoNegocios').show();
				ConceptosNegocios.ajaxConceptosNegocios('{!! base_url() !!}obtener_negocios_ingreso');
			} else if (movimiento == 129) {
				$('#divConceptoNegocios').show();
				ConceptosNegocios.ajaxConceptosNegocios('{!! base_url() !!}obtener_ingreso_mi_negocio');
			} else if (movimiento == 130) {
				$('#divConceptoNegocios').show();
				ConceptosNegocios.ajaxConceptosNegocios('{!! base_url() !!}obtener_egreso_mi_negocio');
			} else {
				$('#divConceptoNegocios').hide();
				$('#conceptoNegocios').val(''); // Borra la selección hecha
			}
		});
		$(document).ready(function() {
			numeroEgreso = "{!! js_texto(isset($numeroEgreso) ? $numeroEgreso : '') !!}";
			numeroIngreso = "{!! js_texto(isset($numeroIngreso) ? $numeroIngreso : '') !!}";
			$("#idMovimiento").change(function() {
				idMovimiento = $('#idMovimiento').val();
				if (idMovimiento == 1) {
					$('#numeroMovimiento').html(numeroIngreso);
					$('#numero').val(numeroIngreso);
				} else if (idMovimiento == -1) {
					$('#numeroMovimiento').html(numeroEgreso);
					$('#numero').val(numeroEgreso);
				}
			});
		});
		$(document).ready(function() {
			$("#tipo_documento").change(function() {
				id_tipo_documento = $('#tipo_documento').val();
				if (id_tipo_documento == 2) {
					$('#digito').removeAttr('disabled', 'ok');
					$('#apellidos').removeAttr('required', 'ok');
					$('#digito').prop('required', 'ok');
					$('#apellidos').prop('disabled', 'ok');
					$('#cedula').removeAttr('title');
					$('#cedula').attr('title', 'Digite un campo de hasta 15 numeros, seguido de un guión y un digito de verificación');
					$('#cedula').removeAttr('pattern');
					$('#cedula').attr('pattern', '[0-9]{3,15}(-[0-9]{1,9})');
				} else {
					$('#digito').removeAttr('required', 'ok');
					$('#apellidos').removeAttr('disabled', 'ok');
					$('#digito').prop('disabled', 'ok');
					$('#apellidos').prop('required', 'ok');
					$('#cedula').removeAttr('title');
					$('#cedula').attr('title', 'Digite solo numeros');
					$('#cedula').removeAttr('pattern');
					$('#cedula').attr('pattern', '[0-9]{3,15}');
				}
			});
		});
	</script>
	</body>

	</html>