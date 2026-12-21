{{-- C_Informes::informeCajaDiario (referencia): informes/caja/V_InformesCaja dentro del marco de CodeIgniter --}}
@php $sesion = app(\App\Support\CodeIgniter\SesionCi::class); @endphp
@extends('layouts.ci')

@section('contenido')
	<!-- Main section-->
	<section class ="section-container">
		<!-- Page content-->
		<div class="content-wrapper">
			<div class="content-heading">
				<div>
					Informe de Caja <small>Caja diaria, detallada, acumulada, por operaciones o por gramo, en un rango de fechas</small> <i class="fas fa-file-alt"></i>
				</div>
			</div>
			<div class="container-fluid">
				{!! form_open('informe_caja', 'class="form-horizontal" id="informe_caja" data-dl-reenviar') !!}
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
							@php $control = $sesion->get('control'); @endphp
							@if ($control[4] == 1)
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
							<fieldset class="form-group mb-4">
								<div class="row">
									<legend class="col-sm-2 col-md-2 col-lg-2 col-form-label font-weight-bold text-center">Tipo de caja diario</legend>
									<div class="col-sm-10 col-md-10 col-lg-10" id="cajaDiario">
										<div class="c-radio">
											<label>
												<input type="radio" id="detallado" name="cajaDiaria" value="detallada" checked required>
												<span class="fa fa-circle"></span> Caja Detallada
											</label>
										</div>
										<div class="c-radio">
											<label>
												<input type="radio"  id="acumulado" name="cajaDiaria" value="acumulado" required>
												<span class="fa fa-circle"></span> Caja Acumulado
											</label>
										</div>
										<div class="c-radio">
											<label>
												<input type="radio"  id="fechas" name="cajaDiaria" value="acumuladoFechas" required>
												<span class="fa fa-circle"></span> Caja Acumulado por Fechas
											</label>
										</div>
										<div class="c-radio">
											<label>
												<input type="radio"  id="operaciones" name="cajaDiaria" value="cajaOperaciones" required>
												<span class="fa fa-circle"></span> Caja por Operaciones
											</label>
										</div>
										<div class="c-radio">
											<label>
												<input type="radio"  id="gramo" name="cajaDiaria" value="detalladoGramo"  required>
												<span class="fa fa-circle"></span> Detallado por gramo
											</label>
										</div>
									</div>
									</div>
							</fieldset>

							<div class="form-group row mb-4">
								<label for="operacionTipo" class="col-sm-2 col-md-2 col-lg-2 col-form-label font-weight-bold text-center"> Tipos Operaciones </label>
								<div class="col-lg-10 col-md-10 col-sm-10">
									<div class="input-group mb-1">
										<div class="input-group-prepend">
											<div class="input-group-text">
												<i class="fas fa-clipboard-list"></i>
											</div>
										</div>
											@php $select_operacion  = array(
												'id'       => 'operacionTipo', 
												'name'     => 'operacionTipo', 
												'class'    => 'form-control',
												'disabled' => 'ok'
											);
											$operaciones = array(
												'' => 'Seleccione la Operación',
												1 => 'Renovaciones',
												2 => 'Retroventas',
												3 => 'Ventas',
												4 => 'Compras',
												5 => 'Ingresos',
												6 => 'Egresos'
											);
											echo form_dropdown('operacionTipo', $operaciones, '', $select_operacion); @endphp
									</div>
								</div>
							</div>

							<div class="form-group row mb-4">
								<label for="fecha" class="col-sm-2 col-md-2 col-lg-2 col-form-label font-weight-bold text-center"> Fecha Rango </label>
								<div class="col-lg-10 col-md-10 col-sm-10">
									<div class="input-group mb-2">
										<div class="input-group-prepend">
											<div class="input-group-text">
												<i class="fa fa-calendar-check"></i>
											</div>
										</div>
											{!! form_input($fechaDesde = array(
													'type'     => 'date',
													'id'       => 'fecha',
													'name'     => 'fechaDesde',
													'class'    => 'form-control',
													'max'      => $sesion->get('fechaUsuario'),
													'value'    => $sesion->get('fechaUsuario'),
													'required' => 'ok'
												)) !!}
											<div class="input-group-prepend">
												<div class="input-group-text">
													<i class="fa fa-minus"></i>
												</div>
											</div>
											{!! form_input($fechaHasta = array(
													'type'     => 'date',
													'id'       => 'fechaHasta', 'aria-label' => 'Fecha hasta',
													'name'     => 'fechaHasta',
													'class'    => 'form-control',
													'disabled' => 'ok'

												)) !!}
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

@section('scripts')
@include('informes.caja.script')
@endsection
