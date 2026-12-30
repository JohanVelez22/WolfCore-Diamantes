{{-- C_RenovacionCompras (referencia): compras/renovaciones/V_Renovacion_Compras_Vigentes dentro del marco de CodeIgniter --}}
@php $sesion = app(\App\Support\CodeIgniter\SesionCi::class); $consulta = request()->query->all(); @endphp
@extends('layouts.ci')

@section('contenido')
<!--  Limpiar las vearibles de SessionStorage si es necesario (ya guardo la renovación...)-->
@php if ($tipo_compra == 1 && ($consulta['limpiarSessionStorage'] ?? null) == 'ok'): @endphp
	<script nonce="{!! csp_nonce() !!}"> sessionStorage.removeItem('renovacionCompra');</script>
@php elseif ($tipo_compra == 3 && ($consulta['limpiarSessionStorage'] ?? null) == 'ok'): @endphp
	<script nonce="{!! csp_nonce() !!}"> sessionStorage.removeItem('renovacionCompraMay');</script>
@php elseif ($tipo_compra == 4 && ($consulta['limpiarSessionStorage'] ?? null) == 'ok'): @endphp
	<script nonce="{!! csp_nonce() !!}"> sessionStorage.removeItem('renovacionCompraVeh');</script>
@php endif; @endphp
<!-- Main section-->
<section class="section-container">
	<!-- Page content-->
	<div class="content-wrapper">
		<div class="content-heading">
			<div>
				{!! html_escape($tittle) !!} <i class="fa fa-sync-alt"></i> <small>Digite el contrato, elija los meses a pagar y pulse Terminar</small>
			</div>
		</div>
