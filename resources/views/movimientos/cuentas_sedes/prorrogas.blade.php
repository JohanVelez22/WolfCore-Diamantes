{{-- Tabla de prórrogas sin entregar. $filas = CuentasSedesService::pendientes(). --}}
<div class="table-responsive">
	<table class="table table-hover mb-0 ds-tabla">
		<caption class="sr-only">Prórrogas sin entregar</caption>
		<thead><tr><th scope="col">Contrato de</th><th scope="col">Se pagó en</th><th scope="col">Contrato</th><th scope="col">Cliente</th><th scope="col">Meses</th><th scope="col">Pagó</th><th scope="col">Lo recibió</th><th scope="col" class="ds-num">Valor</th></tr></thead>
		<tbody>
			@foreach ($filas as $f)
			<tr><td data-t="Contrato de">{{ $f->dueno }}</td><td data-t="Se pagó en">{{ $f->recibe }}</td><td data-t="Contrato">{{ $f->contrato }}</td><td data-t="Cliente">{{ $f->cliente }}</td><td data-t="Meses">{{ $f->meses }}</td><td data-t="Pagó">{{ $dia($f->fecha_pago) }} {{ $f->hora_pago }}</td><td data-t="Lo recibió">{{ $f->usuario_pago }}</td><td data-t="Valor" class="ds-num">${{ pesos((float) $f->valor) }}</td></tr>
			@endforeach
		</tbody>
	</table>
</div>
