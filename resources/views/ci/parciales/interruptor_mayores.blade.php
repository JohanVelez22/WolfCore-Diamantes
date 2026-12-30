{{-- WCD-UX-040 · Interruptor «M» de la barra superior: sin marcar se ve solo lo menor; marcado, también mayores y vehículos (App\Support\Mayores). --}}
@php $mayores = app(\App\Support\Mayores::class); @endphp
@if ($mayores->disponible())
	@php $conMayores = $mayores->encendido(); @endphp
	<li class="nav-item wc-mayores-item">
		<form method="post" action="{!! base_url('ver_mayores') !!}" id="wc-mayores">
			<input type="hidden" name="{!! csrf_nombre() !!}" value="{!! csrf_hash() !!}">
			<input type="hidden" name="encender" value="{{ $conMayores ? '0' : '1' }}">
			<input type="hidden" name="pantalla" value="{{ request()->path() }}">
			<button type="submit" class="wc-mayores" role="switch" aria-checked="{{ $conMayores ? 'true' : 'false' }}" aria-label="Ver también lo mayor"
				title="{{ $conMayores ? 'Está viendo todo, también mayores y vehículos. Toque para ver solo lo menor.' : 'Está viendo solo lo menor. Toque para ver también mayores y vehículos.' }}">
				<span class="wc-mayores-caja" aria-hidden="true">@if ($conMayores)<i class="fa fa-check"></i>@endif</span><span aria-hidden="true">M</span>
			</button>
		</form>
	</li>
	<style nonce="{!! csp_nonce() !!}">
		.wc-mayores-item { display: flex; align-items: center; margin: 0 .5rem; }
		.wc-mayores-item form { margin: 0; }
		.wc-mayores { display: inline-flex; align-items: center; gap: 8px; min-width: 44px; height: 40px; padding: 0 12px; border: 1px solid var(--dl-borde); border-radius: var(--dl-r-pill); background: var(--dl-campo); color: var(--dl-titulo); font-size: 1.0625rem; font-weight: 800; line-height: 1; }
		.wc-mayores:hover { border-color: currentColor; }
		.wc-mayores:focus-visible { outline: 3px solid var(--dl-foco, #0b5a9e); outline-offset: 2px; }
		.wc-mayores-caja { display: inline-grid; place-items: center; width: 20px; height: 20px; border: 2px solid currentColor; border-radius: 6px; font-size: .75rem; }
		.wc-mayores[aria-checked="true"] { border-color: #c99700; background: #ffd34d; color: #0c2440; }
		.wc-mayores[aria-checked="true"] .wc-mayores-caja { border-color: #0c2440; background: #0c2440; color: #ffd34d; }
		@media (max-width: 767.98px) { .wc-mayores-item { margin: 0 2px; } .wc-mayores { flex-direction: column; justify-content: center; gap: 1px; min-width: 40px; height: 44px; padding: 0 4px; font-size: .8125rem; } .wc-mayores-caja { width: 17px; height: 17px; font-size: .625rem; } }
	</style>
	<script nonce="{!! csp_nonce() !!}">
		//Cambiar recarga la pantalla: si ya se escribió algo, se pregunta antes de perderlo
		(function () {
			var formulario = document.getElementById('wc-mayores'), escrito = false;
			document.addEventListener('input', function (e) { if (e.isTrusted && e.target.closest('.content-wrapper form')) { escrito = true; } }, true);
			formulario.addEventListener('submit', function (e) {
				if (!escrito || !window.swal) { return; }
				e.preventDefault();
				window.swal({ title: '¿Cambiar sin guardar?', text: 'Lo que escribió en esta pantalla se pierde.', icon: 'warning', buttons: { cancel: { text: 'Seguir aquí', visible: true }, confirm: { text: 'Cambiar' } } }).then(function (si) {
					if (si) { formulario.submit(); }
				});
			});
		})();
	</script>
@endif
