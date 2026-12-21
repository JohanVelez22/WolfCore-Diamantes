{{-- imprimibles/plantillas/diario (Proyectodiamantes 3.9.0), tiquete POS independiente (sin el marco). --}}<!DOCTYPE html>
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
			{!! html_escape($negocio->negocio) !!}<br>
			{!! html_escape($negocio->propietario) !!}<br>
			NIT {!! html_escape($negocio->nit) !!}<br>
			_________________________________
			<br>INFORME DIARIO ZETA<br>
			_________________________________
			<br>
		</div>

		<table>
			<tr>
				<td>Fecha:</td>
				<td>{!! html_escape($fecha) !!}</td>
			</tr>
			<tr>
				<td>Caja:</td>
				<td>1</td>
			</tr>
		</table>
		<div class="centro">
			_________________________________
		</div>
		<br>
		@php $i	= 0;
			$total = 0;
			foreach ($resoluciones as $row):
				$date = new DateTime($row->fecha);
				$date = date_format($date, 'Y-m-d H:i'); @endphp
		<div class="centro">
			_________________________________
		</div>
		<br>
		<table>
			<tbody>
				<tr>
					<td>Res.Número:</td>
					<td class="der">{!! html_escape($row->resolucion) !!}</td>
				</tr>
				<tr>
					<td>Factura Inicial:</td>
					<td class="der">{!! html_escape($row->minima) !!}</td>
				</tr>
				<tr>
					<td>Factura Final:</td>
					<td class="der">{!! html_escape($row->maxima) !!}</td>
				</tr>
				<tr>
					<td>Total Registros:</td>
					<td class="der">{!! html_escape($row->registros) !!}</td>
				</tr>
				<tr>
					<td>Total Anulados:</td>
					<td class="der">{!! html_escape($row->anulados) !!}</td>
				</tr>
				<br>					
			</tbody>
		</table>
		<div class="centro">
			{!! $row->rt=='S'?"RENOVACIÓN Y RETROVENTA":"VENTAS" !!}
			_________________________________
		</div>
		<br>
		@php if($row->rt == 'S'):
			$fact = $facturas[0];
			foreach ($fact as $row2): 
				$total += $row2->total; @endphp
		<div class="centro">
			=======* Ventas Excluidas *======
		</div>
		<br>
		<table>
			<tr>
				<td>Exentos o Excluidos:</td>
				<td class="der">${!! pesos($row2->total) !!}</td>
			</tr>
			<tr>
				<td>Total Excluidos:</td>
				<td class="der">${!! pesos($row2->total) !!}</td>
			</tr>
		</table>
		@php endforeach;
		else:
			if(isset($facturas[1])):
				$fact = $facturas[1];
				foreach ($fact as $row2):; @endphp
				<div class="centro">
					=====* Ventas Gravadas 19% *=====
					{!! html_escape($row2->grupo) !!}
				</div>
				<br>
				<table>
					<tr>
						<td>Gravadas 19%:</td>
						<td class="der">${!! pesos($row2->subtotal) !!}</td>
					</tr>
					<tr>
						<td>Subtotal:</td>
						<td class="der">${!! pesos($row2->subtotal) !!}</td>
					</tr>
					<tr>
						<td>Descuentos:</td>
						<td class="der">$0</td>
					</tr>
					<tr>
						<td>Valor IVA:</td>
						<td class="der">${!! pesos($row2->iva) !!}</td>
					</tr>
					<tr>
						<td>{!! $row->rt=='S'?"Total Ventas Excluidas:":"Valor Neto:" !!}</td>
						<td class="der">${!! pesos($row2->total) !!}</td>
					</tr>
				</table>
				@php $total += $row2->total;
				endforeach;
			endif; @endphp
			@endif
		<div class="centro">
			_________________________________
		</div>
		<br>
		@php $i++; @endphp
		@endforeach
		<br>
		<table>
			<tr>
				<td>Efectivo:</td>
				<td class="der">${!! pesos($total) !!}</td>
			</tr>
			<tr>
				<td>Cheque:</td>
				<td class="der">$0</td>
			</tr>
			<tr>
				<td>Tarjeta Deb:</td>
				<td class="der">$0</td>
			</tr>
			<tr>
				<td>Tarjeta Cred:</td>
				<td class="der">$0</td>
			</tr>
			<tr>
				<td>Crédito:</td>
				<td class="der">$0</td>
			</tr>
			<tr>
				<td>Otros:</td>
				<td class="der">$0</td>
			</tr>
		</table>
		{!! html_escape($date) !!}
		<br>
		<div class="centro">
			_________________________________
		</div>
		<br>
		<div class="centro">
			_________________________________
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