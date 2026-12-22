{{-- C_ConsultaCompras (referencia): compras/consultas/V_Consulta_Compras_Almacen dentro del marco de CodeIgniter --}}
@php $sesion = app(\App\Support\CodeIgniter\SesionCi::class); $consulta = request()->query->all(); @endphp
@extends('layouts.ci')

@section('contenido')
<!-- Main section-->
	<section class="section-container">
		<!-- Page content-->
		<div class="content-wrapper">
			<div class="content-heading">
				<div>
					{!! html_escape($tittle) !!} <i class="fa fa-search-plus"></i> <small>Artículo del almacén con sus separados, abonos y ventas (F8)</small>
				</div>
			</div>
			<!-- START card-->
			<div class="card border-{!! html_escape($cardColor) !!}">
				<!-- START card-header-->
				<div class="card-header bg-{!! html_escape($cardColor) !!} text-white">
					<strong>
						Información del Artículo <i class="far fa-newspaper"></i>
					</strong>
				</div>
				<!-- END card-header-->
				<!-- START card-body-->
				<div class="card-body" id="comprasAlmacenConsultas">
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
					@if ($tipo_compra==2 || $tipo_compra==5)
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
										<input type="hidden" id="compraCompraQr" value="{!! isset($consulta['numero']) ? html_escape($consulta['numero']) : '' !!}">
								</div>
							</div>

							<label class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold">Contrato Nº</label>
							<div class="col-lg-4 col-md-4 col-sm-4">
								<div class="input-group mb-2">
									<div class="input-group-prepend">
										<div class="input-group-text">
											<i class="fa fa-sort-numeric-up"></i>
										</div>
									</div>
									<div class="bg-light text-dark col-10 border rounded">
										@if ($tipo_compra ==2)
											<a href="" id="contrato"></a>
										@else
											<a href="" id="contratoMayor"></a>
										@endif
									</div>		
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
							<span class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold text-center" id="lblImagenesCompra">Imágenes</span>
							<div class="col-lg-4 col-md-4 col-sm-4" role="group" aria-labelledby="lblImagenesCompra">
								<button type="button" class="btn btn-primary mr-1" id="btnImagenes" aria-label="Ver imágenes de la compra" title="Ver imágenes de la compra">
									<i class="fas fa-images"></i>
								</button>
								<button type="button" class="btn btn-secondary" data-dl-click="imprimirEtiqueta()" title="Imprimir etiqueta" aria-label="Imprimir etiqueta">
								<i class="fa fa-qrcode"></i>
								</button>
							</div>
						</div>
					@else
						<div class="form-inline mb-2">
							<label for="compra_compra" class="col-sm-1 col-md-1 col-xl-1 col-form-label font-weight-bold">Compra Nº</label>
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
												'required' => 'ok'
											)) !!}
								</div>
							</div>

							<label for="estado_compra" class="col-sm-1 col-md-1 col-xl-1 col-form-label font-weight-bold"> Estado </label>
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
							<span class="col-sm-1 col-md-1 col-xl-1 col-form-label font-weight-bold text-center" id="lblImagenesCompra">Imágenes</span>
							<div class="col-lg-1 col-md-1 col-sm-1" role="group" aria-labelledby="lblImagenesCompra">
								<button type="button" class="btn btn-primary mr-1" id="btnImagenes" aria-label="Ver imágenes de la compra" title="Ver imágenes de la compra">
									<i class="fas fa-images"></i>
								</button>
							</div>
						</div>
					@endif
					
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
							<label for="ventaValMinimoAdmin" class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold"> Valor Mínimo Venta Admin</label>
							<div class="col-lg-4 col-md-4 col-sm-4">
								<div class="input-group mb-2">
									<div class="input-group-prepend">
										<div class="input-group-text">
											<i class="fa fa-shopping-cart"></i>
										</div>
									</div>
									<input type="text" name="valorMinimo" id="ventaValMinimoAdmin" class="form-control"  disabled>
								</div>
							</div>
						@endif
					</div>
				</div>
				<!-- END end-body-->
				<!-- START card-body-->
				<div class="card-body">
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
							<li class="nav-item" role="presentation">
								<a class="nav-link bg-success" href="#ventas" aria-controls="ventas" role="tab" data-toggle="tab" aria-selected="false">
									Información de Ventas <em class="fa fa-shopping-cart"></em>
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
							<div class="tab-pane" id="ventas" role="tabpanel">
								<div class="table-responsive dl-desplazable-200">
									<table class="table table-sm table-hover table-striped">
										<thead class="text-center">
											<tr>
												<th>
													N° <i class="fa fa-sort-numeric-down"></i>
												</th>
												<th>
													Fecha <i class="fa fa-calendar-plus"></i>
												</th>
												<th>
													Utilidad <i class="fa fa-dollar-sign"></i>
												</th>
												<th>
													Total <i class="fa fa-money-bill-alt"></i>
												</th>
												<th>
													Observaciones <i class="fa fa-info-circle"></i>
												</th>
												<th>
													Estado <i class="fa fa-list-ul"></i>
												</th>
											</tr>
										</thead>
										<tbody class='text-center' id="datosVentas">
										</tbody>
									</table>
								</div>
							</div>
						</div>
					</div>
				</div>
				<!-- START card-body-->
				<!-- START card-footer-->
				<div class="card-footer bg-{!! html_escape($cardColor) !!}">
					<div class="dl-acciones">
						<button type="button" class="btn btn-warning btn-lg" id="btnSeparar" disabled> 
							<em class="fa fa-money-bill-alt"></em> Separar 
						</button>
						<button type="button" class="btn btn-info btn-lg" id="btnAbonar" disabled>
							<em class="fa fa-hand-holding-usd" aria-hidden="true"></em> Abonar
						</button>
						<button type="button" class="btn btn-success btn-lg" id="btnVender" disabled> 
							<em class="fa fa-shopping-cart"></em> Vender 
						</button>
						<button type="button" class="btn btn-secondary btn-lg" id="btnCancelar" disabled> 
							<em class="fa fa-times-circle"></em> Cancelar 
						</button>
					</div>
				</div>
				{!! form_open('separar_compras', 'id="separarCompra"') !!}
					{!! form_input($tipoCompra = array(
							'type'  => 'hidden',
							'id'    => 'tipoCompraSeparado',
							'name'  => 'tipoCompra',
						)) !!}
					{!! form_input($numeroCompra = array(
							'type' => 'hidden',
							'id'   => 'numeroCompraSeparado',
							'name' => 'numeroCompra'
						)) !!}
				{!! form_close() !!}
				{!! form_open('abonar_compras', 'id="abonarCompra"') !!}
					{!! form_input($tipoCompra = array(
							'type'  => 'hidden',
							'id'    => 'tipoCompraAbono',
							'name'  => 'tipoCompra',
						)) !!}
					{!! form_input($numeroCompra = array(
							'type' => 'hidden',
							'id'   => 'numeroCompraAbono',
							'name' => 'numeroCompra'
						)) !!}
				{!! form_close() !!}
				{!! form_open('vender_compras', 'id="venderCompra"') !!}
					{!! form_input($tipoCompra = array(
							'type'  => 'hidden',
							'id'    => 'tipoCompraVenta',
							'name'  => 'tipoCompra',
						)) !!}
					{!! form_input($numeroCompra = array(
							'type' => 'hidden',
							'id'   => 'numeroCompraVenta',
							'name' => 'numeroCompra'
						)) !!}
				{!! form_close() !!}
				<!-- END card-footer-->
			</div>
			<!--- END CARD ---->
		</div>
	</section>
<!-- END Main section-->
@endsection

@section('scripts')
@include('compras.script')
@endsection
