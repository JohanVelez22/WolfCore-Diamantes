@extends('layouts.ci')

{{-- archivos_planos/V_PlanCuentas + V_Script_PlanCuentas (Proyectodiamantes 3.9.0). --}}
@section('contenido')
	@php /*
		 * Opciones > Plan de Cuentas (permiso 90). Datos: C_PlanCuentas::index
		 * ($cuentas, $nombres código => nombre, $fijas código => usos del generador, $hallazgos).
		 */
		$niveles = array('error' => 0, 'aviso' => 0, 'info' => 0);
		foreach ($hallazgos as $h) {
			$niveles[$h['nivel']]++;
		}
		$enUso = 0;
		foreach ($cuentas as $c) {
			$enUso += $c->usos > 0 ? 1 : 0;
		} @endphp
	<section class="section-container">
		<div class="content-wrapper">
			<div class="content-heading">
				<div>
					Plan de Cuentas
					<small>Cuentas contables (PUC) de los archivos planos: naturaleza, estado y dónde se usa cada una</small>
				</div>
				<div class="ml-auto">
					@if (tiene_permiso(81))
						<a href="{!! base_url('parametros') !!}" class="btn btn-secondary"><i class="fas fa-file-signature"></i> Parámetros Planos</a>
					@endif
					<button type="button" class="btn btn-primary" id="btnNuevaCuenta"><i class="fa fa-plus"></i> Nueva cuenta</button>
				</div>
			</div>
			<div class="container-fluid">
				<ul class="nav nav-tabs" role="tablist">
					<li class="nav-item"><a class="nav-link active" data-toggle="tab" href="#tabCatalogo" role="tab"><i class="fa fa-list"></i> Catálogo <span class="badge badge-secondary">{!! count($cuentas) !!}</span></a></li>
					<li class="nav-item"><a class="nav-link" data-toggle="tab" href="#tabRevision" role="tab" id="lnkRevision"><i class="fa fa-scale-balanced"></i> Revisión contable
						@if ($niveles['error'] + $niveles['aviso'])<span class="badge badge-warning">{!! $niveles['error'] + $niveles['aviso'] !!}</span>@endif</a></li>
					<li class="nav-item"><a class="nav-link" data-toggle="tab" href="#tabCuadre" role="tab" id="lnkCuadre"><i class="fa fa-calculator"></i> Cuadre de planos</a></li>
				</ul>
				<div class="tab-content">

					<!-- Catálogo -->
					<div class="tab-pane fade show active" id="tabCatalogo" role="tabpanel">
						<p class="text-muted">
							{!! count($cuentas) !!} cuentas, {!! html_escape($enUso) !!} en uso en Parámetros Planos.
							Código PUC: 1 dígito clase, 2 grupo, 4 cuenta, 6 subcuenta, 8 auxiliar. En los parámetros solo se usan subcuentas y auxiliares activas.
						</p>
						<div class="table-responsive">
							<table class="table table-hover w-100" id="tblCuentas">
								<thead>
									<tr>
										<th>Código</th>
										<th>Nombre</th>
										<th>Nivel</th>
										<th>Naturaleza</th>
										<th>Estado</th>
										<th>Uso</th>
										<th></th>
									</tr>
								</thead>
								<tbody>
									@php foreach ($cuentas as $c):
										$jer = \App\Services\Planos\PlanCuentasService::jerarquia($c->cuenta_codigo, $nombres);
										$ruta = array();
										foreach ($jer as $j) {
											$ruta[] = $j[0] . ($j[2] !== '' ? ' ' . $j[2] : '');
										}
										$fija = isset($fijas[$c->cuenta_codigo]);
										$nivel = isset(\App\Services\Planos\PlanCuentasService::$niveles[strlen($c->cuenta_codigo)]) ? \App\Services\Planos\PlanCuentasService::$niveles[strlen($c->cuenta_codigo)] : ''; @endphp
										<tr data-id="{!! html_escape($c->cuenta_contable_id) !!}" data-codigo="{!! html_escape($c->cuenta_codigo) !!}">
											<td><strong>{!! html_escape($c->cuenta_codigo) !!}</strong></td>
											<td>
												{!! html_escape($c->cuenta_nombre) !!}
												@if ($ruta)<br><small class="text-muted">{!! html_escape(implode(' › ', $ruta)) !!}</small>@endif
												@if ($c->cuenta_observacion)<br><small class="text-muted"><i class="fa fa-comment"></i> {!! html_escape($c->cuenta_observacion) !!}</small>@endif
											</td>
											<td>{!! html_escape($nivel) !!}</td>
											<td>{!! $c->cuenta_naturaleza == 'D' ? '<span class="badge badge-info">Débito</span>' : '<span class="badge badge-warning">Crédito</span>' !!}</td>
											<td>{!! $c->cuenta_estado === 't' ? '<span class="badge badge-success">Activa</span>' : '<span class="badge badge-secondary">Inactiva</span>' !!}</td>
											<td>
												@if ($c->usos > 0)<span class="badge badge-primary">{!! html_escape($c->usos) !!} parámetro{!! $c->usos > 1 ? 's' : '' !!}</span>@endif
												@if ($fija)<span class="badge badge-purple" title="{!! html_escape(implode(' | ', $fijas[$c->cuenta_codigo])) !!}">Fija del generador</span>@endif
												@if ( ! $c->usos && ! $fija)<small class="text-muted">Sin uso</small>@endif
											</td>
											<td class="text-nowrap">
												<button type="button" class="btn btn-info btn-sm btnUsos" title="Dónde se usa" aria-label="Dónde se usa {!! html_escape($c->cuenta_codigo) !!}"><i class="fa fa-eye"></i></button>
												<button type="button" class="btn btn-warning btn-sm btnEditar" title="Modificar" aria-label="Modificar {!! html_escape($c->cuenta_codigo) !!}"
													data-nombre="{!! html_escape($c->cuenta_nombre) !!}" data-naturaleza="{!! html_escape($c->cuenta_naturaleza) !!}"
													data-observacion="{!! html_escape($c->cuenta_observacion) !!}" data-bloqueado="{!! ($c->usos > 0 || $fija) ? 1 : 0 !!}"><i class="fas fa-pencil-alt"></i></button>
												@if ($c->cuenta_estado === 't')
													<button type="button" class="btn btn-secondary btn-sm btnEstado" data-activa="0" title="Inactivar" aria-label="Inactivar {!! html_escape($c->cuenta_codigo) !!}"><i class="fa fa-toggle-on"></i></button>
												@else
													<button type="button" class="btn btn-success btn-sm btnEstado" data-activa="1" title="Activar" aria-label="Activar {!! html_escape($c->cuenta_codigo) !!}"><i class="fa fa-toggle-off"></i></button>
												@endif
												<button type="button" class="btn btn-danger btn-sm btnEliminar" title="Eliminar" aria-label="Eliminar {!! html_escape($c->cuenta_codigo) !!}"><i class="fas fa-trash-alt"></i></button>
											</td>
										</tr>
									@endforeach
								</tbody>
							</table>
						</div>
					</div>

					<!-- Revisión de los parámetros -->
					<div class="tab-pane fade" id="tabRevision" role="tabpanel">
						<p>
							<span class="badge badge-danger">{!! html_escape($niveles['error']) !!} errores</span>
							<span class="badge badge-warning">{!! html_escape($niveles['aviso']) !!} avisos</span>
							<span class="badge badge-info">{!! html_escape($niveles['info']) !!} notas</span>
							<small class="text-muted ml-2">Revisa los parámetros del negocio contra el catálogo y las reglas del generador de planos. No cambia nada.</small>
						</p>
						@if ( ! $hallazgos)
							<div class="alert alert-success"><i class="fa fa-circle-check"></i> Sin hallazgos.</div>
						@else
							<ul class="list-group" id="listaHallazgos">
								@foreach ($hallazgos as $h)
									<li class="list-group-item hallazgo-{!! html_escape($h['nivel']) !!}">
										<span class="badge badge-{!! $h['nivel'] == 'error' ? 'danger' : ($h['nivel'] == 'aviso' ? 'warning' : 'info') !!}">{!! $h['nivel'] == 'error' ? 'Error' : ($h['nivel'] == 'aviso' ? 'Aviso' : 'Nota') !!} · {!! html_escape($h['archivo']) !!}</span>
										{!! html_escape($h['texto']) !!}
									</li>
								@endforeach
							</ul>
						@endif
					</div>

					<!-- Cuadre débito = crédito -->
					<div class="tab-pane fade" id="tabCuadre" role="tabpanel">
						<p class="text-muted">Genera los tres planos del rango en un archivo temporal (no cambia el último plano exportado) y verifica que en cada comprobante (día) los débitos sumen igual que los créditos.</p>
						<form class="form-row align-items-end" id="formCuadre">
							<div class="col-md-3 mb-3">
								<label for="cuaInicial">Fecha inicial</label>
								<input type="date" class="form-control" id="cuaInicial" value="{!! date('Y-m-01', strtotime('first day of last month')) !!}" required>
							</div>
							<div class="col-md-3 mb-3">
								<label for="cuaFinal">Fecha final</label>
								<input type="date" class="form-control" id="cuaFinal" value="{!! date('Y-m-t', strtotime('last day of last month')) !!}" max="{!! date('Y-m-d') !!}" required>
							</div>
							<div class="col-md-3 mb-3">
								<button type="submit" class="btn btn-primary" id="btnCuadre"><i class="fa fa-calculator"></i> Revisar cuadre</button>
							</div>
						</form>
						<div id="resultadoCuadre"></div>
					</div>
				</div>
			</div>
		</div>
	</section>

	<!-- Formulario de cuenta -->
	<div class="modal fade" id="modalCuenta" tabindex="-1" role="dialog" aria-labelledby="modalCuentaTitulo" aria-hidden="true">
		<div class="modal-dialog" role="document">
			<form class="modal-content" id="formCuenta" autocomplete="off">
				<div class="modal-header">
					<h4 class="modal-title" id="modalCuentaTitulo">Nueva cuenta</h4>
					<button type="button" class="close" data-dismiss="modal" aria-label="Cerrar"><span aria-hidden="true">&times;</span></button>
				</div>
				<div class="modal-body">
					<input type="hidden" id="cueId" value="">
					<div class="form-group">
						<label for="cueCodigo">Código PUC</label>
						<input type="text" class="form-control" id="cueCodigo" inputmode="numeric" maxlength="8" pattern="[1-9][0-9]*" required>
						<small class="form-text" id="cueNivel">1 clase · 2 grupo · 4 cuenta · 6 subcuenta · 8 auxiliar</small>
					</div>
					<div class="form-group">
						<label for="cueNombre">Nombre</label>
						<input type="text" class="form-control text-uppercase" id="cueNombre" maxlength="120" required>
					</div>
					<div class="form-group">
						<label class="d-block">Naturaleza</label>
						<div class="custom-control custom-radio custom-control-inline">
							<input type="radio" class="custom-control-input" name="cueNaturaleza" value="D" id="cueNatD">
							<label class="custom-control-label" for="cueNatD">Débito</label>
						</div>
						<div class="custom-control custom-radio custom-control-inline">
							<input type="radio" class="custom-control-input" name="cueNaturaleza" value="C" id="cueNatC">
							<label class="custom-control-label" for="cueNatC">Crédito</label>
						</div>
						<small class="form-text text-muted">Se sugiere por la clase: 1, 5, 6, 7 y 8 débito; 2, 3, 4 y 9 crédito.</small>
					</div>
					<div class="form-group mb-0">
						<label for="cueObservacion">Observación</label>
						<textarea class="form-control" id="cueObservacion" rows="2" maxlength="250" placeholder="Opcional"></textarea>
					</div>
				</div>
				<div class="modal-footer">
					<button type="button" class="btn btn-secondary" data-dismiss="modal">Cancelar</button>
					<button type="submit" class="btn btn-primary" id="btnGuardarCuenta"><i class="fa fa-save"></i> Guardar</button>
				</div>
			</form>
		</div>
	</div>

	<!-- Dónde se usa una cuenta -->
	<div class="modal fade" id="modalUsos" tabindex="-1" role="dialog" aria-labelledby="modalUsosTitulo" aria-hidden="true">
		<div class="modal-dialog modal-lg" role="document">
			<div class="modal-content">
				<div class="modal-header">
					<h4 class="modal-title" id="modalUsosTitulo">Uso de la cuenta</h4>
					<button type="button" class="close" data-dismiss="modal" aria-label="Cerrar"><span aria-hidden="true">&times;</span></button>
				</div>
				<div class="modal-body" id="modalUsosCuerpo"></div>
			</div>
		</div>
	</div>
