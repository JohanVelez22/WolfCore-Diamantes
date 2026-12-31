{{-- C_Avaluo (referencia): gerencia/V_Avaluo y V_Script_Avaluo dentro del marco de CodeIgniter (sin modal de negocio, como el original) --}}
@extends('layouts.ci')

@section('contenido')
	@php /*
		 * Gerencia > Avalúo de Joyas (permiso 111; editar precios: 112). Datos: C_Avaluo::index
		 * ($precios por pureza, $dolar, $referencias mediana histórica, $historial, $subgrupos, $puedeEditar).
		 * Componentes de la skin: dl-tablero/dl-seccion/dl-kpi, card, table, badge (docs/DISENO.md).
		 * La calculadora y el guardado los maneja V_Script_Avaluo.
		 */
		$p = function ($v) { return pesos((float) $v); }; @endphp
	<section class="section-container">
		<div class="content-wrapper dl-tablero">
			<div class="content-heading">
				<div>
					Avalúo de Joyas
					<small>Valor por gramo según la pureza, para contrato y compra directa · fecha de trabajo <strong>{!! html_escape($fechaTrabajo) !!}</strong></small>
				</div>
			</div>
			<div class="container-fluid">
				<div class="row">
					<!-- Tabla de precios por pureza -->
					<div class="col-xl-7 mb-3">
						<form class="card h-100" id="formPreciosOro" autocomplete="off">
							<div class="card-header d-flex justify-content-between align-items-center flex-wrap">
								<span><i class="fa fa-coins" aria-hidden="true"></i> Precios del oro por gramo</span>
								@if ( ! $puedeEditar)<span class="badge badge-secondary">Solo consulta</span>@endif
							</div>
							<div class="card-body">
								<div class="table-responsive">
									<table class="table table-hover w-100" id="tblPreciosOro">
										<thead>
											<tr>
												<th>Pureza</th>
												<th class="text-right">Contrato (CT)</th>
												<th class="text-right">Compra directa (CD)</th>
												<th class="text-right">Referencia 180 días</th>
											</tr>
										</thead>
										<tbody>
											@foreach ($precios as $f)@php($ref = $referencias[$f->pureza_id] ?? null)
												<tr data-pureza="{!! (int) $f->pureza_id !!}" data-codigo="{!! html_escape($f->pureza_codigo) !!}"
													data-contrato="{!! (float) $f->valor_contrato !!}" data-compra="{!! (float) $f->valor_compra !!}">
													<td>
														<strong>{!! html_escape($f->pureza_nombre) !!}</strong>
														<span class="badge badge-{!! $f->pureza_clase === 'PLATA' ? 'secondary' : 'yellow' !!}">{!! html_escape($f->pureza_clase) !!}</span>
														<small class="d-block text-muted">{!! html_escape($f->subgrupos ?: 'Sin subgrupos asignados') !!}</small>
													</td>
													@foreach (array('contrato', 'compra') as $campo)
														<td class="text-right">
															@if ($puedeEditar)
																<label class="sr-only" for="pr-{!! html_escape($campo) !!}-{!! (int) $f->pureza_id !!}">{!! html_escape($f->pureza_nombre . ' ' . $campo) !!}</label>
																<input type="text" inputmode="numeric" class="form-control form-control-sm text-right"
																	id="pr-{!! html_escape($campo) !!}-{!! (int) $f->pureza_id !!}" name="{!! html_escape($campo) !!}[{!! (int) $f->pureza_id !!}]"
																	value="{!! $p($f->{'valor_' . $campo}) !!}" data-campo="{!! html_escape($campo) !!}">
															@else
																{!! (float) $f->{'valor_' . $campo} > 0 ? '$ ' . $p($f->{'valor_' . $campo}) : '<span class="text-muted">sin valor</span>' !!}
															@endif
														</td>
													@endforeach
													<td class="text-right">
														<small class="text-muted">
															CT {!! $ref && $ref['contrato'] ? '$ ' . $p($ref['contrato']) . ' (' . (int) $ref['n_contrato'] . ')' : '—' !!}{{-- seguro: cifras de $p (pesos) y (int) --}}<br>
															CD {!! $ref && $ref['compra'] ? '$ ' . $p($ref['compra']) . ' (' . (int) $ref['n_compra'] . ')' : '—' !!}{{-- seguro: cifras de $p (pesos) y (int) --}}
														</small>
													</td>
												</tr>
											@endforeach
										</tbody>
									</table>
								</div>
								<small class="form-text text-muted">
									Referencia: mediana del valor por gramo pagado en los últimos 180 días (entre paréntesis, cuántos artículos).
									Valor 0 = sin precio: no se sugiere nada para esa pureza.
								</small>
								<div class="form-row mt-3">
									<div class="col-md-4 mb-2">
										<label for="prDolar">Dólar del día</label>
										<div class="input-group">
											<div class="input-group-prepend"><span class="input-group-text">$</span></div>
											<input type="text" inputmode="decimal" class="form-control" id="prDolar" name="dolar"
												value="{!! $dolar && (float) $dolar->valor > 0 ? number_format((float) $dolar->valor, \App\Support\Interfaz::nueva() && fmod((float) $dolar->valor, 1) === 0.0 ? 0 : 2, ',', '.') : '' !!}{{-- seguro: número formateado --}}"
												{!! $puedeEditar ? '' : 'readonly' !!} placeholder="Sin registrar">
										</div>
										<small class="form-text text-muted">{!! $dolar && $dolar->actualizado ? 'Actualizado ' . html_escape($dolar->actualizado) . ($dolar->usuario ? ' por ' . html_escape($dolar->usuario) : '') : '' !!}{{-- seguro: texto fijo + html_escape --}}</small>
									</div>
									@if ($puedeEditar)
										<div class="col-md-8 mb-2">
											<label for="prObservacion">Observación del cambio (opcional)</label>
											<input type="text" class="form-control" id="prObservacion" name="observacion" maxlength="200" placeholder="Ej.: ajuste por subida del oro internacional">
										</div>
									@endif
								</div>
							</div>
							@if ($puedeEditar)
								<div class="card-footer">
									<button type="submit" class="btn btn-primary" id="btnGuardarPrecios"><i class="fa fa-floppy-disk" aria-hidden="true"></i> Guardar precios</button>
								</div>
							@endif
						</form>
					</div>

					<!-- Calculadora -->
					<div class="col-xl-5 mb-3">
						<div class="card h-100">
							<div class="card-header"><i class="fa fa-calculator" aria-hidden="true"></i> Calculadora de avalúo</div>
							<div class="card-body">
								<div class="form-row">
									<div class="col-sm-6 mb-2">
										<label for="calPureza">Pureza</label>
										<select class="form-control" id="calPureza">
											@foreach ($precios as $f)
												<option value="{!! (int) $f->pureza_id !!}" {!! $f->pureza_codigo === '18K_NAL' ? 'selected' : '' !!}>{!! html_escape($f->pureza_nombre) !!}</option>
											@endforeach
										</select>
									</div>
									<div class="col-sm-3 col-6 mb-2">
										<label for="calPeso">Peso (g)</label>
										<input type="text" inputmode="decimal" class="form-control" id="calPeso" placeholder="0,00">
									</div>
									<div class="col-sm-3 col-6 mb-2">
										<label for="calPiedras">Descontar (g)</label>
										<input type="text" inputmode="decimal" class="form-control" id="calPiedras" placeholder="0,00" title="Peso de piedras, resortes o partes que no son metal">
									</div>
									<div class="col-12 mb-2">
										<label for="calDescripcion">Descripción (opcional)</label>
										<input type="text" class="form-control" id="calDescripcion" maxlength="80" placeholder="Ej.: cadena tejido lazo">
									</div>
								</div>
								<div class="row dl-kpis mt-2">
									<div class="col-6 d-flex"><article class="dl-kpi dl-kpi-listo" data-tono="primary">
										<span class="dl-kpi-icono" aria-hidden="true"><i class="fa fa-file-contract"></i></span>
										<div class="dl-kpi-cuerpo"><h3 class="dl-kpi-titulo">Contrato</h3>
											<p class="dl-kpi-valor" id="calContrato" aria-live="polite">$ 0</p>
											<p class="dl-kpi-pie" id="calContratoPie"></p></div></article></div>
									<div class="col-6 d-flex"><article class="dl-kpi dl-kpi-listo" data-tono="green">
										<span class="dl-kpi-icono" aria-hidden="true"><i class="fa fa-cart-arrow-down"></i></span>
										<div class="dl-kpi-cuerpo"><h3 class="dl-kpi-titulo">Compra directa</h3>
											<p class="dl-kpi-valor" id="calCompra" aria-live="polite">$ 0</p>
											<p class="dl-kpi-pie" id="calCompraPie"></p></div></article></div>
								</div>
								<div class="mt-3">
									<button type="button" class="btn btn-secondary btn-sm" id="btnCalAgregar"><i class="fa fa-plus" aria-hidden="true"></i> Agregar a la lista</button>
									<button type="button" class="btn btn-secondary btn-sm" id="btnCalLimpiar"><i class="fa fa-eraser" aria-hidden="true"></i> Limpiar lista</button>
								</div>
								<div class="table-responsive mt-2">
									<table class="table table-sm w-100" id="tblCalLista">
										<thead><tr><th>Artículo</th><th class="text-right">Peso neto</th><th class="text-right">Contrato</th><th class="text-right">Compra</th><th></th></tr></thead>
										<tbody></tbody>
										<tfoot><tr><th>Total</th><th class="text-right" id="calTotPeso">0 g</th><th class="text-right" id="calTotContrato">$ 0</th><th class="text-right" id="calTotCompra">$ 0</th><th></th></tr></tfoot>
									</table>
								</div>
								<small class="form-text text-muted">El valor sugerido es una ayuda: el avaluador decide el valor final del contrato.</small>
							</div>
						</div>
					</div>
				</div>

				<div class="row">
					<!-- Pureza de cada subgrupo -->
					<div class="col-xl-5 mb-3">
						<div class="card h-100">
							<div class="card-header"><i class="fa fa-object-group" aria-hidden="true"></i> Pureza de cada subgrupo de joyería</div>
							<div class="card-body">
								<p class="text-muted small">Con esta asignación la ayuda de compras y Precios Almacén saben qué valor por gramo usar para cada subgrupo.</p>
								<div class="table-responsive">
									<table class="table table-sm table-hover w-100" id="tblSubgrupos">
										<thead><tr><th>Subgrupo</th><th>Pureza</th></tr></thead>
										<tbody>
											@foreach ($subgrupos as $s)
												<tr data-subgrupo="{!! (int) $s->subgrupo_id !!}">
													<td>{!! html_escape($s->subgrupo_nombre) !!}{!! $s->subgrupo_estado === 'f' ? ' <span class="badge badge-secondary">inactivo</span>' : '' !!}</td>
													<td>
														<label class="sr-only" for="sg-{!! (int) $s->subgrupo_id !!}">Pureza de {!! html_escape($s->subgrupo_nombre) !!}</label>
														<select class="form-control form-control-sm sel-pureza-subgrupo" id="sg-{!! (int) $s->subgrupo_id !!}" {!! $puedeEditar ? '' : 'disabled' !!}>
															<option value="0">Sin pureza</option>
															@foreach ($precios as $f)
																<option value="{!! (int) $f->pureza_id !!}" {!! (int) $s->fk_pureza === (int) $f->pureza_id ? 'selected' : '' !!}>{!! html_escape($f->pureza_nombre) !!}</option>
															@endforeach
														</select>
													</td>
												</tr>
											@endforeach
										</tbody>
									</table>
								</div>
							</div>
						</div>
					</div>
					<!-- Historial de cambios -->
					<div class="col-xl-7 mb-3">
						<div class="card h-100">
							<div class="card-header"><i class="fa fa-clock-rotate-left" aria-hidden="true"></i> Historial de cambios de precios</div>
							<div class="card-body">
								<div class="table-responsive">
									<table class="table table-sm table-hover w-100" id="tblHistorialOro">
										<thead><tr><th>Fecha</th><th>Usuario</th><th>Concepto</th><th>Columna</th><th class="text-right">Antes</th><th class="text-right">Después</th><th>Observación</th></tr></thead>
										<tbody>
											@foreach ($historial as $h)
												<tr>
													<td class="text-nowrap">{!! html_escape($h->fecha) !!}</td>
													<td>{!! html_escape($h->usuario) !!}</td>
													<td>{!! html_escape($h->concepto) !!}</td>
													<td>{!! html_escape(array('CONTRATO' => 'Contrato', 'COMPRA' => 'Compra directa', 'DOLAR' => 'Dólar')[$h->campo]) !!}</td>
													<td class="text-right">{!! $h->valor_antes === null ? '—' : '$ ' . $p($h->valor_antes) !!}{{-- seguro: cifra de $p (pesos) --}}</td>
													<td class="text-right"><strong>$ {!! $p($h->valor_despues) !!}</strong></td>
													<td><small>{!! html_escape($h->observacion) !!}</small></td>
												</tr>
											@endforeach
										</tbody>
									</table>
								</div>
							</div>
						</div>
					</div>
				</div>
			</div>
		</div>
	</section>
