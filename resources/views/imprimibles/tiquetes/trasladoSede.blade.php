{{-- WCD-FIN-009 · Comprobante de 80 mm de un traslado entre sucursales. $traslado = fila de CuentasSedesService::traslados(). --}}
@php
	$dia = fn (?string $f): string => $f ? date('d/m/Y', (int) strtotime($f)) : '';
	$estado = ['TRANSITO' => 'EN TRÁNSITO', 'CONCILIADO' => 'CONCILIADO', 'DIFERENCIA' => 'CON DIFERENCIA', 'RESUELTO' => 'DIFERENCIA CERRADA', 'DEVUELTO' => 'ENTREGA ANULADA'][$traslado->estado];
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
	<meta charset="utf-8">
	<title>Traslado entre sucursales</title>
	<style>
		body { margin: 0; }
		#imprimible { box-sizing: border-box; width: 72mm; padding: 8px 2px; font-family: Helvetica, Arial, sans-serif; font-size: medium; font-weight: bold; }
		.centro { text-align: center; }
		.der { text-align: right; }
		table { width: 100%; }
		.linea td { border-top: 1px solid; }
		.firma { margin-top: 42px; border-top: 1px solid; }
	</style>
</head>
<body>
	<div id="imprimible">
		<div class="centro">TRASLADO ENTRE SUCURSALES<br>No. {{ $traslado->id }}<br>*** {{ $estado }} ***</div>
		<table>
			<tr class="linea"><td>De:</td><td class="der">{{ $traslado->recibe }}</td></tr>
			<tr><td>Para:</td><td class="der">{{ $traslado->dueno }}</td></tr>
			<tr><td>VALOR:</td><td class="der">${{ pesos((float) $traslado->valor) }}</td></tr>
			<tr class="linea"><td>Entregado:</td><td class="der">{{ $dia($traslado->fecha_entrega) }} {{ $traslado->hora_entrega }}</td></tr>
			<tr><td>Entregó:</td><td class="der">{{ $traslado->usuario_entrega }}</td></tr>
			<tr><td>Lo lleva:</td><td class="der">{{ $traslado->mensajero }}</td></tr>
			@if ($traslado->valor_recibido !== null)
			<tr class="linea"><td>Recibido:</td><td class="der">{{ $dia($traslado->fecha_recibe) }} {{ $traslado->hora_recibe }}</td></tr>
			<tr><td>Recibió:</td><td class="der">{{ $traslado->usuario_recibe }}</td></tr>
			<tr><td>Valor recibido:</td><td class="der">${{ pesos((float) $traslado->valor_recibido) }}</td></tr>
			@if (in_array($traslado->estado, ['DIFERENCIA', 'RESUELTO'], true))<tr><td>FALTA:</td><td class="der">${{ pesos((float) $traslado->valor - (float) $traslado->valor_recibido) }}</td></tr>@endif
			@endif
		</table>
		<p>Prórrogas de los contratos: {{ $traslado->contratos }}</p>
		@if ($traslado->observacion)<p>Obs.: {{ $traslado->observacion }}</p>@endif
		@if ($traslado->nota)<p>Nota: {{ $traslado->nota }}</p>@endif
		<div class="firma">Entrega</div>
		<div class="firma">Mensajero</div>
		<div class="firma">Recibe</div>
	</div>
	<script nonce="{!! csp_nonce() !!}">
		window.onload = function () {
			window.print();
			window.close();
		};
	</script>
</body>
</html>
