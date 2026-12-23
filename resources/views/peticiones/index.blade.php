@extends('layouts.ci')

{{-- WCD-REQ-001 · Bandeja de peticiones (no existe en CodeIgniter). Variables: $esAdmin, $tipos, $delNegocio, $mias. --}}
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
	$pendientes = array_values(array_filter($delNegocio, fn ($p) => $p->peticion_estado === 'pendiente'));
	$resueltas = array_values(array_filter($delNegocio, fn ($p) => $p->peticion_estado !== 'pendiente'));
@endphp

@section('contenido')
	<section class="section-container">
		<div class="content-wrapper">
			<div class="content-heading">
				<div>
					Peticiones <i class="fa fa-inbox"></i>
					<small>{{ $esAdmin ? 'Apruebe o rechace los cambios que piden los usuarios de la sede. Al aprobar, el cambio se aplica solo y queda en Eventos con su nombre.' : 'Pida a un administrador un cambio que su perfil no le deja hacer.' }}</small>
				</div>
			</div>

			@if ($esAdmin)
			<div class="card mb-3 wc-pet-tarjeta">
				<div class="card-header"><strong><i class="fa fa-hourglass-half"></i> Por resolver ({{ count($pendientes) }})</strong></div>
				<div class="card-body">
					@forelse ($pendientes as $p)
						<article class="wc-pet" aria-labelledby="pet-{{ $p->peticion_id }}">
							<div class="wc-pet-cabeza">
								<h3 id="pet-{{ $p->peticion_id }}" class="wc-pet-titulo">N.º {{ $p->peticion_id }} · {{ $titulo($p->peticion_tipo) }}</h3>
								<span class="badge badge-warning"><i class="fa fa-hourglass-half"></i> Pendiente</span>
							</div>
							<p class="wc-pet-resumen">{{ $p->peticion_resumen }}</p>
							<p class="wc-pet-motivo"><strong>Motivo:</strong> {{ $p->peticion_motivo }}</p>
							<p class="wc-pet-meta"><i class="fa fa-user"></i> Pidió <strong>{{ $p->solicita_usuario }}</strong> el {{ $fecha($p->peticion_fecha) }}</p>
							<div class="wc-pet-acciones">
								{!! form_open('peticiones/aprobar', 'class="wc-pet-form"') !!}
									<input type="hidden" name="peticion" value="{{ $p->peticion_id }}">
									<label class="sr-only" for="nota-{{ $p->peticion_id }}">Nota (opcional)</label>
									<input class="form-control form-control-sm" id="nota-{{ $p->peticion_id }}" name="nota" maxlength="300" placeholder="Nota (opcional)">
									<button type="submit" class="btn btn-success btn-sm" data-wc-confirmar="Se aplicará el cambio en su nombre. ¿Aprobar la petición N.º {{ $p->peticion_id }}?"><i class="fa fa-check"></i> Aprobar y aplicar</button>
								</form>
								{!! form_open('peticiones/rechazar', 'class="wc-pet-form"') !!}
									<input type="hidden" name="peticion" value="{{ $p->peticion_id }}">
									<label class="sr-only" for="resp-{{ $p->peticion_id }}">Motivo del rechazo</label>
									<input class="form-control form-control-sm" id="resp-{{ $p->peticion_id }}" name="respuesta" maxlength="300" minlength="5" required placeholder="Motivo del rechazo">
									<button type="submit" class="btn btn-outline-danger btn-sm"><i class="fa fa-xmark"></i> Rechazar</button>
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
				<div class="col-xl-5">
					<div class="card mb-3 wc-pet-tarjeta">
						<div class="card-header"><strong><i class="fa fa-paper-plane"></i> Nueva petición</strong></div>
						<div class="card-body">
							{!! form_open('peticiones/crear', 'id="wc-pet-nueva"') !!}
								<div class="form-group">
									<label for="pet-tipo" class="font-weight-bold">¿Qué necesita?</label>
									<select class="form-control" id="pet-tipo" name="tipo" required>
										<option value="">Elija una opción</option>
										@foreach ($tipos as $t)
											<option value="{{ $t->value }}">{{ $t->titulo() }}</option>
										@endforeach
									</select>
								</div>
								<fieldset data-wc-tipo="valor_minimo" hidden>
									<div class="form-row">
										<div class="form-group col-sm-6">
											<label for="pet-vm-numero">Número de la compra</label>
											<input class="form-control" id="pet-vm-numero" name="numero" inputmode="numeric" pattern="\d+" disabled>
										</div>
										<div class="form-group col-sm-6">
											<label for="pet-vm-tipo">Tipo</label>
											<select class="form-control" id="pet-vm-tipo" name="tipo_compra" disabled>
												@foreach (P::TIPOS_COMPRA as $codigo => $nombre)
													<option value="{{ $codigo }}">{{ $nombre }}</option>
												@endforeach
											</select>
										</div>
									</div>
									<div class="form-group">
										<label for="pet-vm-valor">Valor mínimo de venta nuevo</label>
										<input class="form-control" id="pet-vm-valor" name="valor" inputmode="numeric" placeholder="$ 0" disabled>
									</div>
								</fieldset>
								<fieldset data-wc-tipo="porcentaje_contrato" hidden>
									<div class="form-row">
										<div class="form-group col-sm-6">
											<label for="pet-pc-numero">Número del contrato</label>
											<input class="form-control" id="pet-pc-numero" name="numero" inputmode="numeric" pattern="\d+" disabled>
										</div>
										<div class="form-group col-sm-6">
											<label for="pet-pc-tipo">Tipo</label>
											<select class="form-control" id="pet-pc-tipo" name="tipo_compra" disabled>
												@foreach (P::TIPOS_CONTRATO as $codigo => $nombre)
													<option value="{{ $codigo }}">{{ $nombre }}</option>
												@endforeach
											</select>
										</div>
									</div>
									<div class="form-group">
										<label for="pet-pc-porcentaje">Porcentaje nuevo (%)</label>
										<input class="form-control" id="pet-pc-porcentaje" name="porcentaje" inputmode="decimal" placeholder="Por ejemplo 10, 5 o 4" disabled>
										<small class="form-text text-muted">Solo contratos vigentes sin renovaciones ni abonos, como en Modificar compras.</small>
									</div>
								</fieldset>
								<fieldset data-wc-tipo="anular_movimiento" hidden>
									<div class="form-row">
										<div class="form-group col-sm-6">
											<label for="pet-am-numero">Número del movimiento</label>
											<input class="form-control" id="pet-am-numero" name="numero" inputmode="numeric" pattern="\d+" disabled>
										</div>
										<div class="form-group col-sm-6">
											<label for="pet-am-clase">Clase</label>
											<select class="form-control" id="pet-am-clase" name="clase" disabled>
												@foreach (P::MOVIMIENTOS as $codigo => $m)
													<option value="{{ $codigo }}">{{ ucfirst(strtolower($m[0])) }}</option>
												@endforeach
											</select>
										</div>
									</div>
								</fieldset>
								<fieldset data-wc-tipo="actualizar_cliente" hidden>
									<div class="form-group">
										<label for="pet-ac-cedula">Documento del cliente</label>
										<input class="form-control" id="pet-ac-cedula" name="cedula" disabled>
									</div>
									<p class="text-muted small mb-2">Escriba solo los datos que cambian.</p>
									<div class="form-row">
										<div class="form-group col-sm-6"><label for="pet-ac-tel">Teléfono nuevo</label><input class="form-control" id="pet-ac-tel" name="telefono" inputmode="tel" disabled></div>
										<div class="form-group col-sm-6"><label for="pet-ac-email">Correo nuevo</label><input class="form-control" id="pet-ac-email" name="email" type="email" disabled></div>
										<div class="form-group col-12"><label for="pet-ac-dir">Dirección nueva</label><input class="form-control" id="pet-ac-dir" name="direccion" disabled></div>
										<div class="form-group col-sm-6"><label for="pet-ac-nom">Nombres</label><input class="form-control" id="pet-ac-nom" name="nombre" disabled></div>
										<div class="form-group col-sm-6"><label for="pet-ac-ape">Apellidos</label><input class="form-control" id="pet-ac-ape" name="apellido" disabled></div>
									</div>
								</fieldset>
								<div class="form-group">
									<label for="pet-motivo" class="font-weight-bold">Motivo</label>
									<textarea class="form-control" id="pet-motivo" name="motivo" rows="2" minlength="10" maxlength="300" required placeholder="Por qué se necesita el cambio"></textarea>
								</div>
								<button type="submit" class="btn btn-primary"><i class="fa fa-paper-plane"></i> Enviar petición</button>
							</form>
						</div>
					</div>
				</div>
				<div class="col-xl-7">
					<div class="card mb-3 wc-pet-tarjeta">
						<div class="card-header"><strong><i class="fa fa-clock-rotate-left"></i> {{ $esAdmin ? 'Historial de la sede' : 'Mis peticiones' }}</strong></div>
						<div class="card-body p-0">
							@php $lista = $esAdmin ? $resueltas : $mias; @endphp
							@if ($lista === [])
								<p class="wc-pet-vacio m-3">Todavía no hay peticiones{{ $esAdmin ? ' resueltas' : '' }}.</p>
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
		.wc-pet-vacio { margin: 0; }
		.wc-pet-tabla td, .wc-pet-tabla th { vertical-align: top; padding: 8px 12px; }
		@media (max-width: 575.98px) { .wc-pet-form { flex-direction: column; align-items: stretch; } }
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
			var tipo = document.getElementById('pet-tipo');
			var grupos = document.querySelectorAll('#wc-pet-nueva fieldset[data-wc-tipo]');
			function mostrar() {
				grupos.forEach(function (g) {
					var activo = g.getAttribute('data-wc-tipo') === tipo.value;
					g.hidden = !activo;
					g.querySelectorAll('input, select').forEach(function (c) { c.disabled = !activo; });
				});
			}
			if (tipo) { tipo.addEventListener('change', mostrar); mostrar(); }
			document.querySelectorAll('[data-wc-confirmar]').forEach(function (b) {
				b.addEventListener('click', function (ev) {
					if (b.form && b.form.getAttribute('data-wc-ok') === '1') { return; }
					ev.preventDefault();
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
