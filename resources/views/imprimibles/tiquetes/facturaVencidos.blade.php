{{-- imprimibles/plantillas/facturaVencidos (Proyectodiamantes 3.9.0): facturas del retiro automático de vencidos, tiquete POS. Con ?-> porque CI muestra el tiquete en blanco si un retiro no generó factura (mayores). --}}<!DOCTYPE html>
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
		@php $i = 0;
			foreach ($factura as $rowFactura):; @endphp
			<div class="centro">
				{!! html_escape($rowFactura?->negocio) !!}<br>
				{!! html_escape($rowFactura?->propietario) !!}<br>
				NIT{!! html_escape($rowFactura?->nit) !!}<br>
				{!! html_escape($rowFactura?->direccion) !!}<br>
				_________________________________
			</div>
			<table>
				<tr>
					<td>Factura de Venta No.</td>
					<td>{!! html_escape($rowFactura?->prefijo.'-'.$rowFactura?->factura) !!}</td>
				</tr>
				<tr>
					<td>Fecha:</td>
					<td>{!! html_escape($rowFactura?->fecha) !!}</td>
				</tr>
				<tr>
					<td>CC/NIT:</td>
					<td>{!! html_escape($rowFactura?->documento) !!}</td>
				</tr>
				<tr>
					<td>Nombre:</td>
					<td>{!! html_escape($rowFactura?->persona) !!}</td>
				</tr>
			</table>
			<div class="centro">
				_________________________________
			</div>
			<br>
			<table class="bordes">
				<thead>
					<th>--Código--</th>
					<th>--Detalle--</th>
					<th>--Meses--</th>
					<th>--Total--</th>
				</thead>
				<tbody>
					@php $totalExcluido	= 0;
						$totalGrabado	= 0;
						$totalIva		= 0;
						foreach ($result[$i] as $row):; @endphp
					<tr>
						<td>{!! html_escape($row->cod_compra) !!}</td>
						<td>{!! html_escape($row->detalle_factura_descripcion) !!}</td>
						<td>{!! html_escape($row->detalle_factura_meses) !!}</td>
						<td>${!! pesos($row->detalle_factura_valor) !!}</td>
						</tr>
						@php if($row->detalle_factura_iva > 0){
								$totalGrabado	+= $row->detalle_factura_valor;
								$totalIva		+= ($row->detalle_factura_valor/(($row->detalle_factura_iva/100)+1))*($row->detalle_factura_iva/100);
							}else{
								$totalExcluido	+= $row->detalle_factura_valor;
							} @endphp
					@php endforeach; @endphp
				</tbody>
			</table>
			<div class="centro">
				_________________________________
			</div>
			<br>
			@php $subtotal= $totalGrabado - $totalIva; @endphp
			<table>
				<tr>
					<td>TOTAL EXCLUIDO:</td>
					<td class="der">${!! pesos($totalExcluido) !!}</td>
				</tr>
				<tr>
					<td>TOTAL GRAVADO:</td>
					<td class="der">${!! pesos($subtotal) !!}</td>
				</tr>
				<tr>
					<td>TOTAL IVA:</td>
					<td class="der">${!! pesos($totalIva) !!}</td>
				</tr>
				<tr>
					<td>TOTAL A PAGAR:</td>
					<td class="der">${!! pesos($totalExcluido + $totalGrabado) !!}</td>
				</tr>
				<tr>
					<td>No.ITEMS:</td>
					<td class="der">{!! count($result) !!}</td>
				</tr>
			</table>
			<div class="centro">
				_________________________________
				<br>
				Forma de pago: {!! html_escape($rowFactura?->tipo_pago) !!}
				<br>
				_________________________________
			</div>
			<br>
			<div class="centro">
				{!! 'Régimen '.html_escape($rowFactura?->regimen).'<br> Res. '.html_escape($rowFactura?->resolucion).'<br>de '.html_escape($rowFactura?->res_fecha).' hasta '.html_escape($rowFactura?->resolucion_fecha_fin).'<br> Rango Autorizado del '.html_escape($rowFactura?->inicio).'<br>al '.html_escape($rowFactura?->fin)."<br>"/* seguro: texto fijo + html_escape */ !!}
				_________________________________
				<br>
				@php if($rowFactura?->resolucion_tipo == 'V')
						$pie = explode("-e-", $rowFactura?->pie_legal_gravados);
					else
						$pie = explode("-e-", $rowFactura?->pie_legal_no_gravados);
					foreach ($pie as $key => $value) {
						echo html_escape($value)."<br>";
					} @endphp
				_________________________________
				<br>
				<br>
				<br>
				---------------------------------
				<br>
				Firma Cliente C.C.
				<br>
				<br>
				@php $pie = explode("-e-", $rowFactura?->pie_comercial);
					foreach ($pie as $key => $value) {
						echo html_escape($value)."<br>";
					} @endphp
			@php $i++;
				endforeach; @endphp
		</div>
		<br>
	</div>
	<div class="salto"></div>
	<script nonce="{!! csp_nonce() !!}">
		window.onload= function(){
			window.print();
			window.close();
		}
	</script>	
</body>
</html>