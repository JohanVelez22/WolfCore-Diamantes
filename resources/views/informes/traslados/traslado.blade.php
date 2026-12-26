{{-- Un traslado con sus artículos. $t = fila de TrasladoArticulosService::traslados(), $ver, $negocioId, $cuantos. --}}
@php
	$pendientes = array_values(array_filter($t->articulos, fn ($a) => $a->estado === 'TRANSITO'));
	$novedad = array_filter($pendientes, fn ($a) => $a->novedad !== null) !== [];
	$recibo = $ver === 'recibir';
	[$tono, $icono, $estado] = $pendientes !== []
		? ($novedad ? ['diferencia', 'fa-triangle-exclamation', 'Falta que llegue algo'] : ['transito', 'fa-truck', 'En camino'])
		: (array_filter($t->articulos, fn ($a) => $a->estado === 'RECIBIDO') !== [] ? ['conciliado', 'fa-circle-check', 'Recibido'] : ['devuelto', 'fa-rotate-left', 'Entrega anulada']);
	$nombres = ['TRANSITO' => 'En camino', 'RECIBIDO' => 'Recibido', 'DEVUELTO' => 'Volvió a la sede que entregó'];
	$lista = $recibo ? $pendientes : $t->articulos;
@endphp
<article class="ds-tarjeta ds-{{ $tono }}" aria-label="Traslado {{ $t->id }}">
	<div class="ds-cabeza">
		<h3>Traslado N.º {{ $t->id }}: {{ $t->entrega }} <span aria-hidden="true">→</span><span class="sr-only">a</span> {{ $t->recibe }}</h3>
		<span class="ds-estado"><i class="fa {{ $icono }}" aria-hidden="true"></i> {{ $estado }}</span>
	</div>
	<dl class="ds-datos">
		<div><dt>Entregó</dt><dd>{{ $t->usuario }}, {{ $t->fecha }}</dd></div>
		<div><dt>Los lleva</dt><dd>{{ $t->mensajero }}</dd></div>
		@if ($t->observacion)<div class="ds-ancho"><dt>Observación</dt><dd>{{ $t->observacion }}</dd></div>@endif
	</dl>
	@if ($recibo)
	{!! form_open('traslado_articulos_recibir', 'class="ta-recibir"') !!}
		<input type="hidden" name="traslado" value="{{ (int) $t->id }}">
		<p>Revise cada artículo y deje marcados <strong>solo los que tiene en la mano</strong>.</p>
	@endif
	<div class="table-responsive">
		<table class="table ds-tabla">
			<caption class="sr-only">Artículos del traslado {{ $t->id }}</caption>
			<thead><tr>@if ($recibo)<th scope="col">Llegó</th>@endif<th scope="col">Compra N.º</th><th scope="col">Artículo</th>@if (! $recibo)<th scope="col">Traslado</th><th scope="col">Hoy está</th>@endif</tr></thead>
			<tbody>
				@foreach ($lista as $a)
				<tr>
					@if ($recibo)<td data-t="Llegó"><input type="checkbox" name="articulos[]" value="{{ (int) $a->compra_id }}" checked aria-label="Llegó la compra {{ $a->numero }}, {{ $a->descripcion }}"></td>@endif
					<td data-t="Compra N.º"><strong>{{ $a->numero }}</strong>@if ($a->sede_compra) <span class="ds-origen">Es de {{ $a->sede_compra }}</span>@endif</td>
					<td>{{ $a->descripcion }}<br><small>{{ $a->tipo }}</small>
						@if ($a->novedad)<br><strong>No había llegado el {{ $a->novedad_fecha }}:</strong> {{ $a->novedad }}@endif</td>
					@if (! $recibo)
					<td data-t="Traslado">{{ $nombres[$a->estado] }}@if ($a->cerro)<br><small>{{ $a->cerro }}, {{ $a->cerrado }}</small>@endif @if ($a->nota && $a->estado === 'DEVUELTO')<br><small>{{ $a->nota }}</small>@endif</td>
					<td data-t="Hoy está">{{ mb_convert_case((string) $a->hoy, MB_CASE_TITLE) }}</td>
					@endif
				</tr>
				@endforeach
			</tbody>
		</table>
	</div>
	@if ($recibo)
		<div class="ds-form mb-3" data-novedad hidden>
			<label for="tn{{ $t->id }}">¿Qué pasó con los que no llegaron? (mínimo 10 letras)</label>
			<input type="text" class="form-control" id="tn{{ $t->id }}" name="nota" minlength="10" maxlength="200" autocomplete="off">
		</div>
		<button type="submit" class="btn btn-success ds-boton"><i class="fa fa-check" aria-hidden="true"></i> <span data-boton>Confirmar lo que llegó</span></button>
	</form>
	@endif
	<div class="ds-acciones mt-3">
		<a class="btn btn-secondary ds-boton" href="{{ base_url('traslado_articulos_comprobante?id='.(int) $t->id) }}" target="_blank" rel="noopener"><i class="fa fa-print" aria-hidden="true"></i> Imprimir comprobante</a>
		@if ($pendientes !== [] && (int) $t->entrega_id === $negocioId)
		<details>
			<summary class="ds-boton">Volvieron o no salieron</summary>
			{!! form_open('traslado_articulos_anular', 'class="ds-form"') !!}
				<input type="hidden" name="traslado" value="{{ (int) $t->id }}">
				<p>Úselo solo si tiene {{ count($pendientes) === 1 ? 'el artículo' : 'los '.count($pendientes).' artículos' }} otra vez en esta sede.</p>
				<label for="tm{{ $t->id }}">¿Por qué? (mínimo 10 letras)</label>
				<input type="text" class="form-control" id="tm{{ $t->id }}" name="motivo" minlength="10" maxlength="200" required autocomplete="off">
				<button type="submit" class="btn btn-danger ds-boton">Anular la entrega de {{ $cuantos(count($pendientes)) }}</button>
			</form>
		</details>
		@endif
	</div>
</article>
