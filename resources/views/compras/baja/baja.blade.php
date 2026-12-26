{{-- C_BajaCompras (referencia): compras/baja/V_Baja_Compras_Almacen dentro del marco de CodeIgniter --}}
@php $sesion = app(\App\Support\CodeIgniter\SesionCi::class); $consulta = request()->query->all(); @endphp
@extends('layouts.ci')

@section('contenido')
<!-- Main section-->
	<section class="section-container">
		<!-- Page content-->
		<div class="content-wrapper">
			<div class="content-heading">
				<div>
					{!! html_escape($tittle) !!} <i class="fa fa-thumbs-down text-danger"></i> <small>{{ empty($bajaConAprobacion) ? 'Saca un artículo del inventario con motivo y constancia' : 'Solicite sacar un artículo del inventario: un administrador lo aprueba' }}</small>
				</div>
			</div>
			<!-- START card-->
			<div class="card border-{!! html_escape($cardColor) !!} mb-3">
				<!-- START card-header-->
				<div class="card-header text-white bg-{!! html_escape($cardColor) !!}">
					<strong>
						Información del Artículo <i class="fa fa-box-open"></i>
					</strong>
					<a class="float-right" href="#" data-tool="card-collapse" data-toggle="tooltip" data-original-title="Minimizar" aria-label="Minimizar">
						<em class="fa fa-minus"></em>
					</a>
					<a class="float-right" href="#" data-tool="card-refresh" data-toggle="tooltip" data-spinner="standart" data-original-title="Restablecer" aria-label="Restablecer">
						<em class="fa fa-sync-alt"></em>
					</a>
				</div>
				<!-- END card-header-->
				<!-- START card-body-->
				<div class="card-wrapper collapse show" id="comprasAlmacenVentas">
					<div class="card-body" id="comprasAlmacenConsultas">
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
										{!! form_input($Tipo_Compra = array(
												'type'     => 'hidden',
												'id'       => 'tipo_compra',
												'name'     => 'Tipo_Compra',
												'class'    => 'form-control',
												'value'    => $tipo_compra,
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
												'class'    => 'form-control font-weight-bold',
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
												'value'    => isset($compra->avaluador_nombre) ? $compra->avaluador_nombre : '',
												'readonly' =>'ok'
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
							<label for="valor" class="col-xl-2 col-form-label font-weight-bold"> Valor Compra </label>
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

							<label for="venta" class="col-xl-2 col-form-label font-weight-bold"> Valor Venta </label>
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
						</div>
					</div>
				</div>
				<!-- END card-body-->
				<!-- START card-footer-->					
				<div class="card-footer bg-{!! html_escape($cardColor) !!}">
					<div class="dl-acciones">
						<button type="button" class="btn btn-danger btn-lg" id="btnDarBaja"> 
							<em class="fa fa-thumbs-down"></em> {{ empty($bajaConAprobacion) ? 'Dar de baja' : 'Solicitar la baja' }} 
						</button>
						<button type="button" class="btn btn-secondary btn-lg" id="btnCancelarBaja"> 
							<em class="fa fa-times-circle"></em> Cancelar 
						</button>
					</div>
				</div>
				<!-- END card-footer-->
			</div>
			<!--- END CARD ---->
		</div>
	</section>
<!-- END Main section-->@endsection

@section('scripts')
@include('compras.script')
@endsection
