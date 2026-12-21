{{-- C_FlujoCaja (referencia): gerencia/V_FlujoCaja y V_Script_FlujoCaja dentro del marco de CodeIgniter (sin modal de negocio, como el original) --}}
@extends('layouts.ci')

@section('contenido')
	@php /*
		 * Gerencia > Flujo de Caja (permiso 118). Datos: C_FlujoCaja::index ($periodo, $usuarios, $todosTipos).
		 * La tabla la llena V_Script_FlujoCaja con flujo_caja_datos. Skin: dl-tablero, dl-kpi, nav-tabs, card, table.
		 */; @endphp
	<section class="section-container">
		<div class="content-wrapper dl-tablero">
			<div class="content-heading">
				<div>
					Flujo de Caja
					<small>Entradas (débitos), salidas (créditos) y saldo acumulado por rango{!! $todosTipos ? '' : ' · tipos de compra 1 y 2 (como el Informe de Caja)' !!}</small>
				</div>
			</div>
			<div class="container-fluid">
				<form class="card mb-3" id="formFlujo" autocomplete="off">
					<div class="card-body">
						<div class="form-row align-items-end">
							<div class="col-6 col-md-2 mb-2"><label for="fcDesde">Desde</label><input type="date" class="form-control" id="fcDesde" value="{!! html_escape($periodo['desde']) !!}" required></div>
							<div class="col-6 col-md-2 mb-2"><label for="fcHasta">Hasta</label><input type="date" class="form-control" id="fcHasta" value="{!! html_escape($periodo['hasta']) !!}" required></div>
							<div class="col-md-3 mb-2"><label for="fcUsuario">Usuario</label>
								<select class="form-control" id="fcUsuario"><option value="0">Todos (saldo de la caja)</option>
									@foreach ($usuarios as $u)<option value="{!! (int) $u->usuario_id !!}">{!! html_escape($u->usuario_usuario) !!}</option>@endforeach
								</select></div>
							<div class="col-md-5 mb-2 text-md-right">
								<button type="submit" class="btn btn-primary"><i class="fa fa-magnifying-glass" aria-hidden="true"></i> Consultar</button>
								<a class="btn btn-secondary" id="fcExcel" href="#" data-base="{!! base_url('flujo_caja_exportar') !!}"><i class="fa fa-file-excel" aria-hidden="true"></i> Excel</a>
							</div>
						</div>
						<small class="text-muted">Máximo 92 días por consulta. Con un usuario elegido el saldo es solo de sus movimientos (empieza en 0).</small>
					</div>
				</form>
				<div class="row dl-kpis mb-3" id="fcKpis"></div>
				<ul class="nav nav-tabs" role="tablist">
					<li class="nav-item"><a class="nav-link active" data-toggle="tab" href="#fcTabMov" role="tab">Movimientos</a></li>
					<li class="nav-item"><a class="nav-link" data-toggle="tab" href="#fcTabDia" role="tab">Por día</a></li>
				</ul>
				<div class="tab-content">
					<div class="tab-pane fade show active" id="fcTabMov" role="tabpanel">
						<div class="card mb-3"><div class="card-body"><div class="table-responsive"><table class="table table-sm table-hover w-100" id="tblFlujo"></table></div>
							<small class="text-muted" id="fcInfo"></small></div></div>
					</div>
					<div class="tab-pane fade" id="fcTabDia" role="tabpanel">
						<div class="card mb-3"><div class="card-body"><div class="table-responsive"><table class="table table-sm table-hover w-100" id="tblFlujoDia"></table></div></div></div>
					</div>
				</div>
			</div>
		</div>
	</section>
@endsection

@section('scripts')
<script src="{!! asset_v('assets/js/gerencia.js') !!}"></script>
<script nonce="{!! csp_nonce() !!}">
	/*
	 * Flujo de Caja: pide flujo_caja_datos con el rango y el usuario, dibuja las tarjetas (saldo inicial,
	 * débitos, créditos, saldo final), los movimientos con saldo acumulado y el resumen por día; arma
	 * el enlace de Excel con los mismos filtros.
	 */
	$(document).ready(function(){
		function filtros() { return { desde: $('#fcDesde').val(), hasta: $('#fcHasta').val(), usuario: $('#fcUsuario').val() }; }
		function cargar() {
			$('#fcExcel').attr('href', $('#fcExcel').data('base') + '?' + $.param(filtros()));
			Ger.json('flujo_caja_datos', filtros()).done(function(r){
				$('#fcDesde').val(r.desde); $('#fcHasta').val(r.hasta);
				$('#fcKpis').html(Ger.kpi('inverse', 'fa fa-flag', 'Saldo inicial', Ger.pesos(r.inicial), 'antes de ' + r.desde, 'col-6 col-lg-3', 'fcInicial')
					+ Ger.kpi('success', 'fa fa-arrow-down', 'Débitos (entradas)', Ger.pesos(r.totales.debitos), Ger.num(r.filas.length) + ' movimientos', 'col-6 col-lg-3', 'fcDebitos')
					+ Ger.kpi('danger', 'fa fa-arrow-up', 'Créditos (salidas)', Ger.pesos(r.totales.creditos), '', 'col-6 col-lg-3', 'fcCreditos')
					+ Ger.kpi('primary', 'fa fa-cash-register', 'Saldo final', Ger.pesos(r.totales.final), 'al ' + r.hasta, 'col-6 col-lg-3', 'fcFinal'));
				$('#tblFlujo').html(Ger.tabla([{ t: 'Fecha', k: 'fecha' }, { t: 'Operación', k: 'operacion' }, { t: 'Descripción', k: 'descripcion' },
					{ t: 'Contrato', k: 'contrato' }, { t: 'Débito', k: 'debito', d: 1, fmt: 'pesos' }, { t: 'Crédito', k: 'credito', d: 1, fmt: 'pesos' },
					{ t: 'Saldo', k: 'saldo', d: 1, fmt: 'pesos' }, { t: 'Usuario', k: 'usuario' }], r.filas, { debito: r.totales.debitos, credito: r.totales.creditos, saldo: r.totales.final }));
				$('#tblFlujoDia').html(Ger.tabla([{ t: 'Fecha', k: 'fecha' }, { t: 'Movimientos', k: 'movimientos', d: 1, fmt: 'num' },
					{ t: 'Débitos', k: 'debitos', d: 1, fmt: 'pesos' }, { t: 'Créditos', k: 'creditos', d: 1, fmt: 'pesos' }, { t: 'Saldo al cierre', k: 'saldo', d: 1, fmt: 'pesos' }], r.dias));
				$('#fcInfo').text('Consulta: ' + r.ms + ' ms');
				$('body').attr('data-flujo', 'listo');
			}).fail(function(){ swal('Error', 'No se pudo cargar el flujo de caja.', 'error'); });
		}
		$('#formFlujo').on('submit', function(e){ e.preventDefault(); cargar(); });
		cargar();
	});
</script>
</body>

</html>
@endsection
