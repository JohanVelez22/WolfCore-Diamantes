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
{{-- WCD-DOC-019 · Cuándo empieza el mes siguiente: el día del contrato se cobra el mes cumplido y desde el otro día empieza uno nuevo --}}
@foreach ($contratos as $contrato)
	@isset($contrato->corte)
		Contrato {{ $contrato->numero }}: si viene el día {{ $contrato->corte }} de un mes, ese mes ya se cobra completo; desde el día siguiente empieza otro.<br>
	@endisset
@endforeach
