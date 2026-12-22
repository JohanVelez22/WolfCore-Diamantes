@extends('layouts.ci')

{{-- Consulta de Clientes (clientes/V_Clientes + V_Script_Clientes, Proyectodiamantes 3.9.0). --}}
@section('contenido')
@php $sesion = app(\App\Support\CodeIgniter\SesionCi::class); @endphp
<!-- Main section-->
	<section class="section-container">
		<!-- Page content-->
		<div class="content-wrapper">
			<div class="content-heading">
				<div>
					Consulta de Clientes <i class="fa fa-search-plus"></i>
					<small>Contratos, pagos y sobrecosto de un cliente por su cédula</small>
				</div>
			</div>
			<!-- START card-->
			<div class="card border-primary mb-3">
				<!-- START card-header-->
				<div class="card-header bg-primary text-white">
					<strong>
						Información del Cliente <i class="far fa-newspaper"></i>
					</strong>
					<a class="float-right" href="#" data-tool="card-collapse" data-toggle="tooltip" data-original-title="Minimizar" aria-label="Minimizar">
						<em class="fa fa-minus"></em>
					</a>
					<a class="float-right" href="#" data-tool="card-refresh" data-toggle="tooltip" data-spinner="standart" data-original-title="Restablecer" aria-label="Restablecer">
						<em class="fa fa-sync-alt"></em>
					</a>
				</div>
				<!-- END end-header-->
				<!-- START card-body-->
				<div class="card-wrapper collapse show" id="consultaClienteCompras">
					<div class="card-body">
						<div class="form-inline mb-2">
							<label for="cedula_cliente" class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold"> Número de Documento</label>
							<div class="col-lg-4 col-md-4 col-sm-4">
								<div class="input-group mb-1">
									<div class="input-group-prepend">
										<div class="input-group-text">
											<i class="fa fa-id-card-alt"></i>
										</div>
									</div>
										{!! form_input($Cedula_Cliente = array(
												'type'     => 'number',
												'id'       => 'cedula_cliente',
												'name'     => 'Cedula_Cliente',
												'class'    => 'form-control',
												'value'    => isset($cedulaCliente)?$cedulaCliente : '',
												'required' => 'ok'
											)) !!}
										{!! form_input($tipo_busqueda = array(
												'type'     => 'hidden',
												'id'       => 'tipo_busqueda',
												'name'     => 'tipo_busqueda',
												'class'    => 'form-control',
												'value'    => isset($tipoBusqueda)?$tipoBusqueda : ''
											)) !!}
								</div>
							</div>
							<div class="col-lg-6 col-md-6 col-sm-6">
								<div class="font-weight-bold">
									<span id="nombresCliente">
										
									</span>
									<span id="apellidosCliente">
										
									</span>
									<span id="telefonoCliente">
										
									</span>
								</div>
							</div>
						</div>
					</div>
				</div>
				<!-- END card-body-->
				<!-- START card-body-->
				<div class="card-body">
					<div role="tabpanel">
						<!-- Nav tabs-->
						<p class="dl-ayuda-contratos"><i class="fa fa-hand-pointer" aria-hidden="true"></i> Haga clic en un contrato para verlo aquí mismo, sin salir del cliente. <kbd class="dl-kbd">Ctrl</kbd> + clic en el número lo abre completo en otra pestaña.</p>
						<ul class="nav nav-tabs" role="tablist">
							<li class="nav-item" role="presentation">
								<a class="nav-link bg-info" href="#compras" aria-controls="compras" role="tab" data-toggle="tab" aria-selected="false">
									Contratos <em class="fa fa-box-open"></em>
								</a>
							</li>
							<li class="nav-item" role="presentation">
								<a class="nav-link bg-success" href="#retiros" aria-controls="retiros" role="tab" data-toggle="tab" aria-selected="false">
									Retroventas <em class="fas fa-chevron-circle-left"></em>
								</a>
							</li>
							@php $control = $sesion->get('control'); @endphp
							@if ($control[4] == 1)
								<li class="nav-item" role="presentation">
									<a class="nav-link bg-primary" href="#compras_mayores" aria-controls="compras_mayores" role="tab" data-toggle="tab" aria-selected="false">
										Contratos Mayores </em><em class="fa fa-boxes"></em>
									</a>
								</li>
								<li class="nav-item" role="presentation">
									<a class="nav-link bg-success" href="#retiros_mayores" aria-controls="retiros_mayores" role="tab" data-toggle="tab" aria-selected="false">
										Retroventas Mayores <em class="fas fa-chevron-circle-right"></em>
									</a>
								</li>
								<li class="nav-item" role="presentation">
									<a class="nav-link bg-dark text-light" href="#compras_vehiculos" aria-controls="compras_vehiculos" role="tab" data-toggle="tab" aria-selected="false">
										Contratos Vehículos <em class="fas fa-car"></em>
									</a>
								</li>
								<li class="nav-item" role="presentation">
									<a class="nav-link bg-success" href="#retiros_vehiculos" aria-controls="retiros_vehiculos" role="tab" data-toggle="tab" aria-selected="false">
										Retroventas Vehículos <em class="fas fa-car"></em>
									</a>
								</li>
							@endif
						</ul>
						<!-- Tab panes-->
						<div class="tab-content">
							<div class="tab-pane active show" id="compras" role="tabpanel">
								<div class="table-responsive dl-desplazable-380">
									<table class="table table-sm table-hover table-striped dl-tabla-contratos">
										<thead class="text-center"><tr><th scope="col">Contrato</th><th scope="col">Fecha</th><th scope="col">Vence</th><th scope="col">Artículos</th><th scope="col">Peso real</th><th scope="col">Valor</th><th scope="col">Sobrecosto mensual</th><th scope="col">Último pago</th><th scope="col">Estado</th></tr></thead>
										<tbody class='text-center' id="bodyCompras">
										</tbody>
									</table>
								</div>
							</div>
							<div class="tab-pane" id="retiros" role="tabpanel">
								<div class="table-responsive dl-desplazable-380">
									<table class="table table-sm table-hover table-striped">
										<thead class="text-center">
											<tr>
												<th> 
													N° Compra <i class="fa fa-box-open"></i>
												</th>
												<th> 
													N° Retiro <i class="fa fa-sort-numeric-down"></i>
												</th>
												<th width="15%"> 
													Fecha <i class="fa fa-calendar-check"></i>
												</th>
												<th> 
													Valor <i class="fa fa-money-bill-alt"></i>
												</th>
												<th> 
													Sobrecosto <i class="fas fa-hand-holding-usd"></i>
												</th>
												<th> 
													Total <i class="fa fa-money-bill-wave"></i>
												</th>
												<th> 
													Meses <i class="fa fa-clock"></i>
												</th>
												<th width="25%"> 
													Observaciones <i class="fa fa-info-circle"></i>
												</th>
												<th> 
													Tipo <i class="fa fa-list-ul"></i>
												</th>
											</tr>
										</thead>
										<tbody class='text-center' id="bodyRetiros">
										</tbody>
									</table>
								</div>
							</div>
							@if ($control[4] == 1)
								<div class="tab-pane" id="compras_mayores" role="tabpanel">
									<div class="table-responsive dl-desplazable-380">
										<table class="table table-sm table-hover table-striped dl-tabla-contratos">
											<thead class="text-center"><tr><th scope="col">Contrato</th><th scope="col">Fecha</th><th scope="col">Vence</th><th scope="col">Artículos</th><th scope="col">Peso real</th><th scope="col">Valor</th><th scope="col">Sobrecosto mensual</th><th scope="col">Último pago</th><th scope="col">Estado</th></tr></thead>
											<tbody class='text-center' id="bodyComprasMayores">
											</tbody>
										</table>
									</div>
								</div>
								<div class="tab-pane" id="retiros_mayores" role="tabpanel">
									<div class="table-responsive dl-desplazable-380">
										<table class="table table-sm table-hover table-striped">
											<thead class="text-center">
												<tr>
													<th> 
														N° Compra <i class="fa fa-box-open"></i>
													</th>
													<th> 
														N° Retiro <i class="fa fa-sort-numeric-down"></i>
													</th>
													<th width="15%"> 
														Fecha <i class="fa fa-calendar-check"></i>
													</th>
													<th> 
														Valor <i class="fa fa-money-bill-alt"></i>
													</th>
													<th> 
														Sobrecosto <i class="fas fa-hand-holding-usd"></i>
													</th>
													<th> 
														Total <i class="fa fa-money-bill-wave"></i>
													</th>
													<th> 
														Meses <i class="fa fa-clock"></i>
													</th>
													<th width="25%"> 
														Observaciones <i class="fa fa-info-circle"></i>
													</th>
													<th> 
														Tipo <i class="fa fa-list-ul"></i>
													</th>
												</tr>
											</thead>
											<tbody class='text-center' id="bodyRetirosMayores">
											</tbody>
										</table>
									</div>
								</div>
								<div class="tab-pane" id="compras_vehiculos" role="tabpanel">
									<div class="table-responsive dl-desplazable-380">
										<table class="table table-sm table-hover table-striped dl-tabla-contratos">
											<thead class="text-center"><tr><th scope="col">Contrato</th><th scope="col">Fecha</th><th scope="col">Vence</th><th scope="col">Placa</th><th scope="col">Vehículo</th><th scope="col">Valor</th><th scope="col">Sobrecosto mensual</th><th scope="col">Último pago</th><th scope="col">Estado</th></tr></thead>
											<tbody class='text-center' id="bodyComprasVehiculos">
											</tbody>
										</table>
									</div>
								</div>
								<div class="tab-pane" id="retiros_vehiculos" role="tabpanel">
									<div class="table-responsive dl-desplazable-380">
										<table class="table table-sm table-hover table-striped">
											<thead class="text-center">
												<tr>
													<th> 
														N° Compra <i class="fa fa-box-open"></i>
													</th>
													<th> 
														N° Retiro <i class="fa fa-sort-numeric-down"></i>
													</th>
													<th width="15%"> 
														Fecha <i class="fa fa-calendar-check"></i>
													</th>
													<th> 
														Valor <i class="fa fa-money-bill-alt"></i>
													</th>
													<th> 
														Sobrecosto <i class="fas fa-hand-holding-usd"></i>
													</th>
													<th> 
														Total <i class="fa fa-money-bill-wave"></i>
													</th>
													<th> 
														Meses <i class="fa fa-clock"></i>
													</th>
													<th width="25%"> 
														Observaciones <i class="fa fa-info-circle"></i>
													</th>
													<th> 
														Tipo <i class="fa fa-list-ul"></i>
													</th>
												</tr>
											</thead>
											<tbody class='text-center' id="bodyRetirosVehiculos">
											</tbody>
										</table>
									</div>
								</div>
							@endif
						</div>
					</div>
				</div>
			</div>
			<!-- END card-body-->
		</div>
		<!-- END card-->
	</section>
