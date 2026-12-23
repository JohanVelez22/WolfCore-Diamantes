@extends('layouts.ci')

{{-- WCD-FIN-008 · Cuentas entre sedes. Datos de CuentasSedesController::pantalla. --}}
@php
	$dia = fn (?string $fecha): string => $fecha ? date('d/m/Y', (int) strtotime($fecha)) : '';
	$totalCobrar = array_sum(array_map(fn ($f) => (float) $f->valor, $cobrar));
	$totalEntregar = array_sum(array_map(fn ($f) => (float) $f->valor, $entregar));
@endphp

@section('contenido')
<section class="section-container">
	<div class="content-wrapper dl-tablero">
		<div class="content-heading">
			<div>
				Cuentas entre sedes <i class="fa fa-people-arrows" aria-hidden="true"></i>
				<small>Prórrogas que se pagaron en una sede distinta a la del contrato</small>
			</div>
		</div>
		<div class="container-fluid">
			<section class="card border-info mb-4" aria-labelledby="csCobrar">
				<div class="card-header bg-info text-white d-flex justify-content-between flex-wrap">
					<h2 class="h5 mb-0" id="csCobrar"><i class="fa fa-hand-holding-dollar" aria-hidden="true"></i> Me deben: otra sede tiene plata de aquí</h2>
					<strong>${{ pesos($totalCobrar) }}</strong>
				</div>
				<div class="card-body">
					@if ($cobrar === [])
						<p class="mb-0"><i class="fa fa-circle-check" aria-hidden="true"></i> Ninguna sede le debe prórrogas.</p>
					@else
						<p>El cliente ya pagó y su contrato ya está al día. Cuando el mensajero le entregue la plata, marque las prórrogas y confirme.</p>
						<form action="{{ base_url('cuentas_sedes_confirmar') }}" method="post" id="formConfirmarSedes">
							<div class="table-responsive">
								<table class="table table-sm table-hover">
									<thead><tr>
										@if ($puedeConfirmar)<th><input type="checkbox" id="csTodas" aria-label="Marcar todas"></th>@endif
										<th>La tiene</th><th>Contrato</th><th>Cliente</th><th>Meses</th><th>Pagó</th><th>Recibió</th><th class="text-right">Valor</th>
									</tr></thead>
									<tbody>
										@foreach ($cobrar as $f)
										<tr>
											@if ($puedeConfirmar)<td><input type="checkbox" class="cs-marca" name="prorrogas[]" value="{{ (int) $f->id }}" data-valor="{{ (int) $f->valor }}" id="cs{{ (int) $f->id }}" aria-label="Prórroga del contrato {{ $f->contrato }}"></td>@endif
											<td><strong>{{ $f->recibe }}</strong></td><td>{{ $f->contrato }}</td><td>{{ $f->cliente }}</td><td>{{ $f->meses }}</td>
											<td>{{ $dia($f->fecha_pago) }} {{ $f->hora_pago }}</td><td>{{ $f->usuario_pago }}</td><td class="text-right">${{ pesos((float) $f->valor) }}</td>
										</tr>
										@endforeach
									</tbody>
								</table>
							</div>
							@if ($puedeConfirmar)
							<div class="form-inline mt-3">
								<label class="mr-2" for="fechaEntrega">Fecha en que llegó</label>
								<input type="date" class="form-control mr-3 mb-2" id="fechaEntrega" name="fechaEntrega" value="{{ $fecha }}" min="{{ $fechaMin }}" max="{{ $fechaMax }}" required>
								<button type="submit" class="btn btn-success btn-lg mb-2" id="csConfirmar" disabled>
									<i class="fa fa-check" aria-hidden="true"></i> Confirmar que recibí <span id="csTotal">$0</span>
								</button>
							</div>
							@endif
						</form>
					@endif
				</div>
			</section>

			<section class="card border-warning mb-4" aria-labelledby="csEntregar">
				<div class="card-header bg-warning d-flex justify-content-between flex-wrap">
					<h2 class="h5 mb-0" id="csEntregar"><i class="fa fa-people-arrows" aria-hidden="true"></i> Debo entregar: plata que está aquí y NO es de esta sede</h2>
					<strong>${{ pesos($totalEntregar) }}</strong>
				</div>
				<div class="card-body">
					@if ($entregar === [])
						<p class="mb-0"><i class="fa fa-circle-check" aria-hidden="true"></i> No tiene plata de otras sedes.</p>
					@else
						<p>Entregue esta plata al mensajero. Deja de aparecer aquí, y sale de esta caja, cuando la sede dueña confirma que la recibió.</p>
						<div class="table-responsive">
							<table class="table table-sm table-hover mb-0">
								<thead><tr><th>Es de</th><th>Contrato</th><th>Cliente</th><th>Meses</th><th>Pagó</th><th>Recibió</th><th class="text-right">Valor</th></tr></thead>
								<tbody>
									@foreach ($entregar as $f)
									<tr>
										<td><strong>{{ $f->dueno }}</strong></td><td>{{ $f->contrato }}</td><td>{{ $f->cliente }}</td><td>{{ $f->meses }}</td>
										<td>{{ $dia($f->fecha_pago) }} {{ $f->hora_pago }}</td><td>{{ $f->usuario_pago }}</td><td class="text-right">${{ pesos((float) $f->valor) }}</td>
									</tr>
									@endforeach
								</tbody>
							</table>
						</div>
					@endif
				</div>
			</section>

			<section class="card mb-4" aria-labelledby="csHistorial">
				<div class="card-header"><h2 class="h5 mb-0" id="csHistorial"><i class="fa fa-clock-rotate-left" aria-hidden="true"></i> Últimas cuadradas</h2></div>
				<div class="card-body">
					@if ($historial === [])
						<p class="mb-0">Todavía no hay entregas confirmadas.</p>
					@else
					<div class="table-responsive">
						<table class="table table-sm table-hover mb-0">
							<thead><tr><th>Contrato de</th><th>Se pagó en</th><th>Contrato</th><th>Pagó</th><th>Entrega</th><th>Estado</th><th class="text-right">Valor</th>@if ($puedeConfirmar)<th></th>@endif</tr></thead>
							<tbody>
								@foreach ($historial as $f)
								<tr>
									<td>{{ $f->dueno }}</td><td>{{ $f->recibe }}</td><td>{{ $f->contrato }}</td><td>{{ $dia($f->fecha_pago) }}</td>
									<td>{{ $dia($f->fecha_entrega) }} {{ $f->hora_entrega }} {{ $f->usuario_entrega }}</td>
									<td><span class="badge badge-{{ $f->estado === 'ENTREGADA' ? 'success' : 'secondary' }}">{{ $f->estado === 'ENTREGADA' ? 'Entregada' : 'Prórroga anulada' }}</span></td>
									<td class="text-right">${{ pesos((float) $f->valor) }}</td>
									@if ($puedeConfirmar)
									<td class="text-right">
										@if ($f->estado === 'ENTREGADA' && (int) $f->dueno_id === $negocioId)
										<details>
											<summary class="text-nowrap">Deshacer</summary>
											<form action="{{ base_url('cuentas_sedes_deshacer') }}" method="post" class="mt-2">
												<input type="hidden" name="prorroga" value="{{ (int) $f->id }}">
												<input type="text" class="form-control form-control-sm mb-1" name="motivo" minlength="10" maxlength="200" required placeholder="Motivo" aria-label="Motivo para deshacer la entrega del contrato {{ $f->contrato }}">
												<button type="submit" class="btn btn-danger btn-sm">Deshacer la confirmación</button>
											</form>
										</details>
										@endif
									</td>
									@endif
								</tr>
								@endforeach
							</tbody>
						</table>
					</div>
					@endif
				</div>
			</section>
		</div>
	</div>
</section>
@endsection

@section('scripts')
<script nonce="{!! csp_nonce() !!}">
	(function () {
		var form = document.getElementById('formConfirmarSedes');
		var boton = document.getElementById('csConfirmar');
		if (!form || !boton) {
			return;
		}
		var marcas = Array.prototype.slice.call(form.querySelectorAll('.cs-marca'));
		var todas = document.getElementById('csTodas');
		function sumar() {
			var elegidas = marcas.filter(function (m) { return m.checked; });
			var total = elegidas.reduce(function (t, m) { return t + Number(m.dataset.valor); }, 0);
			document.getElementById('csTotal').textContent = '$' + total.toLocaleString('es-CO');
			boton.disabled = elegidas.length === 0;
			todas.checked = elegidas.length === marcas.length;
		}
		todas.addEventListener('change', function () {
			marcas.forEach(function (m) { m.checked = todas.checked; });
			sumar();
		});
		form.addEventListener('change', sumar);
		sumar();
	})();
</script>
@endsection
