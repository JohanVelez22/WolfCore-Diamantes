{{-- informes/caja/V_CajaOperacionesMovimientos de CodeIgniter (referencia) --}}
	<table class="table table-sm table-bordered table-hover" id="tblCaja" width="100%">
		<caption>{!! html_escape($tittle) !!}</caption>
		<thead>
			<tr class="text-center">
				<th> Fecha </th>
				<th>Número</th>
				<th> Tipo </th>
				<th> Descripción </th>
				<th> Valor </th>
				<th>Cédula</th>
				<th> Nombre </th>
				<th> Estado </th>
			</tr>
		</thead>
		<tbody>
			@if (isset($datosCaja))
				@php $counter     = 0; @endphp
				@php $counterDia  = 0; @endphp
				@php $sumaMoviDia = 0; @endphp
				@php $sumaMovi    = 0; @endphp
				@php $dateAft     = ''; @endphp
				@foreach ($datosCaja as $row)
					@php $dateNow = $row->movimiento_fecha; @endphp
					@if ($dateNow!=$dateAft && $counterDia>0)
						<tr class="dl-fila-total">
							<td> <b>Movimientos:</b> {!! html_escape($counterDia) !!}</td>
							<td></td>
							<td></td>
							<td class="font-weight-bold"> Total Día: </td>
							<td class="text-right"> {!! pesos($sumaMoviDia) !!} </td>
							<td></td>
							<td></td>
							<td></td>
							@php $sumaMoviDia = 0; @endphp
							@php $counterDia  = 0; @endphp
						</tr>
					@endif
					@if ($dateNow!=$dateAft)
						<tr>
							@php $date = date_create($row->movimiento_fecha); @endphp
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
						<td>{!! pesos($row->movimiento_numero) !!}</td>
						<td>{!! html_escape($row->movimiento_tipo_nombre) !!}</td>
						<td>{!! html_escape($row->movimiento_descripcion) !!}</td>
						<td class="text-right">{!! pesos($row->movimiento_valor) !!}</td>
						<td>{!! html_escape($row->persona_cedula) !!}</td>
						<td>{!! html_escape($row->persona_nombre) !!} {!! html_escape($row->persona_apellido) !!}</td>
						@if ($row->movimiento_activo=='t')
							<td class="font-weight-bold text-success"> Activo </td>
							@php $sumaMovi    += $row->movimiento_valor; @endphp
							@php $sumaMoviDia += $row->movimiento_valor; @endphp
						@else
							<td class="font-weight-bold text-danger"> Anulada </td>
						@endif
					</tr>
					@php $counterDia++; @endphp
					@php $counter++; @endphp
					@php $dateAft = $dateNow; @endphp
				@endforeach
				<tr class="dl-fila-total">
					<td> <b>Movimientos:</b> {!! html_escape($counterDia) !!}</td>
					<td></td>
					<td></td>
					<td class="font-weight-bold"> Total Día: </td>
					<td class="text-right"> {!! pesos($sumaMoviDia) !!} </td>
					<td></td>
					<td></td>
					<td></td>
				</tr>
				<tr>
					<td> <b>Movimientos:</b> {!! html_escape($counter) !!}</td>
					<td></td>
					<td></td>
					<td class="font-weight-bold"> Total: </td>
					<td class="text-right"> {!! pesos($sumaMovi) !!} </td>
					<td></td>
					<td></td>
					<td></td>
				</tr>
			@endif
		</tbody>
	</table>