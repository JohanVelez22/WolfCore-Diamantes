{{-- Tabla de prórrogas sin entregar. $filas = CuentasSedesService::pendientes(). --}}
<div class="table-responsive">
	<table class="table table-hover mb-0">
		<caption class="sr-only">Prórrogas sin entregar</caption>
		<thead><tr><th scope="col">Contrato de</th><th scope="col">Se pagó en</th><th scope="col">Contrato</th><th scope="col">Cliente</th><th scope="col">Meses</th><th scope="col">Pagó</th><th scope="col">Lo recibió</th><th scope="col" class="ds-num">Valor</th></tr></thead>
		<tbody>
			@foreach ($filas as $f)
			<tr><td>{{ $f->dueno }}</td><td>{{ $f->recibe }}</td><td>{{ $f->contrato }}</td><td>{{ $f->cliente }}</td><td>{{ $f->meses }}</td><td>{{ $dia($f->fecha_pago) }} {{ $f->hora_pago }}</td><td>{{ $f->usuario_pago }}</td><td class="ds-num">${{ pesos((float) $f->valor) }}</td></tr>
			@endforeach
		</tbody>
	</table>
</div>
