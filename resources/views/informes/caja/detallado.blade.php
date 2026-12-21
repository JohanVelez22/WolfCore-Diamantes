{{-- informes/caja/V_CajaDiarioDetallado de CodeIgniter (referencia) --}}
	<table class="table table-sm table-bordered table-hover" id="tblCaja" width="100%">
		<caption>{!! html_escape($tittle) !!}</caption>
		<thead>
			<tr class="text-center">
				<th> Mto </th>
				<th>Número</th>
				<th> Operación </th>
				<th> Descripción </th>
				<th> Valor Inicial </th>
				<th> Utilidad </th>
				<th> Ingreso </th>
				<th> Medio </th>
				<th> Por banco </th>
				<th> Egreso </th>
				<th> Activo </th>
				<th> Usuario </th>
			</tr>
		</thead>
		<tbody>
			@php $counter       = 0; @endphp
			@php $suma_inicial  = 0; @endphp
			@php $suma_utilidad = 0; @endphp
			@php $suma_ingreso  = 0; @endphp
			@php $suma_banco    = 0; @endphp
			@php $suma_egreso   = 0; @endphp
			@if (isset($datosCaja) && count($datosCaja)>0)
				@foreach ($datosCaja as $row)
					<tr>
						<td>{!! html_escape($row->cod_numero) !!}</td>
						<td>{!! html_escape($row->cod_compra) !!}</td>
						<td>{!! html_escape($row->caja_tipo) !!}</td>
						<td>{!! html_escape($row->caja_descripcion) !!}</td>
						<td class="text-right">{!! pesos($row->caja_vinicial) !!}</td>
						<td class="text-right">{!! pesos($row->caja_vsobre) !!}</td>
						<td class="text-right">{!! pesos($row->caja_ingreso) !!}</td>
						<td class="text-center">@if ($row->caja_ingreso > 0)<span class="badge badge-{!! $row->caja_medio === 'EFECTIVO' ? 'success' : ($row->caja_medio === 'BANCO' ? 'info' : 'warning') !!}">{!! html_escape(ucfirst(strtolower($row->caja_medio))) !!}</span>@endif</td>
						<td class="text-right">{!! $row->caja_valor_banco > 0 ? pesos($row->caja_valor_banco) : '';/* seguro: pesos() o vacío */ !!}</td>
						@if ($row->caja_egreso>0)
							<td class="text-right">{!! pesos($row->caja_egreso) !!}</td>
						@else
							<td> </td>
						@endif
						@if ($row->caja_activa=='t')
							<td> </td>
						@else
							<td> N </td>
						@endif
						<td class="text-center">{!! html_escape($row->usuario_usuario) !!}</td>
					</tr>
					@php $counter++; @endphp
					@if ($row->caja_activa=='t')
						@php $suma_inicial  += $row->caja_vinicial; @endphp
						@php $suma_utilidad += $row->caja_vsobre; @endphp
						@php $suma_ingreso  += $row->caja_ingreso; @endphp
						@php $suma_banco    += $row->caja_valor_banco; @endphp
						@php $suma_egreso   += $row->caja_egreso; @endphp
					@endif
				@endforeach
			@endif
			<tr class="footer font-weight-bold">
				@if ($informeTipo==5)
					<td> Saldo Final: </td>
					<td> {!! pesos($datosReporte['saldoFinal']) !!} </td>
				@else
					<td></td>
					<td></td>
				@endif
				<td></td>
				<td class="text-right">
					@if ($suma_ingreso>0 || $suma_egreso>0)
						Total: 
					@endif
				</td>
				<td class="text-right">
					@if ($suma_inicial>0)
						$ {!! pesos($suma_inicial) !!}
					@endif
				</td>
				<td class="text-right">
					@if ($suma_utilidad>0)
						$ {!! pesos($suma_utilidad) !!}
					@endif
				</td>
				<td class="text-right">
					@if ($suma_ingreso>0)
						$ {!! pesos($suma_ingreso) !!}
					@endif
				</td>
				<td class="text-right">@if ($suma_banco > 0)Banco:@endif</td>
				<td class="text-right">@if ($suma_banco > 0)$ {!! pesos($suma_banco) !!}<br><small>Efectivo: $ {!! pesos($suma_ingreso - $suma_banco) !!}</small>@endif</td>
				<td class="text-right">
					@if ($suma_egreso>0)
						$ {!! pesos($suma_egreso) !!}
					@endif
				</td>
				<td></td>
				<td></td>
			</tr>
			<tr class="footer">
				<td> <b>Registros:</b> {!! html_escape($counter) !!}</td>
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
		</tbody>
	</table>