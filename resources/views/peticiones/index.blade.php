@extends('layouts.ci')

{{-- WCD-REQ-001/003 · Bandeja de peticiones (no existe en CodeIgniter). Variables: $esAdmin, $delNegocio, $otrasSedes, $mias, $usuarioId.
     Las peticiones nacen en su pantalla normal (modo revisión); aquí el administrador las resuelve y el usuario ve su respuesta. --}}
@php
	use App\Services\Peticiones\PeticionesService as P;
	$fecha = fn ($f) => P::fechaLegible($f);
	$estados = array(
		'pendiente' => array('Pendiente', 'warning', 'fa-hourglass-half'),
		'aprobada' => array('Aprobada', 'success', 'fa-circle-check'),
		'rechazada' => array('Rechazada', 'danger', 'fa-circle-xmark'),
		'fallida' => array('No se aplicó', 'secondary', 'fa-triangle-exclamation'),
	);
	$titulo = function ($tipo) {
		$t = \App\Support\Peticiones\TipoPeticion::tryFrom((string) $tipo);
		return $t ? $t->titulo() : (string) $tipo;
	};
	$pendientes = array_merge(array_values(array_filter($delNegocio, fn ($p) => $p->peticion_estado === 'pendiente')), $otrasSedes);
	// Qué pasa al aprobar y al rechazar, según el tipo
	$textos = fn ($p) => match ($p->peticion_tipo) {
		'diferencia_caja' => array('Aprobar la diferencia', 'El cierre queda en firme con su diferencia y su nombre como responsable de la aprobación.', 'Motivo: se reabre para volver a contar', 'Rechazar y reabrir'),
		'descuento_gracia', 'descuento_retiro' => array('Aprobar el descuento', 'El cajero podrá cobrar con ese descuento una sola vez.', 'Motivo del rechazo', 'Rechazar'),
		'baja_articulo' => array('Aprobar la baja', 'El artículo sale del inventario y queda la constancia con su nombre.', 'Motivo del rechazo', 'Rechazar'),
		default => array('Aprobar y aplicar', 'Se aplicará el cambio en su nombre.', 'Motivo del rechazo', 'Rechazar'),
	};
	$resueltas = array_values(array_filter($delNegocio, fn ($p) => $p->peticion_estado !== 'pendiente'));
@endphp

