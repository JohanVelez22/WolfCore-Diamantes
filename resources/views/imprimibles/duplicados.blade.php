@extends('layouts.ci')

{{-- Duplicados (imprimibles/V_Duplicados, Proyectodiamantes 3.9.0). El modal y el script iban después de V_Modal_Negocio. --}}
@section('contenido')
@php $sesion = app(\App\Support\CodeIgniter\SesionCi::class); @endphp
	<!-- Main section-->
	<section class ="section-container">
		<!-- Page content-->
		<div class="content-wrapper">
			<div class="content-heading">
				<div>
					Duplicados <i class="far fa-clone"></i>
					<small>Vuelva a imprimir el comprobante de una operación</small>
				</div>
			</div>
			<div class="container-fluid">
				<form class="form-horizontal" id="duplicarOperaciones">
					<!-- START card-->
					<div class="card border-primary mb-3">
						<!-- START card-header-->
						<div class="card-header bg-primary text-white">
							<strong>
								Duplicado de Movimientos <i class="far fa-clone"></i>
							</strong>
						</div>
						<!-- END card-header-->
						<!-- START card-body-->
						<div class="card-body">
							<fieldset class="form-group mb-4">
								<div class="row">
									<legend class="col-sm-2 col-md-2 col-lg-2 col-form-label font-weight-bold text-center">Operación a duplicar</legend>
									<div class="col-sm-10 col-md-10 col-lg-10" id="idOperacion">
										<div class="c-radio">
											<label>
												<input type="radio" id="compra" name="idOperacion" value="compra" checked>
												<span class="fa fa-box-open"></span> Compra
											</label>
										</div>
										<div class="c-radio">
											<label>
												<input type="radio" id="renovacion" name="idOperacion" value="renovacion">
												<span class="fa fa-sync-alt"></span> Renovación
											</label>
										</div>
										<div class="c-radio">
											<label>
												<input type="radio" id="retroventa" name="idOperacion" value="retroventa">
												<span class="fa fa-upload"></span> Retroventa
											</label>
										</div>
										<div class="c-radio">
											<label>
												<input type="radio" id="venta" name="idOperacion" value="venta">
												<span class="fas fa-cart-arrow-down"></span> Venta
											</label>
										</div>
										<div class="c-radio">
											<label>
												<input type="radio" id="separado" name="idOperacion" value="separado">
												<span class="fas fa-dollar-sign"></span> Separado
											</label>
										</div>
										<div class="c-radio">
											<label>
												<input type="radio" id="abono" aria-label="Abono a capital" name="idOperacion" value="abono">
												<span class="fas fa-hand-holding-usd"></span> Abono
											</label>
										</div>
										<div class="c-radio">
											<label>
												<input type="radio" id="movimiento" name="idOperacion" value="movimiento">
												<span class="fas fa-exchange-alt"></span> Movimiento de Caja
											</label>
										</div>
									</div>
									</div>
							</fieldset>
							<div class="form-group row mb-4">
								<label for="tipoOperacion" class="col-sm-2 col-md-2 col-lg-2 col-form-label font-weight-bold text-center"> Tipo de Operación </label>
								<div class="col-lg-6 col-md-6 col-sm-6">
									<div class="input-group mb-1">
										<div class="input-group-prepend">
											<div class="input-group-text">
												<i class="fas fa-tasks"></i>
											</div>
										</div>
											@php $selectTipo  = array(
												'id'       => 'tipoOperacion', 
												'name'     => 'tipoOperacion', 
												'class'    => 'form-control',
												'required' => 'ok'
											);
											$control = $sesion->get('control');
											if ($control[4]==1):
												$tipos = array(
													1 => 'Con Restricción',
													3 => 'Con Restricción Mayor',
													4 => 'Con Restricción Vehiculo',
													2 => 'Directa',
													5 => 'Directa Mayor',
												);
											else:
												$tipos = array(
													1 => 'Con Restricción',
													2 => 'Directa',
												);	
											endif;
											echo form_dropdown('tipoOperacion', $tipos, '', $selectTipo); @endphp
									</div>
								</div>
							</div>
							<div class="form-group row mb-4">
								<label for="resolucion" class="col-sm-2 col-md-2 col-lg-2 col-form-label font-weight-bold text-center"> Seleccione Resolución </label>
								<div class="col-lg-6 col-md-6 col-sm-6">
									<div class="input-group mb-1">
										<div class="input-group-prepend">
											<div class="input-group-text">
												<i class="fas fa-tasks"></i>
											</div>
										</div>
											@php $selectNumeracion  = array(
												'id'       => 'resolucion', 
												'name'     => 'resolucion', 
												'class'    => 'form-control',
												'required' => 'ok'
											);	
											echo form_dropdown('resolucion', $resoluciones, '', $selectNumeracion); @endphp
									</div>
								</div>
							</div>
							<div class="form-group row mb-4">
								<label for="labelNumero" id="labelNumero" class="col-sm-2 col-md-2 col-lg-2 col-form-label font-weight-bold text-center">
									Compra Nº
								</label>
								<div class="col-lg-6 col-md-6 col-sm-6">
									<div class="input-group mb-2">
										<div class="input-group-prepend">
											<div class="input-group-text">
												<i class="fas fa-sort-numeric-down"></i>
											</div>
										</div>
											{!! form_input($numeroAnulado = array(
													'type'        => 'text',
													'id'          => 'numeroAnulado', 'aria-label' => 'Número de la operación', 'autofocus' => 'autofocus',
													'name'        => 'numeroAnulado',
													'class'       => 'form-control',
													'required'    => 'ok'
												)) !!}
									</div>
								</div>
							</div>
						</div>
						<!-- END card-body-->
						<!-- START card-footer-->
						<div class="card-footer bg-primary">
							<button type="button" class="btn btn-info btn-lg" data-dl-click="mostrarDatosOperacion();">
								<em class="fa fa-info-circle"></em> Información 
							</button>
						</div>
						<!-- END card-footer-->
					</form>
				</div>
			</div>
		</div>
	</section>
	<!-- END Main section-->@endsection

