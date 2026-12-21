{{-- C_OroDesuso (referencia): gerencia/V_OroDesuso y V_Script_OroDesuso dentro del marco de CodeIgniter (sin modal de negocio, como el original) --}}
@extends('layouts.ci')

@section('contenido')
	@php /*
		 * Gerencia > Oro en Desuso (permiso 119). Datos: C_OroDesuso::index ($lotes, $tiposBaja).
		 * Los candidatos los llena V_Script_OroDesuso con oro_desuso_datos. Skin: dl-tablero, dl-kpi, card, table, badge.
		 */
		$n = function ($v, $d = 0) { return pesos($v, $d); };
		$pesoTotal = array_sum(array_map(function ($l) { return (float) $l->peso; }, $lotes)); @endphp
	<section class="section-container">
		<div class="content-wrapper dl-tablero">
			<div class="content-heading">
				<div>
					Oro en Desuso
					<small>Oro del almacén que se retira para fundición: queda DADO DE BAJA (sin caja ni planos) y en un lote con su peso</small>
				</div>
			</div>
			<div class="container-fluid">
				@if ( ! $tiposBaja)
					<div class="alert alert-warning">Su perfil puede consultar, pero no tiene permiso de Dar de Baja: no podrá retirar artículos.</div>
				@endif
				<div class="row dl-kpis mb-3">
					<div class="col-6 col-lg-3 d-flex"><article class="dl-kpi dl-kpi-listo" data-tono="warning"><span class="dl-kpi-icono" aria-hidden="true"><i class="fa fa-gem"></i></span>
						<div class="dl-kpi-cuerpo"><h3 class="dl-kpi-titulo">Oro para venta</h3><p class="dl-kpi-valor" id="odCandidatos">—</p><p class="dl-kpi-pie" id="odCandidatosPie"></p></div></article></div>
					<div class="col-6 col-lg-3 d-flex"><article class="dl-kpi dl-kpi-listo" data-tono="danger"><span class="dl-kpi-icono" aria-hidden="true"><i class="fa fa-fire"></i></span>
						<div class="dl-kpi-cuerpo"><h3 class="dl-kpi-titulo">Elegidos para fundir</h3><p class="dl-kpi-valor" id="odElegidos">0</p><p class="dl-kpi-pie" id="odElegidosPie">0 g</p></div></article></div>
					<div class="col-6 col-lg-3 d-flex"><article class="dl-kpi dl-kpi-listo" data-tono="inverse"><span class="dl-kpi-icono" aria-hidden="true"><i class="fa fa-box-archive"></i></span>
						<div class="dl-kpi-cuerpo"><h3 class="dl-kpi-titulo">Retirado (historial)</h3><p class="dl-kpi-valor" id="odHistPeso">{!! $n($pesoTotal, 2) !!} g</p>
						<p class="dl-kpi-pie">{!! count($lotes) !!} lote(s)</p></div></article></div>
				</div>

				<div class="card mb-3">
					<div class="card-header"><i class="fa fa-list-check" aria-hidden="true"></i> Oro para venta en el almacén</div>
					<div class="card-body">
						<form class="form-row align-items-end" id="formOd" autocomplete="off">
							<div class="col-md-5 mb-2"><label for="odQ">Buscar</label><input type="search" class="form-control" id="odQ" placeholder="Código exacto o parte de la descripción"></div>
							<div class="col-md-2 mb-2"><button type="submit" class="btn btn-primary w-100"><i class="fa fa-magnifying-glass" aria-hidden="true"></i> Buscar</button></div>
						</form>
						<div class="table-responsive">
							<table class="table table-sm table-hover w-100" id="tblOd">
								<thead><tr><th><input type="checkbox" id="odTodos" aria-label="Elegir todos los de la lista"></th><th>Código</th><th>Artículo</th><th>Pureza</th>
									<th class="text-right">Peso</th><th class="text-right">Costo</th><th class="text-right">Precio</th><th>Ingresó</th><th class="text-right">Días</th></tr></thead>
								<tbody><tr><td colspan="9" class="text-muted">Cargando…</td></tr></tbody>
							</table>
						</div>
						<small class="text-muted" id="odInfo"></small>
					</div>
					<div class="card-footer">
						<div class="form-row align-items-end">
							<div class="col-md-8 mb-2"><label for="odObs">Observación (a quién se entrega, para qué)</label>
								<input type="text" class="form-control" id="odObs" maxlength="200" minlength="10" placeholder="Ej.: entregado a fundición Taller X, recibo 123"></div>
							<div class="col-md-4 mb-2"><button type="button" class="btn btn-danger w-100" id="btnRetirarOro" disabled><i class="fa fa-fire" aria-hidden="true"></i> Retirar para fundición</button></div>
						</div>
					</div>
				</div>

				<div class="card mb-3">
					<div class="card-header d-flex justify-content-between align-items-center flex-wrap">
						<span><i class="fa fa-clock-rotate-left" aria-hidden="true"></i> Historial de lotes</span>
						<a class="btn btn-secondary btn-sm" href="{!! base_url('oro_desuso_exportar') !!}" id="odExcel"><i class="fa fa-file-excel" aria-hidden="true"></i> Excel</a>
					</div>
					<div class="card-body"><div class="table-responsive">
						<table class="table table-sm table-hover w-100" id="tblOdLotes">
							<thead><tr><th>Lote</th><th>Fecha</th><th>Usuario</th><th>Observación</th><th class="text-right">Artículos</th><th class="text-right">Peso</th>
								<th class="text-right">Costo</th><th class="text-right">Valor de venta</th><th>Códigos</th></tr></thead>
							<tbody>
								@if ( ! $lotes)<tr><td colspan="9" class="text-muted">Aún no se ha retirado oro para fundición.</td></tr>@endif
								@foreach ($lotes as $l)
									<tr data-lote="{!! (int) $l->lote_id !!}"><td>{!! (int) $l->lote_id !!}</td><td class="text-nowrap">{!! html_escape($l->fecha) !!}</td><td>{!! html_escape($l->usuario) !!}</td>
										<td><small>{!! html_escape($l->observacion) !!}</small></td><td class="text-right">{!! $n($l->articulos) !!}</td><td class="text-right">{!! $n($l->peso, 2) !!} g</td>
										<td class="text-right">$ {!! $n($l->costo) !!}</td><td class="text-right">$ {!! $n($l->valor_venta) !!}</td><td><small>{!! html_escape($l->codigos) !!}</small></td></tr>
								@endforeach
							</tbody>
						</table>
					</div></div>
				</div>
			</div>
		</div>
	</section>
