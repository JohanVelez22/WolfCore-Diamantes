@extends('layouts.ci')

{{-- WCD-FIN-007 · Abonos a capital de la sede. Datos de AbonoCapitalController::lista. --}}
@php $dia = fn (?string $f): string => $f ? date('d/m/Y', (int) strtotime($f)) : ''; @endphp

@section('contenido')
<style nonce="{{ csp_nonce() }}">
	.ac-dato { display: block; white-space: nowrap; }
	td[data-t="Contrato"] .ac-dato { white-space: normal; }
	.ac-tabla td { vertical-align: middle; }
	.ac-acciones .btn, .ac-acciones summary { min-height: 48px; display: inline-flex; align-items: center; gap: 8px; }
	.ac-acciones summary { padding: 0 12px; cursor: pointer; font-weight: 600; }
	.ac-acciones details[open] { min-width: 220px; }
	.ac-buscar { gap: 12px; }
	.ac-buscar .form-control, .ac-buscar .btn { min-height: 48px; margin: 0; }
	/* En pantallas angostas cada abono es una tarjeta con sus títulos */
	@media (max-width: 1339.98px) {
		.ac-tabla, .ac-tabla tbody, .ac-tabla tr, .ac-tabla td { display: block; width: 100%; }
		.ac-tabla tbody { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 320px), 1fr)); gap: 12px; }
		.ac-tabla thead { position: absolute; width: 1px; height: 1px; overflow: hidden; clip-path: inset(50%); }
		.ac-tabla tr { padding: 8px 14px; border: 1px solid var(--dl-borde, #c5d0dc); border-radius: 12px; }
		.ac-tabla td { padding: 6px 0; border: 0; overflow-wrap: anywhere; }
		.ac-tabla .ac-dato { white-space: normal; }
		.ac-tabla td[data-t] { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 4px 16px; text-align: right; }
		.ac-tabla td[data-t]::before { content: attr(data-t); font-weight: 600; }
		.ac-tabla td[data-t] > * { margin-left: auto; }
		.wc-nueva .ac-tabla td[data-t] { flex-wrap: nowrap; }
		.wc-nueva .ac-tabla td[data-t]::before { flex: none; }
		.wc-nueva .ac-tabla td[data-t] > * { min-width: 0; }
	}
	@media (max-width: 359px) { .wc-nueva .ac-tabla td[data-t] { flex-wrap: wrap; } }
</style>
<section class="section-container">
	<div class="content-wrapper">
		<div class="content-heading">
			<div>Abonos a capital <i class="fa fa-piggy-bank" aria-hidden="true"></i> <small>El contrato sigue igual; solo baja el capital</small></div>
		</div>
		<form class="form-inline ac-buscar mb-3" method="get" action="{{ base_url('abonos_capital') }}">
			<label class="mb-0" for="acContrato">Contrato</label>
			<input type="number" class="form-control" id="acContrato" name="contrato" min="1" value="{{ $contrato ?: '' }}">
			<button type="submit" class="btn btn-primary"><i class="fa fa-search" aria-hidden="true"></i> Buscar</button>
		</form>
		<div class="card"><div class="card-body">
			@if ($abonos === [])
				<p class="mb-0">No hay abonos a capital {{ $contrato ? 'de ese contrato' : 'registrados' }}. Se registran en Retroventas, con la casilla Abono.</p>
			@else
			<div class="table-responsive">
				<table class="table table-hover mb-0 ac-tabla">
					<caption class="sr-only">Abonos a capital registrados</caption>
					<thead><tr><th scope="col">Abono</th><th scope="col">Contrato</th><th scope="col" class="text-right">Capital</th><th scope="col" class="text-right">Abonó</th><th scope="col" class="text-right">Intereses</th><th scope="col">Pago hasta</th><th scope="col">Estado</th><th scope="col">Acciones</th></tr></thead>
					<tbody>
						@foreach ($abonos as $a)
						<tr>
							<td data-t="Abono"><span><strong>No. {{ $a->numero }}</strong> <span class="ac-dato">{{ $dia($a->fecha) }}</span></span></td>
							<td data-t="Contrato"><span><strong>{{ $a->contrato }}</strong> <span class="ac-dato">{{ $a->cliente }}</span></span></td>
							<td data-t="Capital" class="text-right"><span><span class="ac-dato">Antes ${{ pesos((float) $a->capital_antes) }}</span> <strong class="ac-dato">Ahora ${{ pesos((float) $a->capital_despues) }}</strong></span></td>
							<td data-t="Abonó" class="text-right"><strong>${{ pesos((float) $a->valor) }}</strong></td>
							<td data-t="Intereses" class="text-right">${{ pesos((float) $a->interes) }}</td><td data-t="Pago hasta">{{ $dia($a->pago_hasta) }}</td>
							<td data-t="Estado"><span class="badge badge-{{ $a->activo === 't' ? 'success' : 'secondary' }}" title="{{ $a->motivo }}">{{ $a->activo === 't' ? 'Activo' : 'Anulado' }}</span></td>
							<td class="ac-acciones">
								<a class="btn btn-info" href="{{ base_url('abono_capital_tiquete?id='.(int) $a->id) }}" target="_blank" rel="noopener" aria-label="Imprimir el abono {{ $a->numero }}"><i class="fa fa-print" aria-hidden="true"></i> Imprimir</a>
								@if ($puedeAnular && $a->ultimo === 't')
								<details>
									<summary>Anular</summary>
									<form action="{{ base_url('abono_capital_anular') }}" method="post" class="mt-2">
										<input type="hidden" name="id" value="{{ (int) $a->id }}">
										<p class="mb-2">Sale de caja el abono (${{ pesos((float) $a->valor) }}). Los intereses se anulan aparte en Anular.</p>
										<input type="text" class="form-control mb-2" name="motivo" minlength="10" maxlength="200" required placeholder="Motivo" aria-label="Motivo de la anulación del abono {{ $a->numero }}">
										<button type="submit" class="btn btn-danger">Anular el abono</button>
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
