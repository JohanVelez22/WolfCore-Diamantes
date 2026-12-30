@extends('layouts.ci')

{{-- WCD-REQ-011 · Acta de remate. Solo lee: imprimirla no repite movimientos. La compra de los artículos es aparte (remates.articulos). --}}
@section('contenido')
@include('remates.estilos')
@php
	$pesos = fn ($v) => '$'.number_format((float) $v, 0, ',', '.');
	$rematados = array_values(array_filter($acta->detalle, fn ($d) => $d->grupo === 'REMATADO'));
	$resto = array_filter($acta->detalle, fn ($d) => in_array($d->grupo, ['APLAZADO', 'REVISAR', 'CANDIDATO'], true));
	$faltan = array_sum(array_map(fn ($d) => $d->retiro_estado === 't' ? (int) $d->por_comprar : 0, $rematados));
@endphp
<section class="section-container"><div class="content-wrapper dl-tablero"><div class="container-fluid rm">
	<div class="rm-titulo"><div><h1>Acta de remate N.º {{ $acta->numero }} <i class="fa fa-file-signature" aria-hidden="true"></i></h1><p class="rm-guia">Constancia del remate confirmado. Imprimirla no repite ningún movimiento</p></div>
		<div class="rm-acciones"><a class="btn btn-primary rm-boton" target="_blank" rel="noopener" href="{{ base_url('remates_acta?formato=pdf&id='.$acta->acta_id) }}"><i class="fa fa-print" aria-hidden="true"></i> Imprimir PDF</a><a class="btn rm-boton rm-suave" href="{{ base_url('remates_acta?formato=excel&id='.$acta->acta_id) }}"><i class="fa fa-file-excel" aria-hidden="true"></i> Bajar Excel</a><a class="btn rm-boton rm-suave" href="{{ base_url('remates_historial') }}"><i class="fa fa-clock-rotate-left" aria-hidden="true"></i> Historial</a></div></div>
	<div class="rm-bloque"><dl class="rm-datos">
		@foreach (['Sucursal' => $acta->sede, 'Fecha del remate' => date('d/m/Y', strtotime($acta->fecha)), 'Confirmó' => $acta->usuario, 'Hora' => $acta->hora, 'Contratos rematados' => $acta->contratos, 'Artículos' => $acta->articulos, 'Clientes' => $acta->clientes,
			'Capital' => $pesos($acta->capital), 'Sobrecosto' => $pesos($acta->sobrecosto), 'Aplazados' => $acta->aplazados, 'Por revisar' => $acta->por_revisar, 'Renovados en el periodo' => $acta->renovados] as $t => $v)
			<div><dt>{{ $t }}</dt><dd>{{ $v }}</dd></div>
		@endforeach
	</dl>@if ($acta->observacion)<p class="rm-observa">{{ $acta->observacion }}</p>@endif</div>
	@if ($faltan > 0)<div class="rm-aviso"><p><strong>{{ $faltan === 1 ? 'Falta comprar 1 artículo' : 'Faltan por comprar '.$faltan.' artículos' }} de este remate.</strong> Rematar no compra nada: se hace aparte, uno por uno o varios juntos.</p><a class="btn btn-primary rm-boton" href="{{ base_url('remates_articulos?acta='.$acta->acta_id) }}">Ver artículos por comprar</a></div>@endif
	<h2 class="h4">Contratos rematados</h2>
	<table class="rm-tabla">
		<caption class="sr-only">Contratos rematados</caption>
		<thead><tr><th scope="col">Contrato</th><th scope="col">Cliente</th><th scope="col">Artículos</th><th scope="col" class="rm-num">Meses</th><th scope="col" class="rm-num">Capital</th><th scope="col" class="rm-num">Retiro</th><th scope="col">Compra</th></tr></thead>
		<tbody>
			@foreach ($rematados as $d)
				<tr><td data-t="Contrato"><strong>{{ $d->numero }}</strong></td><td data-t="Cliente">{{ $d->cliente }}</td><td data-t="Artículos">{!! str_replace('/', '/<wbr>', e($d->articulos)) !!}</td><td data-t="Meses" class="rm-num">{{ $d->meses_vencidos }}</td><td data-t="Capital" class="rm-num">{{ $pesos($d->capital) }}</td><td data-t="Retiro" class="rm-num">{{ $d->retiro }}</td>
					<td data-t="Compra">@if ($d->retiro_estado !== 't')Retiro anulado @elseif ((int) $d->por_comprar > 0)<span class="rm-estado rm-c-ATENCION">Falta comprar {{ $d->por_comprar }}</span>@else<span class="rm-estado rm-c-LISTO">Comprado</span>@endif</td></tr>
			@endforeach
		</tbody>
	</table>
	@if ($resto !== [])
		<h2 class="h4 mt-4">Quedaron por fuera</h2>
		<table class="rm-tabla"><caption class="sr-only">Contratos que quedaron por fuera</caption>
			<thead><tr><th scope="col">Contrato</th><th scope="col">Cliente</th><th scope="col" class="rm-num">Capital</th><th scope="col">Estado</th><th scope="col">Motivo</th></tr></thead>
			<tbody>@foreach ($resto as $d)<tr><td data-t="Contrato"><strong>{{ $d->numero }}</strong></td><td data-t="Cliente">{{ $d->cliente }}</td><td data-t="Capital" class="rm-num">{{ $pesos($d->capital) }}</td><td data-t="Estado"><span class="rm-estado rm-c-{{ $d->grupo }}">{{ App\Services\Remates\CentroRematesService::CASOS[$d->codigo] ?? $d->codigo }}</span></td><td data-t="Motivo">{{ $d->explicacion }}</td></tr>@endforeach</tbody></table>
	@endif
</div></div></section>
@endsection
