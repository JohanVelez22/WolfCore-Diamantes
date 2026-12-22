@extends('layouts.ci')

{{-- sistema/V_Configuracion (Proyectodiamantes 3.9.0), convertida literal. --}}
@section('contenido')
	@php /*
		 * Opciones > Centro de Configuración (permiso 128; modificar con 129). Datos: C_Configuracion::index
		 *   $items       comprobaciones del panel {id, titulo, icono, nivel ok|aviso|error|info, valor, detalle, ruta, permiso, enlace, puede}
		 *   $cuenta      cantidad por nivel; $fecha fecha de trabajo
		 *   $accesos     pantallas de configuración que el usuario puede abrir {ruta, nombre, icono, texto}
		 *   $grupos      ajustes de dipei.configuracion por grupo; $infoGrupos título, ícono y texto de cada grupo
		 *   $historial   últimos cambios; $negocio datos que se imprimen (Información Punto)
		 *   $vencidos    reglas de dipei.parametros_vencidos; $vencidosHoy parametro_id => contratos que enviaría hoy
		 *                al Proceso de Remate; $tiposVencidos 1 Normal, 3 Mayores, 4 Vehículos
		 *   $puedeModificar (129), $puedeEventos (84), $puedeNegocio (76), $integraciones, $migrada
		 * Componentes de la skin: dl-tablero, dl-seccion, dl-kpi, dl-info, dl-chip, tarjetas, pestañas
		 * (nav-tabs), formularios, custom-switch, badges y tablas. El comportamiento está en V_Script_Configuracion.
		 */
		$niveles = array(
			'error' => array('danger', 'Urgente', 'fa fa-circle-xmark'),
			'aviso' => array('warning', 'Revisar', 'fa fa-triangle-exclamation'),
			'ok'    => array('success', 'Correcto', 'fa fa-circle-check'),
			'info'  => array('info', 'Información', 'fa fa-circle-info'),
		);
		//Valor legible de un ajuste (opciones por su etiqueta, sí/no, unidad)
		$legible = function ($f, $v) {
			if ($f->tipo === 'booleano') {
				return $v === '1' ? 'Sí' : 'No';
			}
			if ($f->tipo === 'opcion' && isset($f->opciones[$v])) {
				return $f->opciones[$v];
			}
			if ($v === '') {
				return '(vacío)';
			}
			return $v.($f->unidad && $f->tipo !== 'plantilla' ? ' '.$f->unidad : '');
		};
		//Orden del panel: primero lo urgente
		$orden = array('error' => 0, 'aviso' => 1, 'info' => 2, 'ok' => 3);
		usort($items, function ($a, $b) use ($orden) { return $orden[$a['nivel']] - $orden[$b['nivel']]; });
		$soloLectura = ! $puedeModificar; @endphp
	<section class="section-container">
		<div class="content-wrapper dl-tablero" id="cfg-centro">
			<div class="content-heading">
				<div>
					Centro de Configuración
					<small>Lo pendiente del sistema, las pantallas de configuración y los ajustes generales en un solo lugar · fecha de trabajo {!! html_escape($fecha) !!}</small>
				</div>
				<div class="ml-auto">
					<button type="button" class="btn btn-primary" id="cfgActualizar"><i class="fa fa-rotate" aria-hidden="true"></i> Actualizar estado</button>
				</div>
			</div>

			@php if ( ! $migrada): @endphp
				<div class="alert alert-warning" role="alert"><i class="fa fa-triangle-exclamation" aria-hidden="true"></i>
					Falta aplicar la migración <code>sql/2026-11_configuracion.sql</code>: el panel funciona, pero los ajustes no se pueden guardar (el sistema usa sus valores de siempre).</div>
			@php endif; @endphp

			<!-- Índice de la página -->
			<nav class="mb-3" aria-label="Secciones del Centro de Configuración">
				<a class="dl-chip" href="#cfg-estado"><i class="fa fa-gauge" aria-hidden="true"></i>&nbsp;Panel de estado</a>
				<a class="dl-chip" href="#cfg-accesos"><i class="fa fa-table-cells-large" aria-hidden="true"></i>&nbsp;Pantallas</a>
				<a class="dl-chip" href="#cfg-ajustes"><i class="fa fa-sliders" aria-hidden="true"></i>&nbsp;Ajustes</a>
				<a class="dl-chip" href="#cfg-vencidos"><i class="fa fa-gavel" aria-hidden="true"></i>&nbsp;Vencidos y remate</a>
				<a class="dl-chip" href="#cfg-historial"><i class="fa fa-clock-rotate-left" aria-hidden="true"></i>&nbsp;Historial</a>
			</nav>

			<!-- 1. Panel de estado: resumen por nivel y una tarjeta por comprobación, con su pantalla -->
			<section class="dl-seccion" aria-labelledby="cfg-estado" id="cfg-panel">
				<h2 class="dl-seccion-titulo" id="cfg-estado"><i class="fa fa-gauge" aria-hidden="true"></i> Panel de estado <span class="sr-only" id="cfg-estado-hora"></span></h2>
				<div class="row dl-kpis mb-3">
					@php foreach (array('error', 'aviso', 'ok', 'info') as $n): list($tono, $texto, $icono) = $niveles[$n]; @endphp
						<div class="col-6 col-lg-3 d-flex">
							<article class="dl-kpi dl-kpi-listo" data-tono="{!! html_escape($tono) !!}" aria-labelledby="cfg-kpi-{!! html_escape($n) !!}">
								<span class="dl-kpi-icono" aria-hidden="true"><i class="{!! html_escape($icono) !!}"></i></span>
								<div class="dl-kpi-cuerpo">
									<h3 class="dl-kpi-titulo" id="cfg-kpi-{!! html_escape($n) !!}">{!! html_escape($texto) !!}</h3>
									<p class="dl-kpi-valor" id="cfg-cuenta-{!! html_escape($n) !!}">{!! (int) $cuenta[$n] !!}</p>
									<p class="dl-kpi-pie">comprobaciones</p>
								</div>
							</article>
						</div>
					@php endforeach; @endphp
				</div>
				<div class="row" id="cfg-items" aria-live="polite">
					@php foreach ($items as $i): list($tono, $texto) = $niveles[$i['nivel']]; @endphp
						<div class="col-xl-4 col-md-6 d-flex mb-3">
							<article class="card dl-info w-100" data-tono="{!! html_escape($tono) !!}" data-item="{!! html_escape($i['id']) !!}" data-nivel="{!! html_escape($i['nivel']) !!}">
								<div class="card-body d-flex flex-column">
									<div class="dl-info-cab">
										<span class="dl-kpi-icono" aria-hidden="true"><i class="{!! html_escape($i['icono']) !!}"></i></span>
										<div>
											<h3 class="dl-info-titulo">{!! html_escape($i['titulo']) !!}</h3>
											<p class="dl-info-sub"><span class="badge badge-{!! html_escape($tono) !!}">{!! html_escape($texto) !!}</span></p>
										</div>
									</div>
									<p class="mb-1 font-weight-bold cfg-valor">{!! html_escape($i['valor']) !!}</p>
									<p class="small text-muted flex-grow-1 cfg-detalle">{!! html_escape($i['detalle']) !!}</p>
									@php if ($i['puede']): @endphp
										<a class="btn btn-sm btn-secondary align-self-start" href="{!! base_url($i['ruta']) !!}"><i class="fa fa-arrow-right" aria-hidden="true"></i> {!! html_escape($i['enlace']) !!}</a>
									@php else: @endphp
										<span class="small text-muted">{!! html_escape($i['enlace']) !!} (sin permiso)</span>
									@php endif; @endphp
								</div>
							</article>
						</div>
					@php endforeach; @endphp
				</div>
			</section>

			<!-- 2. Pantallas de configuración existentes (según permisos) -->
			<section class="dl-seccion" aria-labelledby="cfg-accesos">
				<h2 class="dl-seccion-titulo" id="cfg-accesos"><i class="fa fa-table-cells-large" aria-hidden="true"></i> Pantallas de configuración</h2>
				<div class="row">
					@php foreach ($accesos as $a): @endphp
						<div class="col-xl-3 col-lg-4 col-md-6 d-flex mb-3">
							<a class="card dl-info w-100 text-reset" data-tono="primary" href="{!! base_url($a['ruta']) !!}">
								<div class="card-body">
									<div class="dl-info-cab mb-0">
										<span class="dl-kpi-icono" aria-hidden="true"><i class="{!! html_escape($a['icono']) !!}"></i></span>
										<div><h3 class="dl-info-titulo">{!! html_escape($a['nombre']) !!}</h3><p class="dl-info-sub">{!! html_escape($a['texto']) !!}</p></div>
									</div>
								</div>
							</a>
						</div>
					@php endforeach; @endphp
				</div>
			</section>

			<!-- 3. Ajustes persistentes por grupo (pestañas). Sin el permiso 129, solo lectura -->
			<section class="dl-seccion" aria-labelledby="cfg-ajustes">
				<h2 class="dl-seccion-titulo" id="cfg-ajustes"><i class="fa fa-sliders" aria-hidden="true"></i> Ajustes</h2>
				@php if ($soloLectura): @endphp
					<div class="alert alert-info" role="note"><i class="fa fa-lock" aria-hidden="true"></i> Solo lectura: cambiar los ajustes requiere el permiso «Modificar configuración» (129).</div>
				@php endif; @endphp
				<div class="card">
					<div class="card-body">
						<ul class="nav nav-tabs" role="tablist" id="cfg-pestanas">
							@php $primero = TRUE; foreach ($grupos as $g => $filas): $info = isset($infoGrupos[$g]) ? $infoGrupos[$g] : array(ucfirst($g), 'fa fa-gear', ''); @endphp
								<li class="nav-item"><a class="nav-link{!! $primero ? ' active' : '' !!}" data-toggle="tab" href="#cfg-grupo-{!! html_escape($g) !!}" role="tab" id="cfg-tab-{!! html_escape($g) !!}"
									aria-controls="cfg-grupo-{!! html_escape($g) !!}" aria-selected="{!! $primero ? 'true' : 'false' !!}"><i class="{!! html_escape($info[1]) !!}" aria-hidden="true"></i> {!! html_escape($info[0]) !!}</a></li>
							@php $primero = FALSE; endforeach; @endphp
						</ul>
						<div class="tab-content">
							@php $primero = TRUE; foreach ($grupos as $g => $filas): $info = isset($infoGrupos[$g]) ? $infoGrupos[$g] : array(ucfirst($g), 'fa fa-gear', ''); @endphp
								<div class="tab-pane fade{!! $primero ? ' show active' : '' !!}" id="cfg-grupo-{!! html_escape($g) !!}" role="tabpanel" aria-labelledby="cfg-tab-{!! html_escape($g) !!}">
									<form class="cfg-form pt-3" data-grupo="{!! html_escape($g) !!}" novalidate>
										<p class="text-muted">{!! html_escape($info[2]) !!}</p>
										@php foreach ($filas as $f): $id = 'cfg-'.$f->clave; $ayuda = $id.'-ayuda'; @endphp
											<div class="form-group cfg-ajuste" data-clave="{!! html_escape($f->clave) !!}" data-tipo="{!! html_escape($f->tipo) !!}"
												data-original="{!! html_escape($f->valor) !!}" data-defecto="{!! html_escape($f->valor_defecto) !!}" data-nombre="{!! html_escape($f->nombre) !!}">
												@php if ($f->tipo === 'booleano'): @endphp
													<div class="custom-control custom-switch">
														<input type="checkbox" class="custom-control-input cfg-campo" id="{!! html_escape($id) !!}" aria-describedby="{!! html_escape($ayuda) !!}"{!! $f->valor === '1' ? ' checked' : '' !!}{!! $soloLectura ? ' disabled' : '' !!}>
														<label class="custom-control-label font-weight-bold" for="{!! html_escape($id) !!}">{!! html_escape($f->nombre) !!}</label>
													</div>
												@php else: @endphp
													<label class="font-weight-bold" for="{!! html_escape($id) !!}">{!! html_escape($f->nombre) !!}</label>
													@php if ($f->tipo === 'opcion'): @endphp
														<select class="form-control cfg-campo" id="{!! html_escape($id) !!}" aria-describedby="{!! html_escape($ayuda) !!}"{!! $soloLectura ? ' disabled' : '' !!}>
															@php foreach ($f->opciones as $valor => $etiqueta): @endphp
																<option value="{!! html_escape($valor) !!}"{!! (string) $valor === $f->valor ? ' selected' : '' !!}>{!! html_escape($etiqueta) !!}</option>
															@php endforeach; @endphp
														</select>
													@php elseif ($f->tipo === 'plantilla' || $f->tipo === 'texto'): @endphp
														<textarea class="form-control cfg-campo" id="{!! html_escape($id) !!}" rows="4" maxlength="{!! (int) $f->maximo !!}" aria-describedby="{!! html_escape($ayuda) !!}"{!! $soloLectura ? ' readonly' : '' !!}>{!! html_escape($f->valor) !!}</textarea>
														<div class="d-flex justify-content-between small text-muted mt-1">
															<span>Caracteres: <span class="cfg-contador">{!! mb_strlen($f->valor) !!}</span> de {!! (int) $f->maximo !!} (sin reemplazar las variables)</span>
														</div>
														@php if ($f->tipo === 'plantilla' && $f->variables): @endphp
															<div class="mt-2" role="group" aria-label="Variables: un clic la inserta en el texto">
																<span class="small text-muted mr-1">Insertar:</span>
																@php foreach ($f->variables as $var => $significa): @endphp
																	<button type="button" class="dl-chip cfg-variable mb-1" data-variable="{!! '{'.html_escape($var).'}' !!}" title="{!! html_escape($significa) !!}"{!! $soloLectura ? ' disabled' : '' !!}><code>{!! '{'.html_escape($var).'}' !!}</code></button>
																@php endforeach; @endphp
															</div>
															<div class="cfg-vista-previa mt-2" aria-live="polite" data-clave="{!! html_escape($f->clave) !!}">
																<p class="small font-weight-bold mb-1">Vista previa (contrato de ejemplo, con los datos de este punto)</p>
																<div class="cfg-ejemplos small text-muted">Cargando…</div>
															</div>
														@php endif; @endphp
													@php elseif ($f->tipo === 'entero'): @endphp
														<div class="input-group cfg-entero">
															<input type="number" class="form-control cfg-campo" id="{!! html_escape($id) !!}" value="{!! html_escape($f->valor) !!}" step="1"
																{!! $f->minimo !== NULL ? 'min="'.(int) $f->minimo.'"' : '' !!} {!! $f->maximo !== NULL ? 'max="'.(int) $f->maximo.'"' : '' /* seguro: atributos min/max con (int) */ !!}
																aria-describedby="{!! html_escape($ayuda) !!}" inputmode="numeric"{!! $soloLectura ? ' readonly' : '' !!}>
															@php if ($f->unidad): @endphp<div class="input-group-append"><span class="input-group-text">{!! html_escape($f->unidad) !!}</span></div>@php endif; @endphp
														</div>
													@php else: @endphp
														<input type="text" class="form-control cfg-campo" id="{!! html_escape($id) !!}" value="{!! html_escape($f->valor) !!}" aria-describedby="{!! html_escape($ayuda) !!}"
															{!! $f->tipo === 'lista_enteros' ? 'inputmode="numeric" pattern="[0-9, ]*"' : '' !!}{!! $soloLectura ? ' readonly' : '' !!}>
													@php endif; @endphp
												@php endif; @endphp
												<small class="form-text text-muted" id="{!! html_escape($ayuda) !!}">
													{!! html_escape($f->descripcion) !!}
													@php if ($f->minimo !== NULL && $f->tipo !== 'plantilla'): @endphp Rango: {!! (int) $f->minimo !!} a {!! (int) $f->maximo !!}{!! $f->unidad ? ' '.html_escape($f->unidad) : '' !!}.@php endif; /* seguro: texto fijo + html_escape */ @endphp
													<br>Por defecto: <span class="cfg-defecto">{!! html_escape($f->tipo === 'plantilla' ? 'el texto de siempre' : $legible($f, $f->valor_defecto)) !!}</span>
													@php if ($f->usuario): @endphp · Cambiado por {!! html_escape($f->usuario) !!} el {!! html_escape($f->actualizado) !!}@php endif; @endphp
													@php if ( ! $soloLectura): @endphp
														· <button type="button" class="btn btn-link btn-sm p-0 align-baseline cfg-restablecer"{!! $f->valor === $f->valor_defecto ? ' hidden' : '' !!}>Restablecer</button>
													@php endif; @endphp
												</small>
												<div class="invalid-feedback cfg-error" role="alert"></div>
											</div>
										@php endforeach; @endphp

										@php if ($g === 'impresion' && $negocio): @endphp
											<!-- Datos del negocio que salen impresos: se cambian en Información Punto -->
											<div class="card dl-info mb-3" data-tono="info">
												<div class="card-body">
													<div class="dl-info-cab">
														<span class="dl-kpi-icono" aria-hidden="true"><i class="fa fa-store"></i></span>
														<div><h3 class="dl-info-titulo">Datos del negocio que se imprimen</h3><p class="dl-info-sub">Contratos, facturas, comprobantes y tiquetes POS</p></div>
													</div>
													<ul class="dl-info-lista">
														<li><span>Nombre</span><strong>{!! html_escape($negocio->nombre) !!}</strong></li>
														<li><span>NIT</span><strong>{!! html_escape($negocio->nit) !!}</strong></li>
														<li><span>Dirección</span><strong>{!! html_escape($negocio->direccion) !!}</strong></li>
														<li><span>Teléfono</span><strong>{!! html_escape($negocio->telefono) !!}</strong></li>
														<li><span>Régimen</span><strong>{!! html_escape($negocio->regimen) !!}</strong></li>
														<li><span>Impresora POS</span><strong>{!! html_escape($negocio->impresora_pos ?: '—') !!}</strong></li>
														<li><span>Pie comercial</span><strong>{!! nl2br(html_escape(str_replace('-e-', "\n", (string) $negocio->pie_comercial))) ?: '—' !!}</strong></li>
													</ul>
													@php if ($puedeNegocio): @endphp
														<a class="btn btn-sm btn-secondary" href="{!! base_url('negocio') !!}"><i class="fa fa-pen" aria-hidden="true"></i> Cambiar en Información Punto</a>
													@php endif; @endphp
												</div>
											</div>
										@php endif; @endphp
										@php if ($g === 'avisos' && ! $integraciones): @endphp
											<div class="alert alert-info small" role="note"><i class="fa fa-plug-circle-xmark" aria-hidden="true"></i>
												Envío de mensajes apagado en este equipo (INTEGRACIONES_EXTERNAS=0): el texto se usa en Pre-vencimientos › Preparar aviso para copiarlo; el ciclo automático queda configurado para cuando se active.</div>
										@php endif; @endphp

										@php if ( ! $soloLectura && $migrada): @endphp
											<div class="form-row align-items-end border-top pt-3">
												<div class="col-md-8 mb-2">
													<label for="cfg-motivo-{!! html_escape($g) !!}">Motivo del cambio <span class="text-muted">(opcional, queda en el historial)</span></label>
													<input type="text" class="form-control cfg-motivo" id="cfg-motivo-{!! html_escape($g) !!}" maxlength="200" placeholder="Ej.: política nueva de la gerencia">
												</div>
												<div class="col-md-4 mb-2 text-md-right">
													<button type="submit" class="btn btn-primary cfg-guardar" disabled><i class="fa fa-floppy-disk" aria-hidden="true"></i> Guardar {!! html_escape(mb_strtolower($info[0])) !!}</button>
												</div>
											</div>
										@php endif; @endphp
									</form>
								</div>
							@php $primero = FALSE; endforeach; @endphp
						</div>
					</div>
				</div>
			</section>

			<!-- 4. Parámetros de vencidos y remate (dipei.parametros_vencidos): reglas por tipo de contrato -->
			<section class="dl-seccion" aria-labelledby="cfg-vencidos">
				<h2 class="dl-seccion-titulo" id="cfg-vencidos"><i class="fa fa-gavel" aria-hidden="true"></i> Parámetros de vencidos y remate</h2>
				<div class="card">
					<div class="card-body">
						<p class="text-muted">Cada regla dice qué contratos vencidos entran al <strong>Proceso de Remate</strong> (y a los informes y mensajes de vencidos):
							los que pagaron entre <em>desde</em> y <em>hasta</em> meses en prórrogas y ya deben al menos los <em>meses vencidos</em> indicados.
							Sin reglas activas de un tipo, sus contratos nunca entran al remate. Los rangos de un mismo tipo no pueden cruzarse.</p>
						<div class="table-responsive">
							<table class="table table-hover table-sm w-100" id="cfg-tabla-vencidos">
								<thead><tr><th>Tipo</th><th>Meses pagados</th><th>Al remate desde</th><th>Contratos hoy</th><th>Estado</th>@php if ($puedeModificar): @endphp<th><span class="sr-only">Acciones</span></th>@php endif; @endphp</tr></thead>
								<tbody>
									@php if ( ! $vencidos): @endphp
										<tr><td colspan="6" class="text-center text-muted"><i class="fa fa-triangle-exclamation" aria-hidden="true"></i> No hay reglas: Proceso de Remate responde «No hay contratos vencidos». Agregue al menos una por tipo.</td></tr>
									@php endif; @endphp
									@php foreach ($vencidos as $v): $activa = $v->parametro_activo === 't'; @endphp
										<tr data-id="{!! (int) $v->parametro_id !!}" data-tipo="{!! (int) $v->tipo_compra !!}" data-desde="{!! (int) $v->parametro_desde !!}"
											data-hasta="{!! html_escape($v->parametro_hasta) !!}" data-meses="{!! (int) $v->parametro_meses !!}" data-activo="{!! $activa ? '1' : '0' !!}">
											<td>{!! html_escape($tiposVencidos[(int) $v->tipo_compra]) !!}</td>
											<td>{!! (int) $v->parametro_desde !!} a {!! $v->parametro_hasta === NULL ? '<span class="text-danger">sin «hasta»</span>' : (int) $v->parametro_hasta /* seguro: HTML fijo o (int) */ !!}</td>
											<td>{!! (int) $v->parametro_meses !!} {!! (int) $v->parametro_meses === 1 ? 'mes vencido' : 'meses vencidos' !!}</td>
											<td>{!! isset($vencidosHoy[(int) $v->parametro_id]) ? pesos($vencidosHoy[(int) $v->parametro_id]) : '—' !!}</td>
											<td><span class="badge badge-{!! $activa ? 'success' : 'secondary' !!}">{!! $activa ? 'Activa' : 'Inactiva' !!}</span></td>
											@php if ($puedeModificar): @endphp
												<td class="text-nowrap text-right">
													<button type="button" class="btn btn-sm btn-secondary cfg-venc-editar"><i class="fa fa-pen" aria-hidden="true"></i> Editar</button>
													<button type="button" class="btn btn-sm btn-secondary cfg-venc-activo" data-activo="{!! $activa ? '0' : '1' !!}">{!! $activa ? 'Desactivar' : 'Activar' !!}</button>
												</td>
											@php endif; @endphp
										</tr>
									@php endforeach; @endphp
								</tbody>
							</table>
						</div>
						<p class="small text-muted">«Contratos hoy»: cuántos enviaría la regla al Proceso de Remate con la fecha de trabajo (todos los grupos de artículos).</p>
						@php if ($puedeModificar && $migrada): @endphp
							<form id="cfg-form-vencidos" class="border-top pt-3" novalidate>
								<input type="hidden" id="cfg-venc-id" value="0">
								<h3 class="h6" id="cfg-venc-titulo">Agregar regla</h3>
								<div class="form-row align-items-end">
									<div class="col-md-3 mb-2"><label for="cfg-venc-tipo">Tipo de contrato</label>
										<select class="form-control" id="cfg-venc-tipo">@php foreach ($tiposVencidos as $t => $n): @endphp<option value="{!! html_escape($t) !!}">{!! html_escape($n) !!}</option>@php endforeach; @endphp</select></div>
									<div class="col-6 col-md-2 mb-2"><label for="cfg-venc-desde">Pagados desde</label>
										<input type="number" class="form-control" id="cfg-venc-desde" min="0" max="999" step="1" value="0" inputmode="numeric"></div>
									<div class="col-6 col-md-2 mb-2"><label for="cfg-venc-hasta">Pagados hasta</label>
										<input type="number" class="form-control" id="cfg-venc-hasta" min="0" max="999" step="1" value="999" inputmode="numeric"></div>
									<div class="col-md-2 mb-2"><label for="cfg-venc-meses">Meses vencidos</label>
										<input type="number" class="form-control" id="cfg-venc-meses" min="1" max="120" step="1" value="3" inputmode="numeric"></div>
									<div class="col-md-3 mb-2 text-md-right">
										<button type="button" class="btn btn-secondary" id="cfg-venc-cancelar" hidden>Cancelar</button>
										<button type="submit" class="btn btn-primary" id="cfg-venc-guardar"><i class="fa fa-floppy-disk" aria-hidden="true"></i> Guardar regla</button>
									</div>
								</div>
							</form>
						@php endif; @endphp
					</div>
				</div>
			</section>

			<!-- 4b. Conceptos de remate (dipei.remate_concepto): se eligen al decidir SÍ / NO / Aplazar -->
			@php if ($conceptosRemate || $puedeModificar): @endphp
			<section class="dl-seccion" aria-labelledby="cfg-conceptos">
				<h2 class="dl-seccion-titulo" id="cfg-conceptos"><i class="fa fa-tags" aria-hidden="true"></i> Conceptos de remate</h2>
				<div class="card">
					<div class="card-body">
						<p class="text-muted">Lista que aparece al decidir el remate de un contrato (SÍ, NO o Aplazar). El concepto queda en la decisión y en
							su historial. Desactivar un concepto lo quita de la lista sin cambiar las decisiones que ya lo usan.</p>
						<div class="table-responsive">
							<table class="table table-hover table-sm w-100" id="cfg-tabla-conceptos">
								<thead><tr><th>Concepto</th><th>Orden</th><th>Decisiones</th><th>Estado</th>@php if ($puedeModificar): @endphp<th><span class="sr-only">Acciones</span></th>@php endif; @endphp</tr></thead>
								<tbody>
									@php if ( ! $conceptosRemate): @endphp
										<tr><td colspan="5" class="text-center text-muted">No hay conceptos: el motivo de la decisión es solo texto libre.</td></tr>
									@php endif; @endphp
									@php foreach ($conceptosRemate as $c): $activo = $c->activo === 't'; @endphp
										<tr data-id="{!! (int) $c->concepto_id !!}" data-nombre="{!! html_escape($c->nombre) !!}" data-orden="{!! (int) $c->orden !!}">
											<td>{!! html_escape($c->nombre) !!}</td>
											<td>{!! (int) $c->orden !!}</td>
											<td>{!! pesos((int) $c->usos) !!}</td>
											<td><span class="badge badge-{!! $activo ? 'success' : 'secondary' !!}">{!! $activo ? 'Activo' : 'Inactivo' !!}</span></td>
											@php if ($puedeModificar): @endphp
												<td class="text-nowrap text-right">
													<button type="button" class="btn btn-sm btn-secondary cfg-conc-editar"><i class="fa fa-pen" aria-hidden="true"></i> Editar</button>
													<button type="button" class="btn btn-sm btn-secondary cfg-conc-activo" data-activo="{!! $activo ? '0' : '1' !!}">{!! $activo ? 'Desactivar' : 'Activar' !!}</button>
												</td>
											@php endif; @endphp
										</tr>
									@php endforeach; @endphp
								</tbody>
							</table>
						</div>
						@php if ($puedeModificar): @endphp
							<form id="cfg-form-conceptos" class="border-top pt-3" novalidate>
								<input type="hidden" id="cfg-conc-id" value="0">
								<h3 class="h6" id="cfg-conc-titulo">Agregar concepto</h3>
								<div class="form-row align-items-end">
									<div class="col-md-6 mb-2"><label for="cfg-conc-nombre">Concepto</label>
										<input type="text" class="form-control" id="cfg-conc-nombre" maxlength="80" required></div>
									<div class="col-md-2 mb-2"><label for="cfg-conc-orden">Orden</label>
										<input type="number" class="form-control" id="cfg-conc-orden" min="0" max="999" step="1" value="10" inputmode="numeric"></div>
									<div class="col-md-4 mb-2 text-md-right">
										<button type="button" class="btn btn-secondary" id="cfg-conc-cancelar" hidden>Cancelar</button>
										<button type="submit" class="btn btn-primary" id="cfg-conc-guardar"><i class="fa fa-floppy-disk" aria-hidden="true"></i> Guardar concepto</button>
									</div>
								</div>
							</form>
						@php endif; @endphp
					</div>
				</div>
			</section>
			@php endif; @endphp

			<!-- 5. Historial de cambios de los ajustes -->
			<section class="dl-seccion" aria-labelledby="cfg-historial">
				<h2 class="dl-seccion-titulo" id="cfg-historial"><i class="fa fa-clock-rotate-left" aria-hidden="true"></i> Historial de cambios</h2>
				<div class="card">
					<div class="card-body">
						@php if ( ! $historial): @endphp
							<p class="dl-vacio text-muted mb-0"><i class="fa fa-inbox" aria-hidden="true"></i> Todavía no se ha cambiado ningún ajuste: el sistema funciona con los valores de siempre.</p>
						@php else: @endphp
							<div class="table-responsive">
								<table class="table table-hover table-sm w-100" id="cfg-tabla-historial">
									<thead><tr><th>Fecha</th><th>Ajuste</th><th>Antes</th><th>Después</th><th>Usuario</th><th>Motivo</th></tr></thead>
									<tbody>
										@php foreach ($historial as $h): @endphp
											<tr>
												<td class="text-nowrap">{!! html_escape($h->fecha) !!}</td>
												<td>{!! html_escape($h->nombre) !!}</td>
												<td><small>{!! html_escape(mb_strimwidth((string) $h->valor_antes, 0, 90, '…')) !!}</small></td>
												<td><small>{!! html_escape(mb_strimwidth((string) $h->valor_despues, 0, 90, '…')) !!}</small></td>
												<td>{!! html_escape($h->usuario) !!}<br><small class="text-muted">{!! html_escape($h->ip) !!}</small></td>
												<td><small>{!! html_escape($h->motivo) !!}</small></td>
											</tr>
										@php endforeach; @endphp
									</tbody>
								</table>
							</div>
						@php endif; @endphp
						@php if ($puedeEventos): @endphp
							<a class="btn btn-sm btn-secondary mt-2" href="{!! base_url('eventos') !!}"><i class="fa fa-magnifying-glass" aria-hidden="true"></i> Ver también en Eventos</a>
						@php endif; @endphp
					</div>
				</div>
			</section>
		</div>
	</section>

@endsection

@section('scripts')
@include('sistema.configuracion_script')
@endsection
