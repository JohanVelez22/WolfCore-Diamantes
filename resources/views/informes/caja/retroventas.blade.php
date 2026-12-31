{{-- informes/caja/V_CajaOperacionesRetroventas de CodeIgniter (referencia) --}}
	<table class="table table-sm table-bordered table-hover" id="tblCaja" width="100%">
		<caption>{!! html_escape($tittle) !!}</caption>
		<thead>
			<tr class="text-center">
				<th> Fecha </th>
				<th> Nº Compra </th>
				<th> Fecha Compra </th>
				<th> Nº Retiro </th>
				<th> Meses </th>
				<th> Sobrecosto </th>
				<th> Total </th>
				<th> Tipo </th>
				<th> Estado </th>
			</tr>
		</thead>
		<tbody>
			@if (isset($datosCaja))
				@php $counter         = 0; @endphp
				@php $counterDia      = 0; @endphp
				@php $counterMigrados = 0; @endphp
				@php $sumaSobreDia    = 0; @endphp
				@php $sumaRetirosDia  = 0; @endphp
				@php $sumaMigrados    = 0; @endphp
				@php $sumaSobre       = 0; @endphp
				@php $sumaRetiros     = 0; @endphp
				@php $dateAft         = ''; @endphp
				@foreach ($datosCaja as $row)
					@php $dateNow = $row->retiro_fecha; @endphp
					@if ($dateNow!=$dateAft && $counterDia>0)
						<tr class="dl-fila-total">
							<td> <b>Registros:</b> {!! html_escape($counterDia) !!}</td>
							<td></td>
							<td></td>
							<td></td>
							<td class="font-weight-bold"> Total: </td>
							<td class="text-right"> {!! pesos($sumaSobreDia) !!} </td>
							<td class="text-right"> {!! pesos($sumaRetirosDia) !!} </td>
							<td></td>
							<td></td>
							@php $sumaSobreDia   = 0; @endphp
							@php $sumaRetirosDia = 0; @endphp
							@php $counterDia     = 0; @endphp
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
							<td></td>
						</tr>
					@endif
					<tr>
						<td></td>
						<td>{!! html_escape($row->compra_compra) !!}</td>
						<td>{!! html_escape($row->compra_fecha) !!}</td>
						<td>{!! html_escape($row->retiro_retiro) !!}</td>
						<td>{!! html_escape($row->retiro_meses_vencido) !!}</td>
						<td class="text-right">{!! pesos($row->retiro_valor_sobre) !!}</td>
						<td class="text-right">{!! pesos($row->retiro_valor_total) !!}</td>
						@if ($row->retiro_tipo=='C')
							<td class="font-weight-bold text-primary"> Cliente </td>
						@elseif ($row->retiro_tipo=='R')
							<td class="font-weight-bold text-primary"> Remate </td>
						@elseif ($row->retiro_tipo=='D')
							<td class="font-weight-bold text-info"> Dual </td>
						@elseif ($row->retiro_tipo=='M')
							<td class="font-weight-bold text-warning"> Migrado </td>
							@php $counterMigrados++; @endphp
							@php $sumaMigrados += $row->retiro_valor_total; @endphp
						@else
							{{-- WCD-FIX-058: los retiros por baja (B) dejaban la fila sin esta celda --}}
							<td class="font-weight-bold text-secondary"> {{ $row->retiro_tipo === 'B' ? 'Baja' : 'Otro' }} </td>
						@endif
						@if ($row->retiro_estado=='t')
							<td class="font-weight-bold text-success"> Activo </td>
							@php $sumaSobre      += $row->retiro_valor_sobre; @endphp
							@php $sumaRetiros    += $row->retiro_valor_total; @endphp
							@php $sumaSobreDia   += $row->retiro_valor_sobre; @endphp
							@php $sumaRetirosDia += $row->retiro_valor_total; @endphp
						@else
							<td class="font-weight-bold text-danger"> Anulado </td>
						@endif
					</tr>
					@php $counterDia++; @endphp
					@php $counter++; @endphp
					@php $dateAft = $dateNow; @endphp
				@endforeach
				<tr class="dl-fila-total">
					<td> <b>Registros:</b> {!! pesos($counterDia) !!}</td>
					<td></td>
					<td></td>
					<td></td>
					<td class="font-weight-bold"> Total: </td>
					<td class="text-right"> {!! pesos($sumaSobreDia) !!} </td>
					<td class="text-right"> {!! pesos($sumaRetirosDia) !!} </td>
					<td></td>
					<td></td>
				</tr>
				<tr>
					<td> <b>Total:</b> {!! pesos($counter) !!}</td>
					<td></td>
					<td></td>
					<td></td>
					<td class="font-weight-bold"> Total: </td>
					<td class="text-right"> {!! pesos($sumaSobre) !!} </td>
					<td class="text-right"> {!! pesos($sumaRetiros) !!} </td>
					<td></td>
					<td></td>
				</tr>
				<tr>
					<td> <b>Migrados:</b> {!! pesos($counterMigrados) !!}</td>
					<td></td>
					<td></td>
					<td></td>
					<td class="font-weight-bold" title="Suma de los retiros de tipo Migrado (traídos de Globus)"> Total migrados: </td>
					<td></td>
					<td class="text-right"> {!! pesos($sumaMigrados) !!} </td>
					<td></td>
					<td></td>
				</tr>
			@endif
		</tbody>
	</table>