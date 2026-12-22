{{-- C_Admin::ListarEventos (referencia): admin/V_Eventos y V_Script_Eventos dentro del marco de CodeIgniter (con modal de negocio, como el original) --}}
@extends('layouts.ci')

@section('contenido')
@php /*
 * Administración › Eventos (C_Admin::ListarEventos, permiso 84).
 *
 * Tres vistas: operaciones (una fila por operación de la cajera, en lenguaje de negocio),
 * detalle (un evento técnico por fila) y linea (línea de tiempo de un contrato).
 * Estructura para la skin (clases ev-*): ver docs/BASE_DE_DATOS.md §1 "Pantalla Eventos".
 * El detalle de cada operación viaja en un solo JSON (#evDetalles), no en atributos de cada fila,
 * y todos los textos largos llegan recortados del servidor: la tabla no se ensancha.
 * Los scripts están en admin/V_Script_Eventos (que también cierra body y html).
 */
$enlace = function ($extra) use ($consulta) {
	return base_url('eventos').'?'.html_escape(http_build_query(array_merge($consulta, $extra)));
};
$insignias = array('dinero' => 'badge-success', 'anulacion' => 'badge-danger', 'estado' => 'badge-warning',
	'configuracion' => 'badge-info', 'seguridad' => 'badge-dark', 'sistema' => 'badge-secondary');
