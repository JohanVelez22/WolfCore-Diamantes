{{-- imprimibles/plantillas/factura (Proyectodiamantes 3.9.0), tiquete POS independiente (sin el marco). --}}<!DOCTYPE html>
<html lang="es">
<head>
	<meta charset="utf-8">
	<title>Tiquete</title>
	<style>
		/* Tiquete de 80 mm (antes etiquetas font, b y center y atributos align: mismo aspecto con esta hoja) */
		body { margin: 0; }
		#imprimible { box-sizing: border-box; width: 72mm; margin: 0 auto; padding: 8px 2px; overflow-wrap: break-word; font-family: Helvetica, Arial, sans-serif; font-size: medium; font-weight: bold; }
		.centro { text-align: center; }
		.der { text-align: right; }
		.raya { display: block; border-top: 1px solid; margin: 4px 0; }
		tr { break-inside: avoid; }
		.fecha { white-space: nowrap; }
		table.bordes { width: 100%; border: 1px solid; border-collapse: collapse; font-size: 12px; }
		table.bordes td, table.bordes th { border: 1px solid; }
		.salto { page-break-after: always; break-after: page; }
	</style>
</head>
<body>
	<div id="imprimible">
		<div class="centro">
			{!! html_escape($data['factura']->propietario) !!}<br>
			NIT{!! html_escape($data['factura']->nit) !!}<br>
			{!! html_escape($data['factura']->negocio) !!}<br>
			{!! html_escape($data['factura']->direccion) !!}<br>
			<span class="raya"></span>
		</div>
		<table>
			<tr>
				<td>Doc. Equiv. a Factura No.</td>
				<td>{!! html_escape($data['factura']->prefijo.'-'.$data['factura']->factura) !!}</td>
			</tr>
			<tr>
				<td>Fecha:</td>
				<td class="fecha">{!! html_escape($data['factura']->fecha) !!}</td>
			</tr>
			<!--tr>
				<td>CC/NIT:</td>
				<td>{!! html_escape($data['factura']->documento) !!}</td>
			</tr>
			<tr>
				<td>Nombre:</td>
				<td>{!! html_escape($data['factura']->persona) !!}</td>
			</tr-->
		</table>
		<div class="centro">
			<span class="raya"></span>
		</div>
		<br>
		<table class="bordes">
			<thead>
				<th>Código</th>
				<th>Detalle</th>
				@if ($data['tipo'] != 'VENTA' && $data['tipo']!='SOBRECOSTO')
					<th>Meses</th>
				@endif
				<th>Total</th>
			</thead>
			<tbody>
				@php $totalExcluido	= 0;
					$totalGrabado	= 0;
					$totalIva		= 0;
					foreach ($data['result'] as $row):; @endphp
				<tr>
					<td>{!! html_escape($row->cod_compra) !!}</td>
					<td>{!! html_escape(((!empty($data['tipo']) AND $data['tipo']!='VENTA')?$data['tipo']:$row->detalle)) !!}</td>
					@if ($data['tipo'] != 'VENTA' && $data['tipo']!='SOBRECOSTO')
						<td>{!! html_escape($row->detalle_factura_meses) !!}</td>
					@endif
					<td>${!! pesos($row->detalle_factura_valor) !!}</td>
					</tr>
					@php if($row->detalle_factura_iva > 0){
							$totalGrabado	+= $row->detalle_factura_valor;
							$totalIva		+= ($row->detalle_factura_valor/(($row->detalle_factura_iva/100)+1))*($row->detalle_factura_iva/100);
						}else{
							$totalExcluido	+= $row->detalle_factura_valor;
						} @endphp
				@endforeach
			</tbody>
		</table>
		<div class="centro">
			<span class="raya"></span>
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
				<td class="der">{!! count($data['result']) !!}</td>
			</tr>
		</table>
		<div class="centro">
			<span class="raya"></span>
			<br>
			<strong>Medios de pago:</strong>
			<br>
			@php if (!empty($data['pago'])) {
					echo view('imprimibles.tiquetes.pago_renovacion', $data['pago'] + ['conVencimiento' => true])->render();
				} elseif (!empty($data['result'][0]->medios_pago)) {
					$medios_pago = explode(',', $data['result'][0]->medios_pago); 
					foreach ($medios_pago as $pago) {
						echo html_escape($pago) . "<br>";
					}
				} else {
					echo "No hay medios de pago registrados.";
				} @endphp
			<span class="raya"></span>
		</div>
@include('imprimibles.tiquetes.adelantos', ['adelantos' => $data['adelantos'] ?? []])
@include('imprimibles.tiquetes.salida_remate', ['salidas' => $data['salidas'] ?? []])
		<br>
		<div class="centro">
			@php $inicio=$data['factura']->res_fecha;
				$fin=$data['factura']->resolucion_fecha_fin;
				$datetime1=new DateTime($inicio);
				$datetime2=new DateTime($fin);
				$interval=$datetime2->diff($datetime1);
				$intervalMeses=$interval->format("%m");
				$intervalAnios = $interval->format("%y")*12;
				$meses=$intervalMeses+$intervalAnios; @endphp
			{!! html_escape($data['factura']->regimen).'<br> Res. POS '.html_escape($data['factura']->resolucion).'<br>de '.html_escape($data['factura']->res_fecha).' Vigencia '.$meses.' meses<br> Rango Autorizado del '.html_escape($data['factura']->inicio).'<br>al '.html_escape($data['factura']->fin)."<br>" !!}
			<span class="raya"></span>
			<br>
			@php if($data['factura']->resolucion_tipo == 'V')
					$pie = explode("-e-", $data['factura']->pie_legal_gravados);
				else
					$pie = explode("-e-", $data['factura']->pie_legal_no_gravados);
				foreach ($pie as $key => $value) {
					echo html_escape($value)."<br>";
				} @endphp
			<span class="raya"></span>
			<br>
			<br>
			<br>
			---------------------------------
			<br>
			Firma Cliente C.C.
			<br>
			<br>
			@php $pie = explode("-e-", $data['factura']->pie_comercial);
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