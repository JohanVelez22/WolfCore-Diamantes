{{-- WCD-REN-002 · Pago de una renovación en el tiquete (diseño nuevo) --}}
@if ($descuento > 0)
	Descuento por días de gracia: -${{ pesos($descuento) }}<br>
	<strong>Pagó: ${{ pesos($efectivo + $banco) }}</strong><br>
@endif
@if ($efectivo > 0)
	Efectivo: ${{ pesos($efectivo) }}<br>
@endif
@if ($banco > 0)
	Banco: ${{ pesos($banco) }}<br>
@endif
@if ($conVencimiento)
	@foreach ($contratos as $contrato)
		Contrato {{ $contrato->numero }} vence el {{ $contrato->vence }}<br>
	@endforeach
@endif
