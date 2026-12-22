@extends('layouts.ci')

{{-- Administración › Avaluadores › Editar (avaluadores/V_Editar_Avaluador + V_Script_Avaluadores, Proyectodiamantes 3.9.0). --}}
@section('contenido')
@php $sesion = app(\App\Support\CodeIgniter\SesionCi::class); @endphp
	<!-- Main section-->
	<section class="section-container">
		<!-- Page content-->
		<div class="content-wrapper">
			<div class="content-heading">
				<div>
					Editar Avaluador <i class="fa fa-user-tie"></i> <i class="fa fa-edit"></i> 
					<small>Cambie los datos o el estado del avaluador</small>
				</div>
			</div>
			<div class="container-fluid">
				<!-- START card-->
				<div class="card border-primary mb-3">
					<!-- START card-header-->
					<div class="card-header text-white bg-primary">
						<strong>
							Editar Avaluador <i class="fa fa-user-tie"></i> <i class="fa fa-edit"></i> 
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
					{!! form_open('actualizar_avaluador','class="form-horizontal"', 'role="form"') !!}
					<div class="card-wrapper collapse show">
						<div class="card-body">
					<div class="form-group row">
						<label for="negocioAvaluador" class="col-sm-4 col-md-4 col-lg-4 col-form-label font-weight-bold text-center"> Negocio </label>
						<div class="col-lg-7 col-md-7 col-sm-7">
							<div class="input-group mb-1">
								<div class="input-group-prepend">
									<div class="input-group-text">
										<i class="fa fa-store-alt"></i>
									</div>
								</div>
								@php if($sesion->get('admin')==false):
										$estadoSelect ='required';
									else:
										$estadoSelect ='disabled';
										echo form_input($negocioAvaluador = array(
											'type'     => 'hidden',
											'name'     => 'negocioAvaluador',
											'value'    => isset($avaluador->negocio)?$avaluador->negocio:'',
											'required' => 'ok'
										));
									endif; @endphp
								@php $selectNegocio = array(
										'id'          => 'negocioAvaluador', 
										'name'        => 'negocioAvaluador', 
										'class'       => 'form-control',
										$estadoSelect => 'ok'
									);
									echo form_dropdown('negocioAvaluador', $sesion->get('negocios'), isset($avaluador->negocio)?$avaluador->negocio:'', $selectNegocio); @endphp
							</div>
						</div>
					</div>
							
							<div class="form-group row">
								<label for="nombres" class="col-sm-4 col-md-4 col-lg-4 col-form-label font-weight-bold text-center">Nombres</label>
								<div class="col-lg-7 col-md-7 col-sm-7">
									<div class="input-group mb-1">
										<div class="input-group-prepend">
											<div class="input-group-text">
												<i class="fa fa-font"></i>
											</div>
										</div>
											{!! form_input($nombresAvaluador = array(
													'type'     => 'text',
													'id'       => 'nombres',
													'name'     => 'nombresAvaluador',
													'class'    => 'form-control',
													'value'    => isset($avaluador->nombre)?$avaluador->nombre:'',
													'required' => 'ok'
												)) !!}
											{!! form_input($idAvaluador = array(
													'type'  => 'hidden',
													'id'    => 'idAvaluador',
													'name'  => 'idAvaluador',
													'value' => isset($avaluador->id)?$avaluador->id:'',
												)) !!}
									</div>
								</div>
							</div>

							<div class="form-group row">
								<label for="telefono" class="col-sm-4 col-md-4 col-lg-4 col-form-label font-weight-bold text-center">Teléfono</label>
								<div class="col-lg-7 col-md-7 col-sm-7">
									<div class="input-group mb-1">
										<div class="input-group-prepend">
											<div class="input-group-text">
												<i class="fa fa-phone-square"></i>
											</div>
										</div>
										{!! form_input($telefonoAvaluador = array(
												'type'     => 'number',
												'id'       => 'telefono',
												'name'     => 'telefonoAvaluador',
												'class'    => 'form-control',
												'value'    => isset($avaluador->telefono)?$avaluador->telefono:'',
												'required' => 'ok'
											)) !!}	
									</div>
								</div>
							</div>

							<div class="form-group row">
								<label for="direccion" class="col-sm-4 col-md-4 col-lg-4 col-form-label font-weight-bold text-center">Dirección</label>
								<div class="col-lg-7 col-md-7 col-sm-7">
									<div class="input-group mb-1">
										<div class="input-group-prepend">
											<div class="input-group-text">
												<i class="fas fa-address-book"></i>
											</div>
										</div>
										{!! form_input($direccionAvaluador = array(
												'type'     => 'text',
												'id'       => 'direccion',
												'name'     => 'direccionAvaluador',
												'class'    => 'form-control',
												'value'    => isset($avaluador->direccion)?$avaluador->direccion:'',
												'required' =>'ok'
											)) !!}
									</div>
								</div>
							</div>
						</div>

						<div class="card-footer text-white bg-primary">
							<button type="submit" class="btn btn-success btn-lg">
								<i class="fas fa-sync-alt"></i> Actualizar
							</button>
							<button type="button" class="btn btn-danger btn-lg" id="btnAtras">
								<i class="fas fa-times-circle"></i> Atrás
							</button>
						</div>
					</div>
					<!-- END card-body-->
					{!! form_close() !!}
				</div>
				<!--- END CARD ---->
			</div>
		</div>
	</section>