@section('scripts')
	<!-- Modal Anular Movimiento-->
	<div class="modal fade" id="modalDuplicado" role="dialog" aria-labelledby="myModalLabel">
		<div class="modal-dialog modal-dialog-centered modal-lg" role="document">
			<div class="modal-content">
				<div class="modal-header">
					<h4 class="modal-title" id="myModalLabel">
						Duplicado <i class="far fa-clone text-primary"></i>
					</h4>
					<button class="close" type="button" data-dismiss="modal" aria-label="Cerrar">
						<span aria-hidden="true">×</span>
					</button>
				</div>
				<form action="#" method="post" id="duplicarOperaciones" data-dl-submit="btnImpprimirDuplicado(); return false;">
					<div class="modal-body">
						<div class="form-inline">
							<label for="operacionFecha" class="col-sm-4 col-md-4 col-lg-4 col-form-label font-weight-bold text-right"> Fecha </label>
							<div class="col-sm-8 col-md-8 col-lg-8">
								<div class="input-group mb-1">
									<div class="input-group-prepend">
										<div class="input-group-text">
											<i class="fa fa-calendar-check"></i>
										</div>
									</div>
									{!! form_input($operacionFecha = array(
											'type'     => 'date',
											'id'       => 'operacionFecha',
											'name'     => 'operacionFecha',
											'class'    => 'form-control'
										)) !!}
								</div>
							</div>
						</div>

						<div class="form-inline">
							<label for="operacionNumero" class="col-sm-4 col-md-4 col-lg-4 col-form-label font-weight-bold text-right"> Número </label>
							<div class="col-sm-8 col-md-8 col-lg-8">
								<div class="input-group mb-1">
									<div class="input-group-prepend">
										<div class="input-group-text">
											<i class="fa fa-sort-numeric-down"></i>
										</div>
									</div>
									{!! form_input($operacionNumero = array(
											'type'     => 'text',
											'id'       => 'operacionNumero',
											'name'     => 'operacionNumero',
											'class'    => 'form-control'
										)) !!}
									{!! form_input($operacionID = array(
											'type'     => 'hidden',
											'id'       => 'operacionID',
											'name'     => 'operacionID'
										)) !!}
									{!! form_input($operacionTipo = array(
											'type'     => 'hidden',
											'id'       => 'operacionTipo',
											'name'     => 'operacionTipo'
										)) !!}
									{!! form_input($key = array(
											'type'     => 'hidden',
											'id'       => 'key',
											'name'     => 'key'
										)) !!}
								</div>
							</div>
						</div>


						<div class="form-inline">
							<label for="operacionClase" class="col-sm-4 col-md-4 col-lg-4 col-form-label font-weight-bold text-right"> Tipo </label>
							<div class="col-sm-8 col-md-8 col-lg-8">
								<div class="input-group mb-1">
									<div class="input-group-prepend">
										<div class="input-group-text">
											<i class="fa fa-object-group"></i>
										</div>
									</div>
									{!! form_input($operacionClase = array(
											'type'     => 'text',
											'id'       => 'operacionClase',
											'name'     => 'operacionClase',
											'class'    => 'form-control'
										)) !!}
								</div>
							</div>
						</div>

						<div class="form-inline">
							<label for="operacionValor" class="col-sm-4 col-md-4 col-lg-4 col-form-label font-weight-bold text-right"> Valor </label>
							<div class="col-sm-8 col-md-8 col-lg-8">
								<div class="input-group mb-1">
									<div class="input-group-prepend">
										<div class="input-group-text">
											<i class="fa fa-money-bill-alt"></i>
										</div>
									</div>
									{!! form_input($operacionValor = array(
											'type'     => 'text',
											'id'       => 'operacionValor',
											'name'     => 'operacionValor',
											'class'    => 'form-control'
										)) !!}
								</div>
							</div>
						</div>

						<div class="form-inline">
							<label for="observaciones" class="col-sm-4 col-md-4 col-lg-4 col-form-label font-weight-bold text-right"> Observaciones</label>
							<div class="col-sm-8 col-md-8 col-lg-8">
								<div class="input-group">
									<span class="input-group-append input-group-addon">
										<span class="input-group-text">
											<i class="fa fa-info-circle"></i>
										</span>
									</span>
									<textarea class="form-control note-editor" rows="2" minlength="10" maxlength="200" name="observacion"></textarea>
								</div>
							</div>
						</div>
					</div>
					<div class="modal-footer">
						<button type="button" class="btn btn-primary btn-lg" data-dl-click="btnImpprimirDuplicado()">
							<i class="fas fa-clone"></i> Duplicar
						</button>
						<button class="btn btn-info btn-lg" type="button" data-dismiss="modal">
							<i class="fas fa-arrow-circle-left"></i> Atrás
						</button>
					</div>
				</form>
			</div>
		</div>
	</div>	@php $control = $sesion->get('control'); @endphp
	<script nonce="{!! csp_nonce() !!}">
		$(document).ready(function() {
			var permisos_usuario = "@php echo js_texto($control[4]); @endphp";
			$("#idOperacion").change(function() {
				if ($('#compra').prop('checked')) {
					$('#tipoOperacion').empty();
					$('#labelNumero').empty();
					$('#labelNumero').html('Compra Nº');
					$('#tipoOperacion').append('<option value="1">Con restricción</option>');
					if (permisos_usuario==1){
						$('#tipoOperacion').append('<option value="3">Con restricción mayor</option>');
						$('#tipoOperacion').append('<option value="4">Con restricción vehículo</option>');
					}
					$('#tipoOperacion').append('<option value="2">Directa</option>');
					if (permisos_usuario==1){
						$('#tipoOperacion').append('<option value="5">Directa mayor</option>');
					}
				} else if ($('#retroventa').prop('checked')) {
					$('#tipoOperacion').empty();
					$('#labelNumero').empty();
					$('#labelNumero').html('Factura Nº');
					$("#tipoOperacion").change(function() {
						tipoOperacion = $('#tipoOperacion').val();
						$('#labelNumero').html('Retroventa Nº');
					});
					$('#tipoOperacion').append('<option value="1">Compra con restricción</option>');
					if (permisos_usuario==1){
						$('#tipoOperacion').append('<option value="3">Compra con restricción mayor</option>');
						$('#tipoOperacion').append('<option value="4">Compra con restricción vehículo</option>');
					}
					$('#tipoOperacion').append('<option value="-1">Compra con restricción vencida</option>');
					if (permisos_usuario==1){
						$('#tipoOperacion').append('<option value="-3">Compra con restricción mayor vencida</option>');
						$('#tipoOperacion').append('<option value="-4">Compra con restricción vehículo vencida</option>');
					}
				} else if ($('#renovacion').prop('checked')) {
					$('#tipoOperacion').empty();
					$('#labelNumero').empty();
					$('#labelNumero').html('Factura Nº');
					$("#tipoOperacion").change(function() {
						tipoOperacion = $('#tipoOperacion').val();
						if (tipoOperacion==1) {
							$('#labelNumero').html('Factura Nº');
						} else if(tipoOperacion==(3||4)) {
							$('#labelNumero').html('Renovación Nº');
						}
					});
					$('#tipoOperacion').empty();
					$('#tipoOperacion').append('<option value="1">Compra con restricción</option>');
					if (permisos_usuario==1){
						$('#tipoOperacion').append('<option value="3">Compra con restricción mayor</option>');
						$('#tipoOperacion').append('<option value="4">Compra con restricción vehículo</option>');
					}
				} else if ($('#venta').prop('checked')) {
					$('#tipoOperacion').empty();
					$('#labelNumero').empty();
					$('#labelNumero').html('Factura Nº');
					$("#tipoOperacion").change(function() {
						tipoOperacion = $('#tipoOperacion').val();
						if (tipoOperacion==2) {
							$('#labelNumero').html('Factura Nº');
						} else {
							$('#labelNumero').html('Venta Nº');
						}
					});
					$('#tipoOperacion').append('<option value="2">Compra directa</option>');
					if (permisos_usuario==1){
						$('#tipoOperacion').append('<option value="5">Compra directa mayor</option>');
					}
				} else if ($('#separado').prop('checked')) {
					$('#tipoOperacion').empty();
					$('#labelNumero').empty();
					$('#labelNumero').html('Separado Nº');
					$('#tipoOperacion').append('<option value="2">Compra directa</option>');
					if (permisos_usuario==1){
						$('#tipoOperacion').append('<option value="5">Compra directa mayor</option>');
					}
				} else if ($('#abono').prop('checked')) {
					$('#tipoOperacion').empty();
					$('#labelNumero').empty();
					$('#labelNumero').html('Abono Nº');
					$('#tipoOperacion').append('<option value="2">Compra directa</option>');
					if (permisos_usuario==1){
						$('#tipoOperacion').append('<option value="5">Compra directa mayor</option>');
					}
				} else if ($('#movimiento').prop('checked')) {
					$('#tipoOperacion').empty();
					$('#labelNumero').empty();
					$('#labelNumero').html('Movimiento Nº');
					$('#tipoOperacion').append('<option value="1">Ingreso</option>');
					$('#tipoOperacion').append('<option value="2">Egreso</option>');
					if (permisos_usuario==1){
						$('#tipoOperacion').append('<option value="3">Ingreso M</option>');
						$('#tipoOperacion').append('<option value="4">Egreso M</option>');
						$('#tipoOperacion').append('<option value="5">Egreso Alm. M</option>');
					}
				}
			});
		});
		function mostrarDatosOperacion(){
			var claseOperacion  = $('input:radio[name=idOperacion]:checked').val();
			var codigoOperacion = $('#numeroAnulado').val();
			var tipoMovimiento  = $('#tipoOperacion').val();
			var resolucion  = $('#resolucion').val();
			if(codigoOperacion.length>=0){
				var consulta = $.ajax({
					type : 'POST',
					url  : base_url('consultar_operacion_duplicado'),
					data : {
						codigo : codigoOperacion,
						tipo   : tipoMovimiento,
						clase  : claseOperacion,
						resolucion : resolucion
					},
					dataType: 'JSON'
				});
				consulta.done(function(data){
					if(data.error!=undefined){
						$('#sweet_alert').html(data.error);
					} else {
						$('#operacionNumero').val(codigoOperacion);
						$('#operacionTipo').val(claseOperacion);
						if (data.operacionFecha != undefined) {
							$('#modalDuplicado #operacionFecha').val(data.operacionFecha);
						}
						if (data.operacionID != undefined) {
							$('#modalDuplicado #operacionID').val(data.operacionID);
						}
						if (data.operacionValor != undefined) {
							$('#modalDuplicado #operacionValor').val(numberFormat(data.operacionValor, 0));
						}
						if (data.operacionClase != undefined) {
							$('#modalDuplicado #operacionClase').val(data.operacionClase);
						}
						if (data.key != undefined) {
							$('#modalDuplicado #key').val(data.key);
						}
						$("#modalDuplicado").modal("show");
					}
				});
				consulta.fail(function(data){
					$('#sweet_alert').html(data.error);
				});
			}
		};
		function btnImpprimirDuplicado() {
			var idOperacion    = $('#operacionID').val();
			var tipoOperacion  = $('#operacionTipo').val();
			var claseOperacion = $('input:radio[name=idOperacion]:checked').val();
			var tipoMovimiento = $('#tipoOperacion').val();
			if(tipoOperacion == 'error'){
				swal('Sin resultados', 'No se encontró una operación con ese número. Revise el tipo de operación y el número.', 'info');
			} else if(tipoOperacion == 'compra'){
				if (tipoMovimiento==4) {
					var myWindow = window.open('contrato_vehiculo?idCompra=' + idOperacion,'Contrato','directories=no, location=no, menubar=no, status=no, toolbar=no');
				} else {
					var myWindow = window.open('contrato?idCompra=' + idOperacion + '&duplicado=true','Contrato','directories=no, location=no, menubar=no, status=no, toolbar=no');
				}
			} else if(tipoOperacion == 'movimiento'){
				var myWindow = window.open('movimiento?idMovimiento=' + idOperacion,'Movimiento','directories=no, location=no, menubar=no, status=no, toolbar=no');
			} else if(tipoOperacion == 'venta'){
				if (tipoMovimiento==2) {
					var myWindow = window.open(base_url("facturaPOS?idFactura="+idOperacion+"&tipo=VENTA&tico="+tipoMovimiento),'Factura','directories=no, location=no, menubar=no, status=no, toolbar=no, width=320, height=600');
				} else {
					var myWindow = window.open(base_url("comprobantePOS?idTipo="+idOperacion+"&tipo=Salida de Almacén&tico="+tipoMovimiento),'Comprobante','directories=no, location=no, menubar=no, status=no, toolbar=no, width=320, height=600');
				}
			} else if(tipoOperacion == 'renovacion'){
				if (tipoMovimiento==1) {
					var myWindow = window.open(base_url("facturaPOS?idFactura="+idOperacion+"&tipo=PRORROGA&tico="+tipoMovimiento),'Factura','directories=no, location=no, menubar=no, status=no, toolbar=no, width=320, height=600');
					idOperacion    = $('#key').val();
					var myWindow = window.open(base_url("comprobantePOS?idTipo="+idOperacion+"&tipo=Renovación&tico="+tipoMovimiento),'Comprobante','directories=no, location=no, menubar=no, status=no, toolbar=no, width=320, height=600');
				} else {
					idOperacion    = $('#key').val();
					var myWindow = window.open(base_url("comprobantePOS?idTipo="+idOperacion+"&tipo=Renovación&tico="+tipoMovimiento),'Comprobante','directories=no, location=no, menubar=no, status=no, toolbar=no, width=320, height=600');
				}
			} else if(tipoOperacion == 'retroventa'){
				if (tipoMovimiento==1) {
					var myWindow = window.open(base_url("facturaPOS?idFactura="+idOperacion+"&tipo=SOBRECOSTO&tico="+tipoMovimiento),'Factura','directories=no, location=no, menubar=no, status=no, toolbar=no, width=320, height=600');
				} else {
					var myWindow = window.open(base_url("comprobantePOS?idTipo="+idOperacion+"&tipo=Retiro&tico="+tipoMovimiento),'Comprobante','directories=no, location=no, menubar=no, status=no, toolbar=no, width=320, height=600');
				}
			} else if(tipoOperacion == 'abono'){
				var myWindow = window.open(base_url("comprobantePOS?idTipo="+idOperacion+"&tipo=Abono&tico="+tipoMovimiento),'Comprobante','directories=no, location=no, menubar=no, status=no, toolbar=no, width=320, height=600');
			}
		}
	</script>
</body>
</html>@endsection
