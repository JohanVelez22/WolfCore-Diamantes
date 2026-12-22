@extends('layouts.ci')

{{-- Usuarios › Cambiar contraseña (usuarios/V_Editar_Password + V_Script_Usuarios, Proyectodiamantes 3.9.0). --}}
@section('contenido')
@php $sesion = app(\App\Support\CodeIgniter\SesionCi::class); @endphp
	@php /*
		 * Cambiar contraseña (GET editar_password, POST actualizar_password). Primero se escribe
		 * la clave anterior (compararPassword la verifica por AJAX y habilita los campos); el
		 * servidor la vuelve a validar. Al guardar, el usuario queda desbloqueado.
		 */; @endphp
	<!-- Main section-->
	<section class="section-container">
		<div class="content-wrapper">
			<div class="content-heading">
				<div>
					Cambiar Contraseña
					<small>{!! html_escape($usuario->usuario) !!} · {!! html_escape($usuario->nombre) !!}</small>
				</div>
				<div class="ml-auto">
					<a href="{!! base_url('usuarios') !!}" class="btn btn-secondary"><i class="fa fa-arrow-left"></i> Usuarios</a>
				</div>
			</div>
			<div class="container-fluid">
				<div class="card mb-3">
					{!! form_open('actualizar_password', array('autocomplete' => 'off')) !!}
					<div class="card-header"><i class="fa fa-user-lock"></i> Contraseña</div>
					<div class="card-body">
						<input type="hidden" id="id" name="idUsuario" value="{!! (int) $usuario->id !!}">
						<div class="form-row">
							<div class="col-md-6 mb-3">
								<label for="logUsuario">Usuario</label>
								<input type="text" id="logUsuario" name="logUsuario" class="form-control" value="{!! html_escape($usuario->usuario) !!}" readonly>
							</div>
							<div class="col-md-6 mb-3">
								<label for="verificacionPassword">Contraseña anterior</label>
								<input type="password" id="verificacionPassword" name="verificacionPassword" class="form-control" autocomplete="current-password"
									placeholder="Escriba la contraseña anterior" data-dl-change="compararPassword();" required>
							</div>
							<div class="col-md-6 mb-3">
								<label for="passwordUsuario">Contraseña nueva</label>
								<input type="password" id="passwordUsuario" name="passwordUsuario" class="form-control" autocomplete="new-password" disabled>
							</div>
							<div class="col-md-6 mb-3">
								<label for="verificacionUsuario">Repetir contraseña nueva</label>
								<input type="password" id="verificacionUsuario" name="verificacionUsuario" class="form-control" autocomplete="new-password" data-dl-change="validarPassword();" disabled>
							</div>
						</div>
						<small class="text-muted"><i class="fa fa-key"></i> De 6 a 72 caracteres, con mayúscula, minúscula y número, sin espacios.</small>
					</div>
					<div class="card-footer">
						<button type="submit" class="btn btn-success" id="btnActualizarUsuario" disabled>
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