<!-- END Main section-->@endsection

@section('scripts')
	<script nonce="{!! csp_nonce() !!}">
		$(document).ready(function() {
			var table = $('#tblAvaluadores').DataTable( {
				scrollY: '50vh',
				scrollX: true,
				scrollCollapse: true,
				select: true,
				pagingType: "full_numbers",
				columns: [
					{ data: 'id' },
					{ data: 'fecha' },
					{ data: 'nombre' },
					{ data: 'telefono' },
					{ data: 'direccion' },
					{ data: 'negocio' },
					{ data: 'estado' }
				],	
				language: {
					"url": "{!! base_url() !!}assets/js/spanish.json",
					"buttons": {
						"pageLength": {
						_: "<i class='fas fa-list-alt'></i> %d",
						'-1':"<i class='fas fa-list-alt'></i> Mostrar Todo"
						}
					}
				},
				dom: 'Bfrtip',
				lengthMenu: [
					[ 10, 25, 50,-1],
					[ '10', '25', '50 ','Mostrar Todo']
				],
				stateSave: false,		
				columnDefs: [ {
					targets: null,
					visible: false
					} 
				],
				buttons: [
					{
						titleAttr:'Crear Avaluador',
						text: '<i class="fas fa-user-plus"></i>',
						action: function () {
							$('#crearAvaluador').modal('toggle');
						},
						className: 'btn btn-primary'					
					},{
						titleAttr:'Editar Avaluador',
						text: '<i class="fas fa-user-edit"></i>',
						extend: 'selected',
						action: function () {
							var datos  = table.row({selected: true}).data();
							var estado = datos['estado'];
							var id     = datos['id'];
							if (estado=='Activo') {
								btnEditar_Avaluador(id);
							} else if (estado=='Inactivo') {
								avaluador_deshabilitado();							
							}
						},
						className: 'btn btn-success'					
					},{
						titleAttr:'Habilitar Avaluador',
						text: '<i class="fas fa-user-check"></i>',
						extend: 'selected',
						action: function () {
							var datos  = table.row({selected: true}).data();
							var estado = datos['estado'];
							var id     = datos['id'];
							if (estado=='Inactivo') {
								btnHabilitarAvaluador(id);
							} else if (estado=='Activo') {
								avaluador_habilitado_error();
							}
						},
						className: 'btn btn-outline-primary'					
					},{
						titleAttr:'Deshabilitar Avaluador',
						text: '<i class="fas fa-user-minus"></i>',
						extend: 'selected',
						action: function () {
							var datos  = table.row({selected: true}).data();
							var estado = datos['estado'];
							var id     = datos['id'];
							if (estado=='Activo') {
								btnDeshabilitar_Avaluador(id);
							} else if (estado=='Inactivo') {
								avaluador_deshabilitado_error();
							}
						},
						className: 'btn btn-outline-danger'					
					}
				]
			})
		})	
		function btnEditar_Avaluador(id) {
			swal({
				title   : '¿Desea editar este avaluador?',
				text    : 'Se abrirá el formulario de edición. Los cambios quedan registrados en Eventos.',
				icon    : '{!! base_url() !!}assets/img/user-edit.png',
				buttons : {
					confirm: {
						text       : "Sí, editar",
						value      : true,
						visible    : true,
						className  : "btn-success",
						closeModal : true
					},
					cancel: {
						text       : "Cancelar",
						value      : false,
						visible    : true,
						className  : "btn-danger",
						closeModal : true
					},
				}
			}).
			then((isConfirm) => {
				if (isConfirm) {
					location.href='{!! base_url() !!}editar_avaluador?idAvaluador='+id;
				} else {
					/* Si la cajera cancela no se muestra otra alerta: ya sabe que no se hizo nada. */
				}
			});
		}		
		function btnHabilitarAvaluador(id) {
			swal({
				title   : '¿Desea habilitar este avaluador?',
				text    : 'Volverá a aparecer en la lista de avaluadores de las compras.',
				icon    : '{!! base_url() !!}assets/img/user-si.png',
				buttons : {
					confirm: {
						text       : "Sí, habilitar",
						value      : true,
						visible    : true,
						className  : "btn-primary",
						closeModal : true
					},
					cancel: {
						text       : "Cancelar",
						value      : false,
						visible    : true,
						className  : "btn-danger",
						closeModal : true
					},
				}
			}).
			then((isConfirm) => {
				if (isConfirm) {
					enviarAccionAvaluador('habilitar_avaluador', id);
				} else {
					/* Si la cajera cancela no se muestra otra alerta: ya sabe que no se hizo nada. */
				}
			});
		}
		/* Habilitar / deshabilitar por POST (formulario con el token CSRF que agrega seguridad.js):
		   antes era un enlace GET que cualquier página externa podía disparar (AUDITORIA_SEGURIDAD V-02). */
		function enviarAccionAvaluador(ruta, id) {
			var form  = document.createElement('form');
			var campo = document.createElement('input');
			form.method = 'post';
			form.action = '{!! base_url() !!}' + ruta;
			campo.type  = 'hidden';
			campo.name  = 'idAvaluador';
			campo.value = id;
			form.appendChild(campo);
			document.body.appendChild(form);
			form.submit();
		}
		function btnDeshabilitar_Avaluador(id) {
			swal({
				title   : '¿Desea deshabilitar este avaluador?',
				text    : 'Dejará de aparecer en la lista de avaluadores de las compras nuevas. Los contratos que ya tiene no cambian.',
				icon    : '{!! base_url() !!}assets/img/user-incorrect.png',
				buttons : {
					confirm: {
						text       : "Sí, deshabilitar",
						value      : true,
						visible    : true,
						className  : "btn-danger",
						closeModal : true
					},
					cancel: {
						text       : "Cancelar",
						value      : false,
						visible    : true,
						className  : "btn-primary",
						closeModal : true
					},
				}
			}).
			then((isConfirm) => {
				if (isConfirm) {
					enviarAccionAvaluador('deshabilitar_avaluador', id);
				} else {
					/* Si la cajera cancela no se muestra otra alerta: ya sabe que no se hizo nada. */
				}
			});
		}
	</script>
</body>
</html>@endsection
