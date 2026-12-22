{{-- C_ModificarCompras (referencia): compras/modificar/V_Modificar_Compras_Vigentes dentro del marco de CodeIgniter --}}
@php $sesion = app(\App\Support\CodeIgniter\SesionCi::class); @endphp
@extends('layouts.ci')

@section('contenido')
	<!-- Main section-->
		<section class="section-container">
			<!-- Page content-->
			<div class="content-wrapper">
				<div class="content-heading">
					<div>
						{!! html_escape($tittle) !!} <i class="fa fa-edit"></i> <small>Cambie los datos del contrato con un motivo; los datos mal escritos se arreglan en Corregir datos</small>
					</div>
				</div>
				<!-- START card-->
			@if ($tipo_compra==4)
				<div class="card bg-{!! html_escape($cardColor) !!} mb-3">
					<!-- START card-header-->
					<div class="card-header">
			@else
				<div class="card border-{!! html_escape($cardColor) !!} mb-3">
					<!-- START card-header-->
					<div class="card-header bg-{!! html_escape($cardColor) !!} text-white">
			@endif
						<strong>
							Información del Contrato <i class="far fa-newspaper"></i>
						</strong>
					</div>
					<!-- END end-header-->
					<!-- START card-body-->
					{!! form_open('actualizar_compras','class="form-horizontal"') !!}
					<div class="card-body text-dark bg-secondary" id="modificarComprasConsultas">
						<div class="form-inline mb-2">
							<label for="compra_compra" class="col-sm-2 col-md-2 col-lg-2 col-form-label font-weight-bold">Contrato Nº</label>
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
										{!! form_input($Tipo_Compra = array(
												'type'  => 'hidden',
												'id'    => 'tipo_compra',
												'name'  => 'tipo_compra',
												'value' => $tipo_compra,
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

						<div class="form-inline mb-2">
							<label for="cedula" class="col-sm-2 col-md-2 col-lg-2 col-form-label font-weight-bold">Documento de Identidad</label>
							<div class="col-sm-4 col-md-4 col-lg-4">
								<div class="input-group mb-1">
									<div class="input-group-prepend">
										<div class="input-group-text">
											<i class="fa fa-id-card"></i>
										</div>
									</div>
										{!! form_input($Cedula_Cliente = array(
												'type'     => 'number',
												'id'       => 'cedula',
												'name'     => 'Cedula_Cliente',
												'class'    => 'form-control',
												'value'    => isset($compra->persona_cedula) ? $compra->persona_cedula : '',
												'readonly' => 'ok'
											)) !!}
								</div>
							</div>

							<label for="telefono" class="col-sm-2 col-md-2 col-lg-2 col-form-label font-weight-bold">Teléfono</label>
							<div class="col-sm-4 col-md-4 col-lg-4">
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
												'readonly' => 'ok'
											)) !!}	
								</div>
							</div>
						</div>

						<div class="form-inline mb-2">
							<label for="nombres" class="col-sm-2 col-md-2 col-lg-2 col-form-label font-weight-bold">Nombres</label>
							<div class="col-sm-4 col-md-4 col-lg-4">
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
												'readonly' => 'ok'
											)) !!}
								</div>
							</div>

							<label for="apellidos" class="col-sm-2 col-md-2 col-lg-2 col-form-label font-weight-bold">Apellidos</label>
							<div class="col-sm-4 col-md-4 col-lg-4">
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
												'readonly' => 'ok'
											)) !!}
								</div>
							</div>
						</div>

						<div class="form-inline mb-2">
							<label for="direccion" class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold">Dirección</label>
							<div class="col-lg-4 col-md-4 col-sm-4">
								<div class="input-group mb-1">
									<div class="input-group-prepend">
										<div class="input-group-text">
											<i class="fa fa-address-book"></i>
										</div>
									</div>
									{!! form_input($Direccion_Cliente = array(
											'type'     => 'text',
											'id'       => 'direccion',
											'name'     => 'Direccion_Cliente',
											'class'    => 'form-control',
											'readonly' => 'ok'
										)) !!}
								</div>
							</div>

							<label for="email" class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold">Email</label>
							<div class="col-lg-4 col-md-4 col-sm-4">
								<div class="input-group mb-1">
									<div class="input-group-prepend">
										<div class="input-group-text">
											<i class="fa fa-envelope"></i>
										</div>
									</div>
									{!! form_input($Email_Cliente = array(
											'type'     => 'email',
											'id'       => 'email',
											'name'     => 'Email_Cliente',
											'class'    => 'form-control',
											'readonly' => 'ok'
										)) !!}
								</div>
							</div>
						</div>

						<div class="form-inline mb-2">
							<label for="idEstado" class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold">Departamento</label>
							<div class="col-lg-4 col-md-4 col-sm-4">
								<div class="input-group mb-1">
									<div class="input-group-prepend">
										<div class="input-group-text">
											<i class="fa fa-map-marker"></i>
										</div>
									</div>
										@php $select_estado  = array(
											'id'       => 'idEstado', 
											'name'     => 'Departamento_Cliente', 
											'class'    => 'form-control',
											'disabled' => 'true'
										);
										echo form_dropdown('Departamento_Cliente', $estados,'0', $select_estado); @endphp
								</div>
							</div>

							<label for="idCiudad" class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold">Municipio</label>
							<div class="col-lg-4 col-md-4 col-sm-4">
								<div class="input-group mb-1">
									<div class="input-group-prepend">
										<div class="input-group-text">
											<i class="fa fa-globe"></i>
										</div>
									</div>
										@php $select_ciudad  = array(
											'id'       => 'idCiudad', 
											'name'     => 'Municipio_Cliente', 
											'class'    => 'form-control',
											'disabled' => 'true'
										);
										echo form_dropdown('Municipio_Cliente', $ciudades,'0', $select_ciudad); @endphp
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
													<i class="fa fa-edit"></i>
												</th>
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
											</tr>
										</thead>
										<tbody class='text-center' id="bodyDetallesCompra">
										</tbody>
									</table>
								</div>
							</div>
						@endif

						<div class="form-inline mb-2">
							<label for="fecha" class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold"> Fecha Ingreso </label>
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
												'min'      => $sesion->get('fechaMin'),
												'max'      => $sesion->get('fechaMax'),
												'readonly' => 'ok'
											)) !!}
								</div>
							</div>

							<label for="valor" class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold"> Valor Compra </label>
							<div class="col-lg-4 col-md-4 col-sm-4">
								<div class="input-group mb-2">
									<div class="input-group-prepend">
										<div class="input-group-text">
											<i class="fa fa-money-bill-alt"></i>
										</div>
									</div>
										@php if ($tipo_compra==4){
											echo form_input($Valor_Compra = array(
													'type'     => 'text',
													'id'       => 'valor',
													'name'     => 'Valor_Compra',
													'class'    => 'form-control'
											)); 
										}else{
											echo form_input($Valor_Compra = array(
													'type'     => 'text',
													'id'       => 'valor',
													'name'     => 'Valor_Compra',
													'class'    => 'form-control',
													'readonly' => 'ok'
											)); 
										} @endphp
								</div>
							</div>
						</div>
						<div class="form-inline mb-2">
							<label for="plazo" class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold"> Plazo </label>
							<div class="col-lg-4 col-md-4 col-sm-4">
								<div class="input-group mb-2">
									<div class="input-group-prepend">
										<div class="input-group-text">
											<i class="fa fa-clock"></i>
										</div>
									</div>
										{!! form_input($Meses_Plazo = array(
												'type'     => 'number',
												'id'       => 'plazo',
												'name'     => 'Meses_Plazo',
												'class'    => 'form-control',
												'min'      => 1,
												'max'      => $sesion->get('plazo'),
												'required' => 'true'
											)) !!}
								</div>
							</div>

							<label for="porcentaje" class="col-sm-2 col-md-2 col-lg-2 col-form-label font-weight-bold"> Porcentaje </label>
							<div class="col-lg-4 col-md-4 col-sm-4">
								<div class="input-group mb-2">
									<div class="input-group-prepend">
										<div class="input-group-text">
											<i class="fa fa-percent"></i>
										</div>
									</div>
									@php $minimo = 4;
										if($sesion->get('usuarioId')=='48'){
											$minimo = 3;
										} @endphp
										{!! form_input($Porcentaje_Compra = array(
												'type'     => 'number',
												'id'       => 'porcentaje',
												'name'     => 'Porcentaje_Compra',
												'class'    => 'form-control',
												'min'      => $minimo,
												'max'      => $sesion->get('sobre'),
												'required' => 'ok'
											)) !!}
								</div>
							</div>
						</div>

						<div class="form-inline mb-2">
							<label class="col-sm-2 col-md-2 col-lg-2 col-form-label font-weight-bold">Observaciones</label>
							<div class="col-sm-10 col-md-10 col-lg-10">
								<div class="input-group">
									<span class="input-group-append input-group-addon">
										<span class="input-group-text">
											<i class="fa fa-info-circle"></i>
										</span>
									</span>
									<textarea class="form-control note-editor" rows="2" id="Observacion_Compra" aria-label="Observaciones del contrato"></textarea>
								</div>
							</div>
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
					<!-- END end-body-->
					<!-- START card-footer-->
					<div class="card-footer bg-{!! html_escape($cardColor) !!} text-white">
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
					{!! form_close() !!}
				</div>
				<!-- END card-->
			</div>
		</section>
	<!-- END Main section-->
	@include('compras.modificar.corregir_datos')
@endsection

@section('scripts')
@include('compras.script')
@endsection
