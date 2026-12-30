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
				<th> Grupo </th>
				<th> Descripción </th>
				<th> Valor Venta </th>
				<th> Valor Compra </th>
				<th> Peso (Gr) </th>
				@if ($tipoCompras==1 || $tipoCompras==3 || $tipoCompras==4)
					<th> Meses Pag. / V.Pag. </th>
					<th> Meses Debe / V.Debe </th>
					<th> Retiro </th>
					<th> % </th>
				@endif
			</tr>
		</thead>
		<tbody>
			@if (isset($datosInventario))
				@php $sumaValor  = 0; @endphp
				@php $sumaPro    = 0; @endphp
				@php $sumaCobrar = 0; @endphp
				@php $sumaRetiro = 0; @endphp
				@php $sumaPeso   = 0; @endphp
				@php $counterArt = 0; @endphp
				@php $sumaPagoTotal = 0; @endphp
				@php $sumaDebeTotal = 0; @endphp
				@foreach ($datosInventario as $row)
					<tr>
						@if (isset($global) && $global == true)
							<td>{!! html_escape(isset($row->negocio_globus)? $row->negocio_globus : '') !!}</td>
						@endif
						<td>{!! html_escape($row->compra_compra) !!}</td>
						<td>{!! html_escape($row->compra_fechaco) !!}</td>
						<td>{!! html_escape($row->subgrupo_nombre) !!}</td>
						<td>{!! html_escape($row->deco_descrip) !!}</td>
						<td class="text-right">{!! pesos($row->deco_valminven) !!}</td>
						<td class="text-right">{!! pesos($row->deco_valor) !!}</td>
						@if ($row->deco_peso>0)
							<td class="font-weight-bold text-right">{!! html_escape($row->deco_peso) !!}</td>
							@php $sumaPeso += $row->deco_peso; @endphp
						@else
							<td> </td>
						@endif
						@if ($tipoCompras==1 || $tipoCompras==3 || $tipoCompras==4)
							<td class="text-right">
								{!! pesos($row->compra_pagado) !!}/ 
								{!! pesos(($row->deco_valor*$row->compra_sobre)*$row->compra_pagado) !!}
							</td>
							<td class="text-right">
								{!! pesos($row->compra_valcobrar<0?0:$row->compra_valcobrar) !!} /
								{!! pesos(($row->deco_valor*$row->compra_sobre)*($row->compra_valcobrar<0?0:$row->compra_valcobrar)) !!}
							</td>
							@php $compra_valretiro = ($row->compra_valcobrar*($row->compra_valactual*$row->compra_sobre)); @endphp
							<td class="text-right">{!! pesos((($compra_valretiro>0?$compra_valretiro:0)+$row->deco_valor)) !!}</td>
							@php $sumaPro    += $row->compra_pagado; @endphp
							@php $sumaCobrar += $row->compra_valcobrar; @endphp
							@php $sumaRetiro += ($compra_valretiro<0?0:$compra_valretiro)+$row->deco_valor; @endphp
							@php $sumaPagoTotal += (($row->deco_valor*$row->compra_sobre)*$row->compra_pagado); @endphp
							@php $sumaDebeTotal += (($row->deco_valor*$row->compra_sobre)*($row->compra_valcobrar<0?0:$row->compra_valcobrar)); @endphp
							<td class="font-weight-bold text-center">
								@php $compra_porcentaje = $row->compra_sobre*100; @endphp
								@if ($compra_porcentaje<10)	
									{!! html_escape($compra_porcentaje) !!}
								@endif
							</td>
						@endif
						@php $sumaValor += $row->deco_valor; @endphp
						@php $counterArt++; @endphp
					</tr>
				@endforeach
				<tr>
					@if (isset($global) && $global == true)
						<td></td>
					@endif
					<td class="font-weight-bold"> Artículos:</td>
					<td> {!! html_escape($counterArt) !!} </td>
					<td></td>
					<td></td>
					@if ($tipoCompras==1 || $tipoCompras==3 || $tipoCompras==4)
						<td class="font-weight-bold"> Subtotal:</td>
					@else
						<td class="font-weight-bold"> Total:</td>
					@endif
					<td class="font-weight-bold text-right">{!! pesos($sumaValor) !!}</td>
					<td class="font-weight-bold text-right">
						@if ($sumaPeso>0)
							{!! \App\Support\Interfaz::nueva() ? number_format((float) $sumaPeso, 2, '.', '') : pesos($sumaPeso) !!}
						@endif
					</td>
					@if ($tipoCompras==1 || $tipoCompras==3 || $tipoCompras==4)
						<td class="font-weight-bold text-right">
							{!! pesos($sumaPro) !!}
							<br>
							{!! pesos($sumaPagoTotal) !!}
						</td>
						<td class="font-weight-bold text-right">
							{!! pesos($sumaCobrar) !!}
							<br>
							{!! pesos($sumaDebeTotal) !!}
						</td>
						<td class="font-weight-bold text-right">{!! pesos($sumaRetiro) !!}</td>
						<td></td>
					@endif
				</tr>
				@if ($tipoCompras==1 || $tipoCompras==3 || $tipoCompras==4)
					<tr>
						@if (isset($global) && $global == true)
							<td></td>
						@endif
						<td class="font-weight-bold"> Total:</td>
						<td></td>
						<td></td>
						<td></td>
						<td></td>
						<td></td>
						<td></td>
						<td></td>
						<td></td>
						<td></td>
						<td class="font-weight-bold text-right">{!! pesos($sumaValor + $sumaRetiro) !!}</td>
					</tr>
				@endif
			@endif
		</tbody>
	</table>