@extends('layouts.ci')

{{-- WCD-REQ-011 · Artículos rematados (164) y su compra posterior ($puedeComprar: permiso 35 o 170). $articulos de ActasRemateService::articulos. --}}
@section('contenido')
@include('remates.estilos')
@php
	$pesos = fn ($v) => '$'.number_format((float) $v, 0, ',', '.');
	$grupos = ['EN_REMATE' => ['Por comprar', 'ATENCION'], 'COMPRADO' => ['Comprados', 'LISTO'], 'REVISAR' => ['Por revisar', 'REVISAR'], 'ANULADO' => ['Retiro anulado', 'VIGENTE']];
	$cuenta = array_count_values(array_column($articulos, 'estado'));
	$total = ($cuenta['EN_REMATE'] ?? 0) + ($cuenta['COMPRADO'] ?? 0);
	$avance = $total > 0 ? (int) round(100 * ($cuenta['COMPRADO'] ?? 0) / $total) : 0;
@endphp
<section class="section-container"><div class="content-wrapper dl-tablero"><div class="container-fluid rm">
	<div class="rm-titulo"><div><h1>Artículos rematados <i class="fa fa-box-open" aria-hidden="true"></i></h1><p class="rm-guia">Artículos que salieron en remate y su compra para el almacén</p></div><div class="rm-acciones">@if ($acta)<a class="btn rm-boton rm-suave" href="{{ base_url('remates_acta?id='.$acta) }}">Volver al acta</a><a class="btn rm-boton rm-suave" href="{{ base_url('remates_articulos') }}">Ver todos</a>@endif<a class="btn rm-boton rm-suave" href="{{ base_url('remates_historial') }}"><i class="fa fa-clock-rotate-left" aria-hidden="true"></i> Historial</a></div></div>
	@unless ($acta)@include('remates.rango', ['ruta' => 'remates_articulos'])@endunless
	<div class="rm-tarjetas" role="group" aria-label="Filtrar">
		@foreach ($grupos as $clave => [$nombre, $color])
			@if ($clave === 'EN_REMATE' || $clave === 'COMPRADO' || isset($cuenta[$clave]))<button type="button" class="rm-tarjeta rm-c-{{ $color }}" data-ver="{{ $clave }}" aria-pressed="false"><span>{{ $nombre }}</span><b>{{ $cuenta[$clave] ?? 0 }}</b></button>@endif
		@endforeach
	</div>
	@if ($total > 0)<p class="mb-2"><label for="rmAvance">Comprados {{ $cuenta['COMPRADO'] ?? 0 }} de {{ $total }} ({{ $avance }} %)</label><progress id="rmAvance" class="rm-avance" max="{{ $total }}" value="{{ $cuenta['COMPRADO'] ?? 0 }}">{{ $avance }} %</progress></p>@endif
	<div class="rm-filtros"><div><label for="rmBuscar">Buscar</label><input type="search" class="form-control" id="rmBuscar" autocomplete="off" placeholder="Contrato, artículo o categoría"></div></div>
	<p id="rmCuenta" role="status" aria-live="polite" class="mb-2"></p>
	@if (count($articulos) === 2000)<p class="rm-observa">Se muestran los 2.000 más recientes. Acorte las fechas para ver el resto.</p>@endif
	@if (! $puedeComprar && ($cuenta['EN_REMATE'] ?? 0) > 0)<p class="rm-observa">Su usuario puede consultar. Para comprar los artículos hace falta el permiso «Comprar Rematados».</p>@endif
	<form method="post" action="{{ base_url('remates_comprar') }}" id="rmCompra">
		<input type="hidden" name="{!! csrf_nombre() !!}" value="{!! csrf_hash() !!}"><input type="hidden" name="acta" value="{{ $acta }}">
		<table class="rm-tabla">
			<caption class="sr-only">Artículos rematados</caption>
			<thead><tr>@if ($puedeComprar)<th scope="col">Comprar</th>@endif<th scope="col">Rematado</th><th scope="col">Contrato</th><th scope="col">Artículo</th><th scope="col" class="rm-num">Costo</th><th scope="col">Precio de venta</th><th scope="col">Estado</th></tr></thead>
			<tbody>
				@foreach ($articulos as $a)
					@php $compra = $puedeComprar && $a->estado === 'EN_REMATE' && $a->acta !== null; @endphp
					<tr data-grupo="{{ $a->estado }}">
						@if ($puedeComprar)<td data-t="Comprar"><input type="checkbox" name="articulo[]" value="{{ $a->deco_id }}" data-costo="{{ (float) $a->costo }}" data-contrato="{{ $a->numero }}" aria-label="Comprar {{ $a->articulo }} del contrato {{ $a->numero }}" @disabled(! $compra)></td>@endif
						<td data-t="Rematado" class="rm-fija"><span>{{ date('d/m/Y', strtotime($a->fecha)) }}<small class="d-block">@if ($a->acta)<a href="{{ base_url('remates_acta?id='.$a->acta) }}">Acta N.º {{ $a->acta_numero }}</a>@else Sin acta @endif</small></span></td><td data-t="Contrato"><strong>{{ $a->numero }}</strong></td><td data-t="Artículo"><span>{!! str_replace('/', '/<wbr>', e($a->articulo)) !!}<small class="d-block">{{ $a->categoria }}</small></span></td>
						<td data-t="Costo" class="rm-num">{{ $pesos($a->costo) }}</td>
						<td data-t="Precio de venta">@if ($compra)<input type="text" inputmode="numeric" class="form-control rm-precio" name="precio[{{ $a->deco_id }}]" aria-label="Precio de venta de {{ $a->articulo }}, contrato {{ $a->numero }}" autocomplete="off" maxlength="15" disabled>@elseif ($a->precio !== null){{ $pesos($a->precio) }}@endif</td>
						<td data-t="Estado"><span><span class="rm-estado rm-c-{{ $grupos[$a->estado][1] }}">{{ ['EN_REMATE' => 'Por comprar', 'COMPRADO' => 'Comprado', 'REVISAR' => 'Por revisar', 'ANULADO' => 'Retiro anulado'][$a->estado] }}</span>
							@if ($a->estado === 'COMPRADO')<small class="d-block">Código {{ $a->ingreso }}</small>@elseif ($a->estado === 'REVISAR')<small class="d-block">El contrato se compró por la pantalla de siempre: verifique qué artículos entraron.</small>@elseif ($a->estado === 'EN_REMATE' && $a->acta === null)<small class="d-block">Se remató sin acta: cómprelo en Compras Vencidas Almacén.</small>@endif</span></td>
					</tr>
				@endforeach
			</tbody>
		</table>
		@if ($puedeComprar)
			<div class="rm-barra"><p><strong id="rmSuma" role="status" aria-live="polite">Marque los artículos que se van a comprar</strong></p>
				<label class="rm-junta" hidden><input type="checkbox" class="rm-caja" name="juntos" value="1"> Una sola compra por contrato</label>
				<button class="btn btn-success rm-boton" id="rmComprar" disabled>Comprar</button></div>
		@endif
	</form>
