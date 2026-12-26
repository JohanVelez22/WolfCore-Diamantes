{{-- Lista de traslados. $traslados, $dia, $estados, $negocioId, $puedeOperar, $vacio (texto si no hay). --}}
@forelse ($traslados as $t)
@php
	[$tono, $icono, $nombre] = $estados[$t->estado];
	$soyDueno = (int) $t->dueno_id === $negocioId;
	$soyRecibe = (int) $t->recibe_id === $negocioId;
	$falta = in_array($t->estado, ['DIFERENCIA', 'RESUELTO'], true) ? (float) $t->valor - (float) $t->valor_recibido : 0;
@endphp
<article class="ds-tarjeta ds-{{ $tono }}" aria-label="Traslado {{ $t->id }}">
	<div class="ds-cabeza">
		<h3>Traslado N.º {{ $t->id }}: {{ $t->recibe }} <span aria-hidden="true">→</span><span class="sr-only">a</span> {{ $t->dueno }}</h3>
		<span class="ds-estado"><i class="fa {{ $icono }}" aria-hidden="true"></i> {{ $nombre }}</span>
	</div>
	<dl class="ds-datos">
		<div><dt>Valor</dt><dd class="ds-valor">${{ pesos((float) $t->valor) }}</dd></div>
		@if ($t->valor_recibido !== null)<div><dt>Recibido</dt><dd class="ds-valor">${{ pesos((float) $t->valor_recibido) }}</dd></div>@endif
		@if ($falta > 0)<div><dt>Falta</dt><dd class="ds-valor ds-falta">${{ pesos($falta) }}</dd></div>@endif
		<div><dt>Entregó</dt><dd>{{ $t->usuario_entrega }}, {{ $dia($t->fecha_entrega) }} {{ $t->hora_entrega }}</dd></div>
		<div><dt>Lo lleva</dt><dd>{{ $t->mensajero }}</dd></div>
		@if ($t->usuario_recibe)<div><dt>Recibió</dt><dd>{{ $t->usuario_recibe }}, {{ $dia($t->fecha_recibe) }} {{ $t->hora_recibe }}</dd></div>@endif
		<div class="ds-ancho"><dt>Contratos</dt><dd>{{ $t->contratos ?: 'Ninguno: la entrega se anuló' }}</dd></div>
		@if ($t->observacion)<div class="ds-ancho"><dt>Observación</dt><dd>{{ $t->observacion }}</dd></div>@endif
		@if ($t->nota)<div class="ds-ancho"><dt>Nota</dt><dd>{{ $t->nota }}</dd></div>@endif
		@if ($t->responsable)
		<div><dt>Responde por lo que faltó</dt><dd>{{ $t->responsable }}</dd></div>
		<div><dt>Lo decidió</dt><dd>{{ $t->usuario_resuelve }}, {{ $dia($t->fecha_resuelve) }}</dd></div>
		<div class="ds-ancho"><dt>Motivo</dt><dd>{{ $t->motivo_cierre }}</dd></div>
		@endif
	</dl>
	<div class="ds-acciones">
		@if ($soyDueno || $soyRecibe)<a class="btn btn-secondary ds-boton" href="{{ base_url('traslado_comprobante?id='.(int) $t->id) }}" target="_blank" rel="noopener"><i class="fa fa-print" aria-hidden="true"></i> Imprimir comprobante</a>@endif
		@if ($puedeOperar && $soyDueno && $falta > 0)
		<details>
			<summary class="ds-boton">Llegó el dinero que faltaba</summary>
			<form action="{{ base_url('traslado_completar') }}" method="post" class="ds-form">
				<input type="hidden" name="traslado" value="{{ (int) $t->id }}">
				<label for="cf{{ $t->id }}">Fecha en que llegó</label>
				<input type="date" class="form-control" id="cf{{ $t->id }}" name="fechaTraslado" value="{{ $fecha }}" min="{{ $fechaMin }}" max="{{ $fechaMax }}" required>
				<label for="cn{{ $t->id }}">¿Cómo apareció? (mínimo 10 letras)</label>
				<input type="text" class="form-control" id="cn{{ $t->id }}" name="nota" minlength="10" maxlength="200" required>
				<button type="submit" class="btn btn-success ds-boton">Confirmar recepción de ${{ pesos($falta) }}</button>
			</form>
		</details>
		@endif
		@if ($esAdmin && $t->estado === 'DIFERENCIA')
		<details>
			<summary class="ds-boton">Cerrar la diferencia</summary>
			<form action="{{ base_url('traslado_resolver') }}" method="post" class="ds-form">
				<input type="hidden" name="traslado" value="{{ (int) $t->id }}">
				<p>Solo deja escrita su decisión. No cobra nada a nadie ni mueve dinero de las cajas.</p>
				<label for="xr{{ $t->id }}">¿Quién responde por los ${{ pesos($falta) }}?</label>
				<input type="text" class="form-control" id="xr{{ $t->id }}" name="responsable" minlength="3" maxlength="80" required autocomplete="off">
				<label for="xm{{ $t->id }}">¿Qué pasó y qué se decidió? (mínimo 10 letras)</label>
				<input type="text" class="form-control" id="xm{{ $t->id }}" name="motivo" minlength="10" maxlength="200" required autocomplete="off">
				<button type="submit" class="btn btn-danger ds-boton">Cerrar la diferencia de ${{ pesos($falta) }}</button>
			</form>
		</details>
		@endif
		@if ($puedeOperar && (($soyRecibe && $t->estado === 'TRANSITO') || ($soyDueno && in_array($t->estado, ['CONCILIADO', 'DIFERENCIA'], true))))
		<details>
			<summary class="ds-boton">Corregir un error</summary>
			<form action="{{ base_url('traslado_deshacer') }}" method="post" class="ds-form">
				<input type="hidden" name="traslado" value="{{ (int) $t->id }}">
				<p>{{ $t->estado === 'TRANSITO' ? 'Úselo si el mensajero no salió o devolvió la plata. Vuelve a quedar por entregar.' : 'Úselo si confirmó por error. El traslado vuelve a quedar en tránsito.' }}</p>
				<label for="cm{{ $t->id }}">Motivo (mínimo 10 letras)</label>
				<input type="text" class="form-control" id="cm{{ $t->id }}" name="motivo" minlength="10" maxlength="200" required>
				<button type="submit" class="btn btn-danger ds-boton">{{ $t->estado === 'TRANSITO' ? 'Anular esta entrega' : 'Anular la confirmación' }}</button>
			</form>
		</details>
		@endif
	</div>
</article>
@empty
<p class="ds-vacio"><i class="fa fa-circle-check" aria-hidden="true"></i> {{ $vacio }}</p>
@endforelse
