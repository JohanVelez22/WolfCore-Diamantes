{{-- informes/inventario/ (vista parcial de CodeIgniter, referencia) --}}
	<table class="table table-sm table-bordered table-hover" id="tblInventarios" width="100%">
		<caption>{!! html_escape($subtittle) !!}</caption>
		<thead>
			<tr class="text-center">
				<th> Nº Compra </th>
				<th> Fecha Compra </th>
				<th> Grupo </th>
				<th> Valor </th>
				<th> Peso (Gr) </th>
				@if ($tipoCompras==1 || $tipoCompras==3 || $tipoCompras==4)
					<th> Porcentaje </th>
				@endif
				@if ($tipoCompras==1 || $tipoCompras==3 || $tipoCompras==4)
					<th> Pagados </th>
					<th> Debe </th>
					<th> Retiro </th>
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
				@foreach ($datosInventario as $row)
					<tr>
						<td>{!! html_escape($row->compra_compra) !!}</td>
						<td>{!! html_escape($row->compra_fechaco) !!}</td>
						<td>{!! html_escape($row->subgrupo_nombre) !!}</td>
						<td class="text-right">{!! pesos($row->deco_valor) !!}</td>
						@if ($row->deco_peso>0)
							<td class="font-weight-bold text-right">{!! html_escape($row->deco_peso) !!}</td>
							@php $sumaPeso += $row->deco_peso; @endphp
						@else
							<td> </td>
						@endif
						@if ($tipoCompras==1 || $tipoCompras==3 || $tipoCompras==4)
							<td class="font-weight-bold text-center">
								@php $compra_porcentaje = $row->compra_sobre*100; @endphp
								@if ($compra_porcentaje<10)	
									{!! html_escape($compra_porcentaje) !!}
								@endif
							</td>
						@endif
						@if ($tipoCompras==1 || $tipoCompras==3 || $tipoCompras==4)
							<td class="text-right">{!! pesos($row->compra_pagado) !!}</td>
							<td class="text-right">{!! pesos($row->compra_valcobrar) !!}</td>
							@php $compra_valretiro = $row->deco_valor+$row->compra_valcobrar; @endphp
							<td class="text-right">{!! pesos($compra_valretiro) !!}</td>
							@php $sumaRetiro += $compra_valretiro; @endphp
						@endif
						@php $sumaValor  += $row->deco_valor; @endphp
						{{-- Compra directa no trae estas columnas: el original da un aviso de PHP por fila (oculto en producción) y suma 0 (H-06) --}}
						@php $sumaPro    += $row->compra_pagado ?? null; @endphp
						@php $sumaCobrar += $row->compra_valcobrar ?? null; @endphp
						@php $counterArt++; @endphp
					</tr>
				@endforeach
				<tr>
					<td class="font-weight-bold"> Artículos:</td>
					<td> {!! html_escape($counterArt) !!} </td>
					<td class="font-weight-bold"> Totales:</td>
					<td class="font-weight-bold text-right">{!! pesos($sumaValor) !!}</td>
					<td class="font-weight-bold text-right">
						@if ($sumaPeso>0)
							{!! \App\Support\Interfaz::nueva() ? number_format((float) $sumaPeso, 2, '.', '') : pesos($sumaPeso) !!}
						@endif
					</td>
					@if ($tipoCompras==1 || $tipoCompras==3 || $tipoCompras==4)
						<td></td>
					@endif
					@if ($tipoCompras==1 || $tipoCompras==3 || $tipoCompras==4)
						<td class="font-weight-bold text-right">{!! pesos($sumaPro) !!}</td>
						<td class="font-weight-bold text-right">{!! pesos($sumaCobrar) !!}</td>
						<td class="font-weight-bold text-right">{!! pesos($sumaRetiro) !!}</td>
					@endif
				</tr>
			@endif
		</tbody>
	</table>