@endsection

@section('scripts')
<script nonce="{!! csp_nonce() !!}">
	/*
	 * Plan de Cuentas: catálogo con DataTables, formulario de cuenta (crear/modificar),
	 * activar/inactivar, eliminar, ver usos y cuadre de planos. Todo por AJAX a
	 * plan_cuentas_* (JSON {ok, mensaje, avisos}); textos del servidor con escaparHtml/text().
	 */
	$(document).ready(function(){
		var urlBase = base_url();
		if ($.fn.DataTable) {
			$('#tblCuentas').DataTable({
				paging   : false,
				info     : true,
				order    : [[0, 'asc']],
				dom      : 'Bfrtip',
				language : { "url": urlBase + "assets/js/spanish.json" },
				columnDefs : [{ targets: -1, orderable: false, searchable: false }],
				buttons  : [{ titleAttr: 'Exportar a Excel', text: '<i class="fas fa-file-excel"></i>', extend: 'excelHtml5',
					title: 'Plan de Cuentas', filename: 'Plan de Cuentas', className: 'btn btn-success', exportOptions: { columns: [0, 1, 2, 3, 4, 5] } }]
			});
		}

		//Nivel del código mientras se escribe y naturaleza sugerida por la clase
		var niveles = { 1: 'Clase', 2: 'Grupo', 4: 'Cuenta', 6: 'Subcuenta', 8: 'Auxiliar' };
		$('#cueCodigo').on('input', function(){
			var v = this.value.replace(/\D/g, '');
			if (v !== this.value) this.value = v;
			var nivel = niveles[v.length];
			$('#cueNivel').text(v === '' ? '1 clase · 2 grupo · 4 cuenta · 6 subcuenta · 8 auxiliar'
				: (nivel ? 'Nivel: ' + nivel : v.length + ' dígitos: el código debe tener 1, 2, 4, 6 u 8'))
				.toggleClass('text-danger', v !== '' && (!nivel || v[0] === '0'));
			if (!$('#cueId').val() && v.length >= 1) {
				var deb = ['1', '5', '6', '7', '8'].indexOf(v[0]) >= 0;
				$(deb ? '#cueNatD' : '#cueNatC').prop('checked', true);
			}
		});

		function abrirCuenta(fila) {
			$('#formCuenta')[0].reset();
			$('#cueId').val(fila ? fila.data('id') : '');
			$('#modalCuentaTitulo').text(fila ? 'Modificar cuenta ' + fila.data('codigo') : 'Nueva cuenta');
			if (fila) {
				var b = fila.find('.btnEditar');
				$('#cueCodigo').val(String(fila.data('codigo')));
				$('#cueNombre').val(b.attr('data-nombre'));
				$(b.data('naturaleza') === 'D' ? '#cueNatD' : '#cueNatC').prop('checked', true);
				$('#cueObservacion').val(b.attr('data-observacion'));
				//En uso o fija del generador: el código no se cambia
				$('#cueCodigo').prop('readonly', String(b.data('bloqueado')) === '1');
			} else {
				$('#cueCodigo').prop('readonly', false);
			}
			$('#cueCodigo').trigger('input');
			$('#modalCuenta').modal('show');
		}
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
		$('#btnNuevaCuenta').on('click', function(){ abrirCuenta(null); });
		$('#tblCuentas').on('click', '.btnEditar', function(){ abrirCuenta($(this).closest('tr')); });

		//Guardar: si el servidor devuelve avisos (p. ej. naturaleza distinta a la clase), pide confirmar
		function guardarCuenta(confirmar) {
			var boton = $('#btnGuardarCuenta').prop('disabled', true);
			$.ajax({ type: 'post', url: urlBase + 'plan_cuentas_guardar', dataType: 'json', data: {
				id: $('#cueId').val(), codigo: $('#cueCodigo').val(), nombre: $('#cueNombre').val(),
				naturaleza: $('input[name=cueNaturaleza]:checked').val() || '', observacion: $('#cueObservacion').val(),
				confirmar: confirmar ? '1' : '0'
			}}).done(function(r){
				if (r.ok) {
					avisarYRecargar($('#modalCuenta'), r.mensaje + (r.avisos.length ? '\n\n' + r.avisos.join('\n') : ''));
				} else if (r.confirmar) {
					swal({ title: 'Confirme', text: r.avisos.join('\n'), icon: 'warning',
						buttons: { cancel: { text: 'Corregir', visible: true }, confirm: { text: 'Guardar así' } } })
						.then(function(si){ if (si) guardarCuenta(true); });
				} else {
					swal('Revise los datos', r.mensaje, 'warning');
				}
			}).fail(function(){ swal('Error', 'No se pudo guardar.', 'error'); })
			  .always(function(){ boton.prop('disabled', false); });
		}
		$('#formCuenta').on('submit', function(e){ e.preventDefault(); guardarCuenta(false); });

		//Activar / inactivar
		function cambiarEstado(id, activa) {
			$.ajax({ type: 'post', url: urlBase + 'plan_cuentas_estado', dataType: 'json', data: { id: id, activa: activa } })
				.done(function(r){
					swal({ title: r.ok ? '¡Listo!' : 'No se cambió', text: r.mensaje + (r.avisos.length ? '\n\n' + r.avisos.join('\n') : ''),
						icon: r.ok ? 'success' : 'warning' }).then(function(){ if (r.ok) location.reload(); });
				}).fail(function(){ swal('Error', 'No se pudo cambiar el estado.', 'error'); });
		}
		$('#tblCuentas').on('click', '.btnEstado', function(){
			var fila = $(this).closest('tr');
			var activa = String($(this).data('activa'));
			swal({ title: (activa === '1' ? '¿Activar' : '¿Inactivar') + ' la cuenta ' + fila.data('codigo') + '?',
				text: activa === '1' ? 'Se podrá elegir en Parámetros Planos.' : 'No se podrá elegir en parámetros nuevos; los que ya la usan siguen igual.',
				icon: 'warning', buttons: { cancel: { text: 'Cancelar', visible: true }, confirm: { text: 'Sí' } } })
				.then(function(si){ if (si) cambiarEstado(fila.data('id'), activa); });
		});

		//Eliminar (si está en uso, el servidor lo impide y ofrece inactivar)
		$('#tblCuentas').on('click', '.btnEliminar', function(){
			var fila = $(this).closest('tr');
			swal({ title: '¿Eliminar la cuenta ' + fila.data('codigo') + '?', text: 'Queda registrado en Eventos.', icon: 'warning', dangerMode: true,
				buttons: { cancel: { text: 'Cancelar', visible: true }, confirm: { text: 'Sí, eliminar' } } })
			.then(function(si){
				if (!si) return;
				$.ajax({ type: 'post', url: urlBase + 'plan_cuentas_eliminar', dataType: 'json', data: { id: fila.data('id') } })
					.done(function(r){
						if (r.ok) {
							swal({ title: '¡Listo!', text: r.mensaje, icon: 'success' }).then(function(){ location.reload(); });
						} else if (r.inactivar) {
							swal({ title: 'No se puede eliminar', text: r.mensaje, icon: 'warning',
								buttons: { cancel: { text: 'Cerrar', visible: true }, confirm: { text: 'Inactivarla' } } })
							.then(function(si){ if (si) cambiarEstado(fila.data('id'), '0'); });
						} else {
							swal('No se eliminó', r.mensaje, 'warning');
						}
					}).fail(function(){ swal('Error', 'No se pudo eliminar.', 'error'); });
			});
		});

		//Dónde se usa
		$('#tblCuentas').on('click', '.btnUsos', function(){
			var fila = $(this).closest('tr');
			$.ajax({ type: 'post', url: urlBase + 'plan_cuentas_usos', dataType: 'json', data: { id: fila.data('id') } })
				.done(function(r){
					if (!r.ok) { swal('Error', r.mensaje, 'warning'); return; }
					var html = '';
					if (r.usos.length) {
						html += '<table class="table table-sm"><thead><tr><th>ID</th><th>Archivo</th><th>Operación</th><th>Detalle</th><th>Movimiento</th><th>Valor desde</th><th>Negocio</th></tr></thead><tbody>';
						$.each(r.usos, function(i, u){
							html += '<tr><td>' + u.id + '</td><td>' + escaparHtml(u.archivo) + '</td><td>' + escaparHtml(u.operacion) + '</td><td>' + escaparHtml(u.detalle)
								+ '</td><td><span class="badge badge-' + (u.lado === 'Débito' ? 'info' : 'warning') + '">' + u.lado + '</span></td><td>'
								+ escaparHtml(u.campo) + '</td><td>' + escaparHtml(u.negocio) + '</td></tr>';
						});
						html += '</tbody></table>';
					} else {
						html += '<p class="text-muted">Ningún parámetro usa esta cuenta.</p>';
					}
					if (r.fijos.length) {
						html += '<h6 class="mt-3">Uso fijo del generador de planos</h6><ul>';
						$.each(r.fijos, function(i, f){ html += '<li>' + escaparHtml(f) + '</li>'; });
						html += '</ul>';
					}
					$('#modalUsosTitulo').text('Uso de la cuenta ' + r.codigo + ' · ' + r.nombre);
					$('#modalUsosCuerpo').html(html);
					$('#modalUsos').modal('show');
				}).fail(function(){ swal('Error', 'No se pudo consultar.', 'error'); });
		});

		//Cuadre de planos del rango
		function pesos(v) { return '$ ' + Math.round(v).toLocaleString('es-CO'); }
		$('#formCuadre').on('submit', function(e){
			e.preventDefault();
			var boton = $('#btnCuadre').prop('disabled', true);
			$('#resultadoCuadre').html('<p class="text-muted"><i class="fa fa-spinner fa-spin"></i> Generando planos...</p>');
			$.ajax({ type: 'post', url: urlBase + 'plan_cuentas_cuadre', dataType: 'json',
				data: { fechaInicial: $('#cuaInicial').val(), fechaFinal: $('#cuaFinal').val() } })
			.done(function(r){
				if (!r.ok) { $('#resultadoCuadre').empty(); swal('Revise las fechas', r.mensaje, 'warning'); return; }
				var html = '<div class="table-responsive"><table class="table" id="tblCuadre"><thead><tr><th>Archivo</th><th class="text-right">Líneas</th><th class="text-right">Comprobantes</th>'
					+ '<th class="text-right">Débitos</th><th class="text-right">Créditos</th><th>Resultado</th></tr></thead><tbody>';
				$.each(r.archivos, function(i, a){
					var ok = a.descuadrados === 0;
					html += '<tr data-archivo="' + escaparHtml(a.archivo) + '" data-descuadrados="' + a.descuadrados + '"><td><strong>' + escaparHtml(a.archivo) + '</strong></td><td class="text-right">' + a.lineas
						+ '</td><td class="text-right">' + a.comprobantes + '</td><td class="text-right">' + pesos(a.debito) + '</td><td class="text-right">' + pesos(a.credito) + '</td><td>'
						+ (a.lineas === 0 ? '<span class="badge badge-secondary">Sin movimientos</span>'
							: (ok ? '<span class="badge badge-success">Cuadrado</span>' : '<span class="badge badge-danger">' + a.descuadrados + ' comprobante(s) descuadrado(s)</span>'))
						+ '</td></tr>';
					if (!ok) {
						html += '<tr><td colspan="6"><small>';
						$.each(a.detalle, function(j, d){
							html += escaparHtml(d[0]) + ': débitos ' + pesos(d[1]) + ', créditos ' + pesos(d[2]) + ', diferencia ' + pesos(d[3]) + '<br>';
						});
						if (a.descuadrados > a.detalle.length) html += '... y ' + (a.descuadrados - a.detalle.length) + ' más';
						html += '</small></td></tr>';
					}
				});
				html += '</tbody></table></div><p class="text-muted"><small>Un descuadre indica que alguna operación no tiene contrapartida en los parámetros (vea la pestaña Revisión contable). '
					+ 'Corregirlo cambia los archivos planos: hágalo con el contador.</small></p>';
				$('#resultadoCuadre').html(html);
			}).fail(function(){ $('#resultadoCuadre').empty(); swal('Error', 'No se pudo revisar el cuadre.', 'error'); })
			  .always(function(){ boton.prop('disabled', false); });
		});
	});
</script>
</body>

</html>@endsection
