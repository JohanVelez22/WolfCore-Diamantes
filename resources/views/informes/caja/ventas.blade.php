{{-- informes/caja/V_CajaOperacionesVentas de CodeIgniter (referencia) --}}
	<table class="table table-sm table-bordered table-hover" id="tblCaja" width="100%">
		<caption>{!! html_escape($tittle) !!}</caption>
		<thead>
			<tr class="text-center">
				<th> Fecha </th>
				<th> Nº Compra </th>
				<th> Fecha Compra </th>
				<th> Valor Compra </th>
				<th> Nº Venta </th>
				<th> Utilidad </th>
				<th> Total </th>
				<th> Estado </th>
			</tr>
		</thead>
		<tbody>
			@if (isset($datosCaja))
				@php $counter         = 0; @endphp
				@php $counterDia      = 0; @endphp
				@php $sumaCompraDia   = 0; @endphp
				@php $sumaUtilidadDia = 0; @endphp
				@php $sumaVentasDia   = 0; @endphp
				@php $sumaCompra      = 0; @endphp
				@php $sumaUtilidad    = 0; @endphp
				@php $sumaVentas      = 0; @endphp
				@php $dateAft         = ''; @endphp
				@foreach ($datosCaja as $row)
					@php $dateNow = $row->retiro_fecha; @endphp
					@if ($dateNow!=$dateAft && $counterDia>0)
						<tr class="dl-fila-total">
							<td> <b>Registros:</b> {!! html_escape($counterDia) !!}</td>
							<td></td>
							<td class="font-weight-bold text-center"> Total: </td>
							<td class="font-weight-bold"> {!! pesos($sumaCompraDia) !!} </td>
							<td></td>
							<td class="font-weight-bold"> {!! pesos($sumaUtilidadDia) !!} </td>
							<td class="font-weight-bold"> {!! pesos($sumaVentasDia) !!} </td>
							<td></td>
							@php $sumaCompraDia   = 0; @endphp
							@php $sumaUtilidadDia = 0; @endphp
							@php $sumaVentasDia   = 0; @endphp
							@php $counterDia      = 0; @endphp
						</tr>
					@endif
					@if ($dateNow!=$dateAft)
						<tr>
							@php $date = date_create( $row->retiro_fecha); @endphp
							<td class="font-weight-bold" width="10%"> {!! date_format($date,'Y-m-d') !!}</td>
							<td></td>
							<td></td>
							<td></td>
							<td></td>
							<td></td>
							<td></td>
							<td></td>
						</tr>
					@endif
					<tr>
						<td></td>
						<td>{!! html_escape($row->compra_compra) !!}</td>
						<td>{!! html_escape($row->compra_fecha) !!}</td>
						<td>{!! pesos($row->compra_valor) !!}</td>
						<td>{!! html_escape($row->retiro_retiro) !!}</td>
						<td>{!! pesos($row->retiro_valor_sobre) !!}</td>
						<td>{!! pesos($row->retiro_valor_total) !!}</td>
						@if ($row->retiro_estado=='t')
							<td class="font-weight-bold text-success"> Activa </td>
							@php $sumaCompra      += $row->compra_valor; @endphp
							@php $sumaUtilidad    += $row->retiro_valor_sobre; @endphp
							@php $sumaVentas      += $row->retiro_valor_total; @endphp
							@php $sumaCompraDia   += $row->compra_valor; @endphp
							@php $sumaUtilidadDia += $row->retiro_valor_sobre; @endphp
							@php $sumaVentasDia   += $row->retiro_valor_total; @endphp
						@else
							<td class="font-weight-bold text-danger"> Anulada </td>
						@endif
					</tr>
					@php $counterDia++; @endphp
					@php $counter++; @endphp
					@php $dateAft = $dateNow; @endphp
				@endforeach
				<tr class="dl-fila-total">
					<td> <b>Registros:</b> {!! html_escape($counterDia) !!}</td>
					<td></td>
					<td class="font-weight-bold text-center"> Total: </td>
					<td class="font-weight-bold"> {!! pesos($sumaCompraDia) !!} </td>
					<td></td>
					<td class="font-weight-bold"> {!! pesos($sumaUtilidadDia) !!} </td>
					<td class="font-weight-bold"> {!! pesos($sumaVentasDia) !!} </td>
					<td></td>
				</tr>
				<tr>
					<td> <b>Total:</b> {!! html_escape($counter) !!}</td>
					<td></td>
					<td class="font-weight-bold text-center"> Total: </td>
					<td class="font-weight-bold"> {!! pesos($sumaCompra) !!} </td>
					<td></td>
					<td class="font-weight-bold"> {!! pesos($sumaUtilidad) !!} </td>
					<td class="font-weight-bold"> {!! pesos($sumaVentas) !!} </td>
					<td></td>
				</tr>
			@endif
		</tbody>
	</table>