{{-- informes/caja/V_CajaOperacionesRenovaciones de CodeIgniter (referencia) --}}
	<table class="table table-sm table-bordered table-hover" id="tblCaja" width="100%">
		<caption>{!! html_escape($tittle) !!}</caption>
		<thead>
			<tr class="text-center">
				<th> Fecha Renovación </th>
				<th> Nº Compra </th>
				<th> Fecha Compra </th>
				<th> Vencimiento Compra </th>
				<th> Nº Renovación </th>
				<th> Meses </th>
				<th> Valor </th>
				<th> Estado </th>
			</tr>
		</thead>
		<tbody>
			@if (isset($datosCaja))
				@php $counter             = 0; @endphp
				@php $counterDia          = 0; @endphp
				@php $sumaMeses           = 0; @endphp
				@php $sumaRenovaciones    = 0; @endphp
				@php $sumaMesesDia        = 0; @endphp
				@php $sumaRenovacionesDia = 0; @endphp
				@php $dateAft             = ''; @endphp
				@foreach ($datosCaja as $row)
					@php $dateNow = $row->prorroga_fecha; @endphp
					@if ($dateNow!=$dateAft && $counterDia>0)
						<tr class="dl-fila-total">
							<td> <b>Registros día:</b> {!! html_escape($counterDia) !!}</td>
							<td></td>
							<td></td>
							<td></td>
							<td class="font-weight-bold"> Total día: </td>
							<td class="text-right"> {!! pesos($sumaMesesDia) !!} </td>
							<td class="text-right"> {!! pesos($sumaRenovacionesDia) !!} </td>
							<td></td>
							@php $sumaMesesDia        = 0; @endphp
							@php $sumaRenovacionesDia = 0; @endphp
							@php $counterDia          = 0; @endphp
						</tr>
					@endif
					@if ($dateNow!=$dateAft)
						<tr>
							<td class="font-weight-bold" width="10%"> {!! html_escape($row->prorroga_fecha) !!}</td>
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
						<td>{!! html_escape($row->compra_vencimiento) !!}</td>
						<td>{!! html_escape($row->prorroga_numero) !!}</td>
						<td>{!! html_escape($row->prorroga_meses) !!}</td>
						<td class="text-right">{!! pesos($row->prorroga_valor) !!}</td>
						@if ($row->prorroga_activa=='t')
							<td class="font-weight-bold text-success"> Activa </td>
							@php $sumaMeses           += $row->prorroga_meses; @endphp
							@php $sumaRenovaciones    += $row->prorroga_valor; @endphp
							@php $sumaMesesDia        += $row->prorroga_meses; @endphp
							@php $sumaRenovacionesDia += $row->prorroga_valor; @endphp
						@else
							<td class="font-weight-bold text-danger"> Anulada </td>
						@endif
					</tr>
					@php $counterDia++; @endphp
					@php $counter++; @endphp
					@php $dateAft = $dateNow; @endphp
				@endforeach
				<tr class="dl-fila-total">
					<td> <b>Registros día:</b> {!! html_escape($counterDia) !!}</td>
					<td></td>
					<td></td>
					<td></td>
					<td class="font-weight-bold"> Total día: </td>
					<td class="text-right"> {!! pesos($sumaMesesDia) !!} </td>
					<td class="text-right"> {!! pesos($sumaRenovacionesDia) !!} </td>
					<td></td>
				</tr>
				<tr>
					<td> <b>Total Registros:</b> {!! html_escape($counter) !!}</td>
					<td></td>
					<td></td>
					<td></td>
					<td class="font-weight-bold"> Total: </td>
					<td class="text-right"> {!! pesos($sumaMeses) !!} </td>
					<td class="text-right"> {!! pesos($sumaRenovaciones) !!} </td>
					<td></td>
				</tr>
			@endif
		</tbody>
	</table>