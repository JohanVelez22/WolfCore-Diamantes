@extends('layouts.ci')

{{-- movimientos/V_Cierre_Caja (Proyectodiamantes 3.9.0), convertida literal. --}}
@section('contenido')
@php /*
 * Movimientos de Caja > Cierre de Caja (permiso 106). Datos: C_CierreCaja::index
 * ($fecha, $fechaMin, $fechaMax, $resumen de M_CierreCaja::resumen, $cierre activo o NULL,
 * $pendientes = días sin cerrar, $historial de 30 días, $denominaciones, $puedeReabrir = permiso 108).
 * Componentes de la skin: dl-seccion, dl-kpi, tarjetas y tablas (docs/DISENO.md).
 */
$pesos = function ($v) { return '$ '.pesos((float) $v); };
$kpi = function ($id, $tono, $icono, $titulo, $valor, $pie = '') {
	return '<div class="col-6 col-lg-4 col-xl-2 d-flex"><article class="dl-kpi dl-kpi-listo" data-tono="'.$tono.'" aria-labelledby="cc-'.$id.'-t">'
		.'<span class="dl-kpi-icono" aria-hidden="true"><i class="'.$icono.'"></i></span>'
		.'<div class="dl-kpi-cuerpo"><h3 class="dl-kpi-titulo" id="cc-'.$id.'-t">'.$titulo.'</h3>'
		.'<p class="dl-kpi-valor" id="cc-'.$id.'">'.$valor.'</p><p class="dl-kpi-pie">'.$pie.'</p></div></article></div>';
};
$r = $resumen;
$cambio = $cierre ? round((float) $r['saldo_sistema'] - (float) $cierre->cierre_saldo_sistema) : 0; @endphp
<section class="section-container">
	<div class="content-wrapper dl-tablero">
		<div class="content-heading">
			<div>
				Cierre de Caja <i class="fa fa-cash-register"></i>
				<small>Arqueo del efectivo al final del día</small>
			</div>
		</div>
		<div class="container-fluid">
@include('movimientos.cuentas_sedes.aviso')
			<form class="form-inline mb-3" method="get" action="{!! base_url('cierre_caja') !!}" id="formFechaCierre">
				<label class="mr-2" for="ccFecha">Día</label>
				<input type="date" class="form-control mr-2" id="ccFecha" name="fecha" value="{!! html_escape($fecha) !!}" min="{!! html_escape($fechaMin) !!}" max="{!! html_escape($fechaMax) !!}">
				<button type="submit" class="btn btn-primary"><i class="fa fa-calendar-check"></i> Ver día</button>
				@php if ($cierre): @endphp
					<span class="badge badge-success ml-3" id="ccEstado"><i class="fa fa-lock"></i> Cerrado por {!! html_escape($cierre->usuario) !!} · {!! html_escape(substr($cierre->cierre_creado, 0, 16)) !!}</span>
				@php else: @endphp
					<span class="badge badge-warning ml-3" id="ccEstado"><i class="fa fa-lock-open"></i> Sin cerrar</span>
				@php endif; @endphp
			</form>

			<section class="dl-seccion" aria-labelledby="ccSistema">
				<h2 class="dl-seccion-titulo" id="ccSistema"><i class="fa fa-calculator" aria-hidden="true"></i> Según el sistema · {!! html_escape($fecha) !!}</h2>
				<div class="row dl-kpis">
					{!! $kpi('inicial', 'inverse', 'fa fa-flag', 'Saldo inicial', $pesos($r['saldo_inicial']), 'Al empezar el día') !!}
					{!! $kpi('ingresos', 'success', 'fa fa-arrow-down', 'Ingresos', $pesos($r['ingresos']), $r['operaciones'].' registros de caja') !!}
					{!! $kpi('egresos', 'danger', 'fa fa-arrow-up', 'Egresos', $pesos($r['egresos'])) !!}
					{!! $kpi('saldo', 'primary', 'fa fa-scale-balanced', 'Saldo del sistema', $pesos($r['saldo_sistema']), 'Menores '.$pesos($r['menores']).' · Mayores '.$pesos($r['mayores']).' (neto del día)') !!}
					{!! $kpi('otros', 'info', 'fa fa-building-columns', 'Por banco', $pesos($r['no_efectivo']), 'Transferencias, consignaciones y tarjetas: no están en el cajón') !!}
					{!! $kpi('esperado', 'warning', 'fa fa-money-bill-wave', 'Efectivo esperado', $pesos($r['efectivo_esperado'])) !!}
				</div>
			</section>