@endsection

@section('scripts')
<script src="{!! asset_v('assets/js/gerencia.js') !!}"></script>
<script nonce="{!! csp_nonce() !!}">
	/*
	 * Oro en Desuso: lista el oro PARA VENTA (oro_desuso_datos), suma el peso de lo elegido y, con
	 * confirmación y observación, lo retira para fundición (oro_desuso_retirar). Recarga al terminar.
	 */
	$(document).ready(function(){
		var filas = [], elegidos = {};
		function resumen() {
			var ids = Object.keys(elegidos), peso = 0;
			ids.forEach(function(id){ peso += elegidos[id]; });
			$('#odElegidos').text(Ger.num(ids.length));
			$('#odElegidosPie').text(Ger.num(peso, 2) + ' g');
			$('#btnRetirarOro').prop('disabled', ids.length === 0);
			return { ids: ids, peso: peso };
		}
		function cargar() {
			Ger.json('oro_desuso_datos', { q: $('#odQ').val() }).done(function(r){
				filas = r.filas;
				var peso = filas.reduce(function(s, f){ return s + Number(f.peso); }, 0);
				$('#odCandidatos').text(Ger.num(filas.length));
				$('#odCandidatosPie').text(Ger.num(peso, 2) + ' g');
				$('#tblOd tbody').html(filas.map(function(f){
					return '<tr data-compra="' + Number(f.compra_id) + '" data-peso="' + Number(f.peso) + '"><td><input type="checkbox" class="od-elegir" aria-label="Elegir ' + Ger.e(f.codigo) + '"'
						+ (elegidos[f.compra_id] !== undefined ? ' checked' : '') + '></td><td class="text-nowrap"><strong>' + Ger.e(f.codigo) + '</strong> <small class="text-muted">'
						+ (Number(f.tipo) === 5 ? 'M' : '') + (f.rematado === 't' ? ' · rematado' : '') + '</small></td><td>' + Ger.e(f.descripcion) + '</td><td>' + Ger.e(f.pureza) + '</td>'
						+ '<td class="text-right text-nowrap">' + Ger.num(f.peso, 2) + ' g</td><td class="text-right text-nowrap">' + Ger.pesos(f.costo) + '</td>'
						+ '<td class="text-right text-nowrap">' + Ger.pesos(f.precio) + '</td><td class="text-nowrap">' + Ger.e(f.ingreso) + '</td><td class="text-right">' + Ger.num(f.dias) + '</td></tr>';
				}).join('') || '<tr><td colspan="9" class="text-muted">No hay oro para venta con este filtro.</td></tr>');
				$('#odInfo').text('Consulta: ' + r.ms + ' ms' + (filas.length >= 2000 ? ' · primeros 2.000' : ''));
				$('body').attr('data-oro-desuso', 'listo');
			}).fail(function(){ swal('Error', 'No se pudo cargar el oro del almacén.', 'error'); });
		}
		$('#formOd').on('submit', function(e){ e.preventDefault(); cargar(); });
		$('#tblOd').on('change', '.od-elegir', function(){
			var tr = $(this).closest('tr');
			if (this.checked) elegidos[tr.data('compra')] = Number(tr.data('peso')); else delete elegidos[tr.data('compra')];
			resumen();
		});
		$('#odTodos').on('change', function(){ var si = this.checked; $('#tblOd .od-elegir').each(function(){ $(this).prop('checked', si).trigger('change'); }); });
		$('#btnRetirarOro').on('click', function(){
			var r = resumen(), obs = $('#odObs').val().trim();
			if (obs.length < 10) { swal('Observación', 'Escriba una observación de al menos 10 caracteres.', 'warning'); return; }
			swal({ title: '¿Retirar ' + r.ids.length + ' artículo(s) para fundición?', text: Ger.num(r.peso, 2) + ' g. Quedarán DADOS DE BAJA y no se podrán vender. No mueve caja.',
				icon: 'warning', dangerMode: true, buttons: { cancel: { text: 'Cancelar', visible: true }, confirm: { text: 'Sí, retirar' } } }).then(function(si){
				if (!si) return;
				var b = $('#btnRetirarOro').prop('disabled', true);
				$.ajax({ type: 'post', url: base_url('oro_desuso_retirar'), dataType: 'json', data: { 'ids[]': r.ids, observacion: obs } })
				.done(function(x){ swal({ title: x.ok ? '¡Listo!' : 'No se retiró', text: x.mensaje, icon: x.ok ? 'success' : 'warning' }).then(function(){ if (x.ok) location.reload(); }); })
				.fail(function(x){ swal('No se retiró', (x.responseJSON && (x.responseJSON.mensaje || x.responseJSON.error)) || 'Error al retirar.', 'error'); })
				.always(function(){ b.prop('disabled', false); });
			});
		});
		cargar();
	});
</script>
</body>

</html>
@endsection
