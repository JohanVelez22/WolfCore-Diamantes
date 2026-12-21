@extends('layouts.ci')

{{-- Usuarios › Editar usuario (usuarios/V_Editar_Usuarios + V_Script_Usuarios, Proyectodiamantes 3.9.0). --}}
@section('contenido')
@php $sesion = app(\App\Support\CodeIgniter\SesionCi::class); @endphp
	@php /*
		 * Editar usuario (GET editar_usuario, POST actualizar_usuario). Datos: C_EditarUsuarios
		 * ($usuario, $perfilesAsignables, $esPropio). Negocio y rol solo para administradores;
		 * el rol propio no se cambia aquí (para no quedarse sin acceso).
		 */
		$esAdmin = $sesion->get('admin') == 't'; @endphp
	<!-- Main section-->
	<section class="section-container">
		<div class="content-wrapper">
			<div class="content-heading">
				<div>
					Editar Usuario
					<small>{!! html_escape($usuario->usuario) !!} · rol {!! html_escape($usuario->perfil_nombre ?: 'sin rol') !!}</small>
				</div>
				<div class="ml-auto">
					<a href="{!! base_url('usuarios') !!}" class="btn btn-secondary"><i class="fa fa-arrow-left"></i> Usuarios</a>
				</div>
			</div>
			<div class="container-fluid">
				<div class="card mb-3">
					{!! form_open('actualizar_usuario', array('autocomplete' => 'off')) !!}
					<div class="card-header"><i class="fa fa-user-cog"></i> Datos del usuario</div>
					<div class="card-body">
						<input type="hidden" id="id" name="idUsuario" value="{!! (int) $usuario->id !!}">
						<div class="form-row">
							<div class="col-md-4 mb-3">
								<label for="usuario">Usuario</label>
								<input type="text" id="usuario" name="logUsuario" class="form-control" value="{!! html_escape($usuario->usuario) !!}" readonly>
							</div>
							<div class="col-md-4 mb-3">
								<label for="cedula">Documento de identidad</label>
								<input type="number" id="cedula" name="cedulaUsuario" class="form-control" value="{!! html_escape($usuario->documento) !!}" required>
							</div>
							<div class="col-md-4 mb-3">
								<label for="nombres">Nombres</label>
								<input type="text" id="nombres" name="nombresUsuario" class="form-control" maxlength="60" value="{!! html_escape($usuario->nombre) !!}" required>
							</div>
							<div class="col-md-4 mb-3">
								<label for="direccion">Dirección</label>
								<input type="text" id="direccion" name="direccionUsuario" class="form-control" maxlength="60" value="{!! html_escape($usuario->direccion) !!}" required>
							</div>
							<div class="col-md-4 mb-3">
								<label for="telefono">Teléfono</label>
								<input type="number" id="telefono" name="telefonoUsuario" class="form-control" value="{!! html_escape($usuario->telefono) !!}" required>
							</div>
							<div class="col-md-4 mb-3">
								<label for="email">Email</label>
								<input type="email" id="email" name="emailUsuario" class="form-control" maxlength="40" value="{!! html_escape($usuario->email) !!}" required>
							</div>
							<div class="col-md-4 mb-3">
								<label for="fechas">Días de fecha de trabajo</label>
								<input type="number" id="fechas" name="fechasUsuario" class="form-control" min="0" value="{!! (int) $usuario->fechas !!}" required>
							</div>
							@if ($esAdmin)
								<div class="col-md-4 mb-3">
									<label for="negocioUsuario">Negocio</label>
									{!! form_dropdown('negocioUsuario', $sesion->get('negocios'), $usuario->negocio, array('id' => 'negocioUsuario', 'class' => 'form-control')) !!}
								</div>
								<div class="col-md-4 mb-3">
									<label for="tipoUsuario">Rol (perfil)</label>
									@if ($esPropio)
										<input type="text" class="form-control" value="{!! html_escape($usuario->perfil_nombre) !!}" readonly>
										<small class="form-text text-muted">Su propio rol lo cambia otro administrador.</small>
									@else
										<select id="tipoUsuario" name="tipoUsuario" class="form-control">
											@if ( ! isset($perfilesAsignables[(int) $usuario->perfil]))
												<option value="" selected>{!! html_escape($usuario->perfil_nombre) !!} (sin cambio)</option>
											@endif
											@foreach ($perfilesAsignables as $id => $nombre)
												<option value="{!! html_escape($id) !!}"{!! $id == $usuario->perfil ? ' selected' : '' !!}>{!! html_escape($nombre) !!}</option>
											@endforeach
										</select>
									@endif
								</div>
							@endif
						</div>
					</div>
					<div class="card-footer">
						<button type="submit" class="btn btn-success">
							<i class="fas fa-sync-alt"></i> Actualizar
						</button>
						<button type="button" class="btn btn-secondary" id="btnAtras">
							<i class="fas fa-times-circle"></i> Atrás
						</button>
					</div>
					{!! form_close() !!}
				</div>
			</div>
		</div>
	</section>
	<!-- END Main section-->
@endsection

@section('scripts')
@include('usuarios.script')
@endsection
