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
</div>
<script src="{!! base_url('assets/js/cinta-precios.js') !!}?v=20261205" defer></script>
@endif
