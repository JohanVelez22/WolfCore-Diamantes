{{-- dashboard/C_Dashboard::dashboard (referencia): dashboard/V_Dashboard dentro del marco de CodeIgniter.
     Variables: $negocio, $ventasRes, $sobreRes (resoluciones de facturación o null), $verCaja / $verCartera /
     $verAlmacen (permisos), $fechaTrabajo, $avisos, $deudas. Las cifras (tarjetas dl-kpi y carrusel) las llena
     dashboard.script con GET dashboard/estadisticas; aquí solo van los contenedores, con "—" mientras cargan. --}}
@extends('layouts.ci')

@section('contenido')
<!-- Main section-->
<section class="section-container">
	<!-- Page content-->
	<div class="content-wrapper dl-tablero">
		<div class="content-heading">
			<div>Panel
				<small>Bienvenido a {{ $negocio ? $negocio->nombre : '' }} · fecha de trabajo <strong>{{ $fechaTrabajo }}</strong></small>
			</div>
		</div>

		@if (! empty($avisos))
			<div class="dl-avisos-tablero" role="region" aria-label="Avisos importantes">
				@foreach ($avisos as $a)
					<a class="dl-aviso-tablero{{ $a['urgente'] ? ' dl-aviso-urgente' : '' }}" href="{{ $a['url'] }}">
						<i class="fa {{ $a['icono'] }}" aria-hidden="true"></i>
						<span><b>{{ $a['texto'] }}</b><small>{{ $a['detalle'] }}</small></span>
						<i class="fa fa-chevron-right" aria-hidden="true"></i>
					</a>
				@endforeach
			</div>
		@endif
		<div class="dl-tablero-aviso" id="dl-tablero-error" role="alert" hidden>
			<i class="fa fa-triangle-exclamation" aria-hidden="true"></i> No se pudieron cargar las cifras del tablero. <button type="button" class="btn btn-secondary btn-sm" id="dl-tablero-reintentar">Reintentar</button>
		</div>

		@if ($verCartera)
		<!-- Cartera: contratos con restricción -->
		<section class="dl-seccion" aria-labelledby="sec-cartera">
			<h2 class="dl-seccion-titulo" id="sec-cartera"><i class="fa fa-box-open" aria-hidden="true"></i> Contratos</h2>
			<div class="row dl-kpis">
				@include('dashboard.kpi', ['id' => 'vigentes', 'tono' => 'primary', 'icono' => 'fa fa-file-contract', 'titulo' => 'Contratos vigentes'])
				@include('dashboard.kpi', ['id' => 'porvencer', 'tono' => 'warning', 'icono' => 'fa fa-calendar-week', 'titulo' => 'Vencen esta semana'])
				@include('dashboard.kpi', ['id' => 'vencidos', 'tono' => 'danger', 'icono' => 'fa fa-calendar-xmark', 'titulo' => 'Vencidos sin procesar'])
				@include('dashboard.kpi', ['id' => 'remate', 'tono' => 'purple', 'icono' => 'fa fa-gavel', 'titulo' => 'En proceso de remate'])
			</div>
		</section>
		@endif

		@if ($verAlmacen || $verCaja)
		<!-- Almacén y caja del día, lado a lado en escritorio (cada uno con su título) -->
		<div class="row">
			@if ($verAlmacen)
			<section class="dl-seccion {{ $verCaja ? 'col-lg-6' : 'col-12' }}" aria-labelledby="sec-almacen">
				<h2 class="dl-seccion-titulo" id="sec-almacen"><i class="fa fa-store" aria-hidden="true"></i> Almacén</h2>
				<div class="row dl-kpis">
					@include('dashboard.kpi', ['id' => 'venta', 'tono' => 'info', 'icono' => 'fa fa-tags', 'titulo' => 'Artículos para venta', 'col' => $verCaja ? 'col-6' : 'col-6 col-lg-3'])
					@include('dashboard.kpi', ['id' => 'separados', 'tono' => 'green', 'icono' => 'fa fa-hand-holding-dollar', 'titulo' => 'Separados', 'col' => $verCaja ? 'col-6' : 'col-6 col-lg-3'])
				</div>
			</section>
			@endif
			@if ($verCaja)
			<!-- Caja (permiso del Informe de Caja) -->
			<section class="dl-seccion {{ $verAlmacen ? 'col-lg-6' : 'col-12' }}" aria-labelledby="sec-caja">
				<h2 class="dl-seccion-titulo" id="sec-caja"><i class="fa fa-cash-register" aria-hidden="true"></i> Caja</h2>
				<div class="row dl-kpis">
					@include('dashboard.kpi', ['id' => 'ingresoshoy', 'tono' => 'success', 'icono' => 'fa fa-arrow-trend-up', 'titulo' => 'Ingresos del día', 'col' => $verAlmacen ? 'col-6' : 'col-6 col-lg-3'])
					@include('dashboard.kpi', ['id' => 'saldo', 'tono' => 'inverse', 'icono' => 'fa fa-dollar-sign', 'titulo' => 'Saldo en caja', 'col' => $verAlmacen ? 'col-6' : 'col-6 col-lg-3'])
				</div>
			</section>
			@endif
		</div>
		@endif

		@if ($verCaja)
		<!-- Operaciones del mes (valores de caja) -->
		<section class="dl-seccion" aria-labelledby="sec-mes">
			<h2 class="dl-seccion-titulo" id="sec-mes"><i class="fa fa-calendar-check" aria-hidden="true"></i> Operaciones del mes</h2>
			<div class="row dl-kpis">
				@include('dashboard.kpi', ['id' => 'recibidos', 'tono' => 'primary', 'icono' => 'fa fa-box-open', 'titulo' => 'Contratos nuevos'])
				@include('dashboard.kpi', ['id' => 'renovaciones', 'tono' => 'success', 'icono' => 'fa fa-sync-alt', 'titulo' => 'Renovaciones'])
				@include('dashboard.kpi', ['id' => 'retroventas', 'tono' => 'green', 'icono' => 'fa fa-upload', 'titulo' => 'Retroventas'])
				@include('dashboard.kpi', ['id' => 'ventas', 'tono' => 'info', 'icono' => 'fa fa-shopping-cart', 'titulo' => 'Ventas'])
			</div>
		</section>
		@endif

		@if ($verCartera || $verCaja)
		<!-- Carrusel de gráficos: una diapositiva por gráfico (se arma según los permisos) -->
		<section class="dl-seccion" aria-labelledby="sec-graficos">
			<h2 class="dl-seccion-titulo" id="sec-graficos"><i class="fa fa-chart-column" aria-hidden="true"></i> Análisis</h2>
			<div class="card dl-carrusel" id="dl-carrusel" role="group" aria-roledescription="carrusel" aria-labelledby="sec-graficos">
				<div class="dl-carrusel-pista" id="dl-carrusel-pista">
					@if ($verCaja)
					<div class="dl-carrusel-diapo" role="group" aria-roledescription="diapositiva" aria-label="Caja del mes por día">
						<div class="dl-carrusel-cab"><h3>Caja del mes por día</h3><span class="dl-chip">Ingresos y egresos</span></div>
						<div class="dl-carrusel-lienzo"><canvas id="graf-caja" role="img" aria-label="Ingresos y egresos de caja por día del mes"></canvas></div>
					</div>
					<div class="dl-carrusel-diapo" role="group" aria-roledescription="diapositiva" aria-label="Operaciones del mes">
						<div class="dl-carrusel-cab"><h3>Operaciones del mes</h3><span class="dl-chip">Valor en caja</span></div>
						<div class="dl-carrusel-lienzo"><canvas id="graf-operaciones" role="img" aria-label="Valor de las operaciones del mes"></canvas></div>
					</div>
					@endif
					@if ($verCartera)
					<div class="dl-carrusel-diapo" role="group" aria-roledescription="diapositiva" aria-label="Vencimientos de las próximas semanas">
						<div class="dl-carrusel-cab"><h3>Vencimientos próximos</h3><span class="dl-chip">Contratos por semana</span></div>
						<div class="dl-carrusel-lienzo"><canvas id="graf-vencimientos" role="img" aria-label="Contratos que vencen en cada una de las próximas semanas"></canvas></div>
					</div>
					<div class="dl-carrusel-diapo" role="group" aria-roledescription="diapositiva" aria-label="Capital vigente por tipo">
						<div class="dl-carrusel-cab"><h3>Capital vigente por tipo</h3><span class="dl-chip">Contratos vigentes</span></div>
						<div class="dl-carrusel-lienzo dl-carrusel-lienzo-dona"><canvas id="graf-cartera" role="img" aria-label="Capital de los contratos vigentes por tipo de compra"></canvas></div>
					</div>
					@endif
				</div>
				<button type="button" class="dl-carrusel-flecha dl-carrusel-ant" id="dl-carrusel-ant" aria-controls="dl-carrusel-pista" aria-label="Gráfico anterior"><i class="fa fa-chevron-left" aria-hidden="true"></i></button>
				<button type="button" class="dl-carrusel-flecha dl-carrusel-sig" id="dl-carrusel-sig" aria-controls="dl-carrusel-pista" aria-label="Gráfico siguiente"><i class="fa fa-chevron-right" aria-hidden="true"></i></button>
				<div class="dl-carrusel-puntos" id="dl-carrusel-puntos" role="tablist" aria-label="Elegir gráfico"></div>
			</div>
		</section>
		@endif

		@if ($negocio)
		<!-- Información del punto y resoluciones de facturación -->
		<section class="dl-seccion" aria-labelledby="sec-punto">
			<h2 class="dl-seccion-titulo" id="sec-punto"><i class="fa fa-store-alt" aria-hidden="true"></i> Punto y facturación</h2>
			<div class="row">
				@if ($negocio->factura == 't')
					{{-- Dos tarjetas de resolución: sobrecostos/renovaciones (S) y ventas (V); el número actual se marca en rojo cerca del final --}}
					@foreach ([[$sobreRes, 'Sobrecostos y renovaciones', 'fa fa-sync-alt', 'success', 500], [$ventasRes, 'Ventas', 'fa fa-cart-plus', 'warning', 300]] as [$res, $titulo, $icono, $tono, $aviso])
				<div class="col-xl-4 col-md-6 d-flex">
					<article class="card dl-info w-100" data-tono="{{ $tono }}">
						<div class="card-body">
							<div class="dl-info-cab">
								<span class="dl-kpi-icono" aria-hidden="true"><i class="{{ $icono }}"></i></span>
								<div><h3 class="dl-info-titulo">Facturación</h3><p class="dl-info-sub">{{ $titulo }}</p></div>
							</div>
							@if ($res)
							<ul class="dl-info-lista">
								<li><span>Desde</span><strong>{{ $res->fecha }}</strong></li>
								<li class="{{ $res->fechaFin <= date('Y-m-d') ? 'text-danger' : '' }}"><span>Hasta</span><strong>{{ $res->fechaFin }}</strong></li>
								<li><span>Resolución</span><strong>{{ $res->codigo }}</strong></li>
							</ul>
							<div class="dl-info-rango">
								<div><span>Inicio</span><strong>{{ $res->inicioFactura }}</strong></div>
								<div class="{{ $res->factura_actual >= $res->finFactura - $aviso ? 'text-danger' : '' }}"><span>Actual</span><strong>{{ $res->factura_actual }}</strong></div>
								<div><span>Fin</span><strong>{{ $res->finFactura }}</strong></div>
							</div>
							@else
							<p class="dl-info-vacio"><i class="fa fa-circle-exclamation" aria-hidden="true"></i> Sin resolución activa</p>
							@endif
						</div>
					</article>
				</div>
					@endforeach
				@endif
				<div class="col-xl-4 col-md-6 d-flex">
					<article class="card dl-info w-100" data-tono="primary">
						<div class="card-body">
							<div class="dl-info-cab">
								<span class="dl-kpi-icono" aria-hidden="true"><i class="fa fa-store-alt"></i></span>
								<div><h3 class="dl-info-titulo">Información</h3><p class="dl-info-sub">Punto {{ $negocio->codigo }}</p></div>
							</div>
							<ul class="dl-info-lista">
								<li><span>Propietario</span><strong>{{ $negocio->propietario }}</strong></li>
								<li><span>Sobrecosto</span><strong>{{ $negocio->sobrecosto }} %</strong></li>
								<li><span>Plazo</span><strong>{{ $negocio->plazo }} meses</strong></li>
								<li><span>Consecutivo</span><strong class="{{ $negocio->consecutivo == 'f' ? 'text-success' : 'text-warning' }}">{{ $negocio->consecutivo == 'f' ? 'Automático' : 'Manual' }}</strong></li>
							</ul>
							<div class="dl-info-rango">
								<div><span>Código</span><strong>{{ $negocio->codigo }}</strong></div>
								<div><span>Régimen</span><strong>{{ $negocio->regimen }}</strong></div>
								<div><span>NIT</span><strong>{{ $negocio->nit }}</strong></div>
							</div>
						</div>
					</article>
				</div>
			</div>
		</section>
		@endif

		@if (! empty($deudas))
		<!-- Deudas entre negocios (movimientos con contraparte); con una sola sede no aparece -->
		<section class="dl-seccion" aria-labelledby="sec-deudas">
			<h2 class="dl-seccion-titulo" id="sec-deudas"><i class="fa fa-right-left" aria-hidden="true"></i> Progreso de deudas entre negocios</h2>
			<div class="card"><div class="card-body">
				<div class="table-responsive">
					<table class="table table-sm table-hover text-center align-middle mb-0">
						<thead>
							<tr>
								<th>Grupo</th><th>Negocio</th><th>Contraparte</th>
								<th>Etapa 1<br><small>Ingreso recibido</small></th>
								<th>Etapa 2<br><small>Egreso realizado</small></th>
								<th>Etapa 3<br><small>Egreso confirmado</small></th>
								<th>Etapa 4<br><small>Ingreso confirmado</small></th>
							</tr>
						</thead>
						<tbody>
							@foreach ($deudas as $deuda)
							<tr>
								<td><strong>{{ $deuda->grupo_id }}</strong></td>
								<td>{{ $deuda->negocio_actual }}</td>
								<td>{{ $deuda->contraparte }}</td>
								@foreach ([$deuda->etapa_1, $deuda->etapa_2, $deuda->etapa_3, $deuda->etapa_4] as $monto)
								<td><span class="badge badge-{{ $monto > 0 ? 'success' : 'secondary' }}">{{ $monto > 0 ? '✔' : '–' }}</span><br><small>${{ pesos($monto) }}</small></td>
								@endforeach
							</tr>
							@endforeach
						</tbody>
					</table>
				</div>
			</div></div>
		</section>
		@endif
	</div>
</section>
@endsection

@section('scripts')
@if ($ventanaSedes)
@include('dashboard.aviso_sedes')
@endif
@include('dashboard.script')
@endsection
