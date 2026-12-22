{{-- C_EstadoSistema::index: sistema/V_EstadoSistema (referencia) dentro del marco de CodeIgniter --}}
@extends('layouts.ci')

@section('contenido')
	@php /*
		 * Herramientas > Estado del Sistema (permiso 101). Datos: C_EstadoSistema::index
		 * ($secciones título => comprobaciones {nombre, valor, nivel ok|aviso|error|info, detalle},
		 * $cuenta por nivel, $puedeRespaldos permiso 100). Solo lectura.
		 * Componentes de la skin v4: dl-tablero, dl-seccion, dl-kpi, tablas y badges.
		 */
		$niveles = array(
			'ok'    => array('success', 'Correcto', 'fa fa-circle-check'),
			'aviso' => array('warning', 'Revisar', 'fa fa-triangle-exclamation'),
			'error' => array('danger', 'Urgente', 'fa fa-circle-xmark'),
			'info'  => array('info', 'Información', 'fa fa-circle-info'),
		);
		/*Texto escapado; si trae datos técnicos (rutas del servidor, nombre de la base, líneas del registro
		  de errores) va plegado en un <details>: se ve con un clic y no se mezcla con el resto de la pantalla.*/
		$tecnico = function ($t, $resumen) {
			$t = (string) $t;
			if ($t === '' || ! preg_match('#[A-Za-z]:[\\\\/]|/var/|/home/|diamond|ERROR - |\n#i', $t)) {
				return nl2br(html_escape($t));
			}
			return '<details><summary>'.$resumen.'</summary>'.nl2br(html_escape($t)).'</details>';
		};
		$iconos = array('PHP' => 'fab fa-php', 'Base de datos' => 'fa fa-database', 'Migraciones' => 'fa fa-code-branch', 'Servidor' => 'fa fa-server', 'Seguridad' => 'fa fa-shield-halved'); @endphp
	<section class="section-container">
		<div class="content-wrapper dl-tablero">
			<div class="content-heading">
				<div>
					Estado del Sistema
					<small>Versiones, parches, base de datos, migraciones, disco y seguridad del servidor (solo lectura) · {!! date('d/m/Y H:i') !!}</small>
				</div>
				<div class="ml-auto">
					@if ($puedeRespaldos)
						<a href="{!! base_url('respaldos') !!}" class="btn btn-secondary"><i class="fa fa-database"></i> Copias de Seguridad</a>
					@endif
					<a href="{!! base_url('estado_sistema') !!}" class="btn btn-primary ml-2" id="btnActualizarEstado"><i class="fa fa-rotate"></i> Actualizar</a>
				</div>
			</div>

			<section class="dl-seccion" aria-labelledby="sec-est-resumen">
				<h2 class="dl-seccion-titulo" id="sec-est-resumen"><i class="fa fa-gauge" aria-hidden="true"></i> Resumen</h2>
				<div class="row dl-kpis">
					@php foreach (array('error', 'aviso', 'ok', 'info') as $n): list($tono, $texto, $icono) = $niveles[$n]; @endphp
						<div class="col-6 col-lg-3 d-flex">
							<article class="dl-kpi dl-kpi-listo" data-tono="{!! html_escape($tono) !!}" aria-labelledby="kpi-est-{!! html_escape($n) !!}">
								<span class="dl-kpi-icono" aria-hidden="true"><i class="{!! html_escape($icono) !!}"></i></span>
								<div class="dl-kpi-cuerpo">
									<h3 class="dl-kpi-titulo" id="kpi-est-{!! html_escape($n) !!}">{!! html_escape($texto) !!}</h3>
									<p class="dl-kpi-valor" id="est-cuenta-{!! html_escape($n) !!}">{!! (int) $cuenta[$n] !!}</p>
									<p class="dl-kpi-pie">comprobaciones</p>
								</div>
							</article>
						</div>
					@php endforeach; @endphp
				</div>
			</section>

			@php foreach ($secciones as $titulo => $items): $sid = 'sec-est-'.preg_replace('/[^a-z]/', '', strtolower($titulo)); @endphp
				<section class="dl-seccion" aria-labelledby="{!! html_escape($sid) !!}">
					<h2 class="dl-seccion-titulo" id="{!! html_escape($sid) !!}"><i class="{!! isset($iconos[$titulo]) ? $iconos[$titulo] : 'fa fa-list' !!}" aria-hidden="true"></i> {!! html_escape($titulo) !!}</h2>
					<div class="card">
						<div class="card-body">
							<div class="table-responsive">
								<table class="table table-hover w-100 tblEstado">
									<thead>
										<tr><th>Comprobación</th><th>Valor</th><th>Estado</th><th>Detalle</th></tr>
									</thead>
									<tbody>
										@php foreach ($items as $c): list($tono, $texto) = $niveles[$c['nivel']]; @endphp
											<tr data-nivel="{!! html_escape($c['nivel']) !!}">
												<td><strong>{!! html_escape($c['nombre']) !!}</strong></td>
												<td>{!! $tecnico($c['valor'], 'Ver') !!}</td>
												<td><span class="badge badge-{!! html_escape($tono) !!}">{!! html_escape($texto) !!}</span></td>
												<td><small class="text-muted">{!! $tecnico($c['detalle'], 'Ver detalle') !!}</small></td>
											</tr>
										@php endforeach; @endphp
									</tbody>
								</table>
							</div>
						</div>
					</div>
				</section>
			@php endforeach; @endphp
		</div>
	</section>

@endsection
