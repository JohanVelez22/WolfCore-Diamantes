@extends('layouts.ci')

{{-- archivos_planos/V_ParametrosPlanos + V_Script_ParametrosPlanos (Proyectodiamantes 3.9.0). --}}
@php $sesion = app(\App\Support\CodeIgniter\SesionCi::class); @endphp
@section('contenido')
	@php /*
		 * Opciones > Parámetros Planos (permiso 81). Un parámetro dice, para una operación de
		 * caja y un archivo plano, qué cuenta del Plan de Cuentas se mueve, si al débito o al
		 * crédito y desde qué columna de la caja. Datos: C_Planos::parametros.
		 */
		$archivos = array(1 => 'Menores', 2 => 'Mayores', 3 => 'NIIF');
		$camposCaja = array(0 => 'Egreso', 1 => 'Ingreso', 2 => 'Sobrecosto', 3 => 'Valor inicial');
		$porArchivo = array(1 => array(), 2 => array(), 3 => array(), 0 => array());
		foreach ((array) $parametros as $row) {
			$porArchivo[isset($archivos[$row->cuenta_tipo]) ? (int) $row->cuenta_tipo : 0][] = $row;
		}
		$niveles = array('error' => 0, 'aviso' => 0, 'info' => 0);
		foreach ($hallazgos as $h) {
			$niveles[$h['nivel']]++;
		} @endphp
	<!-- Main section-->
	<section class="section-container">
		<!-- Page content-->
		<div class="content-wrapper">
			<div class="content-heading">
				<div>
					Parámetros Planos
					<small>Cuenta, débito o crédito y columna de caja de cada operación en los archivos planos</small>
				</div>
				<div class="ml-auto">
					@if ($verPlanCuentas)
						<a href="{!! base_url('plan_cuentas') !!}" class="btn btn-secondary"><i class="fa fa-sitemap"></i> Plan de Cuentas</a>
					@endif
					<button type="button" class="btn btn-primary" id="btnNuevoParametro"><i class="fa fa-plus"></i> Nuevo parámetro</button>
				</div>
			</div>
			<div class="container-fluid">
				<div class="alert alert-warning">
					<i class="fa fa-triangle-exclamation"></i>
					Todo cambio en esta pantalla cambia los archivos planos que recibe contabilidad. Cambie solo lo que el contador le indique.
				</div>

				<!-- Revisión contable -->
				<div class="card mb-3" id="cardRevision">
					<div class="card-header">
						<i class="fa fa-scale-balanced"></i> Revisión contable
						<span class="badge badge-danger ml-2" title="Errores">{!! html_escape($niveles['error']) !!} errores</span>
						<span class="badge badge-warning" title="Avisos">{!! html_escape($niveles['aviso']) !!} avisos</span>
						<span class="badge badge-info" title="Información">{!! html_escape($niveles['info']) !!} notas</span>
					</div>
					<div class="card-body">
						@if ( ! $hallazgos)
							<p class="mb-0 text-success"><i class="fa fa-circle-check"></i> Sin hallazgos: cada operación tiene débito y crédito y todas las cuentas existen en el Plan de Cuentas.</p>
						@else
							<ul class="list-unstyled mb-0" id="listaHallazgos">
								@foreach ($hallazgos as $h)
									<li class="mb-1 hallazgo-{!! html_escape($h['nivel']) !!}">
										<span class="badge badge-{!! $h['nivel'] == 'error' ? 'danger' : ($h['nivel'] == 'aviso' ? 'warning' : 'info') !!}">{!! html_escape($h['archivo']) !!}</span>
										{!! html_escape($h['texto']) !!}
									</li>
								@endforeach
							</ul>
						@endif
					</div>
				</div>

				<!-- Parámetros por archivo -->
				<div class="card mb-3">
					<div class="card-header bg-primary text-white"><strong>Parámetros por archivo <i class="fas fa-file-csv"></i></strong></div>
					<div class="card-body">
						<ul class="nav nav-tabs" role="tablist">
							@php $primero = true; foreach ($porArchivo as $t => $filas): if ($t === 0 && ! $filas) continue; @endphp
								<li class="nav-item">
									<a class="nav-link{!! $primero ? ' active' : '' !!}" data-toggle="tab" href="#tabArchivo{!! html_escape($t) !!}" role="tab">
										{!! $t ? $archivos[$t] : 'Sin archivo' !!} <span class="badge badge-secondary">{!! count($filas) !!}</span>
									</a>
								</li>
							@php $primero = false; endforeach; @endphp
						</ul>
						<div class="tab-content">
							@php $primero = true; foreach ($porArchivo as $t => $filas): if ($t === 0 && ! $filas) continue; @endphp
								<div class="tab-pane fade{!! $primero ? ' show active' : '' !!}" id="tabArchivo{!! html_escape($t) !!}" role="tabpanel">
									<div class="table-responsive">
										<table class="table table-hover w-100 tblParametros" id="tblParametros{!! html_escape($t) !!}">
											<thead>
												<tr>
													<th>ID</th>
													<th>Operación de caja</th>
													<th>Detalle en el plano</th>
													<th>Cuenta</th>
													<th>Movimiento</th>
													<th>Valor desde</th>
													<th>Negocio</th>
													<th title="Orden en el archivo: índice padre / índice · tipo">Orden</th>
													<th></th>
												</tr>
											</thead>
											<tbody>
												@foreach ($filas as $row)
													<tr data-id="{!! html_escape($row->caja_parametros_id) !!}">
														<td>{!! html_escape($row->caja_parametros_id) !!}</td>
														<td><strong>{!! html_escape($row->caja_operacion) !!}</strong> <small class="text-muted">{!! html_escape($row->operacion_nombre) !!}</small></td>
														<td>{!! html_escape($row->descripcion) !!}</td>
														<td>
															@if ($row->cuenta_codigo !== null)
																<strong>{!! html_escape($row->cuenta_codigo) !!}</strong> <small>{!! html_escape($row->cuenta_nombre) !!}</small>
																@if ($row->cuenta_estado !== 't')<span class="badge badge-warning">Inactiva</span>@endif
															@elseif ($row->cuenta !== null)
																<strong>{!! html_escape($row->cuenta) !!}</strong> <span class="badge badge-danger">No está en el Plan de Cuentas</span>
															@else
																<span class="badge badge-warning">Sin cuenta</span>
															@endif
														</td>
														<td>{!! $row->debito === 't' ? '<span class="badge badge-info">Débito</span>' : '<span class="badge badge-warning">Crédito</span>' !!}</td>
														<td>{!! isset($camposCaja[$row->campo_caja]) ? $camposCaja[$row->campo_caja] : html_escape($row->campo_caja) !!}</td>
														<td>{!! $row->negocio_globus == '' ? 'TODOS' : html_escape($row->negocio_globus) !!}</td>
														<td><small>{!! html_escape($row->indice_padre) !!} / {!! html_escape($row->indice) !!}{!! $row->tipo ? ' · ' . html_escape($row->tipo) : '' !!}</small></td>
														<td class="text-nowrap">
															<button type="button" class="btn btn-warning btn-sm btnModificar" title="Modificar" aria-label="Modificar parámetro {!! html_escape($row->caja_parametros_id) !!}"
																data-id="{!! html_escape($row->caja_parametros_id) !!}" data-operacion="{!! html_escape($row->caja_operacion) !!}"
																data-descripcion="{!! html_escape($row->descripcion) !!}" data-cuenta="{!! (int) $row->fk_cuenta_contable !!}"
																data-tipo="{!! (int) $row->cuenta_tipo !!}" data-debito="{!! $row->debito === 't' ? 1 : 0 !!}"
																data-campo="{!! (int) $row->campo_caja !!}" data-negocio="{!! html_escape($row->fk_negocio) !!}">
																<i class="fas fa-pencil-alt"></i>
															</button>
															<button type="button" class="btn btn-danger btn-sm btnEliminar" title="Eliminar" aria-label="Eliminar parámetro {!! html_escape($row->caja_parametros_id) !!}"
																data-id="{!! html_escape($row->caja_parametros_id) !!}" data-descripcion="{!! html_escape($row->descripcion) !!}">
																<i class="fas fa-trash-alt"></i>
															</button>
														</td>
													</tr>
												@endforeach
											</tbody>
										</table>
									</div>
								</div>
							@php $primero = false; endforeach; @endphp
						</div>
					</div>
				</div>
			</div>
		</div>
	</section>

	<!-- Formulario de parámetro (crear / modificar) -->
	<div class="modal fade" id="modalParametro" tabindex="-1" role="dialog" aria-labelledby="modalParametroTitulo" aria-hidden="true">
		<div class="modal-dialog modal-lg" role="document">
			<form class="modal-content" id="formParametro" autocomplete="off">
				<div class="modal-header">
					<h4 class="modal-title" id="modalParametroTitulo">Nuevo parámetro</h4>
					<button type="button" class="close" data-dismiss="modal" aria-label="Cerrar"><span aria-hidden="true">&times;</span></button>
				</div>
				<div class="modal-body">
					<input type="hidden" id="parId" name="id" value="">
					<div class="form-row">
						<div class="col-md-6 mb-3">
							<label for="parOperacion">Operación de caja</label>
							<select class="form-control" id="parOperacion" name="operacion" required>
								<option value="">Elija...</option>
								@foreach ($operaciones as $op => $nombres)
									<option value="{!! html_escape($op) !!}">{!! html_escape($op) !!} · {!! html_escape($nombres) !!}</option>
								@endforeach
							</select>
						</div>
						<div class="col-md-6 mb-3">
							<label for="parTipo">Archivo plano</label>
							<select class="form-control" id="parTipo" name="tipoCuenta" required>
								<option value="1">Menores</option>
								<option value="2">Mayores</option>
								<option value="3">NIIF</option>
							</select>
						</div>
						<div class="col-md-12 mb-3">
							<label for="parDescripcion">Detalle en el plano</label>
							<input type="text" class="form-control text-uppercase" id="parDescripcion" name="descripcion" maxlength="50" required>
							<small class="form-text text-muted">Texto de la columna "detalle". Algunos detalles los reconoce el generador (RETROVENTAS, CONTRATOS RECIBIDOS, SOBRECOSTOS, VENTA SEG FACTURA...): cámbielos solo con el contador.</small>
						</div>
						<div class="col-md-12 mb-3">
							<label for="parCuenta">Cuenta (Plan de Cuentas)</label>
							<select class="form-control" id="parCuenta" name="cuentaId" required>
								<option value="">Elija...</option>
								@foreach ($cuentas as $c)
									<option value="{!! html_escape($c->cuenta_contable_id) !!}" data-naturaleza="{!! html_escape($c->cuenta_naturaleza) !!}" {!! $c->cuenta_estado !== 't' ? 'data-inactiva="1"' : '' !!}>
										{!! html_escape($c->cuenta_codigo) !!} · {!! html_escape($c->cuenta_nombre) !!} ({!! $c->cuenta_naturaleza == 'D' ? 'débito' : 'crédito' !!}){!! $c->cuenta_estado !== 't' ? ' — INACTIVA' : '' !!}
									</option>
								@endforeach
							</select>
							<small class="form-text text-muted" id="parCuentaAyuda">Solo subcuentas y auxiliares (6 u 8 dígitos). Las cuentas se crean en Opciones &gt; Plan de Cuentas.</small>
						</div>
						<div class="col-md-6 mb-3">
							<label class="d-block">Movimiento</label>
							<div class="custom-control custom-radio custom-control-inline">
								<input type="radio" class="custom-control-input" name="debito" value="1" id="parDebito">
								<label class="custom-control-label" for="parDebito">Débito</label>
							</div>
							<div class="custom-control custom-radio custom-control-inline">
								<input type="radio" class="custom-control-input" name="debito" value="0" id="parCredito">
								<label class="custom-control-label" for="parCredito">Crédito</label>
							</div>
						</div>
						<div class="col-md-6 mb-3">
							<label for="parCampo">Valor desde (columna de caja)</label>
							<select class="form-control" id="parCampo" name="cajaCampo">
								@foreach ($camposCaja as $v => $t)
									<option value="{!! html_escape($v) !!}"{!! $v == 1 ? ' selected' : '' !!}>{!! html_escape($t) !!}</option>
								@endforeach
							</select>
						</div>
						<div class="col-md-6 mb-3">
							<label for="parNegocio">Negocio</label>
							<select class="form-control" id="parNegocio" name="negocio">
								<option value="">TODOS</option>
								<option value="{!! (int) $sesion->get('negocioId') !!}">{!! html_escape($sesion->get('negocio')) !!}</option>
							</select>
						</div>
					</div>
					<div class="alert alert-info mb-0 d-none" id="parAvisoNaturaleza"></div>
				</div>
				<div class="modal-footer">
					<button type="button" class="btn btn-secondary" data-dismiss="modal">Cancelar</button>
					<button type="submit" class="btn btn-primary" id="btnGuardarParametro"><i class="fa fa-save"></i> Guardar</button>
				</div>
			</form>
		</div>
	</div>
	<!-- END Main section-->
