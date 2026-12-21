{{-- informes/caja/V_DetalladoGramo de CodeIgniter (referencia) --}}
<table class="table table-sm table-bordered table-hover" id="tblCaja" width="100%">
	<caption>{!! html_escape($tittle) !!}</caption>
	<thead>
		<tr class="text-center">
			<th> Mto </th>
			<th> Número </th>
			<th> Venta </th>
			<th> Subgrupo </th>
			<th> Descripción </th>
			<th> Valor Compra </th>
			<th> Utilidad </th>
			<th> Valor venta </th>
			<th> Peso </th>
			<th> Valor x gramo </th>
		</tr>
	</thead>
	<tbody>
		@php $counter = 0; @endphp
		@php $sumValorCompra  = 0; @endphp
		@php $sumUtilidades = 0; @endphp
		@php $sumaValorVenta = 0; @endphp
		@php $sumaPeso  = 0; @endphp
		@php $sumnaValorGramo  = 0; @endphp
		@php $pesoGramo = 0; @endphp
		@if (isset($datosCaja) && count($datosCaja) > 0)
			@foreach ($datosCaja as $row)
				@php $sumValorCompra += $row->caja_vinicial;
					$sumUtilidades += $row->caja_vsobre;
					$sumaValorVenta += $row->caja_ingreso;
					$sumaPeso += $row->peso;
					$counter++; @endphp
				<tr>
					<td>{!! isset($row->cod_compra) ? $row->cod_compra : 'n/a' !!}</td>
					<td>{!! html_escape($row->cod_numero) !!}</td>
					<td>{!! html_escape($row->Venta) !!}</td>
					<td>{!! html_escape($row->subgrupo_nombre) !!}</td>
					<td>{!! html_escape($row->deco_descrip) !!}</td>
					<td>{!! pesos($row->caja_vinicial) !!}</td>
					<td>{!! pesos($row->caja_vsobre) !!}</td>
					<td>{!! pesos($row->caja_ingreso) !!}</td>
					<td>{!! isset($row->peso) ? $row->peso : 'n/a' !!}</td>
					<td class="text-right">@php if(isset($row->peso) && $row->peso > 0 ){ $sumnaValorGramo += $row->caja_ingreso; $pesoGramo = ($row->caja_ingreso / ($row->peso));  echo pesos($pesoGramo); }else{ echo 'n/a';} @endphp</td>
				</tr>
			@endforeach
		@endif
		<tr class="footer">
			<td></td>
			<td></td>
			<td></td>
			<td></td>
			<td><b>Total:</b></td>
			<td><b>{!! pesos($sumValorCompra) !!}</b> </td>
			<td><b>{!! pesos($sumUtilidades) !!}</b></td>
			<td><b>{!! pesos($sumaValorVenta) !!}</b></td>
			<td><b>{!! pesos($sumaPeso, 2).'/g' !!}</b></td>
			<td></td>
		</tr>
		<tr class="footer">
			<td><b>Registros:</b> {!! html_escape($counter) !!}</td>
			<td></td>
			<td></td>
			<td></td>
			<td><b>Promedio de venta x gramo:</b></td>
			<td></td>
			<td></td>
			<td></td>
			<td></td>
			<td><b>{!! $sumaPeso > 0 ? pesos($sumnaValorGramo/$sumaPeso) : '0'; /* seguro: pesos() o literal */ !!}</b></td>
		</tr>
	</tbody>
</table>