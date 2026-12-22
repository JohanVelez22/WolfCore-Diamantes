@extends('layouts.ci')

{{-- Exportación de Archivos Planos (archivos_planos/V_Planos + V_Script_Planos, Proyectodiamantes 3.9.0). --}}
@php $sesion = app(\App\Support\CodeIgniter\SesionCi::class); @endphp
@section('contenido')
	<!-- Main section-->
	<section class ="section-container">
		<!-- Page content-->
		<div class="content-wrapper">
			<div class="content-heading">
				<div>
					Exportación de Archivos Planos <i class="fas fa-file-csv"></i>
					<small>Genera los archivos para importar en el programa contable</small>
				</div>
			</div>
			@include('ci.parciales.alertas')
			<div class="container-fluid">
				<form action="{!! base_url() !!}contables" method="post" id="contables" class="form-horizontal">
					<!-- START card-->
					<div class="card border-primary mb-3">
						<!-- START card-header-->
						<div class="card-header bg-primary text-white">
							<strong>
								Parámetros del Archivo <i class="fas fa-file-csv"></i>
							</strong>
						</div>
						<!-- END card-header-->
						<!-- START card-body-->
						<div class="card-body">
							<div class="form-group row mb-4">
								<label for="negocioId" class="col-sm-2 col-md-2 col-lg-2 col-form-label font-weight-bold text-center"> Negocio </label>
								<div class="col-lg-6 col-md-6 col-sm-6">
									<div class="input-group mb-1">
										<div class="input-group-prepend">
											<div class="input-group-text">
												<i class="fa fa-store-alt"></i>
											</div>
										</div>
										@php $select_negocio = array(
												'id'    => 'negocioId', 'aria-label' => 'Negocio', 
												'name'  => 'negocioId', 
												'class' => 'form-control'
											);
											echo form_dropdown('negocioId', $sesion->get('negocios'), $sesion->get('negocioId'), $select_negocio); @endphp
									</div>
								</div>
							</div>

							<div class="form-group row mb-4">
								<label for="tipo" class="col-sm-2 col-md-2 col-lg-2 col-form-label font-weight-bold text-center"> Tipos de Archivos Planos </label>
								<div class="col-lg-2 col-md-2 col-sm-2">
									<label class="c-radio">
										<input id="tipo" type="radio" name="tipo" value="1" checked>
										<span class="fa fa-circle"></span> Menor
									</label>
								</div>
								<div class="col-lg-2 col-md-2 col-sm-2">
									<label class="c-radio">
										<input id="tipoFacturas" type="radio" name="tipo" value="2">
										<span class="fa fa-circle"></span> Mayor
									</label>
								</div>
								<div class="col-lg-2 col-md-2 col-sm-2">
									<label class="c-radio">
										<input id="tipo" type="radio" name="tipo" value="3">
										<span class="fa fa-circle"></span> NIIF
									</label>
								</div>
								<div class="col-lg-2 col-md-2 col-sm-2">
									<label class="c-radio">
										<input id="tipo" type="radio" name="tipo" value="4">
										<span class="fa fa-circle"></span> NIIF Todos los estados
									</label>
								</div>
							</div>

							<div class="form-group row mb-4">
								<label for="consecutivoInicial" class="col-sm-2 col-md-2 col-lg-2 col-form-label font-weight-bold text-center"> Consecutivo </label>
								<div class="col-lg-6 col-md-6 col-sm-6">
									<div class="input-group mb-2">
										<div class="input-group-prepend">
											<div class="input-group-text">
												<i class="fa fa-sort-numeric-down"></i>
											</div>
										</div>
										{!! form_input($consecutivoInicial = array(
												'type'     => 'number',
												'id'       => 'consecutivoInicial', 'aria-label' => 'Consecutivo inicial (obligatorio)',
												'placeholder' => 'Número del primer comprobante', 'min' => '1',
												'name'     => 'consecutivoInicial',
												'class'    => 'form-control',
												'required' => 'ok'
											)) !!}
									</div>
								</div>
							</div>

							<div class="form-group row mb-4">
								<label for="prefijo" class="col-sm-2 col-md-2 col-lg-2 col-form-label font-weight-bold text-center"> Prefijo </label>
								<div class="col-lg-6 col-md-6 col-sm-6">
									<div class="input-group mb-2">
										<div class="input-group-prepend">
											<div class="input-group-text">
												<i class="fas fa-file-alt"></i>
											</div>
										</div>
										{!! form_input($prefijo = array(
												'type'     => 'text',
												'id'       => 'prefijo', 'aria-label' => 'Prefijo',
												'name'     => 'prefijo',
												'class'    => 'form-control',
												'value'    => null,
												'readonly' => 'ok',
												'required' => 'required'
											)) !!}
									</div>
								</div>
							</div>

							<div class="form-group row mb-4">
								<label for="fechaInicial" class="col-sm-2 col-md-2 col-lg-2 col-form-label font-weight-bold text-center"> Fecha Rango </label>
								<div class="col-lg-6 col-md-6 col-sm-6">
									<div class="input-group mb-2">
										<div class="input-group-prepend">
											<div class="input-group-text">
												<i class="fa fa-calendar-check"></i>
											</div>
										</div>
										{!! form_input($fechaInicial = array(
												'type'     => 'date',
												'id'       => 'fechaInicial', 'aria-label' => 'Fecha inicial',
												'name'     => 'fechaInicial',
												'class'    => 'form-control',
												'required' => 'ok'
											)) !!}
										<div class="input-group-prepend">
											<div class="input-group-text">
												<i class="fa fa-calendar-minus"></i>
											</div>
										</div>
										{!! form_input($fechaFinal = array(
												'type'     => 'date',
												'id'       => 'fechaFinal', 'aria-label' => 'Fecha final',
												'name'     => 'fechaFinal',
												'class'    => 'form-control',
												'max'      => date('Y-m-d'),
												'required' => 'ok'
											)) !!}
									</div>
								</div>
							</div>
						</div>
						<!-- END card-body-->
						<!-- START card-footer-->
						<div class="card-footer bg-primary">
							<button type="submit" class="btn btn-success btn-lg"> 
								<i class="fas fa-file-export"></i> Generar
							</button>
						</div>
						<!-- END card-footer-->
					</form>
				</div>
			</div>
		</div>
	</section>
	@if (request()->query('generados') != '')
		<script nonce="{!! csp_nonce() !!}">
			window.open('{!! base_url('descargar_plano') !!}')
		</script>
	@endif
	<!-- END Main section-->
