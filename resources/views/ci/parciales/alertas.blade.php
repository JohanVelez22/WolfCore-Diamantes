{{-- V_Alertas de CodeIgniter: avisos de una sola vez (flashdata 'ok', 'info', 'alerta', 'error') que deja el
     controlador antes de redirigir. Lo incluye Exportación de Archivos Planos. --}}
@php
	$sesion = app(\App\Support\CodeIgniter\SesionCi::class);
	$avisosAlertas = [
		'ok' => ['success', 'fas fa-check-circle', '¡Hecho!'],
		'info' => ['info', 'fas fa-info-circle', 'Información:'],
		'alerta' => ['warning', 'fas fa-exclamation-circle', 'Atención:'],
		'error' => ['danger', 'fas fa-times-circle', 'Error:'],
	];
@endphp
@foreach ($avisosAlertas as $claveAlerta => $avisoAlerta)
@php $textoAlerta = $sesion->flashdata($claveAlerta); [$tonoAlerta, $iconoAlerta, $tituloAlerta] = $avisoAlerta; @endphp
@if ($textoAlerta != '')
			<div class="alert alert-{!! html_escape($tonoAlerta) !!} alert-dismissible fade show" role="alert">
				<button class="close" type="button" data-dismiss="alert" aria-label="Cerrar">
					<span aria-hidden="true">&times;</span>
				</button>
				<strong><i class="{!! html_escape($iconoAlerta) !!}" aria-hidden="true"></i> {!! html_escape($tituloAlerta) !!}</strong> {!! html_escape($textoAlerta) !!}
			</div>
@endif
@endforeach
