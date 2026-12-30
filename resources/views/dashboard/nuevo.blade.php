{{-- WCD-UI-002: tablero con el diseño nuevo (vista previa por navegador, cookie wc_interfaz=nueva).
     Mismas variables, permisos y cifras que dashboard.panel: las tarjetas conservan los ids kpi-* y los
     lienzos graf-* que llena dashboard.script con GET dashboard/estadisticas. Lo nuevo es el orden y la
     jerarquía: saludo, accesos frecuentes del perfil, caja de hoy, lo que requiere atención, cartera,
     mes y gráficos a la vista (sin carrusel). Variables extra: $accesos, $usuarioNombre, $verVencidos,
     $verPrevencimientos. --}}
@extends('layouts.ci')

@php
	$hora = (int) date('G');
	$saludo = $hora < 12 ? 'Buenos días' : ($hora < 19 ? 'Buenas tardes' : 'Buenas noches');
	$cifra = function ($id, $titulo, $icono, $tono, $clase = '') {
		return ['id' => $id, 'titulo' => $titulo, 'icono' => $icono, 'tono' => $tono, 'clase' => $clase];
	};
@endphp

@section('contenido')
<section class="section-container">
	<div class="content-wrapper wc-tablero">
		<header class="wc-saludo">
			<div class="wc-saludo-texto">
				<p class="wc-saludo-fecha"><i class="fa fa-calendar-check" aria-hidden="true"></i> Fecha de trabajo <strong>{{ date('d/m/Y', strtotime($fechaTrabajo)) }}</strong></p>
				<h1 class="wc-saludo-titulo">{{ $saludo }}, {{ $usuarioNombre }}</h1>
				@if ($negocio)
					<p class="wc-saludo-sub"><i class="fa fa-store-alt" aria-hidden="true"></i> {{ $negocio->nombre }} · Punto {{ $negocio->codigo }}</p>
				@endif
			</div>
			@unless (\App\Support\Interfaz::inicial())
				<a class="wc-diseno" href="{!! base_url('interfaz_actual') !!}"><i class="fa fa-rotate-left" aria-hidden="true"></i> Volver al diseño anterior</a>
			@endunless
		</header>

		<div class="dl-tablero-aviso" id="dl-tablero-error" role="alert" hidden>
			<i class="fa fa-triangle-exclamation" aria-hidden="true"></i> No se pudieron cargar las cifras del tablero. <button type="button" class="btn btn-secondary btn-sm" id="dl-tablero-reintentar">Reintentar</button>
		</div>

		@if (! empty($accesos))
		<section class="wc-bloque" aria-labelledby="wc-accesos-t">
			<h2 class="wc-bloque-titulo" id="wc-accesos-t">¿Qué vas a hacer?</h2>
			<nav class="wc-accesos" aria-label="Accesos frecuentes">
				@foreach ($accesos as $a)
					<a class="wc-acceso" data-tono="{{ $a['tono'] }}" href="{!! base_url($a['ruta']) !!}">
						<span class="wc-acceso-icono" aria-hidden="true"><i class="{{ $a['icono'] }}"></i></span>
						<span class="wc-acceso-texto"><strong>{{ $a['nombre'] }}</strong><small>{{ $a['detalle'] }}</small></span>
					</a>
				@endforeach
			</nav>
		</section>
		@endif

		<div class="wc-rejilla">
			@if ($verCaja)
			<section class="wc-bloque wc-caja" aria-labelledby="wc-caja-t">
				<h2 class="wc-bloque-titulo" id="wc-caja-t"><i class="fa fa-cash-register" aria-hidden="true"></i> Caja de hoy</h2>
				<div class="wc-caja-cuerpo">
					<article class="dl-kpi wc-caja-saldo" aria-labelledby="kpi-saldo-t">
						<h3 class="wc-etiqueta" id="kpi-saldo-t">Saldo en caja</h3>
						<p class="wc-cifra-grande" id="kpi-saldo" aria-live="polite">—</p>
						<p class="wc-cifra-pie" id="kpi-saldo-pie"></p>
					</article>
					<article class="dl-kpi wc-caja-dia" aria-labelledby="kpi-ingresoshoy-t">
						<h3 class="wc-etiqueta" id="kpi-ingresoshoy-t"><i class="fa fa-arrow-trend-up" aria-hidden="true"></i> Ingresos del día</h3>
						<p class="wc-cifra" id="kpi-ingresoshoy" aria-live="polite">—</p>
						<p class="wc-cifra-pie" id="kpi-ingresoshoy-pie"></p>
					</article>
				</div>
			</section>
			@endif

			<section class="wc-bloque wc-atencion" aria-labelledby="wc-atencion-t">
				<h2 class="wc-bloque-titulo" id="wc-atencion-t"><i class="fa fa-bell" aria-hidden="true"></i> Requiere atención</h2>
				<ul class="wc-lista">
					@foreach ($avisos as $a)
						<li><a class="wc-fila{{ $a['urgente'] ? ' wc-fila-urgente' : '' }}" href="{{ $a['url'] }}">
							<span class="wc-fila-icono" aria-hidden="true"><i class="fa {{ $a['icono'] }}"></i></span>
							<span class="wc-fila-texto"><strong>{{ $a['texto'] }}</strong><small>{{ $a['detalle'] }}</small></span>
							<i class="fa fa-chevron-right wc-fila-ir" aria-hidden="true"></i>
						</a></li>
					@endforeach
					@if ($verCartera)
						@foreach ([['porvencer', 'Vencen esta semana', 'fa-calendar-week', 'warning', $verPrevencimientos ? 'prevencimientos' : ''], ['vencidos', 'Vencidos sin procesar', 'fa-calendar-xmark', 'danger', $verVencidos ? 'vencidos_compras' : ''], ['remate', 'En proceso de remate', 'fa-gavel', 'purple', '']] as [$id, $titulo, $icono, $tono, $ruta])
						<li>
							@if ($ruta)<a class="wc-fila dl-kpi" href="{!! base_url($ruta) !!}">@else<div class="wc-fila dl-kpi">@endif
								<span class="wc-fila-icono" data-tono="{{ $tono }}" aria-hidden="true"><i class="fa {{ $icono }}"></i></span>
								<span class="wc-fila-texto"><strong id="kpi-{{ $id }}-t">{{ $titulo }}</strong><small id="kpi-{{ $id }}-pie"></small></span>
								<span class="wc-fila-cifra" id="kpi-{{ $id }}" aria-live="polite">—</span>
							@if ($ruta)<i class="fa fa-chevron-right wc-fila-ir" aria-hidden="true"></i></a>@else</div>@endif
						</li>
						@endforeach
					@endif
					@if (empty($avisos) && ! $verCartera)
						<li class="wc-vacio"><i class="fa fa-circle-check" aria-hidden="true"></i> Nada pendiente por ahora.</li>
					@endif
				</ul>
			</section>
		</div>

		@if ($verCartera || $verAlmacen)
		<section class="wc-bloque" aria-labelledby="wc-cartera-t">
			<h2 class="wc-bloque-titulo" id="wc-cartera-t"><i class="fa fa-box-open" aria-hidden="true"></i> Cartera y almacén</h2>
			<div class="wc-cifras">
				@if ($verCartera)
					@include('dashboard.nuevo_cifra', $cifra('vigentes', 'Contratos vigentes', 'fa fa-file-contract', 'primary'))
				@endif
				@if ($verAlmacen)
					@include('dashboard.nuevo_cifra', $cifra('venta', 'Artículos para venta', 'fa fa-tags', 'info'))
					@include('dashboard.nuevo_cifra', $cifra('separados', 'Separados', 'fa fa-hand-holding-dollar', 'green'))
				@endif
			</div>
		</section>
		@endif

		@if ($verCaja)
		<section class="wc-bloque" aria-labelledby="wc-mes-t">
			<h2 class="wc-bloque-titulo" id="wc-mes-t"><i class="fa fa-calendar-check" aria-hidden="true"></i> Operaciones del mes</h2>
			<div class="wc-cifras">
				@include('dashboard.nuevo_cifra', $cifra('recibidos', 'Contratos nuevos', 'fa fa-box-open', 'primary'))
				@include('dashboard.nuevo_cifra', $cifra('renovaciones', 'Renovaciones', 'fa fa-sync-alt', 'success'))
				@include('dashboard.nuevo_cifra', $cifra('retroventas', 'Retroventas', 'fa fa-upload', 'green'))
				@include('dashboard.nuevo_cifra', $cifra('ventas', 'Ventas', 'fa fa-shopping-cart', 'info'))
			</div>
		</section>
		@endif

		@if ($verCartera || $verCaja)
		<section class="wc-bloque" aria-labelledby="wc-graficos-t">
			<h2 class="wc-bloque-titulo" id="wc-graficos-t"><i class="fa fa-chart-column" aria-hidden="true"></i> Análisis</h2>
			<div class="wc-graficos">
				@if ($verCaja)
				<figure class="wc-grafico wc-grafico-ancho">
					<figcaption>Caja del mes por día <span>Ingresos y egresos</span></figcaption>
					<div class="wc-lienzo"><canvas id="graf-caja" role="img" aria-label="Ingresos y egresos de caja por día del mes"></canvas></div>
				</figure>
				<figure class="wc-grafico">
					<figcaption>Operaciones del mes <span>Valor en caja</span></figcaption>
					<div class="wc-lienzo"><canvas id="graf-operaciones" role="img" aria-label="Valor de las operaciones del mes"></canvas></div>
				</figure>
				@endif
				@if ($verCartera)
				<figure class="wc-grafico">
					<figcaption>Vencimientos próximos <span>Contratos por semana</span></figcaption>
					<div class="wc-lienzo"><canvas id="graf-vencimientos" role="img" aria-label="Contratos que vencen en cada una de las próximas semanas"></canvas></div>
				</figure>
				<figure class="wc-grafico">
					<figcaption>Capital vigente por tipo <span>Contratos vigentes</span></figcaption>
					<div class="wc-lienzo"><canvas id="graf-cartera" role="img" aria-label="Capital de los contratos vigentes por tipo de compra"></canvas></div>
				</figure>
				@endif
			</div>
		</section>
		@endif

		@if ($negocio)
		<details class="wc-bloque wc-punto">
			<summary class="wc-bloque-titulo"><i class="fa fa-store-alt" aria-hidden="true"></i> Punto y facturación <span>Punto {{ $negocio->codigo }}</span></summary>
			<div class="wc-punto-cuerpo">
				@if ($negocio->factura == 't')
					@foreach ([[$sobreRes, 'Sobrecostos y renovaciones', 500], [$ventasRes, 'Ventas', 300]] as [$res, $titulo, $aviso])
					<div class="wc-ficha">
						<h3 class="wc-ficha-titulo">Facturación · {{ $titulo }}</h3>
						<dl>
						@if ($res)
							<div><dt>Vigencia</dt><dd>{{ $res->fecha }} a <span class="{{ $res->fechaFin <= date('Y-m-d') ? 'text-danger' : '' }}">{{ $res->fechaFin }}</span></dd></div>
							<div><dt>Resolución</dt><dd>{{ $res->codigo }}</dd></div>
							<div><dt>Numeración</dt><dd>{{ $res->inicioFactura }} a {{ $res->finFactura }}</dd></div>
							<div><dt>Actual</dt><dd class="{{ $res->factura_actual >= $res->finFactura - $aviso ? 'text-danger' : '' }}"><strong>{{ $res->factura_actual }}</strong></dd></div>
						@else
							<div><dt>Estado</dt><dd>Sin resolución activa</dd></div>
						@endif
						</dl>
					</div>
					@endforeach
				@endif
				<div class="wc-ficha">
					<h3 class="wc-ficha-titulo">Información del punto</h3>
					<dl>
					<div><dt>Propietario</dt><dd>{{ $negocio->propietario }}</dd></div>
					<div><dt>Sobrecosto y plazo</dt><dd>{{ $negocio->sobrecosto }} % · {{ $negocio->plazo }} meses</dd></div>
					<div><dt>Consecutivo</dt><dd>{{ $negocio->consecutivo == 'f' ? 'Automático' : 'Manual' }}</dd></div>
					<div><dt>Régimen y NIT</dt><dd>{{ $negocio->regimen }} · {{ $negocio->nit }}</dd></div>
					</dl>
				</div>
			</div>
		</details>
		@endif

		@if (! empty($deudas))
		<section class="wc-bloque" aria-labelledby="wc-deudas-t">
			<h2 class="wc-bloque-titulo" id="wc-deudas-t"><i class="fa fa-right-left" aria-hidden="true"></i> Deudas entre negocios</h2>
			<div class="table-responsive" tabindex="0" role="region" aria-labelledby="wc-deudas-t">
				<table class="table table-sm text-center align-middle mb-0">
					<thead><tr><th scope="col">Grupo</th><th scope="col">Negocio</th><th scope="col">Contraparte</th><th scope="col">Ingreso recibido</th><th scope="col">Egreso realizado</th><th scope="col">Egreso confirmado</th><th scope="col">Ingreso confirmado</th></tr></thead>
					<tbody>
						@foreach ($deudas as $deuda)
						<tr>
							<td><strong>{{ $deuda->grupo_id }}</strong></td><td>{{ $deuda->negocio_actual }}</td><td>{{ $deuda->contraparte }}</td>
							@foreach ([$deuda->etapa_1, $deuda->etapa_2, $deuda->etapa_3, $deuda->etapa_4] as $monto)
							<td><span class="badge badge-{{ $monto > 0 ? 'success' : 'secondary' }}">{{ $monto > 0 ? '✔' : '–' }}</span><br><small>${{ pesos($monto) }}</small></td>
							@endforeach
						</tr>
						@endforeach
					</tbody>
				</table>
			</div>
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
