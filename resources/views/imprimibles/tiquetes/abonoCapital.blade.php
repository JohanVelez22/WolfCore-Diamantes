{{-- WCD-FIN-007 · Tiquete de 80 mm del abono a capital. $abono = AbonoCapitalService::abono(). --}}
@php $dia = fn (?string $f): string => $f ? date('d/m/Y', (int) strtotime($f)) : ''; @endphp
<!DOCTYPE html>
<html lang="es">
<head>
	<meta charset="utf-8">
	<title>Abono a capital</title>
	<style>
		body { margin: 0; }
		#imprimible { box-sizing: border-box; width: 72mm; padding: 8px 2px; font-family: Helvetica, Arial, sans-serif; font-size: medium; font-weight: bold; }
		.centro { text-align: center; }
		.der { text-align: right; }
		table { width: 100%; }
		.linea td { border-top: 1px solid; }
	</style>
</head>
<body>
	<div id="imprimible">
		<div class="centro">{{ $abono->negocio }}<br>___________________________<br>ABONO A CAPITAL No. {{ $abono->numero }}@if ($abono->activo !== 't')<br>*** ANULADO ***@endif</div>
		<table>
			<tr><td>Fecha:</td><td class="der">{{ $dia($abono->fecha) }}</td></tr>
			<tr><td>Contrato:</td><td class="der">{{ $abono->contrato }}</td></tr>
			<tr><td>Fecha contrato:</td><td class="der">{{ $dia($abono->fecha_contrato) }}</td></tr>
			<tr><td>Documento:</td><td class="der">{{ $abono->documento }}</td></tr>
			<tr><td colspan="2">{{ $abono->cliente }}</td></tr>
			<tr class="linea"><td>Capital anterior:</td><td class="der">${{ pesos((float) $abono->capital_antes) }}</td></tr>
			<tr><td>Abono:</td><td class="der">${{ pesos((float) $abono->valor) }}</td></tr>
			<tr><td>Capital nuevo:</td><td class="der">${{ pesos((float) $abono->capital_despues) }}</td></tr>
			<tr class="linea"><td>Intereses ({{ $abono->meses_cobrados }} mes/es):</td><td class="der">${{ pesos((float) $abono->interes) }}</td></tr>
			<tr><td>TOTAL PAGADO:</td><td class="der">${{ pesos((float) $abono->total) }}</td></tr>
			<tr class="linea"><td>Pago hasta:</td><td class="der">{{ $dia($abono->pago_hasta) }}</td></tr>
			<tr><td>Valor del mes ahora:</td><td class="der">${{ pesos((float) $abono->valor_mes_nuevo) }}</td></tr>
		</table>
		<p>El contrato sigue vigente con el mismo número y la misma fecha.</p>
		@php $corte = (int) date('j', (int) strtotime($abono->fecha_contrato)); @endphp
		<p>Los meses se siguen contando desde el día {{ $corte }}{{ $corte > 28 ? ' (o el último día del mes que no lo tenga)' : '' }}. Si viene el mismo día {{ $corte }}, ese mes ya se cobra completo; desde el día siguiente empieza otro.</p>
	</div>
	<script nonce="{!! csp_nonce() !!}">
		window.onload = function () {
			window.print();
			window.close();
		};
	</script>
</body>
</html>
