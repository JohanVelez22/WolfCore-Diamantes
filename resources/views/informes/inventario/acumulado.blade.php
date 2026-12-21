{{-- informes/inventario/ (vista parcial de CodeIgniter, referencia) --}}
	<table class="table table-sm table-bordered table-hover" id="tblInventarios" width="100%">
		<caption>{!! html_escape($subtittle) !!}</caption>
		<thead>
			<tr class="text-center">
				<th> Grupo </th>
				<th> Descripción </th>
				<th> Artículos </th>
				<th> Valor </th>
				@if ($tipoCompras==1 || $tipoCompras==3 || $tipoCompras==4)
					<th> Por Cobrar </th>
					<th> Total </th>
				@endif
			</tr>
		</thead>
		<tbody>
			@if (isset($datosInventario))
				@php $sumaValor     = 0; @endphp
				@php $sumaCobrar    = 0; @endphp
				@php $sumaValorOro  = 0; @endphp
				@php $sumaCobrarOro = 0; @endphp
				@php $counterOro    = 0; @endphp
				@php $sumArticulos  = 0; @endphp
				@foreach ($datosInventario as $row)
					@if (substr($row->subgrupo_nombre, 1,3)=='ORO')
						@php $sumaValorOro  +=$row->valor; @endphp
						@if ($tipoCompras==1 || $tipoCompras==3 || $tipoCompras==4)
							@php $sumaCobrarOro +=$row->tcobrar; @endphp
						@endif
						@php $counterOro+=$row->articulos; @endphp
					@endif
				@endforeach
				<tr>
					<td class="font-weight-bold"> 1 </td>
					<td>ORO</td>
					<td class="text-right">{!! html_escape($counterOro) !!}</td>
					<td class="text-right">{!! pesos($sumaValorOro) !!}</td>
					@if ($tipoCompras==1 || $tipoCompras==3 || $tipoCompras==4)
						<td class="text-right">{!! pesos($sumaCobrarOro) !!}</td>
						@php $total = $sumaValorOro+$sumaCobrarOro; @endphp
						<td class="text-right">{!! pesos($total) !!}</td>
					@endif
				</tr>
				@foreach ($datosInventario as $row)
					@if (substr($row->subgrupo_nombre, 1,3)!='ORO')
						<tr>
							<td class="font-weight-bold">{!! html_escape($row->subgrupo_id) !!}</td>
							<td>{!! html_escape($row->subgrupo_nombre) !!}</td>
							<td class="text-right">{!! html_escape($row->articulos) !!}</td>
							<td class="text-right">{!! pesos($row->valor) !!}</td>
							@if ($tipoCompras==1 || $tipoCompras==3 || $tipoCompras==4)
								<td class="text-right">{!! pesos($row->tcobrar) !!}</td>
								@php $total = $row->valor+$row->tcobrar; @endphp
								<td class="text-right">{!! pesos($total) !!}</td>
							@endif
						</tr>
					@endif
					@php $sumaValor  +=$row->valor; @endphp
					@if ($tipoCompras==1 || $tipoCompras==3 || $tipoCompras==4)
						@php $sumaCobrar +=$row->tcobrar; @endphp
					@endif
					@php $sumArticulos +=$row->articulos; @endphp
				@endforeach
					<tr>
						<td class="font-weight-bold"> Totales </td>
						<td></td>
						<td class="text-right">{!! pesos($sumArticulos) !!}</td>
						<td class="text-right">{!! pesos($sumaValor) !!}</td>
						@if ($tipoCompras==1 || $tipoCompras==3 || $tipoCompras==4)
							<td class="text-right">{!! pesos($sumaCobrar) !!}</td>
							@php $total = $sumaCobrar+$sumaValor; @endphp
							<td class="text-right">{!! pesos($total) !!}</td>
						@endif
					</tr>
			@endif
		</tbody>
	</table>