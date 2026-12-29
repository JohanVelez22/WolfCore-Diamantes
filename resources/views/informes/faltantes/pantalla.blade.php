@extends('layouts.ci')

{{-- WCD-REQ-008 · Artículos que faltaron en el último conteo. Datos de FaltantesInventarioController::pantalla. --}}
@php
	$s = $resumen[$sede];
	$resultados = App\Services\Informes\FaltantesInventarioService::RESULTADOS;
	$limite = App\Services\Informes\FaltantesInventarioService::LIMITE;
	$total = (int) ($ver === 'cerrados' ? $s->cerrados : $s->pendientes);
	$enlace = fn (int $id, string $v = 'pendientes'): string => base_url("faltantes_inventario?sede=$id&ver=$v");
@endphp

@section('contenido')
@include('ci.parciales.ds_estilos')
<style nonce="{!! csp_nonce() !!}">
	.fa-opciones { display: grid; gap: 8px; margin: 0; padding: 0; border: 0; }
	.fa-opciones legend { font-size: 1.125rem; font-weight: 600; }
	.ds .fa-opciones label { display: flex; align-items: center; gap: 12px; min-height: 48px; margin: 0; padding: 8px 14px; border: 1px solid var(--dl-borde, #c5d0dc); border-radius: 10px; cursor: pointer; }
	.fa-opciones input { width: 22px; height: 22px; flex: none; }
	.fa-bitacora { margin: 0 0 14px; padding: 0 0 0 16px; border-left: 3px solid var(--dl-borde, #c5d0dc); list-style: none; }
	.fa-bitacora li + li { margin-top: 10px; }
</style>
<section class="section-container">
	<div class="content-wrapper dl-tablero">
		<div class="content-heading">
			<div>
				Artículos que Faltan <i class="fa fa-magnifying-glass" aria-hidden="true"></i>
				<small>Lo que no apareció en el último conteo de inventario y qué se averiguó</small>
			</div>
		</div>
		<div class="container-fluid ds">
			@if (count($resumen) > 1)
			<form method="get" action="{{ base_url('faltantes_inventario') }}" class="ds-campos" id="faSedes">
				<div>
					<label for="faSede">Sede</label>
					<select class="form-control" id="faSede" name="sede">
						@foreach ($resumen as $id => $r)<option value="{{ $id }}" @selected($id === $sede)>{{ $r->sede }}{{ $r->pendientes > 0 ? ' ('.$r->pendientes.' por explicar)' : '' }}</option>@endforeach
					</select>
				</div>
				<noscript><button type="submit" class="btn btn-secondary ds-boton">Ver</button></noscript>
			</form>
			@endif

			@if ($s->conteo === null)
			<p class="ds-vacio"><i class="fa fa-clipboard-list" aria-hidden="true"></i> {{ $s->sede }} todavía no tiene un conteo cerrado. Los conteos se hacen en @if (tiene_permiso(171))<a href="{{ base_url('conteo_qr') }}">Contar con QR</a>@else Contar con QR @endif, leyendo las etiquetas.</p>
			@else
			<p>Último conteo de <strong>{{ $s->sede }}</strong>: N.º {{ $s->conteo }}@if ($s->fecha), cerrado el <strong>{{ $s->fecha }}</strong>@endif, con {{ number_format((float) $s->articulos, 0, ',', '.') }} artículos y contratos.</p>
			@if ($s->toca)
			<div class="alert alert-info" role="status"><i class="fa fa-calendar-check" aria-hidden="true"></i> Han pasado {{ (int) $s->dias }} días desde ese conteo. Conviene hacer uno nuevo. Es solo un recordatorio.</div>
			@endif
			<nav aria-label="Faltantes">
				<ul class="ds-menu">
					<li><a href="{{ $enlace($sede) }}" @if ($ver === 'pendientes') aria-current="page" @endif><i class="fa fa-magnifying-glass" aria-hidden="true"></i><span>Por explicar<strong>{{ (int) $s->pendientes }}</strong></span></a></li>
					<li><a href="{{ $enlace($sede, 'cerrados') }}" @if ($ver === 'cerrados') aria-current="page" @endif><i class="fa fa-circle-check" aria-hidden="true"></i><span>Ya explicados<strong>{{ (int) $s->cerrados }}</strong></span></a></li>
				</ul>
			</nav>
			<h2>{{ $ver === 'cerrados' ? 'Ya explicados' : 'Por explicar' }}</h2>
			@if ($ver === 'pendientes' && $faltantes !== [])
			<p>Cualquiera puede anotar lo que va averiguando. {{ $esAdmin ? 'Usted, como administrador, escribe la explicación y lo cierra.' : 'Un administrador escribe la explicación final y lo cierra.' }} Mientras tanto el artículo sigue igual: esta pantalla no lo saca del inventario ni le cobra a nadie.</p>
			@endif
			@if ($total > $limite)<p>Se muestran los {{ $limite }} de mayor valor, de {{ $total }}.</p>@endif

			@forelse ($faltantes as $f)
			<article class="ds-tarjeta {{ $ver === 'cerrados' ? 'ds-conciliado' : 'ds-entregar' }}" aria-label="{{ $f->directa === 't' ? 'Compra' : 'Contrato' }} {{ $f->numero }}">
				<div class="ds-cabeza">
					<h3>{{ $f->directa === 't' ? 'Compra' : 'Contrato' }} N.º {{ $f->numero }}: {{ $f->descripcion }}</h3>
					<span class="ds-estado"><i class="fa {{ $ver === 'cerrados' ? 'fa-circle-check' : 'fa-hourglass-half' }}" aria-hidden="true"></i> {{ $ver === 'cerrados' ? 'Explicado' : 'Por explicar' }}</span>
				</div>
				<dl class="ds-datos">
					<div><dt>Tipo</dt><dd>{{ $f->tipo }}</dd></div>
					<div><dt>Valor de compra</dt><dd class="ds-valor">${{ pesos((float) $f->valor) }}</dd></div>
					<div><dt>En el programa está</dt><dd>{{ $f->hoy }}</dd></div>
				</dl>
				@if ($f->cambio === 't')<p><i class="fa fa-circle-info" aria-hidden="true"></i> <strong>Pista:</strong> después del conteo cambió a {{ $f->hoy }}.</p>@endif
				@if ($f->ubicacion)<p><i class="fa fa-circle-info" aria-hidden="true"></i> <strong>Pista:</strong> {{ $f->ubicacion }}</p>@endif
				@if ($f->bitacora !== [])
				<ol class="fa-bitacora" aria-label="Lo que se ha averiguado">
					@foreach ($f->bitacora as $b)
					<li><strong>{{ ['NOTA' => 'Nota', 'CIERRE' => $resultados[$b->resultado] ?? 'Explicación', 'REABRE' => 'Se volvió a abrir'][$b->tipo] }}</strong>: {{ $b->texto }}
						<br><small>{{ $b->usuario }}, {{ $b->fecha }}{{ $b->explica ? '. Lo explicó '.$b->explica : '' }}{{ $b->conteo != $s->conteo ? '. Conteo N.º '.$b->conteo : '' }}</small></li>
					@endforeach
				</ol>
				@endif
				<div class="ds-acciones">
					@if ($ver === 'pendientes')
					<details>
						<summary class="ds-boton">Anotar lo que se averiguó</summary>
						{!! form_open('faltante_registrar', 'class="ds-form"') !!}
							<input type="hidden" name="articulo" value="{{ (int) $f->id }}"><input type="hidden" name="tipo" value="NOTA">
							<label for="fn{{ $f->id }}">¿Qué se averiguó? (mínimo 10 letras)</label>
							<textarea class="form-control" id="fn{{ $f->id }}" name="texto" rows="2" minlength="10" maxlength="500" required></textarea>
							<button type="submit" class="btn btn-primary ds-boton">Guardar la nota</button>
						</form>
					</details>
					@endif
					@if ($esAdmin)
					<details>
						<summary class="ds-boton">{{ $ver === 'cerrados' ? 'Volver a abrir' : 'Escribir la explicación y cerrar' }}</summary>
						{!! form_open('faltante_registrar', 'class="ds-form"') !!}
							<input type="hidden" name="articulo" value="{{ (int) $f->id }}"><input type="hidden" name="tipo" value="{{ $ver === 'cerrados' ? 'REABRE' : 'CIERRE' }}">
							@if ($ver === 'pendientes')
							<fieldset class="fa-opciones">
								<legend>¿Qué pasó con el artículo?</legend>
								@foreach ($resultados as $clave => $nombre)<label><input type="radio" name="resultado" value="{{ $clave }}" required> {{ $nombre }}</label>@endforeach
							</fieldset>
							<label for="fe{{ $f->id }}">¿Quién dio la explicación?</label>
							<input type="text" class="form-control" id="fe{{ $f->id }}" name="explica" minlength="3" maxlength="80" required autocomplete="off">
							@endif
							<label for="ft{{ $f->id }}">{{ $ver === 'cerrados' ? '¿Por qué se vuelve a abrir?' : 'Explicación' }} (mínimo 10 letras)</label>
							<textarea class="form-control" id="ft{{ $f->id }}" name="texto" rows="3" minlength="10" maxlength="500" required></textarea>
							@if ($ver === 'pendientes')<p class="mb-0">Si no aparece y hay que sacarlo del inventario, después se pide la baja en Dar de Baja, con su aprobación de siempre.</p>@endif
							<button type="submit" class="btn {{ $ver === 'cerrados' ? 'btn-danger' : 'btn-success' }} ds-boton">{{ $ver === 'cerrados' ? 'Volver a dejarlo por explicar' : 'Cerrar este faltante' }}</button>
						</form>
					</details>
					@endif
				</div>
			</article>
			@empty
			<p class="ds-vacio"><i class="fa fa-circle-check" aria-hidden="true"></i> {{ $ver === 'cerrados' ? 'Todavía no se ha explicado ninguno de este conteo.' : ($s->cerrados > 0 ? 'Todos los faltantes de este conteo ya tienen explicación.' : 'En el último conteo no faltó nada.') }}</p>
			@endforelse
			@endif
		</div>
	</div>
</section>
@endsection

@section('scripts')
<script nonce="{!! csp_nonce() !!}">
	(function () {
		var sede = document.getElementById('faSede');
		if (sede) {
			sede.addEventListener('change', function () { sede.form.submit(); });
		}
	})();
</script>
@endsection
