{{-- herramientas/V_Busqueda_Global: búsqueda global (Ctrl+K) --}}
@if (! empty(app(\App\Support\CodeIgniter\SesionCi::class)->get('usuarioId')))
	<script src="{!! base_url('assets/js/busquedaGlobal.js?v=20261105') !!}"></script>
@endif
