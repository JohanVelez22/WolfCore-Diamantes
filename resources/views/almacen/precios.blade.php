{{-- C_PreciosAlmacen::index: almacen/V_PreciosAlmacen y V_Script_PreciosAlmacen dentro del marco de CodeIgniter --}}
@extends('layouts.ci')

@section('contenido')
	@php /*
		 * Herramientas > Precios Almacén (permiso 91). Datos: C_PreciosAlmacen::index
		 * ($opciones grupos/subgrupos/kilatajes, $historial, $ultimo ajuste aplicado).
		 */; @endphp
	<section class="section-container">
		<div class="content-wrapper">
			<div class="content-heading">
				<div>
					Precios Almacén
					<small>Valor de venta de lo que es del negocio (compras directas y rematados) según el precio del oro</small>
				</div>
			</div>
			<div class="container-fluid">
				<div class="alert alert-info">
					<i class="fa fa-circle-info"></i>
					Solo cambia artículos <strong>PARA VENTA</strong> de compra directa y directa mayor (incluye lo rematado). Nunca contratos vigentes, vencidos sin rematar, separados, vendidos ni dados de baja.
				</div>
				<form id="formPrecios" autocomplete="off">
					<div class="row">
						<div class="col-lg-6">
							<div class="card mb-3">
								<div class="card-header"><i class="fa fa-filter"></i> ¿Qué artículos?</div>
								<div class="card-body">
									<div class="form-row">
										<div class="col-md-6 mb-3">
											<label for="preTipo">Tipo de compra</label>
											<select class="form-control" id="preTipo" name="tipo">
												<option value="">Ambas</option>
												<option value="2">Compra directa</option>
												<option value="5">Compra directa mayor</option>
											</select>
										</div>
										<div class="col-md-6 mb-3">
											<label for="preOrigen">Origen</label>
											<select class="form-control" id="preOrigen" name="origen">
												<option value="">Todos</option>
												<option value="directa">Compra directa (sin remate)</option>
												<option value="remate">Rematados al almacén</option>
											</select>
										</div>
										<div class="col-md-6 mb-3">
											<label for="preGrupo">Grupo</label>
											<select class="form-control" id="preGrupo" name="grupo">
												<option value="">Todos</option>
												@foreach ($opciones['grupos'] as $id => $nombre)
													<option value="{!! html_escape($id) !!}">{!! html_escape($nombre) !!}</option>
												@endforeach
											</select>
										</div>
										<div class="col-md-6 mb-3">
											<label for="preSubgrupo">Subgrupo</label>
											<select class="form-control" id="preSubgrupo" name="subgrupo">
												<option value="">Todos</option>
												@foreach ($opciones['subgrupos'] as $s)
													<option value="{!! html_escape($s->subgrupo_id) !!}" data-grupo="{!! (int) $s->grupo_id !!}">{!! html_escape($s->subgrupo_nombre) !!} ({!! html_escape($s->cantidad) !!})</option>
												@endforeach
											</select>
										</div>
										<div class="col-md-4 mb-3">
											<label for="preKilataje">Kilataje</label>
											<select class="form-control" id="preKilataje" name="kilataje">
												<option value="">Todos</option>
												@foreach ($opciones['kilatajes'] as $k)
													<option value="{!! html_escape($k) !!}">{!! html_escape($k) !!}K</option>
												@endforeach
											</select>
										</div>
										<div class="col-md-4 mb-3">
											<label for="preDesde">Comprado desde</label>
											<input type="date" class="form-control" id="preDesde" name="desde">
										</div>
										<div class="col-md-4 mb-3">
											<label for="preHasta">Hasta</label>
											<input type="date" class="form-control" id="preHasta" name="hasta">
										</div>
									</div>
								</div>
							</div>
						</div>
						<div class="col-lg-6">
							<div class="card mb-3">
								<div class="card-header"><i class="fa fa-coins"></i> ¿Cómo cambia el precio?</div>
								<div class="card-body">
									<div class="form-group">
										<div class="custom-control custom-radio custom-control-inline">
											<input type="radio" class="custom-control-input" name="modo" value="PORCENTAJE" id="preModoPct" checked>
											<label class="custom-control-label" for="preModoPct">Por porcentaje</label>
										</div>
										<div class="custom-control custom-radio custom-control-inline">
											<input type="radio" class="custom-control-input" name="modo" value="GRAMO" id="preModoGramo">
											<label class="custom-control-label" for="preModoGramo">Por valor del gramo de oro</label>
										</div>
									</div>
									<div class="form-row">
										<div class="col-md-6 mb-3">
											<label for="preValor" id="lblValor">Porcentaje (+ sube, − baja)</label>
											<div class="input-group">
												<div class="input-group-prepend"><span class="input-group-text" id="preValorIcono">%</span></div>
												<input type="text" class="form-control" id="preValor" name="valor" inputmode="decimal" required>
											</div>
											<small class="form-text text-muted" id="ayudaValor">Entre −50 y 100. Ej.: 5 sube 5 %, −3 baja 3 %.</small>
										</div>
										<div class="col-md-6 mb-3">
											<label for="preRedondeo">Redondear a</label>
											<select class="form-control" id="preRedondeo" name="redondeo">
												<option value="1">$1</option>
												<option value="100">$100</option>
												<option value="500">$500</option>
												<option value="1000" selected>$1.000</option>
											</select>
										</div>
										<div class="col-md-12 mb-1">
											<div class="custom-control custom-switch">
												<input type="checkbox" class="custom-control-input" id="preMinimo" checked>
												<label class="custom-control-label" for="preMinimo">Cambiar también el mínimo de venta en la misma proporción</label>
											</div>
											<small class="form-text text-muted">Si no, el mínimo se mantiene y no se baja ningún precio por debajo de él (la venta lo exige).</small>
										</div>
									</div>
								</div>
								<div class="card-footer">
									<button type="submit" class="btn btn-primary" id="btnVista"><i class="fa fa-eye"></i> Vista previa</button>
								</div>
							</div>
						</div>
					</div>
				</form>

				<!-- Vista previa -->
				<div class="card mb-3 d-none" id="cardVista">
					<div class="card-header bg-primary text-white"><strong><i class="fa fa-table"></i> Vista previa</strong> <small id="vistaCriterio"></small></div>
					<div class="card-body">
						<div class="row mb-3" id="vistaResumen"></div>
						<div class="table-responsive">
							<table class="table table-hover w-100" id="tblVista">
								<thead>
									<tr>
										<th>Compra</th>
										<th>Artículo</th>
										<th>Subgrupo</th>
										<th class="text-right">Peso</th>
										<th class="text-right">Costo</th>
										<th class="text-right">Precio actual</th>
										<th class="text-right">Precio nuevo</th>
										<th class="text-right">Mínimo</th>
										<th>Resultado</th>
									</tr>
								</thead>
								<tbody></tbody>
							</table>
						</div>
					</div>
					<div class="card-footer">
						<div class="custom-control custom-checkbox mb-2 d-none" id="grpBajoCosto">
							<input type="checkbox" class="custom-control-input" id="preBajoCosto">
							<label class="custom-control-label text-danger" for="preBajoCosto" id="lblBajoCosto">Confirmo dejar artículos por debajo del costo</label>
						</div>
						<button type="button" class="btn btn-success" id="btnAplicar" disabled><i class="fa fa-check"></i> Aplicar ajuste</button>
					</div>
				</div>

				<!-- Historial -->
				<div class="card mb-3">
					<div class="card-header"><i class="fa fa-clock-rotate-left"></i> Historial de ajustes</div>
					<div class="card-body">
						@if ( ! $historial)
							<p class="text-muted mb-0">Aún no se han hecho ajustes de precios.</p>
						@else
							<div class="table-responsive">
								<table class="table table-hover w-100" id="tblHistorial">
									<thead>
										<tr>
											<th>#</th>
											<th>Fecha</th>
											<th>Usuario</th>
											<th>Criterio</th>
											<th class="text-right">Artículos</th>
											<th class="text-right">Total antes</th>
											<th class="text-right">Total después</th>
											<th>Estado</th>
											<th></th>
										</tr>
									</thead>
									<tbody>
										@foreach ($historial as $h)
											<tr data-id="{!! html_escape($h->ajuste_id) !!}">
												<td>{!! html_escape($h->ajuste_id) !!}</td>
												<td class="text-nowrap">{!! html_escape(substr($h->ajuste_fecha, 0, 16)) !!}</td>
												<td>{!! html_escape($h->usuario ?: 'SISTEMA') !!}</td>
												<td><small>{!! html_escape($h->ajuste_criterio) !!}</small>{!! $h->ajuste_bajo_costo === 't' ? ' <span class="badge badge-danger">Con precios bajo costo</span>' : '' !!}</td>
												<td class="text-right">{!! pesos($h->ajuste_articulos) !!}</td>
												<td class="text-right">{!! pesos($h->ajuste_total_antes) !!}</td>
												<td class="text-right">{!! pesos($h->ajuste_total_despues) !!}</td>
												<td>
													@if ($h->ajuste_estado === 'REVERSADO')
														<span class="badge badge-secondary">Reversado</span>
														<small class="d-block text-muted">{!! html_escape(substr($h->ajuste_reversa_fecha, 0, 16)) !!} · {!! html_escape($h->usuario_reversa ?: 'SISTEMA') !!}{!! $h->ajuste_reversa_omitidos ? ' · ' . (int) $h->ajuste_reversa_omitidos . ' omitidos' : '' !!}</small>
													@else
														<span class="badge badge-success">Aplicado</span>
													@endif
												</td>
												<td>
													@if ($ultimo && $ultimo->ajuste_id == $h->ajuste_id)
														<button type="button" class="btn btn-warning btn-sm" id="btnReversar" data-id="{!! html_escape($h->ajuste_id) !!}"><i class="fa fa-rotate-left"></i> Reversar</button>
													@endif
												</td>
											</tr>
										@endforeach
									</tbody>
								</table>
							</div>
						@endif
					</div>
				</div>
			</div>
		</div>
	</section>
