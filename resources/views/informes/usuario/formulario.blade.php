{{-- C_Informes::acumuladoUsuario (referencia): informes/usuario/V_Acumulado_Usuario dentro del marco de CodeIgniter --}}
@php $sesion = app(\App\Support\CodeIgniter\SesionCi::class); @endphp
@extends('layouts.ci')

@section('contenido')
	<!-- Main section-->
	<section class ="section-container">
		<!-- Page content-->
		<div class="content-wrapper">
			<div class="content-heading">
				<div>
					Acumulado por Usuario <small>Lo que movió cada cajero en caja, propio o de otros negocios</small> <i class="fas fa-file-alt"></i>
				</div>
			</div>
			<div class="container-fluid">
				{!! form_open('informe_usuarios', 'class="form-horizontal" id="informe_usuarios" data-dl-reenviar') !!}
					<!-- START card-->
					<div class="card border-primary mb-3">
						<!-- START card-header-->
						<div class="card-header bg-primary text-white">
							<strong>
								Operación Diaria <i class="fas fa-calendar-check"></i>
							</strong>
						</div>
						<!-- END card-header-->
						<!-- START card-body-->
						<div class="card-body">

							<fieldset class="form-group mb-4">
								<div class="row">
									<legend class="col-sm-2 col-md-2 col-lg-2 col-form-label font-weight-bold text-center">Origen</legend>
									<div class="col-lg-2 col-md-2 col-sm-2">
										<label class="c-radio">
											<input id="propio_1" type="radio" name="propio" value="1" checked required>
											<span class="fa fa-circle"></span> Propio
										</label>
									</div>
									<div class="col-lg-2 col-md-2 col-sm-2">
										<label class="c-radio">
											<input id="propio_0" type="radio" name="propio" value="0" required>
											<span class="fa fa-circle"></span> Ajeno
										</label>
									</div>
									</div>
							</fieldset>

							@php $control = (string) $sesion->get('control'); @endphp
							@if (($control[4] ?? null) == 1)
								<fieldset class="form-group mb-4">
									<div class="row">
										<legend class="col-sm-2 col-md-2 col-lg-2 col-form-label font-weight-bold text-center">Tipo de informe</legend>
										<div class="col-lg-2 col-md-2 col-sm-2">
											<label class="c-radio">
												<input id="tipoInforme_1" type="radio" name="tipoInforme" value="1" checked required>
												<span class="fa fa-circle"></span> Menor
											</label>
										</div>
										<div class="col-lg-2 col-md-2 col-sm-2">
											<label class="c-radio">
												<input id="tipoInforme_5" type="radio" name="tipoInforme" value="5" required>
												<span class="fa fa-circle"></span> Mayor
											</label>
										</div>
										</div>
								</fieldset>
							@else
								<input id="tipoInforme" type="hidden" name="tipoInforme" value="1">
							@endif

							<div class="form-group row mb-4">
								<label for="fecha" class="col-sm-2 col-md-2 col-lg-2 col-form-label font-weight-bold text-center"> Fecha Rango </label>
								<div class="col-lg-10 col-md-10 col-sm-10">
									<div class="input-group mb-2">
										<div class="input-group-prepend">
											<div class="input-group-text">
												<i class="fa fa-calendar-check"></i>
											</div>
										</div>
											{!! form_input(array('type' => 'date', 'id' => 'fecha', 'name' => 'fechaDesde', 'class' => 'form-control', 'max' => $sesion->get('fechaUsuario'), 'value' => $sesion->get('fechaUsuario'), 'required' => 'ok')) !!}
											<div class="input-group-prepend">
												<div class="input-group-text">
													<i class="fa fa-minus"></i>
												</div>
											</div>
											{!! form_input(array('type' => 'date', 'id' => 'fechaHasta', 'aria-label' => 'Fecha hasta', 'name' => 'fechaHasta', 'class' => 'form-control', 'value' => $sesion->get('fechaUsuario'), 'required' => 'ok')) !!}
									</div>
								</div>
							</div>
						</div>
						<!-- END card-body-->
						<!-- START card-footer-->
						<div class="card-footer bg-primary">
							<button type="submit" class="btn btn-success btn-lg">
								<em class="fa fa-file-pdf"></em> Generar
							</button>
							<button type="button" class="btn btn-secondary btn-lg">
								<em class="fa fa-times-circle"></em> Cancelar
							</button>
						</div>
						<!-- END card-footer-->
					{!! form_close() !!}
				</div>
			</div>
		</div>
	</section>
	<!-- END Main section-->
@endsection
