@extends('layouts.ci')

{{-- Usuarios (usuarios/V_Usuarios + V_Modal_Usuario + V_Script_Usuarios, Proyectodiamantes 3.9.0). --}}
@section('contenido')
	@php /*
		 * Usuarios (permiso 71). Datos: C_Usuarios::usuarios ($usuarios, $perfilesAsignables,
		 * $permisosPerfiles). Se elige una fila y se usa la barra (crear, editar, habilitar,
		 * deshabilitar, cambiar clave, desbloquear); los botones están en V_Script_Usuarios.
		 */
		$activos = 0;
		$bloqueados = 0;
		foreach ($usuarios as $row) {
			$activos += $row->usuario_estado == 't' ? 1 : 0;
			$bloqueados += $row->bloqueado == 't' ? 1 : 0;
		} @endphp
	<!-- Main section-->
	<section class="section-container">
		<!-- Page content-->
		<div class="content-wrapper">
			<div class="content-heading">
				<div>
					Gestión de Usuarios
					<small>{!! count($usuarios) !!} usuarios · {!! html_escape($activos) !!} activos{!! $bloqueados ? ' · ' . $bloqueados . ' bloqueados por intentos fallidos' : '';/* seguro: texto fijo + conteo entero */ !!}</small>
				</div>
			</div>
			<div class="container-fluid">
				<ul class="nav nav-tabs" role="tablist">
					<li class="nav-item"><a class="nav-link active" data-toggle="tab" href="#tabUsuarios" role="tab"><i class="fa fa-users"></i> Usuarios</a></li>
					<li class="nav-item"><a class="nav-link" data-toggle="tab" href="#tabPerfiles" role="tab" id="lnkPerfiles"><i class="fa fa-user-shield"></i> Roles y permisos</a></li>
				</ul>
				<div class="tab-content">
					<div class="tab-pane fade show active" id="tabUsuarios" role="tabpanel">
						<p class="text-muted mb-2"><small>Elija un usuario en la tabla y use los botones de la barra. Quien ingresa escribiendo su login en MAYÚSCULAS usa el rol de mayores indicado.</small></p>
						<div class="table-responsive">
							<table class="table table-sm table-hover" id="tblUsers" width="100%">
								<thead>
									<tr>
										<th>ID</th>
										<th>Nombre</th>
										<th>Usuario</th>
										<th>Rol</th>
										<th>Documento</th>
										<th>Contacto</th>
										<th>Punto</th>
										<th>Fechas</th>
										<th>Fallos</th>
										<th>Estado</th>
									</tr>
								</thead>
								<tbody>
									@foreach ($usuarios as $row)
										<tr data-id="{!! html_escape($row->usuario_id) !!}" data-estado="{!! $row->usuario_estado == 't' ? 'Activo' : 'Inactivo' !!}"
											data-bloqueado="{!! ($row->bloqueado == 't' || $row->usuario_fallos > 0) ? 1 : 0 !!}" data-login="{!! html_escape($row->usuario_usuario) !!}">
											<td class="font-weight-bold">{!! html_escape($row->usuario_id) !!}</td>
											<td>{!! html_escape($row->usuario_nombre) !!}</td>
											<td>{!! html_escape($row->usuario_usuario) !!}{!! $row->usuario_admin == 't' ? ' <span class="badge badge-primary" title="Administrador: puede asignar roles">Admin</span>' : '' !!}</td>
											<td>
												@if ($row->perfil_nombre !== null)
													<span class="badge badge-info">{!! html_escape($row->perfil_nombre) !!}</span>
													@if ($row->perfil_mayor_nombre !== null)<br><small class="text-muted" title="Rol al ingresar con el login en MAYÚSCULAS">Mayúsculas: {!! html_escape($row->perfil_mayor_nombre) !!}</small>@endif
												@else
													<span class="badge badge-warning">Sin rol</span>
												@endif
											</td>
											<td>{!! html_escape($row->usuario_identificacion) !!}</td>
											<td><small>{!! html_escape($row->usuario_email) !!}<br>{!! html_escape($row->usuario_telefono) !!} · {!! html_escape($row->usuario_direccion) !!}</small></td>
											<td><span class="font-weight-bold">{!! html_escape($row->negocio_globus) !!}</span><br><small class="text-muted">{!! html_escape($row->negocio_nombre) !!}</small></td>
											<td>{!! min((int) $row->rango_fechas, $diasMaximo ?? PHP_INT_MAX) !!} días</td>
											<td>
												@if ($row->bloqueado == 't')
													<span class="badge badge-danger" title="Bloqueado hasta {!! html_escape($row->bloqueo_hasta) !!}">Bloqueado hasta {!! html_escape(substr($row->bloqueo_hasta, 11)) !!}</span>
												@elseif ($row->usuario_fallos > 0)
													<span class="badge badge-warning">{!! (int) $row->usuario_fallos !!}</span>
												@else
													0
												@endif
											</td>
											<td>{!! $row->usuario_estado == 't' ? '<span class="badge badge-success">Activo</span>' : '<span class="badge badge-danger">Inactivo</span>' !!}</td>
										</tr>
									@endforeach
								</tbody>
							</table>
						</div>
					</div>

					<!-- Permisos de cada rol (solo lectura) -->
					<div class="tab-pane fade" id="tabPerfiles" role="tabpanel">
						<div class="form-row align-items-end mb-3">
							<div class="col-md-5">
								<label for="selPerfil">Rol (perfil)</label>
								<select class="form-control" id="selPerfil">
									@foreach ($permisosPerfiles as $id => $perfil)
										<option value="{!! html_escape($id) !!}">{!! html_escape($id) !!} · {!! html_escape($perfil['nombre']) !!} ({!! html_escape($perfil['total']) !!} opciones)</option>
									@endforeach
								</select>
							</div>
							<div class="col-md-7">
								<small class="text-muted">Solo lectura. Los permisos de cada rol vienen de la tabla de perfiles; cambiarlos requiere al administrador del sistema.</small>
							</div>
						</div>
						@foreach ($permisosPerfiles as $id => $perfil)
							<div class="perfil-permisos{!! $id === array_key_first($permisosPerfiles) ? '' : ' d-none' !!}" data-perfil="{!! html_escape($id) !!}">
								<div class="row">
									@foreach (array(true, false) as $lado)
										<div class="col-md-6">
											<h6>{!! $lado ? '<i class="fa fa-circle-check text-success"></i> Puede abrir' : '<i class="fa fa-circle-xmark text-danger"></i> No puede abrir' !!}</h6>
											<ul class="list-unstyled small">
												@php foreach ($perfil['opciones'] as $op): if ($op[2] !== $lado) continue; @endphp
													<li>{!! html_escape($op[1]) !!} <span class="text-muted">({!! html_escape($op[0]) !!})</span></li>
												@php endforeach; @endphp
											</ul>
										</div>
									@endforeach
								</div>
							</div>
						@endforeach
					</div>
				</div>
			</div>
		</div>
	</section>
	<!-- END Main section-->