@endsection

@section('scripts')
<script nonce="{!! csp_nonce() !!}">
	/*
	 * Precios Almacén: vista previa (precios_almacen_vista), aplicar con la firma de la vista
	 * previa (precios_almacen_aplicar) y reversar el último ajuste (precios_almacen_reversar).
	 * Cualquier cambio en el formulario invalida la vista previa (hay que generarla de nuevo).
	 */
	$(document).ready(function(){
		var urlBase = base_url();
		var firma = null;
		var tabla = null;

		function pesos(v) { return v === null || v === undefined ? '' : '$ ' + Math.round(v).toLocaleString('es-CO'); }
		function datos() {
			return {
				modo: $('input[name=modo]:checked').val(), valor: $('#preValor').val(), redondeo: $('#preRedondeo').val(),
				minimo: $('#preMinimo').is(':checked') ? '1' : '0', tipo: $('#preTipo').val(), origen: $('#preOrigen').val(),
				grupo: $('#preGrupo').val(), subgrupo: $('#preSubgrupo').val(), kilataje: $('#preKilataje').val(),
				desde: $('#preDesde').val(), hasta: $('#preHasta').val()
			};
		}
		function invalidar() {
			firma = null;
			$('#btnAplicar').prop('disabled', true);
			$('#cardVista').addClass('d-none');
		}
		$('#formPrecios').on('change input', 'input, select', invalidar);

		//Etiquetas según el modo
		$('input[name=modo]').on('change', function(){
			var gramo = this.value === 'GRAMO';
			$('#lblValor').text(gramo ? 'Valor de venta por gramo' : 'Porcentaje (+ sube, − baja)');
			$('#preValorIcono').text(gramo ? '$' : '%');
			$('#ayudaValor').text(gramo ? 'Precio nuevo = peso registrado del artículo × este valor. Los artículos sin peso no cambian.'
				: 'Entre −50 y 100. Ej.: 5 sube 5 %, −3 baja 3 %.');
		});
		//Subgrupos del grupo elegido
		$('#preGrupo').on('change', function(){
			var g = this.value;
			$('#preSubgrupo option[data-grupo]').each(function(){ $(this).prop('hidden', g !== '' && String($(this).data('grupo')) !== g); });
			if ($('#preSubgrupo option:selected').prop('hidden')) $('#preSubgrupo').val('');
		});

		var textos = { aplica: ['success', 'Cambia'], sin_cambio: ['secondary', 'Sin cambio'], sin_peso: ['warning', 'Sin peso: no cambia'],
			bajo_minimo: ['warning', 'Quedaría bajo el mínimo: no cambia'] };

		$('#formPrecios').on('submit', function(e){
			e.preventDefault();
			var boton = $('#btnVista').prop('disabled', true);
			$.ajax({ type: 'post', url: urlBase + 'precios_almacen_vista', dataType: 'json', data: datos() })
			.done(function(r){
				if (!r.ok) { swal('Revise los datos', r.mensaje, 'warning'); return; }
				firma = r.firma;
				var s = r.resumen;
				$('#vistaCriterio').text(r.criterio);
				$('#vistaResumen').html(
					'<div class="col-6 col-md-3"><div class="h3 mb-0" id="resAplica">' + s.aplica + '</div><small>de ' + s.total + ' artículos cambian</small></div>'
					+ '<div class="col-6 col-md-3"><div class="h3 mb-0">' + pesos(s.total_antes) + '</div><small>total actual de los que cambian</small></div>'
					+ '<div class="col-6 col-md-3"><div class="h3 mb-0">' + pesos(s.total_despues) + '</div><small>total nuevo</small></div>'
					+ '<div class="col-6 col-md-3"><div class="h3 mb-0' + (s.bajo_costo ? ' text-danger' : '') + '" id="resBajoCosto">' + s.bajo_costo + '</div><small>bajo el costo</small>'
					+ (s.sin_peso ? '<br><small>' + s.sin_peso + ' sin peso</small>' : '') + (s.bajo_minimo ? '<br><small>' + s.bajo_minimo + ' bajo el mínimo</small>' : '') + '</div>');
				if (tabla) { tabla.destroy(); }
				var filas = '';
				$.each(r.filas, function(i, f){
					var t = textos[f.estado];
					var variacion = f.actual > 0 && f.estado === 'aplica' ? ' <small>(' + ((f.nuevo / f.actual - 1) * 100).toFixed(1) + ' %)</small>' : '';
					filas += '<tr data-compra="' + f.compra_id + '" data-estado="' + f.estado + '"' + (f.bajo_costo ? ' class="table-danger"' : '') + '>'
						+ '<td>' + f.numero + ' <small class="text-muted">' + (f.tipo === 5 ? 'M' : '') + (f.rematado ? ' · rematado' : '') + '</small></td>'
						+ '<td>' + escaparHtml(f.descripcion) + '</td><td>' + escaparHtml(f.subgrupo || '') + '</td>'
						+ '<td class="text-right">' + (f.peso > 0 ? f.peso.toLocaleString('es-CO') + ' g' : '—') + '</td>'
						+ '<td class="text-right">' + pesos(f.costo) + '</td><td class="text-right">' + pesos(f.actual) + '</td>'
						+ '<td class="text-right font-weight-bold">' + pesos(f.nuevo) + variacion + '</td>'
						+ '<td class="text-right">' + pesos(f.minimo) + (f.minimo_nuevo !== f.minimo ? ' → ' + pesos(f.minimo_nuevo) : '') + '</td>'
						+ '<td><span class="badge badge-' + t[0] + '">' + t[1] + '</span>' + (f.bajo_costo ? ' <span class="badge badge-danger">Bajo costo</span>' : '') + '</td></tr>';
				});
				$('#tblVista tbody').html(filas);
				if ($.fn.DataTable) {
					tabla = $('#tblVista').DataTable({ paging: true, pageLength: 50, order: [], language: { "url": urlBase + "assets/js/spanish.json" } });
				}
				$('#grpBajoCosto').toggleClass('d-none', s.bajo_costo === 0);
				$('#preBajoCosto').prop('checked', false);
				$('#lblBajoCosto').text('Confirmo dejar ' + s.bajo_costo + ' artículo(s) por debajo del costo');
				$('#btnAplicar').prop('disabled', s.aplica === 0);
				$('#cardVista').removeClass('d-none');
			}).fail(function(){ swal('Error', 'No se pudo generar la vista previa.', 'error'); })
			  .always(function(){ boton.prop('disabled', false); });
		});

		$('#btnAplicar').on('click', function(){
			if (!firma) return;
			var n = $('#resAplica').text();
			if (!$('#grpBajoCosto').hasClass('d-none') && !$('#preBajoCosto').is(':checked')) {
				swal('Confirme', 'Hay artículos que quedarían por debajo del costo. Marque la confirmación o cambie el criterio.', 'warning');
				return;
			}
			swal({ title: '¿Aplicar el ajuste a ' + n + ' artículo(s)?', text: $('#vistaCriterio').text() + '\n\nSe podrá reversar mientras sea el último ajuste.',
				icon: 'warning', buttons: { cancel: { text: 'Cancelar', visible: true }, confirm: { text: 'Sí, aplicar' } } })
			.then(function(si){
				if (!si) return;
				var boton = $('#btnAplicar').prop('disabled', true);
				var d = datos();
				d.firma = firma;
				d.bajoCosto = $('#preBajoCosto').is(':checked') ? '1' : '0';
				$.ajax({ type: 'post', url: urlBase + 'precios_almacen_aplicar', dataType: 'json', data: d })
				.done(function(r){
					if (r.ok) {
						swal({ title: '¡Listo!', text: r.mensaje, icon: 'success' }).then(function(){ location.reload(); });
					} else {
						swal('No se aplicó', r.mensaje, 'warning');
						boton.prop('disabled', false);
					}
				}).fail(function(){ swal('Error', 'No se pudo aplicar; no se cambió ningún precio.', 'error'); boton.prop('disabled', false); });
			});
		});

		$('#btnReversar').on('click', function(){
			var id = $(this).data('id');
			swal({ title: '¿Reversar el ajuste #' + id + '?', text: 'Los artículos que siguen para venta vuelven al precio y mínimo anteriores. Los vendidos o modificados después no cambian.',
				icon: 'warning', dangerMode: true, buttons: { cancel: { text: 'Cancelar', visible: true }, confirm: { text: 'Sí, reversar' } } })
			.then(function(si){
				if (!si) return;
				$.ajax({ type: 'post', url: urlBase + 'precios_almacen_reversar', dataType: 'json', data: { id: id } })
				.done(function(r){
					swal({ title: r.ok ? '¡Listo!' : 'No se reversó', text: r.mensaje, icon: r.ok ? 'success' : 'warning' })
						.then(function(){ if (r.ok) location.reload(); });
				}).fail(function(){ swal('Error', 'No se pudo reversar.', 'error'); });
			});
		});
	});
</script>
<!-- Ronda 7: el ajuste por gramo puede tomar el valor de la tabla de precios del oro -->
<script src="{!! asset_v('assets/js/precios-oro-almacen.js') !!}" defer></script>
</body>

</html>
@endsection