@endsection

@section('scripts')
<script nonce="{!! csp_nonce() !!}">
	$(document).ready(function () {
		idNegocio = $('#negocioId').val();
		if (idNegocio > 0) {
			cambiarNegocio(idNegocio);
		}
		$('#negocioId').on('change blur load', function () {
			idNegocio = $('#negocioId').val();
			cambiarNegocio(idNegocio);
		});
	});
	function cambiarNegocio(idNegocio) {
		if (!idNegocio) return;
		$('#consecutivoInicial').removeAttr('readonly', 'ok');
		$.ajax({
			type: "POST",
			url: base_url()+"getPrefijoContable",
			data: { negocio_id: idNegocio },
			dataType: "json",
			success: function (response) {
				if (response.success) {
					let prefijo = response.prefijo_contable || 'DTE1';
					$('#prefijo').val(prefijo).prop('readonly', false);
				} else {
					$('#prefijo').val('').removeAttr('readonly', false);
				}
				$('#prefijo').attr('required', false);
				$('#consecutivoInicial').val('');
				$('#consecutivoInicial').removeAttr('readonly', 'ok');
				$('#consecutivoInicial').prop('required', 'ok');
			},
			error: function () {
				$('#prefijo').val('');
			}
		});
	}
</script>
</body>

</html>@endsection
