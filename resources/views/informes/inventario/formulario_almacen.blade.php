{{-- C_Informes::informeInventarioAlmacen*: informes/inventario/V_Inventario_Almacen (referencia) dentro del marco de CodeIgniter --}}
@php $sesion = app(\App\Support\CodeIgniter\SesionCi::class); @endphp
@extends('layouts.ci')

@section('contenido')
<!-- Main section-->
<section class="section-container">
	<!-- Page content-->
	<div class="content-wrapper">
		<div class="content-heading">
			<div>
				{!! html_escape($tittle) !!} <i class="fa fa-cart-arrow-down"></i>
				<small>Artículos del almacén según los filtros</small>
			</div>
		</div>
		<div class="container-fluid">
			{!! form_open('inventario_detallado', 'class="form-horizontal" id="inventarioAlmacen" data-dl-reenviar') !!}
			<!-- START card-->
			<div class="card border-primary mb-3">
				<!-- START card-header-->
				<div class="card-header bg-primary text-white">
					<strong>
						{!! html_escape($tittle) !!} <i class="fas fa-calendar-check"></i>
					</strong>
				</div>
				<!-- END card-header-->
				<!-- START card-body-->
				<div class="card-body" id="inventarioVigente">
					{!! form_input($tipoInventario = array(
						'type' => 'hidden',
						'id' => 'tipoInventario',
						'name' => 'tipoInventario',
						'value' => 2
					)) !!}
					<div class="row">
						<div class="col-12">
							@if ($sesion->flashdata('error'))
								@php $avisoMostrado = true; @endphp
								<div class="alert alert-danger" role="alert">
									{!! html_escape($sesion->flashdata('error')) !!}
									<button type="button" class="close" data-dismiss="alert" aria-label="Cerrar">
										<span aria-hidden="true">&times;</span>
									</button>
								</div>
							@endif
						</div>
					</div>

					<div class="form-group row mb-4">
						<label class="col-sm-2 col-md-2 col-lg-2 col-form-label font-weight-bold text-center">
							Seleccione la opción</label>
						<div class="col-sm-10 col-md-10 col-lg-10" id="opcionInventario">
							<div class="c-radio form-check form-check-inline">
								<label>
									<input type="radio" id="oro" class="opcionInventario" name="opcionInventario"
										value="oro" checked>
									<span class="fa fa-circle"></span> <i class="fas fa-ring"></i> Oro
								</label>
							</div>
							<div class="c-radio form-check form-check-inline">
								<label>
									<input type="radio" id="joye" class="opcionInventario" name="opcionInventario"
										value="joye">
									<span class="fa fa-circle"></span> <i class="fas fa-clock"></i> Platería y Relojería
								</label>
							</div>
							<div class="c-radio form-check form-check-inline">
								<label>
									<input type="radio" id="tecno" class="opcionInventario" name="opcionInventario"
										value="tecno">
									<span class="fa fa-circle"></span> <i class="fas fa-laptop"></i> Tecnología
								</label>
							</div>
							<div class="c-radio form-check form-check-inline">
								<label>
									<input type="radio" id="electro" class="opcionInventario" name="opcionInventario"
										value="electro" required>
									<span class="fa fa-circle"></span> <i class="fas fa-blender"></i> Electrodomésticos
								</label>
							</div>
							<div class="c-radio form-check form-check-inline">
								<label>
									<input type="radio" id="tools" class="opcionInventario" name="opcionInventario"
										value="tools">
									<span class="fa fa-circle"></span> <i class="fas fa-wrench"></i> Herramientas
								</label>
							</div>
							<div class="c-radio form-check form-check-inline">
								<label>
									<input type="radio" id="bici" class="opcionInventario" name="opcionInventario"
										value="bici">
									<span class="fa fa-circle"></span> <i class="fas fa-bicycle"></i> Vehículos
								</label>
							</div>
							<div class="c-radio form-check form-check-inline">
								<label>
									<input type="radio" id="otros" class="opcionInventario" name="opcionInventario"
										value="otros">
									<span class="fa fa-circle"></span> <i class="fas fa-drum"></i> Otros
								</label>
							</div>
							<div class="c-radio form-check form-check-inline">
								<label>
									<input type="radio" id="todo" class="opcionInventario" name="opcionInventario"
										value="todo" required>
									<span class="fa fa-circle"></span> <i class="fas fa-layer-group"></i> Todos
								</label>
							</div>
							<div class="c-radio form-check form-check-inline">
								<label>
									<input type="radio" id="grupo" class="opcionInventario" name="opcionInventario"
										value="grupo" required>
									<span class="fa fa-circle"></span> <i class="fas fa-object-group"></i> Grupo
								</label>
							</div>
							{!! form_input($tipoCompras = array(
								'type' => 'hidden',
								'id' => 'tipoCompras',
								'name' => 'tipoCompras',
								'value' => $tipoCompras,
								'required' => 'ok'
							)) !!}
						</div>
					</div>

					<div class="form-group row mb-4">
						<label for="grupo"
							class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold text-center"> Grupo
						</label>
						<div class="col-lg-4 col-md-4 col-sm-4">
							<div class="input-group mb-2">
								<div class="input-group-prepend">
									<div class="input-group-text">
										<i class="fa fa-object-group"></i>
									</div>
								</div>
								@php $select_grupo = array(
									'id' => 'grupo1',
									'name' => 'Grupo_Articulo',
									'data-dl-change' => 'consultarSubgrupo(1)',
									'class' => 'form-control',
									'disabled' => 'ok'
								);
								echo form_dropdown('Grupo_Articulo', $grupos, '0', $select_grupo); @endphp
							</div>
						</div>

						<label for="subgrupo1"
							class="col-sm-2 col-md-2 col-lg-2 col-form-label font-weight-bold text-center"> Subgrupo
						</label>
						<div class="col-lg-4 col-md-4 col-sm-4">
							<div class="input-group mb-2">
								<div class="input-group-prepend">
									<div class="input-group-text">
										<i class="fa fa-object-ungroup"></i>
									</div>
								</div>
								@php $select_subgrupo = array(
									'id' => 'subgrupo1',
									'name' => 'Subgrupo_Articulo',
									'class' => 'form-control',
									'disabled' => 'ok'
								);
								$subgrupo = array('0' => 'Primero Seleccione el Grupo');
								echo form_dropdown('Subgrupo_Articulo', $subgrupo, '0', $select_subgrupo); @endphp
							</div>
						</div>
					</div>

					<div class="form-group row mb-4">
						<label for="opcionDescripcion"
							class="col-sm-2 col-md-2 col-lg-2 col-form-label font-weight-bold text-center">
							Descripción de Artículos
						</label>
						<div class="col-lg-10 col-md-10 col-sm-10">
							<div class="checkbox c-checkbox">
								<label>
									<input type="checkbox" name="opcionDescripcion" id="opcionDescripcion" value="1"
										checked>
									<span class="fa fa-check"></span>
								</label>
							</div>
						</div>
					</div>

					<div class="form-group row mb-4">
						<label for="opcionFechas"
							class="col-sm-2 col-md-2 col-lg-2 col-form-label font-weight-bold text-center">
							Fechas
						</label>

						<div class="row">
							<label for="opcionFechas"
								class="col-sm-2 col-md-2 col-lg-2 col-form-label font-weight-bold text-center">
								Rango
							</label>
							<div class="col-lg-1 col-md-1 col-sm-1">
								<div class="c-radio form-check form-check-inline">
									<label>
										<input type="radio" name="opcionFechas" id="opcionFechas" value="1">
										<span class="fa fa-check"></span>
									</label>
								</div>
							</div>
							<div class="col-lg-9 col-md-9 col-sm-9">
								<div class="input-group mb-2">
									<div class="input-group-prepend">
										<div class="input-group-text">
											<i class="fa fa-calendar-plus"></i>
										</div>
									</div>
									{!! form_input($fechaDesde = array(
										'type' => 'date',
										'id' => 'fechaDesde', 'aria-label' => 'Fecha desde',
										'name' => 'fechaDesde',
										'max' => $sesion->get('fechaUsuario'),
										'class' => 'form-control',
										'required' => 'ok'
									)) !!}
									<div class="input-group-prepend">
										<div class="input-group-text">
											<i class="fa fa-calendar-minus"></i>
										</div>
									</div>
									{!! form_input($fechaHasta = array(
										'type' => 'date',
										'id' => 'fechaHasta', 'aria-label' => 'Fecha hasta',
										'name' => 'fechaHasta',
										'class' => 'form-control',
										'disabled' => 'ok'

									)) !!}
								</div>
							</div>

							<label for="opcionLimite"
								class="col-sm-2 col-md-2 col-lg-2 col-form-label font-weight-bold text-center">
								Límite
							</label>
							<div class="col-lg-1 col-md-1 col-sm-1">
								<div class="c-radio form-check form-check-inline">
									<label>
										<input type="radio" name="opcionFechas" id="opcionLimite" value="2">
										<span class="fa fa-check"></span>
									</label>
								</div>
							</div>
							<div class="col-lg-9 col-md-9 col-sm-9">
								<div class="input-group mb-2">
									<div class="input-group-prepend">
										<div class="input-group-text">
											<i class="fa fa-calendar-check"></i>
										</div>
									</div>
									{!! form_input($fechaLimite = array(
										'type' => 'date',
										'id' => 'fechaLimite', 'aria-label' => 'Fecha límite',
										'name' => 'fechaLimite',
										'class' => 'form-control',
										'disabled' => 'ok'

									)) !!}
								</div>
							</div>
						</div>
					</div>

					<fieldset class="form-group mb-4">
						<div class="row">
							<legend class="col-sm-2 col-md-2 col-lg-2 col-form-label font-weight-bold text-center">Tipo de artículos</legend>
							<div class="col-lg-2 col-md-2 col-sm-2">
								<label class="c-radio form-check form-check-inline">
									<input id="estadoArticulos_3" type="radio" name="estadoArticulos" value="3" checked
										required>
									<span class="fa fa-circle"></span> En Venta
								</label>
							</div>
							<div class="col-lg-2 col-md-2 col-sm-2">
								<label class="c-radio form-check form-check-inline">
									<input id="estadoArticulos_5" type="radio" name="estadoArticulos" value="5" required>
									<span class="fa fa-circle"></span> Separados
								</label>
							</div>
							</div>
					</fieldset>

					<div class="form-group row mb-4">
						<label class="col-sm-2 col-md-2 col-lg-2 col-form-label font-weight-bold text-center">
							Precio Compra</label>
						<div class="row">
							<div class="col">
								<input type="text" class="form-control" placeholder="Precio menor" name="prMenor"
									id="prMenor" aria-label="Precio menor">
							</div>
							<div class="col">
								<input type="text" class="form-control" placeholder="Precio mayor" name="prMayor"
									id="prMayor" aria-label="Precio mayor">
							</div>
						</div>
						<div class="col">
							<small class="text-warning">Ingrese los precios con decimales separados por puntos (ejemplo:
								10000).</small>
						</div>
					</div>

					<div class="form-group row mb-4">
						<label class="col-sm-2 col-md-2 col-lg-2 col-form-label font-weight-bold text-center">
							Precio Venta</label>
						<div class="row">
							<div class="col">
								<input type="text" class="form-control" placeholder="Precio menor" name="prMenor1"
									id="prMenor1" aria-label="Precio de venta menor">
							</div>
							<div class="col">
								<input type="text" class="form-control" placeholder="Precio mayor" name="prMayor1"
									id="prMayor1" aria-label="Precio de venta mayor">
							</div>
						</div>
						<div class="col">
							<small class="text-warning">Ingrese los precios con decimales separados por puntos (ejemplo:
								10000).</small>
						</div>
					</div>

					<div class="form-group row mb-4" id="divGramaje">
						<label class="col-sm-2 col-md-2 col-lg-2 col-form-label font-weight-bold text-center">
							Gramaje</label>
						<div class="row">
							<div class="col">
								<input type="text" class="form-control" placeholder="Gramaje menor" name="grMenor"
									id="grMenor" aria-label="Gramaje menor">
							</div>
							<div class="col">
								<input type="text" class="form-control" placeholder="Gramaje mayor" name="grMayor"
									id="grMayor" aria-label="Gramaje mayor">
							</div>
						</div>
						<div class="col">
							<small class="text-warning">Ingrese los gramajes con decimales separados por puntos
								(ejemplo: 10.99).</small>
						</div>
					</div>

					<div class="form-group row mb-4">
						<label for="informeGlobal"
							class="col-sm-2 col-md-2 col-lg-2 col-form-label font-weight-bold text-center">
							Informe Global
						</label>
						<div class="col-lg-10 col-md-10 col-sm-10">
							<div class="checkbox c-checkbox">
								<label>
									<input type="checkbox" name="informeGlobal" id="informeGlobal" value="3">
									<span class="fa fa-check"></span>
								</label>
							</div>
						</div>
					</div>
				</div>
				<!-- END card-body-->
				<!-- START card-footer-->
				<div class="card-footer bg-primary">
					@if (isset($grupos) && !empty($grupos))
						<button type="button" id="btnAcumulado" class="btn btn-info btn-lg">
							<em class="fa fa-object-group"></em> Acumulado
						</button>
					@endif
					<button type="submit" class="btn btn-success btn-lg">
						<em class="fa fa-check-circle"></em> Aceptar
					</button>
				</div>
				<!-- END card-footer-->
				{!! form_close() !!}
				{!! form_open('inventario_acumulado', 'id="formInventarioAcumulado" data-dl-reenviar') !!}
				{!! form_input($tipoInventario = array(
					'type' => 'hidden',
					'id' => 'tipoInventario',
					'name' => 'tipoInventario',
					'value' => 2
				)) !!}
				{!! form_input($tipoAcumulado = array(
					'type' => 'hidden',
					'id' => 'tipoAcumulado',
					'name' => 'tipoAcumulado'
				)) !!}
				{!! form_input($fechaAcumulado = array(
					'type' => 'hidden',
					'id' => 'fechaAcumulado',
					'name' => 'fechaAcumulado'
				)) !!}
				{!! form_input($informeGlobal = array(
					'type' => 'hidden',
					'id' => 'informeGeneral',
					'name' => 'informeGlobal',
				)) !!}
				{!! form_close() !!}
			</div>
		</div>
	</div>
</section>
<!-- END Main section-->
@endsection

@section('scripts')
@include('informes.inventario.script')
@endsection
