{{-- WCD-FIN-013 · Meses adelantados en el recibo de una renovación (los dos diseños) --}}
@if (!empty($adelantos))
		<div class="centro">
			MESES ADELANTADOS<br>
@foreach ($adelantos as $adelanto)
			Contrato {{ $adelanto->numero }}: {{ $adelanto->meses }} {{ $adelanto->meses == 1 ? 'mes' : 'meses' }} (${{ pesos($adelanto->valor) }})<br>
@endforeach
			Los meses adelantados no se devuelven.<br>
			_________________________________
		</div>
@endif
