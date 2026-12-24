{{-- herramientas/V_Busqueda_Global: búsqueda global (Ctrl+K) --}}
@if (! empty(app(\App\Support\CodeIgniter\SesionCi::class)->get('usuarioId')))
	<script src="{!! asset_v('assets/js/busquedaGlobal.js') !!}"></script>
@endif
