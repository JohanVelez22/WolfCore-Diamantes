@extends('layouts.ci')

{{-- WCD-FIN-009 · Dinero entre sucursales. Datos de CuentasSedesController::pantalla. Letra desde 18 px y botones de 52 px. --}}
@php
	$dia = fn (?string $f): string => $f ? date('d/m/Y', (int) strtotime($f)) : '';
	$suma = fn (array $filas): float => array_sum(array_map(fn ($f) => (float) ($f->total ?? $f->valor), $filas));
	$porSede = fn (array $filas, string $clave): array => array_reduce($filas, function (array $g, $f) use ($clave): array { $g[$f->{$clave}][] = $f; return $g; }, []);
	$estados = [
		'TRANSITO' => ['transito', 'fa-truck', 'En tránsito'],
		'CONCILIADO' => ['conciliado', 'fa-circle-check', 'Conciliado'],
		'DIFERENCIA' => ['diferencia', 'fa-triangle-exclamation', 'Diferencia reportada'],
		'RESUELTO' => ['devuelto', 'fa-user-check', 'Cerrado por un administrador'],
		'DEVUELTO' => ['devuelto', 'fa-rotate-left', 'Entrega anulada'],
	];
	$secciones = [
		'entregar' => ['fa-people-arrows', 'Dinero que debo entregar', $suma($resumen['entregar'])],
		'recibir' => ['fa-hand-holding-dollar', 'Dinero que debo recibir', $suma($resumen['cobrar']) + $suma($resumen['llega'])],
		'transito' => ['fa-truck', 'Dinero en tránsito', $suma($resumen['sale']) + $suma($resumen['llega'])],
		'diferencias' => ['fa-triangle-exclamation', 'Diferencias pendientes', $suma($resumen['faltante'])],
		'banco' => ['fa-building-columns', 'Pagadas por banco', null],
		'conciliadas' => ['fa-circle-check', 'Transferencias conciliadas', null],
		'historial' => ['fa-clock-rotate-left', 'Historial y comprobantes', null],
	] + ($verReporte ? ['reporte' => ['fa-table', 'Reporte por sucursal', null]] : []);
@endphp

