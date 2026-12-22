{{-- C_InformesComprasVencidas (referencia): informes/vencidos/V_Compras_Vencidas dentro del marco de CodeIgniter --}}
@php $sesion = app(\App\Support\CodeIgniter\SesionCi::class); @endphp
@extends('layouts.ci')

@section('contenido')
	<!-- Main section-->
	<section class ="section-container">
		<!-- Page content-->
		<div class="content-wrapper">
			<div class="content-heading">
				<div>
					{!! html_escape($tittle) !!}
					@if ($tipoCompra==1)
						<i class="fas fa-chevron-circle-left"></i>
					@elseif ($tipoCompra==3)
						<i class="fas fa-chevron-circle-right"></i>
					@elseif ($tipoCompra==4)
						<i class="fas fa-car"></i>
					@endif
					<small>Contratos vencidos según los meses sin pagar</small>
				</div>
			</div>
			<div class="container-fluid">
				{!! form_open('listar_vencidas', 'class="form-horizontal" id="informeComprasVencidas" data-dl-reenviar') !!}
					<!-- START card-->
				@if ($tipoCompra==4)
					<div class="card bg-{!! html_escape($cardColor) !!}">
						<!-- START card-header-->
						<div class="card-header text-white">
				@else
					<div class="card border-{!! html_escape($cardColor) !!}">
						<!-- START card-header-->
						<div class="card-header bg-{!! html_escape($cardColor) !!} text-white">
				@endif
							<strong>
								{!! html_escape($tittle) !!} <i class="fas fa-calendar-check"></i>
							</strong>
						</div>
						<!-- END card-header-->
						<!-- START card-body-->
					@if ($tipoCompra==4)
						<div class="card-body bg-secondary text-dark" id="comprasVencidas">
					@else
						<div class="card-body" id="comprasVencidas">
					@endif
							<div class="form-group row mb-4">
								<label for="fechaVencidos" class="col-sm-2 col-md-2 col-lg-2 col-form-label font-weight-bold text-center">
									Fecha
								</label>
								<div class="col-lg-6 col-md-6 col-sm-6">
									<div class="input-group mb-2">
										<div class="input-group-prepend">
											<div class="input-group-text">
												<i class="fa fa-calendar-check"></i>
											</div>
										</div>
											{!! form_input($fechaVencidos = array(
													'type'     => 'date',
													'id'       => 'fechaVencidos',
													'name'     => 'fechaVencidos',
													'class'    => 'form-control',
													'value'    => $sesion->get('fechaUsuario'),
													'required' => 'ok'
												)) !!}
									</div>
								</div>
							</div>

							@if ($tipoCompra!=4)
								<div class="form-row mb-4">
									<label class="col-sm-2 col-md-2 col-lg-2 col-form-label font-weight-bold text-center"> Seleccione la opción</label>
									<div class="col-sm-10 col-md-10 col-lg-10" id="gruposVencidos">
										<div class="c-radio">
											<label>
												<input type="radio" id="oro" name="gruposVencidos" value="oro" checked>
												<span class="fa fa-circle"></span> <i class="fas fa-ring"></i> Oro
											</label>
										</div>
										<div class="c-radio">
											<label>
												<input type="radio" id="electro" name="gruposVencidos" value="electro" required>
												<span class="fa fa-circle"></span> <i class="fas fa-blender"></i> Electrodomésticos
											</label>
										</div>
										<div class="c-radio">
											<label>
												<input type="radio" id="todos" name="gruposVencidos" value="todos" required>
												<span class="fa fa-circle"></span> <i class="fas fa-object-group"></i> Ambos
											</label>
										</div>
										{!! form_input($tiposVencidos = array(
												'type'     => 'hidden',
												'id'       => 'tiposVencidos',
												'name'     => 'tiposVencidos',
												'value'    => $tipoCompra,
												'required' => 'ok'
											)) !!}
										{!! form_input($campoRuta = array(
												'type'     => 'hidden',
												'id'       => 'ruta',
												'name'     => 'ruta',
												'value'    => $ruta,
												'required' => 'ok'
											)) !!}
									</div>
								</div>
							@else
								{!! form_input($gruposVencidos = array(
										'type'     => 'hidden',
										'id'       => 'gruposVencidos',
										'name'     => 'gruposVencidos',
										'value'    => 'vehiculos',
										'required' => 'ok'
									)) !!}
								{!! form_input($tiposVencidos = array(
										'type'     => 'hidden',
										'id'       => 'tiposVencidos',
										'name'     => 'tiposVencidos',
										'value'    => $tipoCompra,
										'required' => 'ok'
									)) !!}
								{!! form_input($campoRuta = array(
										'type'     => 'hidden',
										'id'       => 'ruta',
										'name'     => 'ruta',
										'value'    => $ruta,
										'required' => 'ok'
									)) !!}
							@endif

							<div class="form-group row mb-4">
								<label for="opcionDescripcion" class="col-sm-2 col-md-2 col-lg-2 col-form-label font-weight-bold text-center">Parámetros</label>
								<div class="col-lg-6 col-md-6 col-sm-6">
									<div class="table-responsive">
										<table class="table table-sm table-bordered">
											<thead class="text-center table-{!! html_escape($cardColor) !!}">
												<th class="text-dark">
													Nº
												</th>
												<th class="text-dark">
													Desde
												</th>
												<th class="text-dark">
													Hasta
												</th>
												<th class="text-dark">
													Meses Vencidos
												</th>
											</thead>
											<tbody class="text-center table-light" id="parametros Vencidos">
												@foreach ($parametros as $row)
													<tr>
														<td>{!! html_escape($row->parametro_id) !!}</td>
														<td>{!! html_escape($row->parametro_desde) !!}</td>
														<td>{!! html_escape($row->parametro_hasta) !!}</td>
														<td>{!! html_escape($row->parametro_meses) !!}</td>
													</tr>													
												@endforeach
											</tbody>
										</table>
										
									</div>
								</div>
							</div>

							<div class="form-group row mb-4">
								<label for="opcionDescripcion" class="col-sm-2 col-md-2 col-lg-2 col-form-label font-weight-bold text-center">
									Descripción de Artículos
								</label>
								<div class="col-lg-6 col-md-6 col-sm-6">
									<div class="checkbox c-checkbox">
										<label>
											<input type="checkbox" name="descripcionVencidos" id="descripcionVencidos" value="1" checked>
											<span class="fa fa-check"></span>
										</label>
									</div>
								</div>
							</div>
						</div>
						<!-- END card-body-->
						<!-- START card-footer-->
						<div class="card-footer bg-{!! html_escape($cardColor) !!}">
							@if ($tipoCompra==1)
								<button type="button" id="btnComprasRemate" class="btn btn-warning btn-lg"> 
									<em class="fa fa-calendar-times"></em> Proceso de Remate 
								</button>
								<button type="button" id="btnCancelarRemate" class="btn btn-danger btn-lg"> 
									<em class="fa fa-times-circle"></em> Cancelar Remate 
								</button>
								@if (tiene_permiso(38))
									<!-- Siguiente paso: decidir SÍ / NO / APLAZAR y retirar -->
									<a href="{!! base_url('retirar_vencidos') !!}" class="btn btn-info btn-lg">
										<em class="fas fa-gavel"></em> Decidir y Retirar
									</a>
								@endif
							@endif
							<button type="submit" class="btn btn-success btn-lg"> 
								<em class="fas fa-list-alt"></em> Listar Vencidos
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
@include('informes.vencidos.script')
@endsection
