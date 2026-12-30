@extends('layouts.ci')

{{-- WCD-REQ-011 · Aplazamientos (161) y Promesas de pago (162). $filas de CentroRematesService::seguimiento. Los avisos son internos: nada se envía al cliente. --}}
@section('contenido')
@include('remates.estilos')
@php
	$grupos = $promesas
		? ['autorizar' => ['Por autorizar', 'REVISAR'], 'vencida' => ['Vencidas', 'ATENCION'], 'hoy' => ['Para hoy', 'APLAZADO'], 'manana' => ['Para mañana', 'APLAZADO'], 'luego' => ['Más adelante', 'VIGENTE'], 'cerrado' => ['Cerradas (90 días)', 'LISTO']]
		: ['autorizar' => ['Por autorizar', 'REVISAR'], 'verificar' => ['Por verificar', 'REVISAR'], 'vencida' => ['Vencidos', 'ATENCION'], 'hoy' => ['Para hoy', 'APLAZADO'], 'manana' => ['Para mañana', 'APLAZADO'], 'luego' => ['Más adelante', 'VIGENTE'], 'cerrado' => ['Cerrados (90 días)', 'LISTO']];
	$estados = ['VIGENTE' => 'Vigente', 'CUMPLIDO' => 'Cumplido', 'INCUMPLIDO' => 'No cumplió', 'RECHAZADO' => 'No autorizado', 'RESUELTO' => 'Resuelto', 'REEMPLAZADO' => 'Cambiado por otro'];
	$cuenta = array_count_values(array_map(fn ($f) => isset($grupos[$f->cuando]) ? $f->cuando : 'luego', $filas));
@endphp
<section class="section-container"><div class="content-wrapper dl-tablero"><div class="container-fluid rm">
	<div class="rm-titulo"><div><h1>{{ $tittle }} <i class="fa {{ $promesas ? 'fa-handshake' : 'fa-calendar-check' }}" aria-hidden="true"></i></h1><p class="rm-guia">{{ $promesas ? 'Clientes que se comprometieron a pagar y la fecha que dieron' : 'Contratos que no entran al remate por ahora, con su motivo y su fecha' }}</p></div><a class="btn rm-boton rm-suave" href="{{ base_url('centro_remates') }}"><i class="fa fa-gavel" aria-hidden="true"></i> Ir al remate</a></div>
	<div class="rm-tarjetas" role="group" aria-label="Filtrar">
		@foreach ($grupos as $clave => [$nombre, $color])
			<button type="button" class="rm-tarjeta rm-c-{{ $color }}" data-ver="{{ $clave }}" aria-pressed="false"><span>{{ $nombre }}</span><b>{{ $cuenta[$clave] ?? 0 }}</b></button>
		@endforeach
	</div>
	<div class="rm-filtros"><div><label for="rmBuscar">Buscar</label><input type="search" class="form-control" id="rmBuscar" autocomplete="off" placeholder="Contrato, cliente o motivo"></div></div>
	<p id="rmCuenta" role="status" aria-live="polite" class="mb-2"></p>
	<table class="rm-tabla">
		<caption class="sr-only">{{ $tittle }}</caption>
		<thead><tr><th scope="col">Contrato</th><th scope="col">Cliente</th><th scope="col" class="rm-num">Capital</th><th scope="col">Motivo</th><th scope="col">Registro</th><th scope="col">Estado y fecha</th><th scope="col">Acción</th></tr></thead>
		<tbody>
			@foreach ($filas as $f)
				@php $g = isset($grupos[$f->cuando]) ? $f->cuando : 'luego'; @endphp
				<tr data-grupo="{{ $g }}">
					<td data-t="Contrato"><strong>{{ $f->numero }}</strong></td>
					<td data-t="Cliente"><span>{{ $f->cliente }}<small class="d-block">{{ $f->telefono }}</small></span></td>
					<td data-t="Capital" class="rm-num">${{ number_format((float) $f->capital, 0, ',', '.') }}</td>
					<td data-t="Motivo"><span><strong>{{ $f->motivo }}</strong><small class="d-block">{{ $f->texto }} {{ $f->observacion }}</small><small class="d-block">{{ $f->veces > 1 ? 'Aplazado '.$f->veces.' veces' : '' }}</small></span></td>
					<td data-t="Registro"><span>Registró: <strong>{{ $f->usuario }}</strong><small class="d-block">{{ $f->creado }}</small>@if ($f->autoriza)Autorizó: <strong>{{ $f->autoriza }}</strong><small class="d-block">{{ $f->autorizado }}</small>@else Sin autorizar @endif</span></td>
					<td data-t="Estado y fecha"><span><span class="rm-estado rm-c-{{ in_array($f->estado, ['INCUMPLIDO', 'RECHAZADO'], true) ? 'REVISAR' : $grupos[$g][1] }}">{{ $g === 'cerrado' ? ($estados[$f->estado] ?? $f->estado) : rtrim(['vencida' => 'Venció', 'autorizar' => 'Falta autorizar', 'verificar' => 'Por verificar', 'hoy' => 'Es hoy', 'manana' => 'Es mañana', 'luego' => 'Vigente'][$g]) }}</span><small class="d-block">{{ $f->fecha_compromiso ? 'Hasta el '.date('d/m/Y', strtotime($f->fecha_compromiso)) : 'Sin fecha' }}</small>@if ($f->resultado)<small class="d-block">{{ $f->resultado }}</small>@endif</span></td>
					<td>@if ($g === 'autorizar' && $gerencia)<div class="rm-acciones"><button type="button" class="btn btn-primary rm-boton" data-autorizar="{{ $f->id }}" data-aprueba="1" aria-label="Autorizar el contrato {{ $f->numero }}">Autorizar</button><button type="button" class="btn rm-boton rm-suave" data-autorizar="{{ $f->id }}" data-aprueba="0" data-numero="{{ $f->numero }}" aria-label="No autorizar el contrato {{ $f->numero }}">No autorizar</button></div>@elseif ($g !== 'cerrado')<a class="btn rm-boton rm-suave" href="{{ base_url('centro_remates?buscar='.$f->numero) }}" aria-label="Resolver el contrato {{ $f->numero }}">Resolver</a>@endif</td>
				</tr>
			@endforeach
		</tbody>
	</table>
	@if ($gerencia)
		<dialog class="rm-ventana" id="rmVNo" aria-labelledby="rmVNoT"><form method="dialog" id="rmFNo">
			<header><h2 id="rmVNoT"></h2></header>
			<div class="rm-cuerpo"><label for="rmNoNota">¿Por qué no se autoriza?</label><textarea class="form-control" id="rmNoNota" rows="3" minlength="5" maxlength="250" required></textarea></div>
			<footer><button type="button" class="btn rm-boton rm-suave" id="rmNoCerrar">Cancelar</button><button type="submit" class="btn btn-primary rm-boton">No autorizar</button></footer>
		</form></dialog>
	@endif
