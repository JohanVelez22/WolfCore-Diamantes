{{-- C_FichaCliente (referencia): clientes/V_Ficha_Cliente dentro del marco de CodeIgniter (sin modal de negocio ni scripts, como el original) --}}
@extends('layouts.ci')

@section('contenido')
@php /*
 * Consultas > Ficha del Cliente (permiso 107). Datos: C_FichaCliente::index ($cedula, $persona o NULL,
 * $enlaces = rutas de Consulta permitidas por tipo y, con cliente, $totales y las listas de M_FichaCliente).
 * Componentes de la skin: dl-seccion, dl-kpi, pestañas y tablas (docs/DISENO.md).
 */
$pesos = function ($v) { return '$ '.pesos((float) $v); };
$si = function ($v) { return $v === TRUE || $v === 't'; };
$tipos = array(1 => 'Restricción', 3 => 'Mayor', 4 => 'Vehículo', 2 => 'Directa', 5 => 'Directa M');
$tiposRetiro = array('C' => 'Retroventa', 'V' => 'Compra (venta)', 'R' => 'Remate', 'D' => 'Retiro de vencido', 'M' => 'Retiro de vencido', 'B' => 'Otro');
$contrato = function ($numero, $tipo) use ($enlaces) {
	return isset($enlaces[(int) $tipo])
		? '<a href="'.base_url($enlaces[(int) $tipo].'?numero='.rawurlencode($numero)).'">'.html_escape($numero).'</a>'
		: html_escape($numero);
};
$kpi = function ($tono, $icono, $titulo, $valor, $pie = '') {
	return '<div class="col-6 col-lg-4 col-xl-2 d-flex"><article class="dl-kpi dl-kpi-listo" data-tono="'.$tono.'">'
		.'<span class="dl-kpi-icono" aria-hidden="true"><i class="'.$icono.'"></i></span>'
		.'<div class="dl-kpi-cuerpo"><h3 class="dl-kpi-titulo">'.$titulo.'</h3>'
		.'<p class="dl-kpi-valor">'.$valor.'</p><p class="dl-kpi-pie">'.$pie.'</p></div></article></div>';
};
$vacio = function ($cols) { return '<tr><td colspan="'.$cols.'" class="text-center text-muted">Sin registros.</td></tr>'; }; @endphp
<section class="section-container">
	<div class="content-wrapper dl-tablero">
		<div class="content-heading">
			<div>
				Ficha del Cliente <i class="fa fa-id-badge"></i>
				<small>Historial completo del cliente en este punto</small>
			</div>
		</div>
		<div class="container-fluid">
			<form class="form-inline mb-3" method="get" action="{!! base_url('ficha_cliente') !!}">
				<label class="mr-2" for="fichaCedula">Documento</label>
				<input type="text" class="form-control mr-2" id="fichaCedula" name="cedula" value="{!! html_escape($cedula) !!}" maxlength="20" required autofocus>
				<button type="submit" class="btn btn-primary"><i class="fa fa-search"></i> Ver ficha</button>
				<small class="text-muted ml-3">También con <kbd>Ctrl</kbd>+<kbd>K</kbd> por nombre.</small>
			</form>

			@if ($cedula !== '' && ! $persona)
				<div class="alert alert-warning" id="fichaNoExiste"><i class="fa fa-circle-exclamation"></i> No hay un cliente con el documento {!! html_escape($cedula) !!}.</div>
			@endif

			@if ($persona) @php $t = $totales; @endphp
				<div class="card mb-3" id="fichaDatos">
					<div class="card-body">
						<h3 class="mb-1">{!! html_escape(trim($persona->persona_nombre.' '.$persona->persona_apellido)) !!}</h3>
						<p class="mb-0 text-muted">
							Doc. <strong>{!! html_escape($persona->persona_cedula) !!}</strong>
							· Tel. {!! html_escape($persona->persona_telefono) !!}
							@if ($persona->persona_email) · {!! html_escape($persona->persona_email) !!}@endif
							<br>{!! html_escape($persona->persona_direccion) !!} {!! html_escape($persona->ciudad) !!}
							@if ($t->cliente_desde) · Cliente desde {!! html_escape($t->cliente_desde) !!}@endif
						</p>
					</div>
				</div>

				<section class="dl-seccion" aria-label="Totales">
					<div class="row dl-kpis">
						{!! $kpi('primary', 'fa fa-file-contract', 'Contratos vigentes', (int) $t->vigentes, 'Capital '.$pesos($t->capital_vigente)) !!}
						{!! $kpi('inverse', 'fa fa-box-archive', 'Contratos históricos', (int) $t->contratos, 'Prestado '.$pesos($t->prestado)) !!}
						{!! $kpi('success', 'fa fa-rotate', 'Renovaciones', (int) $t->renovaciones, 'Pagado '.$pesos($t->valor_renovaciones)) !!}
						{!! $kpi('info', 'fa fa-hand-holding-dollar', 'Retiros', (int) $t->retiros, (int) $t->en_remate > 0 ? (int) $t->en_remate.' en remate' : '') !!}
						{!! $kpi('purple', 'fa fa-bag-shopping', 'Compras en almacén', (int) $t->compras, $pesos($t->valor_compras)) !!}
						{!! $kpi('warning', 'fa fa-clock', 'Separados activos', (int) $t->separados, 'Saldo '.$pesos($t->saldo_separados)) !!}
					</div>
				</section>

				<ul class="nav nav-tabs" role="tablist">
					<li class="nav-item"><a class="nav-link active" data-toggle="tab" href="#fichaContratos" role="tab">Contratos ({!! count($contratos) !!})</a></li>
					<li class="nav-item"><a class="nav-link" data-toggle="tab" href="#fichaRenovaciones" role="tab">Renovaciones ({!! count($renovaciones) !!})</a></li>
					<li class="nav-item"><a class="nav-link" data-toggle="tab" href="#fichaRetiros" role="tab">Retiros y compras ({!! count($retiros) !!})</a></li>
					<li class="nav-item"><a class="nav-link" data-toggle="tab" href="#fichaSeparados" role="tab">Separados ({!! count($separados) !!})</a></li>
					<li class="nav-item"><a class="nav-link" data-toggle="tab" href="#fichaFacturas" role="tab">Facturas ({!! count($facturas) !!})</a></li>
					<li class="nav-item"><a class="nav-link" data-toggle="tab" href="#fichaMovimientos" role="tab">Movimientos de caja ({!! count($movimientos) !!})</a></li>
				</ul>
				<div class="tab-content card mb-3">
					<div class="tab-pane fade show active card-body" id="fichaContratos" role="tabpanel">
						<div class="table-responsive"><table class="table table-sm table-hover">
							<thead><tr><th>Contrato</th><th>Tipo</th><th>Estado</th><th>Fecha</th><th>Vence</th><th class="text-right">Valor</th><th class="text-right">Renovado</th><th>Artículos</th></tr></thead>
							<tbody>
								@php if ( ! $contratos) echo $vacio(8); @endphp
								@foreach ($contratos as $c)
									<tr>
										<td>{!! $contrato($c->compra_compra, $c->fk_tipo_compra) !!}</td>
										<td>{!! html_escape($tipos[(int) $c->fk_tipo_compra]) !!}</td>
										<td><span class="badge badge-{!! ! $si($c->compra_estado) ? 'secondary' : ((int) $c->fk_estado_compra === 1 ? 'success' : ((int) $c->fk_estado_compra === 8 ? 'danger' : 'info')) !!}">{!! html_escape($si($c->compra_estado) ? $c->estado : 'ANULADA');/* seguro: elige entre clases fijas */ !!}</span></td>
										<td>{!! html_escape($c->compra_fechaco) !!}</td>
										<td>{!! html_escape($c->compra_fecvenci) !!}</td>
										<td class="text-right">{!! $pesos($c->compra_valactual) !!}</td>
										<td class="text-right">{!! $pesos($c->compra_valpro) !!}</td>
										<td><small>{!! html_escape($c->descripcion) !!}</small></td>
									</tr>
								@endforeach
							</tbody>
						</table></div>
					</div>
					<div class="tab-pane fade card-body" id="fichaRenovaciones" role="tabpanel">
						<div class="table-responsive"><table class="table table-sm table-hover">
							<thead><tr><th>Fecha</th><th>Contrato</th><th class="text-right">Valor</th><th>Meses</th><th>Nuevo vencimiento</th><th>Factura</th><th>Estado</th></tr></thead>
							<tbody>
								@php if ( ! $renovaciones) echo $vacio(7); @endphp
								@foreach ($renovaciones as $r)
									<tr>
										<td>{!! html_escape($r->prorroga_fecha) !!}</td>
										<td>{!! $contrato($r->compra_compra, $r->fk_tipo_compra) !!}</td>
										<td class="text-right">{!! $pesos($r->prorroga_valor) !!}</td>
										<td>{!! (int) $r->prorroga_meses !!}</td>
										<td>{!! html_escape($r->prorroga_fecha_vence) !!}</td>
										<td>{!! html_escape($r->factura_factura) !!}</td>
										<td>{!! $si($r->prorroga_activa) ? '<span class="badge badge-success">Activa</span>' : '<span class="badge badge-secondary">Anulada</span>' !!}</td>
									</tr>
								@endforeach
							</tbody>
						</table></div>
					</div>
					<div class="tab-pane fade card-body" id="fichaRetiros" role="tabpanel">
						<div class="table-responsive"><table class="table table-sm table-hover">
							<thead><tr><th>Fecha</th><th>Operación</th><th>Contrato / compra</th><th class="text-right">Total</th><th class="text-right">Sobrecosto</th><th>Factura</th><th>Artículos</th><th>Estado</th></tr></thead>
							<tbody>
								@php if ( ! $retiros) echo $vacio(8); @endphp
								@foreach ($retiros as $r)
									<tr>
										<td>{!! html_escape($r->retiro_fecha) !!}</td>
										<td>{!! html_escape(isset($tiposRetiro[trim($r->retiro_tipo)]) ? $tiposRetiro[trim($r->retiro_tipo)] : $r->retiro_tipo) !!}</td>
										<td>{!! $contrato($r->compra_compra, $r->fk_tipo_compra) !!}</td>
										<td class="text-right">{!! $pesos($r->retiro_valor_total) !!}</td>
										<td class="text-right">{!! $pesos($r->retiro_valor_sobre) !!}</td>
										<td>{!! html_escape($r->factura_factura) !!}</td>
										<td><small>{!! html_escape($r->descripcion) !!}</small></td>
										<td>{!! $si($r->retiro_estado) ? '<span class="badge badge-success">Activo</span>' : '<span class="badge badge-secondary">Anulado</span>' !!}</td>
									</tr>
								@endforeach
							</tbody>
						</table></div>
					</div>
					<div class="tab-pane fade card-body" id="fichaSeparados" role="tabpanel">
						<div class="table-responsive"><table class="table table-sm table-hover">
							<thead><tr><th>Fecha</th><th>Compra</th><th class="text-right">Valor</th><th class="text-right">Abonado</th><th class="text-right">Saldo</th><th>Vence</th><th>Artículos</th><th>Estado</th></tr></thead>
							<tbody>
								@php if ( ! $separados) echo $vacio(8); @endphp
								@foreach ($separados as $s)
									<tr>
										<td>{!! html_escape($s->separado_fecha) !!}</td>
										<td>{!! html_escape($s->compra_compra) !!}</td>
										<td class="text-right">{!! $pesos($s->separado_valor) !!}</td>
										<td class="text-right">{!! $pesos($s->separado_abono) !!}</td>
										<td class="text-right">{!! $pesos($s->separado_saldo) !!}</td>
										<td>{!! html_escape($s->separado_fecha_max) !!}</td>
										<td><small>{!! html_escape($s->descripcion) !!}</small></td>
										<td>{!! ! $si($s->separado_estado) ? '<span class="badge badge-secondary">Anulado</span>' : ($si($s->separado_cancelado) ? '<span class="badge badge-warning">Cancelado</span>' : ((float) $s->separado_saldo > 0 ? '<span class="badge badge-info">Pendiente</span>' : '<span class="badge badge-success">Pagado</span>'));/* seguro: elige entre insignias HTML fijas */ !!}</td>
									</tr>
								@endforeach
							</tbody>
						</table></div>
					</div>
					<div class="tab-pane fade card-body" id="fichaFacturas" role="tabpanel">
						<div class="table-responsive"><table class="table table-sm table-hover">
							<thead><tr><th>Fecha</th><th>Número</th><th class="text-right">Total</th><th>Electrónica</th><th>Estado</th></tr></thead>
							<tbody>
								@php if ( ! $facturas) echo $vacio(5); @endphp
								@foreach ($facturas as $f)
									<tr>
										<td>{!! html_escape($f->factura_fecha) !!}</td>
										<td>{!! html_escape($f->factura_factura) !!}</td>
										<td class="text-right">{!! $pesos($f->factura_total) !!}</td>
										<td>{!! html_escape($f->fe_estado) !!}</td>
										<td>{!! $si($f->factura_estado) ? '<span class="badge badge-success">Activa</span>' : '<span class="badge badge-secondary">Anulada</span>' !!}</td>
									</tr>
								@endforeach
							</tbody>
						</table></div>
					</div>
					<div class="tab-pane fade card-body" id="fichaMovimientos" role="tabpanel">
						<div class="table-responsive"><table class="table table-sm table-hover">
							<thead><tr><th>Fecha</th><th>Nº</th><th>Clase</th><th>Concepto</th><th class="text-right">Valor</th><th>Observación</th><th>Estado</th></tr></thead>
							<tbody>
								@php if ( ! $movimientos) echo $vacio(7); @endphp
								@foreach ($movimientos as $m)
									<tr>
										<td>{!! html_escape($m->movimiento_fecha) !!}</td>
										<td>{!! (int) $m->movimiento_numero !!}</td>
										<td>{!! (int) $m->movimiento_tipo === 1 ? 'Ingreso' : 'Egreso' !!}</td>
										<td>{!! html_escape($m->concepto) !!}</td>
										<td class="text-right">{!! $pesos($m->movimiento_valor) !!}</td>
										<td><small>{!! html_escape($m->movimiento_descripcion) !!}</small></td>
										<td>{!! $si($m->movimiento_activo) ? '<span class="badge badge-success">Activo</span>' : '<span class="badge badge-secondary">Anulado</span>' !!}</td>
									</tr>
								@endforeach
							</tbody>
						</table></div>
					</div>
				</div>
				<p class="text-muted"><small>Cada lista muestra hasta {!! \App\Services\Clientes\FichaClienteService::LIMITE !!} registros (los más recientes); los totales incluyen todo.</small></p>
			@endif
		</div>
	</div>
</section>
@endsection
