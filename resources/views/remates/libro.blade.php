@extends('layouts.ci')

{{-- WCD-REQ-019 · Libro de remate mayores (36 o 56): reemplaza el libro escrito a mano. $filas de ActasRemateService::libroMayores. --}}
@section('contenido')
@include('remates.estilos')
@php
	$si = fn ($v) => $v === true || $v === 't';
	$pesos = fn ($v) => '$'.number_format((float) $v, 0, ',', '.');
	$validas = array_filter($filas, fn ($f) => ! $si($f->anulada));
	$pdf = base_url('libro_remate_mayores?'.http_build_query(['formato' => 'pdf', 'desde' => $desde, 'hasta' => $hasta, 'numero' => $numero]));
@endphp
<section class="section-container"><div class="content-wrapper dl-tablero"><div class="container-fluid rm">
	<div class="rm-titulo"><div><h1>Libro de remate mayores <i class="fa fa-book" aria-hidden="true"></i></h1><p class="rm-guia">Compras vencidas de almacén mayores, con el contrato del que salieron</p></div>@if ($filas !== [])<a class="btn btn-primary rm-boton" target="_blank" rel="noopener" href="{{ $pdf }}"><i class="fa fa-file-pdf" aria-hidden="true"></i> PDF para imprimir</a>@endif</div>
	<form method="get" action="{{ base_url('libro_remate_mayores') }}" class="rm-mas align-items-end">
		<div><label for="rmDesde">Desde</label><input type="date" class="form-control" id="rmDesde" name="desde" value="{{ $desde }}" required></div>
		<div><label for="rmHasta">Hasta</label><input type="date" class="form-control" id="rmHasta" name="hasta" value="{{ $hasta }}" required></div>
		<div><label for="rmNumero">O una sola compra</label><input type="text" inputmode="numeric" pattern="[0-9]*" maxlength="9" class="form-control" id="rmNumero" name="numero" value="{{ $numero }}" placeholder="Número"></div>
		<div><button class="btn btn-primary rm-boton w-100"><i class="fa fa-magnifying-glass" aria-hidden="true"></i> Ver</button></div>
	</form>
	<p><strong>{{ $titulo }}</strong></p>
	@if ($filas === [])<p>No hay compras de remate mayor en esa búsqueda.</p>@else
	<table class="rm-tabla">
		<caption class="sr-only">Compras de remate mayor</caption>
		<thead><tr><th scope="col">Compra</th><th scope="col">Fecha</th><th scope="col">Contrato</th><th scope="col">Descripción</th><th scope="col" class="rm-num">Valor compra</th><th scope="col" class="rm-num">Valor venta</th></tr></thead>
		<tbody>
			@foreach ($filas as $f)
				<tr>
					<td data-t="Compra"><strong>{{ $f->numero }}</strong></td><td data-t="Fecha">{{ date('d/m/Y', strtotime($f->fecha)) }}</td>
					<td data-t="Contrato"><span>{{ $f->contrato }}@unless ($si($f->existe))<span class="rm-ojo">No existe en esta sucursal</span>@endunless</span></td>
					<td data-t="Descripción"><span>{{ $f->articulos }}@if ($si($f->anulada))<span class="rm-ojo">Anulada, no suma</span>@endif</span></td>
					<td data-t="Valor compra" class="rm-num">{{ $pesos($f->compra) }}</td><td data-t="Valor venta" class="rm-num">{{ $pesos($f->venta) }}</td>
				</tr>
			@endforeach
			<tr><td data-t="Total"><strong>Total</strong></td><td data-t="Compras" colspan="3">{{ count($validas) }} {{ count($validas) === 1 ? 'compra' : 'compras' }}</td><td data-t="Valor compra" class="rm-num"><strong>{{ $pesos(array_sum(array_map(fn ($f) => (float) $f->compra, $validas))) }}</strong></td><td data-t="Valor venta" class="rm-num"><strong>{{ $pesos(array_sum(array_map(fn ($f) => (float) $f->venta, $validas))) }}</strong></td></tr>
		</tbody>
	</table>
	@endif
</div></div></section>
@endsection