@section('contenido')
	<section class="section-container">
		<div class="content-wrapper">
			<div class="content-heading">
				<div>
					{{ $esAdmin ? 'Peticiones' : 'Mis solicitudes' }} <i class="fa fa-inbox"></i>
					<small>{{ $esAdmin ? 'Apruebe o rechace los cambios que piden los usuarios de la sede. Al aprobar, el cambio se aplica solo y queda en Eventos con su nombre.' : 'Lo que envió para aprobación, como un cierre con diferencia o una baja, y lo que respondió el administrador.' }}</small>
				</div>
			</div>

			@if ($esAdmin)
			<div class="card mb-3 wc-pet-tarjeta">
				<div class="card-header"><strong><i class="fa fa-hourglass-half"></i> Por resolver ({{ count($pendientes) }})</strong></div>
				<div class="card-body">
					@forelse ($pendientes as $p)
						@php [$botonAprobar, $alAprobar, $ayudaRechazo, $botonRechazar] = $textos($p); $propia = (int) $p->fk_usuario_solicita === $usuarioId;
							// Descuento por días de gracia: el administrador dice cuántos da (R-019)
							$gracia = in_array($p->peticion_tipo, array('descuento_gracia', 'descuento_retiro'), true) ? json_decode((string) $p->peticion_datos, true) : array();
							$gracia = isset($gracia['corte']) ? $gracia : array();
							$lleva = $gracia ? \App\Services\Compras\DescuentoGraciaService::lleva($gracia['corte'], (int) $gracia['lleva']) : 0;
							$admitePropia = (bool) \App\Support\Peticiones\TipoPeticion::tryFrom((string) $p->peticion_tipo)?->admitePropia(); @endphp
						<article class="wc-pet" aria-labelledby="pet-{{ $p->peticion_id }}">
							<div class="wc-pet-cabeza">
								<h3 id="pet-{{ $p->peticion_id }}" class="wc-pet-titulo">N.º {{ $p->peticion_id }} · {{ $titulo($p->peticion_tipo) }}@if (! empty($p->sede)) · {{ $p->sede }}@endif</h3>
								<span class="badge badge-warning"><i class="fa fa-hourglass-half"></i> Pendiente</span>
							</div>
							<p class="wc-pet-resumen">{{ $p->peticion_resumen }}</p>
							<p class="wc-pet-motivo"><strong>Motivo:</strong> {{ $p->peticion_motivo }}</p>
							<p class="wc-pet-meta"><i class="fa fa-user"></i> Pidió <strong>{{ $p->solicita_usuario }}</strong> el {{ $fecha($p->peticion_fecha) }}</p>
							@if ($propia && $admitePropia)
							<p class="wc-pet-meta" id="propia-{{ $p->peticion_id }}"><i class="fa fa-circle-info" aria-hidden="true"></i> Esta petición la hizo usted. Puede aprobarla si escribe por qué, y quedará anotado que la aprobó quien la pidió.</p>
							@endif
							<div class="wc-pet-acciones">
								@if ($propia && ! $admitePropia)
								<p class="wc-pet-form mb-0 text-muted"><i class="fa fa-user-lock" aria-hidden="true"></i> Es suya: la debe aprobar otro administrador.</p>
								@else
								{!! form_open('peticiones/aprobar', 'class="wc-pet-form"') !!}
									<input type="hidden" name="peticion" value="{{ $p->peticion_id }}">
									@if (! empty($gracia))
									<div class="wc-pet-dias">
										<label for="dias-{{ $p->peticion_id }}">¿Cuántos días de gracia le da?</label>
										<input type="number" class="form-control" id="dias-{{ $p->peticion_id }}" name="dias" min="{{ $lleva }}" max="365" step="1" inputmode="numeric" required data-wc-corte="{{ $gracia['corte'] }}" aria-describedby="vence-{{ $p->peticion_id }}">
										<small id="vence-{{ $p->peticion_id }}" role="status">Se cuentan desde el corte. Mínimo {{ $lleva }}, los que ya lleva.</small>
									</div>
									@endif
									@if ($propia)
									<label class="sr-only" for="nota-{{ $p->peticion_id }}">Por qué la aprueba usted mismo (obligatorio)</label>
									<input class="form-control form-control-sm" id="nota-{{ $p->peticion_id }}" name="nota" minlength="10" maxlength="250" required aria-describedby="propia-{{ $p->peticion_id }}" placeholder="Por qué la aprueba (obligatorio)">
									@else
									<label class="sr-only" for="nota-{{ $p->peticion_id }}">Nota (opcional)</label>
									<input class="form-control form-control-sm" id="nota-{{ $p->peticion_id }}" name="nota" maxlength="300" placeholder="Nota (opcional)">
									@endif
									<button type="submit" class="btn btn-success btn-sm" data-wc-confirmar="{{ $alAprobar }}{{ $propia ? ' Quedará anotado que la aprobó quien la pidió.' : '' }} ¿Aprobar la petición N.º {{ $p->peticion_id }}?"><i class="fa fa-check"></i> {{ $botonAprobar }}</button>
								</form>
								@endif
								{!! form_open('peticiones/rechazar', 'class="wc-pet-form"') !!}
									<input type="hidden" name="peticion" value="{{ $p->peticion_id }}">
									<label class="sr-only" for="resp-{{ $p->peticion_id }}">Motivo del rechazo</label>
									<input class="form-control form-control-sm" id="resp-{{ $p->peticion_id }}" name="respuesta" maxlength="300" minlength="5" required placeholder="{{ $ayudaRechazo }}">
									<button type="submit" class="btn btn-outline-danger btn-sm"><i class="fa fa-xmark"></i> {{ $botonRechazar }}</button>
								</form>
							</div>
						</article>
					@empty
						<p class="wc-pet-vacio"><i class="fa fa-circle-check"></i> No hay peticiones pendientes en esta sede.</p>
					@endforelse
				</div>
			</div>
			@endif

			<div class="row">
				<div class="col-12">
					<div class="card mb-3 wc-pet-tarjeta">
						<div class="card-header"><strong><i class="fa fa-clock-rotate-left"></i> {{ $esAdmin ? 'Historial de la sede' : 'Mis solicitudes' }}</strong></div>
						<div class="card-body p-0">
							@php $lista = $esAdmin ? $resueltas : $mias; @endphp
							@if ($lista === [])
								<p class="wc-pet-vacio m-3">{{ $esAdmin ? 'Todavía no hay peticiones resueltas.' : 'Todavía no ha enviado nada a revisión.' }}</p>
							@else
							<div class="table-responsive">
								<table class="table table-sm mb-0 wc-pet-tabla">
									<thead><tr><th scope="col">N.º</th><th scope="col">Petición</th><th scope="col">Pedida</th><th scope="col">Estado</th><th scope="col">Resuelta</th></tr></thead>
									<tbody>
										@foreach ($lista as $p)
											@php $e = $estados[$p->peticion_estado] ?? array($p->peticion_estado, 'secondary', 'fa-circle'); @endphp
											<tr>
												<td data-titulo="N.º">{{ $p->peticion_id }}</td>
												<td data-titulo="Petición"><strong>{{ $titulo($p->peticion_tipo) }}</strong><br><small>{{ $p->peticion_resumen }}</small>
													@if ($p->peticion_resultado)<br><small class="text-muted">{{ $p->peticion_resultado }}</small>@endif
													@if ($p->peticion_respuesta)<br><small class="text-muted">Respuesta: {{ $p->peticion_respuesta }}</small>@endif
													@if ($p->peticion_tipo === 'baja_articulo' && $p->peticion_estado === 'aprobada')<br><a href="{!! base_url('constancia_baja?compra='.(int) (json_decode($p->peticion_datos, true)['compra_id'] ?? 0)) !!}"><i class="fa fa-print"></i> Constancia</a>@endif
												</td>
												<td data-titulo="Pedida"><small>{{ $fecha($p->peticion_fecha) }}<br>por {{ $p->solicita_usuario }}</small></td>
												<td data-titulo="Estado"><span class="badge badge-{{ $e[1] }}"><i class="fa {{ $e[2] }}"></i> {{ $e[0] }}</span></td>
												<td data-titulo="Resuelta"><small>@if ($p->peticion_fecha_resuelve){{ $fecha($p->peticion_fecha_resuelve) }}<br>por {{ $p->resuelve_usuario }}@else — @endif</small></td>
											</tr>
										@endforeach
									</tbody>
								</table>
							</div>
							@endif
						</div>
					</div>
				</div>
			</div>
		</div>
	</section>
	<style nonce="{!! csp_nonce() !!}">
		.wc-pet { border: 1px solid var(--dl-borde, rgba(0,0,0,.12)); border-radius: var(--dl-r-md, 14px); padding: 14px 16px; margin-bottom: 12px; background: var(--dl-superficie-2, transparent); }
		.wc-pet-cabeza { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; justify-content: space-between; }
		.wc-pet-titulo { font-size: 1rem; font-weight: 700; margin: 0; }
		.wc-pet-resumen { margin: 8px 0 4px; font-size: .95rem; }
		.wc-pet-motivo, .wc-pet-meta { margin: 0 0 4px; font-size: .875rem; }
		.wc-pet-acciones { display: flex; flex-wrap: wrap; gap: 8px 16px; margin-top: 10px; }
		.wc-pet-form { display: flex; gap: 6px; align-items: center; flex: 1 1 280px; }
		.wc-pet-form .form-control { min-width: 0; }
		.wc-pet-form .btn { white-space: nowrap; }
		.wc-pet-form:has(.wc-pet-dias) { flex-wrap: wrap; } .wc-pet-dias { flex: 1 1 100%; font-size: 1.125rem; } .wc-pet-dias label { font-weight: 700; margin: 0 0 4px; }
		.wc-pet-dias .form-control { min-height: 52px; max-width: 10rem; font-size: 1.25rem; } .wc-pet-dias small { display: block; margin-top: 4px; font-size: 1rem; }
		.wc-pet-vacio { margin: 0; }
		.wc-pet-tabla td, .wc-pet-tabla th { vertical-align: top; padding: 8px 12px; }
		@media (max-width: 575.98px) { .wc-pet-form, .wc-pet-form:has(.wc-pet-dias) { flex-flow: column nowrap; align-items: stretch; } .wc-pet-form { flex-basis: 100%; min-width: 0; } }
		@media (max-width: 767.98px) {
			.wc-pet-tabla thead { position: absolute; width: 1px; height: 1px; overflow: hidden; clip: rect(0 0 0 0); }
			.wc-pet-tabla, .wc-pet-tabla tbody, .wc-pet-tabla tr, .wc-pet-tabla td { display: block; width: 100%; }
			.wc-pet-tabla tr { padding: 10px 14px; border-bottom: 1px solid var(--dl-borde, rgba(0,0,0,.12)); }
			.wc-pet-tabla td { padding: 2px 0; border: 0; }
			.wc-pet-tabla td[data-titulo="N.º"] { font-weight: 700; }
			.wc-pet-tabla td[data-titulo="N.º"]::before, .wc-pet-tabla td[data-titulo="Pedida"]::before, .wc-pet-tabla td[data-titulo="Resuelta"]::before { content: attr(data-titulo) " "; font-weight: 600; font-size: .8rem; opacity: .75; }
		}
	</style>
	<script nonce="{!! csp_nonce() !!}">
		(function () {
			document.querySelectorAll('[data-wc-corte]').forEach(function (c) {
				var ayuda = document.getElementById(c.getAttribute('aria-describedby')), antes = ayuda.textContent;
				c.addEventListener('input', function () {
					var p = c.dataset.wcCorte.split('-'), d = new Date(p[0], p[1] - 1, Number(p[2]) + Number(c.value));
					ayuda.textContent = c.value && c.checkValidity() ? 'El descuento servirá hasta el ' + ('0' + d.getDate()).slice(-2) + '/' + ('0' + (d.getMonth() + 1)).slice(-2) + '/' + d.getFullYear() + '.' : antes;
				});
			});
			document.querySelectorAll('[data-wc-confirmar]').forEach(function (b) {
				b.addEventListener('click', function (ev) {
					if (b.form && b.form.getAttribute('data-wc-ok') === '1') { return; }
					ev.preventDefault();
					if (b.form && ! b.form.reportValidity()) { return; }
					var enviar = function () { b.form.setAttribute('data-wc-ok', '1'); b.form.submit(); };
					if (window.swal) {
						swal({ title: '¿Aprobar?', text: b.getAttribute('data-wc-confirmar'), icon: 'warning',
							buttons: { cancel: { text: 'Cancelar', visible: true }, confirm: { text: 'Sí, aprobar', className: 'btn-success' } } })
							.then(function (si) { if (si) { enviar(); } });
					} else if (window.confirm(b.getAttribute('data-wc-confirmar'))) { enviar(); }
				});
			});
		})();
	</script>
@endsection