@include('movimientos.cuentas_sedes.aviso')
@includeWhen(\App\Support\Interfaz::nueva(), 'compras.renovaciones.asistente')
		<!-- START card-->
		@php if ($tipo_compra == 4): @endphp
			<div class="card bg-{!! html_escape($cardColor) !!} mb-3">
				<!-- START card-header-->
				<div class="card-header text-white">
				@php else: @endphp
					<div class="card border-{!! html_escape($cardColor) !!} mb-3">
						<!-- START card-header-->
						<div class="card-header bg-{!! html_escape($cardColor) !!} text-white">
						@php endif; @endphp
						<strong>
							Información del Contrato <i class="fa fa-newspaper"></i>
						</strong>
						<strong class="float-right">
							Nº de Renovación: <em class="fa fa-sort-numeric-down"></em> <span class="font-italic">
								{!! html_escape($numero_renovacion) !!}
							</span>
						</strong>
					</div>
					<div class="card-body text-dark bg-secondary" id="comprasVigentesProrrogasRetiros">
						<form action="{!! base_url('guardar_renovacion') !!}" method="post">
							<div class="form-inline mb-2">
							<!-- SECCIÓN PARA ELEGIR NEGOCIO -->
							@php if (count($sesion->get('negocios')) > 1): @endphp
								<label for="negocio_id" class="col-sm-1 col-md-1 col-xl-1 col-form-label font-weight-bold"> Negocio </label>
								<div class="col-11">
									<div class="input-group mb-2">
										<div class="input-group-prepend">
											<div class="input-group-text">
												<i class="fa fa-store-alt"></i>
											</div>
										</div>
										<select name="negocio_id" id="negocio_id" class="custom-select border border-primary">
											@php $negocioId = $negocioElegido ?? $sesion->get('negocioId');
												foreach ($sesion->get('negocios') as $key => $value) {
													// $key y $value ya vienen escapados por M_Login::getNegocios (htmlspecialchars): no escapar dos veces
													echo '<option value="'. $key .'" '.($negocioId == $key ? 'selected' : '') .'>'. $value .'</option>';
												} @endphp
										</select>
									</div>
								</div>
							@php endif; @endphp
							<!-- SECCIÓN PARA ELEGIR NEGOCIO -->
								<label for="compra_compra"
									class="col-sm-1 col-md-1 col-xl-1 col-form-label font-weight-bold">Contrato
									Nº</label>
								<div class="col-lg-3 col-md-3 col-sm-3">
									<div class="input-group mb-1">
										<div class="input-group-prepend">
											<div class="input-group-text">
												<i class="fa fa-sort-numeric-down"></i>
											</div>
										</div>
										{!! form_input($Compra_Compra = array(
											'type' => 'number',
											'id' => 'compra_compra',
											'name' => 'Compra_Compra',
											'class' => 'form-control',
											'value' => isset($numeroCompra) ? $numeroCompra : '',
											'required' => 'ok'
										)) !!}
										{!! form_input($Tipo_Compra = array(
											'type' => 'hidden',
											'id' => 'tipo_compra',
											'name' => 'Tipo_Compra',
											'class' => 'form-control',
											'value' => $tipo_compra,
										)) !!}
										{!! form_input($Id_Compra = array(
											'type' => 'hidden',
											'id' => 'compra_id',
											'class' => 'form-control'
										)) !!}
									</div>
								</div>
								<label for="avaluador"
									class="col-sm-1 col-md-1 col-xl-1 col-form-label font-weight-bold"> Avaluador
								</label>
								<div class="col-lg-3 col-md-3 col-sm-3">
									<div class="input-group mb-1">
										<div class="input-group-prepend">
											<div class="input-group-text">
												<i class="fa fa-user-tie"></i>
											</div>
										</div>
										{!! form_input($Avaluador_Articulo = array(
											'type' => 'text',
											'id' => 'avaluador',
											'name' => 'Avaluador_Articulo',
											'class' => 'form-control',
											'readonly' => 'ok'
										)) !!}
									</div>
								</div>

								<label for="estado_compra"
									class="col-sm-1 col-md-1 col-xl-1 col-form-label font-weight-bold"> Estado </label>
								<div class="col-lg-3 col-md-3 col-sm-3" id="input_group_estado">
									<div class="input-group mb-2">
										<div class="input-group-prepend">
											<div class="input-group-text" id="input_estado">
												<i class="fa fa-list-ul"></i>
											</div>
										</div>
										{!! form_input($Estado_Compra = array(
											'type' => 'text',
											'id' => 'estado_compra',
											'name' => 'Estado_Compra',
											'class' => 'form-control font-weight-bold',
											'readonly' => 'ok'
										)) !!}
									</div>
								</div>
							</div>

							<div class="form-inline mb-2">
								<label for="cedula"
									class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold">Documento de
									Identidad</label>
								<div class="col-lg-4 col-md-4 col-sm-4">
									<div class="input-group mb-1">
										<div class="input-group-prepend">
											<div class="input-group-text">
												<i class="fa fa-id-card"></i>
											</div>
										</div>
										{!! form_input($Cedula_Cliente = array(
											'type' => 'text',
											'id' => 'cedula',
											'name' => 'Cedula_Cliente',
											'class' => 'form-control',
											'readonly' => 'ok'
										)) !!}
									</div>
								</div>

								<label for="telefono"
									class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold">Teléfono</label>
								<div class="col-lg-4 col-md-4 col-sm-4">
									<div class="input-group mb-1">
										<div class="input-group-prepend">
											<div class="input-group-text">
												<i class="fa fa-phone-square"></i>
											</div>
										</div>
										{!! form_input($Telefono_Cliente = array(
											'type' => 'text',
											'id' => 'telefono',
											'name' => 'Telefono_Cliente',
											'class' => 'form-control',
											'readonly' => 'ok'
										)) !!}
									</div>
								</div>
							</div>

							<div class="form-inline mb-2">
								<label for="nombres"
									class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold">Nombres</label>
								<div class="col-lg-4 col-md-4 col-sm-4">
									<div class="input-group mb-2">
										<div class="input-group-prepend">
											<div class="input-group-text">
												<i class="fa fa-font"></i>
											</div>
										</div>
										{!! form_input($Nombres_Cliente = array(
											'type' => 'text',
											'id' => 'nombres',
											'name' => 'Nombres_Cliente',
											'class' => 'form-control',
											'readonly' => 'ok'
										)) !!}
									</div>
								</div>

								<label for="apellidos"
									class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold">Apellidos</label>
								<div class="col-lg-4 col-md-4 col-sm-4">
									<div class="input-group mb-2">
										<div class="input-group-prepend">
											<div class="input-group-text">
												<i class="fa fa-bold"></i>
											</div>
										</div>
										{!! form_input($Apellidos_Cliente = array(
											'type' => 'text',
											'id' => 'apellidos',
											'name' => 'Apellidos_Cliente',
											'class' => 'form-control',
											'readonly' => 'ok'
										)) !!}
									</div>
								</div>
							</div>

							@php if ($tipo_compra == 4): @endphp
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
							@php else: @endphp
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
							@php endif; @endphp

							<div class="form-inline mb-2">
								<label for="fecha"
									class="col-sm-1 col-md-1 col-xl-1 col-form-label font-weight-bold text-center">
									Fecha Ingreso </label>
								<div class="col-lg-3 col-md-3 col-sm-3">
									<div class="input-group mb-2">
										<div class="input-group-prepend">
											<div class="input-group-text">
												<i class="fa fa-calendar-check"></i>
											</div>
										</div>
										{!! form_input($Fecha_Compra = array(
											'type' => 'text',
											'id' => 'fecha',
											'name' => 'Fecha_Compra',
											'class' => 'form-control',
											'readonly' => 'ok'
										)) !!}
									</div>
								</div>

								<label for="vencimiento"
									class="col-sm-1 col-md-1 col-xl-1 col-form-label font-weight-bold text-center">
									Fecha Vencimiento </label>
								<div class="col-lg-3 col-md-3 col-sm-3">
									<div class="input-group mb-2">
										<div class="input-group-prepend">
											<div class="input-group-text">
												<i class="fa fa-calendar-times"></i>
											</div>
										</div>
										{!! form_input($Vencimiento_Compra = array(
											'type' => 'text',
											'id' => 'vencimiento',
											'name' => 'Vencimiento_Compra',
											'class' => 'form-control',
											'readonly' => 'ok'
										)) !!}
									</div>
								</div>

								<label for="porcentaje"
									class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold text-center">
									Porcentaje </label>
								<div class="col-lg-2 col-md-2 col-sm-2">
									<div class="input-group mb-2">
										<div class="input-group-prepend">
											<div class="input-group-text">
												<i class="fa fa-percent"></i>
											</div>
										</div>
										{!! form_input($Porcentaje_Compra = array(
											'type' => 'text',
											'id' => 'porcentaje',
											'name' => 'Porcentaje_Compra',
											'class' => 'form-control',
											'readonly' => 'ok'
										)) !!}
									</div>
								</div>
							</div>

							<div class="form-inline mb-2">
								<label for="valor"
									class="col-sm-1 col-md-1 col-xl-1 col-form-label font-weight-bold text-center">
									Valor Compra </label>
								<div class="col-lg-3 col-md-3 col-sm-3">
									<div class="input-group mb-2">
										<div class="input-group-prepend">
											<div class="input-group-text">
												<i class="fa fa-money-bill-alt"></i>
											</div>
										</div>
										{!! form_input($Valor_Compra = array(
											'type' => 'text',
											'id' => 'valor',
											'name' => 'Valor_Compra',
											'class' => 'form-control',
											'readonly' => 'ok'
										)) !!}
									</div>
								</div>

								<label for="original"
									class="col-sm-1 col-md-1 col-xl-1 col-form-label font-weight-bold text-center">
									Valor Original </label>
								<div class="col-lg-3 col-md-3 col-sm-3">
									<div class="input-group mb-2">
										<div class="input-group-prepend">
											<div class="input-group-text">
												<i class="fa fa-money-bill-wave"></i>
											</div>
										</div>
										{!! form_input($Valor_Original = array(
											'type' => 'text',
											'id' => 'original',
											'name' => 'Valor_Original',
											'class' => 'form-control',
											'readonly' => 'ok'
										)) !!}
									</div>
								</div>

								<label for="meses"
									class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold text-center">
									Meses Transcurridos </label>
								<div class="col-lg-2 col-md-2 col-sm-2">
									<div class="input-group mb-2">
										<div class="input-group-prepend">
											<div class="input-group-text">
												<i class="fa fa-clock"></i>
											</div>
										</div>
										{!! form_input($Meses_Compra = array(
											'type' => 'text',
											'id' => 'meses',
											'name' => 'Meses_Compra',
											'class' => 'form-control',
											'readonly' => 'ok'
										)) !!}
									</div>
								</div>
							</div>

							<div class="form-inline mb-2">
								<label for="renova_paga"
									class="col-sm-1 col-md-1 col-xl-1 col-form-label font-weight-bold text-center">
									Renovaciones Pagadas</label>
								<div class="col-lg-3 col-md-3 col-sm-3">
									<div class="input-group mb-2">
										<div class="input-group-prepend">
											<div class="input-group-text">
												<i class="fa fa-dollar-sign"></i>
											</div>
										</div>
										{!! form_input($Renovaciones_Compra = array(
											'type' => 'text',
											'id' => 'renova_paga',
											'name' => 'Renovaciones_Compra',
											'class' => 'form-control',
											'readonly' => 'ok'
										)) !!}
									</div>
								</div>

								<label for="renova_debe"
									class="col-sm-1 col-md-1 col-xl-1 col-form-label font-weight-bold text-center">
									Renovaciones Por Pagar </label>
								<div class="col-lg-3 col-md-3 col-sm-3">
									<div class="input-group mb-2">
										<div class="input-group-prepend">
											<div class="input-group-text">
												<i class="fa fa-sync-alt"></i>
											</div>
										</div>
										{!! form_input($Total_Renovaciones = array(
											'type' => 'text',
											'id' => 'renova_debe',
											'name' => 'Total_Renovaciones',
											'class' => 'form-control',
											'readonly' => 'ok'
										)) !!}
									</div>
								</div>

								<label for="prorrogas"
									class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold text-center">
									Meses Pagados </label>
								<div class="col-lg-2 col-md-2 col-sm-2">
									<div class="input-group mb-2">
										<div class="input-group-prepend">
											<div class="input-group-text">
												<i class="fa fa-clock"></i>
											</div>
										</div>
										{!! form_input($Meses_Compra = array(
											'type' => 'text',
											'id' => 'prorrogas',
											'name' => 'Meses_Compra',
											'class' => 'form-control',
											'readonly' => 'ok'
										)) !!}
									</div>
								</div>
							</div>

							<div class="form-inline mb-2">
								<label for="sobrecosto"
									class="col-sm-1 col-md-1 col-xl-1 col-form-label font-weight-bold text-center">
									Sobrecosto Retiro</label>
								<div class="col-lg-3 col-md-3 col-sm-3">
									<div class="input-group mb-2">
										<div class="input-group-prepend">
											<span class="input-group-text">
												<i class="fa fa-dollar-sign"></i>
											</span>
										</div>
										{!! form_input($Sobrecosto_Compra = array(
											'type' => 'text',
											'id' => 'sobrecosto',
											'name' => 'Sobrecosto_Compra',
											'class' => 'form-control',
											'readonly' => 'ok'
										)) !!}
									</div>
								</div>

								<label for="retroventa"
									class="col-sm-1 col-md-1 col-xl-1 col-form-label font-weight-bold text-center">
									Total Retiro</label>
								<div class="col-lg-3 col-md-3 col-sm-3">
									<div class="input-group mb-2">
										<div class="input-group-prepend">
											<div class="input-group-text">
												<i class="fa fa-upload"></i>
											</div>
										</div>
										{!! form_input($Retroventa_Compra = array(
											'type' => 'text',
											'id' => 'retroventa',
											'name' => 'Retroventa_Compra',
											'class' => 'form-control',
											'readonly' => 'ok'
										)) !!}
									</div>
								</div>

								<label for="mesesVencidos"
									class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold text-center">
									Meses Vencidos </label>
								<div class="col-lg-2 col-md-2 col-sm-2">
									<div class="input-group mb-2">
										<div class="input-group-prepend">
											<div class="input-group-text">
												<i class="fas fa-stopwatch"></i>
											</div>
										</div>
										{!! form_input($Meses_Debe = array(
											'type' => 'text',
											'id' => 'mesesVencidos',
											'name' => 'Meses_Debe',
											'class' => 'form-control',
											'readonly' => 'ok'
										)) !!}
									</div>
								</div>

								<label for="observaciones"
									class="col-12 col-form-label">
									Observaciones </label>
								<div class="col-12">
									<div class="input-group mb-2">
										<div class="input-group-prepend">
											<div class="input-group-text">
												<i class="fas fa-eye"></i>
											</div>
										</div>
										{!! form_input($Meses_Debe = array(
											'type' => 'text',
											'id' => 'observaciones',
											'name' => 'Meses_Debe',
											'class' => 'form-control dl-campo-aviso',
											'readonly' => 'ok'
										)) !!}
									</div>
								</div>
							</div>
							<!-- START card-->
							<div class="row justify-content-center align-items-center">
								<div class="col-lg-10 col-md-10 col-sm-10">
									@php if ($tipo_compra == 4): @endphp
										<div class="card bg-{!! html_escape($cardColor) !!}">
											<div class="card-header">
											@php else: @endphp
												<div class="card border-{!! html_escape($cardColor) !!}">
													<div class="card-header text-white bg-{!! html_escape($cardColor) !!}">
													@php endif; @endphp
													@php if ($tipo_compra == 1 && $sesion->get('factura') == 't'): @endphp
														<strong>
															Información de la Factura <i class="fa fa-money-check-alt"></i>
														</strong>
														<strong class="float-right">
															Nº Factura: <em class="fa fa-sort-numeric-down"></em>
															<span class="font-italic">
																{!! \App\Support\Interfaz::nueva() ? 'se asigna al guardar' : html_escape($numero_factura) !!}
															</span>
														</strong>
													@php else: @endphp
														<strong>
															Información de la Renovación <i class="fa fa-sync-alt"></i>
														</strong>
														<strong class="float-right">
															Nº Renovación: <em class="fa fa-sort-numeric-down"></em>
															<span class="font-italic">
																{!! html_escape($numero_renovacion) !!}
															</span>
														</strong>
													@php endif; @endphp
												</div>
												<div class="card-body bg-secondary text-dark">
													<div class="form-inline mb-2">
														<label for="mesesRenovar"
															class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold">
															Meses a Pagar</label>
														<div class="col-lg-3 col-md-3 col-sm-4">
															<div class="input-group mb-2">
																<div class="input-group-prepend">
																	<span class="input-group-text">
																		<i class="fa fa-sync-alt"></i>
																	</span>
																</div>
																{!! form_input($Meses_Renovacion = array(
																	'type' => 'number',
																	'id' => 'mesesRenovar',
																	'name' => 'mesesRenovar',
																	'class' => 'form-control '
																)) !!}
															</div>
														</div>
														<label for="fechaProrroga"
															class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold">
															Fecha Prórroga </label>
														<div class="col-lg-3 col-md-3 col-sm-4">
															<div class="input-group mb-1">
																<div class="input-group-prepend">
																	<div class="input-group-text">
																		<i class="fa fa-calendar"></i>
																	</div>
																</div>
																{!! form_input($fechaProrroga = array(
																	'type' => 'date',
																	'id' => 'fechaProrroga',
																	'name' => 'fechaProrroga',
																	'class' => 'form-control',
																	'min' => $sesion->get('fechaMin'),
																	'value' => $sesion->get('fechaUsuario'),
																	'max' => $sesion->get('fechaMax'),
																	'required' => 'true'
																)) !!}
															</div>
														</div>
														<button id="btnAgregar" type="button" class="btn btn-info mb-2">
															<em class="fa fa-plus"></em> Agregar
														</button>
													</div>

													<div class="row justify-content-center align-items-center mb-4">
														<div class="col-lg-10 col-md-10 col-sm-10">
															<table class=" table table-sm">
																<thead class="text-center">
																	<tr>
																		<th>
																			Item <i class="fa fa-sort-numeric-down"></i>
																		</th>
																		<th>
																			Contrato <i class="fas fa-newspaper"></i>
																		</th>
																		<th>
																			Meses <i class="fa fa-clock"></i>
																		</th>
																		<th>
																			Vencimiento <i
																				class="fa fa-calendar-plus"></i>
																		</th>
																		<th>
																			Valor <i class="fa fa-money-bill-alt"></i>
																		</th>
																		<th>
																			Quitar <i class="fa fa-times-circle"></i>
																		</th>
																	</tr>
																</thead>
																<tbody class='text-center' id="datosRenovacion">
																</tbody>
															</table>
														</div>
													</div>

													<div class="form-inline mb-2">
														<label for="Total"
															class="col-sm-2 col-md-2 col-xl-2 font-weight-bold"> Total
														</label>
														<div class="col-lg-4 col-md-4 col-sm-4">
															<div class="input-group mb-2">
																<div class="input-group-prepend">
																	<span class="input-group-text">
																		<i class="fa fa-money-bill-alt"></i>
																	</span>
																</div>
																{!! form_input($Total_Renovaciones = array(
																	'type' => 'text',
																	'id' => 'Total',
																	'name' => 'Total_Renovaciones',
																	'class' => 'form-control',
																	'required' => 'ok',
																	'readonly' => 'ok'
																)) !!}
																{!! form_input($ruta = array(
																	'type' => 'hidden',
																	'id' => 'ruta',
																	'name' => 'ruta',
																	'class' => 'form-control',
																	'value' => $ruta,
																)) !!}
															</div>
														</div>
													</div>
												</div>
											</div>
										</div>
									</div>
									<!--- END CARD ---->
								</div>

								@include('compras.medio_pago') {{-- Efectivo, banco o mixto --}}
