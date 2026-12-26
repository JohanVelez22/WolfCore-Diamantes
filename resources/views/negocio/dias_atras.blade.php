@extends('layouts.ci')

{{-- WCD-REQ-006 (R-057) · Ampliar por unos días la fecha más antigua que se puede usar (no existe en CodeIgniter).
     Variables: $maximo, $ampliaciones, $personas, $sedes (id => nombre, de la sesión). --}}
@php
	$vigentes = array_filter($ampliaciones, fn ($a) => $a->vigente === 't');
	$anteriores = array_filter($ampliaciones, fn ($a) => $a->vigente !== 't');
	$hoy = date('Y-m-d');
@endphp
@section('contenido')
	<section class="section-container">
		<div class="content-wrapper">
			<div class="content-heading">
				<div>
					Días hacia Atrás <i class="fa fa-calendar-plus"></i>
					<small>Hasta qué fecha anterior se pueden registrar o anular operaciones.</small>
				</div>
			</div>
			<div class="alert alert-info wc-dias-normal" id="diasNormal">
				<i class="fa fa-circle-info" aria-hidden="true"></i>
				<strong>Lo normal: {{ $maximo }} {{ $maximo === 1 ? 'día' : 'días' }}.</strong>
				Hoy se puede usar desde el {{ date('d/m/Y', strtotime("-$maximo day")) }}. Si una sede no pudo usar el programa, aquí se le da más plazo por unos días.
			</div>

			<div class="card mb-3">
				<div class="card-header"><strong><i class="fa fa-calendar-check" aria-hidden="true"></i> Ampliaciones que sirven hoy</strong></div>
				<div class="card-body">
					@forelse ($vigentes as $a)
						<div class="wc-ampliacion">
							<div>
								<strong>{{ $a->para }}</strong> {{ $a->nombre }}<br>
								Puede usar fechas desde el <strong>{{ $a->desde }}</strong>. Sirve hasta el <strong>{{ $a->vence }}</strong>.<br>
								<small class="text-muted">La dio {{ $a->otorgo }} el {{ $a->fecha }}: {{ $a->motivo }}</small>
							</div>
							{!! form_open('dias_atras_quitar') !!}
								<input type="hidden" name="ampliacion" value="{{ $a->ampliacion_id }}">
								<button type="submit" class="btn btn-outline-danger"><i class="fa fa-xmark" aria-hidden="true"></i> Quitar<span class="sr-only"> la ampliación de {{ $a->para }}</span></button>
							</form>
						</div>
					@empty
						<p class="mb-0">Ninguna. Todos trabajan con los días normales.</p>
					@endforelse
				</div>
			</div>

			<div class="card mb-3">
				<div class="card-header"><strong><i class="fa fa-calendar-plus" aria-hidden="true"></i> Ampliar los días</strong></div>
				<div class="card-body">
					{!! form_open('dias_atras_ampliar', 'id="formDias"') !!}
						<fieldset class="wc-paso">
							<legend>1. ¿Para quién?</legend>
							<div class="wc-opciones">
								<label class="wc-opcion"><input type="radio" name="para" value="sede" checked> Una sede</label>
								<label class="wc-opcion"><input type="radio" name="para" value="persona"> Una persona</label>
								<label class="wc-opcion"><input type="radio" name="para" value="todas"> Todas las sedes</label>
							</div>
							<div data-para="sede">
								<label for="diasNegocio">Sede</label>
								<select class="form-control" id="diasNegocio" name="negocio" required>
									<option value="">Elija la sede</option>
									@foreach ($sedes as $id => $nombre)
										<option value="{{ $id }}">{{ html_entity_decode($nombre, ENT_QUOTES) }}</option>
									@endforeach
								</select>
							</div>
							<div data-para="persona" hidden>
								<label for="diasUsuario">Persona</label>
								<select class="form-control" id="diasUsuario" name="usuario" required disabled>
									<option value="">Elija la persona</option>
									@foreach ($personas as $p)
										<option value="{{ $p->id }}">{{ $p->usuario }} · {{ $p->nombre }} · {{ $p->sede }}</option>
									@endforeach
								</select>
							</div>
						</fieldset>
						<div class="wc-paso">
							<label for="diasDias">2. ¿Cuántos días hacia atrás desde hoy?</label>
							<input type="number" class="form-control wc-corto" id="diasDias" name="dias" min="{{ $maximo + 1 }}" max="365" inputmode="numeric" required placeholder="Ejemplo: 7">
						</div>
						<div class="wc-paso">
							<label for="diasVence">3. ¿Hasta qué día sirve este plazo?</label>
							<input type="date" class="form-control wc-corto" id="diasVence" name="vence" value="{{ $hoy }}" min="{{ $hoy }}" max="{{ date('Y-m-d', strtotime('+30 day')) }}" required>
							<small class="form-text text-muted">Después de ese día vuelven solos los {{ $maximo }} días normales. Máximo 30 días.</small>
						</div>
						<div class="wc-paso">
							<label for="diasMotivo">4. ¿Por qué se necesita?</label>
							<input class="form-control" id="diasMotivo" name="motivo" minlength="10" maxlength="300" required placeholder="Ejemplo: la sede estuvo una semana sin internet">
						</div>
						<p class="wc-resumen" id="diasResumen" role="status" aria-live="polite">Complete los datos y aquí verá cómo queda antes de guardar.</p>
						<button type="submit" class="btn btn-primary btn-lg"><i class="fa fa-check" aria-hidden="true"></i> Ampliar los días</button>
						<p class="text-muted mt-3 mb-0"><i class="fa fa-lock" aria-hidden="true"></i> Un día con la caja ya cerrada sigue cerrado: para registrar en él, primero hay que reabrir ese cierre.</p>
					</form>
				</div>
			</div>

			<div class="card mb-3">
				<div class="card-header"><strong><i class="fa fa-clock-rotate-left" aria-hidden="true"></i> Ampliaciones anteriores</strong></div>
				<div class="card-body">
					<div class="table-responsive">
						<table class="table table-sm mb-0" id="tblDiasAtras">
							<thead><tr><th scope="col">Para</th><th scope="col">Fechas desde</th><th scope="col">Sirvió hasta</th><th scope="col">Quién la dio</th><th scope="col">Motivo</th><th scope="col">Cómo terminó</th></tr></thead>
							<tbody>
								@forelse ($anteriores as $a)
									<tr><td>{{ $a->para }}</td><td class="text-nowrap">{{ $a->desde }}</td><td class="text-nowrap">{{ $a->vence }}</td><td>{{ $a->otorgo }}<br><small class="text-muted">{{ $a->fecha }}</small></td><td>{{ $a->motivo }}</td><td>{{ $a->retirada ? 'La quitó '.$a->retiro.' el '.$a->retirada : 'Se venció' }}</td></tr>
								@empty
									<tr><td colspan="6" class="text-muted">Todavía no hay.</td></tr>
								@endforelse
							</tbody>
						</table>
					</div>
				</div>
			</div>
		</div>
	</section>
	<style nonce="{!! csp_nonce() !!}">
		.wc-dias-normal, .wc-ampliacion, #formDias { font-size: 1rem; }
		.wc-ampliacion { display: flex; flex-wrap: wrap; gap: 8px 16px; justify-content: space-between; align-items: center; padding: 10px 0; }
		.wc-ampliacion + .wc-ampliacion { border-top: 1px solid rgba(128, 128, 128, .3); }
		.wc-paso { margin: 0 0 20px; padding: 0; border: 0; max-width: 640px; }
		.wc-paso > legend, .wc-paso > label { font-size: 1.05rem; font-weight: 600; margin-bottom: 8px; }
		.wc-opciones { display: flex; flex-wrap: wrap; gap: 10px; margin-bottom: 10px; }
		.wc-opcion { display: flex; align-items: center; gap: 8px; min-height: 44px; margin: 0; padding: 8px 16px; border: 1px solid rgba(128, 128, 128, .5); border-radius: 6px; cursor: pointer; }
		.wc-corto { max-width: 220px; }
		.wc-resumen { max-width: 640px; padding: 12px 16px; border-left: 4px solid #1f6f4a; background: rgba(31, 111, 74, .1); }
	</style>
	<script nonce="{!! csp_nonce() !!}">
		(function () {
			var f = document.getElementById('formDias'), resumen = document.getElementById('diasResumen'), inicial = resumen.textContent;
			var fecha = function (d) { return ('0' + d.getDate()).slice(-2) + '/' + ('0' + (d.getMonth() + 1)).slice(-2) + '/' + d.getFullYear(); };
			var dia = function (t) { var p = t.split('-'); return new Date(+p[0], p[1] - 1, +p[2]); };
			var pintar = function () {
				var para = f.querySelector('[name=para]:checked').value, quien = 'Todas las sedes';
				f.querySelectorAll('[data-para]').forEach(function (c) {
					var s = c.querySelector('select'), activo = c.dataset.para === para;
					c.hidden = s.disabled = !activo;
					if (activo) quien = s.value ? s.options[s.selectedIndex].text : '';
				});
				var dias = +f.dias.value;
				if (!quien || !f.vence.value || !f.dias.value || !f.dias.checkValidity()) { resumen.textContent = inicial; return; }
				var desde = dia('{{ $hoy }}');
				desde.setDate(desde.getDate() - dias);
				resumen.textContent = 'Así queda: ' + quien + (para === 'todas' ? ' podrán' : ' podrá') + ' registrar y anular con fecha desde el ' + fecha(desde) + '. Sirve hasta el ' + fecha(dia(f.vence.value)) + '.';
			};
			f.addEventListener('input', pintar);
			f.addEventListener('change', pintar);
			pintar();
		})();
	</script>
@endsection
