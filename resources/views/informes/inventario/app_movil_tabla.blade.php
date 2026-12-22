{{-- informes/inventario/V_Inventario_App_Movil_Tabla (referencia): contratos de un inventario de la app móvil --}}
<table class="table table-sm table-bordered table-hover" id="tblInventarios" width="100%">
		<caption>{!! html_escape($subtittle) !!}</caption>
		<thead>
			<tr class="text-center">
				<th> Nº Compra </th>
				<th> Tipo Compra </th>
				<th> Fecha Inventariado </th>
				<th> Estado </th>
			</tr>
		</thead>
		<tbody>
			@if (isset($datosInventario))
				@php $counterArt = 0;
					$contratosInventariados = 0;
					$contratosFaltantes = 0; @endphp
				@php foreach ($datosInventario as $row): 
					$fecha = $row->fecha != ''?explode(':',$row->fecha):'';
					$row->estado == 't'? $contratosInventariados++ : $contratosFaltantes++; @endphp
					<tr>
						<td>{!! html_escape($row->compra_compra) !!}</td>
						<td>{!! html_escape($row->tipoCompra) !!}</td>
						<td>{!! html_escape($fecha != ''? $fecha[0].':'.$fecha[1]:'') !!}</td>
						<td @php $row->estado != 't'?print 'class="font-weight-bold text-right text-warning"': print'class="font-weight-bold text-right text-success"'; @endphp>{!! $row->estado != 't'?'Faltante': 'Inventariado' !!}</td>
						@php $counterArt++; @endphp
					</tr>
				@php endforeach; @endphp
				<tr>
					<td class="font-weight-bold"> Total Contratos:</td>
					<td> {!! html_escape($counterArt) !!} </td>
					<td></td>
					<td></td>
				</tr>
				<tr>
					<td class="font-weight-bold">Inventariados:</td>
					<td class="font-weight-bold text-success">{!! html_escape($contratosInventariados) !!}</td>
					<td></td>
					<td></td>
				</tr>
				<tr>
					<td class="font-weight-bold">Faltantes:</td>
					<td class="font-weight-bold text-danger">{!! html_escape($contratosFaltantes) !!}</td>
					<td></td>
					<td></td>
				</tr>
			@endif
		</tbody>
	</table>