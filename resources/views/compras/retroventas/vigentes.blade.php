{{-- C_RetroventaCompras (referencia): compras/retroventas/V_Retroventa_Compras_Vigentes dentro del marco de CodeIgniter --}}
@php $sesion = app(\App\Support\CodeIgniter\SesionCi::class); $consulta = request()->query->all(); @endphp
@extends('layouts.ci')

@section('contenido')
<!--  Limpiar las vearibles de SessionStorage si es necesario (ya guardo la renovación...)-->
@if ($tipo_compra==1 && ($consulta['limpiarSessionStorage'] ?? null)=='ok')
	<script nonce="{!! csp_nonce() !!}"> sessionStorage.removeItem('retroventaCompra');</script>
@elseif ($tipo_compra==3 && ($consulta['limpiarSessionStorage'] ?? null)=='ok')
	<script nonce="{!! csp_nonce() !!}"> sessionStorage.removeItem('retroventaCompraMay');</script>
@elseif ($tipo_compra==4 && ($consulta['limpiarSessionStorage'] ?? null)=='ok')
	<script nonce="{!! csp_nonce() !!}"> sessionStorage.removeItem('retroventaCompraVeh');</script>
@endif
<!-- Main section-->
	<section class="section-container">
		<!-- Page content-->
		<div class="content-wrapper">
			<div class="content-heading">
				<div>
					{!! html_escape($tittle) !!} <i class="fa fa-upload"></i> <small>Digite el contrato: el cliente paga valor más sobrecosto y recupera la prenda (o abona a capital)</small>
				</div>
			</div>
			<!-- START card-->
			@if ($tipo_compra==4)
				<div class="card bg-{!! html_escape($cardColor) !!} mb-3">
					<!-- START card-header-->
					<div class="card-header text-white">
			@else
				<div class="card border-{!! html_escape($cardColor) !!} mb-3">
					<!-- START card-header-->
					<div class="card-header bg-{!! html_escape($cardColor) !!} text-white">
			@endif
					<strong>
						Información del Contrato <i class="fa fa-newspaper"></i>
					</strong>
					<strong class="float-right">
						Nº de Retiro: <em class="fa fa-sort-numeric-down"></em>  <span class="font-italic"> {!! html_escape($numero_retiro) !!} </span>
					</strong>
				</div>
				<!--- END card-header ---->
				<!--- START card-body ---->
				<div class="card-body text-dark bg-secondary" id="comprasVigentesProrrogasRetiros">
					<div class="form-inline mb-2">
						<label for="compra_compra" class="col-sm-1 col-md-1 col-xl-1 col-form-label font-weight-bold">Contrato Nº</label>
						<div class="col-lg-3 col-md-3 col-sm-3">
							<div class="input-group mb-1">
								<div class="input-group-prepend">
									<div class="input-group-text">
										<i class="fa fa-sort-numeric-down"></i>
									</div>
								</div>
									{!! form_input($Compra_Compra = array(
											'type'     => 'number',
											'id'       => 'compra_compra',
											'name'     => 'Compra_Compra',
											'class'    => 'form-control',
											'value'    => isset($numeroCompra) ? $numeroCompra : '',
											'required' => 'ok'
										)) !!}
									{!! form_input($Tipo_Compra = array(
											'type'     => 'hidden',
											'id'       => 'tipo_compra',
											'name'     => 'Tipo_Compra',
											'class'    => 'form-control',
											'value'    => $tipo_compra,
										)) !!}
									{!! form_input($Id_Compra = array(
											'type'     => 'hidden',
											'id'       => 'compra_id',
											'class'    => 'form-control'
										)) !!}
							</div>
						</div>

						<label for="avaluador" class="col-sm-1 col-md-1 col-xl-1 col-form-label font-weight-bold"> Avaluador </label>
						<div class="col-lg-3 col-md-3 col-sm-3">
							<div class="input-group mb-1">
								<div class="input-group-prepend">
									<div class="input-group-text">
										<i class="fa fa-user-tie"></i>
									</div>
								</div>
									{!! form_input($Avaluador_Articulo = array(
											'type'     => 'text',
											'id'       => 'avaluador',
											'name'     => 'Avaluador_Articulo',
											'class'    => 'form-control',
											'value'    => isset($compra->avaluador_nombre) ? $compra->avaluador_nombre : '',
											'readonly' =>'ok'
										)) !!}
							</div>
						</div>

						<label for="estado_compra" class="col-sm-1 col-md-1 col-xl-1 col-form-label font-weight-bold"> Estado </label>
						<div class="col-lg-3 col-md-3 col-sm-3" id="input_group_estado">
							<div class="input-group mb-2">
								<div class="input-group-prepend">
									<div class="input-group-text" id="input_estado">
										<i class="fa fa-list-ul"></i>
									</div>
								</div>
									{!! form_input($Estado_Compra = array(
											'type'     => 'text',
											'id'       => 'estado_compra',
											'name'     => 'Estado_Compra',
											'class'    => 'form-control font-weight-bold',
											'value'    => isset($compra->estado_compra) ? $compra->estado_compra : '',
											'readonly' => 'ok'
										)) !!}
							</div>
						</div>
					</div>

					<div class="form-inline mb-2">
						<label for="cedula" class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold">Documento de Identidad</label>
						<div class="col-lg-4 col-md-4 col-sm-4">
							<div class="input-group mb-1">
								<div class="input-group-prepend">
									<div class="input-group-text">
										<i class="fa fa-id-card"></i>
									</div>
								</div>
									{!! form_input($Cedula_Cliente = array(
											'type'     => 'text',
											'id'       => 'cedula',
											'name'     => 'Cedula_Cliente',
											'class'    => 'form-control',
											'value'    => isset($compra->persona_cedula) ? $compra->persona_cedula : '',
											'readonly' =>'ok'
										)) !!}
							</div>
						</div>

						<label for="telefono" class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold">Teléfono</label>
						<div class="col-lg-4 col-md-4 col-sm-4">
							<div class="input-group mb-1">
								<div class="input-group-prepend">
									<div class="input-group-text">
										<i class="fa fa-phone-square"></i>
									</div>
								</div>
									{!! form_input($Telefono_Cliente = array(
											'type'     => 'text',
											'id'       => 'telefono',
											'name'     => 'Telefono_Cliente',
											'class'    => 'form-control',
											'value'    => isset($compra->persona_telefono) ? $compra->persona_telefono : '',
											'readonly' =>'ok'
										)) !!}	
							</div>
						</div>
					</div>

					<div class="form-inline mb-2">
						<label for="nombres" class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold">Nombres</label>
						<div class="col-lg-4 col-md-4 col-sm-4">
							<div class="input-group mb-2">
								<div class="input-group-prepend">
									<div class="input-group-text">
										<i class="fa fa-font"></i>
									</div>
								</div>
									{!! form_input($Nombres_Cliente = array(
											'type'     => 'text',
											'id'       => 'nombres',
											'name'     => 'Nombres_Cliente',
											'class'    => 'form-control',
											'value'    => isset($compra->persona_nombre) ? $compra->persona_nombre : '',
											'readonly' =>'ok'
										)) !!}
							</div>
						</div>

						<label for="apellidos" class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold">Apellidos</label>
						<div class="col-lg-4 col-md-4 col-sm-4">
							<div class="input-group mb-2">
								<div class="input-group-prepend">
									<div class="input-group-text">
										<i class="fa fa-bold"></i>
									</div>
								</div>
									{!! form_input($Apellidos_Cliente = array(
											'type'     => 'text',
											'id'       => 'apellidos',
											'name'     => 'Apellidos_Cliente',
											'class'    => 'form-control',
											'value'    => isset($compra->persona_apellido) ? $compra->persona_apellido : '',
											'readonly' =>'ok'
										)) !!}
							</div>
						</div>
					</div>

					@if ($tipo_compra==4)
						<div class="row justify-content-center align-items-center mb-4">
							<div class="col-lg-10 col-md-10 col-sm-10">
								<table class=" table table-sm">
									<thead class="text-center">
										<tr>
											<th>
												Placa <i class="fa fa-registered"></i>
											</th>
											<th>
												Clase <i class="fa fa-object-group"></i>
											</th>
											<th>
												Marca <i class="fa fa-tag"></i>
											</th>
											<th>
												Línea <i class="fa fa-barcode"></i>
											</th>
											<th>
												Modelo <i class="fa fa-calendar"></i>
											</th>
											<th>
												Color <i class="fa fa-palette"></i>
											</th>
											<th>
												Kilometraje <i class="fa fa-road"></i>
											</th>
											<th> 
												Motor N° <i class="fa fa-cogs"></i>
											</th>
											<th> 
												Chasis N° <i class="fa fa-code-branch"></i>
											</th>
										</tr>
									</thead>
									<tbody class='text-center' id="bodyDetallesCompraVehiculo">
									</tbody>
								</table>
							</div>
						</div>
					@else
						<div class="row justify-content-center align-items-center mb-4">
							<div class="col-lg-10 col-md-10 col-sm-10">
								<table class=" table table-sm">
									<thead class="text-center">
										<tr>
											<th> Artículo <i class="fa fa-sort-numeric-down"></i> </th>
											<th> Grupo <i class="fa fa-object-ungroup"></i> </th>
											<th> Subgrupo <i class="fa fa-object-group"></i> </th>
											<th width="35%"> Detalle <i class="fa fa-info-circle"></i> </th>
											<th width="10%"> Peso Estimado <i class="fas fa-piggy-bank"></i> </th>
											<th width="10%"> Peso Real <i class="fa fa-weight"></i> </th>
											<th> Valor <i class="fa fa-money-bill-alt"></i> </th>
										</tr>
									</thead>
									<tbody class='text-center' id="bodyDetallesCompra">
									</tbody>
								</table>
							</div>
						</div>
					@endif

					<div class="form-inline mb-2">
						<label for="fecha" class="col-sm-1 col-md-1 col-xl-1 col-form-label font-weight-bold text-center"> Fecha Ingreso </label>
						<div class="col-lg-3 col-md-3 col-sm-3">
							<div class="input-group mb-2">
								<div class="input-group-prepend">
									<div class="input-group-text">
										<i class="fa fa-calendar-check"></i>
									</div>
								</div>
									{!! form_input($Fecha_Compra = array(
											'type'     => 'text',
											'id'       => 'fecha',
											'name'     => 'Fecha_Compra',
											'class'    => 'form-control',
											'readonly' => 'ok'
										)) !!}
							</div>
						</div>

						<label for="vencimiento" class="col-sm-1 col-md-1 col-xl-1 col-form-label font-weight-bold text-center"> Fecha Vencimiento </label>
						<div class="col-lg-3 col-md-3 col-sm-3">
							<div class="input-group mb-2">
								<div class="input-group-prepend">
									<div class="input-group-text">
										<i class="fa fa-calendar-times"></i>
									</div>
								</div>
									{!! form_input($Vencimiento_Compra = array(
											'type'     => 'text',
											'id'       => 'vencimiento',
											'name'     => 'Vencimiento_Compra',
											'class'    => 'form-control',
											'readonly' => 'ok'
										)) !!}
							</div>
						</div>

						<label for="porcentaje" class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold text-center"> Porcentaje </label>
						<div class="col-lg-2 col-md-2 col-sm-2">
							<div class="input-group mb-2">
								<div class="input-group-prepend">
									<div class="input-group-text">
										<i class="fa fa-percent"></i>
									</div>
								</div>
									{!! form_input($Porcentaje_Compra = array(
											'type'     => 'text',
											'id'       => 'porcentaje',
											'name'     => 'Porcentaje_Compra',
											'class'    => 'form-control',
											'readonly' => 'ok'
										)) !!}
							</div>
						</div>
					</div>

					<div class="form-inline mb-2">
						<label for="valor" class="col-sm-1 col-md-1 col-xl-1 col-form-label font-weight-bold text-center"> Valor Compra </label>
						<div class="col-lg-3 col-md-3 col-sm-3">
							<div class="input-group mb-2">
								<div class="input-group-prepend">
									<div class="input-group-text">
										<i class="fa fa-money-bill-alt"></i>
									</div>
								</div>
									{!! form_input($Valor_Compra = array(
											'type'     => 'text',
											'id'       => 'valor',
											'name'     => 'Valor_Compra',
											'class'    => 'form-control',
											'readonly' => 'ok'
										)) !!}
							</div>
						</div>

						<label for="original" class="col-sm-1 col-md-1 col-xl-1 col-form-label font-weight-bold text-center"> Valor Original </label>
						<div class="col-lg-3 col-md-3 col-sm-3">
							<div class="input-group mb-2">
								<div class="input-group-prepend">
									<div class="input-group-text">
										<i class="fa fa-money-bill-wave"></i>
									</div>
								</div>
									{!! form_input($Valor_Original = array(
											'type'     => 'text',
											'id'       => 'original',
											'name'     => 'Valor_Original',
											'class'    => 'form-control',
											'readonly' => 'ok'
										)) !!}
							</div>
						</div>

						<label for="meses" class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold text-center"> Meses Transcurridos </label>
						<div class="col-lg-2 col-md-2 col-sm-2">
							<div class="input-group mb-2">
								<div class="input-group-prepend">
									<div class="input-group-text">
										<i class="fa fa-clock"></i>
									</div>
								</div>
									{!! form_input($Meses_Compra = array(
											'type'     => 'text',
											'id'       => 'meses',
											'name'     => 'Meses_Compra',
											'class'    => 'form-control',
											'readonly' => 'ok'
										)) !!}
							</div>
						</div>
					</div>

					<div class="form-inline mb-2">
						<label for="renova_paga" class="col-sm-1 col-md-1 col-xl-1 col-form-label font-weight-bold text-center"> Renovaciones Pagadas</label>
						<div class="col-lg-3 col-md-3 col-sm-3">
							<div class="input-group mb-2">
								<div class="input-group-prepend">
									<div class="input-group-text">
										<i class="fa fa-dollar-sign"></i>
									</div>
								</div>
									{!! form_input($Renovaciones_Compra = array(
											'type'     => 'text',
											'id'       => 'renova_paga',
											'name'     => 'Renovaciones_Compra',
											'class'    => 'form-control',
											'readonly' => 'ok'
										)) !!}
							</div>
						</div>

						<label for="renova_debe" class="col-sm-1 col-md-1 col-xl-1 col-form-label font-weight-bold text-center"> Renovaciones Por Pagar </label>
						<div class="col-lg-3 col-md-3 col-sm-3">
							<div class="input-group mb-2">
								<div class="input-group-prepend">
									<div class="input-group-text">
										<i class="fa fa-sync-alt"></i>
									</div>
								</div>
									{!! form_input($Total_Renovaciones = array(
											'type'     => 'text',
											'id'       => 'renova_debe',
											'name'     => 'Total_Renovaciones',
											'class'    => 'form-control',
											'readonly' => 'ok'
										)) !!}
							</div>
						</div>

						<label for="prorrogas" class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold text-center"> Meses Pagados </label>
						<div class="col-lg-2 col-md-2 col-sm-2">
							<div class="input-group mb-2">
								<div class="input-group-prepend">
									<div class="input-group-text">
										<i class="fa fa-clock"></i>
									</div>
								</div>
									{!! form_input($Meses_Compra = array(
											'type'     => 'text',
											'id'       => 'prorrogas',
											'name'     => 'Meses_Compra',
											'class'    => 'form-control',
											'readonly' => 'ok'
										)) !!}
							</div>
						</div>
					</div>

					<div class="form-inline mb-2">
						<label for="sobrecosto" class="col-sm-1 col-md-1 col-xl-1 col-form-label font-weight-bold text-center"> Sobrecosto Retiro</label>
						<div class="col-lg-3 col-md-3 col-sm-3">
							<div class="input-group mb-2">
								<div class="input-group-prepend">
									<span class="input-group-text">
										<i class="fa fa-dollar-sign"></i>
									</span>
								</div>
									{!! form_input($Sobrecosto_Compra = array(
											'type'     => 'text',
											'id'       => 'sobrecosto', 'aria-label' => 'Sobrecosto inferior al 10 %',
											'name'     => 'Sobrecosto_Compra',
											'class'    => 'form-control',
											'readonly' => 'ok'
										)) !!}
							</div>
						</div>

						<label for="retroventa" class="col-sm-1 col-md-1 col-xl-1 col-form-label font-weight-bold text-center"> Total Retiro</label>
						<div class="col-lg-3 col-md-3 col-sm-3">
							<div class="input-group mb-2">
								<div class="input-group-prepend">
									<div class="input-group-text">
										<i class="fa fa-upload"></i>
									</div>
								</div>
									{!! form_input($Retroventa_Compra = array(
											'type'     => 'text',
											'id'       => 'retroventa',
											'name'     => 'Retroventa_Compra',
											'class'    => 'form-control',
											'readonly' => 'ok'
										)) !!}
							</div>
						</div>

						<label for="mesesVencidos" class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold text-center"> Meses Vencidos </label>
						<div class="col-lg-2 col-md-2 col-sm-2">
							<div class="input-group mb-2">
								<div class="input-group-prepend">
									<div class="input-group-text">
										<i class="fas fa-stopwatch"></i>
									</div>
								</div>
									{!! form_input($Meses_Debe = array(
											'type'     => 'text',
											'id'       => 'mesesVencidos',
											'name'     => 'Meses_Debe',
											'class'    => 'form-control',
											'readonly' => 'ok'
										)) !!}
							</div>
						</div>

						<label for="observaciones" class="col-12 col-form-label font-weight-bold text-center text-danger"> Observaciones </label>
						<div class="col-12">
							<div class="input-group mb-2">
								<div class="input-group-prepend">
									<div class="input-group-text">
										<i class="fas fa-eye"></i>
									</div>
								</div>
									{!! form_input($Meses_Debe = array(
											'type'     => 'text',
											'id'       => 'observaciones', 'aria-label' => 'Observaciones del contrato',
											'name'     => 'Meses_Debe',
											'class'    => 'form-control dl-campo-aviso',
											'readonly' => 'ok'
										)) !!}
							</div>
						</div>
					</div>
					</div>

					<!-- START card-form-->
					<form action="{!! base_url('guardar_retroventa') !!}" method="post">
						<div class="row justify-content-center align-items-center">
							<div class="col-lg-10 col-md-10 col-sm-10">
								@if ($tipo_compra==4)
									<!--- START CARD ---->
									<div class="card bg-{!! html_escape($cardColor) !!}">
										<!--- START card-header ---->
										<div class="card-header">
								@else
									<div class="card border-{!! html_escape($cardColor) !!}">
										<div class="card-header text-white bg-{!! html_escape($cardColor) !!}">
								@endif
									@if ($tipo_compra==1 && $sesion->get('factura')=='t')
										<strong>
											Información de la Factura <i class="fa fa-money-check-alt"></i>
										</strong>
										<strong class="float-right">
											Nº de Factura: <em class="fa fa-sort-numeric-down"></em>  <span class="font-italic"> {!! html_escape($numero_factura) !!} </span>
										</strong>
									@else
										<strong>
											Información del Retiro <i class="fa fa-sync-alt"></i>
										</strong>
										<strong class="float-right">
											Nº Retiro: <em class="fa fa-sort-numeric-down"></em>  
											<span class="font-italic"> {!! html_escape($numero_retiro) !!} </span>
										</strong>
									@endif
									</div>
									<!--- END card-header ---->
									<!--- START card-body ---->
									<div class="card-body bg-secondary text-dark">
										<div class="form-inline mb-2">
											<label for="descuento" class="form-label mr-3 font-weight-bold"> Descuento</label>
											<div class="mr-3">
												<div class="input-group mb-2">
													<div class="input-group-prepend">
														<span class="input-group-text">
															<i class="fa fa-arrow-down"></i>
														</span>
													</div>
														{!! form_input($descuentoRetiro = array(
																'type'     => 'text',
																'id'       => 'descuento',
																'name'     => 'descuentoRetiro',
																'data-dl-keyup'  => 'autoFormato(this)',
																'data-dl-change' => 'autoFormato(this)',
																'value'    => 0,
																'class'    => 'form-control'
															)) !!}
												</div>
											</div>
											@if ($tipo_compra == 4)

											@else

											<label for="abono" class="form-label mr-3 font-weight-bold"> Abono</label>
											<div class="mr-3">
												<div class="input-group mb-2">
													<div class="input-group-prepend">
														<span class="input-group-text">
															<input type="checkbox" id="toggleAbono" aria-label="Activar el abono a capital" data-dl-click="toggleInput()">
														</span>
													</div>
														{!! form_input($abonoCapital = array(
																'type'     => 'text',
																'id'       => 'abono', 'aria-label' => 'Abono a capital',
																'name'     => 'abonoCapital',
																'data-dl-keyup'  => 'autoFormato(this)',
																'data-dl-change' => 'autoFormato(this)',
																'value'    => 0,
																'class'    => 'form-control',
																'disabled' => 'disabled',
															)) !!}
												</div>
											</div>

											@endif
											
											

											<label for="fechaRetiro" class="form-label mr-3 font-weight-bold"> Fecha Retiro </label>
											<div class="mr-3">
												<div class="input-group mb-2">
													<div class="input-group-prepend">
														<div class="input-group-text">
															<i class="fa fa-calendar"></i>
														</div>
													</div>
														{!! form_input($fechaRetiro = array(
																'type'     => 'date',
																'id'       => 'fechaRetiro',
																'name'     => 'fechaRetiro',
																'class'    => 'form-control',
																'value'    => $sesion->get('fechaUsuario'),
																'min'      => $sesion->get('fechaMin'),
																'max'      => $sesion->get('fechaMax'),
																'required' => 'true'
															)) !!}
												</div>
											</div>
											
											<button id="btnAgregar" type="button" class="btn btn-info mb-2"> 
												<em class="fa fa-plus"></em> Agregar 
											</button>
										</div>
