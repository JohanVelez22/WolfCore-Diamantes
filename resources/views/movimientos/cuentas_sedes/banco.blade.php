{{-- WCD-FIN-011 · Prórrogas de otra sede pagadas por banco. $pagos = CuentasSedesService::porBanco(). --}}
@if ($pagos === [])
<p class="ds-vacio">No hubo prórrogas de otra sucursal pagadas por banco en esas fechas.</p>
@else
<div class="table-responsive">
	<table class="table table-hover ds-tabla">
		<caption class="sr-only">Prórrogas de otra sucursal pagadas por banco</caption>
		<thead><tr><th scope="col">Se pagó en</th><th scope="col">Contrato de</th><th scope="col">Contrato</th><th scope="col">Cliente</th><th scope="col">Pagó</th><th scope="col">Lo atendió</th><th scope="col" class="ds-num">Por banco</th><th scope="col" class="ds-num">En efectivo</th></tr></thead>
		<tbody>
			@foreach ($pagos as $f)
			<tr><td data-t="Se pagó en">{{ $f->recibe }}</td><td data-t="Contrato de">{{ $f->dueno }}</td><td data-t="Contrato">{{ $f->contrato }}</td><td data-t="Cliente">{{ $f->cliente }}</td><td data-t="Pagó">{{ $dia($f->fecha_pago) }} {{ $f->hora_pago }}</td><td data-t="Lo atendió">{{ $f->usuario_pago }}</td><td data-t="Por banco" class="ds-num">${{ pesos((float) $f->banco) }}</td><td data-t="En efectivo" class="ds-num">${{ pesos((float) $f->efectivo) }}</td></tr>
			@endforeach
		</tbody>
		<tfoot><tr class="table-active"><th scope="row" colspan="6">Total</th><td data-t="Por banco" class="ds-num"><strong>${{ pesos(array_sum(array_map(fn ($f) => (float) $f->banco, $pagos))) }}</strong></td><td data-t="En efectivo" class="ds-num"><strong>${{ pesos(array_sum(array_map(fn ($f) => (float) $f->efectivo, $pagos))) }}</strong></td></tr></tfoot>
	</table>
</div>
@endif
