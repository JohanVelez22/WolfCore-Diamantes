{{-- WCD-SEC-014 (R-010, no existe en CodeIgniter): quién puede descargar copias de la base. Solo el dueño ve la lista, la cambia y
     ve el registro. Variables: $puedeDescargar, $esDueno, $hayDueno, $autorizados, $candidatos, $registroDescargas. --}}
@php
	$vigentes = array_filter($autorizados, fn ($a) => $a->activo === 't');
	$retirados = array_filter($autorizados, fn ($a) => $a->activo !== 't');
@endphp
			<section class="dl-seccion" aria-labelledby="sec-res-permiso" id="resPermiso">
				<h2 class="dl-seccion-titulo" id="sec-res-permiso"><i class="fa fa-user-shield" aria-hidden="true"></i> Quién puede descargar</h2>
				@if (! $hayDueno)
					<div class="alert alert-warning" role="status"><i class="fa fa-lock" aria-hidden="true"></i> Nadie puede descargar copias todavía: falta registrar al dueño. Lo hace una sola vez quien administra la base de datos.</div>
				@elseif (! $esDueno)
					<p class="text-muted">{{ $puedeDescargar ? 'Usted puede descargar copias. Cada descarga queda registrada.' : 'Las copias solo las descargan las personas que autoriza el dueño. Los intentos quedan registrados.' }}</p>
				@else
				<div class="row">
					<div class="col-lg-6 mb-3">
						<div class="card h-100">
							<div class="card-header"><strong>Personas autorizadas</strong></div>
							<div class="card-body">
								@foreach ($vigentes as $a)
									<div class="wc-permiso">
										<div>
											<strong>{{ $a->usuario }}</strong> {{ $a->nombre }}<br>
											<small class="text-muted">{{ $a->es_dueno === 't' ? 'Dueño, desde el '.$a->otorga_fecha : 'Desde el '.$a->otorga_fecha.'. '.$a->otorga_motivo }}</small>
										</div>
										@if ($a->es_dueno !== 't')
										{!! form_open('respaldos_desautorizar', 'class="wc-permiso-form"') !!}
											<input type="hidden" name="usuario" value="{{ $a->fk_usuario }}">
											<label class="sr-only" for="quitar-{{ $a->fk_usuario }}">Motivo para quitar el permiso a {{ $a->usuario }}</label>
											<input class="form-control form-control-sm" id="quitar-{{ $a->fk_usuario }}" name="motivo" minlength="10" maxlength="300" required placeholder="Motivo (mínimo 10 caracteres)">
											<button type="submit" class="btn btn-outline-danger btn-sm">Quitar permiso</button>
										</form>
										@endif
									</div>
								@endforeach
								<hr>
								@if ($candidatos === [])
									<p class="text-muted mb-0">No hay más personas activas con acceso a esta pantalla.</p>
								@else
								{!! form_open('respaldos_autorizar', 'id="formAutorizar"') !!}
									<label for="autUsuario">Dar el permiso a otra persona</label>
									<select class="form-control mb-2" id="autUsuario" name="usuario" required>
										<option value="">Elija una persona</option>
										@foreach ($candidatos as $c)
											<option value="{{ $c->usuario_id }}">{{ $c->usuario }} · {{ $c->nombre }}</option>
										@endforeach
									</select>
									<label for="autMotivo">Motivo</label>
									<input class="form-control mb-2" id="autMotivo" name="motivo" minlength="10" maxlength="300" required placeholder="Por qué lo necesita (mínimo 10 caracteres)">
									<button type="submit" class="btn btn-primary"><i class="fa fa-user-plus" aria-hidden="true"></i> Dar permiso</button>
								</form>
								@endif
								@if ($retirados)
								<details class="mt-3">
									<summary>Permisos retirados ({{ count($retirados) }})</summary>
									<ul class="mt-2 mb-0 small">
										@foreach ($retirados as $a)
											<li>{{ $a->usuario }}: del {{ $a->otorga_fecha }} al {{ $a->retira_fecha }}. {{ $a->retira_motivo }}</li>
										@endforeach
									</ul>
								</details>
								@endif
							</div>
						</div>
					</div>
					<div class="col-lg-6 mb-3">
						<div class="card h-100">
							<div class="card-header"><strong>Registro de descargas</strong></div>
							<div class="card-body wc-registro">
								<table class="table table-sm mb-0" id="tblDescargas">
									<thead><tr><th scope="col">Fecha</th><th scope="col">Persona</th><th scope="col">Copia</th><th scope="col">Resultado</th></tr></thead>
									<tbody>
										@forelse ($registroDescargas as $d)
											<tr>
												<td class="text-nowrap">{{ $d->fecha }}</td>
												<td>{{ $d->usuario }}<br><small class="text-muted">{{ $d->ip }}</small></td>
												<td>{{ $d->fk_respaldo ? '#'.$d->fk_respaldo : 'No existe' }} · {{ $d->parte === 'archivos' ? 'fotos y planos' : 'base' }}</td>
												<td><span class="badge badge-{{ $d->permitida === 't' ? 'success' : 'danger' }}">{{ $d->permitida === 't' ? 'Descargada' : 'Sin permiso' }}</span></td>
											</tr>
										@empty
											<tr><td colspan="4" class="text-muted">Todavía no hay descargas.</td></tr>
										@endforelse
									</tbody>
								</table>
							</div>
						</div>
					</div>
				</div>
				<style nonce="{!! csp_nonce() !!}">
					.wc-permiso { display: flex; flex-wrap: wrap; gap: 8px 16px; justify-content: space-between; align-items: center; padding: 8px 0; }
					.wc-permiso-form { display: flex; flex-wrap: wrap; gap: 6px; flex: 1 1 240px; justify-content: flex-end; }
					.wc-permiso-form .form-control { flex: 1 1 160px; min-width: 0; }
					.wc-registro { max-height: 420px; overflow: auto; }
				</style>
				@endif
			</section>
