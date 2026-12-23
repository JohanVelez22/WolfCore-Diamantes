{{-- WCD-FIN-009 · Cierre de Caja: de quién es el efectivo. $entreSedes = CuentasSedesService::enCierre(); null = nada con otras sucursales. --}}
@if ($entreSedes)
@php $enCaja = $entreSedes['total_ajeno'] - $entreSedes['banco']; @endphp
<section class="dl-seccion" aria-labelledby="ccSucursales" id="ccEntreSedes">
	<h2 class="dl-seccion-titulo" id="ccSucursales"><i class="fa fa-people-arrows" aria-hidden="true"></i> ¿De quién es el dinero de esta caja?</h2>
	<div class="card mb-3">
		<div class="card-body">
			<table class="table mb-2" style="font-size:1.125rem">
				<tbody>
					<tr><th scope="row">Dinero propio de esta sucursal</th><td class="text-right">${{ pesos($entreSedes['propio']) }}</td></tr>
					@foreach ($entreSedes['ajeno'] as $f)
					<tr><th scope="row">Dinero de {{ $f->sede }} <small>({{ (int) $f->cantidad }} prórroga(s), pendiente de entregar)</small></th><td class="text-right">${{ pesos((float) $f->total - (float) $f->banco) }}</td></tr>
					@endforeach
					<tr class="table-active"><th scope="row">Total que debe haber en efectivo</th><td class="text-right"><strong>${{ pesos($entreSedes['propio'] + $enCaja) }}</strong></td></tr>
				</tbody>
			</table>
			@if ($entreSedes['banco'] > 0)<p>Además, ${{ pesos($entreSedes['banco']) }} de otras sucursales entraron hoy por banco: también se deben entregar.</p>@endif
			@if ($enCaja > 0)<p>Al contar la caja incluya todo. Los ${{ pesos($enCaja) }} de otras sucursales no son ganancia de esta y siguen apareciendo mañana si no se entregan.</p>@endif
			@if ($entreSedes['por_recibir'] + $entreSedes['llega'] + $entreSedes['sale'] + $entreSedes['faltante'] > 0)
			<p class="mb-1"><strong>No está en esta caja:</strong></p>
			<ul class="mb-0">
				@if ($entreSedes['por_recibir'] > 0)<li>Pendiente de recibir, lo tiene otra sucursal: <strong>${{ pesos($entreSedes['por_recibir']) }}</strong></li>@endif
				@if ($entreSedes['llega'] > 0)<li>En tránsito hacia esta sucursal: <strong>${{ pesos($entreSedes['llega']) }}</strong></li>@endif
				@if ($entreSedes['sale'] > 0)<li>En tránsito hacia otra sucursal: <strong>${{ pesos($entreSedes['sale']) }}</strong></li>@endif
				@if ($entreSedes['faltante'] > 0)<li>Diferencias de traslados por revisar: <strong>${{ pesos($entreSedes['faltante']) }}</strong></li>@endif
			</ul>
			@endif
		</div>
	</div>
</section>
@endif
