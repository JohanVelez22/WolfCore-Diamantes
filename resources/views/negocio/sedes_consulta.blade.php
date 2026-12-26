@extends('layouts.ci')

{{-- WCD-NEG-001 (R-004) · Habilitar para operar una sede de solo consulta o devolverla (no existe en CodeIgniter). Variables: $sedes, $historial. --}}
@section('contenido')
	<section class="section-container">
		<div class="content-wrapper">
			<div class="content-heading">
				<div>
					Sedes en Consulta <i class="fa fa-store-slash"></i>
					<small>Una sede en solo consulta muestra todo, pero no guarda contratos, ventas ni caja. Aquí se habilita mientras haga falta.</small>
				</div>
			</div>
			@forelse ($sedes as $s)
				@php $cerrada = $s->solo_consulta === 't'; @endphp
				<div class="card mb-3" id="sede-{{ $s->negocio_id }}">
					<div class="card-header d-flex flex-wrap justify-content-between align-items-center">
						<strong>{{ $s->nombre }}</strong>
						<span class="badge badge-{{ $cerrada ? 'secondary' : 'warning' }}"><i class="fa {{ $cerrada ? 'fa-lock' : 'fa-lock-open' }}" aria-hidden="true"></i> {{ $cerrada ? 'Solo consulta' : 'Habilitada para operar' }}</span>
					</div>
					<div class="card-body">
						@if ($s->fecha)
							<p class="text-muted">{{ $cerrada ? 'La devolvió a solo consulta' : 'La habilitó' }} {{ $s->usuario }} el {{ $s->fecha }}: {{ $s->cambio_motivo }}</p>
						@endif
						{!! form_open('sedes_consulta_cambiar', 'class="wc-sede-form"') !!}
							<input type="hidden" name="negocio" value="{{ $s->negocio_id }}">
							<input type="hidden" name="solo_consulta" value="{{ $cerrada ? '0' : '1' }}">
							<label for="motivo-{{ $s->negocio_id }}">{{ $cerrada ? 'Para qué se necesita operar' : 'Motivo para cerrarla' }}</label>
							<div class="d-flex flex-wrap wc-sede-fila">
								<input class="form-control" id="motivo-{{ $s->negocio_id }}" name="motivo" minlength="10" maxlength="300" required placeholder="Mínimo 10 caracteres">
								<button type="submit" class="btn btn-{{ $cerrada ? 'warning' : 'primary' }}"><i class="fa {{ $cerrada ? 'fa-lock-open' : 'fa-lock' }}" aria-hidden="true"></i> {{ $cerrada ? 'Habilitar para operar' : 'Devolver a solo consulta' }}</button>
							</div>
						</form>
					</div>
				</div>
			@empty
				<div class="alert alert-info">Ninguna sede está en solo consulta.</div>
			@endforelse
			<div class="card mb-3">
				<div class="card-header"><strong><i class="fa fa-clock-rotate-left"></i> Historial de cambios</strong></div>
				<div class="card-body">
					<div class="table-responsive">
						<table class="table table-sm mb-0" id="tblSedesConsulta">
							<thead><tr><th scope="col">Fecha</th><th scope="col">Sede</th><th scope="col">Cambio</th><th scope="col">Administrador</th><th scope="col">Motivo</th></tr></thead>
							<tbody>
								@forelse ($historial as $h)
									<tr><td class="text-nowrap">{{ $h->fecha }}</td><td>{{ $h->nombre }}</td><td>{{ $h->solo_consulta === 't' ? 'Volvió a solo consulta' : 'Habilitada para operar' }}</td><td>{{ $h->usuario }}</td><td>{{ $h->cambio_motivo }}</td></tr>
								@empty
									<tr><td colspan="5" class="text-muted">Todavía no hay cambios.</td></tr>
								@endforelse
							</tbody>
						</table>
					</div>
				</div>
			</div>
		</div>
	</section>
	<style nonce="{!! csp_nonce() !!}">
		.wc-sede-fila { gap: 8px; }
		.wc-sede-fila .form-control { flex: 1 1 260px; min-width: 0; }
	</style>
@endsection