@endsection

@section('scripts')
<script nonce="{!! csp_nonce() !!}">
	/*
	 * Parámetros Planos: tablas por archivo, formulario de crear/modificar en una ventana y
	 * eliminación con confirmación. Guarda por AJAX (parametros_guardar / parametros_eliminar,
	 * JSON {ok, mensaje}); el token CSRF lo agrega assets/js/seguridad.js.
	 */
	$(document).ready(function(){
		if ($.fn.DataTable) {
			$('.tblParametros').DataTable({
				paging   : false,
				info     : false,
				order    : [],
				language : { "url": "{!! base_url() !!}assets/js/spanish.json" },
				columnDefs : [{ targets: -1, orderable: false, searchable: false }]
			});
		}

		//Abre el formulario vacío (nuevo) o con los datos del parámetro (modificar)
		function abrirFormulario(datos) {
			var nuevo = !datos;
			datos = datos || { id: '', operacion: '', descripcion: '', cuenta: '', tipo: 3, debito: '', campo: 1, negocio: '' };
			$('#modalParametroTitulo').text(nuevo ? 'Nuevo parámetro' : 'Modificar parámetro #' + datos.id);
			$('#parId').val(datos.id);
			$('#parOperacion').val(String(datos.operacion)).prop('disabled', !nuevo);
			$('#parNegocio').val(datos.negocio === null || datos.negocio === undefined ? '' : String(datos.negocio)).prop('disabled', !nuevo);
			$('#parDescripcion').val(datos.descripcion);
			$('#parCuenta').val(datos.cuenta ? String(datos.cuenta) : '');
			$('#parTipo').val(String(datos.tipo));
			$('#parCampo').val(String(datos.campo));
			$('#parDebito').prop('checked', String(datos.debito) === '1');
			$('#parCredito').prop('checked', String(datos.debito) === '0');
			avisoNaturaleza();
			$('#modalParametro').modal('show');
		}

		//Si la operación nueva tiene nombre, se propone como detalle
		$('#parOperacion').on('change', function(){
			if ($('#parDescripcion').val() === '' && this.value !== '') {
				$('#parDescripcion').val($(this).find('option:selected').text().split('·')[1].split(',')[0].trim());
			}
		});

		//Informa si el lado elegido es contrario a la naturaleza de la cuenta (es normal en
		//contrapartidas: la caja, de naturaleza débito, se acredita en los egresos)
		function avisoNaturaleza() {
			var nat = $('#parCuenta option:selected').data('naturaleza');
			var lado = $('input[name=debito]:checked').val();
			var aviso = $('#parAvisoNaturaleza').addClass('d-none').text('');
			if (nat && lado !== undefined) {
				var natTexto = nat === 'D' ? 'débito' : 'crédito';
				var ladoTexto = lado === '1' ? 'débito' : 'crédito';
				if ((nat === 'D') !== (lado === '1')) {
					aviso.text('La cuenta es de naturaleza ' + natTexto + ' y el movimiento va al ' + ladoTexto + ': disminuye su saldo. Es correcto en contrapartidas (por ejemplo, la caja en un egreso).').removeClass('d-none');
				}
			}
			if ($('#parCuenta option:selected').data('inactiva')) {
				aviso.text('La cuenta está inactiva: solo se acepta si el parámetro ya la tenía.').removeClass('d-none');
			}
		}
		$('#parCuenta, input[name=debito]').on('change', avisoNaturaleza);

		/*
		 * Cierra la ventana del formulario y luego muestra el aviso de éxito y recarga. Si la
		 * ventana todavía se está abriendo, Bootstrap ignora el cierre: por eso el aviso sale
		 * de todos modos a los 600 ms.
		 */
		function avisarYRecargar(modal, texto) {
			var hecho = false;
			function aviso() {
				if (hecho) return;
				hecho = true;
				modal.modal('hide');
				swal({ title: '¡Listo!', text: texto, icon: 'success' }).then(function(){ location.reload(); });
			}
			modal.one('hidden.bs.modal', aviso).modal('hide');
			setTimeout(aviso, 600);
		}

		$('#btnNuevoParametro').on('click', function(){ abrirFormulario(null); });
		$('.tblParametros').on('click', '.btnModificar', function(){
			var b = $(this);
			abrirFormulario({ id: b.data('id'), operacion: b.data('operacion'), descripcion: b.attr('data-descripcion'),
				cuenta: b.data('cuenta'), tipo: b.data('tipo'), debito: b.data('debito'), campo: b.data('campo'), negocio: b.attr('data-negocio') });
		});

		$('#formParametro').on('submit', function(e){
			e.preventDefault();
			var boton = $('#btnGuardarParametro').prop('disabled', true);
			$.ajax({
				type : 'post',
				url  : base_url() + 'parametros_guardar',
				dataType : 'json',
				data : {
					id : $('#parId').val(),
					operacion : $('#parOperacion').val(),
					descripcion : $('#parDescripcion').val(),
					cuentaId : $('#parCuenta').val(),
					tipoCuenta : $('#parTipo').val(),
					debito : $('input[name=debito]:checked').val() || '',
					cajaCampo : $('#parCampo').val(),
					negocio : $('#parNegocio').val()
				}
			}).done(function(r){
				if (r.ok) {
					avisarYRecargar($('#modalParametro'), r.mensaje);
				} else {
					swal('Revise los datos', r.mensaje, 'warning');
				}
			}).fail(function(){
				swal('Error', 'No se pudo guardar. Intente de nuevo.', 'error');
			}).always(function(){ boton.prop('disabled', false); });
		});

		$('.tblParametros').on('click', '.btnEliminar', function(){
			var id = $(this).data('id');
			swal({
				title: '¿Eliminar el parámetro #' + id + '?',
				text: $(this).attr('data-descripcion') + '\nDeja de salir en el archivo plano. Queda registrado en Eventos.',
				icon: 'warning',
				dangerMode: true,
				buttons: { cancel: { text: 'Cancelar', visible: true }, confirm: { text: 'Sí, eliminar' } }
			}).then(function(si){
				if (!si) return;
				$.ajax({ type: 'post', url: base_url() + 'parametros_eliminar', data: { id: id }, dataType: 'json' })
					.done(function(r){
						if (r.ok) {
							swal({ title: '¡Listo!', text: r.mensaje, icon: 'success' }).then(function(){ location.reload(); });
						} else {
							swal('No se eliminó', r.mensaje, 'warning');
						}
					}).fail(function(){ swal('Error', 'No se pudo eliminar.', 'error'); });
			});
		});
	});
</script>
</body>

</html>@endsection
