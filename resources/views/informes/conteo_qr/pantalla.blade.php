@extends('layouts.ci')

{{-- WCD-REQ-017 · Conteo del inventario leyendo las etiquetas. Datos de ConteoQrController::pantalla. --}}
@php
	$n = fn (int $v): string => number_format($v, 0, ',', '.');
@endphp

@section('contenido')
@include('ci.parciales.ds_estilos')
<style nonce="{!! csp_nonce() !!}">
	.cq-opciones { display: grid; gap: 8px; margin: 0; padding: 0; border: 0; }
	.cq-opciones legend { font-size: 1.125rem; font-weight: 600; }
	.ds .cq-opciones label { display: flex; align-items: center; gap: 12px; min-height: 52px; margin: 0; padding: 8px 14px; border: 1px solid var(--dl-borde, #c5d0dc); border-radius: 10px; cursor: pointer; }
	.cq-opciones input { width: 22px; height: 22px; flex: none; }
	.cq-avance { display: grid; gap: 6px; margin: 0 0 18px; }
	.cq-avance strong { font-size: 1.5rem; font-variant-numeric: tabular-nums; }
	.cq-avance progress { width: 100%; height: 18px; }
	.cq-lector { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 340px), 1fr)); gap: 18px 28px; margin-bottom: 24px; }
	.cq-digitar { display: flex; gap: 10px; }
	.cq-aviso { --cq: #5b6b7b; min-height: 96px; margin-top: 16px; padding: 14px 18px; border: 2px solid var(--cq); border-left-width: 10px; border-radius: 14px; background: var(--dl-superficie-solida, #fff); }
	.cq-aviso strong { display: block; font-size: 1.25rem; }
	.cq-aviso .cq-opcion { display: block; width: 100%; min-height: 52px; margin-top: 8px; text-align: left; white-space: normal; }
	.cq-bien { --cq: #157347; } .cq-ya { --cq: #175cd3; } .cq-mal { --cq: #b42318; }
	.cq-lista { margin: 0; padding: 0; list-style: none; }
	.cq-lista li { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 6px 16px; padding: 12px 0; border-bottom: 1px solid var(--dl-borde, #c5d0dc); }
	.cq-lista span { flex: 1 1 260px; overflow-wrap: anywhere; }
	.cq-lista .btn { min-height: 44px; }
	.cq-ver { display: flex; flex-wrap: wrap; gap: 10px; margin-bottom: 12px; }
</style>
<section class="section-container">
	<div class="content-wrapper dl-tablero">
		<div class="content-heading">
			<div>
				Contar con QR <i class="fa fa-qrcode" aria-hidden="true"></i>
				<small>Leer las etiquetas de {{ $sede }} para saber qué está y qué falta</small>
			</div>
		</div>
		<div class="container-fluid ds">
			@if ($conteo === null)
			<article class="ds-tarjeta ds-recibir">
				<h2>Empezar un conteo</h2>
				<p>El programa guarda la lista de lo que debería estar hoy en {{ $sede }}. Después se lee la etiqueta de cada artículo y al cerrar queda lo que faltó. Varias personas pueden contar a la vez, cada una con su celular.</p>
				{!! form_open('conteo_qr_abrir', 'class="ds-form"') !!}
					<fieldset class="cq-opciones">
						<legend>¿Qué se va a contar?</legend>
						<label><input type="radio" name="alcance" value="ALMACEN" checked> <span>Solo el almacén: {{ $n($porContar['almacen']) }} artículos</span></label>
						<label><input type="radio" name="alcance" value="TODO"> <span>Todo: almacén y {{ $n($porContar['contratos']) }} contratos</span></label>
					</fieldset>
					<button type="submit" class="btn btn-primary ds-boton"><i class="fa fa-play" aria-hidden="true"></i> Empezar el conteo</button>
				</form>
			</article>
			<p>Las etiquetas se imprimen en @if (tiene_permiso(117))<a href="{{ base_url('vitrina') }}">Vitrina y Etiquetas</a>@else Vitrina y Etiquetas @endif, con la opción Código QR. También sirven las que ya estén pegadas.</p>
			@else
			<p>Conteo N.º {{ $conteo->id }} de {{ $conteo->alcance === 'TODO' ? 'almacén y contratos' : 'solo el almacén' }}. Lo empezó {{ $conteo->usuario }} el {{ $conteo->abierto }}.</p>
			<div class="cq-avance">
				<div><strong id="cqLeidos">{{ $n($avance['leidos']) }}</strong> de <span id="cqTotal">{{ $n($avance['total']) }}</span> contados</div>
				<progress id="cqBarra" max="{{ $avance['total'] }}" value="{{ $avance['leidos'] }}" aria-label="Avance del conteo"></progress>
			</div>
			<div class="cq-lector">
				<div>
					@include('ci.parciales.lector_qr')
					<div class="cq-aviso" id="cqAviso" role="status" aria-live="assertive"><strong>Listo para leer</strong></div>
				</div>
				<div>
					<form id="cqForma" autocomplete="off">
						<label for="cqCodigo">Lector de mano o número de la etiqueta</label>
						<div class="cq-digitar"><input type="text" class="form-control" id="cqCodigo" maxlength="400" required><button type="submit" class="btn btn-primary ds-boton">Contar</button></div>
					</form>
				</div>
			</div>

			<h2 id="cqTituloLista">Artículos del conteo</h2>
			<div class="cq-ver" role="group" aria-labelledby="cqTituloLista">
				<button type="button" class="btn btn-primary ds-boton" data-ver="faltan" aria-pressed="true"><span>Sin leer (<span id="cqFaltan">{{ $n($avance['total'] - $avance['leidos']) }}</span>)</span></button>
				<button type="button" class="btn btn-secondary ds-boton" data-ver="leidos" aria-pressed="false">Contados</button>
			</div>
			<label for="cqBuscar">Buscar por número o descripción</label>
			<input type="search" class="form-control mb-2" id="cqBuscar" maxlength="60">
			<p id="cqNota" role="status"></p>
			<ul class="cq-lista" id="cqLista"></ul>

			<h2 class="mt-4">Terminar</h2>
			<div class="ds-acciones">
				<details>
					<summary class="ds-boton">Cerrar el conteo</summary>
					{!! form_open('conteo_qr_terminar', 'class="ds-form"') !!}
						<input type="hidden" name="conteo" value="{{ (int) $conteo->id }}"><input type="hidden" name="accion" value="cerrar">
						<p class="mb-0">Quedarían <strong id="cqCierre">{{ $n($avance['total'] - $avance['leidos']) }}</strong> sin leer. Pasan a Artículos que Faltan para averiguar qué pasó. No se sacan del inventario ni se le cobran a nadie. Un conteo cerrado no se vuelve a abrir.</p>
						<button type="submit" class="btn btn-success ds-boton">Cerrar el conteo</button>
					</form>
				</details>
				<details>
					<summary class="ds-boton">Descartar el conteo</summary>
					{!! form_open('conteo_qr_terminar', 'class="ds-form"') !!}
						<input type="hidden" name="conteo" value="{{ (int) $conteo->id }}"><input type="hidden" name="accion" value="descartar">
						<label for="cqMotivo">¿Por qué se descarta? (mínimo 10 letras)</label>
						<textarea class="form-control" id="cqMotivo" name="motivo" rows="2" minlength="10" maxlength="200" required></textarea>
						<button type="submit" class="btn btn-danger ds-boton">Descartarlo, sin dejar faltantes</button>
					</form>
				</details>
			</div>
			@endif
		</div>
	</div>
</section>
@endsection

@if ($conteo !== null)
@section('scripts')
<script nonce="{!! csp_nonce() !!}">
	(function () {
		var CONTEO = {{ (int) $conteo->id }}, ver = 'faltan', fila = Promise.resolve(), pedido = 0, espera = null, sonido = null;
		var codigo = document.getElementById('cqCodigo'), aviso = document.getElementById('cqAviso'), lista = document.getElementById('cqLista');
		var BIEN = ['CONTADO', 'AGREGADO', 'QUITADO'], YA = ['REPETIDO', 'SIN_LEER', 'ELEGIR'];

		function miles(v) { return Number(v).toLocaleString('es-CO'); }
		function crear(etiqueta, texto, clase) {
			var e = document.createElement(etiqueta);
			if (texto) { e.textContent = texto; }
			if (clase) { e.className = clase; }
			return e;
		}
		function avance(a) {
			if (!a) { return; }
			document.getElementById('cqLeidos').textContent = miles(a.leidos);
			document.getElementById('cqTotal').textContent = miles(a.total);
			document.getElementById('cqBarra').max = a.total;
			document.getElementById('cqBarra').value = a.leidos;
			document.getElementById('cqFaltan').textContent = document.getElementById('cqCierre').textContent = miles(a.total - a.leidos);
		}
		/* Un pito corto si contó; dos graves y vibración larga si hay algo por revisar */
		function pitar(bien) {
			try {
				sonido = sonido || new (window.AudioContext || window.webkitAudioContext)();
				(bien ? [0] : [0, .22]).forEach(function (cuando) {
					var o = sonido.createOscillator(), g = sonido.createGain();
					o.frequency.value = bien ? 1200 : 260;
					g.gain.value = .15;
					o.connect(g);
					g.connect(sonido.destination);
					o.start(sonido.currentTime + cuando);
					o.stop(sonido.currentTime + cuando + .12);
				});
			} catch (e) { /* sin sonido */ }
			if (navigator.vibrate) { navigator.vibrate(bien ? 60 : [200, 80, 200]); }
		}
		function mostrar(r) {
			var bien = BIEN.indexOf(r.resultado) >= 0, ya = YA.indexOf(r.resultado) >= 0;
			aviso.className = 'cq-aviso ' + (bien ? 'cq-bien' : ya ? 'cq-ya' : 'cq-mal');
			aviso.textContent = '';
			aviso.appendChild(crear('strong', r.mensaje));
			if (r.articulo) { aviso.appendChild(crear('span', 'N.º ' + r.articulo.numero + ' (' + r.articulo.tipo + '): ' + r.articulo.descripcion)); }
			(r.opciones || []).forEach(function (o) {
				var b = crear('button', 'N.º ' + o.numero + ' (' + o.tipo + '): ' + o.descripcion, 'btn btn-secondary cq-opcion');
				b.type = 'button';
				b.addEventListener('click', function () { enviar({ compra: o.id }); });
				aviso.appendChild(b);
			});
			pitar(bien || ya);
			avance(r.avance);
		}
		/* Las lecturas van en fila: leer rápido no las cruza ni pierde ninguna */
		function enviar(datos) {
			fila = fila.then(function () {
				return new Promise(function (listo) {
					$.ajax({ type: 'POST', url: base_url() + 'conteo_qr_leer', data: $.extend({ conteo: CONTEO }, datos), dataType: 'JSON', timeout: 20000 }).done(function (r) {
						mostrar(r);
						if (BIEN.indexOf(r.resultado) >= 0) { pedirLista(); }
					}).fail(function () {
						mostrar({ resultado: 'ERROR', mensaje: 'No se guardó la lectura. Revise la conexión y lea otra vez ese artículo.' });
					}).always(listo);
				});
			});
		}
		function pedirLista() {
			clearTimeout(espera);
			espera = setTimeout(function () {
				var mio = ++pedido;
				$.getJSON(base_url() + 'conteo_qr_lista', { ver: ver, q: document.getElementById('cqBuscar').value }).done(function (r) {
					if (mio === pedido) { pintar(r); }
				}).fail(function () { document.getElementById('cqNota').textContent = 'No se pudo cargar la lista. Actualice la pantalla.'; });
			}, 250);
		}
		function pintar(r) {
			avance(r.avance);
			lista.textContent = '';
			document.getElementById('cqNota').textContent = !r.filas.length ? (ver === 'faltan' ? 'No hay artículos sin leer con esa búsqueda.' : 'Todavía no hay artículos contados con esa búsqueda.')
				: r.filas.length >= r.limite ? 'Se muestran los primeros ' + r.limite + '. Busque para ver otros.' : '';
			r.filas.forEach(function (f) {
				var li = crear('li'), texto = crear('span');
				texto.appendChild(crear('strong', 'N.º ' + f.numero));
				texto.appendChild(document.createTextNode(' ' + f.tipo + ': ' + f.descripcion + (ver === 'leidos' && f.hora ? '. Leído a las ' + f.hora : '') + (f.salio === 't' ? '. Ya no está en inventario: ' + f.hoy : '')));
				li.appendChild(texto);
				if (ver === 'leidos') {
					var b = crear('button', 'Quitar', 'btn btn-secondary');
					b.type = 'button';
					b.setAttribute('aria-label', 'Quitar la lectura del N.º ' + f.numero);
					b.addEventListener('click', function () { enviar({ compra: f.id, quitar: 1 }); });
					li.appendChild(b);
				}
				lista.appendChild(li);
			});
		}
		document.getElementById('cqForma').addEventListener('submit', function (e) {
			e.preventDefault();
			var texto = codigo.value.trim();
			codigo.value = '';
			codigo.focus();
			if (texto) { enviar({ codigo: texto }); }
		});
		document.addEventListener('qr:leido', function (e) { enviar({ codigo: e.detail }); });
		document.querySelectorAll('[data-ver]').forEach(function (b) {
			b.addEventListener('click', function () {
				ver = b.getAttribute('data-ver');
				document.querySelectorAll('[data-ver]').forEach(function (x) {
					x.setAttribute('aria-pressed', x === b);
					x.classList.toggle('btn-primary', x === b);
					x.classList.toggle('btn-secondary', x !== b);
				});
				pedirLista();
			});
		});
		document.getElementById('cqBuscar').addEventListener('input', pedirLista);
		if (window.matchMedia('(pointer: fine)').matches) { codigo.focus(); } /* en el celular abriría el teclado */
		pedirLista();
	})();
</script>
@endsection
@endif