@endsection

@section('scripts')
@php $sesion = app(\App\Support\CodeIgniter\SesionCi::class); @endphp
	@php /*
		 * Ventana "Agregar Usuarios" (POST crear_usuarios). Negocio y rol solo los elige un
		 * administrador; el rol sale de dipei.perfil ($perfilesAsignables de C_Usuarios).
		 * Guardar se habilita cuando la clave cumple la regla (validarPassword).
		 */
		$esAdmin = $sesion->get('admin') == 't'; @endphp
	<!-- Modal Crear Usuario-->
	<div class="modal fade" id="crearUsuario" tabindex="-1" role="dialog" aria-labelledby="crearUsuarioTitulo">
		<div class="modal-dialog modal-lg" role="document">
			<div class="modal-content">
				<div class="modal-header">
					<h4 class="modal-title" id="crearUsuarioTitulo"><i class="fas fa-user-circle"></i> Agregar Usuarios</h4>
					<button type="button" class="close" data-dismiss="modal" aria-label="Cerrar">
						<span aria-hidden="true">&times;</span>
					</button>
				</div>

				<form method="POST" action="{!! base_url() !!}crear_usuarios" id="usuario" autocomplete="off">
				<div class="modal-body">
					<h6 class="text-muted">Datos personales</h6>
					<div class="form-row">
						<div class="col-md-6 mb-3">
							<label for="cedula">Documento de identidad</label>
							<input type="number" id="cedula" name="cedulaUsuario" class="form-control" placeholder="Cédula" required>
						</div>
						<div class="col-md-6 mb-3">
							<label for="nombres">Nombres</label>
							<input type="text" id="nombres" name="nombresUsuario" class="form-control" placeholder="Nombres y apellidos" maxlength="60" required>
						</div>
						<div class="col-md-6 mb-3">
							<label for="direccion">Dirección</label>
							<input type="text" id="direccion" name="direccionUsuario" class="form-control" maxlength="60" required>
						</div>
						<div class="col-md-6 mb-3">
							<label for="telefono">Teléfono</label>
							<input type="number" id="telefono" name="telefonoUsuario" class="form-control" required>
						</div>
						<div class="col-md-12 mb-3">
							<label for="email">Email</label>
							<input type="email" id="email" name="emailUsuario" class="form-control" maxlength="40" required>
						</div>
					</div>

					<h6 class="text-muted">Acceso</h6>
					<div class="form-row">
						<div class="col-md-6 mb-3">
							<label for="log">Usuario</label>
							<input type="text" id="log" name="logUsuario" class="form-control" maxlength="15" placeholder="En minúsculas, sin espacios" required>
						</div>
						@if ($esAdmin)
							<div class="col-md-6 mb-3">
								<label for="tipoUsuario">Rol (perfil)</label>
								<select id="tipoUsuario" name="tipoUsuario" class="form-control" required>
									<option value="">Seleccione el rol</option>
									@foreach ($perfilesAsignables as $id => $nombre)
										<option value="{!! html_escape($id) !!}">{!! html_escape($nombre) !!}</option>
									@endforeach
								</select>
								<small class="form-text text-muted">Vea qué abre cada rol en la pestaña Roles y permisos.</small>
							</div>
							<div class="col-md-6 mb-3">
								<label for="negocio_usuario">Negocio</label>
								{!! form_dropdown('negocioUsuario', $sesion->get('negocios'), '', array('id' => 'negocio_usuario', 'class' => 'form-control')) !!}
							</div>
						@endif
						<div class="col-md-6 mb-3">
							<label for="fechas">Días de fecha de trabajo</label>
							<input type="number" id="fechas" name="fechasUsuario" class="form-control" min="0" placeholder="Días hacia atrás que puede usar" required>
							@if ($diasMaximo !== null)<small class="form-text text-muted">Máximo {!! $diasMaximo !!}. Para ampliarlos por unos días: Opciones › Días hacia Atrás.</small>@endif
						</div>
						<div class="col-md-6 mb-3">
							<label for="passwordUsuario">Contraseña</label>
							<input type="password" id="passwordUsuario" name="passwordUsuario" class="form-control" autocomplete="new-password" required>
						</div>
						<div class="col-md-6 mb-3">
							<label for="verificacionUsuario">Repetir contraseña</label>
							<input type="password" id="verificacionUsuario" name="verificacionUsuario" class="form-control" autocomplete="new-password" data-dl-change="validarPassword();" required>
						</div>
						<div class="col-md-12">
							<small class="text-muted"><i class="fa fa-key"></i> De 6 a 72 caracteres, con mayúscula, minúscula y número, sin espacios.</small>
						</div>
					</div>
				</div>

				<div class="modal-footer">
					<button type="button" class="btn btn-secondary" data-dismiss="modal">
						<i class="fas fa-times-circle"></i> Cancelar
					</button>
					<button type="submit" class="btn btn-success" id="btnGuardarUsuario" disabled>
						<i class="fas fa-save"></i> Guardar
					</button>
				</div>
				</form>
			</div>
		</div>
	</div>
@include('usuarios.script')
@endsection