<!-- END Main section-->
<div class="modal fade" id="dlContratoModal" tabindex="-1" role="dialog" aria-labelledby="dlContratoTitulo" aria-hidden="true">
	<div class="modal-dialog modal-lg modal-dialog-scrollable" role="document">
		<div class="modal-content">
			<div class="modal-header">
				<h2 class="modal-title h5" id="dlContratoTitulo">Contrato</h2>
				<button type="button" class="close" data-dismiss="modal" aria-label="Cerrar"><span aria-hidden="true">&times;</span></button>
			</div>
			<div class="modal-body" id="dlContratoCuerpo"></div>
			<div class="modal-footer">
				<a class="btn btn-secondary" id="dlContratoCompleto" href="#" target="_blank" rel="noopener"><i class="fa fa-up-right-from-square" aria-hidden="true"></i> Abrir completo</a>
				<button type="button" class="btn btn-primary" data-dismiss="modal">Cerrar</button>
			</div>
		</div>
	</div>
</div>
@endsection

@section('scripts')
	<script nonce="{!! csp_nonce() !!}">
		$('#cedula_cliente').focus();
		$(document).ready(function(){
			var cedula_cliente = $('#cedula_cliente').val();
			if (cedula_cliente!=undefined) {
				buscarComprasCliente(cedula_cliente);
			}
			$('#consultaClienteCompras').on('blur change','#cedula_cliente',function(){
				var cedula_cliente = $('#cedula_cliente').val();
				buscarComprasCliente(cedula_cliente);
			});
		});
	</script>
</body>
</html>@endsection
