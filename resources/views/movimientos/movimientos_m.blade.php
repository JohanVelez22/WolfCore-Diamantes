@extends('layouts.ci')

{{-- movimientos/V_Movimientos (Proyectodiamantes 3.9.0), convertida literal. --}}
@section('contenido')
@php $sesion = app(\App\Support\CodeIgniter\SesionCi::class); @endphp
<!-- Main section-->
	<section class="section-container">
		<!-- Page content-->
		<div class="content-wrapper">
			<div class="content-heading">
				<div>
					Movimientos de Caja <i class="fa fa-money-bill-wave"></i>
					<small>
						Ingresos y Egresos Mayores <i class="fa fa-arrows-alt-h"></i>
					</small>
				</div>
			</div>

			{!! form_open('guardar_movimientos','class="form-horizontal"') !!}
				<!-- START card-->
				<div class="card bg-gray-light border-gray mb-3">
					<div class="card-header">
						<strong>
							Información Movimiento <i class="fa fa-arrows-alt-h"></i>
						</strong>
						<strong class="float-right">
							Nº de Movimiento: <em class="fa fa-sort-numeric-down"></em>
							<span class="font-italic" id="numeroMovimiento"></span>
						</strong>
					</div>
					<div class="card-body bg-secondary text-dark" id="informacionCliente">
						<div class="form-inline mb-1">
							<label for="idMovimiento" class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold"> Tipo Movimiento</label>
							<div class="col-lg-4 col-md-4 col-sm-4">
								<div class="input-group mb-1">
									<div class="input-group-prepend">
										<div class="input-group-text">
											<i class="fa fa-hand-holding-usd"></i>
										</div>
									</div>					
										@php
										$select_tipos  = array(
											'id'    => 'idMovimiento', 'autofocus' => 'autofocus', 
											'name'  => 'Tipo_Movimiento', 
											'class' => 'form-control'
										);
										$tipos = array(
											'' => 'Seleccione el tipo de movimiento',
											1  => 'Ingreso',
											-1 => 'Egreso'

										);
										echo form_dropdown('Tipo_Movimiento', $tipos,'', $select_tipos);
										@endphp
										{!! form_input($Tipo_Compra = array(
												'type'  => 'hidden',
												'id'    => 'Tipo_Compra',
												'name'  => 'Tipo_Compra',
												'value' => $tipoCompra
											)) !!}
								</div>
							</div>
							<label for="tipo_documento" class="col-sm-2 col-md-2 col-lg-2 col-form-label font-weight-bold text-center">Tipo Documento</label>
							<div class="col-lg-4 col-md-4 col-sm-4">
								<div class="input-group mb-1">
									<div class="input-group-prepend">
										<div class="input-group-text">
											<i class="fas fa-id-card-alt"></i>
										</div>
									</div>
										@php
										$select_documento  = array(
											'id'    =>'tipo_documento', 
											'name'  =>'Tipo_Documento', 
											'class' =>'form-control'
										); 
										$tipos_documentos = array(
												1  => 'Documento de Identidad',
												2  => 'NIT',
										);
										echo form_dropdown('Tipo_Documento', $tipos_documentos,'', $select_documento);
										@endphp
								</div>
							</div>
						</div>

						<div class="form-inline mb-1">
							<label for="cedula" class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold">Documento de Identidad</label>
							<div class="col-lg-4 col-md-4 col-sm-4">
								<div class="input-group mb-1" id='tituloDocumento' data-toggle="tooltip" title="Por favor seleccione un tipo de documento">
									<div class="input-group-prepend">
										<div class="input-group-text">
											<i class="fa fa-id-card"></i>
										</div>
									</div>
									{!! form_input($Cedula_Cliente = array(
											'type'        => 'text',
											'id'          => 'cedula',
											'name'        => 'Cedula_Cliente',
											'class'       => 'form-control',
											'placeholder' => 'Ingrese por favor la cédula o NIT',
											'pattern'     => '[0-9]{3,15}',
											'title'		  => 'Digite solo numeros.',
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
							<div class="col-lg-4 col-md-4 col-sm-4">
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

						<div class="form-inline mb-1">
							<label for="nombres" class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold">Nombres</label>
							<div class="col-lg-4 col-md-4 col-sm-4">
								<div class="input-group mb-1">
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
							<div class="col-lg-4 col-md-4 col-sm-4">
								<div class="input-group mb-1">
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

						<div class="form-inline mb-1">
							<label for="direccion" class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold">Dirección</label>
							<div class="col-lg-4 col-md-4 col-sm-4">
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
							<div class="col-lg-4 col-md-4 col-sm-4">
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

						<div class="form-inline mb-1">
							<label for="idEstado" class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold">Departamento</label>
							<div class="col-lg-4 col-md-4 col-sm-4">
								<div class="input-group mb-1">
									<div class="input-group-prepend">
										<div class="input-group-text">
											<i class="fa fa-map-marker"></i>
										</div>
									</div>					
										@php
										$select_estado  = array(
											'id'    => 'idEstado', 
											'name'  => 'Departamento_Cliente', 
											'class' => 'form-control'
										);
										echo form_dropdown('Departamento_Cliente', $estados,'01', $select_estado);
										@endphp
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
										@php
										$select_ciudad  = array(
											'id'    => 'idCiudad', 
											'name'  => 'Municipio_Cliente', 
											'class' => 'form-control'
										); 
										echo form_dropdown('Municipio_Cliente', $ciudades,'0', $select_ciudad);
										@endphp
								</div>
							</div>
						</div>

						<div class="form-inline mb-1">
							<label for="conceptosMovimientos" class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold"> Concepto Movimiento</label>
							<div class="col-lg-4 col-md-4 col-sm-4">
								<div class="input-group mb-1">
									<div class="input-group-prepend">
										<div class="input-group-text">
											<i class="fa fa-dollar-sign"></i>
										</div>
									</div>
										@php
										$select_concepto  = array(
											'id'    	=> 'conceptosMovimientos', 
											'name'  	=> 'Concepto_Movimiento', 
											'class' 	=> 'form-control',
											'required' 	=> 'required'
										);
										$conceptos = array('' => 'Primero debe elegir el tipo de movimiento');
										echo form_dropdown('Concepto_Movimiento', $conceptos,'', $select_concepto);
										@endphp
								</div>
							</div>

							<label for="fechaMovimiento" class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold"> Fecha Movimiento</label>
							<div class="col-lg-4 col-md-4 col-sm-4">
								<div class="input-group mb-1">
									<div class="input-group-prepend">
										<div class="input-group-text">
											<i class="fa fa-calendar-check"></i>
										</div>
									</div>					
										{!! form_input($Fecha_Movimiento = array(
												'type'     => 'date',
												'id'       => 'fechaMovimiento',
												'name'     => 'Fecha_Movimiento',
												'class'    => 'form-control',
												'value'    => $sesion->get('fechaUsuario'),
												'min'      => $sesion->get('fechaMin'),
												'max'      => $sesion->get('fechaMax'),
												'required' => 'true'
											)) !!}
								</div>
							</div>
						</div>
						
						<div class="form-inline mb-1 dl-oculto-inicial" id="divConceptoNegocios">
							<label for="conceptoNegocios" class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold"> Negocio de la renovación</label>
							<div class="col-lg-10 col-md-10 col-sm-10">
								<div class="input-group mb-1">
									<div class="input-group-prepend">
										<div class="input-group-text">
											<i class="fas fa-home"></i>
										</div>
									</div>
										@php
										$select_concepto  = array(
											'id'    	=> 'conceptoNegocios', 
											'name'  	=> 'conceptoNegocios', 
											'class' 	=> 'form-control',
										);
										$conceptos = array('' => 'Primero debe elegir el tipo de concepto de negocio de la renovación');
										echo form_dropdown('conceptoNegocios', $conceptos,'', $select_concepto);
										@endphp
								</div>
							</div>
						</div>

						<div class="form-inline mb-1">
							<label class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold">Descripción</label>
							<div class="col-lg-10 col-md-10 col-sm-10">
								<div class="input-group">
									<span class="input-group-append input-group-addon">
										<span class="input-group-text">
											<i class="fa fa-info-circle"></i>
										</span>
									</span>
									<textarea class="form-control note-editor" rows="2" name="obs" aria-label="Descripción del movimiento"></textarea>
								</div>
							</div>
						</div>

						<div class="form-inline mb-1">
							<label for="valor" class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold"> Valor </label>
							<div class="col-lg-10 col-md-10 col-sm-10">
								<div class="input-group mb-1">
									<div class="input-group-prepend">
										<div class="input-group-text">
											<i class="fa fa-money-bill-alt"></i>
										</div>
									</div>
									{!! form_input($Valor_Movimiento = array(
											'type'        => 'text',
											'id'          => 'valor',
											'name'        => 'Valor_Movimiento',
											'data-dl-keyup'     => 'autoFormato(this)',
											'data-dl-change'    => 'autoFormato(this)',
											'class'       => 'form-control',
											'placeholder' => 'Ingrese el valor del movimiento',
											'required'    => 'ok'
										)) !!}
									{!! form_input($ruta = array(
											'type'     => 'hidden',
											'id'       => 'ruta',
											'name'     => 'ruta',
											'value'    => 'movimientos_m'
										)) !!}
									{!! form_input($numero = array(
											'type'     => 'hidden',
											'id'       => 'numero',
											'name'     => 'numero'
										)) !!}
								</div>
							</div>
						</div>
					</div>
					<div class="card-footer">
						<div class="dl-acciones">
							<button type="submit" class="btn btn-success btn-lg"> 
								<em class="fa fa-save"></em> Aceptar 
							</button>
							<button type="button" class="btn btn-secondary btn-lg"> 
								<em class="fa fa-times-circle"></em> Cancelar 
							</button>
						</div>
					</div>
				</div>
				<!--- END CARD ---->
			{!! form_close() !!}
			</div>
		</div>
	</section>
<!-- END Main section-->@endsection

@section('scripts')
@include('movimientos.script')
@endsection
