@extends('layouts.ci')

{{-- WCD-REQ-011 · Informes y actas (166). Cada gráfica es una tabla con su barra: se lee sin color, con lector de pantalla e impresa. --}}
@section('contenido')
@include('remates.estilos')
@php $enlace = fn ($formato) => base_url('remates_informes?'.http_build_query(['formato' => $formato, 'desde' => $desde, 'hasta' => $hasta, 'sedes' => $todas ? 'todas' : ''])); @endphp
<section class="section-container"><div class="content-wrapper dl-tablero"><div class="container-fluid rm">
	<div class="rm-titulo"><div><h1>Informes y actas <i class="fa fa-chart-column" aria-hidden="true"></i></h1><p class="rm-guia">Resultados de los remates entre dos fechas</p></div><div class="rm-acciones"><a class="btn btn-primary rm-boton" target="_blank" rel="noopener" href="{{ $enlace('pdf') }}"><i class="fa fa-file-pdf" aria-hidden="true"></i> PDF</a><a class="btn rm-boton rm-suave" href="{{ $enlace('excel') }}"><i class="fa fa-file-excel" aria-hidden="true"></i> Excel</a></div></div>
	@include('remates.rango', ['ruta' => 'remates_informes', 'sedes' => $puedeSedes ? $todas : null])
	<p><strong>{{ $titulo }}</strong></p>
	<div class="rm-graficas">
		@foreach ($informe as $b)
			@php $mayor = max([1, ...array_column($b['filas'], 1)]); @endphp
			<section class="rm-grafica"><h2>{{ $b['titulo'] }}</h2><p>{{ $b['nota'] }}</p>
				@if ($b['filas'] === [])<p>No hay registros en estas fechas.</p>@else
				<table><caption class="sr-only">{{ $b['titulo'] }}</caption>
					<thead><tr><th scope="col">{{ $b['columnas'][0] }}</th><td></td><th scope="col" class="rm-num">{{ $b['columnas'][1] }}</th><th scope="col" class="rm-num">{{ $b['columnas'][2] }}</th></tr></thead>
					<tbody>@foreach ($b['filas'] as [$nombre, $cantidad, $capital])<tr><th scope="row">{{ $nombre }}</th><td><svg aria-hidden="true"><rect height="18" rx="4" width="{{ round($cantidad * 100 / $mayor, 1) }}%"><title>{{ $nombre }}: {{ $cantidad }}</title></rect></svg></td><td class="rm-num" data-t="{{ $b['columnas'][1] }}">{{ number_format($cantidad, 0, ',', '.') }}</td><td class="rm-num">{{ $capital === null ? '' : '$'.number_format($capital, 0, ',', '.') }}</td></tr>@endforeach</tbody>
					<tfoot><tr><th scope="row">Total</th><td></td><td class="rm-num" data-t="{{ $b['columnas'][1] }}">{{ number_format(array_sum(array_column($b['filas'], 1)), 0, ',', '.') }}</td><td class="rm-num">${{ number_format(array_sum(array_column($b['filas'], 2)), 0, ',', '.') }}</td></tr></tfoot>
				</table>
				@endif
			</section>
		@endforeach
	</div>
	<h2 class="h4 mt-4">Actas de esta sucursal</h2>
	@forelse ($actas as $l)<a class="btn rm-boton rm-suave mb-2" href="{{ base_url('remates_acta?id='.$l->acta_id) }}"><i class="fa fa-file-lines" aria-hidden="true"></i> Acta {{ $l->numero }} del {{ date('d/m/Y', strtotime($l->fecha)) }}</a>@empty<p>Todavía no hay actas.</p>@endforelse
</div></div></section>
@endsection
