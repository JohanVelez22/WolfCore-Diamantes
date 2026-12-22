{{-- C_Facturacion (referencia): informes/facturacion/V_Facturacion dentro del marco de CodeIgniter --}}
@php $sesion = app(\App\Support\CodeIgniter\SesionCi::class); @endphp
@extends('layouts.ci')

@section('contenido')
	<!-- Main section-->
	<section class ="section-container">
		<!-- Page content-->
		<div class="content-wrapper">
			<div class="content-heading">
				<div>
					Informe de Facturas <i class="fas fa-file-invoice-dollar"></i>
					<small>Facturas del rango elegido, con su estado</small>
				</div>
			</div>
			<div class="container-fluid">
				<!-- START card-->
				<div class="card border-primary mb-3">
					<!-- START card-header-->
					<div class="card-header bg-primary text-white">
						<strong>
							Parámetros del Informe <i class="fas fa-file-invoice"></i>
						</strong>
					</div>
					<!-- END card-header-->
					<!-- START card-body-->
					<div class="card-body">
						<fieldset class="form-group mb-4">
							<div class="row">
								<legend class="col-sm-2 col-md-2 col-lg-2 col-form-label font-weight-bold text-center">Tipos de facturas</legend>
								<div class="col-lg-2 col-md-2 col-sm-2">
									<label class="c-radio">
										<input id="tipoFacturas_S" type="radio" name="tipoFacturas" value="S">
										<span class="fa fa-circle"></span> Sobrecosto
									</label>
								</div>
								<div class="col-lg-2 col-md-2 col-sm-2">
									<label class="c-radio">
										<input id="tipoFacturas_V" type="radio" name="tipoFacturas" value="V">
										<span class="fa fa-circle"></span> Ventas
									</label>
								</div>
								<div class="col-lg-2 col-md-2 col-sm-2">
									<label class="c-radio">
										<input id="tipoFacturas_Todos" type="radio" name="tipoFacturas" value="" checked>
										<span class="fa fa-circle"></span> Ambas
									</label>
								</div>
								</div>
						</fieldset>
						<fieldset class="form-group mb-4">
							<div class="row">
								<legend class="col-sm-2 col-md-2 col-lg-2 col-form-label font-weight-bold text-center">Estado de las facturas</legend>
								<div class="col-lg-2 col-md-2 col-sm-2">
									<label class="c-radio">
										<input id="estadoFacturas_T" type="radio" name="estadoFacturas" value="T">
										<span class="fa fa-circle"></span> Activa
									</label>
								</div>
								<div class="col-lg-2 col-md-2 col-sm-2">
									<label class="c-radio">
										<input id="estadoFacturas_F" type="radio" name="estadoFacturas" value="F">
										<span class="fa fa-circle"></span> Anulada
									</label>
								</div>
								<div class="col-lg-2 col-md-2 col-sm-2">
									<label class="c-radio">
										<input id="estadoFacturas_Todos" type="radio" name="estadoFacturas" value="" checked>
										<span class="fa fa-circle"></span> Ambas
									</label>
								</div>
								</div>
						</fieldset>

						<div class="form-group row mb-4">
							<label for="fechaFacturas" class="col-sm-2 col-md-2 col-lg-2 col-form-label font-weight-bold text-center"> Fecha Rango </label>
							<div class="col-lg-6 col-md-6 col-sm-6">
								<div class="input-group mb-2">
									<div class="input-group-prepend">
										<div class="input-group-text">
											<i class="fa fa-calendar-check"></i>
										</div>
									</div>
										{!! form_input($fechaFacturas = array(
												'type'     => 'date',
												'id'       => 'fechaFacturas',
												'name'     => 'fechaFacturas',
												'class'    => 'form-control',
												'value'    => $sesion->get('fechaUsuario'),
												'required' => 'ok'
											)) !!}
								</div>
							</div>
						</div>
					</div>
					<!-- END card-body-->
					<!-- START card-footer-->
					<div class="card-footer bg-primary">
						<button type="button" id="btnZeta" class="btn btn-success btn-lg"> 
							<i class="fas fa-file-invoice-dollar"></i> Comprobante Zeta 
						</button>
						<button type="button" class="btn btn-success btn-lg" id="btnVentas"> 
							<i class="fas fa-file-invoice-dollar"></i> Comprobante Ventas 
						</button>
					</div>
					<!-- END card-footer-->
				</div>
			</div>
		</div>
	</section>
	<!-- END Main section-->@endsection

@section('scripts')
{{-- informes/facturacion/V_Script_Facturacion de CodeIgniter (referencia) --}}
	<script nonce="{!! csp_nonce() !!}">
		//Disparar evento para limpiar los detalles:
		$("#btnVentas").click(function(){
			var fechaFacturas = $("#fechaFacturas").val();
			var elemento = document.getElementsByName('tipoFacturas');
			var tipoFacturas = '';
			for (var i = 0; i < elemento.length; i++) {
				if(elemento[i].checked)
					tipoFacturas= elemento[i].value;
			}
			var elemento = document.getElementsByName('estadoFacturas');
			var estadoFacturas = '';
			for (var i = 0; i < elemento.length; i++) {
				if(elemento[i].checked)
					estadoFacturas= elemento[i].value;
			}
			var ventana = window.open('{!! base_url() !!}comprobante_ventas?fechaFacturas=' + fechaFacturas + '&tipoFacturas=' + tipoFacturas + '&estadoFacturas=' + estadoFacturas,'','directories=no, location=no, menubar=no, status=no, toolbar=no, width=350');
		});

		$("#btnZeta").click(function(){
			var fechaFacturas = $("#fechaFacturas").val();
			var elemento = document.getElementsByName('tipoFacturas');
			var tipoFacturas = '';
			for (var i = 0; i < elemento.length; i++) {
				if(elemento[i].checked)
					tipoFacturas= elemento[i].value;
			}
			var elemento = document.getElementsByName('estadoFacturas');
			var estadoFacturas = '';
			for (var i = 0; i < elemento.length; i++) {
				if(elemento[i].checked)
					estadoFacturas= elemento[i].value;
			}
			var ventana = window.open('{!! base_url() !!}zeta?fechaFacturas=' + fechaFacturas + '&tipoFacturas=' + tipoFacturas + '&estadoFacturas=' + estadoFacturas,'','directories=no, location=no, menubar=no, status=no, toolbar=no, width=350');
		});
	</script>
</body>
</html>@endsection
