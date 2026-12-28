{{-- imprimibles/plantillas/comprobante (Proyectodiamantes 3.9.0), tiquete POS independiente (sin el marco). --}}

<!DOCTYPE html>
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
		table.bordes { border: 1px solid; }
		table.bordes td, table.bordes th { border: 1px solid; }
		.salto { page-break-after: always; break-after: page; }
	</style>
</head>
<body>
	<div id="imprimible">
		<div class="centro">
			{!! html_escape($data['comprobante']->negocio) !!}<br>
			<span class="raya"></span>
		</div>
		<table>
			<tr>
				<td>No.</td>
				<td>{!! html_escape($data['comprobante']->comprobante) !!}</td>
			</tr>
			<tr>
				<td>Fecha:</td>
				<td>{!! html_escape(strlen((string) $data['comprobante']->fecha) === 10 ? date('d/m/Y', strtotime($data['comprobante']->fecha)) : $data['comprobante']->fecha) !!}</td>
			</tr>
		</table>
		@php $total = 0; @endphp
		<table>
			<tbody>
				@if ($data['tipo']=='Salida de Almacén' || $data['tipo']=='Abono')
					@php if(isset($data['comprobante']->compra)){; @endphp
						<tr>
							<td>Compra:</td>
							<td class="der">{!! html_escape($data['comprobante']->compra) !!}</td>
						</tr>
					@php } @endphp
					@php if(isset($data['comprobante']->separado)){; @endphp
						<tr>
							<td>Separado:</td>
							<td class="der">{!! html_escape($data['comprobante']->separado) !!}</td>
						</tr>
					@php } @endphp
					<tr>
						<td>Documento:</td>
						<td class="der">{!! html_escape($data['comprobante']->persona_cedula) !!}</td>
					</tr>
					<tr>
						<td>Nombre:</td>
						<td class="der">{!! html_escape($data['comprobante']->persona_nombre) !!}</td>
					</tr>
					<tr>
						<td>Teléfono:</td>
						<td class="der">{!! html_escape($data['comprobante']->persona_telefono) !!}</td>
					</tr>
				@endif
				@if ($data['tipo']!='Abono')
				@foreach ($data['result'] as $row)
					@php $date      = new DateTime($row->hasta); @endphp
					@php $date      = date_format($date, 'd/m/Y'); @endphp
					@php $dateVence = new DateTime($row->vence); @endphp
					@php $dateVence = date_format($dateVence, 'd/m/Y'); @endphp
					<tr>
						<td>{!! html_escape($data['tipo']) !!}:</td>
						<td class="der">{!! html_escape($row->numero) !!}</td>
					</tr>
					<tr>
						<td>{!! $data['tipo']=='Salida de Almacén'?'Compra':'Contrato' !!} :</td>
						<td class="der">{!! html_escape($row->compra) !!}</td>
					</tr>
					@if ($data['tipo']!='Salida de Almacén')
						<tr>
							<td>Meses:</td>
							<td class="der">{!! html_escape($row->meses) !!}</td>
						</tr>
					@endif

					@if (isset($row->detalle))
						<tr>
							<td colspan="2">{!! html_escape($row->detalle) !!}</td>
						</tr>
					@endif

					@if ($data['tipo']=='Renovación' || $data['tipo']=='PRORROGA')
						<tr>
							<td>Total:</td>
							<td class="der">$ {!! pesos($row->valor) !!}</td>
						</tr>
						@php $total += $row->valor; @endphp
					@elseif ($data['tipo']=='Retiro')
						<tr>
							<td>Sobrecosto:</td>
							<td class="der">$ {!! pesos($row->valor) !!}</td>
						</tr>
						<tr>
							<td>Total:</td>
							<td class="der">$ {!! pesos($row->total) !!}</td>
						</tr>
						@php $total += $row->total; @endphp
					@elseif ($data['tipo']=='Salida de Almacén')
						<tr>
							<td>Total:</td>
							<td class="der">$ {!! pesos($row->total) !!}</td>
						</tr>
						@php $total += $row->total; @endphp
					@endif

					@if ($data['tipo']=='Renovación' || $data['tipo']=='PRORROGA')
						<tr>
							<td>Hasta:</td>
							<td class="der">{!! html_escape($date) !!}</td>
						</tr>
						<tr>
							<td>Vence:</td>
							<td class="der">{!! html_escape($dateVence) !!}</td>
						</tr>
					@endif
					<tr><td><br></td></tr>
				@endforeach
				@php else:
						$total = $data['comprobante']->valor;
					endif; @endphp
			</tbody>
		</table>
		<table>
			<tr>
				<td>TOTAL:</td>
				<td class="der">${!! pesos($total) !!}</td>
			</tr>
			<tr>
				@if ($data['tipo']!='Abono')
				<td>No.ITEMS:</td>
				<td class="der">{!! count($data['result']) !!}</td>
				@else
				<td>SALDO:</td>
				<td class="der">${!! pesos($data['comprobante']->saldo) !!}</td>
			@endif
			</tr>
		</table>
@if (!empty($data['pago']))
		<div class="centro">@include('imprimibles.tiquetes.pago_renovacion', $data['pago'] + ['conVencimiento' => false])</div>
@endif
@include('imprimibles.tiquetes.adelantos', ['adelantos' => $data['adelantos'] ?? []])
@include('imprimibles.tiquetes.salida_remate', ['salidas' => $data['salidas'] ?? []])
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