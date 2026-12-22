{{-- imprimibles/plantillas/historial (Proyectodiamantes 3.9.0), tiquete POS independiente (sin el marco). --}}<!DOCTYPE html>
<html lang="es">
<head>
	<meta charset="utf-8">
	<title>Tiquete</title>
	<style>
		/* Tiquete de 80 mm (antes etiquetas font, b y center y atributos align: mismo aspecto con esta hoja) */
		#imprimible { width: 300px; padding: 10px; font-family: Helvetica, Arial, sans-serif; font-size: medium; font-weight: bold; }
		.centro { text-align: center; }
		.der { text-align: right; }
		table.bordes { border: 1px solid; }
		table.bordes td, table.bordes th { border: 1px solid; }
		.salto { page-break-after: always; break-after: page; }
	</style>
</head>
<body>
	<div id="imprimible">
		<div class="centro">
			{!! html_escape($dataCompra->negocio) !!}<br>
			_________________________________
			<br>
		</div>

		<table>
			<tr>
				<td>No.</td>
				<td>{!! html_escape($dataCompra->compra) !!}</td>
			</tr>
			<tr>
				<td>Fecha:</td>
				<td>{!! html_escape($dataCompra->compra_fechaco) !!}</td>
			</tr>
		</table>
		<div class="centro">
			_________________________________
		</div>
		<br>
		<table>
			<tbody>
				<tr>
					<td>Documento:</td>
					<td class="der">{!! html_escape($dataCompra->persona_cedula) !!}</td>
				</tr>
				<tr>
					<td>Nombre:</td>
					<td class="der">{!! html_escape($dataCompra->persona_nombre) !!}</td>
				</tr>
				<tr>
					<td>Teléfono:</td>{!! html_escape($dataCompra->persona_telefono) !!}</td>
				</tr>
				<tr><td colspan="2"><hr><hr></td></tr>
				@if (!$prorrogas)
					<tr>
						<td class="centro" colspan="2">SIN PRÓRROGAS QUE MOSTRAR</td>
					</tr>
				@endif
				@foreach ($prorrogas as $row)
					@php $date = null; $dateVence = null; @endphp
					@if ($row->vence!='')
						@php $date      = new DateTime($row->hasta); @endphp
						@php $date      = date_format($date, 'y-m-d'); @endphp
						@php $dateVence = new DateTime($row->vence); @endphp
						@php $dateVence = date_format($dateVence, 'y-m-d'); @endphp
					@endif
					<tr>
						<td>Prórroga Número:</td>
						<td class="der">{!! html_escape($row->numero) !!}</td>
					</tr>
					<tr>
						<td>Fecha de Pago:</td>
						<td class="der">{!! html_escape($row->fecha) !!}</td>
					</tr>
					<tr>
						<td>Total:</td>
						<td class="der">$ {!! pesos($row->valor) !!}</td>
					</tr>
					<tr>
						<td>Hasta:</td>
						<td class="der">{!! $date?html_escape($date):'Sin Datos' !!}{{-- seguro: html_escape o literal --}}</td>
					</tr>
					<tr>
						<td>Vence:</td>
						<td class="der">{!! $dateVence?html_escape($dateVence):'Sin Datos' !!}{{-- seguro: html_escape o literal --}}</td>
					</tr>
					<tr><td colspan="2"><hr></td></tr>
				@endforeach
			</tbody>
		</table>
		<div class="centro">
			_________________________________
		</div>
		<br>
		<div class="centro">
			_________________________________
			<br>
			@php $pie = explode("-e-", $dataCompra->pie_comercial);
				foreach ($pie as $key => $value) {
					echo html_escape($value)."<br>";
				} @endphp
		</div>
		<br>
	</div>
	<script nonce="{!! csp_nonce() !!}">
		window.onload= function(){
			window.print();
			window.close();
		}
	</script>	
</body>
</html>