@include('movimientos.cuentas_sedes.cierre')
			<div class="row">
				<div class="col-xl-7">
					@php if ($cierre): @endphp
						<div class="card mb-3" id="ccCerrado">
							<div class="card-header"><i class="fa fa-lock"></i> Caja cerrada · No. {!! (int) $cierre->cierre_id !!}</div>
							<div class="card-body">
								@if ($aprobacion = $aprobaciones[(int) $cierre->cierre_id] ?? null)
									<div class="alert alert-{{ $aprobacion->peticion_estado === 'aprobada' ? 'success' : 'warning' }}" id="ccAprobacion" role="status">
										@if ($aprobacion->peticion_estado === 'aprobada')
											<i class="fa fa-circle-check" aria-hidden="true"></i> Diferencia aprobada por <strong>{{ $aprobacion->resuelve }}</strong> el {{ $aprobacion->resuelta }}. {{ $aprobacion->peticion_respuesta }}
										@else
											<i class="fa fa-hourglass-half" aria-hidden="true"></i> <strong>Pendiente de aprobación.</strong> La diferencia la debe aprobar un administrador (petición N.º {{ $aprobacion->peticion_id }}).
											@if ($esAdministrador)
												<a class="alert-link" href="{!! base_url('peticiones') !!}">Revisar en Peticiones</a>
											@endif
										@endif
									</div>
								@endif
								@php if (abs($cambio) >= 1): @endphp
									<div class="alert alert-danger" id="ccCambio">
										<i class="fa fa-triangle-exclamation"></i>
										Después del cierre se registraron o anularon operaciones con esta fecha: el saldo del sistema pasó de
										<strong>{!! $pesos($cierre->cierre_saldo_sistema) !!}</strong> a <strong>{!! $pesos($r['saldo_sistema']) !!}</strong>
										({!! $cambio > 0 ? '+' : '−' !!}{!! $pesos(abs($cambio)) !!}).
									</div>
								@php endif; @endphp
								<table class="table table-sm mb-3">
									<tbody>
										<tr><th>Saldo del sistema al cerrar</th><td class="text-right">{!! $pesos($cierre->cierre_saldo_sistema) !!}</td></tr>
										<tr><th>Efectivo esperado</th><td class="text-right">{!! $pesos($cierre->cierre_efectivo_esperado) !!}</td></tr>
										<tr><th>Efectivo contado</th><td class="text-right">{!! $pesos($cierre->cierre_efectivo_contado) !!}</td></tr>
										<tr><th>Diferencia</th><td class="text-right" id="ccDiferenciaGuardada">
											@php $dif = (float) $cierre->cierre_diferencia; @endphp
											<span class="badge badge-{!! abs($dif) < 1 ? 'success' : ($dif > 0 ? 'info' : 'danger') !!}">{!! abs($dif) < 1 ? 'Cuadrada' : ($dif > 0 ? 'Sobrante' : 'Faltante') !!}</span>
											{!! $pesos($dif) !!}</td></tr>
										@php if ($cierre->cierre_observacion): @endphp
											<tr><th>Observación</th><td>{!! html_escape($cierre->cierre_observacion) !!}</td></tr>
										@php endif; @endphp
									</tbody>
								</table>
								<a class="btn btn-secondary" href="{!! base_url('cierre_caja_imprimir?id='.(int) $cierre->cierre_id) !!}" target="_blank" rel="noopener" id="ccImprimir"><i class="fa fa-print"></i> Imprimir comprobante</a>
								@php if ($puedeReabrir): @endphp
									<button type="button" class="btn btn-warning" id="btnReabrir" data-id="{!! (int) $cierre->cierre_id !!}"><i class="fa fa-lock-open"></i> Reabrir</button>
								@php endif; @endphp
							</div>
						</div>
					@php else: @endphp
						@php if ( ! empty($sinFotos)): @endphp
							<div class="alert alert-warning" role="alert" id="ccSinFotos">
								<i class="fa fa-camera"></i> <b>{!! count($sinFotos) !!} compra(s) del día sin sus fotos.</b>
								La caja no se puede cerrar hasta subirlas (o con la autorización de un administrador).
								<ul class="mb-0 mt-1">
									@php foreach ($sinFotos as $c): @endphp
										<li>Contrato <b>{!! html_escape($c['contrato']) !!}</b> ({!! html_escape($c['tipo']) !!}): {!! (int) $c['fotos'] !!} foto(s) ·
											<a href="{!! base_url('subir_imagenes?idCompra='.(int) $c['id']) !!}" target="_blank" rel="noopener">Subir fotos</a></li>
									@php endforeach; @endphp
								</ul>
							</div>
						@php endif; @endphp
						<form id="formArqueo" autocomplete="off">
							<input type="hidden" name="fecha" value="{!! html_escape($fecha) !!}">
							<div class="card mb-3">
								<div class="card-header"><i class="fa fa-coins"></i> Arqueo: cuente el efectivo de la caja</div>
								<div class="card-body">
									<div class="table-responsive">
										<table class="table table-sm" id="tablaArqueo">
											<thead><tr><th>Denominación</th><th>Cantidad</th><th class="text-right">Subtotal</th></tr></thead>
											<tbody>
												@php foreach ($denominaciones as $clave => $valor): @endphp
													<tr>
														<td><label class="mb-0" for="cc_{!! html_escape($clave) !!}">{!! $clave[0] === 'b' ? 'Billete' : 'Moneda' !!} {!! $pesos($valor) !!}</label></td>
														<td><input type="number" min="0" max="100000" step="1" class="form-control form-control-sm cc-cantidad" id="cc_{!! html_escape($clave) !!}" name="{!! html_escape($clave) !!}" data-valor="{!! (int) $valor !!}" inputmode="numeric"></td>
														<td class="text-right cc-subtotal">$ 0</td>
													</tr>
												@php endforeach; @endphp
												<tr>
													<td><label class="mb-0" for="ccOtros">Otros en caja (vales, cheques)</label></td>
													<td colspan="2"><input type="text" class="form-control form-control-sm" id="ccOtros" name="otros" inputmode="numeric" placeholder="$ 0"></td>
												</tr>
											</tbody>
											<tfoot>
												<tr><th>Efectivo contado</th><th></th><th class="text-right" id="ccContado">$ 0</th></tr>
												<tr><th>Efectivo esperado</th><th></th><th class="text-right" data-esperado="{!! round($r['efectivo_esperado']) !!}" id="ccEsperado">{!! $pesos($r['efectivo_esperado']) !!}</th></tr>
												<tr><th>Diferencia</th><th></th><th class="text-right" id="ccDiferencia">—</th></tr>
											</tfoot>
										</table>
									</div>
									<div class="form-group">
										<label for="ccObservacion">Observación <small class="text-muted" id="ccObsAyuda">(obligatoria si hay diferencia: mínimo 10 caracteres)</small></label>
										<textarea class="form-control" id="ccObservacion" name="observacion" rows="2" maxlength="300" aria-describedby="ccObsAyuda ccObsEstado"></textarea>
										{{-- WCD-UX-001: aviso en vivo del mínimo de 10 caracteres cuando el arqueo no cuadra (pedido del dueño, 2026-12-22). --}}
										<small class="form-text d-none" id="ccObsEstado" aria-live="polite"></small>
										@if ($apruebaDiferencias)
											<small class="form-text text-muted">Si hay diferencia, el cierre queda pendiente hasta que un administrador la apruebe.</small>
										@endif
									</div>
								</div>
								<div class="card-footer">
									<button type="submit" class="btn btn-success" id="btnCerrarCaja"><i class="fa fa-lock"></i> Cerrar caja del {!! html_escape($fecha) !!}</button>
								</div>
							</div>
						</form>
					@php endif; @endphp
				</div>
				<div class="col-xl-5">
					<div class="card mb-3">
						<div class="card-header"><i class="fa fa-list-ul"></i> Movimiento del día por operación</div>
						<div class="card-body">
							<div class="table-responsive">
								<table class="table table-sm mb-0">
									<thead><tr><th>Operación</th><th class="text-right">Ingresos</th><th class="text-right">Por banco</th><th class="text-right">Egresos</th><th class="text-right">#</th></tr></thead>
									<tbody>
										@php if ( ! $r['detalle']): @endphp
											<tr><td colspan="5" class="text-center text-muted">Sin operaciones de caja este día.</td></tr>
										@php endif; @endphp
										@php foreach ($r['detalle'] as $d): @endphp
											<tr><td>{!! html_escape($d->tipo) !!}</td><td class="text-right">{!! $pesos($d->ingresos) !!}</td><td class="text-right">{!! $pesos($d->banco) !!}</td><td class="text-right">{!! $pesos($d->egresos) !!}</td><td class="text-right">{!! (int) $d->cantidad !!}</td></tr>
										@php endforeach; @endphp
									</tbody>
								</table>
							</div>
						</div>
					</div>
					<div class="card mb-3">
						<div class="card-header"><i class="fa fa-calendar-xmark"></i> Días con caja sin cerrar (15 días)</div>
						<div class="card-body" id="ccPendientes">
							@php if ( ! $pendientes): @endphp
								<p class="text-muted mb-0">¡Todo al día!</p>
							@php else: @endphp
								<ul class="list-unstyled mb-0">
									@php foreach ($pendientes as $p): @endphp
										<li class="mb-1"><a href="{!! base_url('cierre_caja?fecha='.$p->fecha) !!}">{!! html_escape($p->fecha) !!}</a>
											<small class="text-muted">· {!! (int) $p->operaciones !!} registros · neto {!! $pesos($p->neto) !!}</small></li>
									@php endforeach; @endphp
								</ul>
							@php endif; @endphp
						</div>
					</div>
				</div>
			</div>

			<div class="card mb-3">
				<div class="card-header"><i class="fa fa-clock-rotate-left"></i> Cierres de los últimos 30 días</div>
				<div class="card-body">
					<div class="table-responsive">
						<table class="table table-sm table-hover mb-0" id="tablaCierres">
							<thead><tr><th>Día</th><th>Cerró</th><th class="text-right">Esperado</th><th class="text-right">Contado</th><th class="text-right">Diferencia</th><th>Estado</th><th></th></tr></thead>
							<tbody>
								@php if ( ! $historial): @endphp
									<tr><td colspan="7" class="text-center text-muted">Aún no hay cierres.</td></tr>
								@php endif; @endphp
								@php foreach ($historial as $h):
									$activo = $h->cierre_activo === 't' || $h->cierre_activo === TRUE;
									$cambiado = $activo && abs((float) $h->saldo_actual - (float) $h->cierre_saldo_sistema) >= 1; @endphp
									<tr>
										<td><a href="{!! base_url('cierre_caja?fecha='.$h->cierre_fecha) !!}">{!! html_escape($h->cierre_fecha) !!}</a></td>
										<td>{!! html_escape($h->usuario) !!}<br><small class="text-muted">{!! html_escape(substr($h->cierre_creado, 0, 16)) !!}</small></td>
										<td class="text-right">{!! $pesos($h->cierre_efectivo_esperado) !!}</td>
										<td class="text-right">{!! $pesos($h->cierre_efectivo_contado) !!}</td>
										<td class="text-right {!! abs((float) $h->cierre_diferencia) >= 1 ? 'text-danger' : '' !!}">{!! $pesos($h->cierre_diferencia) !!}</td>
										<td>
											@php if ( ! $activo): @endphp
												<span class="badge badge-secondary" title="{!! html_escape($h->cierre_motivo_reabre) !!}">Reabierto por {!! html_escape($h->usuario_reabre) !!}</span>
											@php elseif ($cambiado): @endphp
												<span class="badge badge-danger">Cambió después del cierre</span>
											@php elseif (($aprobaciones[(int) $h->cierre_id]->peticion_estado ?? '') === 'pendiente'): @endphp
												<span class="badge badge-warning">Pendiente de aprobación</span>
											@php else: @endphp
												<span class="badge badge-success">Cerrado</span>
											@php endif; @endphp
										</td>
										<td><a class="btn btn-sm btn-secondary" href="{!! base_url('cierre_caja_imprimir?id='.(int) $h->cierre_id) !!}" target="_blank" rel="noopener" aria-label="Imprimir"><i class="fa fa-print"></i></a></td>
									</tr>
								@php endforeach; @endphp
							</tbody>
						</table>
					</div>
				</div>
			</div>
		</div>
	</div>
</section>

@endsection

@section('scripts')
@include('movimientos.cierre_script')
@endsection
