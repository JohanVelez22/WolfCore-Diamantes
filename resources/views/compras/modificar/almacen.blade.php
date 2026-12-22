{{-- C_ModificarCompras (referencia): compras/modificar/V_Modificar_Compras_Almacen dentro del marco de CodeIgniter --}}
@php $sesion = app(\App\Support\CodeIgniter\SesionCi::class); @endphp
@extends('layouts.ci')

@section('contenido')
	<!-- Main section-->
		<section class="section-container">
			<!-- Page content-->
			<div class="content-wrapper">
				<div class="content-heading">
					<div>
						{!! html_escape($tittle) !!} <i class="fa fa-edit"></i> <small>Cambie los datos de la compra directa con un motivo</small>
					</div>
				</div>
				{!! form_open('actualizar_compras','class="form-horizontal"') !!}
					<!-- START card-->
					<div class="card border-{!! html_escape($cardColor) !!} mb-3">
						<!-- START card-header-->
						<div class="card-header bg-{!! html_escape($cardColor) !!} text-white">
							<strong>
								Información del Artículo <i class="far fa-newspaper"></i>
							</strong>
						</div>
						<!-- END card-header-->
						<!-- START card-body-->
						<div class="card-body" id="modificarComprasConsultas">
							<div class="form-inline mb-2">
								<label for="compra_compra" class="col-sm-2 col-md-2 col-lg-2 col-form-label font-weight-bold">Compra Nº</label>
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
													'required' => 'ok'
												)) !!}
											{!! form_input($Tipo_Compra = array(
													'type'     => 'hidden',
													'id'       => 'tipo_compra',
													'name'     => 'tipo_compra',
													'value'    => $tipo_compra,
												)) !!}
											{!! form_input($idCompra = array(
													'type' => 'hidden',
													'id'   => 'idCompra',
													'name' => 'idCompra'
												)) !!}
											{!! form_input($idCliente = array(
													'type' => 'hidden',
													'id'   => 'idCliente',
													'name' => 'idCliente'
												)) !!}
											{!! form_input($cantidadDetalles = array(
													'type' => 'hidden',
													'id'   => 'cantidadDetalles',
													'name' => 'cantidadDetalles'
												)) !!}
											{!! form_input($TotalFilas = array(
													'type' => 'hidden',
													'id'   => 'TotalFilas',
													'name' => 'TotalFilas'
												)) !!}
									</div>
								</div>

								<label for="contrato" class="col-sm-2 col-md-2 col-lg-2 col-form-label font-weight-bold">Contrato Nº</label>
								<div class="col-sm-4 col-md-4 col-lg-4">
									<div class="input-group mb-1">
										<div class="input-group-prepend">
											<div class="input-group-text">
												<i class="fa fa-sort-numeric-up"></i>
											</div>
										</div>
											{!! form_input($Numero_Contrato = array(
													'type'     => 'number',
													'id'       => 'contrato',
													'name'     => 'Numero_Contrato',
													'class'    => 'form-control',
													'readonly' => 'ok'
												)) !!}
									</div>
								</div>
							</div>
						
							<div class="form-inline mb-2">
								<label for="fecha" class="col-sm-2 col-md-2 col-lg-2 col-form-label font-weight-bold"> Fecha Compra </label>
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
													'min'      => $sesion->get('fechaMin'),
													'max'      => $sesion->get('fechaMax'),
													'readonly' => 'ok'
												)) !!}
									</div>
								</div>
							
								<label for="avaluador" class="col-sm-2 col-md-2 col-lg-2 col-form-label font-weight-bold"> Avaluador </label>
								<div class="col-sm-4 col-md-4 col-lg-4">
									<div class="input-group mb-1">
										<div class="input-group-prepend">
											<div class="input-group-text">
												<i class="fa fa-user-tie"></i>
											</div>
										</div>
											@php $select_avaluador = array(
												'id'       => 'avaluador', 
												'name'     => 'Avaluador_Articulo', 
												'class'    => 'form-control',
												'required' => 'true'
											);
											echo form_dropdown('Avaluador_Articulo', $avaluador, isset($id_avaluador)?$id_avaluador:'', $select_avaluador); @endphp
									</div>
								</div>
							</div>

							<div class="row justify-content-center align-items-center mb-4">
								<div class="col-sm-10 col-md-10 col-lg-10">
									<table class="table table-sm">
										<thead class="text-center">
											<tr>
												<th>
													<i class="fa fa-edit"></i>
												</th>
												<th> 
													Artículo <i class="fa fa-sort-numeric-down"></i> 
												</th>
												<th> 
													Grupo <i class="fa fa-object-ungroup"></i> 
												</th>
												<th> 
													Subgrupo <i class="fa fa-object-group"></i> 
												</th>
												<th width="35%"> 
													Detalle <i class="fa fa-info-circle"></i> 
												</th>
												<th> 
													Peso <i class="fa fa-weight"></i> 
												</th>
												<th>
													Peso Estimado <i class="fa fa-balance-scale"></i>
												</th>
												<th> 
													Valor <i class="fa fa-money-bill-alt"></i> 
												</th>
												<th>
													Venta <i class="fa fa-shopping-cart"></i>
												</th>
											</tr>
										</thead>
										<tbody class='text-center' id="bodyDetallesCompra">
										</tbody>
									</table>
								</div>
							</div>

							<div class="form-inline mb-2">
								<label for="valor" class="col-sm-2 col-md-2 col-lg-2 col-form-label font-weight-bold"> Valor Compra </label>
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

								<label for="venta" class="col-sm-2 col-md-2 col-lg-2 col-form-label font-weight-bold"> Valor Venta </label>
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
								@if ($sesion->get('admin') == 't')
									<label for="ventaValMinimoAdmin" class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold"> Valor Mínimo Venta Admin</label>
									<div class="col-lg-4 col-md-4 col-sm-4">
										<div class="input-group mb-2">
											<div class="input-group-prepend">
												<div class="input-group-text">
													<i class="fa fa-shopping-cart"></i>
												</div>
											</div>
												<input type="text" name="valorMinimo" id="ventaValMinimoAdmin" class="form-control" data-dl-keyup="autoFormato(this)" required>
										</div>
									</div>
								@endif
							</div>

							<div class="form-inline mb-2">
								<label class="col-sm-2 col-md-2 col-lg-2 col-form-label font-weight-bold">Motivos Modificación</label>
								<div class="col-sm-10 col-md-10 col-lg-10">
									<div class="input-group">
										<span class="input-group-append input-group-addon">
											<span class="input-group-text">
												<i class="fas fa-exclamation-triangle"></i>
											</span>
										</span>
										{!! form_input($Observacion_Modifiacion = array(
												'type'     => 'text',
												'id'       => 'modificacion', 'aria-label' => 'Motivo de la modificación',
												'name'     => 'Observacion_Modifiacion',
												'class'    => 'form-control',
												'required' => 'ok'
											)) !!}
									</div>
								</div>
							</div>
						</div>
						<!-- START card-body-->
						<!-- START card-footer-->					
						<div class="card-footer bg-{!! html_escape($cardColor) !!}">
							<div class="dl-acciones">
								<button type="submit" class="btn btn-success btn-lg"> 
									<em class="fa fa-sync-alt"></em> Actualizar 
								</button>
								<button type="button" class="btn btn-info btn-lg d-none" id="btnCorregirDatos" title="Corrige datos mal escritos sin cambiar valores">
									<em class="fa fa-pen"></em> Corregir datos
								</button>
								<button type="button" class="btn btn-secondary btn-lg"> 
									<em class="fa fa-times-circle"></em> Cancelar 
								</button>
							</div>
						</div>
						<!-- END card-footer-->
					</div>
					<!--- END CARD ---->
				{!! form_close() !!}
			</div>
		</section>
	<!-- END Main section-->
	@include('compras.modificar.corregir_datos')
@endsection

@section('scripts')
@include('compras.script')
@endsection
