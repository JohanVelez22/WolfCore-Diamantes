{{-- WCD-REQ-003 · Modo revisión: el usuario no tiene el permiso de esta pantalla; lo que guarde se vuelve una petición
     para un administrador. Aviso arriba del contenido y botón final "Enviar a revisión". Solo en el diseño nuevo. --}}
@php
	$rutaRevision = request()->path();
	$textoRevision = str_starts_with($rutaRevision, 'modificar_compras_almacen')
		? 'Solo se envía el nuevo valor mínimo de venta; los demás cambios no se aplican.'
		: (str_starts_with($rutaRevision, 'modificar_compras') ? 'Solo se envía el nuevo porcentaje del contrato; los demás cambios no se aplican.' : '');
@endphp
<template id="wc-revision-aviso">
	<div class="wc-revision" role="status">
		<em class="fa fa-user-shield" aria-hidden="true"></em>
		<div><strong>En revisión:</strong> haga el proceso normal. Al terminar, un administrador lo aprueba o lo rechaza y le llega el aviso en la campana. {{ $textoRevision }}</div>
	</div>
</template>
<style nonce="{!! csp_nonce() !!}">
	.wc-revision { display: flex; gap: 12px; align-items: flex-start; margin: 0 0 16px; padding: 12px 16px; border-radius: var(--dl-r-md, 14px);
		background: color-mix(in srgb, var(--dl-oro-300, #f5d77a) 28%, transparent); border: 1px solid color-mix(in srgb, var(--dl-oro-700, #8a6a12) 45%, transparent); }
	.wc-revision > em { font-size: 1.25rem; margin-top: 2px; color: var(--dl-oro-700, #8a6a12); }
</style>
<script nonce="{!! csp_nonce() !!}">
	document.addEventListener('DOMContentLoaded', function () {
		var plantilla = document.getElementById('wc-revision-aviso');
		var destino = document.querySelector('.content-wrapper');
		if (plantilla && destino) {
			var cabeza = destino.querySelector('.content-heading');
			var aviso = plantilla.content.cloneNode(true);
			if (cabeza && cabeza.nextSibling) { destino.insertBefore(aviso, cabeza.nextSibling); } else { destino.prepend(aviso); }
		}
		document.querySelectorAll('form').forEach(function (f) {
			if (!/(anular_operacion|actualizar_compras|modificar_clientes)$/.test(f.getAttribute('action') || '')) { return; }
			f.querySelectorAll('button[type=submit]').forEach(function (b) {
				b.innerHTML = '<i class="fa fa-paper-plane" aria-hidden="true"></i> Enviar a revisión';
			});
		});
	});
</script>
