{{-- WCD-NOT-002: ventana al iniciar sesión cuando hay dinero pendiente entre sucursales. Sale al entrar y cada día; si algo está
     atrasado, cada vez que se abre el Panel
     (DashboardController::ventanaSedes). Variable: $ventanaSedes = {propios: avisos de esta sede, otras: avisos de otras sedes (demorados), opera: bool}. --}}
<dialog class="wc-sedes" id="wc-sedes" aria-labelledby="wc-sedes-titulo">
	<div class="wc-sedes-cabeza">
		<h2 id="wc-sedes-titulo"><i class="fa fa-people-arrows" aria-hidden="true"></i> Dinero pendiente entre sucursales</h2>
	</div>
	<div class="wc-sedes-cuerpo">
		@if ($ventanaSedes['propios'])
			<ul>
				@foreach ($ventanaSedes['propios'] as $a)
				<li @class(['wc-sedes-atrasado' => $a['atrasado'] ?? false])>
					<i class="fa {{ $a['icono'] }}" aria-hidden="true"></i>
					<div><strong>{{ $a['texto'] }}</strong><p>{{ $a['detalle'] }}</p></div>
					<a class="btn btn-{{ $a['urgente'] ? 'primary' : 'outline-primary' }}" href="{{ $a['url'] }}">{{ $ventanaSedes['opera'] ? (['entregar' => 'Registrar entrega', 'llega' => 'Confirmar que llegó'][$a['clave']] ?? 'Ver detalle') : 'Ver detalle' }}</a>
				</li>
				@endforeach
			</ul>
		@else
			<p class="wc-sedes-nada">Esta sucursal no tiene nada pendiente.</p>
		@endif
		@if ($ventanaSedes['otras'])
			<h3>Otras sucursales</h3>
			<ul class="wc-sedes-otras">
				@foreach ($ventanaSedes['otras'] as $texto)
				<li @class(['wc-sedes-atrasado' => $texto['atrasado']])><div><strong>{{ $texto['texto'] }}</strong><p>{{ $texto['detalle'] }}</p></div></li>
				@endforeach
			</ul>
			<a class="wc-sedes-reporte" href="{!! base_url('cuentas_sedes?ver=reporte') !!}">Ver el reporte de todas las sucursales</a>
		@endif
	</div>
	<form method="dialog" class="wc-sedes-pie">
		<small>También queda en la campana hasta que se resuelva.</small>
		<button type="submit" class="btn btn-outline-secondary">Lo veré después</button>
	</form>
</dialog>
<style nonce="{{ csp_nonce() }}">
.wc-sedes { width: min(720px, calc(100vw - 24px)); max-height: calc(100vh - 32px); max-height: calc(100dvh - 32px); margin: auto; padding: 0; border: 0; border-radius: 18px;
	background: var(--dl-superficie-solida, #fff); color: var(--dl-texto, #172b3a); box-shadow: 0 24px 60px rgba(8, 31, 61, .35); font-size: 1.0625rem; }
.wc-sedes[open] { display: flex; flex-direction: column; }
.wc-sedes::backdrop { background: rgba(8, 31, 61, .55); }
.wc-sedes-cabeza { padding: 18px 22px; color: #fff; background: #102c46; }
.wc-sedes-cabeza h2 { margin: 0; font-size: 1.3rem; font-weight: 700; color: #fff; }
.wc-sedes-cuerpo { overflow-y: auto; padding: 6px 22px 16px; }
.wc-sedes ul { margin: 0; padding: 0; list-style: none; }
.wc-sedes li { display: flex; align-items: center; gap: 14px; padding: 14px 0; border-bottom: 1px solid var(--dl-borde, #d9e0e8); }
.wc-sedes li > i { flex: 0 0 28px; font-size: 1.3rem; text-align: center; }
.wc-sedes li > div { flex: 1 1 auto; min-width: 0; }
.wc-sedes li.wc-sedes-atrasado, .wc-sedes .wc-sedes-otras li.wc-sedes-atrasado { margin: 8px 0; padding: 14px; border-bottom: 0; border-left: 8px solid #b42318; border-radius: 10px; background: rgba(180, 35, 24, .1); }
.wc-sedes li p { margin: 4px 0 0; }
.wc-sedes h3 { margin: 18px 0 0; font-size: 1.1rem; font-weight: 700; }
.wc-sedes .wc-sedes-otras li { padding: 10px 0; }
.wc-sedes-nada { margin: 14px 0 0; }
.wc-sedes-reporte { display: inline-flex; align-items: center; min-height: 48px; text-decoration: underline; }
.wc-sedes .btn { display: inline-flex; align-items: center; justify-content: center; flex: 0 0 auto; min-height: 48px; padding: 0 18px; font-size: 1.0625rem; white-space: nowrap; }
.wc-sedes .wc-sedes-pie .btn { color: inherit; border: 2px solid currentColor; background: transparent; }
.wc-sedes-pie { display: flex; align-items: center; justify-content: space-between; gap: 14px; margin: 0; padding: 14px 22px; border-top: 1px solid var(--dl-borde, #d9e0e8); }
.wc-sedes-pie small { font-size: .95rem; }
@media (max-width: 575.98px) {
	.wc-sedes li:not(.wc-sedes-otras li) { flex-wrap: wrap; }
	.wc-sedes li > div { flex-basis: calc(100% - 72px); }
	.wc-sedes li > .btn { width: 100%; }
	.wc-sedes-pie { flex-direction: column; align-items: stretch; }
}
</style>
<script nonce="{{ csp_nonce() }}">
(function () {
	var ventana = document.getElementById('wc-sedes');
	if (!ventana) { return; }
	if (ventana.showModal) { ventana.showModal(); } else { ventana.setAttribute('open', ''); }
})();
</script>
