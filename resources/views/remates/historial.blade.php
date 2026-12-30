@extends('layouts.ci')

{{-- WCD-REQ-011 · Historial de remates (165). $lotes de ActasRemateService::historial, también los hechos por las pantallas de siempre. --}}
@section('contenido')
@include('remates.estilos')
@php $estados = ['A' => ['Abierto', 'APLAZADO'], 'C' => ['Confirmado', 'LISTO'], 'X' => ['Cancelado', 'VIGENTE']]; @endphp
<section class="section-container"><div class="content-wrapper dl-tablero"><div class="container-fluid rm">
	<div class="rm-titulo"><div><h1>Historial de remates <i class="fa fa-clock-rotate-left" aria-hidden="true"></i></h1><p class="rm-guia">Remates preparados, confirmados y cancelados de esta sucursal</p></div><a class="btn rm-boton rm-suave" href="{{ base_url('centro_remates') }}"><i class="fa fa-gavel" aria-hidden="true"></i> Ir al remate</a></div>
	@if ($lotes === [])<p>Todavía no hay remates preparados en esta sucursal.</p>@else
	<table class="rm-tabla">
		<caption class="sr-only">Remates de la sucursal</caption>
		<thead><tr><th scope="col">Fecha</th><th scope="col">Estado</th><th scope="col">Preparó</th><th scope="col">Cerró</th><th scope="col" class="rm-num">Rematados</th><th scope="col" class="rm-num">Capital</th><th scope="col">Acta</th></tr></thead>
		<tbody>
			@foreach ($lotes as $l)
				@php [$estado, $color] = $estados[$l->lote_estado] ?? [$l->lote_estado, 'VIGENTE']; @endphp
				<tr>
					<td data-t="Fecha">{{ date('d/m/Y', strtotime($l->fecha)) }}</td><td data-t="Estado"><span class="rm-estado rm-c-{{ $color }}">{{ $estado }}</span></td>
					<td data-t="Preparó"><span>{{ $l->preparo }}<small class="d-block">{{ $l->creado }}</small></span></td><td data-t="Cerró"><span>{{ $l->cerro ?? '-' }}<small class="d-block">{{ $l->cerrado }}</small></span></td>
					<td data-t="Rematados" class="rm-num">{{ $l->rematados ?? 0 }}</td><td data-t="Capital" class="rm-num">{{ $l->capital === null ? '-' : '$'.number_format((float) $l->capital, 0, ',', '.') }}</td>
					<td data-t="Acta">@if ($l->acta_id)<a class="btn rm-boton rm-suave" href="{{ base_url('remates_acta?id='.$l->acta_id) }}"><i class="fa fa-file-lines" aria-hidden="true"></i> Acta {{ $l->numero }}</a>@else Sin acta @endif</td>
				</tr>
			@endforeach
		</tbody>
	</table>
	@endif
</div></div></section>
@endsection
