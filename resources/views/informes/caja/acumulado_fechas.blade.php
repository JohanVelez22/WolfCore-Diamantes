{{-- informes/caja/V_CajaDiarioAcumuladoFechas de CodeIgniter (referencia) --}}
	<table class="table table-sm table-bordered table-hover" id="tblCaja" width="100%">
		<caption>{!! html_escape($tittle) !!}</caption>
		<thead>
			<tr class="text-center">
				<th> Fecha </th>
				<th> Operación </th>
				<th> Valor </th>
				<th> Utilidad </th>
				<th> Ingreso </th>
				<th> Egreso </th>
			</tr>
		</thead>
		<tbody>
			@php $suma_ingreso = 0; @endphp
			@php $suma_egreso  = 0; @endphp
			@php $caja_clase   = ''; @endphp
			@php $dateAft      = ''; @endphp
			@if (isset($datosCaja) && count($datosCaja)>0)
				@foreach ($datosCaja as $rowO)
					@php $caja_operacion = $rowO->caja_operacion; @endphp
					@php $inicial    = 0; @endphp
					@php $sobrecosto = 0; @endphp
					@php $ingresos   = 0; @endphp
					@php $egresos    = 0; @endphp
					@foreach ($datosCaja as $row)
						@if ($row->caja_operacion==$caja_operacion && $row->caja_fecha==$rowO->caja_fecha)
							@php $caja_tipo  = $row->caja_tipo; @endphp
							@php $inicial += $row->inicial; @endphp
							@if ($sesion->get('mayor')==0 && $row->caja_tipo=='RETROVENTA VENCIDOS')
								@php $sobrecosto += 0; @endphp
							@else
								@php $sobrecosto += $row->sobrecosto; @endphp
							@endif
							@if ($sesion->get('mayor')==0 && $row->caja_tipo=='RETROVENTA VENCIDOS')
								@php $ingresos += $row->inicial; @endphp
							@else
								@php $ingresos += $row->ingresos; @endphp
							@endif
							@php $egresos += $row->egresos; @endphp
						@endif
					@endforeach
					{{-- WCD-FIX-050: cada grupo sale una vez por día; con dos conceptos del mismo grupo se repetía y el total se sumaba doble --}}
					@if ($caja_clase !== $rowO->caja_fecha.'|'.$caja_operacion)
						@php $dateNow = $rowO->caja_fecha; @endphp
						@if ($dateNow!=$dateAft)
							<tr>
								<td class="font-weight-bold"> {!! html_escape($rowO->caja_fecha) !!}</td>
								<td></td>
								<td></td>
								<td></td>
								<td></td>
								<td></td>
							</tr>
						@endif
						<tr>
						<td></td>
							<td class="font-weight-bold">
								{!! html_escape($caja_tipo) !!}
							</td>
							<td>
								@if ($inicial!='')
									{!! pesos($inicial) !!}
								@endif
							</td>
							<td>
								@if ($sobrecosto!='')
									{!! pesos($sobrecosto) !!}
								@endif
							</td>
							<td>
								@if ($ingresos!='')
									{!! pesos($ingresos) !!}
								@endif
							</td>
							<td>
								@if ($egresos!='')
									{!! pesos($egresos) !!}
								@endif
							</td>
							@php $dateAft      = $dateNow; @endphp
							@php $caja_clase   = $rowO->caja_fecha.'|'.$caja_operacion; @endphp
							@php $suma_ingreso += $ingresos; @endphp
							@php $suma_egreso  += $egresos; @endphp
						</tr>
					@endif
				@endforeach
			@endif
			<tr class="font-weight-bold">
				@if ($informeTipo==5)
					<td> Saldo Final: </td>
					<td class="text-right"> $ {!! pesos($datosReporte['saldoFinal']) !!} </td>
					<td></td>
				@else
					<td></td>
					<td></td>
					<td></td>
				@endif
				<td class="text-right">
					@if ($suma_ingreso!='' || $suma_egreso!='')
						Total: 
					@endif
				</td>
				<td class="text-right">
					@if ($suma_ingreso!='')
						$ {!! pesos($suma_ingreso) !!}
					@endif
				</td>
				<td class="text-right">
					@if ($suma_egreso!='')
						$ {!! pesos($suma_egreso) !!}
					@endif
				</td>
			</tr>
		</tbody>
	</table>