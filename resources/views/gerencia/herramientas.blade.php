{{-- C_Gerencia (referencia): gerencia/V_Gerencia y V_Script_Gerencia dentro del marco de CodeIgniter (sin modal de negocio, como el original) --}}
@extends('layouts.ci')

@section('contenido')
	@php /*
		 * Gerencia > Herramientas Gerenciales (permiso 113). Datos: C_Gerencia::index ($periodo, $fechaTrabajo).
		 * Las cifras de cada pestaña las pide V_Script_Gerencia a gerencia_datos (JSON) al abrir la pestaña
		 * o al cambiar el período. Componentes de la skin: dl-tablero, dl-seccion, dl-kpi, nav-tabs, card, table, badge.
		 */; @endphp
	<section class="section-container">
		<div class="content-wrapper dl-tablero">
			<div class="content-heading">
				<div>
					Herramientas Gerenciales
					<small>Resumen ejecutivo, análisis de 12 meses, rankings y operación por usuario · fecha de trabajo <strong>{!! html_escape($fechaTrabajo) !!}</strong></small>
				</div>
			</div>
			<div class="container-fluid">
				<!-- Filtro de período -->
				<form class="card mb-3" id="formPeriodo" autocomplete="off">
					<div class="card-body">
						<div class="form-row align-items-end">
							<div class="col-6 col-md-2 mb-2">
								<label for="gerDesde">Desde</label>
								<input type="date" class="form-control" id="gerDesde" name="desde" value="{!! html_escape($periodo['desde']) !!}" required>
							</div>
							<div class="col-6 col-md-2 mb-2">
								<label for="gerHasta">Hasta</label>
								<input type="date" class="form-control" id="gerHasta" name="hasta" value="{!! html_escape($periodo['hasta']) !!}" required>
							</div>
							<div class="col-md-5 mb-2">
								<div class="btn-group flex-wrap" role="group" aria-label="Períodos rápidos">
									<button type="button" class="btn btn-secondary btn-sm" data-rapido="mes">Este mes</button>
									<button type="button" class="btn btn-secondary btn-sm" data-rapido="anterior">Mes anterior</button>
									<button type="button" class="btn btn-secondary btn-sm" data-rapido="trimestre">Últimos 3 meses</button>
									<button type="button" class="btn btn-secondary btn-sm" data-rapido="anio">Este año</button>
								</div>
							</div>
							<div class="col-md-3 mb-2 text-md-right">
								<button type="submit" class="btn btn-primary" id="btnConsultar"><i class="fa fa-magnifying-glass" aria-hidden="true"></i> Consultar</button>
								<a class="btn btn-secondary" id="btnExcel" href="#" data-base="{!! base_url('gerencia_exportar') !!}"><i class="fa fa-file-excel" aria-hidden="true"></i> Excel</a>
								<a class="btn btn-secondary" id="btnPdf" href="#" target="_blank" rel="noopener" data-base="{!! base_url('gerencia_pdf') !!}"><i class="fa fa-file-pdf" aria-hidden="true"></i> PDF</a>
							</div>
						</div>
						<small class="text-muted" id="gerComparado"></small>
					</div>
				</form>

				<ul class="nav nav-tabs" role="tablist" id="gerPestanas">
					<li class="nav-item"><a class="nav-link active" data-toggle="tab" href="#tabResumen" role="tab" data-pestana="resumen">Resumen ejecutivo</a></li>
					<li class="nav-item"><a class="nav-link" data-toggle="tab" href="#tabTemporal" role="tab" data-pestana="temporal">Análisis temporal</a></li>
					<li class="nav-item"><a class="nav-link" data-toggle="tab" href="#tabRankings" role="tab" data-pestana="rankings">Rankings</a></li>
					<li class="nav-item"><a class="nav-link" data-toggle="tab" href="#tabOperacional" role="tab" data-pestana="operacional">Operacional</a></li>
				</ul>
				<div class="tab-content">
					<!-- Resumen ejecutivo -->
					<div class="tab-pane fade show active" id="tabResumen" role="tabpanel">
						<section class="dl-seccion" aria-labelledby="secInsight">
							<h2 class="dl-seccion-titulo" id="secInsight"><i class="fa fa-lightbulb" aria-hidden="true"></i> Resumen automático</h2>
							<div class="card"><div class="card-body"><ul class="list-unstyled mb-0" id="gerInsights"><li class="text-muted">Cargando…</li></ul></div></div>
						</section>
						<section class="dl-seccion" aria-labelledby="secBalance">
							<h2 class="dl-seccion-titulo" id="secBalance"><i class="fa fa-scale-balanced" aria-hidden="true"></i> Balance de capital y tasas</h2>
							<div class="row dl-kpis" id="gerKpis"></div>
						</section>
						<section class="dl-seccion" aria-labelledby="secVencer">
							<h2 class="dl-seccion-titulo" id="secVencer"><i class="fa fa-calendar-week" aria-hidden="true"></i> Contratos próximos a vencer (desde la fecha de trabajo)</h2>
							<div class="row dl-kpis" id="gerVencer"></div>
						</section>
						<section class="dl-seccion" aria-labelledby="secClases">
							<h2 class="dl-seccion-titulo" id="secClases"><i class="fa fa-layer-group" aria-hidden="true"></i> Por clase</h2>
							<div class="row" id="gerClases"></div>
						</section>
					</div>
					<!-- Análisis temporal -->
					<div class="tab-pane fade" id="tabTemporal" role="tabpanel">
						<div class="row">
							<div class="col-xl-6 mb-3"><div class="card h-100"><div class="card-header">Contratos nuevos y retiros por mes</div>
								<div class="card-body"><div class="dl-carrusel-lienzo"><canvas id="grafCantidades" role="img" aria-label="Contratos nuevos, retiros y perdidos por mes"></canvas></div></div></div></div>
							<div class="col-xl-6 mb-3"><div class="card h-100"><div class="card-header">Capital prestado y recuperado por mes</div>
								<div class="card-body"><div class="dl-carrusel-lienzo"><canvas id="grafCapital" role="img" aria-label="Capital prestado y recuperado por mes"></canvas></div></div></div></div>
							<div class="col-xl-6 mb-3"><div class="card h-100"><div class="card-header">Tasa de retiro (%)</div>
								<div class="card-body"><div class="dl-carrusel-lienzo"><canvas id="grafTasa" role="img" aria-label="Tasa de retiro por mes"></canvas></div></div></div></div>
							<div class="col-xl-6 mb-3"><div class="card h-100"><div class="card-header">Ventas y prórrogas por mes</div>
								<div class="card-body"><div class="dl-carrusel-lienzo"><canvas id="grafIngresos" role="img" aria-label="Valor de ventas y prórrogas por mes"></canvas></div></div></div></div>
						</div>
						<div class="card mb-3"><div class="card-body"><div class="table-responsive"><table class="table table-sm table-hover w-100" id="tblSerie"></table></div></div></div>
					</div>
					<!-- Rankings -->
					<div class="tab-pane fade" id="tabRankings" role="tabpanel">
						<div class="row">
							<div class="col-xl-6 mb-3"><div class="card h-100"><div class="card-header"><i class="fa fa-users" aria-hidden="true"></i> Clientes por capital de contratos nuevos</div>
								<div class="card-body"><div class="table-responsive"><table class="table table-sm table-hover w-100" id="tblRkClientes"></table></div></div></div></div>
							<div class="col-xl-6 mb-3"><div class="card h-100"><div class="card-header"><i class="fa fa-user-tie" aria-hidden="true"></i> Avaluadores</div>
								<div class="card-body"><div class="table-responsive"><table class="table table-sm table-hover w-100" id="tblRkAvaluadores"></table></div></div></div></div>
							<div class="col-12 mb-3"><div class="card"><div class="card-header"><i class="fa fa-object-group" aria-hidden="true"></i> Artículos por subgrupo (contratos nuevos)</div>
								<div class="card-body"><div class="table-responsive"><table class="table table-sm table-hover w-100" id="tblRkSubgrupos"></table></div></div></div></div>
						</div>
					</div>
					<!-- Operacional -->
					<div class="tab-pane fade" id="tabOperacional" role="tabpanel">
						<div class="card mb-3"><div class="card-header"><i class="fa fa-user-clock" aria-hidden="true"></i> Operación por usuario (cajero)</div>
							<div class="card-body"><div class="table-responsive"><table class="table table-sm table-hover w-100" id="tblOperacional"></table></div></div></div>
					</div>
				</div>
				<small class="text-muted d-block mb-3" id="gerTiempos" aria-live="polite"></small>
			</div>
		</div>
	</section>
