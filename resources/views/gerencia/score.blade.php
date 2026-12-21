{{-- C_Score (referencia): gerencia/V_Score y V_Script_Score dentro del marco de CodeIgniter (sin modal de negocio, como el original) --}}
@extends('layouts.ci')

@section('contenido')
	@php /*
		 * Gerencia > Score de Clientes (permiso 115). Datos: C_Score::index ($resumen, $segmentos).
		 * El ranking lo pide V_Script_Score a score_lista (100 por página). Skin: dl-tablero, dl-kpi, card, table, badge.
		 */
		$n = function ($v) { return pesos((float) $v); }; @endphp
	<section class="section-container">
		<div class="content-wrapper dl-tablero">
			<div class="content-heading">
				<div>
					Score de Clientes
					<small>Puntaje de 0 a 1000 según el comportamiento de cada cliente · último cálculo <strong id="scoreCalculado">{!! html_escape($resumen->calculado ?: 'nunca') !!}</strong></small>
				</div>
			</div>
			<div class="container-fluid">
				<section class="dl-seccion" aria-labelledby="secScoreRes">
					<h2 class="dl-seccion-titulo" id="secScoreRes"><i class="fa fa-ranking-star" aria-hidden="true"></i> Resumen</h2>
					<div class="row dl-kpis">
						<div class="col-6 col-lg-3 d-flex"><article class="dl-kpi dl-kpi-listo" data-tono="primary"><span class="dl-kpi-icono" aria-hidden="true"><i class="fa fa-users"></i></span>
							<div class="dl-kpi-cuerpo"><h3 class="dl-kpi-titulo">Clientes</h3><p class="dl-kpi-valor" id="scoreClientes">{!! $n($resumen->clientes) !!}</p>
							<p class="dl-kpi-pie">Promedio {!! $n($resumen->promedio) !!} · máx. {!! $n($resumen->maximo) !!} · mín. {!! $n($resumen->minimo) !!}</p></div></article></div>
						@foreach ($segmentos as $k => $s)
							@php if ($k === 'BAJO') continue; @endphp
							<div class="col-6 col-lg-3 d-flex"><article class="dl-kpi dl-kpi-listo" data-tono="{!! html_escape($s[1]) !!}"><span class="dl-kpi-icono" aria-hidden="true"><i class="fa fa-shield-halved"></i></span>
								<div class="dl-kpi-cuerpo"><h3 class="dl-kpi-titulo">{!! html_escape($s[0]) !!}</h3><p class="dl-kpi-valor" id="scoreSeg{!! html_escape($k) !!}">{!! $n($resumen->{strtolower($k) . '_n'}) !!}</p>
								<p class="dl-kpi-pie">{!! html_escape($s[2]) !!}{!! $k === 'MINIMO' ? ' · riesgo bajo (650-799): ' . $n($resumen->bajo_n) : '';/* seguro: texto fijo + cifra de $n (pesos) */ !!}</p></div></article></div>
						@endforeach
					</div>
				</section>

				<div class="card mb-3">
					<div class="card-header d-flex flex-wrap justify-content-between align-items-center">
						<span><i class="fa fa-list-ol" aria-hidden="true"></i> Ranking</span>
						<span>
							<a class="btn btn-secondary btn-sm" id="btnScoreExcel" href="#" data-base="{!! base_url('score_exportar') !!}"><i class="fa fa-file-excel" aria-hidden="true"></i> Excel</a>
							<button type="button" class="btn btn-primary btn-sm" id="btnRecalcular"><i class="fa fa-rotate" aria-hidden="true"></i> Recalcular</button>
						</span>
					</div>
					<div class="card-body">
						<form class="form-row align-items-end" id="formScore" autocomplete="off">
							<div class="col-md-4 mb-2"><label for="scQ">Cédula o nombre</label><input type="search" class="form-control" id="scQ" name="q" minlength="3" placeholder="Mínimo 3 caracteres"></div>
							<div class="col-6 col-md-2 mb-2"><label for="scSegmento">Riesgo</label>
								<select class="form-control" id="scSegmento" name="segmento"><option value="">Todos</option>
									@foreach ($segmentos as $k => $s)<option value="{!! html_escape($k) !!}">{!! html_escape($s[0]) !!}</option>@endforeach
								</select></div>
							<div class="col-6 col-md-2 mb-2"><label for="scMin">Mín. contratos</label><input type="number" min="0" class="form-control" id="scMin" name="min_contratos" value="0"></div>
							<div class="col-6 col-md-2 mb-2"><label for="scOrden">Orden</label>
								<select class="form-control" id="scOrden" name="orden"><option value="mayor">Mayor score</option><option value="menor">Menor score</option>
									<option value="capital">Mayor capital</option><option value="contratos">Más contratos</option></select></div>
							<div class="col-6 col-md-2 mb-2"><button type="submit" class="btn btn-primary w-100"><i class="fa fa-filter" aria-hidden="true"></i> Filtrar</button></div>
						</form>
						<div class="table-responsive"><table class="table table-sm table-hover w-100" id="tblScore"></table></div>
						<div class="d-flex justify-content-between align-items-center flex-wrap">
							<small class="text-muted" id="scoreInfo" aria-live="polite"></small>
							<div class="btn-group" role="group" aria-label="Páginas">
								<button type="button" class="btn btn-secondary btn-sm" id="scAnt">Anterior</button>
								<button type="button" class="btn btn-secondary btn-sm" id="scSig">Siguiente</button>
							</div>
						</div>
					</div>
				</div>

				<div class="card mb-3">
					<div class="card-header"><i class="fa fa-scale-unbalanced" aria-hidden="true"></i> Cómo se calcula</div>
					<div class="card-body small">
						<p>Se parte de <strong>500 puntos</strong> y se suma o resta según los contratos del cliente en este negocio (los cerrados son los retirados más los perdidos):</p>
						<ul class="mb-2">
							<li>Retiros a tiempo (retroventa hasta el vencimiento): hasta <strong>+300</strong> en proporción a los contratos cerrados.</li>
							<li>Retiros tarde (después del vencimiento): hasta <strong>+100</strong> en proporción.</li>
							<li>Contratos perdidos (rematados o retirados por vencidos): hasta <strong>−450</strong> en proporción.</li>
							<li>Renovaciones: <strong>+5</strong> por prórroga (máximo +80). Antigüedad: <strong>+15</strong> por año desde el primer contrato (máximo +90).</li>
							<li>Capital histórico: <strong>+20</strong> desde $1 millón, <strong>+40</strong> desde $5 millones, <strong>+60</strong> desde $20 millones.</li>
							<li>Separados cumplidos: <strong>+20</strong> cada uno (máximo +60); cancelados: <strong>−20</strong> cada uno (máximo −60).</li>
							<li>Contratos vencidos hoy sin resolver: <strong>−60</strong> cada uno (máximo −180).</li>
						</ul>
						<p class="mb-0">Resultado entre 0 y 1000. Riesgo mínimo 800 o más, bajo 650 a 799, medio 450 a 649, alto menos de 450. El puntaje se guarda al recalcular; un cliente nuevo se calcula al vuelo al consultarlo.</p>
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
	 * Score de Clientes: ranking paginado (score_lista, 100 por página) con filtros, exportar a Excel
	 * con los mismos filtros (score_exportar) y recalcular (score_recalcular, recarga la página).
	 */
	$(document).ready(function(){
		var pagina = 1, total = 0;
		var seg = { MINIMO: ['success', 'Mínimo'], BAJO: ['green', 'Bajo'], MEDIO: ['warning', 'Medio'], ALTO: ['danger', 'Alto'] };
		function filtros() { return { q: $('#scQ').val(), segmento: $('#scSegmento').val(), min_contratos: $('#scMin').val(), orden: $('#scOrden').val() }; }
		function cargar() {
			Ger.json('score_lista', $.extend({ pagina: pagina }, filtros())).done(function(r){
				total = r.total;
				$('#tblScore').html(Ger.tabla([
					{ t: '#', f: function(f){ return (pagina - 1) * r.por_pagina + r.filas.indexOf(f) + 1; } },
					{ t: 'Cliente', html: 1, f: function(f){ return '<a href="' + base_url('ficha_cliente?cedula=' + encodeURIComponent(f.cedula)) + '" title="Ficha del cliente">' + Ger.e(f.cliente) + '</a> <small class="text-muted">' + Ger.e(f.cedula) + '</small>'; } }, { t: 'Teléfono', k: 'telefono' },
					{ t: 'Score', html: 1, d: 1, f: function(f){ var s = seg[f.segmento]; return '<span class="badge badge-' + s[0] + '">' + Ger.e(f.score) + ' · ' + s[1] + '</span>'; } },
					{ t: 'Contratos', k: 'contratos', d: 1, fmt: 'num' }, { t: 'A tiempo', k: 'retiros_tiempo', d: 1, fmt: 'num' }, { t: 'Tarde', k: 'retiros_tarde', d: 1, fmt: 'num' },
					{ t: 'Perdidos', k: 'perdidos', d: 1, fmt: 'num' }, { t: 'Vigentes', k: 'vigentes', d: 1, fmt: 'num' }, { t: 'Vencidos', k: 'vencidos', d: 1, fmt: 'num' },
					{ t: 'Prórrogas', k: 'prorrogas', d: 1, fmt: 'num' }, { t: 'Separados', d: 1, f: function(f){ return f.separados_ok + ' / ' + f.separados_cancel + ' canc.'; } },
					{ t: 'Capital', k: 'capital', d: 1, fmt: 'pesos' }, { t: 'Desde', k: 'primer_contrato' }], r.filas));
				var desde = total ? (pagina - 1) * r.por_pagina + 1 : 0;
				$('#scoreInfo').text(Ger.num(desde) + ' a ' + Ger.num(Math.min(total, pagina * r.por_pagina)) + ' de ' + Ger.num(total) + ' clientes · ' + r.ms + ' ms');
				$('#scAnt').prop('disabled', pagina <= 1);
				$('#scSig').prop('disabled', pagina * r.por_pagina >= total);
				$('#btnScoreExcel').attr('href', $('#btnScoreExcel').data('base') + '?' + $.param(filtros()));
				$('body').attr('data-score', 'listo');
			}).fail(function(){ swal('Error', 'No se pudo cargar el ranking.', 'error'); });
		}
		$('#formScore').on('submit', function(e){ e.preventDefault(); pagina = 1; cargar(); });
		$('#scAnt').on('click', function(){ if (pagina > 1) { pagina--; cargar(); } });
		$('#scSig').on('click', function(){ pagina++; cargar(); });
		$('#btnRecalcular').on('click', function(){
			var b = $(this).prop('disabled', true);
			$.ajax({ type: 'post', url: base_url('score_recalcular'), dataType: 'json' })
			.done(function(r){ swal({ title: '¡Listo!', text: r.mensaje, icon: 'success' }).then(function(){ location.reload(); }); })
			.fail(function(){ swal('Error', 'No se pudo recalcular.', 'error'); b.prop('disabled', false); });
		});
		cargar();
	});
</script>
</body>

</html>
@endsection
