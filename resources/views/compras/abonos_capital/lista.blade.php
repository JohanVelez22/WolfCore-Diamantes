@extends('layouts.ci')

{{-- WCD-FIN-007 · Abonos a capital de la sede. Datos de AbonoCapitalController::lista. --}}
@php $dia = fn (?string $f): string => $f ? date('d/m/Y', (int) strtotime($f)) : ''; @endphp

@section('contenido')
<section class="section-container">
	<div class="content-wrapper">
		<div class="content-heading">
			<div>Abonos a capital <i class="fa fa-piggy-bank" aria-hidden="true"></i> <small>El contrato sigue igual; solo baja el capital</small></div>
		</div>
		<form class="form-inline mb-3" method="get" action="{{ base_url('abonos_capital') }}">
			<label class="mr-2" for="acContrato">Contrato</label>
			<input type="number" class="form-control mr-2" id="acContrato" name="contrato" min="1" value="{{ $contrato ?: '' }}">
			<button type="submit" class="btn btn-primary"><i class="fa fa-search" aria-hidden="true"></i> Buscar</button>
		</form>
		<div class="card"><div class="card-body">
			@if ($abonos === [])
				<p class="mb-0">No hay abonos a capital {{ $contrato ? 'de ese contrato' : 'registrados' }}. Se registran en Retroventas, con la casilla Abono.</p>
			@else
			<div class="table-responsive">
				<table class="table table-sm table-hover mb-0">
					<thead><tr><th>No.</th><th>Fecha</th><th>Contrato</th><th>Cliente</th><th class="text-right">Capital antes</th><th class="text-right">Abono</th><th class="text-right">Capital ahora</th><th class="text-right">Intereses</th><th>Pago hasta</th><th>Estado</th><th></th></tr></thead>
					<tbody>
						@foreach ($abonos as $a)
						<tr>
							<td>{{ $a->numero }}</td><td>{{ $dia($a->fecha) }}</td><td>{{ $a->contrato }}</td><td>{{ $a->cliente }}</td>
							<td class="text-right">${{ pesos((float) $a->capital_antes) }}</td><td class="text-right">${{ pesos((float) $a->valor) }}</td>
							<td class="text-right">${{ pesos((float) $a->capital_despues) }}</td><td class="text-right">${{ pesos((float) $a->interes) }}</td><td>{{ $dia($a->pago_hasta) }}</td>
							<td><span class="badge badge-{{ $a->activo === 't' ? 'success' : 'secondary' }}" title="{{ $a->motivo }}">{{ $a->activo === 't' ? 'Activo' : 'Anulado' }}</span></td>
							<td class="text-right">
								<a class="btn btn-info btn-sm" href="{{ base_url('abono_capital_tiquete?id='.(int) $a->id) }}" target="_blank" rel="noopener" aria-label="Imprimir el abono {{ $a->numero }}"><i class="fa fa-print" aria-hidden="true"></i></a>
								@if ($puedeAnular && $a->ultimo === 't')
								<details>
									<summary class="text-nowrap">Anular</summary>
									<form action="{{ base_url('abono_capital_anular') }}" method="post" class="mt-2">
										<input type="hidden" name="id" value="{{ (int) $a->id }}">
										<p class="small mb-1">Sale de caja el abono (${{ pesos((float) $a->valor) }}). Los intereses se anulan aparte en Anular.</p>
										<input type="text" class="form-control form-control-sm mb-1" name="motivo" minlength="10" maxlength="200" required placeholder="Motivo" aria-label="Motivo de la anulación del abono {{ $a->numero }}">
										<button type="submit" class="btn btn-danger btn-sm">Anular el abono</button>
									</form>
								</details>
								@endif
							</td>
						</tr>
						@endforeach
					</tbody>
				</table>
			</div>
			@endif
		</div></div>
	</div>
</section>
@endsection