@endsection

@section('scripts')
<script src="{!! asset_v('assets/js/gerencia.js') !!}"></script>
<script nonce="{!! csp_nonce() !!}">
	/*
	 * Herramientas Gerenciales: pide cada pestaña a gerencia_datos con el período del filtro, la
	 * dibuja (tarjetas, tablas por clase, gráficos de Chart.js, rankings, operacional) y arma los
	 * enlaces de Excel y PDF con el mismo período. Una pestaña se vuelve a pedir solo si cambió el período.
	 */
	$(document).ready(function(){
		var cargadas = {};
		var graficos = {};
		var clases = { ORO: 'Oro', PLATA: 'Plata', VARIOS: 'Varios', VEHICULOS: 'Vehículos' };

		function periodo() { return { desde: $('#gerDesde').val(), hasta: $('#gerHasta').val() }; }
		/* Enlaces de exportación con el período elegido */
		function enlaces() {
			var q = $.param(periodo());
			$('#btnExcel').attr('href', $('#btnExcel').data('base') + '?' + q);
			$('#btnPdf').attr('href', $('#btnPdf').data('base') + '?' + q);
		}
		function tiempos(t) {
			var partes = [];
			$.each(t || {}, function(k, v){ if (k !== 'total') partes.push(k.replace(/_/g, ' ') + ' ' + v + ' ms'); });
			$('#gerTiempos').text('Consultas: ' + partes.join(' · ') + (t && t.total ? ' · total ' + t.total + ' ms' : ''));
		}

		/* ---------------------------------------------------------- Resumen ejecutivo */
		function pintarResumen(r) {
			$('#gerComparado').text('Comparado con ' + r.periodo.ant_desde + ' a ' + r.periodo.ant_hasta + '.');
			$('#gerInsights').html(r.insights.map(function(i){
				return '<li class="mb-2"><span class="badge badge-' + i.tono + ' mr-2">' + ({ success: 'Bien', warning: 'Atención', danger: 'Alerta', info: 'Dato' }[i.tono] || '')
					+ '</span>' + Ger.e(i.texto) + '</li>';
			}).join(''));
			var a = r.actual, b = a.balance;
			$('#gerKpis').html(
				Ger.kpi('primary', 'fa fa-hand-holding-dollar', 'Prestado (contratos nuevos)', Ger.pesos(b.prestado), Ger.num((a.totales.contratos || {}).n) + ' contratos')
				+ Ger.kpi('success', 'fa fa-rotate-left', 'Recuperado (retiros)', Ger.pesos(b.recuperado), Ger.num((a.totales.retiros || {}).n) + ' retiros')
				+ Ger.kpi('danger', 'fa fa-store', 'Pasó al almacén (perdidos)', Ger.pesos(b.a_almacen), Ger.num((a.totales.perdidos || {}).n) + ' contratos')
				+ Ger.kpi(b.neto >= 0 ? 'green' : 'warning', 'fa fa-scale-balanced', 'Variación neta del capital', Ger.pesos(b.neto), 'Ingresos ' + Ger.pesos(b.ingresos))
				+ Ger.kpi(r.calificacion.tono === 'green' ? 'green' : r.calificacion.tono, 'fa fa-medal', 'Tasa de retiro', Ger.pct(a.tasa_retiro),
					'Calificación: ' + r.calificacion.texto + ' · anterior ' + Ger.pct(r.anterior.tasa_retiro), 'col-6 col-lg-3', 'kpiTasaRetiro')
				+ Ger.kpi('warning', 'fa fa-triangle-exclamation', 'Tasa de pérdida', Ger.pct(a.tasa_perdida), 'anterior ' + Ger.pct(r.anterior.tasa_perdida))
				+ Ger.kpi('info', 'fa fa-sync-alt', 'Prórrogas', Ger.pesos((a.totales.prorrogas || {}).valor), Ger.num((a.totales.prorrogas || {}).n) + ' · ' + Ger.num((a.totales.prorrogas || {}).meses) + ' meses')
				+ Ger.kpi('purple', 'fa fa-shopping-cart', 'Ventas', Ger.pesos((a.totales.ventas || {}).valor), Ger.num((a.totales.ventas || {}).n) + ' ventas · utilidad ' + Ger.pesos((a.totales.ventas || {}).utilidad)));
			var c = r.cartera;
			$('#gerVencer').html(
				Ger.kpi('danger', 'fa fa-fire', 'Urgentes 0-7 días', Ger.num(c.d7), Ger.pesos(c.d7_valor), 'col-6 col-lg-3', 'kpiD7')
				+ Ger.kpi('warning', 'fa fa-bell', 'Alerta 8-15 días', Ger.num(c.d15), Ger.pesos(c.d15_valor), 'col-6 col-lg-3', 'kpiD15')
				+ Ger.kpi('info', 'fa fa-calendar', 'Preventivo 16-30 días', Ger.num(c.d30), Ger.pesos(c.d30_valor), 'col-6 col-lg-3', 'kpiD30')
				+ Ger.kpi('inverse', 'fa fa-calendar-xmark', 'Vencidos sin resolver', Ger.num(c.vencidos), Ger.pesos(c.vencidos_valor) + ' de ' + Ger.pesos(c.capital) + ' vigente', 'col-6 col-lg-3', 'kpiVencidos'));
			var defs = {
				contratos: ['Contratos nuevos', [{ t: 'Cantidad', k: 'n', d: 1, fmt: 'num' }, { t: 'Valor', k: 'valor', d: 1, fmt: 'pesos' }, { t: 'Peso', k: 'peso', d: 1, fmt: 'g' }]],
				ventas: ['Ventas', [{ t: 'Cantidad', k: 'n', d: 1, fmt: 'num' }, { t: 'Valor', k: 'valor', d: 1, fmt: 'pesos' }, { t: 'Utilidad', k: 'utilidad', d: 1, fmt: 'pesos' }, { t: 'Peso', k: 'peso', d: 1, fmt: 'g' }]],
				retiros: ['Retiros (retroventas)', [{ t: 'Cantidad', k: 'n', d: 1, fmt: 'num' }, { t: 'Capital', k: 'capital', d: 1, fmt: 'pesos' }, { t: 'Utilidad', k: 'utilidad', d: 1, fmt: 'pesos' }, { t: 'Total', k: 'valor', d: 1, fmt: 'pesos' }, { t: 'Peso', k: 'peso', d: 1, fmt: 'g' }]],
				prorrogas: ['Prórrogas', [{ t: 'Cantidad', k: 'n', d: 1, fmt: 'num' }, { t: 'Valor', k: 'valor', d: 1, fmt: 'pesos' }, { t: 'Meses', k: 'meses', d: 1, fmt: 'num' }, { t: 'Peso', k: 'peso', d: 1, fmt: 'g' }]],
				perdidos: ['Perdidos (remate o desuso)', [{ t: 'Cantidad', k: 'n', d: 1, fmt: 'num' }, { t: 'Capital', k: 'capital', d: 1, fmt: 'pesos' }, { t: 'Peso', k: 'peso', d: 1, fmt: 'g' }]]
			};
			var html = '';
			$.each(defs, function(t, d){
				var filas = [];
				$.each(clases, function(k, nombre){ var f = (a.clases[t] || {})[k]; if (f) filas.push($.extend({ clase: nombre }, f)); });
				html += '<div class="col-xl-6 mb-3"><div class="card h-100"><div class="card-header">' + Ger.e(d[0]) + '</div><div class="card-body"><div class="table-responsive">'
					+ '<table class="table table-sm table-hover w-100" id="tblClase-' + t + '">' + Ger.tabla([{ t: 'Clase', k: 'clase' }].concat(d[1]), filas, filas.length ? a.totales[t] : null)
					+ '</table></div></div></div></div>';
			});
			$('#gerClases').html(html);
		}

		/* ---------------------------------------------------------- Análisis temporal */
		function grafico(id, tipo, etiquetas, series, opciones) {
			Ger.chart(function(Chart){
				if (graficos[id]) graficos[id].destroy();
				graficos[id] = new Chart(document.getElementById(id), { type: tipo, data: { labels: etiquetas, datasets: series.map(function(s, i){
					return $.extend({ backgroundColor: Ger.color(i), borderColor: Ger.color(i), fill: false, lineTension: 0.2 }, s);
				}) }, options: $.extend(true, { maintainAspectRatio: false, legend: { position: 'bottom' } }, opciones || {}) });
			});
		}
		function pintarTemporal(r) {
			var s = r.serie, meses = s.map(function(m){ return m.mes; });
			var miles = { scales: { yAxes: [{ ticks: { beginAtZero: true, callback: function(v){ return Ger.pesos(v); } } }] },
				tooltips: { callbacks: { label: function(t, d){ return d.datasets[t.datasetIndex].label + ': ' + Ger.pesos(t.yLabel); } } } };
			grafico('grafCantidades', 'bar', meses, [{ label: 'Contratos nuevos', data: s.map(function(m){ return m.contratos; }) },
				{ label: 'Retiros', data: s.map(function(m){ return m.retiros; }) }, { label: 'Perdidos', data: s.map(function(m){ return m.perdidos; }) }],
				{ scales: { yAxes: [{ ticks: { beginAtZero: true } }] } });
			grafico('grafCapital', 'line', meses, [{ label: 'Capital prestado', data: s.map(function(m){ return m.capital; }) },
				{ label: 'Capital recuperado', data: s.map(function(m){ return m.retiros_capital; }) }], miles);
			grafico('grafTasa', 'line', meses, [{ label: 'Tasa de retiro %', data: s.map(function(m){ return m.tasa_retiro; }) }],
				{ scales: { yAxes: [{ ticks: { suggestedMin: 0, suggestedMax: 100 } }] } });
			grafico('grafIngresos', 'bar', meses, [{ label: 'Ventas', data: s.map(function(m){ return m.ventas_valor; }) },
				{ label: 'Prórrogas', data: s.map(function(m){ return m.prorrogas_valor; }) }, { label: 'Utilidad de retiros', data: s.map(function(m){ return m.utilidad; }) }], miles);
			$('#tblSerie').html(Ger.tabla([{ t: 'Mes', k: 'mes' }, { t: 'Contratos', k: 'contratos', d: 1, fmt: 'num' }, { t: 'Capital', k: 'capital', d: 1, fmt: 'pesos' },
				{ t: 'Retiros', k: 'retiros', d: 1, fmt: 'num' }, { t: 'Capital retirado', k: 'retiros_capital', d: 1, fmt: 'pesos' }, { t: 'Utilidad', k: 'utilidad', d: 1, fmt: 'pesos' },
				{ t: 'Perdidos', k: 'perdidos', d: 1, fmt: 'num' }, { t: 'Tasa retiro', k: 'tasa_retiro', d: 1, fmt: 'pct' }, { t: 'Ventas', k: 'ventas_valor', d: 1, fmt: 'pesos' },
				{ t: 'Prórrogas', k: 'prorrogas_valor', d: 1, fmt: 'pesos' }], s));
		}

		/* ---------------------------------------------------------- Rankings y operacional */
		var riesgo = { MINIMO: ['success', 'Mínimo'], BAJO: ['green', 'Bajo'], MEDIO: ['warning', 'Medio'], ALTO: ['danger', 'Alto'] };
		function pintarRankings(r) {
			$('#tblRkClientes').html(Ger.tabla([{ t: '#', f: function(f){ return r.clientes.indexOf(f) + 1; } }, { t: 'Cliente', f: function(f){ return f.cliente + ' (' + f.cedula + ')'; } },
				{ t: 'Contratos', k: 'contratos', d: 1, fmt: 'num' }, { t: 'Capital', k: 'capital', d: 1, fmt: 'pesos' },
				{ t: 'Score', html: 1, f: function(f){ var s = riesgo[f.segmento]; return f.score === null ? '—' : '<span class="badge badge-' + s[0] + '">' + Ger.e(f.score) + ' · ' + s[1] + '</span>'; } }], r.clientes));
			$('#tblRkAvaluadores').html(Ger.tabla([{ t: 'Avaluador', k: 'avaluador' }, { t: 'Contratos', k: 'contratos', d: 1, fmt: 'num' }, { t: 'Capital', k: 'capital', d: 1, fmt: 'pesos' },
				{ t: 'Peso', k: 'peso', d: 1, fmt: 'g' }, { t: 'Retiros', k: 'retiros', d: 1, fmt: 'num' }, { t: 'Perdidos', k: 'perdidos', d: 1, fmt: 'num' }], r.avaluadores));
			$('#tblRkSubgrupos').html(Ger.tabla([{ t: 'Subgrupo', k: 'subgrupo' }, { t: 'Artículos', k: 'articulos', d: 1, fmt: 'num' }, { t: 'Peso', k: 'peso', d: 1, fmt: 'g' },
				{ t: 'Valor', k: 'valor', d: 1, fmt: 'pesos' }, { t: 'Valor por gramo', d: 1, f: function(f){ return f.peso > 0 ? Ger.pesos(f.valor / f.peso) : '—'; } }], r.subgrupos));
		}
		function pintarOperacional(r) {
			$('#tblOperacional').html(Ger.tabla([{ t: 'Usuario', k: 'usuario' }, { t: 'Contratos', k: 'contratos', d: 1, fmt: 'num' }, { t: 'Valor', k: 'contratos_valor', d: 1, fmt: 'pesos' },
				{ t: 'Prórrogas', k: 'prorrogas', d: 1, fmt: 'num' }, { t: 'Valor', k: 'prorrogas_valor', d: 1, fmt: 'pesos' }, { t: 'Retiros', k: 'retiros', d: 1, fmt: 'num' },
				{ t: 'Valor', k: 'retiros_valor', d: 1, fmt: 'pesos' }, { t: 'Ventas', k: 'ventas', d: 1, fmt: 'num' }, { t: 'Valor', k: 'ventas_valor', d: 1, fmt: 'pesos' },
				{ t: 'Mov. caja', k: 'caja_movimientos', d: 1, fmt: 'num' }, { t: 'Ingresos caja', k: 'caja_ingresos', d: 1, fmt: 'pesos' }, { t: 'Egresos caja', k: 'caja_egresos', d: 1, fmt: 'pesos' }], r.usuarios));
		}

		var pintores = { resumen: pintarResumen, temporal: pintarTemporal, rankings: pintarRankings, operacional: pintarOperacional };
		/* Pide y dibuja una pestaña (si no está cargada para el período actual) */
		function cargar(pestana) {
			var clave = pestana + '|' + $.param(periodo());
			if (cargadas[pestana] === clave) return;
			cargadas[pestana] = clave;
			Ger.json('gerencia_datos', $.extend({ pestana: pestana }, periodo())).done(function(r){
				if (!r.ok) { swal('Herramientas Gerenciales', r.mensaje || 'No se pudieron cargar las cifras.', 'warning'); return; }
				pintores[pestana](r);
				tiempos(r.tiempos);
				$('body').attr('data-ger-' + pestana, 'listo');
			}).fail(function(){ cargadas[pestana] = null; swal('Error', 'No se pudieron cargar las cifras.', 'error'); });
		}
		function activa() { return $('#gerPestanas .nav-link.active').data('pestana'); }

		$('#gerPestanas a[data-toggle="tab"]').on('shown.bs.tab', function(){ cargar($(this).data('pestana')); });
		$('#formPeriodo').on('submit', function(e){ e.preventDefault(); cargadas = {}; $('body').removeAttr('data-ger-resumen data-ger-temporal data-ger-rankings data-ger-operacional'); enlaces(); cargar(activa()); });
		$('#gerDesde, #gerHasta').on('change', enlaces);
		/* Períodos rápidos (relativos a la fecha de trabajo) */
		$('[data-rapido]').on('click', function(){
			var f = moment('{!! html_escape($fechaTrabajo) !!}'), d, h;
			switch ($(this).data('rapido')) {
				case 'mes': d = f.clone().startOf('month'); h = f.clone().endOf('month'); break;
				case 'anterior': d = f.clone().subtract(1, 'month').startOf('month'); h = d.clone().endOf('month'); break;
				case 'trimestre': d = f.clone().subtract(2, 'month').startOf('month'); h = f.clone().endOf('month'); break;
				default: d = f.clone().startOf('year'); h = f.clone().endOf('month');
			}
			$('#gerDesde').val(d.format('YYYY-MM-DD'));
			$('#gerHasta').val(h.format('YYYY-MM-DD'));
			$('#formPeriodo').trigger('submit');
		});
		enlaces();
		cargar('resumen');
	});
</script>
</body>

</html>
@endsection
