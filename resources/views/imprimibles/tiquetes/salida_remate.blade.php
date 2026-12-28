{{-- WCD-UX-026 · Contratos que salieron de remate con esta renovación, con la cuenta del día del pago (los dos diseños) --}}
@if (!empty($salidas))
		<div class="centro">
			SALIÓ DE REMATE<br>
@foreach ($salidas as $salida)
			Contrato {{ $salida->numero }}:
@if ((int) $salida->pendientes > 0)
			debe {{ $salida->pendientes }} {{ $salida->pendientes == 1 ? 'mes' : 'meses' }}<br>
@if ($salida->habiles !== null)
			Meses hábiles: {{ $salida->habiles }}<br>
@endif
@else
			al día<br>
@endif
@if ($salida->remate_desde)
			Si no vuelve a pagar, puede volver a remate desde el {{ $salida->remate_desde }}<br>
@endif
@endforeach
			<span class="raya"></span>
		</div>
@endif
