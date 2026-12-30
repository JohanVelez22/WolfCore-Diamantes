{{-- parciales/V_Cinta_Precios: cinta de precios del oro. Sin permiso de lectura de precios (los de C_Avaluo::PERMISOS_LECTURA) no se pinta. --}}
@php
	$permisosCinta = app(\App\Support\Permisos::class);
	$verCinta = (bool) array_filter(array(111, 112, 91, 3, 4, 5, 6, 7), fn ($p) => $permisosCinta->tiene($p));
	$codigos = isset($cintaPurezas) && preg_match('/^[A-Z0-9_,]+$/', $cintaPurezas) ? $cintaPurezas : '18K_IT,18K_NAL,PLATA';
@endphp
@if ($verCinta)
<div class="d-flex flex-wrap align-items-center" id="dl-cinta-precios" role="status" aria-label="Precios del oro por gramo"
	data-purezas="{{ $codigos }}" data-url="{!! base_url('precios_oro_vigentes') !!}" data-editar="{!! base_url('avaluo_joyas') !!}" hidden>
	<span class="d-flex flex-wrap align-items-center" id="dl-cinta-valores"></span>
	<button type="button" class="btn btn-secondary btn-xs ml-1" id="dl-cinta-recargar" aria-label="Recargar precios" title="Recargar precios"><i class="fa fa-rotate" aria-hidden="true"></i></button>
	<a class="btn btn-secondary btn-xs ml-1" id="dl-cinta-editar" href="{!! base_url('avaluo_joyas') !!}" aria-label="Editar precios" title="Editar precios" hidden><i class="fa fa-pen" aria-hidden="true"></i></a>
	@if (\App\Support\Interfaz::nueva())
	{{-- WCD-UX-041 · Cuándo se cambió por última vez un precio del oro o el dólar --}}
	<span class="wc-cinta-fecha" id="wc-cinta-fecha" hidden></span>
	@endif
</div>
@if (\App\Support\Interfaz::nueva())
<style nonce="{!! csp_nonce() !!}">
	.wc-cinta-fecha { order: -1; flex: none; padding: 0 12px 0 8px; color: var(--dl-texto-suave); font-size: .8125rem; font-weight: 600; white-space: nowrap; }
	.wc-cinta-fecha strong { color: var(--dl-titulo); font-variant-numeric: tabular-nums; }
	@media (max-width: 767.98px) { .wc-cinta-fecha { font-size: .75rem; padding: 0 6px 0 4px; } .wc-cinta-fecha span { display: none; } }
</style>
<script nonce="{!! csp_nonce() !!}">
	//La cinta anota en data-actualizado la fecha del último cambio cada vez que pide los precios
	(function () {
		var cinta = document.getElementById('dl-cinta-precios'), rotulo = document.getElementById('wc-cinta-fecha');
		function pintar() {
			var p = /^(\d{4})-(\d\d)-(\d\d) (\d\d):(\d\d)/.exec(cinta.getAttribute('data-actualizado') || '');
			rotulo.hidden = !p;
			if (!p) { return; }
			var hora = Number(p[4]), dia = p[3] + '/' + p[2] + '/' + p[1], momento = (hora % 12 || 12) + ':' + p[5] + (hora < 12 ? ' a. m.' : ' p. m.'), texto = document.createElement('span'), fuerte = document.createElement('strong');
			texto.textContent = 'Actualizado: ';
			fuerte.textContent = dia;
			rotulo.replaceChildren(texto, fuerte);
			rotulo.title = 'Último cambio de los precios del oro o del dólar: ' + dia + ', ' + momento;
		}
		new MutationObserver(pintar).observe(cinta, { attributes: true, attributeFilter: ['data-actualizado'] });
		pintar();
	})();
</script>
@endif
<script src="{!! asset_v('assets/js/cinta-precios.js') !!}" defer></script>
@endif