</div></div></section>
@endsection

@section('scripts')
@include('remates.lista_script')
@if ($puedeComprar)
<script nonce="{!! csp_nonce() !!}">
(function () {
	var f = document.getElementById('rmCompra'), b = document.getElementById('rmComprar'), junta = f.querySelector('.rm-junta'), enviado = false;
	function pintar() {
		var m = [].slice.call(f.querySelectorAll('[name="articulo[]"]:checked')), costo = 0, por = {}, repite = false;
		m.forEach(function (c) { costo += Number(c.dataset.costo); repite = repite || por[c.dataset.contrato]; por[c.dataset.contrato] = true; });
		document.getElementById('rmSuma').textContent = m.length ? m.length + (m.length === 1 ? ' artículo' : ' artículos') + ' por $' + costo.toLocaleString('es-CO') + ' de costo' : 'Marque los artículos que se van a comprar';
		junta.hidden = !repite;
		b.disabled = !m.length;
		b.textContent = m.length > 1 ? 'Comprar ' + m.length + ' artículos' : 'Comprar';
	}
	f.addEventListener('change', function (e) {
		if (e.target.name !== 'articulo[]') { return; }
		var p = e.target.closest('tr').querySelector('.rm-precio');
		p.disabled = !e.target.checked;
		p.required = e.target.checked;
		if (e.target.checked) { p.focus(); }
		pintar();
	});
	f.addEventListener('input', function (e) { if (e.target.classList.contains('rm-precio')) { var n = e.target.value.replace(/\D/g, ''); e.target.value = n ? Number(n).toLocaleString('es-CO') : ''; } });
	f.addEventListener('submit', function (e) { if (enviado) { e.preventDefault(); return; } enviado = true; b.disabled = true; });
	addEventListener('pageshow', function () { enviado = false; pintar(); });
})();
</script>
@endif
@endsection
