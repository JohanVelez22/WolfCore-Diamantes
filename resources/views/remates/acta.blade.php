@extends('layouts.ci')

{{-- WCD-REQ-011 · Acta de remate. Solo lee, salvo el ingreso al almacén ($puedeIngresar: permiso 35 y ajuste remate_ingreso_lote). --}}
@section('contenido')
@include('remates.estilos')
@php
	$pesos = fn ($v) => '$'.number_format((float) $v, 0, ',', '.');
	$rematados = array_values(array_filter($acta->detalle, fn ($d) => $d->grupo === 'LISTO'));
	$resto = array_filter($acta->detalle, fn ($d) => in_array($d->grupo, ['APLAZADO', 'REVISAR'], true));
	$faltan = array_filter($rematados, fn ($d) => $d->ingreso === null && $d->retiro_estado === 't');
@endphp
<section class="section-container"><div class="content-wrapper dl-tablero"><div class="container-fluid rm">
	<div class="rm-titulo"><h1>Acta de remate N.º {{ $acta->numero }}</h1>
		<div class="rm-acciones"><a class="btn btn-primary rm-boton" target="_blank" rel="noopener" href="{{ base_url('remates_acta?formato=pdf&id='.$acta->acta_id) }}">Imprimir PDF</a><a class="btn rm-boton rm-suave" href="{{ base_url('remates_acta?formato=excel&id='.$acta->acta_id) }}">Bajar Excel</a><a class="btn rm-boton rm-suave" href="{{ base_url('remates_historial') }}">Historial</a></div></div>
	<div class="rm-bloque"><dl class="rm-datos">
		@foreach (['Sucursal' => $acta->sede, 'Fecha del remate' => date('d/m/Y', strtotime($acta->fecha)), 'Confirmó' => $acta->usuario, 'Hora' => $acta->hora, 'Contratos rematados' => $acta->contratos, 'Artículos' => $acta->articulos, 'Clientes' => $acta->clientes,
			'Capital' => $pesos($acta->capital), 'Sobrecosto' => $pesos($acta->sobrecosto), 'Aplazados' => $acta->aplazados, 'Por revisar' => $acta->por_revisar, 'Renovados en el periodo' => $acta->renovados] as $t => $v)
			<div><dt>{{ $t }}</dt><dd>{{ $v }}</dd></div>
		@endforeach
	</dl>@if ($acta->observacion)<p class="rm-observa">{{ $acta->observacion }}</p>@endif</div>
	<h2 class="h4">Contratos rematados</h2>
	<form method="post" action="{{ base_url('remates_ingresar') }}" id="rmIngreso">
		<input type="hidden" name="{!! csrf_nombre() !!}" value="{!! csrf_hash() !!}"><input type="hidden" name="acta" value="{{ $acta->acta_id }}">
		@if ($puedeIngresar && $faltan !== [])<p>Escriba el precio de venta de los artículos que ya recibió en el almacén. El costo es el capital del contrato. Los que deje en blanco quedan pendientes.</p>@endif
		<table class="rm-tabla">
			<caption class="sr-only">Contratos rematados</caption>
			<thead><tr><th scope="col">Contrato</th><th scope="col">Cliente</th><th scope="col">Artículos</th><th scope="col" class="rm-num">Meses</th><th scope="col" class="rm-num">Capital</th><th scope="col" class="rm-num">Retiro</th><th scope="col">Almacén</th></tr></thead>
			<tbody>
				@foreach ($rematados as $d)
					<tr><td data-t="Contrato"><strong>{{ $d->numero }}</strong></td><td data-t="Cliente">{{ $d->cliente }}</td><td data-t="Artículos">{{ $d->articulos }}</td><td data-t="Meses" class="rm-num">{{ $d->meses_vencidos }}</td><td data-t="Capital" class="rm-num">{{ $pesos($d->capital) }}</td><td data-t="Retiro" class="rm-num">{{ $d->retiro }}</td>
						<td data-t="Almacén">@if ($d->ingreso !== null)<span class="rm-estado rm-c-LISTO">En el almacén</span>@elseif ($d->retiro_estado !== 't')Retiro anulado @elseif ($puedeIngresar)<input type="text" inputmode="numeric" class="form-control" name="precio[{{ $d->fk_compra }}]" aria-label="Precio de venta del contrato {{ $d->numero }}" placeholder="Precio de venta" autocomplete="off" maxlength="12">@else<span class="rm-estado rm-c-ATENCION">Falta ingresar</span>@endif</td></tr>
				@endforeach
			</tbody>
		</table>
		@if ($puedeIngresar && $faltan !== [])<p class="mt-3"><button class="btn btn-success rm-boton">Ingresar al almacén los que tienen precio</button></p>@endif
	</form>
	@if ($resto !== [])
		<h2 class="h4 mt-4">Quedaron por fuera</h2>
		<table class="rm-tabla"><caption class="sr-only">Contratos que quedaron por fuera</caption>
			<thead><tr><th scope="col">Contrato</th><th scope="col">Cliente</th><th scope="col" class="rm-num">Capital</th><th scope="col">Estado</th><th scope="col">Motivo</th></tr></thead>
			<tbody>@foreach ($resto as $d)<tr><td data-t="Contrato"><strong>{{ $d->numero }}</strong></td><td data-t="Cliente">{{ $d->cliente }}</td><td data-t="Capital" class="rm-num">{{ $pesos($d->capital) }}</td><td data-t="Estado"><span class="rm-estado rm-c-{{ $d->grupo }}">{{ App\Services\Remates\CentroRematesService::CASOS[$d->codigo] ?? $d->codigo }}</span></td><td data-t="Motivo">{{ $d->explicacion }}</td></tr>@endforeach</tbody></table>
	@endif
</div></div></section>
@endsection

@section('scripts')
<script nonce="{!! csp_nonce() !!}">
(function () {
	var f = document.getElementById('rmIngreso');
	f.addEventListener('input', function (e) { if (e.target.name.indexOf('precio') === 0) { var n = e.target.value.replace(/\D/g, ''); e.target.value = n ? Number(n).toLocaleString('es-CO') : ''; } });
	f.addEventListener('submit', function (e) { var b = f.querySelector('button'); if (b.disabled) { e.preventDefault(); } b.disabled = true; });
})();
</script>
@endsection
