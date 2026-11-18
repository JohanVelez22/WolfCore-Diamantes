{{-- V_Modal_Negocio de CodeIgniter: seleccionar negocio (administrador o cajero invitado) y buscar cliente por nombre. --}}
@php $sesion = app(\App\Support\CodeIgniter\SesionCi::class); @endphp
	@if ($sesion->get('admin') == 't' || $sesion->get('cajeroInvitado'))
	<!-- Modal Seleccionar Negocio (administradores y cajero invitado; lo abre el botón de la barra) -->
	<div class="modal fade" id="Modal_Nego" role="dialog" aria-labelledby="tituloModalNego" aria-hidden="true" tabindex="-1">
		<div class="modal-dialog">
			<div class="modal-content">
				<div class="modal-header">
					<h4 class="modal-title" id="tituloModalNego">
						Seleccionar Negocio
					</h4>
					<button class="close" type="button" data-dismiss="modal" aria-label="Cerrar">
						<span aria-hidden="true">×</span>
					</button>
				</div>

				<div class="modal-body">
					<div class="form-inline">
						<label for="idNegocio" class="col-sm-4 col-md-4 col-lg-4 col-form-label font-weight-bold text-right"> Negocio </label>
						<div class="col-sm-8 col-md-8 col-lg-8">
							<div class="input-group mb-1">
								<div class="input-group-prepend">
									<div class="input-group-text">
										<i class="fa fa-store-alt"></i>
									</div>
								</div>
								{!! form_dropdown('ID_Negocio', $sesion->get('negocios'), $sesion->get('negocioId'), array('id' => 'idNegocio', 'name' => 'ID_Negocio', 'class' => 'form-control')) !!}
							</div>
						</div>
					</div>
				</div>
				<div class="modal-footer">
					<button type="submit" class="btn btn-primary" id="btnCambiarNegocio">
						<i class="fa fa-check-circle"></i> Ingresar
					</button>
					<button class="btn btn-secondary" type="button" data-dismiss="modal">
						<i class="fa fa-times-circle"></i> Cancelar
					</button>
				</div>
			</div>
		</div>
	</div>
	@endif
	<!-- Modal Buscar Cliente (acceso "Buscar Documento" de la barra) -->
	<div class="modal fade" id="buscarDocumento" role="dialog" aria-labelledby="tituloBuscarDocumento" aria-hidden="true" tabindex="-1">
		<div class="modal-dialog modal-lg">
			<div class="modal-content">
				<div class="modal-header bg-success">
					<h4 class="modal-title" id="tituloBuscarDocumento">
						Buscar Cliente <i class="fa fa-search-plus"></i> <sup> <i class="fas fa-users"></i> </sup>
					</h4>
					<button class="close" type="button" data-dismiss="modal" aria-label="Cerrar">
						<span aria-hidden="true">×</span>
					</button>
				</div>
				<div class="modal-body">
					<div class="form-inline mb-2">
						<label for="nombre_cliente" class="col-sm-3 col-md-3 col-xl-3 col-form-label font-weight-bold"> Nombres o Apellidos</label>
						<div class="col-lg-6 col-md-6 col-sm-6">
							<div class="input-group mb-1">
								<div class="input-group-prepend">
									<div class="input-group-text">
										<i class="fa fa-user"></i>
									</div>
								</div>
								{!! form_input(array('type' => 'text', 'id' => 'nombre_cliente', 'name' => 'Nombre_Cliente', 'class' => 'form-control', 'autofocus' => 'autofocus', 'required' => 'ok')) !!}
							</div>
						</div>
					</div>
					<div class="table-responsive" style="overflow:auto;max-height:300px;">
						<table class="table table-sm table-hover">
							<thead class="text-center">
								<tr>
									<th colspan="2">
										Nº de Documento <i class="fa fa-id-card"></i>
									</th>
									<th>
										Nombres <i class="fas fa-font"></i>
									</th>
									<th>
										Apellidos <i class="fa fa-bold"></i>
									</th>
									<th>
										Teléfono <i class="fa fa-phone"></i>
									</th>
								</tr>
							</thead>
							<tbody class='text-center' id="bodyDatosClientes">
								<tr>
									<td colspan="4" class="text-center font-weight-bold">
										No se han ingresado datos
									</td>
								</tr>
							</tbody>
						</table>
					</div>
				</div>
				<div class="modal-footer">
					<button type="button" class="btn btn-primary btn-lg" id="btnBuscarDocumento">
						<i class="fa fa-search-plus"></i> Buscar
					</button>
					<button class="btn btn-danger btn-lg" type="button" data-dismiss="modal">
						<i class="fa fa-times-circle"></i> Atrás
					</button>
				</div>
			</div>
		</div>
	</div>
