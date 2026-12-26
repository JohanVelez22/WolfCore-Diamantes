@extends('layouts.ci')

{{-- WCD-REQ-007 · Traslado de artículos entre sedes. Datos de TrasladoArticulosController::pantalla. --}}
@php
	$cuantos = App\Services\Informes\TrasladoArticulosService::cuantos(...);
	$secciones = [
		'entregar' => ['fa-box-open', 'Entregar artículos', null],
		'recibir' => ['fa-hand-holding', 'Recibir artículos', $resumen['llegan']],
		'camino' => ['fa-truck', 'En camino', $resumen['salen'] + $resumen['llegan']],
		'aqui' => ['fa-store', 'De otras sedes', $resumen['aqui']],
		'historial' => ['fa-clock-rotate-left', 'Historial', null],
	];
	$limite = App\Services\Informes\TrasladoArticulosService::LIMITE;
@endphp

@section('contenido')
@include('ci.parciales.ds_estilos')
<style nonce="{!! csp_nonce() !!}">
	.ds-pasos { counter-reset: paso; }
	.ds-paso { counter-increment: paso; margin-bottom: 24px; }
	.ds-paso > h3::before { content: counter(paso) ". "; }
	.ds-menu { grid-template-columns: repeat(auto-fit, minmax(190px, 1fr)); }
	.ds-lista { max-height: 460px; overflow: auto; border: 1px solid var(--dl-borde, #c5d0dc); border-radius: 12px; background: var(--dl-superficie-solida, #fff); }
	.ds-lista table { margin: 0; }
	.ds-lista tr.ds-marcada { background: rgba(23, 92, 211, .12); }
	.ds-resumen { padding: 14px 18px; border-left: 5px solid #157347; background: rgba(21, 115, 71, .1); }
	.ds-origen { display: inline-block; padding: 1px 10px; border: 1px solid currentColor; border-radius: 999px; font-size: 1rem; }
	.ds-buscar { max-width: 520px; margin: 10px 0 14px; }
</style>
<section class="section-container">
	<div class="content-wrapper dl-tablero">
		<div class="content-heading">
			<div>
				Traslado de Artículos <i class="fa fa-truck" aria-hidden="true"></i>
				<small>Llevar artículos de una sede a otra para venderlos allá</small>
			</div>
		</div>
		<div class="container-fluid ds">
			<nav aria-label="Traslado de artículos">
				<ul class="ds-menu">
					@foreach ($secciones as $clave => [$icono, $nombre, $cantidad])
					<li><a href="{{ base_url('traslado_articulos?ver='.$clave) }}" @if ($ver === $clave) aria-current="page" @endif>
						<i class="fa {{ $icono }}" aria-hidden="true"></i><span>{{ $nombre }}@if ($cantidad !== null)<strong>{{ $cantidad }}</strong>@endif</span>
					</a></li>
					@endforeach
				</ul>
			</nav>
			<h2>{{ $ver === 'aqui' ? 'Artículos de otras sedes que están aquí' : $secciones[$ver][1] }}</h2>

			@if ($ver === 'entregar')
				@if ($articulos === [])
				<p class="ds-vacio">Esta sede no tiene artículos para la venta.</p>
				@else
				{!! form_open('traslado_articulos_entregar', 'id="formEntregar" class="ds-pasos"') !!}
					<div class="ds-paso">
						<h3>Marque los artículos que va a mandar</h3>
						<div class="ds-buscar">
							<label for="taBuscar">Buscar por número o descripción</label>
							<input type="search" class="form-control" id="taBuscar" autocomplete="off" placeholder="Ejemplo: 1234 o anillo">
						</div>
						@if (count($articulos) > $limite)<p>Se muestran los {{ $limite }} artículos más nuevos.</p>@endif
						<div class="ds-lista">
							<table class="table table-hover ds-tabla" id="taArticulos">
								<caption class="sr-only">Artículos para la venta en esta sede</caption>
								<thead><tr><th scope="col">Mandar</th><th scope="col">Compra N.º</th><th scope="col">Artículo</th><th scope="col" class="ds-num">Peso</th><th scope="col" class="ds-num">Precio de venta</th></tr></thead>
								<tbody>
									@foreach (array_slice($articulos, 0, $limite) as $a)
									<tr>
										<td data-t="Mandar"><input type="checkbox" name="articulos[]" value="{{ (int) $a->compra_id }}" data-nombre="{{ $a->numero }} {{ $a->descripcion }}" aria-label="Mandar la compra {{ $a->numero }}, {{ $a->descripcion }}"></td>
										<td data-t="Compra N.º"><strong>{{ $a->numero }}</strong>@if ($a->sede_compra) <span class="ds-origen">Es de {{ $a->sede_compra }}</span>@endif</td>
										<td>{{ $a->descripcion }}<br><small>{{ $a->tipo }}</small></td>
										<td data-t="Peso" class="ds-num">{{ $a->peso > 0 ? number_format((float) $a->peso, 2, ',', '.').' g' : '' }}</td>
										<td data-t="Precio de venta" class="ds-num">${{ pesos((float) $a->precio) }}</td>
									</tr>
									@endforeach
								</tbody>
							</table>
						</div>
						<p id="taSinFilas" class="ds-vacio mt-2" hidden>Ningún artículo coincide con lo que escribió.</p>
					</div>
					<div class="ds-paso">
						<h3>¿A dónde van y quién los lleva?</h3>
						<div class="ds-campos">
							<div>
								<label for="taSede">Sede que los recibe</label>
								<select class="form-control" id="taSede" name="sede" required>
									<option value="">Elija la sede</option>
									@foreach ($sedes as $s)<option value="{{ (int) $s->id }}">{{ $s->sede }}</option>@endforeach
								</select>
							</div>
							<div><label for="taMensajero">¿Quién los lleva?</label><input type="text" class="form-control" id="taMensajero" name="mensajero" minlength="3" maxlength="80" required autocomplete="off"></div>
							<div><label for="taObservacion">Observación (opcional)</label><input type="text" class="form-control" id="taObservacion" name="observacion" maxlength="200" autocomplete="off"></div>
						</div>
					</div>
					<div class="ds-paso">
						<h3>Revise y registre la entrega</h3>
						<p class="ds-resumen" id="taResumen" role="status" aria-live="polite">Marque los artículos y aquí verá la lista antes de registrar.</p>
						<button type="submit" class="btn btn-primary ds-boton" id="taRegistrar" disabled><i class="fa fa-truck" aria-hidden="true"></i> Registrar la entrega</button>
						<p class="mt-3 mb-0">Mientras van en camino, estos artículos no se pueden vender en ninguna sede. Este registro no mueve dinero de las cajas.</p>
					</div>
				</form>
				@endif
			@elseif ($ver === 'aqui')
				<p>Se venden igual que los de esta sede: el dinero y la factura quedan aquí. Conservan el número que les puso su sede.</p>
				@if ($articulos === [])
				<p class="ds-vacio">No hay artículos de otras sedes aquí.</p>
				@else
				<div class="table-responsive">
					<table class="table table-hover ds-tabla">
						<caption class="sr-only">Artículos de otras sedes que están aquí</caption>
						<thead><tr><th scope="col">Compra N.º</th><th scope="col">Es de</th><th scope="col">Artículo</th><th scope="col" class="ds-num">Precio de venta</th><th scope="col">Qué hacer</th></tr></thead>
						<tbody>
							@foreach ($articulos as $a)
							<tr>
								<td data-t="Compra N.º"><strong>{{ $a->numero }}</strong></td><td data-t="Es de">{{ $a->sede }}</td><td>{{ $a->descripcion }}</td><td data-t="Precio de venta" class="ds-num">${{ pesos((float) $a->precio) }}</td>
								<td><div class="ds-acciones">
									@foreach ($a->estado_id == 5 ? ['abonar_compras' => ['Abonar', 'btn-warning']] : ['vender_compras' => ['Vender', 'btn-success'], 'separar_compras' => ['Separar', 'btn-secondary']] as $ruta => [$accion, $color])
									{!! form_open($ruta) !!}
										<input type="hidden" name="numeroCompra" value="{{ $a->numero }}"><input type="hidden" name="tipoCompra" value="{{ (int) $a->tipo_id }}"><input type="hidden" name="recibido" value="{{ (int) $a->compra_id }}">
										<button type="submit" class="btn {{ $color }} ds-boton">{{ $accion }}<span class="sr-only"> la compra {{ $a->numero }} de {{ $a->sede }}</span></button>
									</form>
									@endforeach
								</div></td>
							</tr>
							@endforeach
						</tbody>
					</table>
				</div>
				<p>Para devolver uno a su sede, use <a href="{{ base_url('traslado_articulos?ver=entregar') }}">Entregar artículos</a>.</p>
				@endif
			@else
				@forelse ($traslados as $t)
					@include('informes.traslados.traslado')
				@empty
				<p class="ds-vacio"><i class="fa fa-circle-check" aria-hidden="true"></i> {{ ['recibir' => 'No viene ningún artículo para esta sede.', 'camino' => 'No hay artículos en camino.'][$ver] ?? 'Todavía no hay traslados.' }}</p>
				@endforelse
			@endif
		</div>
	</div>
</section>
@endsection

@section('scripts')
<script nonce="{!! csp_nonce() !!}">
	(function () {
		var form = document.getElementById('formEntregar');
		if (form) {
			var filas = Array.prototype.slice.call(document.querySelectorAll('#taArticulos tbody tr')), resumen = document.getElementById('taResumen'),
				inicial = resumen.textContent, sede = document.getElementById('taSede'), boton = document.getElementById('taRegistrar');
			var limpio = function (t) { return t.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, ''); };
			filas.forEach(function (f) { f.dataset.texto = limpio(f.querySelector('input').dataset.nombre); });
			document.getElementById('taBuscar').addEventListener('input', function () {
				var q = limpio(this.value.trim()), hay = false;
				filas.forEach(function (f) { f.hidden = f.dataset.texto.indexOf(q) < 0; hay = hay || !f.hidden; });
				document.getElementById('taSinFilas').hidden = hay;
			});
			// Enter en el buscador no registra la entrega
			document.getElementById('taBuscar').addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); } });
			var pintar = function () {
				var m = filas.filter(function (f) { var c = f.querySelector('input').checked; f.classList.toggle('ds-marcada', c); return c; });
				boton.disabled = !m.length;
				resumen.textContent = !m.length ? inicial : 'Va a mandar ' + (m.length === 1 ? '1 artículo' : m.length + ' artículos')
					+ (sede.value ? ' a ' + sede.options[sede.selectedIndex].text : '') + ': ' + m.map(function (f) { return f.querySelector('input').dataset.nombre; }).join('; ') + '.';
			};
			form.addEventListener('change', pintar);
			pintar();
		}
		// Recibir: si queda uno sin marcar, se pide qué pasó
		document.querySelectorAll('.ta-recibir').forEach(function (f) {
			var cajas = Array.prototype.slice.call(f.querySelectorAll('input[type=checkbox]')), novedad = f.querySelector('[data-novedad]'), nota = f.querySelector('[name=nota]'), texto = f.querySelector('[data-boton]');
			var pintar = function () {
				var n = cajas.filter(function (c) { return c.checked; }).length, falta = cajas.length - n;
				novedad.hidden = !falta;
				nota.required = !!falta;
				nota.disabled = !falta;
				texto.textContent = !n ? 'Avisar que no llegó ninguno' : 'Confirmar que ' + (n === 1 ? 'llegó 1 artículo' : 'llegaron ' + n + ' artículos') + (falta ? ' y ' + (falta === 1 ? 'falta 1' : 'faltan ' + falta) : '');
			};
			f.addEventListener('change', pintar);
			pintar();
		});
	})();
</script>
@endsection