@if (! empty($descuentoAprobado))
@include('compras.retroventas.descuento')
@endif

										<div class="row justify-content-center align-items-center mb-4">
											<div class="col-lg-10 col-md-10 col-sm-10">
												<table class=" table table-sm">
													<thead class="text-center">
														<tr>
															<th> 
																Item <i class="fa fa-sort-numeric-down"></i>
															</th>
															<th> 
																Contrato <i class="fa fa-newspaper"></i>
															</th>
															<th> 
																Meses <i class="fa fa-clock"></i>
															</th>
															<th> 
																Sobrecosto <i class="fa fa-dollar-sign"></i>
															</th>
															<th> 
																Descuento <i class="fa fa-arrow-down"></i>
															</th>
															<th>
																Abono <i class="fas fa-piggy-bank"></i>
															</th>
															<th> 
																Total <i class="fa fa-money-bill-alt"></i>
															</th>
															<th> Quitar <i class="fa fa-times-circle"></i> </th>
														</tr>
													</thead>
													<tbody class='text-center' id="datosRetroventa">
													</tbody>
												</table>
											</div>
										</div>

										<div class="form-inline mb-2">
											<label for="sobrecosto_total" class="col-sm-1 col-md-1 col-xl-1 col-form-label font-weight-bold"> Sobrecosto </label>
											<div class="col-lg-3 col-md-3 col-sm-3">
												<div class="input-group mb-2">
													<div class="input-group-prepend">
														<span class="input-group-text">
															<i class="fa fa-dollar-sign"></i>
														</span>
													</div>
														{!! form_input($Sobrecosto_Retroventa = array(
																'type'     => 'text',
																'id'       => 'sobrecosto_total',
																'name'     => 'Sobrecosto_Retroventa',
																'class'    => 'form-control',
																'required' => 'ok',
																'readonly' => 'ok'
															)) !!}
												</div>
											</div>

											<label for="descuento" class="col-sm-1 col-md-1 col-xl-1 col-form-label font-weight-bold"> Descuento </label>
											<div class="col-lg-3 col-md-3 col-sm-3">
												<div class="input-group mb-2">
													<div class="input-group-prepend">
														<span class="input-group-text">
															<i class="fa fa-arrow-down"></i>
														</span>
													</div>
														{!! form_input($Descuento_Retroventa = array(
																'type'     => 'text',
																'id'       => 'descuento_total', 'aria-label' => 'Total del descuento',
																'name'     => 'Descuento_Retroventa',
																'class'    => 'form-control',
																'required' => 'ok',
																'readonly' => 'ok'
															)) !!}
												</div>
											</div>

											<label for="Total" class="col-sm-1 col-md-1 col-xl-1 col-form-label font-weight-bold"> Total </label>
											<div class="col-lg-3 col-md-3 col-sm-3">
												<div class="input-group mb-2">
													<div class="input-group-prepend">
														<span class="input-group-text">
															<i class="fa fa-money-bill-alt"></i>
														</span>
													</div>
														{!! form_input($Total_Retroventa = array(
																'type'     => 'text',
																'id'       => 'Total',
																'name'     => 'Total_Retroventa',
																'class'    => 'form-control',
																'required' => 'ok',
																'readonly' => 'ok'
															)) !!}
														{!! form_input($ruta = array(
																'type'     => 'hidden',
																'id'       => 'ruta',
																'name'     => 'ruta',
																'class'    => 'form-control',
																'value'    => $ruta,
															)) !!}
												</div>
											</div>
										</div>
									</div>
									<!--- END card-body ---->
								</div>
								<!--- END CARD ---->
							</div>
						</div>
					</div>
					<!--- END CARD ---->
					<!--- START card-footer ---->