@section('contenido')
@include('ci.parciales.ds_estilos')
<section class="section-container">
	<div class="content-wrapper dl-tablero">
		<div class="content-heading">
			<div>
				Dinero entre sucursales <i class="fa fa-people-arrows" aria-hidden="true"></i>
				<small>Prórrogas que se pagaron en una sucursal distinta a la del contrato</small>
			</div>
		</div>
		<div class="container-fluid ds">
			<nav aria-label="Dinero entre sucursales">
				<ul class="ds-menu">
					@foreach ($secciones as $clave => [$icono, $nombre, $valor])
					<li><a href="{{ base_url('cuentas_sedes?ver='.$clave) }}" @if ($ver === $clave) aria-current="page" @endif>
						<i class="fa {{ $icono }}" aria-hidden="true"></i><span>{{ $nombre }}@if ($valor !== null)<strong>${{ pesos($valor) }}</strong>@endif</span>
					</a></li>
					@endforeach
				</ul>
			</nav>
			<h2>{{ $secciones[$ver][1] }}</h2>

			@if ($ver === 'entregar')
				@forelse ($porSede($prorrogas, 'dueno_id') as $sedeId => $filas)
				@php $total = $suma($filas); $plazo = app(\App\Services\Movimientos\CuentasSedesService::class)->plazo((string) min(array_column($filas, 'fecha_pago'))); @endphp
				<article class="ds-tarjeta ds-entregar" aria-label="Dinero de {{ $filas[0]->dueno }}">
					<div class="ds-cabeza">
						<h3>Este dinero es de {{ $filas[0]->dueno }}</h3>
						<span class="ds-estado"><i class="fa fa-people-arrows" aria-hidden="true"></i> Pendiente de entregar</span>
					</div>
					<p class="alert alert-{{ $plazo['atrasado'] ? 'danger' : 'info' }}"><i class="fa fa-{{ $plazo['atrasado'] ? 'triangle-exclamation' : 'calendar-day' }}" aria-hidden="true"></i> <strong>{{ $plazo['texto'] }}</strong></p>
					<dl class="ds-datos">
						<div><dt>Dinero recibido aquí</dt><dd class="ds-valor">${{ pesos($total) }}</dd></div>
						<div><dt>Es de {{ $filas[0]->dueno }}</dt><dd class="ds-valor">${{ pesos($total) }}</dd></div>
						<div><dt>Ingreso propio</dt><dd class="ds-valor">$0</dd></div>
						<div><dt>Pendiente de entregar</dt><dd class="ds-valor">${{ pesos($total) }}</dd></div>
					</dl>
					<form action="{{ base_url('traslado_entregar') }}" method="post" class="ds-entrega">
						<div class="table-responsive">
							<table class="table table-hover ds-tabla">
								<caption class="sr-only">Prórrogas por entregar a {{ $filas[0]->dueno }}</caption>
								<thead><tr>@if ($puedeOperar)<th scope="col">Entregar</th>@endif<th scope="col">Contrato</th><th scope="col">Cliente</th><th scope="col">Meses</th><th scope="col">Pagó</th><th scope="col">Lo recibió</th><th scope="col" class="ds-num">Valor</th></tr></thead>
								<tbody>
									@foreach ($filas as $f)
									<tr>
										@if ($puedeOperar)<td data-t="Entregar"><input type="checkbox" name="prorrogas[]" value="{{ (int) $f->id }}" data-valor="{{ (int) $f->valor }}" checked aria-label="Entregar la prórroga del contrato {{ $f->contrato }}"></td>@endif
										<td data-t="Contrato">{{ $f->contrato }}</td><td data-t="Cliente">{{ $f->cliente }}</td><td data-t="Meses">{{ $f->meses }}</td><td data-t="Pagó">{{ $dia($f->fecha_pago) }} {{ $f->hora_pago }}</td><td data-t="Lo recibió">{{ $f->usuario_pago }}</td><td data-t="Valor" class="ds-num">${{ pesos((float) $f->valor) }}</td>
									</tr>
									@endforeach
								</tbody>
							</table>
						</div>
						@if ($puedeOperar)
						<div class="ds-campos">
							<div><label for="em{{ $sedeId }}">¿Quién lleva el dinero?</label><input type="text" class="form-control" id="em{{ $sedeId }}" name="mensajero" minlength="3" maxlength="80" required autocomplete="off"></div>
							<div><label for="ef{{ $sedeId }}">Fecha de entrega</label><input type="date" class="form-control" id="ef{{ $sedeId }}" name="fechaTraslado" value="{{ $fecha }}" min="{{ $fechaMin }}" max="{{ $fechaMax }}" required></div>
							<div><label for="eo{{ $sedeId }}">Observación (opcional)</label><input type="text" class="form-control" id="eo{{ $sedeId }}" name="observacion" maxlength="200" autocomplete="off"></div>
						</div>
						<button type="submit" class="btn btn-primary ds-boton"><i class="fa fa-truck" aria-hidden="true"></i> <span>Registrar entrega de <span data-total>${{ pesos($total) }}</span></span></button>
						@endif
					</form>
				</article>
				@empty
				<p class="ds-vacio"><i class="fa fa-circle-check" aria-hidden="true"></i> No tiene dinero de otras sucursales.</p>
				@endforelse
			@elseif ($ver === 'recibir')
				@foreach ($traslados as $t)
				<article class="ds-tarjeta ds-transito" aria-label="Traslado {{ $t->id }}">
					<div class="ds-cabeza">
						<h3>Traslado N.º {{ $t->id }} de {{ $t->recibe }}</h3>
						<span class="ds-estado"><i class="fa fa-truck" aria-hidden="true"></i> En tránsito</span>
					</div>
					<dl class="ds-datos">
						<div><dt>Debe recibir</dt><dd class="ds-valor">${{ pesos((float) $t->valor) }}</dd></div>
						<div><dt>Lo lleva</dt><dd>{{ $t->mensajero }}</dd></div>
						<div><dt>Entregó</dt><dd>{{ $t->usuario_entrega }}, {{ $dia($t->fecha_entrega) }} {{ $t->hora_entrega }}</dd></div>
						<div class="ds-ancho"><dt>Contratos</dt><dd>{{ $t->contratos }}</dd></div>
						@if ($t->observacion)<div class="ds-ancho"><dt>Observación</dt><dd>{{ $t->observacion }}</dd></div>@endif
					</dl>
					@if ($puedeOperar)
					<p>Cuente el dinero antes de confirmar. Si llegó más, reciba solo los ${{ pesos((float) $t->valor) }} y devuélvale el resto al mensajero.</p>
					<form action="{{ base_url('traslado_recibir') }}" method="post" class="ds-form">
						<input type="hidden" name="traslado" value="{{ (int) $t->id }}">
						<input type="hidden" name="contado" value="{{ (int) $t->valor }}">
						<label for="rf{{ $t->id }}">Fecha en que llegó</label>
						<input type="date" class="form-control" id="rf{{ $t->id }}" name="fechaTraslado" value="{{ $fecha }}" min="{{ $fechaMin }}" max="{{ $fechaMax }}" required>
						<button type="submit" class="btn btn-success ds-boton"><i class="fa fa-check" aria-hidden="true"></i> Confirmar recepción de ${{ pesos((float) $t->valor) }}</button>
					</form>
					<details class="mt-4">
						<summary class="ds-boton">Llegó menos dinero</summary>
						<form action="{{ base_url('traslado_recibir') }}" method="post" class="ds-form">
							<input type="hidden" name="traslado" value="{{ (int) $t->id }}">
							<label for="dc{{ $t->id }}">¿Cuánto dinero contó?</label>
							<input type="text" inputmode="numeric" class="form-control" id="dc{{ $t->id }}" name="contado" maxlength="15" required autocomplete="off">
							<label for="dn{{ $t->id }}">¿Qué pasó? (mínimo 10 letras)</label>
							<input type="text" class="form-control" id="dn{{ $t->id }}" name="nota" minlength="10" maxlength="200" required autocomplete="off">
							<label for="df{{ $t->id }}">Fecha en que llegó</label>
							<input type="date" class="form-control" id="df{{ $t->id }}" name="fechaTraslado" value="{{ $fecha }}" min="{{ $fechaMin }}" max="{{ $fechaMax }}" required>
							<button type="submit" class="btn btn-danger ds-boton"><i class="fa fa-triangle-exclamation" aria-hidden="true"></i> Reportar diferencia</button>
						</form>
					</details>
					@endif
				</article>
				@endforeach
				@foreach ($porSede($prorrogas, 'recibe_id') as $filas)
				@php $total = $suma($filas); @endphp
				<article class="ds-tarjeta ds-recibir" aria-label="Dinero que tiene {{ $filas[0]->recibe }}">
					<div class="ds-cabeza">
						<h3>{{ $filas[0]->recibe }} tiene dinero de esta sucursal</h3>
						<span class="ds-estado"><i class="fa fa-hand-holding-dollar" aria-hidden="true"></i> Pendiente de recibir</span>
					</div>
					<p>El cliente ya pagó y su contrato está al día. Podrá confirmar la recepción cuando {{ $filas[0]->recibe }} registre que entregó el dinero al mensajero.</p>
					<dl class="ds-datos">
						<div><dt>Pagado por los clientes</dt><dd class="ds-valor">${{ pesos($total) }}</dd></div>
						<div><dt>Pendiente de recibir</dt><dd class="ds-valor">${{ pesos($total) }}</dd></div>
						<div><dt>Recibido aquí</dt><dd class="ds-valor">$0</dd></div>
					</dl>
					@include('movimientos.cuentas_sedes.prorrogas', ['filas' => $filas])
				</article>
				@endforeach
				@if ($traslados === [] && $prorrogas === [])<p class="ds-vacio"><i class="fa fa-circle-check" aria-hidden="true"></i> Ninguna sucursal tiene dinero de esta.</p>@endif
			@elseif ($ver === 'reporte')
				@foreach ($demorados as $d)
				<p class="alert alert-{{ $d['atrasado'] ? 'danger' : 'warning' }}"><strong>{{ $d['texto'] }}.</strong> {{ $d['detalle'] }}</p>
				@endforeach
				<div class="table-responsive">
					<table class="table table-hover ds-tabla">
						<caption class="sr-only">Dinero sin conciliar por sucursal</caption>
						<thead><tr><th scope="col">Sucursal</th><th scope="col" class="ds-num">Debe entregar</th><th scope="col" class="ds-num">Debe recibir</th><th scope="col" class="ds-num">Envió y está en tránsito</th><th scope="col" class="ds-num">Le faltó recibir</th></tr></thead>
						<tbody>
							@forelse ($consolidado as $f)
							<tr>
								<th scope="row"><a href="{{ base_url('cuentas_sedes?ver=reporte&sucursal='.(int) $f->id.'&desde='.$desde.'&hasta='.$hasta) }}">{{ $f->sede }}</a></th>
								@foreach (['entregar' => 'Debe entregar', 'recibir' => 'Debe recibir', 'transito' => 'Envió y está en tránsito', 'faltante' => 'Le faltó recibir'] as $c => $titulo)<td data-t="{{ $titulo }}" class="ds-num">${{ pesos((float) $f->{$c}) }}</td>@endforeach
							</tr>
							@empty
							<tr><td colspan="5">Todas las sucursales están a paz y salvo.</td></tr>
							@endforelse
						</tbody>
						@if ($consolidado !== [])
						<tfoot><tr class="table-active"><th scope="row">Total</th>@foreach (['entregar' => 'Debe entregar', 'recibir' => 'Debe recibir', 'transito' => 'Envió y está en tránsito', 'faltante' => 'Le faltó recibir'] as $c => $titulo)<td data-t="{{ $titulo }}" class="ds-num"><strong>${{ pesos(array_sum(array_map(fn ($f) => (float) $f->{$c}, $consolidado))) }}</strong></td>@endforeach</tr></tfoot>
						@endif
					</table>
				</div>
				<p>«Debe entregar» y «Debe recibir» son el mismo dinero visto desde cada sucursal. No se descuenta una deuda con otra.</p>
				@if ($elegida)
				<h2 class="mt-4">Detalle de {{ $elegida->sede }}</h2>
				@if ($prorrogas !== [])@include('movimientos.cuentas_sedes.prorrogas', ['filas' => $prorrogas])@endif
				@if ($traslados !== [])@include('movimientos.cuentas_sedes.lista_traslados', ['vacio' => '', 'puedeOperar' => false])@endif
				@endif
				<h2 class="mt-4">Por fechas</h2>
				@include('movimientos.cuentas_sedes.fechas')
				<h3 class="mb-2">Pagadas por banco{{ $elegida ? ' de '.$elegida->sede : '' }}</h3>
				@include('movimientos.cuentas_sedes.banco')
				<h3 class="mt-4 mb-2">Efectivo por empleado</h3>
				<div class="table-responsive">
					<table class="table table-hover ds-tabla">
						<caption class="sr-only">Dinero de otras sucursales por empleado</caption>
						<thead><tr><th scope="col">Sucursal</th><th scope="col">Empleado</th><th scope="col" class="ds-num">Cobró</th><th scope="col" class="ds-num">Entregó</th><th scope="col" class="ds-num">Recibió</th></tr></thead>
						<tbody>
							@forelse ($empleados as $f)
							<tr><td data-t="Sucursal">{{ $f->sede }}</td><td data-t="Empleado">{{ $f->usuario }}</td>@foreach (['cobro' => 'Cobró', 'entrego' => 'Entregó', 'recibio' => 'Recibió'] as $c => $titulo)<td data-t="{{ $titulo }}" class="ds-num">${{ pesos((float) $f->{$c}) }}</td>@endforeach</tr>
							@empty
							<tr><td colspan="5">No hubo movimientos en esas fechas.</td></tr>
							@endforelse
						</tbody>
					</table>
				</div>
			@elseif ($ver === 'banco')
				<p>La cuenta del banco es la misma para todas las sucursales: este dinero no se entrega ni se debe. La lista muestra dónde se pagó y de qué sucursal es el contrato.</p>
				@include('movimientos.cuentas_sedes.fechas')
				@include('movimientos.cuentas_sedes.banco')
			@else
				@include('movimientos.cuentas_sedes.lista_traslados', ['vacio' => ['transito' => 'No hay dinero en camino.', 'diferencias' => 'No hay diferencias por revisar.'][$ver] ?? 'Todavía no hay traslados.'])
			@endif
		</div>
	</div>
</section>
@endsection

@section('scripts')
<script nonce="{!! csp_nonce() !!}">
	document.querySelectorAll('.ds-entrega').forEach(function (form) {
		var total = form.querySelector('[data-total]');
		if (!total) {
			return;
		}
		form.addEventListener('change', function () {
			var marcadas = Array.prototype.slice.call(form.querySelectorAll('input[type=checkbox]:checked'));
			total.textContent = '$' + marcadas.reduce(function (t, m) { return t + Number(m.dataset.valor); }, 0).toLocaleString('es-CO');
			form.querySelector('button[type=submit]').disabled = marcadas.length === 0;
		});
	});
</script>
@endsection
