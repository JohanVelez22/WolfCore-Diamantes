{{-- C_Respaldos::index (solo lectura): sistema/V_Respaldos + V_Script_Respaldos (referencia) dentro del marco de CodeIgniter --}}
@extends('layouts.ci')

@section('contenido')
	@php /*
		 * Herramientas > Copias de Seguridad (permiso 100). Datos: C_Respaldos::index
		 * ($problemas de configuración, $estado del automático, $cfg retención, $espacio, $libre,
		 * $pendientes bases de verificación sin borrar, $puedeDescargar permiso por persona (R-010), $puedeAdministrar permiso 102, $versionDump,
		 * $raiz carpeta del sitio, $php ejecutable de PHP). La tabla la llena V_Script_Respaldos
		 * con GET respaldos_lista. Componentes de la skin v4: dl-tablero, dl-seccion, dl-kpi, dl-info.
		 */
		$win = DIRECTORY_SEPARATOR === '\\';
		$dir = $cfg['dir'] !== '' ? ($win ? str_replace('/', '\\', $cfg['dir']) : $cfg['dir']) : ($win ? 'D:\\RespaldosWolfCore' : '/var/backups/wolfcore');
		$phpCli = $win ? 'C:\\xampp\\php\\php.exe' : '/usr/bin/php';
		$tarea = $win
			? 'schtasks /Create /TN "WolfCore Diamantes - Respaldo" /SC DAILY /ST 02:00 /RU SYSTEM /RL HIGHEST /TR "cmd /c cd /d \"'.$raiz.'\" && \"'.$phpCli.'\" index.php tareas respaldo >> \"'.$dir.'\\respaldo.log\" 2>&1"'
			: '0 2 * * * cd '.escapeshellarg($raiz).' && '.$phpCli.' index.php tareas respaldo >> '.escapeshellarg($dir.'/respaldo.log').' 2>&1';
		$ultimo = $estado['ultimo'];
		$kpi = function ($id, $tono, $icono, $titulo, $valor, $pie) {
			return '<div class="col-6 col-lg-3 d-flex"><article class="dl-kpi dl-kpi-listo" data-tono="'.$tono.'" aria-labelledby="kpi-'.$id.'-t">'
				.'<span class="dl-kpi-icono" aria-hidden="true"><i class="'.$icono.'"></i></span>'
				.'<div class="dl-kpi-cuerpo"><h3 class="dl-kpi-titulo" id="kpi-'.$id.'-t">'.$titulo.'</h3>'
				.'<p class="dl-kpi-valor" id="kpi-'.$id.'">'.html_escape($valor).'</p>'
				.'<p class="dl-kpi-pie" id="kpi-'.$id.'-pie">'.html_escape($pie).'</p></div></article></div>';
		}; @endphp
	<section class="section-container">
		<div class="content-wrapper dl-tablero">
			<div class="content-heading">
				<div>
					Copias de Seguridad
					<small>Respaldo de la base de datos y de las fotos y planos: crear, verificar, descargar y probar la restauración</small>
				</div>
				<div class="ml-auto d-flex flex-wrap align-items-center">
					<div class="custom-control custom-checkbox mr-2">
						<input type="checkbox" class="custom-control-input" id="resArchivos" checked>
						<label class="custom-control-label" for="resArchivos">Incluir fotos y planos</label>
					</div>
					<button type="button" class="btn btn-primary" id="btnCrearRespaldo" {!! $problemas ? 'disabled' : '' !!}><i class="fa fa-database"></i> Crear respaldo ahora</button>
					<button type="button" class="btn btn-secondary ml-2" id="btnRetencion" {!! $problemas ? 'disabled' : '' !!}><i class="fa fa-broom"></i> Aplicar retención</button>
				</div>
			</div>

			@foreach ($problemas as $p)
				<div class="alert alert-danger" role="alert"><i class="fa fa-triangle-exclamation" aria-hidden="true"></i> {!! html_escape($p) !!}</div>
			@endforeach
			<div class="alert alert-warning" role="alert" id="resAlerta" {!! $estado['alerta'] ? '' : 'hidden' !!}>
				<i class="fa fa-clock" aria-hidden="true"></i> <span id="resAlertaTexto">{!! html_escape((string) $estado['alerta']) !!}</span>
			</div>
			@if ($pendientes)
				<div class="alert alert-info" role="status" id="resPendientes">
					<i class="fa fa-circle-info" aria-hidden="true"></i> Bases de verificación sin borrar:
					@foreach ($pendientes as $b)
						<strong>{!! html_escape($b->restaurado_base) !!}</strong> (respaldo #{!! (int) $b->respaldo_id !!})
					@endforeach. Ocupan espacio en el servidor de base de datos: bórrelas desde el detalle del respaldo cuando termine de revisarlas.
				</div>
			@endif

			<section class="dl-seccion" aria-labelledby="sec-res-estado">
				<h2 class="dl-seccion-titulo" id="sec-res-estado"><i class="fa fa-shield-halved" aria-hidden="true"></i> Estado</h2>
				<div class="row dl-kpis">
					{!! $kpi('auto', $estado['alerta'] ? 'danger' : 'success', 'fa fa-robot', 'Último automático',
						$ultimo ? date('d/m/Y H:i', strtotime($ultimo->respaldo_fecha)) : 'Ninguno',
						$ultimo ? 'hace '.($estado['horas'] < 1 ? 'menos de 1 hora' : floor($estado['horas']).' h').' · alerta a las '.$cfg['alerta_horas'].' h' : 'Programe la tarea diaria') !!}
					{!! $kpi('guardados', 'primary', 'fa fa-box-archive', 'Respaldos guardados', \App\Support\Sistema\Respaldos::tamano($espacio['bytes']), $espacio['cantidad'].' respaldo(s) en disco') !!}
					{!! $kpi('libre', 'info', 'fa fa-hard-drive', 'Espacio libre', $libre !== FALSE ? \App\Support\Sistema\Respaldos::tamano($libre) : '—', 'en la carpeta de respaldos') !!}
					{!! $kpi('politica', 'purple', 'fa fa-calendar-check', 'Retención',
						$cfg['retener_diarios'].' d · '.$cfg['retener_semanales'].' s · '.$cfg['retener_mensuales'].' m',
						'manuales '.$cfg['retener_manuales_dias'].' días · fotos: '.($cfg['incluir_archivos'] === 'semanal' ? 'semanal' : ($cfg['incluir_archivos'] === '0' ? 'no' : 'siempre'))) !!}
				</div>
			</section>

			<section class="dl-seccion" aria-labelledby="sec-res-lista">
				<h2 class="dl-seccion-titulo" id="sec-res-lista"><i class="fa fa-list" aria-hidden="true"></i> Respaldos <small class="text-muted ml-2" id="resEspacio"></small></h2>
				<div class="card">
					<div class="card-body">
						<div class="table-responsive">
							<table class="table table-hover w-100" id="tblRespaldos">
								<thead>
									<tr>
										<th>#</th>
										<th>Fecha</th>
										<th>Tipo</th>
										<th>Estado</th>
										<th>Tamaño</th>
										<th>Integridad</th>
										<th>Retención</th>
										<th>Hecho por</th>
										<th></th>
									</tr>
								</thead>
								<tbody></tbody>
							</table>
						</div>
					</div>
				</div>
			</section>

@include('sistema.parciales.respaldos_permiso')
			<section class="dl-seccion" aria-labelledby="sec-res-ayuda">
				<h2 class="dl-seccion-titulo" id="sec-res-ayuda"><i class="fa fa-circle-question" aria-hidden="true"></i> Respaldo automático y restauración</h2>
				<div class="row">
					<div class="col-lg-6 d-flex">
						<article class="card dl-info w-100" data-tono="success">
							<div class="card-body">
								<div class="dl-info-cab">
									<span class="dl-kpi-icono" aria-hidden="true"><i class="fa fa-robot"></i></span>
									<div><h3 class="dl-info-titulo">Programar el respaldo diario</h3><p class="dl-info-sub">Una vez, en el servidor, como administrador</p></div>
								</div>
								<p class="mb-1">{!! $win ? 'Programador de tareas de Windows (consola como administrador):' : 'cron del usuario del servidor web (<code>crontab -e</code>):' !!}</p>
								<!-- Rutas del servidor (carpeta del sitio, PHP, respaldos) en un bloque plegable: son datos técnicos -->
								<details class="mb-2" id="resDetallesTarea">
									<summary>Ver el comando con las rutas de este servidor</summary>
									<pre class="border rounded p-2 mt-2 mb-1" id="resComandoTarea">{!! html_escape($tarea) !!}</pre>
									<p class="mb-0 small text-muted">Este servidor corre <code>{!! html_escape($php) !!}</code>. Carpeta de respaldos: <code>{!! html_escape($dir) !!}</code> (fuera del sitio; nunca se publica).</p>
								</details>
								<p class="mb-1 small text-muted">Si su PHP no está en <code>{!! html_escape($phpCli) !!}</code>, cambie la ruta. Probar a mano: <code>php index.php tareas respaldo</code>; revisar: <code>php index.php tareas estado</code> (código 1 si hay alerta).
									La otra plataforma ({!! $win ? 'cron en Linux' : 'Programador de tareas de Windows' !!}) está en <code>docs/BACKEND.md</code> §13.</p>
								<p class="mb-0 small text-muted">pg_dump: {!! html_escape($versionDump ?: 'no encontrado') !!}.</p>
							</div>
						</article>
					</div>
					<div class="col-lg-6 d-flex">
						<article class="card dl-info w-100" data-tono="warning">
							<div class="card-body">
								<div class="dl-info-cab">
									<span class="dl-kpi-icono" aria-hidden="true"><i class="fa fa-rotate-left"></i></span>
									<div><h3 class="dl-info-titulo">¿Por qué no se restaura desde aquí?</h3><p class="dl-info-sub">Se prueba en una base nueva; la base en uso no se toca</p></div>
								</div>
								<ul class="mb-0 small">
									<li>Restaurar encima de la base en uso <strong>borra todo lo registrado después del respaldo</strong> (contratos, pagos, facturas) y, si falla a mitad, deja la base incompleta mientras las cajeras trabajan.</li>
									<li>Por eso la pantalla solo ofrece <strong>Probar restauración</strong>: crea una base nueva <code>&lt;base&gt;_verif_&lt;fecha&gt;</code>, restaura allí y compara las filas de cada tabla con las del momento del respaldo.</li>
									<li>Para volver de verdad a un respaldo, el administrador usa el <strong>comando exacto</strong> que muestra el detalle (en una base nueva), con el sitio detenido, y luego cambia <code>DB_NAME</code> en el <code>.env</code>. Así siempre queda la base anterior para volver atrás.</li>
								</ul>
							</div>
						</article>
					</div>
				</div>
			</section>
		</div>
	</section>

	<!-- Descarga por POST (con token CSRF y permiso por persona) -->
	<form id="formDescarga" method="post" data-dl-reenviar action="{!! base_url('respaldos_descargar') !!}" class="d-none">
		<input type="hidden" name="{!! csrf_nombre() !!}" value="{!! csrf_hash() !!}">
		<input type="hidden" name="id" id="desId">
		<input type="hidden" name="parte" id="desParte">
	</form>

	<!-- Detalle de un respaldo -->
	<div class="modal fade" id="modalRespaldo" tabindex="-1" role="dialog" aria-labelledby="modalRespaldoTitulo" aria-hidden="true">
		<div class="modal-dialog modal-lg" role="document">
			<div class="modal-content">
				<div class="modal-header">
					<h4 class="modal-title" id="modalRespaldoTitulo">Respaldo</h4>
					<button type="button" class="close" data-dismiss="modal" aria-label="Cerrar"><span aria-hidden="true">&times;</span></button>
				</div>
				<div class="modal-body" id="modalRespaldoCuerpo"></div>
				<div class="modal-footer" id="modalRespaldoPie">
					<button type="button" class="btn btn-secondary" data-dismiss="modal">Cerrar</button>
				</div>
			</div>
		</div>
	</div>
	<script nonce="{!! csp_nonce() !!}">var resPuedeDescargar = {!! $puedeDescargar ? 'true' : 'false' !!}, resPuedeAdministrar = {!! $puedeAdministrar ? 'true' : 'false' !!};</script>

@endsection

@section('scripts')
@include('sistema.respaldos_script')
@endsection