@includeWhen($mesesHabiles, 'compras.renovaciones.resultado')
								<div class="card-footer bg-{!! html_escape($cardColor) !!}">
									<div class="dl-acciones">
										<button type="submit" class="btn btn-success btn-lg">
											<em class="fa fa-hand-holding-usd"></em> Terminar
										</button>
										@php if ($tipo_compra == 1 || $tipo_compra == 4): @endphp
											<button type="button" class="btn btn-info btn-lg" data-dl-click="calculadora();">
												<em class="fas fa-calculator"></em> Calculadora
											</button>
										@php else: @endphp
											<button type="button" class="btn btn-info btn-lg" data-dl-click="calculadora();">
												<em class="fas fa-calculator"></em> Calculadora
											</button>
										@php endif; @endphp
										<button type="reset" id="btnLimpiar" class="btn btn-secondary btn-lg">
											<em class="fas fa-broom"></em> Limpiar
										</button>
									</div>
								</div>
							</form>
						</div>
					<!--- END CARD ---->
				</div>
</section>
@if ($cobroOtraSede)
@include('compras.renovaciones.otra_sede')
@endif
@endsection

@section('scripts')
@include('compras.script')
@includeWhen(! \App\Support\Interfaz::nueva(), 'compras.renovaciones.vencimiento_visto')
@endsection
