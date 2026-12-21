{{-- informes/inventario/ (vista parcial de CodeIgniter, referencia) --}}
	<table class="table table-sm table-bordered table-hover" id="tblInventarios" width="100%">
		<caption>{!! html_escape($subtittle) !!}</caption>
		<thead>
			<tr class="text-center">
				@if (isset($global) && $global == true)
					<th>Negocio</th>
				@endif
				<th> Nº Compra </th>
				<th> Fecha Compra </th>
				<th> Descripción </th>
				<th> Meses </th>
				<th> Valor </th>
				<th> Pagado </th>
				<th> Debe </th>
				<th> Retiro </th>
			</tr>
		</thead>
		<tbody>
			@if (isset($datosInventario))
				@php $sumaValor  = 0; @endphp
				@php $sumaPro    = 0; @endphp
				@php $sumaCobrar = 0; @endphp
				@php $sumaRetiro = 0; @endphp
				@php $counterArt = 0; @endphp
				@foreach ($datosInventario as $row)
					<tr>
						@if (isset($global) && $global == true)
						<th>{!! html_escape($row->negocio_globus) !!}</th>
						@endif
						<td>{!! html_escape($row->compra_compra) !!}</td>
						<td>{!! html_escape($row->compra_fechaco) !!}</td>
						<td>
							<b>Placa:</b> {!! html_escape($row->vehiculo_placa) !!} 
							<b>Modelo:</b> {!! html_escape($row->vehiculo_modelo) !!} 
							<b>Clase:</b> {!! html_escape($row->vehiculo_clase) !!} 
							<b>Marca:</b> {!! html_escape($row->vehiculo_marca) !!} 
							<b>CC:</b> {!! html_escape($row->vehiculo_cilindraje) !!} 
							<br>
							<b>Observaciones:</b> {!! html_escape($row->vehiculo_observacion) !!} 
						</td>
						@php $compra_meses = $row->compra_tiempo - $row->compra_valpro/($row->compra_valactual * $row->compra_sobre); @endphp
						<td>{!! html_escape($compra_meses) !!}</td>
						<td class="text-right">{!! pesos($row->compra_valactual) !!}</td>
						<td class="text-right">{!! pesos($row->compra_valpro) !!}</td>
						@php $compra_valcobrar = $row->compra_valactual * $row->compra_sobre * $row->compra_tiempo -$row->compra_valpro; @endphp
						<td class="text-right">{!! pesos($compra_valcobrar<0?0:$compra_valcobrar) !!}</td>
						@php $compra_valretiro = ($compra_valcobrar<0?0:$compra_valcobrar) + $row->compra_valactual; @endphp
						<td class="text-right">{!! pesos($compra_valretiro) !!}</td>
						@php $sumaValor += $row->compra_valactual; @endphp
						@php $sumaPro    += $row->compra_valpro; @endphp
						@php $sumaCobrar += $compra_valcobrar; @endphp
						@php $sumaRetiro += $compra_valretiro; @endphp
						@php $counterArt++; @endphp
					</tr>
				@endforeach
				<tr>
					@if (isset($global) && $global == true)
						<td></td>
					@endif
					<td class="font-weight-bold"> Totales:</td>
					<td> {!! html_escape($counterArt) !!} </td>
					<td></td>
					<td></td>
					<td class="font-weight-bold text-right">{!! pesos($sumaValor) !!}</td>
					<td class="font-weight-bold text-right">{!! pesos($sumaPro) !!}</td>
					<td class="font-weight-bold text-right">{!! pesos($sumaCobrar) !!}</td>
					<td class="font-weight-bold text-right">{!! pesos($sumaRetiro) !!}</td>
				</tr>
			@endif
		</tbody>
	</table>