@endsection

@section('scripts')
<script nonce="{!! csp_nonce() !!}">
	/*
	 * Avalúo de Joyas: calculadora (peso neto x valor por gramo de la pureza, en contrato y compra
	 * directa), lista de artículos con total, guardado de precios (precios_oro_guardar, permiso 112)
	 * y pureza de cada subgrupo (precios_oro_subgrupo). Los precios de la calculadora salen de los
	 * data-* de la tabla (valores guardados, no lo que se está escribiendo sin guardar).
	 */
	$(document).ready(function(){
		var urlBase = base_url();
		var lista = [];

		/* Número escrito con coma o punto decimal ("2,5" / "2.5") */
		function decimal(t) {
			t = String(t || '').replace(/\s/g, '');
			if (t.indexOf(',') >= 0) t = t.replace(/\./g, '').replace(',', '.');
			var v = parseFloat(t);
			return isFinite(v) && v > 0 ? v : 0;
		}
		function pesos(v) { return '$ ' + Math.round(v).toLocaleString('es-CO'); }
		function gramos(v) { return v.toLocaleString('es-CO', { maximumFractionDigits: 2 }) + ' g'; }

		/* Valor sugerido con la pureza y el peso neto actuales */
		function calcular() {
			var fila = $('#tblPreciosOro tr[data-pureza="' + $('#calPureza').val() + '"]');
			var ct = Number(fila.data('contrato')) || 0, cd = Number(fila.data('compra')) || 0;
			var neto = Math.max(0, decimal($('#calPeso').val()) - decimal($('#calPiedras').val()));
			var r = { pureza: $('#calPureza option:selected').text(), neto: Math.round(neto * 100) / 100,
				contrato: Math.round(neto * ct), compra: Math.round(neto * cd), ct: ct, cd: cd };
			$('#calContrato').text(ct ? pesos(r.contrato) : 'Sin precio');
			$('#calCompra').text(cd ? pesos(r.compra) : 'Sin precio');
			$('#calContratoPie').text(ct ? gramos(r.neto) + ' × ' + pesos(ct) : 'Registre el valor por gramo');
			$('#calCompraPie').text(cd ? gramos(r.neto) + ' × ' + pesos(cd) : 'Registre el valor por gramo');
			return r;
		}
		$('#calPureza, #calPeso, #calPiedras').on('input change', calcular);
		calcular();

		/* Lista de artículos del avalúo (solo en pantalla; no se guarda) */
		function pintarLista() {
			var filas = '', tp = 0, tc = 0, td = 0;
			$.each(lista, function(i, a){
				tp += a.neto; tc += a.contrato; td += a.compra;
				filas += '<tr><td>' + escaparHtml(a.descripcion || a.pureza) + ' <small class="text-muted">' + escaparHtml(a.pureza) + '</small></td>'
					+ '<td class="text-right">' + gramos(a.neto) + '</td><td class="text-right">' + pesos(a.contrato) + '</td>'
					+ '<td class="text-right">' + pesos(a.compra) + '</td>'
					+ '<td><button type="button" class="btn btn-secondary btn-sm btn-quitar" data-i="' + i + '" aria-label="Quitar"><i class="fa fa-xmark" aria-hidden="true"></i></button></td></tr>';
			});
			$('#tblCalLista tbody').html(filas);
			$('#calTotPeso').text(gramos(Math.round(tp * 100) / 100));
			$('#calTotContrato').text(pesos(tc));
			$('#calTotCompra').text(pesos(td));
		}
		$('#btnCalAgregar').on('click', function(){
			var r = calcular();
			if (r.neto <= 0) { swal('Peso', 'Escriba el peso del artículo (mayor que lo que se descuenta).', 'warning'); return; }
			r.descripcion = $('#calDescripcion').val();
			lista.push(r);
			pintarLista();
			$('#calPeso, #calPiedras, #calDescripcion').val('');
			calcular();
			$('#calPeso').trigger('focus');
		});
		$('#tblCalLista').on('click', '.btn-quitar', function(){ lista.splice(Number($(this).data('i')), 1); pintarLista(); });
		$('#btnCalLimpiar').on('click', function(){ lista = []; pintarLista(); });

		/* Puntos de miles mientras escribe en los precios */
		$('#formPreciosOro').on('input', 'input[data-campo]', function(){
			var d = this.value.replace(/\D/g, '');
			this.value = d ? Number(d).toLocaleString('es-CO') : '';
		});

@if (\App\Support\Interfaz::nueva())
		/* WCD-UX-044 · El dólar también lleva punto de mil mientras se escribe; los centavos van con coma (el punto del teclado numérico vale como coma) */
		$('#prDolar').on('input', function(e){
			var tipo = (e.originalEvent || e).inputType || '', t = this.value, desdeElFinal = t.length - this.selectionStart;
			if (/^insert/.test(tipo) && t.indexOf(',') < 0 && (/\d\.$/.test(t) || /^\D*\d+\.\d{1,2}$/.test(t))) { t = t.replace(/\.(\d*)$/, ',$1'); }
			var partes = t.split(','), entero = partes[0].replace(/\D/g, '');
			this.value = (entero ? Number(entero).toLocaleString('es-CO') : (partes.length > 1 ? '0' : '')) + (partes.length > 1 ? ',' + partes.slice(1).join('').replace(/\D/g, '').slice(0, 2) : '');
			var lugar = Math.max(0, this.value.length - desdeElFinal);
			this.setSelectionRange(lugar, lugar);
		});

@endif
		/* Guardar precios y dólar (solo lo que cambió queda en el historial) */
		$('#formPreciosOro').on('submit', function(e){
			e.preventDefault();
			if (!$('#btnGuardarPrecios').length) return;
			var boton = $('#btnGuardarPrecios').prop('disabled', true);
			$.ajax({ type: 'post', url: urlBase + 'precios_oro_guardar', dataType: 'json', data: $(this).serialize() })
			.done(function(r){
				swal({ title: r.ok ? '¡Listo!' : 'Revise los datos', text: r.mensaje, icon: r.ok ? 'success' : 'warning' })
					.then(function(){ if (r.ok && r.cambios) location.reload(); });
			}).fail(function(){ swal('Error', 'No se pudieron guardar los precios.', 'error'); })
			  .always(function(){ boton.prop('disabled', false); });
		});

		/* Pureza de un subgrupo: se guarda al elegirla */
		$('#tblSubgrupos').on('change', '.sel-pureza-subgrupo', function(){
			var sel = $(this);
			$.ajax({ type: 'post', url: urlBase + 'precios_oro_subgrupo', dataType: 'json',
				data: { subgrupo: sel.closest('tr').data('subgrupo'), pureza: sel.val() } })
			.done(function(r){ swal({ title: r.ok ? 'Guardado' : 'No se guardó', text: r.mensaje, icon: r.ok ? 'success' : 'warning', timer: r.ok ? 1500 : null }); })
			.fail(function(){ swal('Error', 'No se pudo guardar la pureza del subgrupo.', 'error'); });
		});

		if ($.fn.DataTable) {
			$('#tblHistorialOro').DataTable({ order: [], pageLength: 10, language: { url: urlBase + 'assets/js/spanish.json' },
				dom: 'Bfrtip', buttons: [{ extend: 'excelHtml5', text: 'Excel', title: 'Historial de precios del oro' }] });
		}
	});
</script>
</body>

</html>
@endsection
