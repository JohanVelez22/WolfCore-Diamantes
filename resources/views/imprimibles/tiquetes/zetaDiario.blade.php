{{-- imprimibles/plantillas/zetaDiario (Proyectodiamantes 3.9.0), tiquete POS independiente (sin el marco). --}}<!DOCTYPE html>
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
		@php $fact = $facturas[$i]; @endphp
		<div class="centro">
			_________________________________
		</div>
			<table class="bordes">
				<thead>
					<th>DocMto</th>
					<th>Concepto</th>
					<th>Valor</th>
				</thead>
				<tbody>
					@php $valor = 0;
					foreach ($fact as $row2): 
						if($row2->estado=='t')
							$valor += $row2->valor; @endphp
					<tr>
						<td>{!! html_escape($row2->factura) !!}</td>
						<td>{!! html_escape(substr($row2->descripcion, 0 , 12)) !!}</td>
						<td class="der">${!! pesos($row2->valor).($row2->estado=='f'?' A':'') !!}</td>
					</tr>
					@endforeach
				</tbody>
			</table>
		<div class="centro">
			_________________________________
		</div>
		<br>
		{!! html_escape($date) !!}
		<br>
		${!! pesos($valor) !!}
		@php $i++; @endphp
		@endforeach
		<br>
		<div class="centro">
			_________________________________
		</div>
		<br>
		<div class="centro">
			_________________________________
		</div>
	</div>
	<script nonce="{!! csp_nonce() !!}">
		window.onload= function(){
			window.print();
			window.close();
		}
	</script>	
</body>
</html>