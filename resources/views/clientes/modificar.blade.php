@extends('layouts.ci')

{{-- Actualizar Clientes (clientes/V_Modificar_Clientes + compras/V_Script_Compras, Proyectodiamantes 3.9.0). --}}
@section('contenido')
<!-- Main section-->
	<section class="section-container">
		<!-- Page content-->
		<div class="content-wrapper">
			<div class="content-heading">
				<div>
					Modificar Clientes <i class="fa fa-edit"></i>
					<small>Corrija los datos de contacto del cliente; el cambio queda en Eventos</small>
				</div>
			</div>
			<!-- START card-->
			<div class="card border-primary mb-3">
				<!-- START card-header-->
				<div class="card-header bg-primary text-white">
					<strong>
						Información del Cliente <i class="fa fa-user"></i>
					</strong>
				</div>
				@php if(isset($_GET['estado']) && $_GET['estado'] == 'true'){
						echo csp_script(' var estado2 = "exito"; ');
					} @endphp
				<!-- END end-header-->
				<!-- START card-body-->
				{!! form_open('modificar_clientes', 'class="form-horizontal"') !!}
					<div class="card-body" id="informacionCliente">
						<div class="form-inline">
							<label for="cedula" class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold">Documento de Identidad</label>
							<div class="col-lg-4 col-md-4 col-sm-4">
								<div class="input-group mb-1">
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
												'autofocus'   => 'autofocus',
												'placeholder' => 'Ingrese por favor la cédula',
												'required'    => 'ok'
											)) !!}
								</div>
								<input type="hidden" name="idCliente" id="idCliente" value="">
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

						<div class="form-inline">
							<label for="nombres" class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold">Nombres</label>
							<div class="col-lg-4 col-md-4 col-sm-4">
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
							<div class="col-lg-4 col-md-4 col-sm-4">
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

						<div class="form-inline">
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

						<div class="form-inline">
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
											'required' => 'true'
										);
										echo form_dropdown('Departamento_Cliente', $estados,'01', $select_estado); @endphp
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
											'required' => 'true'
										);
										echo form_dropdown('Municipio_Cliente', $ciudades,'0', $select_ciudad); @endphp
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
											'id'       => '',
											'name'     => 'Observacion_Modifiacion', 'aria-label' => 'Motivo de la modificación',
											'class'    => 'form-control',
											'required' => 'ok'
										)) !!}
								</div>
							</div>
						</div>
					</div>
					<!-- END card-body-->
						<!-- START card-footer-->
					<div class="card-footer bg-primary">
						<div class="dl-acciones">
							<button type="submit"  class="btn btn-success btn-lg"> 
								<em class="fa fa-edit"></em> Modificar 
							</button>
							<button type="reset" class="btn btn-secondary btn-lg"> 
								<em class="fa fa-times-circle"></em> Cancelar 
							</button>
						</div>
					</div>
				{!! form_close() !!}

			</div>

		</div>
	</section>
<!-- END Main section-->@endsection

@section('scripts')
@php $sesion = app(\App\Support\CodeIgniter\SesionCi::class); @endphp
@include('compras.script')
@endsection
