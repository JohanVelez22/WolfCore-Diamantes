@extends('layouts.ci')

{{-- WCD-REQ-005 (R-009) · Informe de bajas para el contador (no existe en CodeIgniter). Variables: $filas, $desde, $hasta, $sede, $opciones. --}}
@php
	$costo = array_sum(array_map(fn ($b) => (float) $b->costo, $filas));
	$venta = array_sum(array_map(fn ($b) => (float) $b->venta, $filas));
	$parametros = http_build_query(array('desde' => $desde, 'hasta' => $hasta, 'sede' => $sede));
@endphp
@section('contenido')
	<section class="section-container">
		<div class="content-wrapper dl-tablero">
			<div class="content-heading">
				<div>
					Bajas de Artículos <i class="fa fa-thumbs-down"></i>
					<small>Artículos propios que salieron del inventario, para el contador. El asiento contable todavía no se envía a Mekano.</small>
				</div>
			</div>
			<form class="form-row align-items-end mb-3 d-print-none" method="get" action="{!! base_url('informe_bajas') !!}" id="formBajas">
				<div class="col-6 col-md-2 mb-2"><label for="bajDesde">Desde</label><input type="date" class="form-control" id="bajDesde" name="desde" value="{{ $desde }}"></div>
				<div class="col-6 col-md-2 mb-2"><label for="bajHasta">Hasta</label><input type="date" class="form-control" id="bajHasta" name="hasta" value="{{ $hasta }}"></div>
				<div class="col-md-4 mb-2"><label for="bajSede">Sede</label>
					<select class="form-control" id="bajSede" name="sede">
						@foreach ($opciones as $id => $nombre)
							<option value="{{ $id }}" @selected((string) $id === $sede)>{{ $nombre }}</option>
						@endforeach
						@if (count($opciones) > 1)
							<option value="todas" @selected($sede === 'todas')>Todas las sedes</option>
						@endif
					</select></div>
				<div class="col-md-4 mb-2 d-flex">
					<button type="submit" class="btn btn-primary mr-2"><i class="fa fa-magnifying-glass" aria-hidden="true"></i> Consultar</button>
					<a class="btn btn-secondary" id="bajExcel" href="{!! base_url('informe_bajas_exportar') !!}?{{ $parametros }}"><i class="fa fa-file-excel" aria-hidden="true"></i> Excel</a>
				</div>
			</form>
			<div class="row dl-kpis mb-3">
				@foreach (array(array('Bajas', count($filas), 'danger', 'fa-box-archive'), array('Costo', '$ '.pesos($costo), 'warning', 'fa-coins'), array('Valor de venta', '$ '.pesos($venta), 'info', 'fa-tag')) as $k)
					<div class="col-6 col-lg-4 d-flex"><article class="dl-kpi dl-kpi-listo" data-tono="{{ $k[2] }}"><span class="dl-kpi-icono" aria-hidden="true"><i class="fa {{ $k[3] }}"></i></span>
						<div class="dl-kpi-cuerpo"><h3 class="dl-kpi-titulo">{{ $k[0] }}</h3><p class="dl-kpi-valor">{{ $k[1] }}</p></div></article></div>
				@endforeach
			</div>
			<div class="card mb-3">
				<div class="card-body">
					<div class="table-responsive">
						<table class="table table-sm table-hover mb-0" id="tblBajas">
							<thead><tr><th scope="col">Fecha</th>@if ($sede === 'todas')<th scope="col">Sede</th>@endif<th scope="col">Compra</th><th scope="col">Artículos</th><th scope="col" class="text-right">Costo</th>
								<th scope="col" class="text-right">Valor de venta</th><th scope="col">Motivo</th><th scope="col">Solicitó</th><th scope="col">Aprobó</th></tr></thead>
							<tbody>
								@forelse ($filas as $b)
									<tr>
										<td class="text-nowrap">{{ $b->fecha }}</td>
										@if ($sede === 'todas')<td>{{ $b->sede }}</td>@endif
										<td>{{ $b->compra_compra }}<br><small class="text-muted">{{ $b->tipo }}</small></td>
										<td>{{ $b->articulos }}</td>
										<td class="text-right text-nowrap">$ {{ pesos($b->costo) }}</td>
										<td class="text-right text-nowrap">$ {{ pesos($b->venta) }}</td>
										<td>{{ $b->motivo ?: 'Sin motivo registrado' }}</td>
										<td>{{ $b->solicito ?: 'Sin solicitud' }}</td>
										<td>{{ $b->aprobo ?: 'Sin registro' }}@if ($b->peticion_id)<br><small class="text-muted">Petición N.º {{ $b->peticion_id }}</small>@endif</td>
									</tr>
								@empty
									<tr><td colspan="9" class="text-muted">No hay bajas en estas fechas.</td></tr>
								@endforelse
							</tbody>
							@if ($filas)
							<tfoot><tr><th colspan="{{ $sede === 'todas' ? 4 : 3 }}">Total</th><th class="text-right text-nowrap">$ {{ pesos($costo) }}</th><th class="text-right text-nowrap">$ {{ pesos($venta) }}</th><th colspan="3"></th></tr></tfoot>
							@endif
						</table>
					</div>
					<small class="text-muted">«Sin solicitud»: bajas anteriores a esta regla y oro enviado a fundición desde Oro en Desuso.</small>
				</div>
			</div>
		</div>
	</section>
@endsection
