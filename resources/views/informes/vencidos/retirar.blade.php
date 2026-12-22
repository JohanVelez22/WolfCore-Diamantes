{{-- C_RetirarComprasVencidas (referencia): informes/vencidos/V_Retirar_Vencidos dentro del marco de CodeIgniter --}}
@extends('layouts.ci')

@section('contenido')
	<!-- Main section-->
		<section class="section-container">
			<!-- Page content-->
			<div class="content-wrapper">
				<div class="content-heading">
					<div>
						{!! html_escape($tittle) !!} <i class="fa fa-upload"></i>
						<small>Decida qué contratos vencidos pasan a almacén</small>
					</div>
				</div>
				<!-- START card-->
				<div class="card {!! html_escape(($tipoCompra == 4 ? 'bg-' : 'border-').$cardColor) !!} mb-3">
					<!-- START card-header-->
					<div class="card-header {!! html_escape($tipoCompra == 4 ? '' : 'bg-'.$cardColor) !!} text-white">
						<strong>
							Información de Contratos <i class="fa fa-newspaper"></i>
						</strong>
					</div>
					<div class="card-body text-dark bg-secondary">
						<!--- END card-header ---->
						<!--- START card-body ---->
						<form action="{!! base_url('retirar_vencidos') !!}" method="post">
							<div class="form-group row mb-4">
								<label for="fechaRetiros" class="col-sm-2 col-md-2 col-lg-2 col-form-label font-weight-bold text-center">
									Fecha
								</label>
								<div class="col-lg-4 col-md-4 col-sm-4">
									<div class="input-group mb-2">
										<div class="input-group-prepend">
											<div class="input-group-text">
												<i class="fa fa-calendar-check"></i>
											</div>
										</div>
											{!! form_input($fechaRetiros = array(
													'type'     => 'date',
													'id'       => 'fechaRetiros',
													'name'     => 'fechaRetiros',
													'class'    => 'form-control',
													'value'    => $fecha ?? null,
													'required' => 'ok'
												)) !!}
											{!! form_input($tipoRetiros = array(
													'type'  => 'hidden',
													'id'    => 'tipoRetiros',
													'name'  => 'tipoRetiros',
													'value' => $tipoCompra
												)) !!}
									</div>
								</div>
								<div class="col-lg-4 col-md-4 col-sm-4">
									<button type="submit" class="btn btn-primary">
										Cargar <i class="fas fa-sync-alt"></i>
									</button>
								</div>
							</div>
						</form>
						@if (isset($remateDecisiones) && $remateDecisiones)
							<!-- Decisión de remate: reemplaza la hoja de papel (SÍ / NO / APLAZAR) -->
							<div class="card card-default mb-3" id="remateDecision">
								<div class="card-body py-2">
									<div class="d-flex flex-wrap align-items-center">
										<strong class="mr-2"><i class="fas fa-gavel"></i> Decisión de remate</strong>
										<span class="mr-2">(seleccione contratos y marque):</span>
										<button type="button" class="btn btn-success btn-sm mr-1 mb-1 btnRemateDecidir" data-decision="SI" title="Marcar los seleccionados: SÍ se rematan">
											<i class="fas fa-check"></i> SÍ
										</button>
										<button type="button" class="btn btn-danger btn-sm mr-1 mb-1 btnRemateDecidir" data-decision="NO" title="Marcar los seleccionados: NO se rematan">
											<i class="fas fa-times"></i> NO
										</button>
										<button type="button" class="btn btn-warning btn-sm mr-3 mb-1 btnRemateDecidir" data-decision="APLAZAR" title="Aplazar el remate de los seleccionados (motivo obligatorio)">
											<i class="fas fa-clock"></i> Aplazar
										</button>
										<span class="mr-1">Seleccionar:</span>
										<button type="button" class="btn btn-secondary btn-sm mr-1 mb-1 btnRemateSeleccion" data-seleccion="todos">Todos</button>
										<button type="button" class="btn btn-secondary btn-sm mr-1 mb-1 btnRemateSeleccion" data-seleccion="ninguno">Ninguno</button>
										<button type="button" class="btn btn-secondary btn-sm mr-1 mb-1 btnRemateSeleccion" data-seleccion="SI">Solo SÍ</button>
										<button type="button" class="btn btn-secondary btn-sm mr-3 mb-1 btnRemateSeleccion" data-seleccion="PENDIENTE">Pendientes</button>
										<a href="{!! base_url('remate_imprimir_decision') !!}" target="_blank" class="btn btn-info btn-sm mb-1" title="Imprimir el listado de decisión para firma y archivo">
											<i class="fa fa-print"></i> Imprimir decisión
										</a>
									</div>
									<div class="small mt-1" id="remateResumen"></div>
								</div>
							</div>
						@endif
						<div class="table-responsive rounded">
							<table class="table table-sm table-striped table-hover table-bordered text-center" id="tblVencidos" width="100%">
								<thead></thead>
								<tbody></tbody>
								<tfoot>
									<tr>
										@if (isset($remateDecisiones) && $remateDecisiones)
											<th></th> <!-- Selección para retirar -->
										@endif
										<th></th>
										<th></th>
										<th></th>
										<th></th> <!-- Aquí se insertará totalActual -->
										<th></th> <!-- Aquí se insertará totalProrroga -->
										<th></th>
										<th></th> <!-- Aquí se insertará totalPagar -->
										<th></th>
										<th></th> <!-- Aquí se insertará totalCobrar -->
										<th></th> <!-- Aquí se insertará totalPagado -->
										<th></th>
										@if (isset($remateDecisiones) && $remateDecisiones)
											<th></th> <!-- Decisión de remate -->
										@endif
									</tr>
								</tfoot>
							</table>
						</div>
					</div>
					<!-- END card-body-->
					<div class="card-footer bg-{!! html_escape($cardColor) !!}">
						<div class="dl-acciones">
							<button type="button" class="btn btn-success btn-lg" id="btnRetirarVencidos"> 
								<em class="fa fa-upload"></em> Retirar 
							</button>
							<button type="button" class="btn btn-secondary btn-lg" id="btnCancelarRemate"> 
								<em class="fas fa-times-circle"></em> Cancelar 
							</button>
						</div>
					</div>
				</div>		
				<!--- END CARD ---->
			</div>
		</section>
	<!-- END Main section-->
@endsection

@section('scripts')
@include('informes.vencidos.script')
@endsection
