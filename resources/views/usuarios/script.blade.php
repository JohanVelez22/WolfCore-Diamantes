	@if (isset($conDatatables) && $conDatatables==true)
		<script nonce="{!! csp_nonce() !!}">
			$(document).ready(function() {
				/*
				 * Tabla de usuarios: se elige una fila (extensión select) y se usa la barra.
				 * El estado y el bloqueo se leen de los atributos data-* de la fila.
				 */
				var table = $('#tblUsers').DataTable( {
					scrollX: true,
					select: { style: 'single' },
					pagingType: "full_numbers",
					order: [[0, 'asc']],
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
					buttons: [
						{
							titleAttr:'Crear Usuario',
							text: '<i class="fas fa-user-plus"></i> Crear',
							action: function () {
								$('#crearUsuario').modal('toggle');
							},
							className: 'btn btn-primary'
						},{
							titleAttr:'Editar Usuario',
							text: '<i class="fas fa-user-edit"></i> Editar',
							extend: 'selected',
							action: function () {
								var fila = filaElegida();
								if (fila.estado=='Activo') {
									btnEditarUsuario(fila.id);
								} else {
									usuario_deshabilitado();
								}
							},
							className: 'btn btn-success'
						},{
							titleAttr:'Habilitar Usuario',
							text: '<i class="fas fa-user-check"></i> Habilitar',
							extend: 'selected',
							action: function () {
								var fila = filaElegida();
								if (fila.estado=='Inactivo') {
									btnHabilitarUsuario(fila.id);
								} else {
									usuario_habilitado();
								}
							},
							className: 'btn btn-outline-primary'
						},{
							titleAttr:'Deshabilitar Usuario',
							text: '<i class="fas fa-user-minus"></i> Deshabilitar',
							extend: 'selected',
							action: function () {
								var fila = filaElegida();
								if (fila.estado=='Activo') {
									btnDeshabilitarUsuario(fila.id);
								} else {
									usuario_deshabilitado();
								}
							},
							className: 'btn btn-outline-danger'
						},{
							titleAttr:'Cambiar Contraseña',
							text: '<i class="fas fa-user-lock"></i> Clave',
							extend: 'selected',
							action: function () {
								var fila = filaElegida();
								if (fila.estado=='Activo') {
									btnPasswordUsuario(fila.id);
								} else {
									usuario_deshabilitado();
								}
							},
							className: 'btn btn-outline-info'
						},{
							titleAttr:'Desbloquear Usuario',
							text: '<i class="fas fa-unlock"></i> Desbloquear',
							extend: 'selected',
							action: function () {
								var fila = filaElegida();
								if (String(fila.bloqueado) !== '1') {
									swal('Sin bloqueo', 'El usuario ' + fila.login + ' no tiene intentos fallidos ni bloqueo.', 'info');
									return;
								}
								swal({ title: '¿Desbloquear a ' + fila.login + '?', text: 'Podrá volver a ingresar con su clave actual (los intentos fallidos vuelven a 0).',
									icon: 'warning', buttons: { cancel: { text: 'Cancelar', visible: true }, confirm: { text: 'Sí, desbloquear' } } })
								.then(function(si){ if (si) enviarAccionUsuario('desbloquear_usuario', fila.id); });
							},
							className: 'btn btn-outline-warning'
						}
					]
				});
				//Datos de la fila elegida (data-id, data-estado, data-bloqueado, data-login)
				function filaElegida() {
					var nodo = table.row({selected: true}).node();
					return nodo ? $(nodo).data() : {};
				}
				//Roles y permisos: muestra el rol elegido
				$('#selPerfil').on('change', function(){
					$('.perfil-permisos').addClass('d-none').filter('[data-perfil="' + this.value + '"]').removeClass('d-none');
				});
				$('#lnkPerfiles').on('shown.bs.tab', function(){ table.columns.adjust(); });
			})
			function btnEditarUsuario(id) {
				swal({
					title   : '¿Desea editar este usuario?',
					text    : 'Se abrirá el formulario. Los cambios quedan registrados en Eventos.',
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
				}).then((isConfirm) => {
					if (isConfirm) {
						location.href='{!! base_url() !!}editar_usuario?idUsuario='+id;
					} else {
						/* Si la cajera cancela no se muestra otra alerta: ya sabe que no se hizo nada. */
					}
				});
			}
			function btnPasswordUsuario(id) {
				swal({
					title   : '¿Desea cambiar la contraseña de este usuario?',
					text    : 'Se abrirá el formulario. Los cambios quedan registrados en Eventos.',
					icon    : '{!! base_url() !!}assets/img/user-pass.png',
					buttons : {
						confirm: {
							text       : "Sí, cambiarla",
							value      : true,
							visible    : true,
							className  : "btn-info",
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
				}).then((isConfirm) => {
					if (isConfirm) {
						location.href='{!! base_url() !!}editar_password?idUsuario='+id;
					} else {
						/* Si la cajera cancela no se muestra otra alerta: ya sabe que no se hizo nada. */
					}
				});
			}				
			function btnHabilitarUsuario(id) {
				swal({
					title   : '¿Desea habilitar este usuario?',
					text    : 'Podrá volver a iniciar sesión con su clave.',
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
				}).then((isConfirm) => {
					if (isConfirm) {
						enviarAccionUsuario('habilitar_usuario', id);
					} else {
						/* Si la cajera cancela no se muestra otra alerta: ya sabe que no se hizo nada. */
					}
				});
			}
			//Habilitar/deshabilitar cambian datos: se envían por POST (con token CSRF), no por un enlace GET
			function enviarAccionUsuario(ruta, id) {
				var form   = document.createElement('form');
				var campo  = document.createElement('input');
				form.method = 'post';
				form.action = '{!! base_url() !!}' + ruta;
				campo.type  = 'hidden';
				campo.name  = 'idUsuario';
				campo.value = id;
				form.appendChild(campo);
				document.body.appendChild(form);
				form.submit();
			}
			function btnDeshabilitarUsuario(id) {
				swal({
					title   : '¿Desea deshabilitar este usuario?',
					text    : 'No podrá iniciar sesión desde que cierre la sesión actual. Su historial se conserva.',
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
				}).then((isConfirm) => {
					if (isConfirm) {
						enviarAccionUsuario('deshabilitar_usuario', id);
					} else {
						/* Si la cajera cancela no se muestra otra alerta: ya sabe que no se hizo nada. */
					}
				});
			}
		</script>
	@endif
	<script nonce="{!! csp_nonce() !!}">
		function compararPassword() {
			passwordUsuarrio = $('#verificacionPassword').val();
			$.ajax({
				type: "POST",
				url: base_url()+"codificar_password",
				data:{passwordUsuario:passwordUsuarrio, idUsuario:$('input[name="idUsuario"]').val()},
				dataType: "JSON",
				success: function(data) {
					if(data !== true) {
						swal('Contraseña anterior', 'La contraseña anterior no es la misma que tiene registrada. Escríbala de nuevo.', 'error');
						$('#verificacionPassword').val('');
						$('#passwordUsuario').removeAttr('required', 'ok');
						$('#verificacionUsuario').removeAttr('required', 'ok');
						$('#passwordUsuario').prop('disabled', 'ok');
						$('#verificacionUsuario').prop('disabled', 'ok');
					} else {
						$('#passwordUsuario').removeAttr('disabled', 'ok');
						$('#verificacionUsuario').removeAttr('disabled', 'ok');
						$('#passwordUsuario').prop('required', 'ok');
						$('#verificacionUsuario').prop('required', 'ok');
					}
				}
			});
		}

		function validarPassword() {
			passwordUsuario     = $('#passwordUsuario').val();
			verificacionUsuario = $('#verificacionUsuario').val();
			if(passwordUsuario!=verificacionUsuario) {
				swal('Revise la contraseña', 'La contraseña nueva y su repetición no coinciden.', 'error');
				return false;
			} else if(passwordUsuario.length < 6) {
				swal('Revise la contraseña', 'La contraseña debe tener al menos 6 caracteres.', 'error');
				return false;
			} else if(passwordUsuario.length > 72) {
				swal('Revise la contraseña', 'La contraseña puede tener máximo 72 caracteres.', 'error');
				return false;
			} else if(!passwordUsuario.match('[A-Z]')) {
				swal('Revise la contraseña', 'La contraseña debe tener al menos una letra mayúscula.', 'error');
				return false;	
			} else if(!passwordUsuario.match('[a-z]')) {
				swal('Revise la contraseña', 'La contraseña debe tener al menos una letra minúscula.', 'error');
				return false;
			} else if (!passwordUsuario.match('[0-9]')) {
				swal('Revise la contraseña', 'La contraseña debe tener al menos un número.', 'error');
				return false;
			} else if (passwordUsuario.match('[ ]')) {
				swal('Revise la contraseña', 'La contraseña no puede tener espacios.', 'error');
				return false;
			} else {
				$('#btnGuardarUsuario').removeAttr('disabled', 'ok');
				$('#btnActualizarUsuario').removeAttr('disabled', 'ok');
				$('#btnGuardarUsuario').prop('required', 'ok');
				$('#btnActualizarUsuario').prop('required', 'ok');
			}
		};
	</script>
</body>
</html>