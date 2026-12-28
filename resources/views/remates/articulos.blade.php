@extends('layouts.ci')

{{-- WCD-REQ-011 · Artículos rematados (164): qué se remató y si ya entró al almacén. $articulos de ActasRemateService::articulos. --}}
@section('contenido')
@include('remates.estilos')
@php
	$grupo = fn ($a) => $a->ingreso === null ? 'falta' : 'entro';
	$cuenta = array_count_values(array_map($grupo, $articulos));
@endphp
<section class="section-container"><div class="content-wrapper dl-tablero"><div class="container-fluid rm">
	<div class="rm-titulo"><h1>Artículos rematados</h1><a class="btn rm-boton rm-suave" href="{{ base_url('remates_historial') }}">Historial</a></div>
	@include('remates.rango', ['ruta' => 'remates_articulos'])
	<div class="rm-tarjetas" role="group" aria-label="Filtrar">
		<button type="button" class="rm-tarjeta rm-c-ATENCION" data-ver="falta" aria-pressed="false"><span>Sin entrar al almacén</span><b>{{ $cuenta['falta'] ?? 0 }}</b></button>
		<button type="button" class="rm-tarjeta rm-c-LISTO" data-ver="entro" aria-pressed="false"><span>Ya en el almacén</span><b>{{ $cuenta['entro'] ?? 0 }}</b></button>
	</div>
	<div class="rm-filtros"><div><label for="rmBuscar">Buscar</label><input type="search" class="form-control" id="rmBuscar" autocomplete="off" placeholder="Contrato, artículo o categoría"></div></div>
	<p id="rmCuenta" role="status" aria-live="polite" class="mb-2"></p>
	@if (count($articulos) === 2000)<p class="rm-observa">Se muestran los 2.000 más recientes. Acorte las fechas para ver el resto.</p>@endif
	<table class="rm-tabla">
		<caption class="sr-only">Artículos rematados</caption>
		<thead><tr><th scope="col">Rematado</th><th scope="col">Contrato</th><th scope="col">Artículo</th><th scope="col">Categoría</th><th scope="col" class="rm-num">Costo</th><th scope="col">Almacén</th><th scope="col">Acta</th></tr></thead>
		<tbody>
			@foreach ($articulos as $a)
				<tr data-grupo="{{ $grupo($a) }}">
					<td data-t="Rematado">{{ date('d/m/Y', strtotime($a->fecha)) }}</td><td data-t="Contrato"><strong>{{ $a->numero }}</strong></td><td data-t="Artículo">{{ $a->articulo }}</td><td data-t="Categoría">{{ $a->categoria }}</td>
					<td data-t="Costo" class="rm-num">${{ number_format((float) $a->costo, 0, ',', '.') }}</td>
					<td data-t="Almacén">@if ($a->ingreso === null)<span class="rm-estado rm-c-ATENCION">Falta ingresar</span>@else<span>Código {{ $a->ingreso }}<small class="d-block">Precio ${{ number_format((float) $a->precio, 0, ',', '.') }}</small></span>@endif</td>
					<td data-t="Acta">@if ($a->fk_acta)<a href="{{ base_url('remates_acta?id='.$a->fk_acta) }}">Ver acta</a>@else Sin acta @endif</td>
				</tr>
			@endforeach
		</tbody>
	</table>
</div></div></section>
@endsection

@section('scripts')
@include('remates.lista_script')
@endsection
