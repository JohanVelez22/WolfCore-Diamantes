{{-- informes/caja/V_Script_Caja de CodeIgniter (referencia) --}}
	<script nonce="{!! csp_nonce() !!}">
		$(document).ready(function() {
			if($('#operaciones').prop('checked')) {
				$('#operacionTipo').removeAttr('disabled', 'ok');
				$('#operacionTipo').prop('required', 'ok');
			} else {
				$('#operacionTipo').removeAttr('required', 'ok');
				$('#operacionTipo').prop('disabled', 'ok');
			}
			if(!$('#detallado').prop('checked')) {
				$('#fechaHasta').removeAttr('disabled', 'ok');
				$('#fechaHasta').prop('required', 'ok');
			} else {
				$('#fechaHasta').removeAttr('required', 'ok');
				$('#fechaHasta').prop('disabled', 'ok');
			}
			$("#cajaDiario").change(function() {
				if($('#operaciones').prop('checked')) {
					$('#operacionTipo').removeAttr('disabled', 'ok');
					$('#operacionTipo').prop('required', 'ok');
				} else {
					$('#operacionTipo').removeAttr('required', 'ok');
					$('#operacionTipo').prop('disabled', 'ok');
				}
				if(!$('#detallado').prop('checked')) {
					$('#fechaHasta').removeAttr('disabled', 'ok');
					$('#fechaHasta').prop('required', 'ok');
					$('#fechaHasta').val($('#fecha').val());
				} else {
					$('#fechaHasta').val('');
					$('#fechaHasta').removeAttr('required', 'ok');
					$('#fechaHasta').prop('disabled', 'ok');
				}
			});
		});
	</script>
	@if (isset($conDatatables) && $conDatatables==true)
		<script nonce="{!! csp_nonce() !!}">
			var saldo       = "{!! js_texto(isset($datosReporte['saldoInicial']) ? $datosReporte['saldoInicial']: '') !!}";
			var tipoReporte = "{!! js_texto($informeTipo) !!}";
			if (saldo!=0 && tipoReporte==5) {
				saldoExport = "\nSaldo Inicial: "+numberFormat(saldo, 0);
				saldoPrint  = "<br><b> Saldo Inicial:</b> "+(saldo<0?'-':'')+numberFormat(saldo, 0);
			} else {
				saldoExport = '';
				saldoPrint  = '';
			}
			var titulo            = "{!! js_texto($tittle) !!}";
			var cabecera          = "{!! js_texto($sesion->get('negocioPropietario')) !!}\n {!! js_texto($sesion->get('negocio')) !!}\n {!! js_texto($sesion->get('negocioNit')) !!}\n {!! js_texto($sesion->get('negocioDireccion')) !!}\n {!! js_texto($sesion->get('negocioTelefono')) !!}";
			var dataReporte       = "Impresión: {!! date('Y-m-d') !!}\n Fecha: {!! js_texto($datosReporte['fechaReporte']) !!}"+saldoExport;
			var cabeceraImpresion = "<center><h3>{!! js_texto(html_escape($sesion->get('negocioPropietario'))) !!}</h3> <h3>{!! js_texto(html_escape($sesion->get('negocio'))) !!}</h3> <h4>{!! js_texto(html_escape($sesion->get('negocioNit'))) !!}</h4> <h4>{!! js_texto(html_escape($sesion->get('negocioDireccion'))) !!}</h4> <h4>{!! js_texto(html_escape($sesion->get('negocioTelefono'))) !!}</h4></center> <br> <b> Impresión:</b> {!! date('Y-m-d') !!}<br><b> Fecha:</b> {!! js_texto(html_escape($datosReporte['fechaReporte'])) !!} "+saldoPrint;
			var tamañoHoja        = '{!! js_texto($datosReporte['tamañoHoja']) !!}';
			var orientacionHoja   = '{!! js_texto($datosReporte['orientacionHoja']) !!}';
			$(document).ready(function() {
				var table = $('#tblCaja').DataTable( {
					scrollX        : true,
					scrollCollapse : true,
					ordering       : false,
					pageLength     : 35,
					lengthMenu: [
						[ 15, 35, 55,-1],
						[ '15', '35', '55 ','Mostrar Todo']
					],
					stateSave: false,
					columnDefs: [ {
						targets: null,
						visible: false
						} 
					],
					pagingType     : "full_numbers",
					language       : {
						"url"     : "{!! base_url() !!}assets/js/spanish.json",
						"buttons" : {
							"pageLength": {
							_    : "<i class='fas fa-list-alt'></i> %d",
							'-1' :"<i class='fas fa-list-alt'></i> Mostrar Todo"
							}
						}
					},
					dom: 'Bfrtip',
					buttons: [
						{
							titleAttr:'Atrás',
							text: '<i class="fas fa-arrow-circle-left"></i>',
							action: function () {
								window.location.href= base_url()+'operaciones_diarias';
							},
							className: 'btn btn-primary'
						},{
							titleAttr     : 'Exportar a Excel',
							text          : '<i class="fas fa-file-excel"></i>',
							extend        : 'excelHtml5',
							title         : ''+cabecera+'',
							messageTop    : ''+dataReporte+'',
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
							orientation   : ''+orientacionHoja+'',
							pageSize      : ''+tamañoHoja+'',
							title         : ''+cabecera+'',
							margin        : [ 0, 0, 0, 0 ],
							messageTop    : ''+dataReporte+'',
							filename      : ''+titulo+'',
							className     : 'btn btn-danger',
							messageBottom : 'PDF creado por WolfCore Diamantes'
						},{
							titleAttr  : 'Imprimir',
							text       : '<i class="fa fa-lg fa-print"></i>',
							title      : ''+titulo+'',
							messageTop : ''+cabeceraImpresion+'',
							message    : ''+cabeceraImpresion+'',
							extend     : 'print',
							className  : 'btn btn-warning',
							customize: function (win) {
								$(win.document.body)
									.css('margin', '30px');
								$(win.document.body).find('thead')
									.css('border', '1px dotted #000');
								$(win.document.body).find('tbody')
									.addClass('table-borderless')
									.css('font-size', '11pt');
								$(win.document.body).find('.footer')
									.css('border', '1px dotted #000');
							}
						},{
							titleAttr:'Cantidad de registros',
							text: '<i class="fas fa-list-alt"></i> 35',
							extend: 'pageLength',
							className: 'btn btn-secondary'
						}
					]
				})
			})
		</script>
	@endif
</body>
</html>