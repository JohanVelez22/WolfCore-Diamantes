@extends('layouts.ci')

{{-- WCD-AUT-001 · Centro de Automatizaciones (no existe en CodeIgniter). Variables: $tareas, $historial, $simulacion.
     Solo administradores. Las simulaciones son en seco: nunca se ejecuta nada de verdad desde esta pantalla. --}}
@php
	use App\Services\Automatizaciones\AutomatizacionesService as A;
	$estados = A::ESTADOS;
	$grupos = array();
	foreach ($tareas as $clave => $t) { $grupos[$t['grupo']][$clave] = $t; }
	$cuenta = fn ($estado) => count(array_filter($tareas, fn ($t) => $t['estado'] === $estado));
	$errores = count(array_filter($historial, fn ($h) => ! $h['ok']));
	$origenes = array('programador' => 'Programador', 'simulacion' => 'Simulación en seco', 'servidor' => 'Servidor');
	$nombres = array_map(fn ($t) => $t['nombre'], $tareas);
@endphp

@section('contenido')
	<section class="section-container">
		<div class="content-wrapper">
			<div class="content-heading">
				<div>
					Centro de Automatizaciones <i class="fa fa-robot"></i>
					<small>Qué hace WolfCore solo, dónde corre, cuándo corrió y cuándo vuelve a correr. "Simular" muestra lo que haría sin cambiar nada.</small>
				</div>
			</div>

			<div class="wc-aut-kpis" role="list">
				<div class="wc-aut-kpi" role="listitem"><span class="wc-aut-kpi-n">{{ count($tareas) }}</span><span>Automatizaciones</span></div>
				<div class="wc-aut-kpi" role="listitem"><span class="wc-aut-kpi-n">{{ $cuenta('programada') + $cuenta('servidor') }}</span><span>Programadas</span></div>
				<div class="wc-aut-kpi" role="listitem"><span class="wc-aut-kpi-n">{{ $cuenta('manual') + $cuenta('apagada') }}</span><span>A mano o apagadas</span></div>
				<div class="wc-aut-kpi wc-aut-kpi-alerta" role="listitem"><span class="wc-aut-kpi-n">{{ $cuenta('bloqueada') }}</span><span>Esperan autorización</span></div>
				<div class="wc-aut-kpi {{ $errores ? 'wc-aut-kpi-alerta' : '' }}" role="listitem"><span class="wc-aut-kpi-n">{{ $errores }}</span><span>Errores en el historial</span></div>
			</div>

			@if ($simulacion)
				<div class="card mb-3 wc-aut-sim" role="status">
					<div class="card-header"><strong><i class="fa fa-flask"></i> Simulación en seco: {{ $simulacion['nombre'] }}</strong>
						<span class="badge badge-{{ $simulacion['ok'] ? 'success' : 'warning' }} ml-2">{{ $simulacion['ok'] ? 'Correcta' : 'Con avisos' }}</span></div>
					<div class="card-body"><pre class="wc-aut-salida">{{ $simulacion['salida'] }}</pre></div>
				</div>
			@endif

			@foreach ($grupos as $grupo => $lista)
				<h2 class="wc-aut-grupo">{{ $grupo }}</h2>
				<div class="wc-aut-rejilla">
					@foreach ($lista as $clave => $t)
						@php $e = $estados[$t['estado']]; @endphp
						<article class="wc-aut" aria-labelledby="aut-{{ $clave }}">
							<div class="wc-aut-cabeza">
								<span class="wc-aut-icono"><i class="fa-solid {{ $t['icono'] }}" aria-hidden="true"></i></span>
								<div class="wc-aut-titulo"><h3 id="aut-{{ $clave }}">{{ $t['nombre'] }}</h3><span class="badge badge-{{ $e[1] }}">{{ $e[0] }}</span></div>
							</div>
							<p class="wc-aut-desc">{{ $t['descripcion'] }}</p>
							<dl class="wc-aut-datos">
								<dt>Frecuencia</dt><dd>{{ $t['frecuencia'] }}</dd>
								<dt>Dónde corre</dt><dd>{{ $t['donde'] }}</dd>
								<dt>Última vez</dt>
								<dd>@if ($t['ultima']){{ A::legible($t['ultima']['fecha']) }} · <span class="text-{{ $t['ultima']['ok'] ? 'success' : 'danger' }}">{{ $t['ultima']['ok'] ? 'bien' : 'con error' }}</span>@else Sin registro en WolfCore @endif</dd>
								<dt>Próxima vez</dt><dd>{{ $t['proxima'] ?? ($t['estado'] === 'bloqueada' ? 'No corre hasta autorizarla' : '—') }}</dd>
							</dl>
							<div class="wc-aut-pie">
								<code title="Comando">{{ $t['comando'] }}</code>
								@if ($t['simular'])
									{!! form_open('automatizaciones/simular', 'class="wc-aut-form"') !!}
										<input type="hidden" name="tarea" value="{{ $clave }}">
										<button type="submit" class="btn btn-outline-primary btn-sm"><i class="fa fa-flask"></i> Simular</button>
									</form>
								@endif
							</div>
						</article>
					@endforeach
				</div>
			@endforeach

			<div class="card mb-3 mt-2">
				<div class="card-header"><strong><i class="fa fa-clock-rotate-left"></i> Historial</strong></div>
				<div class="card-body p-0">
					@if ($historial === [])
						<p class="m-3">Todavía no hay ejecuciones registradas. Las del programador de Laravel y las simulaciones de esta pantalla aparecen aquí.</p>
					@else
					<div class="table-responsive">
						<table class="table table-sm mb-0 wc-pet-tabla">
							<thead><tr><th scope="col">Fecha</th><th scope="col">Automatización</th><th scope="col">Origen</th><th scope="col">Resultado</th></tr></thead>
							<tbody>
								@foreach ($historial as $h)
									<tr>
										<td data-titulo="Fecha"><small>{{ A::legible($h['fecha']) }}</small></td>
										<td data-titulo="Automatización"><strong>{{ $nombres[$h['clave']] ?? $h['clave'] }}</strong><br><small class="text-muted">{{ \Illuminate\Support\Str::limit(strtok($h['detalle'], "\n"), 140) }}</small></td>
										<td data-titulo="Origen"><small>{{ $origenes[$h['origen']] ?? $h['origen'] }}@if ($h['usuario'])<br>por {{ $h['usuario'] }}@endif</small></td>
										<td data-titulo="Resultado"><span class="badge badge-{{ $h['ok'] ? 'success' : 'danger' }}">{{ $h['ok'] ? 'Bien' : 'Error' }}</span></td>
									</tr>
								@endforeach
							</tbody>
						</table>
					</div>
					@endif
				</div>
			</div>
			<p class="wc-aut-nota"><i class="fa fa-lock"></i> Los envíos reales (SMS, WhatsApp, facturación electrónica, DIAN y Mekano) siguen apagados hasta que el dueño los autorice. Esta pantalla nunca ejecuta una tarea de verdad.</p>
		</div>
	</section>
	<style nonce="{!! csp_nonce() !!}">
		.wc-aut-kpis { display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 12px; margin-bottom: 18px; }
		.wc-aut-kpi { border: 1px solid var(--dl-borde, rgba(0,0,0,.12)); border-radius: var(--dl-r-md, 14px); padding: 12px 16px; background: var(--dl-superficie-solida, #fff); display: flex; flex-direction: column; }
		.wc-aut-kpi-n { font-size: 1.75rem; font-weight: 800; line-height: 1.1; }
		.wc-aut-kpi-alerta .wc-aut-kpi-n { color: var(--dl-danger, #b42318); }
		.wc-aut-grupo { font-size: 1.05rem; font-weight: 700; margin: 18px 0 10px; }
		.wc-aut-rejilla { display: grid; grid-template-columns: repeat(auto-fill, minmax(320px, 1fr)); gap: 14px; }
		.wc-aut { border: 1px solid var(--dl-borde, rgba(0,0,0,.12)); border-radius: var(--dl-r-md, 14px); padding: 16px; background: var(--dl-superficie-solida, #fff); display: flex; flex-direction: column; gap: 8px; }
		.wc-aut-cabeza { display: flex; align-items: center; gap: 10px; }
		.wc-aut-titulo { flex: 1; min-width: 0; }
		.wc-aut-titulo h3 { font-size: 1rem; font-weight: 700; margin: 0 0 3px; }
		.wc-aut-icono { width: 38px; height: 38px; border-radius: 10px; display: inline-flex; align-items: center; justify-content: center; background: rgba(13, 71, 161, .1); color: #0d47a1; flex: none; }
		.wc-aut-desc { margin: 0; font-size: .9rem; }
		.wc-aut-datos { display: grid; grid-template-columns: max-content 1fr; gap: 2px 12px; margin: 0; font-size: .85rem; }
		.wc-aut-datos dt { font-weight: 600; opacity: .75; }
		.wc-aut-datos dd { margin: 0; }
		.wc-aut-pie { display: flex; align-items: center; justify-content: space-between; gap: 8px; margin-top: auto; padding-top: 6px; border-top: 1px dashed var(--dl-borde, rgba(0,0,0,.12)); }
		.wc-aut-pie code { font-size: .75rem; white-space: normal; word-break: break-word; }
		.wc-aut-salida { white-space: pre-wrap; max-height: 320px; overflow: auto; margin: 0; font-size: .8rem; }
		.wc-aut-nota { font-size: .85rem; opacity: .8; margin-bottom: 24px; }
		[data-tema="oscuro"] .wc-aut-icono { background: rgba(120, 170, 255, .15); color: #9cc2ff; }
		@media (max-width: 767.98px) {
			.wc-pet-tabla thead { position: absolute; width: 1px; height: 1px; overflow: hidden; clip: rect(0 0 0 0); }
			.wc-pet-tabla, .wc-pet-tabla tbody, .wc-pet-tabla tr, .wc-pet-tabla td { display: block; width: 100%; }
			.wc-pet-tabla tr { padding: 10px 14px; border-bottom: 1px solid var(--dl-borde, rgba(0,0,0,.12)); }
			.wc-pet-tabla td { padding: 2px 0; border: 0; }
		}
	</style>
@endsection
