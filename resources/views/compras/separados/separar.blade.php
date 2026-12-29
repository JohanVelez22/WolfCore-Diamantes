{{-- C_SepararCompras (referencia): compras/separados/V_Separar_Compras_Almacen dentro del marco de CodeIgniter --}}
@php $sesion = app(\App\Support\CodeIgniter\SesionCi::class); $consulta = request()->query->all(); @endphp
@extends('layouts.ci')

@section('contenido')
<!-- Main section-->
	<section class="section-container">
		<!-- Page content-->
		<div class="content-wrapper">
			<div class="content-heading">
				<div>
					{!! html_escape($tittle) !!} <i class="fa fa-hand-holding-usd"></i> <small>El cliente aparta el artículo con un abono inicial</small>
				</div>
			</div>
			<!-- START card-->
			<div class="card border-{!! html_escape($cardColor) !!} mb-3">
				<!-- START card-header-->
				<div class="card-header text-white bg-{!! html_escape($cardColor) !!}">
					<strong>
						Información del Artículo <i class="fa fa-box-open"></i>
					</strong>
				</div>
				<!-- END card-header-->
				<!-- START card-body-->
				<div class="card-body" id="comprasAlmacenVentas">
					<div class="form-inline mb-2">
						<label for="compra_compra" class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold">Compra Nº</label>
						<div class="col-sm-4 col-md-4 col-lg-4">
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
									{!! form_input($Tipo_Compra = array(
											'type'     => 'hidden',
											'id'       => 'tipo_compra',
											'name'     => 'Tipo_Compra',
											'value'    => $tipoCompra,
										)) !!}
									{!! form_input($ID_Compra = array(
											'type'     => 'hidden',
											'id'       => 'compra_id'
										)) !!}
							</div>
						</div>

						<label for="estado_compra" class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold"> Estado </label>
						<div class="col-sm-4 col-md-4 col-lg-4">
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
											'readonly' => 'ok'
										)) !!}
							</div>
						</div>
					</div>

					<div class="form-inline mb-2">
						<label for="fecha" class="col-sm-2 col-md-2 col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold"> Fecha Compra </label>
						<div class="col-sm-4 col-md-4 col-lg-4">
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

						<label for="avaluador" class="col-sm-2 col-md-2 col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold"> Avaluador </label>
						<div class="col-sm-4 col-md-4 col-lg-4">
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
					</div>

					<div class="row justify-content-center align-items-center mb-4">
						<div class="col-lg-10 col-md-10 col-sm-10">
							<table class="table table-sm table-hover">
								<thead class="text-center">
									<tr>
										<th> Artículo <i class="fa fa-sort-numeric-down"></i> </th>
										<th> Grupo <i class="fa fa-object-ungroup"></i> </th>
										<th> Subgrupo <i class="fa fa-object-group"></i> </th>
										<th width="35%"> Detalle <i class="fa fa-info-circle"></i> </th>
										<th> Peso Estimado <i class="fa fa-weight"></i> </th>
										<th> Peso <i class="fa fa-weight"></i> </th>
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
						<div class="col-sm-4 col-md-4 col-lg-4">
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
						<div class="col-sm-4 col-md-4 col-lg-4">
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
					</div>
				</div>
				<!-- END card-body-->
				<form action="{!! base_url('guardar_separado') !!}" method="post">
					<!-- START card-form-->
					<div class="card-body">
						<div class="row justify-content-center align-items-center">
							<div class="col-lg-10 col-md-10 col-sm-10">
								<div class="card border-warning">
									<div class="card-header text-white bg-warning">
										<strong>
											Información del Separado <i class="fa fa-hand-holding-usd"></i>
										</strong>
										<strong class="float-right">
											Nº de Separado: 
											<em class="fa fa-sort-numeric-down"></em>
											<span class="font-italic"> {!! html_escape($numeroSeparado) !!} </span>
										</strong>
									</div>
									<div class="card-body bg-secondary text-dark" id="informacionCliente">
										<div class="form-inline mb-2">
											<label for="cedula" class="col-sm-2 col-md-2 col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold">Documento de Identidad</label>
											<div class="col-sm-4 col-md-4 col-lg-4">
												<div class="input-group mb-1">
													<div class="input-group-prepend">
														<div class="input-group-text">
															<i class="fa fa-id-card"></i>
														</div>
													</div>
													{!! form_input($Cedula_Cliente = array(
															'type'        => 'number',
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

											<label for="telefono" class="col-sm-2 col-md-2 col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold">Teléfono</label>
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
											<label for="nombres" class="col-sm-2 col-md-2 col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold">Nombres</label>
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

											<label for="apellidos" class="col-sm-2 col-md-2 col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold">Apellidos</label>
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
															'placeholder' => 'Ingrese por favor los apellidos',
															'required'    => 'ok'
														)) !!}
												</div>
											</div>
										</div>

										<div class="form-inline mb-2">
											<label for="direccion" class="col-sm-2 col-md-2 col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold">Dirección</label>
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

											<label for="email" class="col-sm-2 col-md-2 col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold">Email</label>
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
											<label for="idEstado" class="col-sm-2 col-md-2 col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold">Departamento</label>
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

											<label for="idCiudad" class="col-sm-2 col-md-2 col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold">Municipio</label>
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
									</div>
								</div>
							</div>
						</div>
						<!--- END CARD ---->
					</div>
					<!-- END card-body-->
					<!-- START card-body-->
					<div class="card-body" id="informacionSeparado">
						<div class="row justify-content-center align-items-center">
							<div class="col-lg-10 col-md-10 col-sm-10">
								<div class="form-inline mb-2">
									<label for="valorSeparado" class="col-sm-1 col-md-1 col-xl-1 col-form-label font-weight-bold text-center"> Valor Separado </label>
									<div class="col-sm-4 col-md-3 col-lg-3">
										<div class="input-group mb-2">
											<div class="input-group-prepend">
												<span class="input-group-text">
													<i class="fa fa-money-bill-alt"></i>
												</span>
											</div>
											{!! form_input($valorSeparado = array(
													'type'     => 'text',
													'id'       => 'valorSeparado',
													'name'     => 'valorSeparado',
													'data-dl-keyup'  => 'autoFormato(this)',
													'data-dl-change' => 'autoFormato(this)',
													'class'    => 'form-control',
													'required' => 'true'
												)) !!}
										</div>
									</div>

									<label for="fechaSeparado" class="col-sm-1 col-md-1 col-xl-1 col-form-label font-weight-bold text-center"> Fecha </label>
									<div class="col-sm-4 col-md-3 col-lg-3">
										<div class="input-group mb-1">
											<div class="input-group-prepend">
												<div class="input-group-text">
													<i class="fa fa-calendar-check"></i>
												</div>
											</div>
											{!! form_input($fechaSeparado = array(
													'type'     => 'date',
													'id'       => 'fechaSeparado',
													'name'     => 'fechaSeparado',
													'class'    => 'form-control',
													'value'    => $sesion->get('fechaUsuario'),
													'min'      => $sesion->get('fechaMin'),
													'max'      => $sesion->get('fechaMax'),
													'required' => 'true'
												)) !!}
										</div>
									</div>

									<label for="fechaLimite" class="col-sm-1 col-md-1 col-xl-1 col-form-label font-weight-bold text-center"> Retiro </label>
									<div class="col-sm-4 col-md-3 col-lg-3">
										<div class="input-group mb-1">
											<div class="input-group-prepend">
												<div class="input-group-text">
													<i class="fa fa-calendar-times"></i>
												</div>
											</div>
											@php //Días tope del separado (Centro de Configuración > Operaciones; 0 = sin tope, como antes):
												//con tope se propone y se limita la fecha de retiro a la fecha de trabajo + N días
												
												$diasTopeSeparado = app(\App\Support\Configuracion::class)->entero('separado_dias_tope', 0);
												$fechaLimite = array(
													'type'     => 'date',
													'id'       => 'fechaLimite',
													'name'     => 'fechaLimite',
													'class'    => 'form-control',
													'min'      => $sesion->get('fechaUsuario'),
													'value'    => $sesion->get('fechaUsuario'),
													'required' => 'true'
												);
												if ($diasTopeSeparado > 0) {
													$fechaLimite['max']   = date('Y-m-d', strtotime($sesion->get('fechaUsuario').' +'.$diasTopeSeparado.' day'));
													$fechaLimite['value'] = $fechaLimite['max'];
													$fechaLimite['title'] = 'Máximo '.$diasTopeSeparado.' días después de la fecha del separado';
													$fechaLimite['data-dias-tope'] = $diasTopeSeparado;
												}
												echo form_input($fechaLimite); @endphp
										</div>
									</div>
								</div>

								<div class="form-inline mb-2">
									<label class="col-sm-2 col-md-2 col-lg-2 col-form-label font-weight-bold text-right"> Observaciones </label>
									<div class="col-sm-10 col-md-10 col-lg-10">
										<div class="input-group">
											<span class="input-group-append input-group-addon">
												<span class="input-group-text">
													<i class="fa fa-info-circle"></i>
												</span>
											</span>
											<textarea class="form-control note-editor" rows="2" minlength="10" maxlength="100" name="observacionSeparado" aria-label="Observaciones del separado"></textarea>
										</div>
									</div>
								</div>

								<div class="form-inline mb-2">
									<label for="Total" class="col-sm-2 col-md-2 col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold"> Valor Abono </label>
									<div class="col-sm-4 col-md-4 col-lg-4">
										<div class="input-group mb-2">
											<div class="input-group-prepend">
												<span class="input-group-text">
													<i class="fa fa-dollar-sign"></i>
												</span>
											</div>
											{!! form_input($valorAbono = array(
													'type'     => 'text',
													'id'       => 'Total',
													'name'     => 'valorAbono',
													'data-dl-keyup'  => 'autoFormato(this)',
													'data-dl-change' => 'autoFormato(this)',
													'class'    => 'form-control',
													'required' => 'ok'
												)) !!}
										</div>
									</div>

									<label for="totalSaldo" class="col-sm-2 col-md-2 col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold"> Saldo </label>
									<div class="col-sm-4 col-md-4 col-lg-4">
										<div class="input-group mb-2">
											<div class="input-group-prepend">
												<span class="input-group-text">
													<i class="fa fa-money-bill-wave"></i>
												</span>
											</div>
											{!! form_input($totalSaldo = array(
													'type'     => 'text',
													'id'       => 'totalSaldo',
													'name'     => 'totalSaldo',
													'class'    => 'form-control',
													'readonly' => 'ok'
												)) !!}
											{!! form_input($ruta = array(
													'type'  => 'hidden',
													'id'    => 'ruta',
													'name'  => 'ruta',
													'class' => 'form-control',
													'value' => 'separar_compras_almacen',
												)) !!}
											{!! form_input($numeroSeparado = array(
													'type'  => 'hidden',
													'id'    => 'numeroSeparado',
													'name'  => 'numeroSeparado',
													'value' => $numeroSeparado
												)) !!}
											{!! form_input($compraSeparado = array(
													'type' => 'hidden',
													'id'   => 'compraSeparado',
													'name' => 'compraSeparado'
												)) !!}
										</div>
									</div>
								</div>
							</div>
						</div>
					</div>
					<!-- END card-body-->
					<!-- START card-footer-->
					@include('compras.medio_pago')
					<div class="card-footer bg-{!! html_escape($cardColor) !!}">
						<div class="dl-acciones">
							<button type="submit" class="btn btn-success btn-lg"> 
								<em class="fa fa-hand-holding-usd"></em> Cerrar Separado 
							</button>
						@if ($tipoCompra==2)
							<button type="button" class="btn btn-info btn-lg" data-dl-click="calculadora();"> 
								<em class="fas fa-calculator"></em> Calculadora 
							</button>
						@else
							<button type="button" class="btn btn-info btn-lg" data-dl-click="calculadora();"> 
								<em class="fas fa-calculator"></em> Calculadora 
							</button>
						@endif
							<button type="reset" class="btn btn-secondary btn-lg"> 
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
	@php if(($consulta['idTipo'] ?? null)!=''){; @endphp
		<script nonce="{!! csp_nonce() !!}">
			var tipoCompra = document.getElementById('tipo_compra').value;
			var myWindow = window.open(base_url("comprobantePOS?idTipo={!! rawurlencode((string) ($consulta['idTipo'] ?? null)) !!}&tipo=Abono&tico="+tipoCompra),'Comprobante','directories=no, location=no, menubar=no, status=no, toolbar=no, width=320, height=600');
		</script>3w
		@php } @endphp
	@php if(($consulta['retiro'] ?? null)!=''){; @endphp
		<script nonce="{!! csp_nonce() !!}">
			var tipoCompra = document.getElementById('tipo_compra').value;
			var myWindow = window.open(base_url("comprobantePOS?idTipo={!! rawurlencode((string) ($consulta['retiro'] ?? null)) !!}&tipo=Retiro&tico="+tipoCompra),'Comprobante','directories=no, location=no, menubar=no, status=no, toolbar=no, width=320, height=600');
		</script>
		@php } @endphp
	@php if(($consulta['factura'] ?? null)!=''){; @endphp
		<script nonce="{!! csp_nonce() !!}">
			var tipoCompra = document.getElementById('tipo_compra').value;
			var myWindow = window.open(base_url("facturaPOS?idFactura={!! rawurlencode((string) ($consulta['retiro'] ?? null)) !!}&tipo=VENTA&tico="+tipoCompra),'Factura','directories=no, location=no, menubar=no, status=no, toolbar=no, width=320, height=600');
		</script>
		@php } @endphp
@endsection

@section('scripts')
@include('compras.script')
@endsection
