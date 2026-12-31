{{-- informes/caja/V_CajaOperacionesRecibidos de CodeIgniter (referencia) --}}
	<table class="table table-borderless table-sm table-hover" id="tblCaja" width="100%">
		<caption>{!! html_escape($tittle) !!}</caption>
		<thead>
			<tr class="text-center">
				<th> Fecha </th>
				<th> Nº Compra </th>
				<th> Porcentaje </th>
				<th> Plazo (Meses) </th>
				<th> Vencimiento </th>
				<th> Valor </th>
				<th>Prórrogas</th>
				<th> Avaluador </th>
				<th> Cédula Cliente </th>
				<th> Nombre Cliente </th>
				<th> Estado </th>
				<th> Activo </th>
			</tr>
		</thead>
		<tbody>
			@if (isset($datosCaja))
				@php $counter        = 0; @endphp
				@php $counterDia     = 0; @endphp
				@php $sumaRecibidosDia = 0; @endphp
				@php $sumaRecibidos    = 0; @endphp
				@php $dateAft        = ''; @endphp
				@foreach ($datosCaja as $row)
					@php $dateNow = $row->compra_fechaco; @endphp
					@if ($dateNow!=$dateAft && $counterDia>0)
						<tr class="dl-fila-total">
							<td> <b>Recibidos:</b> {!! html_escape($counterDia) !!}</td>
							<td></td>
							<td></td>
							<td></td>
							<td class="font-weight-bold text-center"> Total: </td>
							<td class="font-weight-bold"> {!! pesos($sumaRecibidosDia) !!} </td>
							<td></td>
							<td></td>
							<td></td>
							<td></td>
							<td></td>
							<td></td>
							@php $sumaRecibidosDia = 0; @endphp
							@php $counterDia       = 0; @endphp
						</tr>
					@endif
					@if ($dateNow!=$dateAft)
						<tr>
							@php $date = date_create( $row->compra_fechaco); @endphp
							<td class="font-weight-bold" width="10%"> {!! date_format($date,'Y-m-d') !!}</td>
							<td></td>
							<td></td>
							<td></td>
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
						<td>{!! (float) $row->compra_sobre * 100 !!} %</td>
						<td>{!! html_escape($row->compra_plazo) !!}</td>
						<td>{!! html_escape($row->compra_fecvenci) !!}</td>
						<td class="text-right">{!! pesos($row->compra_valactual) !!}</td>
						<td class="text-right">{!! pesos($row->compra_valpro) !!}</td>
						<td>{!! html_escape($row->avaluador_nombre) !!}</td>
						<td>{!! html_escape($row->persona_cedula) !!}</td>
						<td>{!! html_escape($row->persona_nombre) !!} {!! html_escape($row->persona_apellido) !!}</td>
						@if ($row->fk_estado_compra == 1)
							<td class="font-weight-bold text-info"> Vigente </td>
						@elseif ($row->fk_estado_compra == 2)
							<td class="font-weight-bold text-primary"> Retirado </td>
						@elseif ($row->fk_estado_compra == 8)
							<td class="font-weight-bold text-warning"> En Proceso de Remate </td>	
						@else
							{{-- WCD-FIX-058: sin esta celda la fila queda corta y la tabla pierde el buscador, Excel y PDF --}}
							<td class="font-weight-bold text-secondary"> {{ [3 => 'Para Venta', 4 => 'Vendido', 5 => 'Separado', 6 => 'Dado de Baja', 7 => 'Anulada'][(int) $row->fk_estado_compra] ?? 'Otro' }} </td>
						@endif
						@if ($row->compra_estado=='t')
							<td class="font-weight-bold text-success"> Activo </td>
							@php $sumaRecibidos    += $row->compra_valactual; @endphp
							@php $sumaRecibidosDia += $row->compra_valactual; @endphp
						@else
							<td class="font-weight-bold text-danger"> Anulada </td>
						@endif
					</tr>
					@php $counterDia++; @endphp
					@php $counter++; @endphp
					@php $dateAft = $dateNow; @endphp
				@endforeach
				<tr class="dl-fila-total">
					<td> <b>Recibidos:</b> {!! html_escape($counterDia) !!}</td>
					<td></td>
					<td></td>
					<td></td>
					<td class="font-weight-bold"> Total: </td>
					<td class="text-right"> {!! pesos($sumaRecibidosDia) !!} </td>
					<td></td>
					<td></td>
					<td></td>
					<td></td>
					<td></td>
					<td></td>
				</tr>
				<tr>
					<td> <b>Total:</b> {!! html_escape($counter) !!}</td>
					<td></td>
					<td></td>
					<td></td>
					<td class="font-weight-bold"> Total: </td>
					<td class="font-weight-bold"> {!! pesos($sumaRecibidos) !!} </td>
					<td></td>
					<td></td>
					<td></td>
					<td></td>
					<td></td>
					<td></td>
				</tr>
			@endif
		</tbody>
	</table>