{{-- C_VentaCompras (referencia): compras/ventas/V_Venta_Compras_Almacen dentro del marco de CodeIgniter --}}
@php $sesion = app(\App\Support\CodeIgniter\SesionCi::class); $consulta = request()->query->all(); @endphp
@extends('layouts.ci')

@section('contenido')
<!--  Limpiar las vearibles de SessionStorage si es necesario (ya guardo la venta...)-->
@if ($tipo_compra==2 && ($consulta['limpiarSessionStorage'] ?? null)=='ok')
	<script nonce="{!! csp_nonce() !!}"> sessionStorage.removeItem('ventasCompra');</script>
@elseif ($tipo_compra==5 && ($consulta['limpiarSessionStorage'] ?? null)=='ok')
	<script nonce="{!! csp_nonce() !!}"> sessionStorage.removeItem('ventasCompraMay');</script>
@endif
<!-- Main section-->
	<section class="section-container">
		<!-- Page content-->
		<div class="content-wrapper">
			<div class="content-heading">
				<div>
					{!! html_escape($tittle) !!} <i class="fa fa-shopping-cart"></i> <small>Digite la compra del almacén, los datos del cliente y el medio de pago</small>
				</div>
			</div>
			<!-- START card-->
			<div class="card border-{!! html_escape($cardColor) !!}">
				<!-- START card-header-->
				<div class="card-header bg-{!! html_escape($cardColor) !!} text-white">
					<strong>
						Información del Artículo <i class="fa fa-box-open"></i>
					</strong>
				</div>
				<!-- END card-header-->
				@php if(isset($_GET['estado']) == 'null'){; @endphp
					{!! csp_script('var estado="ERROR"') !!}
				@php } @endphp
				<form action="{!! base_url('guardar_venta') !!}" method="post">
				<!-- START card-body-->
				<div class="card-body" id="comprasAlmacenVentas">
					<div class="form-inline mb-2">
						<label for="compra_compra" class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold">Compra Nº</label>
						<div class="col-lg-4 col-md-4 col-sm-4">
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
@includeWhen(! empty($recibido), 'compras.recibido')
@include('compras.leer_qr')
									{!! form_input($IVA_Compra = array(
											'type' => 'hidden',
											'id'   => 'iva_compra',
											'name' => 'IVA_Compra'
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

						<label for="estado_compra" class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold"> Estado </label>
						<div class="col-lg-4 col-md-4 col-sm-4">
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
											'class'    => 'form-control',
											'readonly' => 'ok'
										)) !!}
							</div>
						</div>
					</div>

					<div class="form-inline mb-2">
						<label for="fecha" class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold"> Fecha Compra </label>
						<div class="col-lg-4 col-md-4 col-sm-4">
							<div class="input-group mb-2">
								<div class="input-group-prepend">
									<div class="input-group-text">
										<i class="fa fa-calendar-check"></i>
									</div>
								</div>
									{!! form_input($Fecha_Compra = array(
											'type'     => 'date',
											'id'       => 'fecha',
											'name'     => 'Fecha_Compra',
											'class'    => 'form-control',
											'readonly' => 'ok'
										)) !!}
							</div>
						</div>

						<label for="avaluador" class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold"> Avaluador </label>
						<div class="col-lg-4 col-md-4 col-sm-4">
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
											'readonly' => 'ok'
										)) !!}
							</div>
						</div>
					</div>

					<div class="row justify-content-center align-items-center mb-4">
						<div class="col-lg-10 col-md-10 col-sm-10">
							<table class=" table table-sm table-hover">
								<thead class="text-center">
									<tr>
										<th> Artículo <i class="fa fa-sort-numeric-down"></i> </th>
										<th> Grupo <i class="fa fa-object-ungroup"></i> </th>
										<th> Subgrupo <i class="fa fa-object-group"></i> </th>
										<th width="35%"> Detalle <i class="fa fa-info-circle"></i> </th>
										<th> Peso Estimado<i class="fa fa-weight"></i> </th>
										<th> Peso real<i class="fa fa-weight"></i> </th>
										<th> Valor <i class="fa fa-money-bill-alt"></i> </th>
									</tr>
								</thead>
								<tbody class='text-center' id="bodyDetallesCompra">
								</tbody>
							</table>
						</div>
					</div>

					<div class="form-inline mb-2">
						<label for="valor" class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold"> Valor Compra </label>
						<div class="col-lg-4 col-md-4 col-sm-4">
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

						<label for="venta" class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold"> Valor Venta </label>
						<div class="col-lg-4 col-md-4 col-sm-4">
							<div class="input-group mb-2">
								<div class="input-group-prepend">
									<div class="input-group-text">
										<i class="fa fa-shopping-cart"></i>
									</div>
								</div>
								{!! form_input($Venta_Compra = array(
										'type'     => 'text',
										'id'       => 'venta',
										'name'     => 'Venta_Compra',
										'class'    => 'form-control',
										'readonly' => 'ok'
									)) !!}
							</div>
						</div>
						@if ($sesion->get('admin') == 't')
								<label for="valorMinVentaAdmin" class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold"> Valor Mínimo Venta Admin</label>
								<div class="col-lg-4 col-md-4 col-sm-4">
									<div class="input-group mb-2">
										<div class="input-group-prepend">
											<div class="input-group-text">
												<i class="fa fa-shopping-cart"></i>
											</div>
										</div>
											<input type="text" name="valorMinimo" id="valorMinVentaAdmin" class="form-control" disabled>
									</div>
								</div>
						@endif
					</div>
				</div>
				<!-- END card-body-->

					<!-- START card-form-->
					<div class="card-body">
						<div class="row justify-content-center align-items-center">
							<div class="col-lg-10 col-md-10 col-sm-10">
								<div class="card border-warning">
									<div class="card-header text-white bg-warning">
										<strong>
											Información de la Factura <i class="fa fa-money-check-alt"></i>
										</strong>
										<strong class="float-right">
											@if ($tipo_compra==2 && $sesion->get('factura')=='t')
												Nº de Factura: 
												<em class="fa fa-sort-numeric-down"></em>
												<span class="font-italic"> {!! html_escape($numero_factura) !!} </span>
											@else
												Nº de Salida de Almacén: 
												<em class="fa fa-sort-numeric-down"></em> 
												<span class="font-italic"> {!! html_escape($numero_venta) !!} </span>
											@endif
										</strong>
									</div>
									<div class="card-body bg-secondary text-dark" id="informacionCliente">
										<div class="form-inline mb-2">
											<label for="cedula" class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold">Documento de Identidad</label>
											<div class="col-sm-4 col-md-4 col-lg-4">
												<div class="input-group mb-1">
													<div class="input-group-prepend">
														<div class="input-group-text">
															<i class="fa fa-id-card"></i>
														</div>
													</div>
													<input type="hidden" name="valorOculto" id="valorOcultoMinimo">
													{!! form_input($Cedula_Cliente = array(
															'type'        => 'text',
															'id'          => 'cedula',
															'name'        => 'Cedula_Cliente',
															'class'       => 'form-control',
															'placeholder' => 'Ingrese por favor la cédula',
															'required'    => 'ok'
														)) !!}
													{!! form_input($idCliente = array(
															'type' => 'hidden',
															'id'   => 'idCliente',
															'name' => 'idCliente'
														)) !!}
												</div>
											</div>

											<label for="telefono" class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold">Teléfono</label>
											<div class="col-sm-4 col-md-4 col-lg-4">
												<div class="input-group mb-1">
													<div class="input-group-prepend">
														<div class="input-group-text">
															<i class="fa fa-phone-square"></i>
														</div>
													</div>
													{!! form_input($Telefono_Cliente = array(
															'type'        => 'number',
															'id'          => 'telefono',
															'name'        => 'Telefono_Cliente',
															'class'       => 'form-control',
															'placeholder' => 'Ingrese por favor el teléfono',
															'required'    => 'ok'
														)) !!}	
												</div>
											</div>
										</div>

										<div class="form-inline mb-2">
											<label for="nombres" class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold">Nombres</label>
											<div class="col-sm-4 col-md-4 col-lg-4">
												<div class="input-group mb-2">
													<div class="input-group-prepend">
														<div class="input-group-text">
															<i class="fa fa-font"></i>
														</div>
													</div>
														{!! form_input($Nombres_Cliente = array(
																'type'        => 'text',
																'id'          => 'nombres',
																'name'        => 'Nombres_Cliente',
																'class'       => 'form-control',
																'placeholder' => 'Ingrese por favor los nombres',
																'required'    => 'ok'
															)) !!}
												</div>
											</div>

											<label for="apellidos" class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold">Apellidos</label>
											<div class="col-sm-4 col-md-4 col-lg-4">
												<div class="input-group mb-2">
													<div class="input-group-prepend">
														<div class="input-group-text">
															<i class="fa fa-bold"></i>
														</div>
													</div>
													{!! form_input($Apellidos_Cliente = array(
															'type'        => 'text',
															'id'          => 'apellidos',
															'name'        => 'Apellidos_Cliente',
															'class'       => 'form-control',
															'placeholder' => 'Ingrese por favor los apellidos'
														)) !!}
												</div>
											</div>
										</div>

										<div class="form-inline mb-2">
											<label for="direccion" class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold">Dirección</label>
											<div class="col-sm-4 col-md-4 col-lg-4">
												<div class="input-group mb-1">
													<div class="input-group-prepend">
														<div class="input-group-text">
															<i class="fa fa-address-book"></i>
														</div>
													</div>
													{!! form_input($Direccion_Cliente = array(
															'type'        => 'text',
															'id'          => 'direccion',
															'name'        => 'Direccion_Cliente',
															'class'       => 'form-control',
															'placeholder' => 'Ingrese por favor la dirección',
															'required'    => 'ok'
														)) !!}
												</div>
											</div>

											<label for="email" class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold">Email</label>
											<div class="col-sm-4 col-md-4 col-lg-4">
												<div class="input-group mb-1">
													<div class="input-group-prepend">
														<div class="input-group-text">
															<i class="fa fa-envelope"></i>
														</div>
													</div>
													{!! form_input($Email_Cliente = array(
															'type'        => 'email',
															'id'          => 'email',
															'name'        => 'Email_Cliente',
															'class'       => 'form-control',
															'placeholder' => 'Ingrese por favor el email',
															'required'    => 'ok'
														)) !!}
												</div>
											</div>
										</div>

										<div class="form-inline mb-2">
											<label for="idEstado" class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold">Departamento</label>
											<div class="col-sm-4 col-md-4 col-lg-4">
												<div class="input-group mb-1">
													<div class="input-group-prepend">
														<div class="input-group-text">
															<i class="fa fa-map-marker"></i>
														</div>
													</div>
													@php $select_estado  = array(
														'id'    => 'idEstado', 
														'name'  => 'Departamento_Cliente', 
														'class' => 'form-control'
													);
													echo form_dropdown('Departamento_Cliente', $estados,'0', $select_estado); @endphp
												</div>
											</div>

											<label for="idCiudad" class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold">Municipio</label>
											<div class="col-sm-4 col-md-4 col-lg-4">
												<div class="input-group mb-1">
													<div class="input-group-prepend">
														<div class="input-group-text">
															<i class="fa fa-globe"></i>
														</div>
													</div>
													@php $select_ciudad  = array(
														'id'    => 'idCiudad', 
														'name'  => 'Municipio_Cliente', 
														'class' => 'form-control'
													); 
													echo form_dropdown('Municipio_Cliente', $ciudades,'0', $select_ciudad); @endphp
												</div>
											</div>
										</div>

											<!-- OPCIÓN DE MULTI PAGOS -->
										<div class="form-inline mb-2">
											<label for="tipo_pago" class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold">Medio(s) de pago(s)</label>
											<div class="col-sm-4 col-md-4 col-lg-4">
												<div class="input-group mb-1">
													<div class="input-group-prepend">
														<div class="input-group-text">
															<i class="fas fa-coins"></i>
														</div>
													</div>
													@php // Configuración del select
													$select_tipo_pago = array(
														'id'    => 'tipo_pago',
														'name'  => 'tipo_pago',
														'class' => 'form-control',
														'readonly' => 'readonly'
													);

													echo form_dropdown('tipo_pago', $tiposPago, '', $select_tipo_pago); @endphp
													<button type="button" id="btnTiposPago" class="btn btn-info btn-sm dl-oculto-inicial" title="Ver los medios de pago registrados" aria-label="Ver los medios de pago registrados">
														<i class="fa fa-eye" aria-hidden="true"></i>
													</button>
													<input type="hidden" id="jsonMediosPago" name="jsonMediosPago">
												</div>
											</div>
											<!-- FIN OPCIÓN DE MULTI PAGOS -->
											<label for="fechaVenta" class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold"> Fecha Venta </label>
											<div class="col-sm-4 col-md-4 col-lg-4">
												<div class="input-group mb-1">
													<div class="input-group-prepend">
														<div class="input-group-text">
															<i class="fa fa-calendar"></i>
														</div>
													</div>
													{!! form_input($fechaVenta = array(
															'type'     => 'date',
															'id'       => 'fechaVenta',
															'name'     => 'fechaVenta',
															'class'    => 'form-control',
															'min'      => $sesion->get('fechaMin'),
															'value'    => $sesion->get('fechaUsuario'),
															'max'      => $sesion->get('fechaMax'),
															'required' => 'true'
														)) !!}
												</div>
											</div>											
										</div>

										<div class="form-inline mb-2">
											<label for="valor_venta" class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold"> Valor </label>
											<div class="col-sm-8 col-md-8 col-lg-8">
												<div class="input-group mb-2">
													<div class="input-group-prepend">
														<span class="input-group-text">
															<i class="fa fa-money-bill-alt"></i>
														</span>
													</div>
													{!! form_input($Valor_Venta = array(
															'type'     => 'text',
															'id'       => 'valor_venta',
															'name'     => 'Valor_Venta',
															'data-dl-keyup'  => 'autoFormato(this)',
															'data-dl-change' => 'autoFormato(this)',
															'class'    => 'form-control'
														)) !!}
												</div>
											</div>
											@if ($tipo_compra==2)
												<button type="button" class="btn btn-info mb-2" id="btnAgregar"> 
													<em class="fa fa-hand-holding-usd"></em> Agregar 
												</button>
											@else
												<button type="button" class="btn btn-info mb-2" id="btnAgregarMayor"> 
													<em class="fa fa-hand-holding-usd"></em> Agregar 
												</button>
											@endif
										</div>

										@if ($tipo_compra==2)
											<div class="row justify-content-center align-items-center mb-4">
												<div class="col-lg-10 col-md-10 col-sm-10">
													<table class=" table table-sm">
														<thead class="text-center">
															<tr>
																<th> 
																	Venta <i class="fa fa-sort-numeric-down"></i>
																</th>
																<th> 
																	Compra <i class="fa fa-box"></i>
																</th>
																<th> 
																	Costo <i class="fa fa-money-bill-alt"></i>
																</th>
																<th> 
																	IVA <i class="fa fa-percent"></i>
																</th>
																<th> 
																	Utilidad <i class="fa fa-dollar-sign"></i>
																</th>
																<th> 
																	Total <i class="fa fa-money-bill-wave"></i>
																</th>
															</tr>
														</thead>
														<tbody class='text-center' id="detallesVentas">
														</tbody>
													</table>
												</div>
											</div>

											<div class="form-inline mb-2">
												<label for="total_utilidad" class="col-sm-1 col-md-1 col-xl-1 col-form-label font-weight-bold"> Utilidad </label>
												<div class="col-sm-3 col-md-3 col-lg-3">
													<div class="input-group mb-2">
														<div class="input-group-prepend">
															<span class="input-group-text">
																<i class="fa fa-dollar-sign"></i>
															</span>
														</div>
														{!! form_input($Utilidad_Venta = array(
																'type'     => 'text',
																'id'       => 'total_utilidad',
																'name'     => 'Utilidad_Venta',
																'class'    => 'form-control',
																'required' => 'ok',
																'readonly' => 'readonly'
															)) !!}
													</div>
												</div>

												<label for="total_iva" class="col-sm-1 col-md-1 col-xl-1 col-form-label font-weight-bold"> IVA </label>
												<div class="col-sm-3 col-md-3 col-lg-3">
													<div class="input-group mb-2">
														<div class="input-group-prepend">
															<span class="input-group-text">
																<i class="fa fa-percent"></i>
															</span>
														</div>
														{!! form_input($IVA_Venta = array(
																'type'     => 'text',
																'id'       => 'total_iva',
																'name'     => 'IVA_Venta',
																'class'    => 'form-control',
																'required' => 'ok',
																'readonly' => 'readonly'
															)) !!}
													</div>
												</div>

												<label for="Total" class="col-sm-1 col-md-1 col-xl-1 col-form-label font-weight-bold"> Total </label>
												<div class="col-sm-3 col-md-3 col-lg-3">
													<div class="input-group mb-2">
														<div class="input-group-prepend">
															<span class="input-group-text">
																<i class="fa fa-money-bill-alt"></i>
															</span>
														</div>
														{!! form_input($Total_Venta = array(
																'type'     => 'text',
																'id'       => 'Total',
																'name'     => 'Total_Venta',
																'class'    => 'form-control',
																'required' => 'ok',
																'readonly' => 'readonly'
															)) !!}
														{!! form_input($ruta = array(
																'type'     => 'hidden',
																'id'       => 'ruta',
																'name'     => 'ruta',
																'class'    => 'form-control',
																'value'    => 'venta_compras_almacen',
															)) !!}
													</div>
												</div>
											</div>
										@else
											<div class="row justify-content-center align-items-center mb-4">
												<div class="col-lg-10 col-md-10 col-sm-10">
													<table class=" table table-sm">
														<thead class="text-center">
															<tr>
																<th> 
																	Venta <i class="fa fa-sort-numeric-down"></i>
																</th>
																<th> 
																	Compra <i class="fa fa-box"></i>
																</th>
																<th> 
																	Costo <i class="fa fa-money-bill-alt"></i>
																</th>
																<th> 
																	Utilidad <i class="fa fa-dollar-sign"></i>
																</th>
																<th> 
																	Total <i class="fa fa-money-bill-wave"></i>
																</th>
															</tr>
														</thead>
														<tbody class='text-center' id="detallesVentasMayores">
														</tbody>
													</table>
												</div>
											</div>

											<div class="form-inline mb-2">
												<label for="total_utilidad" class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold"> Utilidad </label>
												<div class="col-sm-3 col-md-3 col-lg-3">
													<div class="input-group mb-2">
														<div class="input-group-prepend">
															<span class="input-group-text">
																<i class="fa fa-dollar-sign"></i>
															</span>
														</div>
															{!! form_input($Utilidad_Venta = array(
																	'type'     => 'text',
																	'id'       => 'total_utilidad',
																	'name'     => 'Utilidad_Venta',
																	'class'    => 'form-control',
																	'required' => 'ok',
																	'readonly' => 'readonly'
																)) !!}
													</div>
												</div>

												<label for="Total" class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold"> Total </label>
												<div class="col-sm-3 col-md-3 col-lg-3">
													<div class="input-group mb-2">
														<div class="input-group-prepend">
															<span class="input-group-text">
																<i class="fa fa-money-bill-alt"></i>
															</span>
														</div>
															{!! form_input($Total_Venta = array(
																	'type'     => 'text',
																	'id'       => 'Total',
																	'name'     => 'Total_Venta',
																	'class'    => 'form-control',
																	'required' => 'ok',
																	'readonly' => 'readonly'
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
										@endif
									</div>
								</div>
							</div>
						</div>
						<!--- END CARD ---->
					</div>
					<!-- END card-body-->
					<!--- START card-footer ---->
					<div class="card-footer bg-{!! html_escape($cardColor) !!}">
						<div class="dl-acciones">
							<button type="submit" class="btn btn-success btn-lg"> 
								<em class="fa fa-hand-holding-usd"></em> Terminar 
							</button>
						@if ($tipo_compra==2)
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
					<!-- END card-footer-->
				</form>
			</div>
			<!--- END CARD ---->
		</div>
	</section>
<!-- END Main section-->

<!-- MODAL PARA OPCIÓN MULTI PAGOS -->
<!-- Botón para abrir el modal -->
<button type="button" class="btn btn-primary" data-toggle="modal" data-target="#modalMultiPago">
	Abrir pago múltiple
</button>

<div class="modal fade" id="modalMultiPago" tabindex="-1" role="dialog" aria-labelledby="modalMultiPagoLabel" aria-hidden="true">
	<div class="modal-dialog modal-dialog-centered" role="document">
		<div class="modal-content">
			<div class="modal-header">
				<h5 class="modal-title" id="modalMultiPagoLabel">Pago múltiple</h5>
				<button type="button" class="close" data-dismiss="modal" aria-label="Cerrar">
					<span aria-hidden="true">&times;</span>
				</button>
			</div>
			<div class="modal-body">
				<!-- Aquí puedes agregar opciones para seleccionar múltiples métodos de pago -->
				<p>Seleccione los métodos de pago a utilizar:</p>
				<select class="form-control">
					<option value="efectivo">Efectivo</option>
					<option value="tarjeta">Tarjeta de Crédito/Débito</option>
					<option value="transferencia">Transferencia Bancaria</option>
				</select>
			</div>
			<div class="modal-footer">
				<button type="button" class="btn btn-secondary" data-dismiss="modal">Cancelar</button>
				<button type="button" class="btn btn-success">Confirmar Pago</button>
			</div>
		</div>
	</div>
</div>


@endsection

@section('scripts')
@include('compras.script')
@endsection
