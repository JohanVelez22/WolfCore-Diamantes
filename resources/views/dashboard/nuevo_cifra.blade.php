{{-- WCD-UI-002: cifra del tablero nuevo. $id prefijo de los ids que llena dashboard.script (kpi-<id>, -t, -pie). --}}
<article class="dl-kpi wc-cifra-tarjeta" data-tono="{{ $tono }}" aria-labelledby="kpi-{{ $id }}-t">
	<span class="wc-cifra-icono" aria-hidden="true"><i class="{{ $icono }}"></i></span>
	<h3 class="wc-etiqueta" id="kpi-{{ $id }}-t">{{ $titulo }}</h3>
	<p class="wc-cifra" id="kpi-{{ $id }}" aria-live="polite">—</p>
	<p class="wc-cifra-pie" id="kpi-{{ $id }}-pie"></p>
</article>
