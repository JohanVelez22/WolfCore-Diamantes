{{-- C_SepararCompras (referencia): compras/separados/V_Abono_Compras_Almacen dentro del marco de CodeIgniter --}}
@php $sesion = app(\App\Support\CodeIgniter\SesionCi::class); $consulta = request()->query->all(); @endphp
@extends('layouts.ci')

@section('contenido')
<!-- Main section-->
	<section class="section-container">
		<!-- Page content-->
		<div class="content-wrapper">
			<div class="content-heading">
				<div>
					Abono de Compras Almacén <i class="fa fa-hand-holding-usd"></i>
					<small>Registre un abono a un artículo separado</small>
				</div>
			</div>
			<!-- START card-->
			<div class="card border-{!! html_escape($cardColor) !!} mb-3">
				<!-- START card-header-->
				<div class="card-header text-white bg-{!! html_escape($cardColor) !!}">
					<strong>
						Información del Artículo <i class="fa fa-box-open"></i>
					</strong>
					<strong class="float-right">
						Nº de Abono: 
						<em class="fa fa-sort-numeric-down"></em>
						<span class="font-italic"> {!! html_escape($numeroAbono) !!} </span>
					</strong>
				</div>
				<!-- END card-header-->
				<!-- START card-body-->
				<div class="card-body" id="comprasAlmacenAbonos">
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
				<!--- START CARD-form---->
				<form action="{!! base_url('guardar_abono') !!}" method="post">
					<div class="row justify-content-center align-items-center">
						<div class="col-lg-10 col-md-10 col-sm-10">
							<div role="tabpanel">
								<!-- Nav tabs-->
								<ul class="nav nav-tabs" role="tablist">
									<li class="nav-item" role="presentation">
										<a class="nav-link bg-warning" href="#separados" aria-controls="separados" role="tab" data-toggle="tab" aria-selected="false">
											Información de Separados <em class="fa fa-upload"></em>
										</a>
									</li>
									<li class="nav-item" role="presentation">
										<a class="nav-link bg-info" href="#abonos" aria-controls="abonos" role="tab" data-toggle="tab" aria-selected="false">
											Información de Abonos <em class="fa fa-hand-holding-usd"></em>
										</a>
									</li>
								</ul>
								<!-- Tab panes-->
								<div class="tab-content">
									<div class="tab-pane active show" id="separados" role="tabpanel">
										<div class="table-responsive dl-desplazable-200">
											<table class="table table-sm table-hover table-striped">
												<thead class="text-center">
													<tr>
														<th> 
															ID <i class="fa fa-sort-numeric-down"></i>
														</th>
														<th> 
															N° <i class="fas fa-file-invoice-dollar"></i>
														</th>
														<th> 
															Fecha <i class="fa fa-calendar-plus"></i>
														</th>
														<th> 
															Valor <i class="fa fa-money-bill-alt"></i>
														</th>
														<th> 
															Utilidad <i class="fa fa-dollar-sign"></i>
														</th>
														<th> 
															Abonos <i class="fa fa-hand-holding-usd"></i>
														</th>
														<th> 
															Saldo <i class="fa fa-credit-card"></i>
														</th>
														<th> 
															Retiro <i class="fa fa-upload"></i>
														</th>
														<th> 
															Estado <i class="fa fa-list-ul"></i>
														</th>
													</tr>
												</thead>
												<tbody class='text-center' id="datosSeparados">
												</tbody>
											</table>
										</div>
									</div>
									<div class="tab-pane" id="abonos" role="tabpanel">
										<div class="table-responsive dl-desplazable-200">
											<table class="table table-sm table-hover table-striped">
												<thead class="text-center">
													<tr>
														<th> 
															ID <i class="fa fa-sort-numeric-down"></i>
														</th>
														<th> 
															N° <i class="fas fa-file-invoice-dollar"></i>
														</th>
														<th> 
															Fecha <i class="fa fa-calendar-plus"></i>
														</th>
														<th> 
															Valor <i class="fa fa-money-bill-alt"></i>
														</th>
														<th> 
															Saldo Saldo <i class="fa fa-credit-card"></i>
														</th>
														<th> 
															Estado <i class="fa fa-list-ul"></i>
														</th>
													</tr>
												</thead>
												<tbody class='text-center' id="datosAbonos">
												</tbody>
											</table>
										</div>
									</div>
								</div>
							</div>
						</div>
					</div>
					<!-- START card-body-->
					<div class="card-body" id="informacionAbono">
						<div class="row justify-content-center align-items-center">
							<div class="col-lg-10 col-md-10 col-sm-10">
								<div class="form-inline mb-2">
									<label for="Total" class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold text-center"> Valor </label>
									<div class="col-sm-4 col-md-4 col-lg-4">
										<div class="input-group mb-2">
											<div class="input-group-prepend">
												<span class="input-group-text">
													<i class="fa fa-money-bill-alt"></i>
												</span>
											</div>
											{!! form_input($valorAbono = array(
													'type'     => 'text',
													'id'       => 'Total',
													'name'     => 'valorAbono',
													'data-dl-keyup'  => 'autoFormato(this)',
													'data-dl-change' => 'autoFormato(this)',
													'class'    => 'form-control',
													'required' => 'true'
												)) !!}
										</div>
									</div>

									<label for="fechaAbono" class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold text-center"> Fecha </label>
									<div class="col-sm-4 col-md-4 col-lg-4">
										<div class="input-group mb-1">
											<div class="input-group-prepend">
												<div class="input-group-text">
													<i class="fa fa-calendar-check"></i>
												</div>
											</div>
											{!! form_input($fechaAbono = array(
													'type'     => 'date',
													'id'       => 'fechaAbono',
													'name'     => 'fechaAbono',
													'class'    => 'form-control',
													'value'    => $sesion->get('fechaUsuario'),
													'min'      => $sesion->get('fechaMin'),
													'max'      => $sesion->get('fechaMax'),
													'required' => 'true'
												)) !!}
										</div>
									</div>
								</div>

								<div class="form-inline mb-2">
									<label for="totalPagado" class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold"> Pagado </label>
									<div class="col-sm-4 col-md-4 col-lg-4">
										<div class="input-group mb-2">
											<div class="input-group-prepend">
												<span class="input-group-text">
													<i class="fa fa-dollar-sign"></i>
												</span>
											</div>
											{!! form_input($totalPagado = array(
													'type'     => 'text',
													'id'       => 'totalPagado',
													'name'     => 'totalPagado',
													'data-dl-keyup'  => 'autoFormato(this)',
													'data-dl-change' => 'autoFormato(this)',
													'class'    => 'form-control',
													'readonly' => 'ok'
												)) !!}
										</div>
									</div>

									<label for="totalSaldo" class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold"> Saldo </label>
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
													'value' => $ruta,
												)) !!}
											{!! form_input($numeroAbono = array(
													'type'  => 'hidden',
													'id'    => 'numeroAbono',
													'name'  => 'numeroAbono',
													'value' => $numeroAbono
												)) !!}
											{!! form_input($compraAbono = array(
													'type'  => 'hidden',
													'id'    => 'compraAbono',
													'name'  => 'compraAbono'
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
								<em class="fa fa-hand-holding-usd"></em> Abonar 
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
				<!--- END CARD-form---->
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
			var myWindow = window.open(base_url("facturaPOS?idFactura={!! rawurlencode((string) ($consulta['factura'] ?? null)) !!}&tipo=VENTA&tico="+tipoCompra),'Factura','directories=no, location=no, menubar=no, status=no, toolbar=no, width=320, height=600');
		</script>
		@php } @endphp
@endsection

@section('scripts')
@include('compras.script')
@endsection
