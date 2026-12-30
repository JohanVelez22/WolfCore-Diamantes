{{-- informes/inventario/V_Script_Inventarios de CodeIgniter (referencia) --}}
	<script nonce="{!! csp_nonce() !!}">
		//Disparar evento para mostrar gramaje en condiciones
		$(".opcionInventario").on('change', function(){
			const data = $(this).attr("id");
			if(data != 'joye' && data != 'oro'){
				$("#divGramaje").fadeOut();
				$("#grMenor, #grMayor").val('');
				return;
			}
			$("#divGramaje").fadeIn();
		});

		// Filtrar teclas no permitidas
		$('#prMayor, #prMenor, #grMayor, #grMenor, #prMayor1, #prMenor1').on('keypress', function(event) {
			var tecla = event.which || event.keyCode;
			var teclaStr = String.fromCharCode(tecla);

			// Solo permitir números, punto, coma y backspace
			if (!/[\d.]/.test(teclaStr) && tecla !== 8) {  // 8 es el código de backspace
				event.preventDefault();
			}
		});

	</script>
	
	<script nonce="{!! csp_nonce() !!}">
		//Disparar evento para limpiar los detalles:
		$("#btnAcumulado").click(function(){
			var tipoAcumulado  = $('#tipoCompras').val();
			var fechaAcumulado = $('#fechaLimite').val();
			var informeGlobal =  $('#informeGlobal').val();
			$('#tipoAcumulado').val(tipoAcumulado);
			$('#fechaAcumulado').val(fechaAcumulado);
			if ($("#informeGlobal").prop('checked')) {
				$('#informeGeneral').val(informeGlobal);	
			}
			$('#formInventarioAcumulado').submit();
		});

		
		function consultarSubgrupo(controlID){
			var grupo_id = $('#grupo'+controlID).val();
			SubGrupo.ajaxSubgrupo('{!! base_url() !!}consultar_subgrupo',controlID,grupo_id);
		};
		$(document).ready(function() {
			if($('#grupo').prop('checked')) {
				$('#grupo1').removeAttr('disabled', true);
				$('#grupo1').prop('required', true);
				$('#subgrupo1').removeAttr('disabled', true);
				$('#subgrupo1').prop('required', true);
			} else {
				$('#grupo1').removeAttr('required', true);
				$('#grupo1').prop('disabled', true);
				$('#subgrupo1').removeAttr('required', true);
				$('#subgrupo1').prop('disabled', true);
			}
			$("#opcionInventario").change(function() {
				if($('#grupo').prop('checked')) {
					$('#grupo1').removeAttr('disabled', true);
					$('#grupo1').prop('required', true);
					$('#subgrupo1').removeAttr('disabled', true);
					$('#subgrupo1').prop('required', true);
				} else {
					$('#grupo1').removeAttr('required', true);
					$('#grupo1').prop('disabled', true);
					$('#subgrupo1').removeAttr('required', true);
					$('#subgrupo1').prop('disabled', true);
				}
			});
		});
		$(document).ready(function() {
			if($('#inventarioVigente').prop('checked')) {
				$('#fechaHasta').removeAttr('disabled', true).prop('required', true);
				$('#fechaDesde').removeAttr('disabled', true).prop('required', true);
			} else {
				$('#fechaDesde').val(null).removeAttr('required', true).prop('disabled', true);
				$('#fechaHasta').val(null).removeAttr('required', true).prop('disabled', true);
			}
			$("#inventarioVigente").change(function() {
				if($('#opcionFechas').prop('checked')) {
					$('#fechaDesde').removeAttr('disabled', true).prop('required', true);
					$('#fechaHasta').removeAttr('disabled', true).prop('required', true);
				} else {
					$('#fechaDesde').val(null).removeAttr('required', true).prop('disabled', true);
					$('#fechaHasta').val(null).removeAttr('required', true).prop('disabled', true);
				}
			});
		});
		$(document).ready(function() {
			if($('#inventarioVigente').prop('checked')) {
				$('#fechaLimite').removeAttr('disabled', true).prop('required', true);
			} else {
				$('#fechaLimite').val(null).removeAttr('required', true).prop('disabled', true);
			}
			$("#inventarioVigente").change(function() {
				if($('#opcionLimite').prop('checked')) {
					$('#fechaLimite').removeAttr('disabled', true).prop('required', true);
				} else {
					$('#fechaLimite').val(null).removeAttr('required', true).prop('disabled', true);
				}
			});
		});
		$(document).ready(function() {
			if($('#opcionAlmacena').prop('checked')) {
				$('#Almacenamiento').removeAttr('disabled', true).prop('required', true);
			} else {
				$('#Almacenamiento').removeAttr('required', true).prop('disabled', true);
			}
			$("#inventarioVigente").change(function() {
				if($('#opcionAlmacena').prop('checked')) {
					$('#Almacenamiento').removeAttr('disabled', true).prop('required', true);
				} else {
					$('#Almacenamiento').removeAttr('required', true).prop('disabled', true);
				}
			});
		});
		$(document).ready(function() {
			if($('#opcionPlazo').prop('checked')) {
				$('#Plazo').removeAttr('disabled', true).prop('required', true);
			} else {
				$('#Plazo').removeAttr('required', true).prop('disabled', true);
			}
			$("#inventarioVigente").change(function() {
				if($('#opcionPlazo').prop('checked')) {
					$('#Plazo').removeAttr('disabled', true).prop('required', true);
				} else {
					$('#Plazo').removeAttr('required', true).prop('disabled', true);
				}
			});
		});
	</script>
	@if (isset($conDatatables) && $conDatatables==true)
		<script nonce="{!! csp_nonce() !!}">
			var ruta              = "{!! js_texto($linkRuta) !!}";
			var titulo            = "{!! js_texto($tittle) !!}";
			@if (isset($global) && $global == true)
				var cabecera          = "Informe Global de las Compraventas Activas";
				var cabeceraImpresion = "<center><h2>Informe Global de las Compraventas</h2> </center> <br> <b> Impresión:</b> {!! date('Y-m-d') !!}";
			@else
				var cabecera          = "{!! js_texto($sesion->get('negocioPropietario')) !!}\n {!! js_texto($sesion->get('negocio')) !!}\n {!! js_texto($sesion->get('negocioNit')) !!}\n {!! js_texto($sesion->get('negocioDireccion')) !!}\n {!! js_texto($sesion->get('negocioTelefono')) !!}\n";
				var cabeceraImpresion = "<center><h2>{!! js_texto(html_escape($sesion->get('negocioPropietario'))) !!}</h2> <h2>{!! js_texto(html_escape($sesion->get('negocio'))) !!}</h2> <h3>{!! js_texto(html_escape($sesion->get('negocioNit'))) !!}</h3> <h3>{!! js_texto(html_escape($sesion->get('negocioDireccion'))) !!}</h3> <h3>{!! js_texto(html_escape($sesion->get('negocioTelefono'))) !!}</h3></center> <br> <b> Impresión:</b> {!! date('Y-m-d') !!}";
			@endif
			var dataReporte       = "Impresión: {!! date('Y-m-d') !!}\n";
			var tamañoHoja        = '{!! js_texto($datosReporte['tamañoHoja']) !!}';
			var orientacionHoja   = '{!! js_texto($datosReporte['orientacionHoja']) !!}';
			$(document).ready(function() {
				var table = $('#tblInventarios').DataTable( {
					scrollX        : true,
					scrollCollapse : true,
					ordering       : false,
					pageLength     : 35,
					pagingType     : "full_numbers",
					language       : {
						"url": "{!! base_url() !!}assets/js/spanish.json",
					},
					dom: 'Bfrtip',
					buttons: [
						{
							titleAttr:'Atrás',
							text: '<i class="fas fa-arrow-circle-left"></i>',
							action: function () {
								window.location.href= base_url()+ruta;
							},
							className: 'btn btn-primary'
						},{
							titleAttr     : 'Exportar a Excel',
							text          : '<i class="fas fa-file-excel"></i>',
							extend        : 'excelHtml5',
							title         : cabecera,
							messageTop    : dataReporte,
							className     : 'btn btn-success',
							filename      : {!! \App\Support\Interfaz::nueva() ? 'titulo' : "'Caja Detallado'" !!},
							exportOptions : {
								header  : true,
								columns : ':visible'
							}
						},{
							titleAttr     : 'Exportar a PDF',
							text          : '<i class="fas fa-file-pdf"></i>',
							extend        : 'pdfHtml5',
							orientation   : orientacionHoja,
							pageSize      : tamañoHoja,
							title         : cabecera,
							margin        : [10, 5, 5, 10],
							messageTop    : dataReporte,
							filename      : titulo,
							className     : 'btn btn-danger',
							messageBottom : 'PDF creado por WolfCore Diamantes',
							customize: function(doc) {
								doc['body'] = {
									tableBody: {
										fontSize  : 8,
									},
								};
								doc['footer'] = (function(page, pages) {
									return {
										columns: [
											{
												alignment: 'center',
												text: [
													' Pagina ',
													{ text: page.toString(), italics: true },' de ',
													{ text: pages.toString(), italics: true },
													' Paginas '
												]
										}],
										margin: [10, 0]
									}
								});
							}
						},{
							titleAttr  : 'Imprimir',
							text       : '<i class="fa fa-lg fa-print"></i>',
							title      : titulo,
							messageTop : cabeceraImpresion,
							message    : cabeceraImpresion,
							extend     : 'print',
							className  : 'btn btn-warning',
							customize: function(doc) {
								doc['body'] = {
									tableBody: {
										fontSize  : 8,
									},
								};
								doc['footer'] = (function(page, pages) {
									return {
										columns: [
											{
												alignment: 'center',
												text: [
													' Pagina ',
													{ text: page.toString(), italics: true },' de ',
													{ text: pages.toString(), italics: true },
													' Paginas '
												]
										}],
										margin: [10, 0]
									}
								});
							}
						}
					]
				})
			})
		</script>
	@endif
</body>
</html>