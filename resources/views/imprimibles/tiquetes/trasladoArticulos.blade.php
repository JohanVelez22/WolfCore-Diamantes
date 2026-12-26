{{-- WCD-REQ-007 · Comprobante de 80 mm de un traslado de artículos. $traslado = fila de TrasladoArticulosService::traslados(). --}}
@php $estado = ['TRANSITO' => 'EN CAMINO', 'RECIBIDO' => 'RECIBIDO', 'DEVUELTO' => 'NO SE ENTREGÓ']; @endphp
<!DOCTYPE html>
<html lang="es">
<head>
	<meta charset="utf-8">
	<title>Traslado de artículos</title>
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
		<div class="centro">TRASLADO DE ARTÍCULOS<br>No. {{ $traslado->id }}</div>
		<table>
			<tr class="linea"><td>De:</td><td class="der">{{ $traslado->entrega }}</td></tr>
			<tr><td>Para:</td><td class="der">{{ $traslado->recibe }}</td></tr>
			<tr class="linea"><td>Entregado:</td><td class="der">{{ $traslado->fecha }}</td></tr>
			<tr><td>Entregó:</td><td class="der">{{ $traslado->usuario }}</td></tr>
			<tr><td>Los lleva:</td><td class="der">{{ $traslado->mensajero }}</td></tr>
		</table>
		<table>
			@foreach ($traslado->articulos as $a)
			<tr class="linea"><td>{{ $a->numero }}@if ($a->sede_compra) (de {{ $a->sede_compra }})@endif</td><td class="der">{{ $estado[$a->estado] }}</td></tr>
			<tr><td colspan="2">{{ $a->descripcion }}</td></tr>
			@if ($a->cerro)<tr><td colspan="2">{{ $a->estado === 'RECIBIDO' ? 'Recibió' : 'Anuló' }} {{ $a->cerro }}, {{ $a->cerrado }}</td></tr>@endif
			@endforeach
			<tr class="linea"><td>TOTAL:</td><td class="der">{{ App\Services\Informes\TrasladoArticulosService::cuantos(count($traslado->articulos)) }}</td></tr>
		</table>
		@if ($traslado->observacion)<p>Obs.: {{ $traslado->observacion }}</p>@endif
		<div class="firma">Entrega</div>
		<div class="firma">Quien los lleva</div>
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
