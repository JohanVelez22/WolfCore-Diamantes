{{-- C_Indicadores (referencia): gerencia/V_Indicadores y V_Script_Indicadores dentro del marco de CodeIgniter (sin modal de negocio, como el original) --}}
@extends('layouts.ci')

@section('contenido')
	@php /*
		 * Gerencia > Indicadores y Metas (permiso 114). Datos: C_Indicadores::index ($mes AAAA-MM, $metas vigentes,
		 * $nombres de los indicadores, $historial de metas). Las cifras las pide V_Script_Indicadores a
		 * indicadores_datos. Skin: dl-tablero, dl-seccion, dl-kpi, card, progress, table.
		 */
		$p = function ($v) { return $v === null ? '' : pesos((float) $v); }; @endphp
	<section class="section-container">
		<div class="content-wrapper dl-tablero">
			<div class="content-heading">
				<div>
					Indicadores y Metas
					<small>Cumplimiento del mes contra la meta y comparación con el mes anterior · fecha de trabajo <strong>{!! html_escape($fechaTrabajo) !!}</strong></small>
				</div>
			</div>
			<div class="container-fluid">
				<form class="card mb-3" id="formMes" autocomplete="off">
					<div class="card-body">
						<div class="form-row align-items-end">
							<div class="col-6 col-md-3 mb-2">
								<label for="indMes">Mes</label>
								<input type="month" class="form-control" id="indMes" name="mes" value="{!! html_escape($mes) !!}" required>
							</div>
							<div class="col-6 col-md-3 mb-2">
								<button type="submit" class="btn btn-primary"><i class="fa fa-magnifying-glass" aria-hidden="true"></i> Ver</button>
							</div>
							<div class="col-md-6 mb-2 text-md-right"><small class="text-muted" id="indCorte"></small></div>
						</div>
					</div>
				</form>

				<section class="dl-seccion" aria-labelledby="secInd">
					<h2 class="dl-seccion-titulo" id="secInd"><i class="fa fa-bullseye" aria-hidden="true"></i> Indicadores del mes</h2>
					<div class="row dl-kpis" id="indTarjetas"></div>
				</section>

				<div class="row">
					<div class="col-xl-6 mb-3"><div class="card h-100"><div class="card-header">Contratos nuevos (12 meses)</div>
						<div class="card-body"><div class="dl-carrusel-lienzo"><canvas id="grafIndContratos" role="img" aria-label="Contratos nuevos por mes"></canvas></div></div></div></div>
					<div class="col-xl-6 mb-3"><div class="card h-100"><div class="card-header">Ventas (12 meses)</div>
						<div class="card-body"><div class="dl-carrusel-lienzo"><canvas id="grafIndVentas" role="img" aria-label="Valor de las ventas por mes"></canvas></div></div></div></div>
				</div>

				<div class="row">
					<!-- Metas del mes -->
					<div class="col-xl-5 mb-3">
						<form class="card h-100" id="formMetas" autocomplete="off">
							<div class="card-header"><i class="fa fa-flag-checkered" aria-hidden="true"></i> Metas de <span id="metasMes">{!! html_escape($mes) !!}</span></div>
							<div class="card-body">
								<p class="small text-muted">Un mes sin meta propia usa la última meta anterior. Deje el campo vacío para quitar la meta propia del mes.</p>
								@foreach ($nombres as $clave => $d)
									<div class="form-group">
										<label for="meta-{!! html_escape($clave) !!}">{!! html_escape($d[0]) !!} {!! $d[1] === 'pct' ? '(%)' : ($d[1] === 'pesos' ? '($)' : '(cantidad)') !!}{!! $d[2] ? '' : ' · máximo aceptable' !!}</label>
										<input type="text" inputmode="decimal" class="form-control" id="meta-{!! html_escape($clave) !!}" name="meta[{!! html_escape($clave) !!}]" data-unidad="{!! html_escape($d[1]) !!}"
											value="{!! $metas[$clave] === null ? '' : ($d[1] === 'pct' ? str_replace('.', ',', (string) (float) $metas[$clave]) : $p($metas[$clave])) !!}{{-- seguro: número formateado --}}">
									</div>
								@endforeach
							</div>
							<div class="card-footer"><button type="submit" class="btn btn-primary" id="btnGuardarMetas"><i class="fa fa-floppy-disk" aria-hidden="true"></i> Guardar metas</button></div>
						</form>
					</div>
					<div class="col-xl-7 mb-3">
						<div class="card h-100">
							<div class="card-header"><i class="fa fa-clock-rotate-left" aria-hidden="true"></i> Metas registradas</div>
							<div class="card-body"><div class="table-responsive">
								<table class="table table-sm table-hover w-100" id="tblMetas">
									<thead><tr><th>Mes</th><th>Indicador</th><th class="text-right">Meta</th><th>Usuario</th><th>Actualizado</th></tr></thead>
									<tbody>
										@foreach ($historial as $h)@php($u = $nombres[$h->meta_clave][1])
											<tr><td>{!! html_escape($h->mes) !!}</td><td>{!! html_escape($nombres[$h->meta_clave][0]) !!}</td>
												<td class="text-right">{!! $u === 'pct' ? str_replace('.', ',', (string) (float) $h->meta_valor) . ' %' : ($u === 'pesos' ? '$ ' : '') . $p($h->meta_valor) !!}{{-- seguro: número formateado y unidad fija --}}</td>
												<td>{!! html_escape($h->usuario) !!}</td><td>{!! html_escape($h->actualizado) !!}</td></tr>
										@endforeach
									</tbody>
								</table>
							</div></div>
						</div>
					</div>
				</div>
			</div>
		</div>
	</section>