</div></div></section>
@endsection

@section('scripts')
@include('remates.lista_script')
@if ($gerencia)
<script nonce="{!! csp_nonce() !!}">
(function () {
	var no = document.getElementById('rmVNo'), nota = document.getElementById('rmNoNota'), cual = null;
	function enviar(id, aprueba, b) {
		var f = new FormData();
		f.append(document.querySelector('meta[name=csrf-name]').content, document.querySelector('meta[name=csrf-token]').content);
		f.append('aplazamientos[]', id);
		f.append('aprueba', aprueba);
		f.append('nota', nota.value);
		b.disabled = true;
		fetch(base_url('centro_remates_autorizar'), { method: 'POST', body: f, credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' } }).then(function (r) { return r.json(); })
			.catch(function () { return { error: 'No hay conexión. Revise la red e intente de nuevo.' }; }).then(function (r) { if (r.error) { b.disabled = false; window.swal('No se pudo', r.error, 'error'); return; } window.location.reload(); });
	}
	document.querySelectorAll('[data-autorizar]').forEach(function (b) {
		b.addEventListener('click', function () {
			if (b.dataset.aprueba === '1') { enviar(b.dataset.autorizar, 1, b); return; }
			cual = b;
			nota.value = '';
			document.getElementById('rmVNoT').textContent = 'Contrato ' + b.dataset.numero;
			no.showModal();
		});
	});
	document.getElementById('rmNoCerrar').addEventListener('click', function () { no.close(); });
	document.getElementById('rmFNo').addEventListener('submit', function (e) { e.preventDefault(); enviar(cual.dataset.autorizar, 0, e.submitter || cual); });
})();
</script>
@endif
@endsection
