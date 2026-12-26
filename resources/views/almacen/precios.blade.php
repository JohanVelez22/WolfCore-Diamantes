{{-- C_PreciosAlmacen::index: almacen/V_PreciosAlmacen y V_Script_PreciosAlmacen dentro del marco de CodeIgniter --}}
@extends('layouts.ci')

@section('contenido')
	@php /*
		 * Herramientas > Precios Almacén (permiso 91). Datos: C_PreciosAlmacen::index
		 * ($opciones grupos/subgrupos/kilatajes, $historial, $sedes en las que se puede cambiar y $propia).
		 * WCD-REQ-010 (D-23, no existe en CodeIgniter): varias sedes, rango de peso y artículos que se dejan por fuera.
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
					@if (count($sedes) > 1)
					<div class="card mb-3" id="preSedes" role="group" aria-labelledby="preSedesTitulo">
						<div class="card-header" id="preSedesTitulo"><i class="fa fa-store" aria-hidden="true"></i> ¿En qué sedes?</div>
						<div class="card-body">
							<div class="d-flex flex-wrap align-items-center mb-3 pre-atajos">
								<button type="button" class="btn btn-outline-primary btn-sm" data-sedes="todas"><i class="fa fa-check-double" aria-hidden="true"></i> Todas las sedes</button>
								@if (isset($sedes[$propia]))
								<button type="button" class="btn btn-outline-primary btn-sm" data-sedes="propia">Solo {{ $sedes[$propia]['corto'] }}, donde estoy</button>
								@endif
								<strong id="preSedesTexto" role="status"></strong>
							</div>
							<div class="pre-sedes">
								@foreach ($sedes as $id => $sede)
								<div class="custom-control custom-checkbox">
									<input type="checkbox" class="custom-control-input pre-sede" id="preSede{{ $id }}" value="{{ $id }}" data-corto="{{ $sede['corto'] }}" checked>
									<label class="custom-control-label" for="preSede{{ $id }}">{{ $sede['nombre'] }} <small class="text-muted">({{ $sede['articulos'] }} para venta)</small></label>
								</div>
								@endforeach
							</div>
						</div>
					</div>
					@endif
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
										<div class="col-md-6 mb-1">
											<label for="prePesoMin">Peso desde (gramos)</label>
											<input type="text" class="form-control" id="prePesoMin" name="pesoMin" inputmode="decimal" maxlength="9" placeholder="Ej.: 2" aria-describedby="ayudaPeso">
										</div>
										<div class="col-md-6 mb-1">
											<label for="prePesoMax">Peso hasta (gramos)</label>
											<input type="text" class="form-control" id="prePesoMax" name="pesoMax" inputmode="decimal" maxlength="9" placeholder="Ej.: 5,5" aria-describedby="ayudaPeso">
										</div>
										<small class="col-12 form-text text-muted" id="ayudaPeso">Vacío = cualquier peso. Con un rango, lo que no tiene peso registrado queda por fuera.</small>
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
						<p class="mb-3" id="vistaSedes"></p>
						<div class="alert alert-warning d-none" id="avisoMixtas"></div>
						<div class="d-flex flex-wrap align-items-center mb-3 pre-atajos">
							<span>Quite la marca de lo que no quiere cambiar.</span>
							<button type="button" class="btn btn-outline-primary btn-sm" id="btnMarcar">Marcar todos</button>
							<button type="button" class="btn btn-outline-primary btn-sm" id="btnDesmarcar">Quitar todos</button>
						</div>
						<div class="table-responsive">
							<table class="table table-hover w-100" id="tblVista">
								<thead>
									<tr>
										<th>Cambiar</th>
										<th>Sede</th>
										<th>Compra</th>
										<th>Artículo</th>
										<th class="text-right">Peso</th>
										<th class="text-right">Precio actual</th>
										<th class="text-right">Precio nuevo</th>
										<th>Resultado</th>
										<th class="text-right">Mínimo</th>
										<th class="text-right">Costo</th>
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
											<th>Sedes</th>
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
												<td>@if ($h->cuantas > 1)<strong>{{ $h->cuantas }} sedes</strong><small class="d-block text-muted">{{ $h->sedes }}</small>@else{{ $h->sedes }}@endif</td>
												<td class="pre-criterio"><small>{!! html_escape($h->ajuste_criterio) !!}</small>{!! $h->ajuste_bajo_costo === 't' ? ' <span class="badge badge-danger">Con precios bajo costo</span>' : '' !!}</td>
												<td class="text-right">{!! pesos($h->ajuste_articulos) !!}</td>
												<td class="text-right">{!! pesos($h->ajuste_total_antes) !!}</td>
												<td class="text-right">{!! pesos($h->ajuste_total_despues) !!}</td>
												<td>
													@if ($h->reversados > 0)
														<span class="badge badge-secondary">{{ $h->reversados < $h->cuantas ? 'Reversado en '.$h->reversados.' de '.$h->cuantas.' sedes' : 'Reversado' }}</span>
														<small class="d-block text-muted">{!! html_escape(substr($h->ajuste_reversa_fecha, 0, 16)) !!} · {!! html_escape($h->usuario_reversa ?: 'SISTEMA') !!}{!! $h->ajuste_reversa_omitidos ? ' · ' . (int) $h->ajuste_reversa_omitidos . ' omitidos' : '' !!}</small>
													@else
														<span class="badge badge-success">Aplicado</span>
													@endif
												</td>
												<td>
													@if ($h->reversables > 0)
														<button type="button" class="btn btn-warning btn-sm btn-reversar" data-id="{!! html_escape($h->ajuste_id) !!}" data-sedes="{{ $h->reversables }}"><i class="fa fa-rotate-left"></i> Reversar</button>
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
	<style nonce="{!! csp_nonce() !!}">
		.pre-atajos { gap: 8px 12px; }
		.pre-sedes { display: grid; grid-template-columns: repeat(auto-fill, minmax(250px, 1fr)); gap: 10px 18px; }
		.pre-sedes .custom-control-label { cursor: pointer; }
		#tblHistorial .pre-criterio { min-width: 260px; }
		#tblVista tr.pre-fuera td { opacity: .6; }
		#vistaResumen .h3 { white-space: nowrap; font-size: clamp(1.05rem, 5vw, 1.75rem); }
		#tblVista .pre-marca { width: 22px; height: 22px; cursor: pointer; }
	</style>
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
		var filas = [];      //lo que devolvió la vista previa
		var fuera = {};      //compra_id que se dejan por fuera
		var nombreSede = {};
		$('.pre-sede').each(function(){ nombreSede[this.value] = $(this).data('corto'); });

		function sedesElegidas() { return $('.pre-sede:checked').map(function(){ return this.value; }).get(); }
		function textoSedes() {
			var n = sedesElegidas().length, total = $('.pre-sede').length;
			$('#preSedesTexto').text(n === 0 ? 'Escoja al menos una sede' : n === total ? 'Todas: ' + total + ' sedes' : n + ' de ' + total + ' sedes');
		}

		function pesos(v) { return v === null || v === undefined ? '' : '$ ' + Math.round(v).toLocaleString('es-CO'); }
		function datos() {
			var d = {
				modo: $('input[name=modo]:checked').val(), valor: $('#preValor').val(), redondeo: $('#preRedondeo').val(),
				minimo: $('#preMinimo').is(':checked') ? '1' : '0', tipo: $('#preTipo').val(), origen: $('#preOrigen').val(),
				grupo: $('#preGrupo').val(), subgrupo: $('#preSubgrupo').val(), kilataje: $('#preKilataje').val(),
				desde: $('#preDesde').val(), hasta: $('#preHasta').val(),
				pesoMin: $('#prePesoMin').val(), pesoMax: $('#prePesoMax').val()
			};
			if ($('.pre-sede').length) d.sedes = sedesElegidas().join(',');
			return d;
		}
		function invalidar() {
			firma = null;
			$('#btnAplicar').prop('disabled', true);
			$('#cardVista').addClass('d-none');
		}
		$('#formPrecios').on('change input', 'input, select', invalidar);
		$('.pre-sede').on('change', textoSedes);
		$('[data-sedes]', '#preSedes').on('click', function(){
			var propia = $(this).data('sedes') === 'propia';
			$('.pre-sede').each(function(){ this.checked = !propia || this.value === '{!! (int) $propia !!}'; });
			textoSedes();
			invalidar();
		});
		textoSedes();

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
				filas = r.filas;
				fuera = {};
				//El precio es uno por compra: si trae artículos de otra categoría, la persona decide si la cambia
				var mixtas = $.grep(filas, function(f){ return f.estado === 'aplica' && f.mixta; });
				$.each(mixtas, function(i, f){ fuera[f.compra_id] = true; });
				$('#avisoMixtas').toggleClass('d-none', !mixtas.length).text((mixtas.length === 1 ? '1 compra tiene' : mixtas.length + ' compras tienen')
					+ ' también artículos de otra categoría. Como el precio es uno solo por compra, ' + (mixtas.length === 1 ? 'quedó sin marcar. Márquela si quiere cambiarla completa.' : 'quedaron sin marcar. Márquelas si quiere cambiarlas completas.'));
				$('#vistaCriterio').text(r.criterio);
				mostrarTabla();
				$('#preBajoCosto').prop('checked', false);
				resumir();
				$('#cardVista').removeClass('d-none');
			}).fail(function(){ swal('Error', 'No se pudo generar la vista previa.', 'error'); })
			  .always(function(){ boton.prop('disabled', false); });
		});

		//Las filas se dibujan por página (deferRender): con miles de artículos el navegador no se queda pegado
		function mostrarTabla() {
			if (tabla) { tabla.clear().rows.add(filas).draw(); return; }
			var dinero = function(v, tipo){ return tipo === 'display' ? pesos(v) : (v === null ? '' : v); };
			tabla = $('#tblVista').DataTable({ data: filas, deferRender: true, paging: true, pageLength: 50, order: [], autoWidth: false,
				language: { "url": urlBase + "assets/js/spanish.json" },
				columns: [
					{ data: null, className: 'text-center', render: function(f, tipo){
						if (f.estado !== 'aplica') return tipo === 'display' ? '—' : 2;
						return tipo === 'display' ? '<input type="checkbox" class="pre-marca" value="' + f.compra_id + '" aria-label="Cambiar la compra ' + f.numero + '">' : (fuera[f.compra_id] ? 1 : 0);
					} },
					{ data: null, render: function(f){ return escaparHtml(String(nombreSede[f.negocio] || '')); } },
					{ data: 'numero', render: function(v, tipo, f){ return tipo === 'display' ? v + ' <small class="text-muted">' + (f.tipo === 5 ? 'M' : '') + (f.rematado ? ' · rematado' : '') + '</small>' : v; } },
					{ data: null, render: function(f){ return escaparHtml(f.descripcion) + '<small class="d-block text-muted">' + escaparHtml(f.subgrupo || '') + '</small>'; } },
					{ data: 'peso', className: 'text-right', render: function(v, tipo){ return tipo === 'display' ? (v > 0 ? v.toLocaleString('es-CO') + ' g' : '—') : v; } },
					{ data: 'actual', className: 'text-right', render: dinero },
					{ data: 'nuevo', className: 'text-right font-weight-bold', render: function(v, tipo, f){
						return tipo !== 'display' ? v : pesos(v) + (f.actual > 0 && f.estado === 'aplica' ? ' <small>(' + ((v / f.actual - 1) * 100).toFixed(1).replace('.', ',') + ' %)</small>' : '');
					} },
					{ data: null, render: function(f){
						var t = textos[f.estado];
						return '<span class="pre-estado"><span class="badge badge-' + t[0] + '">' + t[1] + '</span></span>' + (f.bajo_costo ? ' <span class="badge badge-danger">Bajo costo</span>' : '')
							+ (f.mixta ? ' <span class="badge badge-warning">Con artículos de otra categoría</span>' : '');
					} },
					{ data: 'minimo', className: 'text-right', render: function(v, tipo, f){ return tipo !== 'display' ? (v === null ? '' : v) : pesos(v) + (f.minimo_nuevo !== v ? ' → ' + pesos(f.minimo_nuevo) : ''); } },
					{ data: 'costo', className: 'text-right', render: dinero }
				],
				createdRow: function(tr, f){
					$(tr).attr({ 'data-compra': f.compra_id, 'data-estado': f.estado }).toggleClass('table-danger', f.bajo_costo);
					pintar(tr);
				} });
		}
		//Deja la casilla, el color y el resultado de la fila como está en 'fuera'
		function pintar(tr) {
			var casilla = $(tr).find('.pre-marca')[0];
			if (!casilla) return;
			var si = !fuera[casilla.value];
			casilla.checked = si;
			$(tr).toggleClass('pre-fuera', !si).find('.pre-estado').html('<span class="badge badge-' + (si ? 'success">' + textos.aplica[1] : 'secondary">Sin marcar') + '</span>');
		}

		//Totales de lo que está marcado; se recalculan al marcar o quitar un artículo
		function resumir() {
			var s = { aplica: 0, antes: 0, despues: 0, bajo: 0, fuera: 0, sin_peso: 0, bajo_minimo: 0 }, sedes = {}, orden = [];
			$.each(filas, function(i, f){
				if (f.estado !== 'aplica') { if (s[f.estado] !== undefined) s[f.estado]++; return; }
				if (fuera[f.compra_id]) { s.fuera++; return; }
				s.aplica++; s.antes += f.actual; s.despues += f.nuevo; s.bajo += f.bajo_costo ? 1 : 0;
				if (!sedes[f.negocio]) { sedes[f.negocio] = 0; orden.push(f.negocio); }
				sedes[f.negocio]++;
			});
			$('#vistaResumen').html(
				'<div class="col-6 col-md-3"><div class="h3 mb-0" id="resAplica">' + s.aplica + '</div><small>de ' + filas.length + ' artículos cambian</small>'
				+ (s.fuera ? '<br><small id="resFuera">' + s.fuera + ' sin marcar</small>' : '') + '</div>'
				+ '<div class="col-6 col-md-3"><div class="h3 mb-0">' + pesos(s.antes) + '</div><small>total actual de los que cambian</small></div>'
				+ '<div class="col-6 col-md-3"><div class="h3 mb-0" id="resDespues">' + pesos(s.despues) + '</div><small>total nuevo</small></div>'
				+ '<div class="col-6 col-md-3"><div class="h3 mb-0' + (s.bajo ? ' text-danger' : '') + '" id="resBajoCosto">' + s.bajo + '</div><small>bajo el costo</small>'
				+ (s.sin_peso ? '<br><small>' + s.sin_peso + ' sin peso</small>' : '') + (s.bajo_minimo ? '<br><small>' + s.bajo_minimo + ' bajo el mínimo</small>' : '') + '</div>');
			orden.sort(function(a, b){ return $('#preSede' + a).index('.pre-sede') - $('#preSede' + b).index('.pre-sede'); });
			$('#vistaSedes').text(orden.length && $('.pre-sede').length ? 'Cambian en ' + (orden.length === 1 ? '1 sede: ' : orden.length + ' sedes: ')
				+ $.map(orden, function(n){ return nombreSede[n] + ' (' + sedes[n] + ')'; }).join(', ') : '');
			$('#grpBajoCosto').toggleClass('d-none', s.bajo === 0);
			if (s.bajo === 0) $('#preBajoCosto').prop('checked', false);
			$('#lblBajoCosto').text('Confirmo dejar ' + s.bajo + ' artículo(s) por debajo del costo');
			$('#btnAplicar').prop('disabled', s.aplica === 0);
		}
		//Al marcar uno más por debajo del costo hay que volver a confirmar
		$('#tblVista').on('change', '.pre-marca', function(){
			if (this.checked) delete fuera[this.value]; else fuera[this.value] = true;
			pintar($(this).closest('tr'));
			$('#preBajoCosto').prop('checked', false);
			resumir();
		});
		$('#btnMarcar, #btnDesmarcar').on('click', function(){
			var si = this.id === 'btnMarcar';
			fuera = {};
			if (!si) $.each(filas, function(i, f){ if (f.estado === 'aplica') fuera[f.compra_id] = true; });
			$.each(tabla.rows().nodes().toArray(), function(i, tr){ if (tr) pintar(tr); });
			$('#preBajoCosto').prop('checked', false);
			resumir();
		});

		$('#btnAplicar').on('click', function(){
			if (!firma) return;
			var n = $('#resAplica').text();
			if (!$('#grpBajoCosto').hasClass('d-none') && !$('#preBajoCosto').is(':checked')) {
				swal('Confirme', 'Hay artículos que quedarían por debajo del costo. Marque la confirmación o cambie el criterio.', 'warning');
				return;
			}
			swal({ title: '¿Aplicar el ajuste a ' + n + ' artículo(s)?', text: ($('#vistaSedes').text() ? $('#vistaSedes').text() + '.\n\n' : '') + $('#vistaCriterio').text() + '\n\nSe podrá reversar mientras sea el último ajuste.',
				icon: 'warning', buttons: { cancel: { text: 'Cancelar', visible: true }, confirm: { text: 'Sí, aplicar' } } })
			.then(function(si){
				if (!si) return;
				var boton = $('#btnAplicar').prop('disabled', true);
				var d = datos();
				d.firma = firma;
				d.excluir = Object.keys(fuera).join(',');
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

		$(document).on('click', '.btn-reversar', function(){
			var id = $(this).data('id'), sedes = Number($(this).data('sedes'));
			swal({ title: '¿Reversar el ajuste #' + id + (sedes > 1 ? ' en ' + sedes + ' sedes' : '') + '?', text: 'Los artículos que siguen para venta vuelven al precio y mínimo anteriores. Los vendidos o modificados después no cambian.',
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