@if (! empty($abonoMismoContrato))
@include('compras.retroventas.abono_capital')
@endif
					@include('compras.medio_pago')
					<div class="card-footer bg-{!! html_escape($cardColor) !!}">
						<div class="dl-acciones">
							<button type="submit" class="btn btn-success btn-lg"> 
								<em class="fa fa-hand-holding-usd"></em> Terminar 
							</button>
						@if ($tipo_compra==1 || $tipo_compra==4)
							<button type="button" class="btn btn-info btn-lg" data-dl-click="calculadora();"> 
								<em class="fas fa-calculator"></em> Calculadora 
							</button>
						@else
							<button type="button" class="btn btn-info btn-lg" data-dl-click="calculadora();"> 
								<em class="fas fa-calculator"></em> Calculadora 
							</button>
						@endif
							<button type="reset" id="btnLimpiar" class="btn btn-secondary btn-lg"> 
								<em class="fas fa-broom"></em> Limpiar 
							</button>
						</div>
					</div>
					<!--- END card-footer ---->
				</form>
				<!-- START card-form-->
			</div>		
			<!--- END CARD ---->
	</section>
<!-- END Main section-->
<script nonce="{!! csp_nonce() !!}">
	//Aviso de C_RetroventaCompras (?error=...). Solo se muestran los textos que escribe el servidor: un
	//enlace con otro texto en la URL no puede hacer aparecer un mensaje inventado. (SweetAlert lo carga V_Footer)
	document.addEventListener("DOMContentLoaded", function () {
		const params = new URLSearchParams(window.location.search);
		if (!params.has("error")) {
			return;
		}
		const MENSAJES = [
			/^El abono a capital se registra de a un contrato por operación\. Retire los demás contratos en otra operación\.$/,
			/^Debe haber pasado al menos \d+ mes(es)? para realizar un abono\.$/
		];
		const texto = params.get("error") || "";
		swal({
			title: "Advertencia",
			text: MENSAJES.some(function (m) { return m.test(texto); }) ? texto : "No se pudo completar la operación. Revise los datos e intente de nuevo.",
			icon: "warning",
			button: "Aceptar"
		}).then(() => {
			// Quita el parámetro "error" de la URL sin recargar la página
			history.replaceState(null, "", window.location.pathname + window.location.hash);
		});
	});
</script>


@endsection

@section('scripts')
@include('compras.script')
@endsection
