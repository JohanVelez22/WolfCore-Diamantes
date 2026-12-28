@extends('layouts.ci')

{{-- WCD-REQ-011 · Aplazamientos (161) y Promesas de pago (162). $filas de CentroRematesService::seguimiento. Los avisos son internos: nada se envía al cliente. --}}
@section('contenido')
@include('remates.estilos')
@php
	$grupos = $promesas
		? ['vencida' => ['Vencidas', 'ATENCION'], 'hoy' => ['Para hoy', 'APLAZADO'], 'manana' => ['Para mañana', 'APLAZADO'], 'luego' => ['Más adelante', 'VIGENTE'], 'cerrado' => ['Cerradas (90 días)', 'LISTO']]
		: ['verificar' => ['Por verificar', 'REVISAR'], 'vencida' => ['Vencidos', 'ATENCION'], 'hoy' => ['Para hoy', 'APLAZADO'], 'manana' => ['Para mañana', 'APLAZADO'], 'luego' => ['Más adelante', 'VIGENTE'], 'cerrado' => ['Cerrados (90 días)', 'LISTO']];
	$estados = ['VIGENTE' => 'Vigente', 'CUMPLIDO' => 'Cumplido', 'INCUMPLIDO' => 'No cumplió', 'REEMPLAZADO' => 'Cambiado por otro', 'CERRADO' => 'Cerrado'];
	$cuenta = array_count_values(array_map(fn ($f) => isset($grupos[$f->cuando]) ? $f->cuando : 'luego', $filas));
@endphp
<section class="section-container"><div class="content-wrapper dl-tablero"><div class="container-fluid rm">
	<div class="rm-titulo"><h1>{{ $tittle }}</h1><a class="btn rm-boton rm-suave" href="{{ base_url('centro_remates') }}">Ir al remate</a></div>
	<div class="rm-tarjetas" role="group" aria-label="Filtrar">
		@foreach ($grupos as $clave => [$nombre, $color])
			<button type="button" class="rm-tarjeta rm-c-{{ $color }}" data-ver="{{ $clave }}" aria-pressed="false"><span>{{ $nombre }}</span><b>{{ $cuenta[$clave] ?? 0 }}</b></button>
		@endforeach
	</div>
	<div class="rm-filtros"><div><label for="rmBuscar">Buscar</label><input type="search" class="form-control" id="rmBuscar" autocomplete="off" placeholder="Contrato, cliente o motivo"></div></div>
	<p id="rmCuenta" role="status" aria-live="polite" class="mb-2"></p>
	<table class="rm-tabla">
		<caption class="sr-only">{{ $tittle }}</caption>
		<thead><tr><th scope="col">Contrato</th><th scope="col">Cliente</th><th scope="col" class="rm-num">Capital</th><th scope="col">Motivo</th><th scope="col">Hasta</th><th scope="col">Estado</th><th scope="col">Acción</th></tr></thead>
		<tbody>
			@foreach ($filas as $f)
				@php $g = isset($grupos[$f->cuando]) ? $f->cuando : 'luego'; @endphp
				<tr data-grupo="{{ $g }}">
					<td data-t="Contrato"><strong>{{ $f->numero }}</strong></td>
					<td data-t="Cliente"><span>{{ $f->cliente }}<small class="d-block">{{ $f->telefono }}</small></span></td>
					<td data-t="Capital" class="rm-num">${{ number_format((float) $f->capital, 0, ',', '.') }}</td>
					<td data-t="Motivo"><span><strong>{{ $f->motivo }}</strong><small class="d-block">{{ $f->texto }} {{ $f->observacion }}</small><small class="d-block">{{ $f->usuario }}, {{ $f->creado }}{{ $f->veces > 1 ? '. Aplazado '.$f->veces.' veces' : '' }}</small></span></td>
					<td data-t="Hasta">{{ $f->fecha_compromiso ? date('d/m/Y', strtotime($f->fecha_compromiso)) : 'Sin fecha' }}</td>
					<td data-t="Estado"><span><span class="rm-estado rm-c-{{ $f->estado === 'INCUMPLIDO' ? 'REVISAR' : $grupos[$g][1] }}">{{ $g === 'cerrado' ? ($estados[$f->estado] ?? $f->estado) : rtrim(['vencida' => 'Venció', 'verificar' => 'Por verificar', 'hoy' => 'Es hoy', 'manana' => 'Es mañana', 'luego' => 'Vigente'][$g]) }}</span>@if ($f->resultado)<small class="d-block">{{ $f->resultado }}</small>@endif</span></td>
					<td>@if ($g !== 'cerrado')<a class="btn rm-boton rm-suave" href="{{ base_url('centro_remates?buscar='.$f->numero) }}" aria-label="Resolver el contrato {{ $f->numero }}">Resolver</a>@endif</td>
				</tr>
			@endforeach
		</tbody>
	</table>
</div></div></section>
@endsection

@section('scripts')
@include('remates.lista_script')
@endsection
