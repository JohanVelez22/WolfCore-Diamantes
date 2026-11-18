{{-- herramientas/V_Inactividad: aviso y cierre por inactividad (sesion_inactividad_min; 0 = no escribe nada) --}}
@php
	$minutosInactividad = ! empty(app(\App\Support\CodeIgniter\SesionCi::class)->get('usuarioId'))
		? app(\App\Support\Configuracion::class)->entero('sesion_inactividad_min', 0) : 0;
@endphp
@if ($minutosInactividad > 0)
	@php $segundosAviso = app(\App\Support\Configuracion::class)->entero('sesion_aviso_seg', 60); @endphp
	<!-- Aviso de cierre por inactividad -->
	<div class="modal fade" id="dl-inactividad" tabindex="-1" role="alertdialog" aria-modal="true" aria-labelledby="dl-inactividad-titulo"
		aria-describedby="dl-inactividad-texto" data-backdrop="static" data-keyboard="false">
		<div class="modal-dialog modal-dialog-centered" role="document">
			<div class="modal-content">
				<div class="modal-header">
					<h2 class="modal-title h5" id="dl-inactividad-titulo"><i class="fa fa-hourglass-half" aria-hidden="true"></i> ¿Sigue ahí?</h2>
				</div>
				<div class="modal-body">
					<p class="mb-0" id="dl-inactividad-texto">Por seguridad, la sesión se cerrará en <strong id="dl-inactividad-cuenta">{{ (int) $segundosAviso }}</strong> segundos
						porque no se ha usado en {{ (int) $minutosInactividad }} {{ $minutosInactividad === 1 ? 'minuto' : 'minutos' }}.</p>
				</div>
				<div class="modal-footer">
					<a class="btn btn-secondary" href="{!! base_url('cerrar_sesion') !!}" id="dl-inactividad-salir"><i class="fa fa-right-from-bracket" aria-hidden="true"></i> Cerrar sesión</a>
					<button type="button" class="btn btn-primary" id="dl-inactividad-seguir"><i class="fa fa-check" aria-hidden="true"></i> Seguir trabajando</button>
				</div>
			</div>
		</div>
	</div>
	<script src="{!! base_url('assets/js/inactividad.js?v=20261108') !!}" id="dl-inactividad-script"
		data-minutos="{{ (int) $minutosInactividad }}" data-aviso="{{ (int) $segundosAviso }}"
		data-ping="{!! base_url('sesion_actividad') !!}" data-salir="{!! base_url('cerrar_sesion?motivo=inactividad') !!}"></script>
@endif
