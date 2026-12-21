{{-- C_SistemaDiseno (referencia): admin/V_Sistema_Diseno dentro del marco de CodeIgniter (con modal de negocio; la vista trae su propio script y cierre) --}}
@extends('layouts.ci')

@section('contenido')
	<!-- Sistema de diseño (skin "El Diamante" v6: controles al nivel de Control-Mantenimiento sobre la estructura v5, WolfCore Diamantes). Solo referencia visual: docs/DISENO.md -->
	@php //Paleta de marca y familias de estado (token CSS => nombre)
		$marca = array(
			'--dl-azul-500' => 'Azul 500', '--dl-azul-600' => 'Azul 600', '--dl-azul-700' => 'Azul 700',
			'--dl-azul-900' => 'Azul 900', '--dl-oro-300' => 'Oro 300', '--dl-oro-400' => 'Oro 400', '--dl-oro-700' => 'Oro 700',
			'--dl-piedra-100' => 'Piedra 100', '--dl-piedra-300' => 'Piedra 300', '--dl-piedra-500' => 'Piedra 500', '--dl-piedra-900' => 'Piedra 900',
		);
		$familias = array('primary', 'success', 'info', 'warning', 'danger', 'purple', 'green', 'pink', 'yellow', 'inverse');
		$superficies = array(
			'--dl-fondo' => 'Fondo', '--dl-superficie' => 'Superficie (vidrio)', '--dl-superficie-solida' => 'Superficie sólida',
			'--dl-superficie-2' => 'Superficie 2', '--dl-vidrio-hoja' => 'Hoja (modales)', '--dl-campo' => 'Campo',
		);
		$radios = array('--dl-r-xs' => 'xs · 6', '--dl-r-sm' => 'sm · 10', '--dl-r-md' => 'md · 14', '--dl-r-lg' => 'lg · 18', '--dl-r-xl' => 'xl · 22', '--dl-r-pill' => 'píldora');
		$sombras = array('--dl-sombra-sm' => 'sm', '--dl-sombra-tarjeta' => 'tarjeta', '--dl-sombra-flotante' => 'flotante', '--dl-sombra-modal' => 'modal');
		$estados = array('Vigente' => 'success', 'Renovado' => 'info', 'Por vencer' => 'warning', 'Vencido' => 'danger', 'Retroventa' => 'primary', 'Remate' => 'purple');
		$articulos = array('CADENA', 'ANILLO', 'PULSO', 'DIJE', 'ARETES', 'RELOJ', 'MEDALLA'); @endphp
	<section class="section-container">
		<div class="content-wrapper">
			<div class="content-heading">
				<div>
					Sistema de diseño
					<small>WolfCore Diamantes · skin "El Diamante" v6 — tokens, componentes y plantillas de página en el tema activo</small>
				</div>
				<div class="ml-auto">
					<button type="button" class="btn btn-secondary" data-dl-tema><i class="fa fa-circle-half-stroke"></i> Cambiar tema</button>
				</div>
			</div>
			<div class="container-fluid dl-ds">

				<!-- Colores -->
				<div class="card mb-4">
					<div class="card-header"><i class="fa fa-palette"></i> Colores</div>
					<div class="card-body">
						<h6 class="dl-ds-sub">Marca</h6>
						<div class="dl-ds-muestras">
							@foreach ($marca as $token => $nombre)
								<div class="dl-ds-muestra"><span class="dl-ds-color" style="background: var({!! html_escape($token) !!})"></span><strong>{!! html_escape($nombre) !!}</strong><code>{!! html_escape($token) !!}</code></div>
							@endforeach
						</div>
						<h6 class="dl-ds-sub">Familias de estado (mismas clases de Bootstrap)</h6>
						<div class="dl-ds-muestras">
							@foreach ($familias as $f)
								<div class="dl-ds-muestra"><span class="dl-ds-color bg-{!! html_escape($f) !!}"></span><strong>{!! html_escape($f) !!}</strong><code>.bg-{!! html_escape($f) !!} · .text-{!! html_escape($f) !!}</code></div>
							@endforeach
						</div>
						<h6 class="dl-ds-sub">Superficies (cambian con el tema)</h6>
						<div class="dl-ds-muestras">
							@foreach ($superficies as $token => $nombre)
								<div class="dl-ds-muestra"><span class="dl-ds-color dl-ds-borde" style="background: var({!! html_escape($token) !!})"></span><strong>{!! html_escape($nombre) !!}</strong><code>{!! html_escape($token) !!}</code></div>
							@endforeach
						</div>
					</div>
				</div>

				<!-- Forma y profundidad -->
				<div class="row">
					<div class="col-lg-6">
						<div class="card mb-4">
							<div class="card-header"><i class="fa fa-shapes"></i> Radios</div>
							<div class="card-body dl-ds-muestras">
								@foreach ($radios as $token => $nombre)
									<div class="dl-ds-radio" style="border-radius: var({!! html_escape($token) !!})"><code>{!! html_escape($nombre) !!}</code></div>
								@endforeach
							</div>
						</div>
					</div>
					<div class="col-lg-6">
						<div class="card mb-4">
							<div class="card-header"><i class="fa fa-layer-group"></i> Sombras y capas</div>
							<div class="card-body dl-ds-muestras">
								@foreach ($sombras as $token => $nombre)
									<div class="dl-ds-sombra" style="box-shadow: var({!! html_escape($token) !!}), var(--dl-especular-inset)"><code>{!! html_escape($nombre) !!}</code></div>
								@endforeach
								<div class="dl-ds-sombra dl-ds-vidrio"><code>vidrio · blur 18/28/36</code></div>
							</div>
						</div>
					</div>
				</div>

				<!-- Tipografía y botones -->
				<div class="row">
					<div class="col-lg-5">
						<div class="card mb-4">
							<div class="card-header"><i class="fa fa-font"></i> Tipografía</div>
							<div class="card-body">
								<div class="h2 mb-1">Título 1.75 · 700</div>
								<div class="h4 mb-1">Subtítulo de tarjeta</div>
								<p class="mb-1">Texto de cuerpo para formularios y tablas.</p>
								<p class="text-muted mb-1">Texto secundario (piedra 500).</p>
								<p class="mb-0"><span class="h3">$ 1.250.000</span> <span class="text-muted">· cifras tabulares</span></p>
							</div>
						</div>
					</div>
					<div class="col-lg-7">
						<div class="card mb-4">
							<div class="card-header"><i class="fa fa-hand-pointer"></i> Botones</div>
							<div class="card-body">
								<div class="dl-ds-fila">
									<button type="button" class="btn btn-primary"><i class="fa fa-check"></i> Guardar</button>
									<button type="button" class="btn btn-success"><i class="fa fa-file-export"></i> Terminar</button>
									<button type="button" class="btn btn-info"><i class="fa fa-calculator"></i> Calculadora</button>
									<button type="button" class="btn btn-warning"><i class="fa fa-clock"></i> Aplazar</button>
									<button type="button" class="btn btn-danger"><i class="fa fa-times-circle"></i> Anular</button>
									<button type="button" class="btn btn-secondary"><i class="fa fa-broom"></i> Limpiar</button>
								</div>
								<div class="dl-ds-fila">
									<button type="button" class="btn btn-outline-primary">Contorno</button>
									<button type="button" class="btn btn-primary btn-sm">Pequeño</button>
									<button type="button" class="btn btn-primary btn-lg">Grande</button>
									<button type="button" class="btn btn-primary" disabled>Deshabilitado</button>
									<button type="button" class="btn btn-success dl-cargando" disabled aria-busy="true">Guardando</button>
									<div class="btn-group" role="group" aria-label="Grupo">
										<button type="button" class="btn btn-secondary">Día</button>
										<button type="button" class="btn btn-secondary">Semana</button>
										<button type="button" class="btn btn-secondary">Mes</button>
									</div>
								</div>
							</div>
						</div>
					</div>
				</div>

				<!-- Formularios -->
				<div class="card mb-4">
					<div class="card-header"><i class="fa fa-keyboard"></i> Formularios</div>
					<div class="card-body">
						<div class="form-row">
							<div class="col-md-4 mb-3">
								<label for="dsCedula">Documento de identidad</label>
								<div class="input-group">
									<div class="input-group-prepend"><span class="input-group-text"><i class="fa fa-id-card"></i></span></div>
									<input type="text" class="form-control" id="dsCedula" placeholder="Ingrese por favor la cédula">
								</div>
							</div>
							<div class="col-md-4 mb-3">
								<label for="dsValor">Valor</label>
								<div class="input-group">
									<div class="input-group-prepend"><span class="input-group-text"><i class="fa fa-dollar-sign"></i></span></div>
									<input type="text" class="form-control" id="dsValor" value="150,000" readonly>
								</div>
							</div>
							<div class="col-md-4 mb-3">
								<label for="dsGrupo">Grupo</label>
								<select class="form-control" id="dsGrupo"><option>JOYERÍA</option><option>RELOJERÍA</option></select>
							</div>
							<div class="col-md-4 mb-3">
								<label for="dsFecha">Fecha</label>
								<input type="date" class="form-control" id="dsFecha" value="2026-11-03">
							</div>
							<div class="col-md-4 mb-3">
								<label for="dsObs">Observación</label>
								<textarea class="form-control" id="dsObs" rows="1" placeholder="Opcional"></textarea>
							</div>
							<div class="col-md-4 mb-3 d-flex align-items-end">
								<div class="custom-control custom-checkbox mr-4">
									<input type="checkbox" class="custom-control-input" id="dsChk" checked>
									<label class="custom-control-label" for="dsChk">Abono</label>
								</div>
								<div class="custom-control custom-switch">
									<input type="checkbox" class="custom-control-input" id="dsSw">
									<label class="custom-control-label" for="dsSw">Imprimir</label>
								</div>
							</div>
						</div>
					</div>
				</div>

				<!-- Chips, alertas y pestañas -->
				<div class="row">
					<div class="col-lg-6">
						<div class="card mb-4">
							<div class="card-header"><i class="fa fa-tags"></i> Chips y alertas</div>
							<div class="card-body">
								<div class="dl-ds-fila">
									@foreach ($estados as $texto => $f)
										<span class="badge badge-{!! html_escape($f) !!}">{!! html_escape($texto) !!}</span>
									@endforeach
								</div>
								<div class="alert alert-success mb-2"><i class="fa fa-circle-check"></i> Retroventa registrada correctamente.</div>
								<div class="alert alert-warning mb-2"><i class="fa fa-triangle-exclamation"></i> El contrato vence hoy.</div>
								<div class="alert alert-danger mb-0"><i class="fa fa-circle-xmark"></i> No se pudo guardar la operación.</div>
							</div>
						</div>
					</div>
					<div class="col-lg-6">
						<div class="card mb-4">
							<div class="card-header"><i class="fa fa-table-columns"></i> Pestañas (control segmentado)</div>
							<div class="card-body">
								<ul class="nav nav-tabs" role="tablist">
									<li class="nav-item"><a class="nav-link active" data-toggle="tab" href="#dsTab1" role="tab">Vigentes</a></li>
									<li class="nav-item"><a class="nav-link" data-toggle="tab" href="#dsTab2" role="tab">Mayores</a></li>
									<li class="nav-item"><a class="nav-link" data-toggle="tab" href="#dsTab3" role="tab">Vehículos</a></li>
								</ul>
								<div class="tab-content">
									<div class="tab-pane fade show active" id="dsTab1" role="tabpanel">Contenido de la pestaña de contratos vigentes.</div>
									<div class="tab-pane fade" id="dsTab2" role="tabpanel">Contenido de la pestaña de mayores.</div>
									<div class="tab-pane fade" id="dsTab3" role="tabpanel">Contenido de la pestaña de vehículos.</div>
								</div>
								<ul class="nav nav-pills mt-3">
									<li class="nav-item"><a class="nav-link active" href="#">Píldora activa</a></li>
									<li class="nav-item"><a class="nav-link" href="#">Otra</a></li>
								</ul>
							</div>
						</div>
					</div>
				</div>

				<!-- Widgets y tarjetas -->
				<div class="row">
					<div class="col-xl-3 col-lg-6 col-md-12">
						<div class="card flex-row align-items-center align-items-stretch border-0">
							<div class="col-4 d-flex align-items-center bg-primary-dark justify-content-center rounded-left"><i class="fa fa-box-open fa-3x"></i></div>
							<div class="col-8 py-3 bg-primary rounded-right"><div class="h2 mt-0">$ 1,250,000</div><div class="text-uppercase">Recibidos</div></div>
						</div>
					</div>
					<div class="col-xl-3 col-lg-6 col-md-12">
						<div class="card flex-row align-items-center align-items-stretch border-0">
							<div class="col-4 d-flex align-items-center bg-purple-dark justify-content-center rounded-left"><i class="fa fa-sync-alt fa-3x"></i></div>
							<div class="col-8 py-3 bg-purple rounded-right"><div class="h2 mt-0">$ 380,000</div><div class="text-uppercase">Renovaciones</div></div>
						</div>
					</div>
					<div class="col-xl-3 col-lg-6 col-md-12">
						<div class="card flex-row align-items-center align-items-stretch border-0">
							<div class="col-4 d-flex align-items-center bg-green-dark justify-content-center rounded-left"><i class="fa fa-upload fa-3x"></i></div>
							<div class="col-8 py-3 bg-green rounded-right"><div class="h2 mt-0">$ 2,040,000</div><div class="text-uppercase">Retroventas</div></div>
						</div>
					</div>
					<div class="col-xl-3 col-lg-6 col-md-12">
						<div class="card flex-row align-items-center align-items-stretch border-0">
							<div class="col-4 d-flex align-items-center bg-info-dark justify-content-center rounded-left"><i class="fa fa-dollar-sign fa-3x"></i></div>
							<div class="col-8 py-3 bg-info rounded-right"><div class="h2 mt-0">3,193,820</div><div class="text-uppercase">Saldo final</div></div>
						</div>
					</div>
				</div>

				<!-- Tabla -->
				<div class="card mb-4">
					<div class="card-header bg-primary text-white"><strong>Tabla con DataTables <i class="fa fa-table"></i></strong></div>
					<div class="card-body">
						<table class="table table-hover w-100" id="dsTabla">
							<thead>
								<tr><th>Contrato</th><th>Artículo</th><th>Estado</th><th>Fecha</th><th class="text-right">Valor</th></tr>
							</thead>
							<tbody>
								@for ($i = 1; $i <= 24; $i++)
									@php $estado = array_keys($estados)[$i % count($estados)]; @endphp
									<tr>
										<td>{!! 54600 + $i * 7 !!}</td>
										<td>{!! html_escape($articulos[$i % count($articulos)]) !!}</td>
										<td><span class="badge badge-{!! html_escape($estados[$estado]) !!}">{!! html_escape($estado) !!}</span></td>
										<td>2026-{!! sprintf('%02d', 1 + $i % 12) !!}-{!! sprintf('%02d', 1 + ($i * 3) % 28) !!}</td>
										<td class="text-right">$ {!! pesos(($i * 37 % 19 + 1) * 45000) !!}</td>
									</tr>
								@endfor
							</tbody>
						</table>
					</div>
				</div>

				<!-- v4: medidas únicas de los controles (_homogeneo.css) -->
				<div class="card mb-4">
					<div class="card-header"><i class="fa fa-ruler-combined"></i> Medidas de los controles (v4)</div>
					<div class="card-body">
						<p class="text-muted mb-3">Todo botón, campo, desplegable con búsqueda (select2 tema "dl") y calendario usa estos tokens: en cualquier pantalla miden y se comportan igual (los verifica <code>tests/e2e/apartados/12_diseno.mjs</code>).</p>
						<div class="dl-ds-fila mb-3">
							@foreach (array('--dl-control-alto' => 'Control · 40 px', '--dl-control-alto-sm' => 'Pequeño y DataTables · 32 px', '--dl-control-alto-xs' => 'Diminuto · 28 px', '--dl-control-radio' => 'Radio · 12 px', '--dl-menu-item-alto' => 'Opción de menú · 36 px') as $token => $nombre)
							<span class="dl-chip"><code>{!! html_escape($token) !!}</code>&nbsp;{!! html_escape($nombre) !!}</span>
							@endforeach
						</div>
						<div class="row">
							<div class="col-md-4 mb-2"><label for="dsAltoInput">Campo</label><input class="form-control" id="dsAltoInput" placeholder="40 px"></div>
							<div class="col-md-4 mb-2"><label for="dsAltoSelect">Desplegable</label><select class="form-control" id="dsAltoSelect"><option>40 px</option><option>Otra opción</option></select></div>
							<div class="col-md-4 mb-2"><label>Botón</label><div><button type="button" class="btn btn-primary btn-block"><i class="fa fa-check"></i> 40 px</button></div></div>
						</div>
						<div class="dl-ds-fila mt-2">
							<label class="c-radio mb-0"><input type="radio" name="dsRadio" checked><span class="fa fa-circle"></span> Radio</label>
							<label class="c-radio mb-0"><input type="radio" name="dsRadio"><span class="fa fa-circle"></span> Otro</label>
							<label class="c-checkbox mb-0"><input type="checkbox" checked><span class="fa fa-check"></span> Casilla</label>
						</div>
					</div>
				</div>

				<!-- Hojas: modal y SweetAlert -->
				<div class="card mb-4">
					<div class="card-header"><i class="fa fa-window-restore"></i> Hojas de vidrio</div>
					<div class="card-body dl-ds-fila">
						<button type="button" class="btn btn-primary" data-toggle="modal" data-target="#dsModal"><i class="fa fa-up-right-from-square"></i> Abrir modal</button>
						<button type="button" class="btn btn-warning" id="dsSwal"><i class="fa fa-circle-question"></i> SweetAlert de confirmación</button>
						<button type="button" class="btn btn-success" id="dsSwalOk"><i class="fa fa-circle-check"></i> SweetAlert de éxito</button>
						<span class="text-muted">La campana de notificaciones de la barra usa la misma hoja.</span>
					</div>
				</div>

				<!-- v5: estructura y componentes de página (docs/DISENO.md, sección v5) -->
				<div class="card border-primary mb-4">
					<div class="card-header bg-primary text-white"><strong>v5 · Estructura y plantillas de página <i class="fa fa-table-cells-large"></i></strong></div>
					<div class="card-body">
						<h6 class="dl-ds-sub">Barra superior y menú</h6>
						<p class="text-muted mb-2">Barra limpia: menú, migas de pan, búsqueda global (Ctrl+K), accesos rápidos, fecha de trabajo, negocio, campana, tema y perfil. Menú lateral con secciones, buscador y modo contraído con globos.</p>
						<div class="dl-ds-fila mb-3">
							<button type="button" class="btn btn-primary" data-dl-buscar><i class="fa fa-magnifying-glass"></i> Abrir la búsqueda</button>
							<button type="button" class="btn btn-secondary" data-dl-atajos><i class="fa fa-keyboard"></i> Atajos de teclado</button>
							<span><kbd class="dl-kbd">Ctrl</kbd><kbd class="dl-kbd">K</kbd> búsqueda global · <kbd class="dl-kbd">/</kbd> buscar en el menú · <kbd class="dl-kbd">?</kbd> ayuda</span>
						</div>
						<h6 class="dl-ds-sub">Formulario en rejilla (etiquetas arriba)</h6>
						<p class="text-muted mb-2">Mismo marcado de siempre (<code>label.col-form-label</code> + <code>div.col-*</code> dentro de <code>.form-inline</code>); <code>interfaz.js</code> le pone <code>.dl-campos</code> y el CSS sube la etiqueta. El orden de tabulación no cambia.</p>
						<div class="form-inline">
							<label for="dsV5Cedula" class="col-sm-2 col-form-label font-weight-bold">Documento de identidad</label>
							<div class="col-sm-4">
								<div class="input-group">
									<div class="input-group-prepend"><div class="input-group-text"><i class="fa fa-id-card"></i></div></div>
									<input type="text" class="form-control" id="dsV5Cedula" placeholder="Cédula del cliente">
								</div>
								<small class="form-text">Sin puntos ni espacios.</small>
							</div>
							<label for="dsV5Valor" class="col-sm-2 col-form-label font-weight-bold">Valor</label>
							<div class="col-sm-4">
								<div class="input-group">
									<div class="input-group-prepend"><div class="input-group-text"><i class="fa fa-dollar-sign"></i></div></div>
									<input type="number" class="form-control" id="dsV5Valor" value="850000">
								</div>
							</div>
						</div>
						<h6 class="dl-ds-sub">Jerarquía de botones</h6>
						<div class="dl-ds-fila mb-3">
							<button type="button" class="btn btn-primary"><i class="fa fa-check"></i> Primario</button>
							<button type="button" class="btn btn-secondary">Secundario</button>
							<button type="button" class="btn btn-danger"><i class="fa fa-trash"></i> Peligro</button>
							<button type="button" class="btn btn-link">Enlace</button>
						</div>
						<h6 class="dl-ds-sub">Chips de filtro, estados vacíos y avisos</h6>
						<div class="dl-ds-fila mb-3">
							<button type="button" class="dl-filtro-chip" title="Ejemplo de filtro activo"><i class="fa fa-filter"></i> cadena oro <span class="dl-filtro-x" aria-hidden="true">×</span></button>
							<button type="button" class="btn btn-link p-0"><span class="badge badge-warning"><i class="fas fa-hourglass-half"></i> Por enviar</span></button>
							<button type="button" class="btn btn-link p-0"><span class="badge badge-secondary"><i class="fas fa-ban"></i> Anulada</span></button>
							<button type="button" class="btn btn-success" data-dl-aviso-demo="exito"><i class="fa fa-bell"></i> Aviso de éxito</button>
							<button type="button" class="btn btn-warning" data-dl-aviso-demo="aviso"><i class="fa fa-bell"></i> Aviso de alerta</button>
						</div>
						<div class="dl-vacio">
							<i class="fa fa-folder-open" aria-hidden="true"></i>
							<strong>Sin resultados</strong>
							<span>No hay contratos para los filtros elegidos. Cambie las fechas o quite un filtro.</span>
						</div>
					</div>
				</div>
				<!-- v6: controles al nivel de Control-Mantenimiento (docs/DISENO.md, sección v6) -->
				<div class="card border-primary mb-4">
					<div class="card-header bg-primary text-white"><strong>v6 · Desplegables con búsqueda, calendario, foco y cinta <i class="fa fa-wand-magic-sparkles"></i></strong></div>
					<div class="card-body">
						<h6 class="dl-ds-sub">Desplegable con búsqueda (todos los &lt;select&gt;)</h6>
						<p class="text-muted mb-2"><code>assets/js/controles.js</code> convierte cada <code>&lt;select&gt;</code> en select2 con el tema <code>dl</code>: mismo id, name, valor y evento <code>change</code>. Con más de 5 opciones trae buscador (sin tildes); escribir una letra con el desplegable cerrado lo abre y busca. Para dejar uno nativo: <code>data-dl-nativo</code>.</p>
						<div class="row">
							<div class="col-md-4 mb-3">
								<label for="dsV6Municipio">Municipio</label>
								<div class="input-group">
									<div class="input-group-prepend"><div class="input-group-text"><i class="fa fa-globe"></i></div></div>
									<select class="form-control" id="dsV6Municipio">
										@foreach (array('PEREIRA', 'DOSQUEBRADAS', 'SANTA ROSA DE CABAL', 'LA VIRGINIA', 'MARSELLA', 'BELÉN DE UMBRÍA', 'APÍA', 'QUINCHÍA', 'SANTUARIO') as $m)
										<option>{!! html_escape($m) !!}</option>
										@endforeach
									</select>
								</div>
							</div>
							<div class="col-md-4 mb-3">
								<label for="dsV6Grupo">Grupo (pocas opciones, sin buscador)</label>
								<select class="form-control" id="dsV6Grupo"><option>JOYERÍA</option><option>RELOJERÍA</option><option>VARIOS</option></select>
							</div>
							<div class="col-md-4 mb-3">
								<label for="dsV6Deshabilitado">Deshabilitado</label>
								<select class="form-control" id="dsV6Deshabilitado" disabled><option>Sin permiso</option></select>
							</div>
						</div>
						<h6 class="dl-ds-sub">Calendario de los campos de fecha</h6>
						<p class="text-muted mb-2">El <code>&lt;input type="date"&gt;</code> sigue siendo nativo (valor <code>AAAA-MM-DD</code>, min, max, required, se puede escribir) pero abre el panel propio: mes, días de lunes a domingo, hoy (punto dorado), elegido, rango Desde/Hasta, vista de meses y años, atajos y teclado (<kbd class="dl-kbd">Alt</kbd><kbd class="dl-kbd">↓</kbd> abre, flechas, <kbd class="dl-kbd">Re Pág</kbd>/<kbd class="dl-kbd">Av Pág</kbd>, <kbd class="dl-kbd">Enter</kbd>, <kbd class="dl-kbd">Esc</kbd>). En el celular es una hoja inferior.</p>
						<div class="row">
							<div class="col-6 col-md-3 mb-3"><label for="dsV6Desde">Desde</label><input type="date" class="form-control" id="dsV6Desde" value="2026-11-03"></div>
							<div class="col-6 col-md-3 mb-3"><label for="dsV6Hasta">Hasta</label><input type="date" class="form-control" id="dsV6Hasta" value="2026-11-14" min="2026-01-01" max="2026-12-31"></div>
							<div class="col-12 col-md-6 mb-3 d-flex align-items-end"><span class="text-muted">La fecha de trabajo de la barra (bootstrap-datepicker) y el rango de Información Punto (daterangepicker) usan el mismo panel.</span></div>
						</div>
						<h6 class="dl-ds-sub">Foco sutil</h6>
						<p class="text-muted mb-2">Campo, desplegable y textarea: borde de 1 px del color de marca y halo de 3 px casi transparente (sin engrosar el borde). Botones y enlaces: contorno de 2 px solo con el teclado (<code>:focus-visible</code>). Pruebe con <kbd class="dl-kbd">Tab</kbd>.</p>
						<div class="dl-ds-fila mb-3">
							<input type="text" class="form-control w-auto" id="dsV6Foco" placeholder="Haga clic aquí">
							<button type="button" class="btn btn-primary"><i class="fa fa-check"></i> Guardar</button>
							<button type="button" class="btn btn-secondary">Cancelar</button>
						</div>
						<h6 class="dl-ds-sub">Cinta de precios</h6>
						<p class="text-muted mb-0">Los precios del oro de la barra corren de forma continua (38 px/s, sin salto al repetir), se pausan con el mouse o el foco y quedan quietos con "reducir movimiento" del sistema.</p>
					</div>
				</div>
			</div>
		</div>
	</section>
	<div class="modal fade" id="dsModal" tabindex="-1" role="dialog" aria-labelledby="dsModalTitulo" aria-hidden="true">
		<div class="modal-dialog modal-dialog-centered" role="document">
			<div class="modal-content">
				<div class="modal-header">
					<h5 class="modal-title" id="dsModalTitulo">Buscar documento</h5>
					<button type="button" class="close" data-dismiss="modal" aria-label="Cerrar"><span aria-hidden="true">&times;</span></button>
				</div>
				<div class="modal-body">
					<label for="dsModalCedula">Documento</label>
					<div class="input-group">
						<div class="input-group-prepend"><span class="input-group-text"><i class="fa fa-id-card"></i></span></div>
						<input type="text" class="form-control" id="dsModalCedula" placeholder="Cédula del cliente">
					</div>
				</div>
				<div class="modal-footer">
					<button type="button" class="btn btn-secondary" data-dismiss="modal">Cancelar</button>
					<button type="button" class="btn btn-primary" data-dismiss="modal"><i class="fa fa-search"></i> Buscar</button>
				</div>
			</div>
		</div>
	</div>
	<script nonce="{!! csp_nonce() !!}">
		$(function() {
			if ($.fn.DataTable) {
				$('#dsTabla').DataTable({ pageLength: 8, lengthChange: false, language: { "url": "{!! base_url() !!}assets/js/spanish.json" } });
			}
			$('#dsSwal').on('click', function() {
				swal({ title: '¿Confirmar la retroventa?', text: 'Se registrará el pago del contrato 54665.', icon: 'warning',
					buttons: { cancel: { text: 'Cancelar', visible: true }, confirm: { text: 'Sí, registrar', className: 'btn-success' } } });
			});
			// v5: ejemplo de aviso no bloqueante (window.dlAviso, assets/js/interfaz.js)
			$('[data-dl-aviso-demo]').on('click', function() {
				var tipo = $(this).attr('data-dl-aviso-demo');
				if (window.dlAviso) {
					dlAviso({ tipo: tipo, titulo: tipo === 'exito' ? 'Contrato guardado' : 'Revise el valor', texto: tipo === 'exito' ? 'El contrato 58114 quedó registrado.' : 'El valor supera el cupo sugerido del artículo.' });
				}
			});
			$('#dsSwalOk').on('click', function() {
				swal({ title: '¡Listo!', text: 'La operación se guardó correctamente.', icon: 'success', buttons: { confirm: { text: 'OK', className: 'btn-success' } } });
			});
		});
	</script>
@endsection