$monto = function ($valor) {
	if ($valor === NULL || abs((float) $valor) < 0.005)
		return '';
	$clase = $valor > 0 ? 'ev-monto--ingreso text-success' : 'ev-monto--egreso text-danger';
	return '<span class="ev-monto '.$clase.'">'.($valor > 0 ? '+' : '−').'$'.pesos(abs((float) $valor)).'</span>';
}; @endphp
	<!-- Main section-->
	<section class="section-container">
		<!-- Page content-->
		<div class="content-wrapper ev-pantalla">
			<div class="content-heading">
				<div>
					Visor de Eventos <i class="fa fa-search" aria-hidden="true"></i>
					<small>Todo lo que pasa con el dinero y los contratos: quién, cuándo, desde dónde y qué cambió</small>
				</div>
			</div>
			<div class="container-fluid">
				<!-- Vistas -->
				<ul class="nav nav-tabs ev-vistas mb-3" role="tablist">
					@foreach ($vistas as $clave => $nombre)
						@php if ($clave === 'linea' && $filtros['contrato'] === '') continue; @endphp
						<li class="nav-item">
							<a class="nav-link {!! $vista === $clave ? 'active' : '' !!}" href="{!! $enlace(array('vista' => $clave)) !!}{{-- seguro: URL con base_url y http_build_query escapado ($enlace) --}}"
								{!! $vista === $clave ? 'aria-current="page"' : '' !!} data-vista="{!! html_escape($clave) !!}">
								{!! html_escape($clave === 'linea' ? $nombre.' '.$filtros['contrato'] : $nombre) !!}
							</a>
						</li>
					@endforeach
				</ul>
				<!-- START card-->
				<div class="card border-primary mb-3 ev-tarjeta">
					<!-- START card-header-->
					<div class="card-header bg-primary text-white">
						<strong>
							@if ($vista === 'linea')
								Línea de tiempo del contrato {!! html_escape($filtros['contrato']) !!} <i class="fa fa-stream" aria-hidden="true"></i>
							@elseif (array_filter($filtros))
								Eventos encontrados <i class="fa fa-user-cog" aria-hidden="true"></i>
							@else
								Últimos Eventos <i class="fa fa-user-cog" aria-hidden="true"></i>
							@endif
						</strong>
					</div>
					<!-- END card-header-->
					<div class="card-body">
						<!-- Filtros -->
						<form method="get" action="{!! base_url('eventos') !!}" id="frmFiltrosEventos" class="ev-filtros mb-3">
							<input type="hidden" name="vista" value="{!! html_escape($vista === 'linea' ? 'operaciones' : $vista) !!}">
							<div class="form-row">
								<div class="col-6 col-md-2 mb-2">
									<label class="small mb-0" for="fecha_inicio">Desde</label>
									<input type="date" class="form-control" id="fecha_inicio" name="fecha_inicio" value="{!! html_escape($filtros['fechaInicio']) !!}">
								</div>
								<div class="col-6 col-md-2 mb-2">
									<label class="small mb-0" for="fecha_fin">Hasta</label>
									<input type="date" class="form-control" id="fecha_fin" name="fecha_fin" value="{!! html_escape($filtros['fechaFin']) !!}">
								</div>
								<div class="col-6 col-md-2 mb-2">
									<label class="small mb-0" for="usuario">Usuario</label>
									<select class="form-control" id="usuario" name="usuario">
										<option value="">Todos</option>
										<option value="0" {!! $filtros['usuario'] === '0' ? 'selected' : '' !!}>SISTEMA</option>
										@foreach ($usuarios as $u)
											<option value="{!! (int) $u->usuario_id !!}" {!! $filtros['usuario'] === (string) $u->usuario_id ? 'selected' : '' !!}>{!! html_escape($u->usuario_usuario) !!}</option>
										@endforeach
									</select>
								</div>
								<div class="col-6 col-md-2 mb-2">
									<label class="small mb-0" for="tabla">Tabla</label>
									<select class="form-control" id="tabla" name="tabla">
										<option value="">Todas</option>
										@foreach ($tablas as $t)
											<option value="{!! html_escape($t) !!}" {!! $filtros['tabla'] === $t ? 'selected' : '' !!}>{!! html_escape($t) !!}</option>
										@endforeach
									</select>
								</div>
								<div class="col-6 col-md-2 mb-2">
									<label class="small mb-0" for="operacion">Operación</label>
									<select class="form-control" id="operacion" name="operacion">
										<option value="">Todas</option>
										@foreach ($operaciones as $clave => $nombre)
											<option value="{!! html_escape($clave) !!}" {!! $filtros['operacion'] === $clave ? 'selected' : '' !!}>{!! html_escape($nombre) !!}</option>
										@endforeach
									</select>
								</div>
								<div class="col-6 col-md-1 mb-2">
									<label class="small mb-0" for="contrato">Contrato</label>
									<input type="number" min="1" max="999999999" class="form-control" id="contrato" name="contrato" value="{!! html_escape($filtros['contrato']) !!}">
								</div>
								<div class="col-12 col-md-1 mb-2 d-flex align-items-end">
									<button type="submit" class="btn btn-primary mr-2" title="Buscar" aria-label="Buscar"><i class="fa fa-search" aria-hidden="true"></i></button>
									<a href="{!! base_url('eventos').($vista === 'detalle' ? '?vista=detalle' : '') !!}" class="btn btn-secondary" title="Quitar filtros" aria-label="Quitar filtros"><i class="fa fa-eraser" aria-hidden="true"></i></a>
								</div>
							</div>
							@if ($filtros['contrato'] !== '' && $vista !== 'linea')
								<a class="btn btn-sm btn-outline-primary ev-ver-linea" href="{!! $enlace(array('vista' => 'linea')) !!}{{-- seguro: URL escapada ($enlace) --}}">
									<i class="fa fa-stream" aria-hidden="true"></i> Ver la línea de tiempo del contrato {!! html_escape($filtros['contrato']) !!}
								</a>
							@endif
						</form>

						@if ($vista === 'operaciones')
							<!-- Operaciones: una fila por operación de la cajera -->
							<div class="table-responsive">
								<table class="table table-sm table-hover ev-tabla ev-tabla--operaciones" id="tblEventos">
									<thead>
										<tr>
											<th class="ev-col-fecha">Fecha</th>
											<th class="ev-col-usuario">Usuario</th>
											<th class="ev-col-operacion">Operación</th>
											<th class="ev-col-contrato">Contrato</th>
											<th class="ev-col-desc">Descripción</th>
											<th class="ev-col-caja text-right">Caja</th>
											<th class="ev-col-accion"><span class="sr-only">Detalle</span></th>
										</tr>
									</thead>
									<tbody>
										@foreach ($grupos as $g)
											<tr class="ev-fila ev-cat--{!! html_escape($g['categoria']) !!}" data-clave="{!! html_escape($g['clave']) !!}" data-categoria="{!! html_escape($g['categoria']) !!}">
												<td class="ev-col-fecha text-nowrap" title="{!! html_escape(substr($g['fecha_inicio'], 0, 19)) !!}">{!! html_escape(substr($g['fecha'], 0, 16)) !!}</td>
												<td class="ev-col-usuario font-weight-bold">{!! html_escape($g['usuario']) !!}</td>
												<td class="ev-col-operacion">
													<span class="ev-titulo">{!! html_escape($g['titulo']) !!}</span>
													<span class="badge badge-pill {!! $insignias[$g['categoria']] !!} ev-cat ev-cat--{!! html_escape($g['categoria']) !!}">{!! html_escape($categorias[$g['categoria']]) !!}{{-- seguro: clase fija del arreglo $insignias --}}</span>
												</td>
												<td class="ev-col-contrato">
													@foreach (array_slice($g['contratos'], 0, 3) as $n)
														@if (ctype_digit((string) $n))
															<a href="{!! base_url('eventos').'?'.html_escape(http_build_query(array('vista' => 'linea', 'contrato' => $n))) !!}" title="Línea de tiempo del contrato">{!! html_escape($n) !!}</a>
														@else
															{!! html_escape($n) !!}
														@endif
													@endforeach
													{!! count($g['contratos']) > 3 ? '<small class="text-muted">+'.(count($g['contratos']) - 3).'</small>' : '' !!}
												</td>
												<td class="ev-col-desc"><span class="ev-desc">{!! html_escape($g['descripcion']) !!}</span></td>
												<td class="ev-col-caja text-right text-nowrap">{!! $monto($g['caja']) !!}</td>
												<td class="ev-col-accion">
													<button type="button" class="btn btn-sm btn-outline-primary ev-ver" data-clave="{!! html_escape($g['clave']) !!}"
														title="Ver el detalle técnico ({!! count($g['eventos']) !!} cambios)" aria-label="Ver detalle">
														<i class="fa fa-eye" aria-hidden="true"></i> <span class="ev-cuenta">{!! count($g['eventos']) !!}</span>
													</button>
												</td>
											</tr>
										@endforeach
									</tbody>
								</table>
							</div>
							<div class="d-flex justify-content-between align-items-center mt-2 ev-paginacion">
								<small class="text-muted">{!! count($grupos) !!} operaciones{!! $antes !== '' ? ' anteriores al '.html_escape(substr($antes, 0, 19)) : '' !!}{{-- seguro: texto fijo + html_escape --}}</small>
								<div>
									@if ($antes !== '')
										<a class="btn btn-sm btn-outline-primary" href="{!! $enlace(array('vista' => 'operaciones')) !!}{{-- seguro: URL escapada ($enlace) --}}"><i class="fa fa-angle-double-left" aria-hidden="true"></i> Más recientes</a>
									@endif
									@if ($haySiguiente && $siguiente)
										<a class="btn btn-sm btn-outline-primary" href="{!! $enlace(array('vista' => 'operaciones', 'antes' => $siguiente)) !!}{{-- seguro: URL escapada ($enlace) --}}">Anteriores <i class="fa fa-chevron-right" aria-hidden="true"></i></a>
									@endif
								</div>
							</div>

						@elseif ($vista === 'detalle')
							<!-- Detalle técnico: un evento por fila -->
							<div class="table-responsive">
								<table class="table table-sm table-hover ev-tabla ev-tabla--detalle" id="tblEventos">
									<thead>
										<tr>
											<th class="ev-col-fecha">Fecha</th>
											<th class="ev-col-usuario">Usuario</th>
											<th class="ev-col-tabla">Tabla</th>
											<th class="ev-col-operacion">Operación</th>
											<th class="ev-col-contrato">Contrato</th>
											<th class="ev-col-desc">Descripción</th>
											<th class="ev-col-ip">IP</th>
											<th class="ev-col-accion"><span class="sr-only">Detalle</span></th>
										</tr>
									</thead>
									<tbody>
										@foreach ($eventos as $ev)
											<tr class="ev-fila" data-tabla="{!! html_escape($ev['tabla']) !!}" data-operacion="{!! html_escape((string) $ev['operacion']) !!}">
												<td class="ev-col-fecha text-nowrap">{!! html_escape(substr($ev['fecha'], 0, 19)) !!}</td>
												<td class="ev-col-usuario font-weight-bold">{!! html_escape($ev['usuario']) !!}</td>
												<td class="ev-col-tabla" title="{!! html_escape($ev['tabla']) !!}">{!! html_escape($ev['tabla_texto']) !!}</td>
												<td class="ev-col-operacion {!! $ev['operacion'] === 'ANULACION' || $ev['operacion'] === 'ELIMINACION' ? 'text-danger font-weight-bold' : '' !!}">{!! html_escape($ev['operacion_texto']) !!}</td>
												<td class="ev-col-contrato">{!! html_escape((string) $ev['contrato']) !!}</td>
												<td class="ev-col-desc">
													@if ($ev['negocio_texto'] !== '')
														<span class="ev-desc">{!! html_escape($ev['negocio_texto']) !!}</span>
													@endif
													<small class="ev-tecnico d-block text-muted">{!! html_escape($ev['resumen']) !!}{!! $ev['observacion'] !== '' ? ' · '.html_escape($ev['observacion']) : '' !!}{{-- seguro: texto fijo + html_escape --}}</small>
												</td>
												<td class="ev-col-ip">{!! html_escape($ev['ip']) !!}</td>
												<td class="ev-col-accion">
													@if ($ev['detalle'])
														<button type="button" class="btn btn-sm btn-outline-primary ev-ver ver-cambios" data-clave="ev{!! html_escape($ev['id']) !!}" title="Ver cambios" aria-label="Ver cambios">
															<i class="fa fa-eye" aria-hidden="true"></i>
														</button>
													@endif
												</td>
											</tr>
										@endforeach
									</tbody>
								</table>
							</div>
							<div class="d-flex justify-content-between align-items-center mt-2 ev-paginacion">
								<small class="text-muted">Página {!! html_escape($pagina) !!} (hasta {!! html_escape($porPagina) !!} eventos por página)</small>
								<div>
									@if ($pagina > 1)
										<a class="btn btn-sm btn-outline-primary" href="{!! $enlace(array('vista' => 'detalle', 'pagina' => $pagina - 1)) !!}{{-- seguro: URL escapada ($enlace) --}}"><i class="fa fa-chevron-left" aria-hidden="true"></i> Anterior</a>
									@endif
									@if ($haySiguiente)
										<a class="btn btn-sm btn-outline-primary" href="{!! $enlace(array('vista' => 'detalle', 'pagina' => $pagina + 1)) !!}{{-- seguro: URL escapada ($enlace) --}}">Siguiente <i class="fa fa-chevron-right" aria-hidden="true"></i></a>
									@endif
								</div>
							</div>

						@else
							<!-- Línea de tiempo de un contrato -->
							@if ( ! $contratos)
								<div class="alert alert-info ev-vacio" role="status">No hay ningún contrato número {!! html_escape($filtros['contrato']) !!} en este negocio.</div>
							@endif
							@foreach ($contratos as $ct)@php($c = $ct['compra'])
								<section class="ev-contrato mb-4" aria-label="Contrato {!! html_escape($c->compra_compra) !!}">
									<h3 class="ev-contrato__titulo h5">
										Contrato {!! html_escape($c->compra_compra) !!} · {!! html_escape($c->descripcion_compra) !!}
										<span class="badge badge-pill badge-primary ev-contrato__estado">{!! html_escape($c->estado_compra) !!}</span>
									</h3>
									<dl class="row ev-resumen small">
										<dt class="col-sm-2">Cliente</dt><dd class="col-sm-4">{!! html_escape($c->cliente) !!}{!! $c->persona_cedula ? ' (C.C. '.html_escape($c->persona_cedula).')' : '' !!}{{-- seguro: texto fijo + html_escape --}}</dd>
										<dt class="col-sm-2">Fecha</dt><dd class="col-sm-4">{!! html_escape($c->compra_fechaco) !!}</dd>
										<dt class="col-sm-2">Valor</dt><dd class="col-sm-4">${!! pesos((float) $c->compra_valorico) !!}</dd>
										<dt class="col-sm-2">Vence</dt><dd class="col-sm-4">{!! html_escape((string) $c->compra_fecvenci) !!}</dd>
										<dt class="col-sm-2">Pagado en renovaciones</dt><dd class="col-sm-4">${!! pesos((float) $c->compra_valpro) !!}</dd>
										<dt class="col-sm-2">Último pago</dt><dd class="col-sm-4">{!! html_escape((string) $c->compra_feculpago) !!}</dd>
									</dl>
									<ol class="ev-linea list-unstyled">
										@foreach ($ct['linea'] as $it)
											<li class="ev-linea__item ev-cat--{!! html_escape($it['cat']) !!}{!! $it['anulado'] ? ' ev-linea__item--anulado' : '' !!} border-left pl-3 pb-2" data-fuente="{!! html_escape($it['fuente']) !!}">
												<div class="ev-linea__cabecera">
													<time class="ev-linea__fecha text-muted small" datetime="{!! html_escape(str_replace(' ', 'T', $it['fecha'])) !!}">{!! html_escape(substr($it['fecha'], 0, 16)) !!}</time>
													<strong class="ev-linea__titulo">{!! html_escape($it['titulo']) !!}</strong>
													<span class="badge badge-pill {!! $insignias[$it['cat']] !!} ev-cat ev-cat--{!! html_escape($it['cat']) !!}">{!! html_escape($categorias[$it['cat']]) !!}{{-- seguro: clase fija del arreglo $insignias --}}</span>
													{!! $monto($it['monto']) !!}
												</div>
												<div class="ev-linea__texto">{!! html_escape($it['texto']) !!}</div>
												<div class="ev-linea__meta small text-muted">
													{!! $it['usuario'] !== '' ? html_escape($it['usuario']).' · ' : '' !!}{!! $it['fuente'] === 'auditoria' ? 'Eventos' : 'Operación' !!}{!! $it['detalle'] !== '' ? ' · '.html_escape($it['detalle']) : '' !!}{{-- seguro: texto fijo + html_escape --}}
													@if ($it['clave'] !== '' && isset($detalles[$it['clave']]))
														<button type="button" class="btn btn-link btn-sm p-0 ev-ver" data-clave="{!! html_escape($it['clave']) !!}">Ver detalle</button>
													@endif
												</div>
											</li>
										@endforeach
									</ol>
									<p class="small text-muted ev-contrato__pie">{!! count($ct['linea']) !!} hechos ({!! html_escape($ct['eventos']) !!} eventos de auditoría). La historia anterior a la auditoría sale de las operaciones guardadas.</p>
								</section>
							@endforeach
						@endif
					</div>
				</div>
			</div>
		</div>
	</section>
	<!-- END Main section-->
	<!-- Detalle técnico de una operación (lo llena V_Script_Eventos desde #evDetalles) -->
	<div class="modal fade" id="modalCambios" tabindex="-1" role="dialog" aria-labelledby="modalCambiosTitulo" aria-hidden="true">
		<div class="modal-dialog modal-lg" role="document">
			<div class="modal-content">
				<div class="modal-header bg-primary text-white">
					<h5 class="modal-title" id="modalCambiosTitulo">Cambios</h5>
					<button type="button" class="close text-white" data-dismiss="modal" aria-label="Cerrar"><span aria-hidden="true">&times;</span></button>
				</div>
				<div class="modal-body ev-detalle" id="modalCambiosCuerpo"></div>
			</div>
		</div>
	</div>
	<script type="application/json" id="evDetalles">{!! json_encode(isset($detalles) ? $detalles : array(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR) !!}</script>
@endsection

@section('scripts')
	<script nonce="{!! csp_nonce() !!}">
		/*
		 * Eventos (admin/V_Eventos): búsqueda en la página, Excel e impresión con DataTables, y la
		 * ventana "Ver detalle" que arma el detalle técnico de una operación a partir del JSON
		 * #evDetalles (clave = petición, 'e<id>' o 'ev<id>'). Solo texto (.text): nada se inserta como HTML.
		 */
		$(document).ready(function() {
			var detalles = {};
			try {
				detalles = JSON.parse($('#evDetalles').text() || '{}') || {};
			} catch (e) {
				detalles = {};
			}
			//Tabla: búsqueda sobre la página cargada y exportación (una sola vez)
			if ($.fn.DataTable && $('#tblEventos').length && ! $.fn.DataTable.isDataTable('#tblEventos')) {
				$('#tblEventos').DataTable({
					paging     : false,
					ordering   : false,
					info       : true,
					autoWidth  : false,
					dom        : 'Bfrtip',
					language   : { "url": "{!! base_url() !!}assets/js/spanish.json" },
					columnDefs : [{ targets: -1, searchable: false }],
					buttons    : [
						{
							titleAttr     : 'Exportar a Excel',
							text          : '<i class="fas fa-file-excel"></i>',
							extend        : 'excelHtml5',
							title         : 'Eventos',
							filename      : 'Eventos',
							className     : 'btn btn-success',
							exportOptions : { columns : ':not(.ev-col-accion)' }
						},{
							titleAttr     : 'Imprimir',
							text          : '<i class="fa fa-lg fa-print"></i>',
							extend        : 'print',
							title         : 'Eventos',
							className     : 'btn btn-info',
							exportOptions : { columns : ':not(.ev-col-accion)' }
						}
					]
				});
			}
			//Ventana con el detalle: un bloque por evento técnico (tabla, operación, frase y campo / antes / después)
			$(document).on('click', '.ev-ver', function() {
				var d = detalles[$(this).data('clave')];
				var cuerpo = $('#modalCambiosCuerpo').empty();
				if ( ! d) {
					return;
				}
				$('#modalCambiosTitulo').text(d.titulo);
				if (d.origen || d.ip) {
					cuerpo.append($('<p class="small text-muted ev-detalle__origen">').text(
						(d.origen ? 'Origen: ' + d.origen : '') + (d.origen && d.ip ? ' · ' : '') + (d.ip ? 'IP: ' + d.ip : '')));
				}
				$.each(d.eventos || [], function(i, ev) {
					var bloque = $('<div class="ev-detalle__evento mb-3">');
					bloque.append($('<h6 class="ev-detalle__cabecera mb-1">')
						.append($('<span class="font-weight-bold">').text(ev.operacion + ' · ' + ev.tabla))
						.append($('<span class="d-block small text-muted">').text(ev.texto || '')));
					if (ev.filas && ev.filas.length) {
						var tabla = $('<table class="table table-sm table-bordered mb-0 ev-detalle__tabla">')
							.append('<thead><tr><th scope="col">Campo</th><th scope="col">Antes</th><th scope="col">Después</th></tr></thead>');
						var tb = $('<tbody>');
						$.each(ev.filas, function(j, f) {
							tb.append($('<tr>')
								.append($('<td class="font-weight-bold">').text(f[0]))
								.append($('<td>').text(f[1]))
								.append($('<td>').text(f[2])));
						});
						bloque.append($('<div class="table-responsive">').append(tabla.append(tb)));
					}
					cuerpo.append(bloque);
				});
				$('#modalCambios').modal('show');
			});
		});
	</script>
	</body>
</html>
@endsection