@endsection

@section('scripts')
<script src="{!! asset_v('assets/js/gerencia.js') !!}"></script>
<script nonce="{!! csp_nonce() !!}">
	/*
	 * Indicadores y Metas: pide indicadores_datos del mes elegido y dibuja una tarjeta por indicador
	 * (valor, meta, % de cumplimiento con barra y variación contra el mes anterior), la de
	 * vencimientos pendientes y los gráficos anuales; guarda las metas con metas_guardar.
	 */
	$(document).ready(function(){
		var graficos = {};
		function formato(u, v) { return v === null || v === undefined ? '—' : (u === 'pesos' ? Ger.pesos(v) : (u === 'pct' ? Ger.pct(v) : Ger.num(v))); }
		/* Tarjeta de un indicador: tono según cumplimiento (>= 100 bien, >= 80 atención, menos alerta) */
		function tarjeta(i) {
			var tono = i.cumple === null ? 'inverse' : (i.cumple ? 'success' : (i.cumplimiento >= 80 ? 'warning' : 'danger'));
			var ancho = i.cumplimiento === null ? 0 : Math.max(0, Math.min(100, i.cumplimiento));
			var barra = i.cumplimiento === null ? '' : '<div class="progress mt-2" role="progressbar" aria-label="Cumplimiento" aria-valuenow="' + ancho
				+ '" aria-valuemin="0" aria-valuemax="100"><div class="progress-bar bg-' + (tono === 'inverse' ? 'secondary' : tono) + '" data-ancho="' + ancho + '"></div></div>';
			var vari = i.variacion === null ? 'Mes anterior: ' + formato(i.unidad, i.anterior)
				: (i.variacion >= 0 ? '▲ ' : '▼ ') + Ger.pct(Math.abs(i.variacion)) + ' frente al mes anterior (' + formato(i.unidad, i.anterior) + ')';
			return '<div class="col-12 col-md-6 col-xl-4 d-flex"><article class="dl-kpi dl-kpi-listo" data-tono="' + tono + '" data-indicador="' + i.clave + '">'
				+ '<span class="dl-kpi-icono" aria-hidden="true"><i class="fa fa-bullseye"></i></span><div class="dl-kpi-cuerpo w-100">'
				+ '<h3 class="dl-kpi-titulo">' + Ger.e(i.nombre) + '</h3><p class="dl-kpi-valor">' + Ger.e(formato(i.unidad, i.valor)) + '</p>'
				+ '<p class="dl-kpi-pie">' + Ger.e(i.meta === null ? 'Sin meta' : 'Meta ' + formato(i.unidad, i.meta) + ' · cumplimiento ' + Ger.pct(i.cumplimiento)) + '</p>'
				+ barra + '<p class="dl-kpi-pie">' + Ger.e(vari) + '</p></div></article></div>';
		}
		function grafico(id, etiquetas, datos, etiqueta, pesos) {
			Ger.chart(function(Chart){
				if (graficos[id]) graficos[id].destroy();
				graficos[id] = new Chart(document.getElementById(id), { type: 'bar', data: { labels: etiquetas, datasets: [{ label: etiqueta, data: datos, backgroundColor: Ger.color(pesos ? 1 : 0) }] },
					options: { maintainAspectRatio: false, legend: { display: false }, scales: { yAxes: [{ ticks: { beginAtZero: true, callback: function(v){ return pesos ? Ger.pesos(v) : v; } } }] } } });
			});
		}
		function cargar() {
			Ger.json('indicadores_datos', { mes: $('#indMes').val() }).done(function(r){
				$('#indCorte').text('Medido hasta ' + r.corte + (r.en_curso ? ' (mes en curso; el mes anterior hasta ' + r.corte_anterior + ')' : '') + ' · ' + r.ms + ' ms');
				$('#indTarjetas').html(r.indicadores.map(tarjeta).join('')
					+ Ger.kpi('warning', 'fa fa-calendar-day', 'Vencimientos pendientes del mes', Ger.num(r.vencimientos.pendientes), Ger.pesos(r.vencimientos.capital) + ' en contratos que aún vencen este mes', 'col-12 col-md-6 col-xl-4', 'indVencimientos'));
				//Ancho de cada barra por el DOM (no con estilos en el HTML armado)
				$('#indTarjetas .progress-bar').each(function(){ this.style.width = $(this).data('ancho') + '%'; });
				grafico('grafIndContratos', r.serie.map(function(m){ return m.mes; }), r.serie.map(function(m){ return m.contratos; }), 'Contratos', false);
				grafico('grafIndVentas', r.serie.map(function(m){ return m.mes; }), r.serie.map(function(m){ return m.ventas_valor; }), 'Ventas', true);
				$('body').attr('data-indicadores', 'listo');
			}).fail(function(){ swal('Error', 'No se pudieron cargar los indicadores.', 'error'); });
		}
		$('#formMes').on('submit', function(e){ e.preventDefault(); location.href = base_url('indicadores?mes=' + encodeURIComponent($('#indMes').val())); });
		/* Puntos de miles en pesos y cantidades */
		$('#formMetas').on('input', 'input[data-unidad=pesos], input[data-unidad=cantidad]', function(){
			var d = this.value.replace(/\D/g, ''); this.value = d ? Number(d).toLocaleString('es-CO') : '';
		});
		$('#formMetas').on('submit', function(e){
			e.preventDefault();
			var boton = $('#btnGuardarMetas').prop('disabled', true);
			$.ajax({ type: 'post', url: base_url('metas_guardar'), dataType: 'json', data: $(this).serialize() + '&mes=' + encodeURIComponent($('#indMes').val()) })
			.done(function(r){ swal({ title: r.ok ? '¡Listo!' : 'Revise', text: r.mensaje, icon: r.ok ? 'success' : 'warning' }).then(function(){ if (r.ok) location.reload(); }); })
			.fail(function(){ swal('Error', 'No se pudieron guardar las metas.', 'error'); })
			.always(function(){ boton.prop('disabled', false); });
		});
		cargar();
	});
</script>
</body>

</html>
@endsection
