{{-- C_Vitrina (referencia): gerencia/V_Vitrina y V_Script_Vitrina dentro del marco de CodeIgniter (sin modal de negocio, como el original) --}}
@extends('layouts.ci')

@section('contenido')
	@php /*
		 * Gerencia > Vitrina y Etiquetas (permiso 117). Datos: C_Vitrina::index ($totales por estado 3 y 5,
		 * $plantillas de etiquetas). La lista la llena V_Script_Vitrina con vitrina_datos. Las etiquetas se
		 * piden con el formulario #formEtiquetas (POST a vitrina_etiquetas, abre el PDF en otra pestaña).
		 * Skin: dl-tablero, dl-kpi, nav-tabs, card, table.
		 */
		$t3 = isset($totales[3]) ? $totales[3] : null;
		$t5 = isset($totales[5]) ? $totales[5] : null;
		$n = function ($v) { return pesos((float) $v); }; @endphp
	<section class="section-container">
		<div class="content-wrapper dl-tablero">
			<div class="content-heading">
				<div>
					Vitrina y Etiquetas
					<small>Artículos del almacén para venta, separados y vendidos; etiquetas con código para la vitrina</small>
				</div>
			</div>
			<div class="container-fluid">
				<div class="row dl-kpis mb-3">
					<div class="col-6 col-lg-3 d-flex"><article class="dl-kpi dl-kpi-listo" data-tono="info"><span class="dl-kpi-icono" aria-hidden="true"><i class="fa fa-gem"></i></span>
						<div class="dl-kpi-cuerpo"><h3 class="dl-kpi-titulo">Disponibles</h3><p class="dl-kpi-valor" id="vtDisponibles">{!! $n($t3 ? $t3->n : 0) !!}</p>
						<p class="dl-kpi-pie">$ {!! $n($t3 ? $t3->valor : 0) !!} · {!! pesos($t3 ? (float) $t3->peso : 0, 1) !!} g</p></div></article></div>
					<div class="col-6 col-lg-3 d-flex"><article class="dl-kpi dl-kpi-listo" data-tono="green"><span class="dl-kpi-icono" aria-hidden="true"><i class="fa fa-hand-holding-dollar"></i></span>
						<div class="dl-kpi-cuerpo"><h3 class="dl-kpi-titulo">Separados</h3><p class="dl-kpi-valor" id="vtSeparados">{!! $n($t5 ? $t5->n : 0) !!}</p>
						<p class="dl-kpi-pie">$ {!! $n($t5 ? $t5->valor : 0) !!}</p></div></article></div>
				</div>

				<ul class="nav nav-tabs" role="tablist" id="vtPestanas">
					<li class="nav-item"><a class="nav-link active" data-toggle="tab" href="#vtPanel" role="tab" data-vista="disponible">Disponible</a></li>
					<li class="nav-item"><a class="nav-link" data-toggle="tab" href="#vtPanel" role="tab" data-vista="separado">Separados</a></li>
					<li class="nav-item"><a class="nav-link" data-toggle="tab" href="#vtPanel" role="tab" data-vista="vendido">Vendidos</a></li>
				</ul>
				<div class="tab-content">
					<div class="tab-pane fade show active" id="vtPanel" role="tabpanel">
						<div class="card mb-3">
							<div class="card-body">
								<form class="form-row align-items-end" id="formVitrina" autocomplete="off">
									<div class="col-md-4 mb-2"><label for="vtQ">Buscar</label><input type="search" class="form-control" id="vtQ" placeholder="Código exacto o parte de la descripción"></div>
									<div class="col-6 col-md-2 mb-2"><label for="vtTipo">Tipo</label>
										<select class="form-control" id="vtTipo"><option value="">Ambos</option><option value="2">Directa</option><option value="5">Directa M</option></select></div>
									<div class="col-6 col-md-2 mb-2 vt-solo-vendido" hidden><label for="vtDesde">Vendido desde</label><input type="date" class="form-control" id="vtDesde"></div>
									<div class="col-6 col-md-2 mb-2 vt-solo-vendido" hidden><label for="vtHasta">Hasta</label><input type="date" class="form-control" id="vtHasta"></div>
									<div class="col-6 col-md-2 mb-2"><button type="submit" class="btn btn-primary w-100"><i class="fa fa-magnifying-glass" aria-hidden="true"></i> Buscar</button></div>
								</form>
								<div class="d-flex flex-wrap align-items-center mb-2">
									<span class="badge badge-primary mr-2 mb-1" id="vtTotal"></span>
									<span class="badge badge-green mr-2 mb-1" id="vtValor"></span>
									<span class="badge badge-yellow mr-2 mb-1" id="vtPeso"></span>
									<span class="badge badge-info mr-2 mb-1" id="vtElegidos">0 elegidos</span>
									<a class="btn btn-secondary btn-sm ml-auto" id="vtExcel" href="#" data-base="{!! base_url('vitrina_exportar') !!}"><i class="fa fa-file-excel" aria-hidden="true"></i> Excel</a>
								</div>
								<div class="table-responsive">
									<table class="table table-sm table-hover w-100" id="tblVitrina">
										<thead><tr>
											<th><label class="sr-only" for="vtTodos">Elegir todos</label><input type="checkbox" id="vtTodos" aria-label="Elegir todos los de la lista"></th>
											<th>Código</th><th>Artículo</th><th>Kilataje / subgrupo</th><th class="text-right">Peso</th><th class="text-right">Precio</th>
											<th class="text-right">Mínimo</th><th>Ingresó</th><th class="text-right">Días</th><th id="vtColExtra">Origen</th>
										</tr></thead>
										<tbody><tr><td colspan="10" class="text-muted">Cargando…</td></tr></tbody>
									</table>
								</div>
								<small class="text-muted" id="vtInfo"></small>
							</div>
						</div>
					</div>
				</div>

				<!-- Etiquetas -->
				<form class="card mb-3" id="formEtiquetas" method="post" action="{!! base_url('vitrina_etiquetas') !!}" target="_blank">
					<div class="card-header"><i class="fa fa-tags" aria-hidden="true"></i> Imprimir etiquetas de los elegidos</div>
					<div class="card-body">
						<input type="hidden" name="{!! csrf_nombre() !!}" value="{!! csrf_hash() !!}">
						<div class="form-row align-items-end">
							<div class="col-md-4 mb-2"><label for="etPlantilla">Formato de etiqueta</label>
								<select class="form-control" id="etPlantilla" name="plantilla">
									@foreach ($plantillas as $k => $p)<option value="{!! html_escape($k) !!}"{!! $k === $etiquetaPlantilla ? ' selected' : '' !!}>{!! html_escape($p['nombre']) !!}</option>@endforeach
								</select></div>
							<div class="col-6 col-md-3 mb-2"><label for="etFormato">Código</label>
								<select class="form-control" id="etFormato" name="formato"><option value="code128"{!! $etiquetaFormato === 'code128' ? ' selected' : '' !!}>Código de barras (Code128)</option><option value="qr"{!! $etiquetaFormato === 'qr' ? ' selected' : '' !!}>Código QR</option></select></div>
							<div class="col-6 col-md-2 mb-2"><label for="etSaltar">Saltar etiquetas</label>
								<input type="number" class="form-control" id="etSaltar" name="saltar" min="0" max="51" value="0" title="Etiquetas ya usadas al inicio de la hoja"></div>
							<div class="col-md-3 mb-2"><button type="submit" class="btn btn-primary w-100" id="btnEtiquetas" disabled><i class="fa fa-print" aria-hidden="true"></i> Imprimir etiquetas</button></div>
						</div>
						<small class="text-muted">El código QR identifica el artículo exacto: sirve en Contar con QR, en Venta, en Separar y con la cámara del celular. El código de barras lleva solo el número de la compra. Máximo 300 etiquetas por impresión.</small>
						<div id="etIds"></div>
					</div>
				</form>
			</div>
		</div>
	</section>
@endsection

@section('scripts')
<script src="{!! asset_v('assets/js/gerencia.js') !!}"></script>
<script nonce="{!! csp_nonce() !!}">
	/*
	 * Vitrina: carga la vista elegida (vitrina_datos), filtra, suma y permite elegir artículos para
	 * las etiquetas; los elegidos se conservan al cambiar de pestaña o de búsqueda y se envían como
	 * ids[] al PDF (vitrina_etiquetas). El enlace de Excel lleva los mismos filtros.
	 */
	$(document).ready(function(){
		var vista = 'disponible', filas = [], elegidos = {};
		function filtros() {
			var f = { vista: vista, q: $('#vtQ').val(), tipo: $('#vtTipo').val() };
			if (vista === 'vendido') { f.desde = $('#vtDesde').val(); f.hasta = $('#vtHasta').val(); }
			return f;
		}
		function contar() {
			var n = Object.keys(elegidos).length;
			$('#vtElegidos').text(Ger.num(n) + ' elegido' + (n === 1 ? '' : 's'));
			$('#btnEtiquetas').prop('disabled', n === 0 || n > 300);
			$('#etIds').html(Object.keys(elegidos).map(function(id){ return '<input type="hidden" name="ids[]" value="' + Number(id) + '">'; }).join(''));
		}
		function pintar() {
			var tot = { valor: 0, peso: 0 };
			var extra = { disponible: 'Origen', separado: 'Cliente / saldo', vendido: 'Venta' }[vista];
			$('#vtColExtra').text(extra);
			$('#tblVitrina tbody').html(filas.map(function(f){
				tot.valor += Number(f.precio); tot.peso += Number(f.peso);
				var col = vista === 'separado' ? Ger.e(f.cliente || '') + '<small class="d-block text-muted">Saldo ' + Ger.pesos(f.saldo) + ' · hasta ' + Ger.e(f.fecha_max || '') + '</small>'
					: (vista === 'vendido' ? Ger.e(f.fecha_venta) + '<small class="d-block text-muted">' + Ger.pesos(f.valor_venta) + '</small>'
					: (f.rematado === 't' ? '<span class="badge badge-purple">Rematado</span>' : '<span class="badge badge-secondary">Compra directa</span>'));
				return '<tr data-compra="' + Number(f.compra_id) + '"><td><input type="checkbox" class="vt-elegir" aria-label="Elegir ' + Ger.e(f.codigo) + '"' + (elegidos[f.compra_id] ? ' checked' : '') + '></td>'
					+ '<td class="text-nowrap"><strong>' + Ger.e(f.codigo) + '</strong> <small class="text-muted">' + (Number(f.tipo) === 5 ? 'M' : '') + '</small></td>'
					+ '<td>' + Ger.e(f.descripcion) + (Number(f.articulos) > 1 ? ' <small class="text-muted">(' + Ger.e(f.articulos) + ')</small>' : '') + '</td>'
					+ '<td>' + Ger.e(f.kilataje || '') + '</td><td class="text-right text-nowrap">' + (Number(f.peso) > 0 ? Ger.num(f.peso, 2) + ' g' : '—') + '</td>'
					+ '<td class="text-right text-nowrap"><strong>' + Ger.pesos(f.precio) + '</strong></td><td class="text-right text-nowrap">' + Ger.pesos(f.minimo) + '</td>'
					+ '<td class="text-nowrap">' + Ger.e(f.ingreso) + '</td><td class="text-right">' + Ger.num(f.dias) + '</td><td>' + col + '</td></tr>';
			}).join('') || '<tr><td colspan="10" class="text-muted">No hay artículos con este filtro.</td></tr>');
			$('#vtTotal').text(Ger.num(filas.length) + ' artículos' + (filas.length >= 2000 ? ' (primeros 2.000)' : ''));
			$('#vtValor').text('Precio ' + Ger.pesos(tot.valor));
			$('#vtPeso').text('Peso ' + Ger.num(tot.peso, 2) + ' g');
			$('#vtTodos').prop('checked', false);
			$('#vtExcel').attr('href', $('#vtExcel').data('base') + '?' + $.param(filtros()));
		}
		function cargar() {
			$('.vt-solo-vendido').prop('hidden', vista !== 'vendido');
			Ger.json('vitrina_datos', filtros()).done(function(r){
				filas = r.filas;
				$('#vtInfo').text('');
				pintar();
				$('body').attr('data-vitrina', vista);
			}).fail(function(){ swal('Error', 'No se pudo cargar la vitrina.', 'error'); });
		}
		$('#vtPestanas a').on('shown.bs.tab', function(){ vista = $(this).data('vista'); cargar(); });
		$('#formVitrina').on('submit', function(e){ e.preventDefault(); cargar(); });
		$('#tblVitrina').on('change', '.vt-elegir', function(){
			var id = $(this).closest('tr').data('compra');
			if (this.checked) elegidos[id] = true; else delete elegidos[id];
			contar();
		});
		$('#vtTodos').on('change', function(){
			var si = this.checked;
			$('#tblVitrina .vt-elegir').each(function(){ $(this).prop('checked', si).trigger('change'); });
		});
		$('#formEtiquetas').on('submit', function(){
			if (Object.keys(elegidos).length > 300) { swal('Etiquetas', 'Máximo 300 etiquetas por impresión.', 'warning'); return false; }
			//El token CSRF del campo oculto puede haber cambiado (lo renueva seguridad.js): se toma el vigente
			var meta = document.querySelector('meta[name="csrf-token"]');
			if (meta) $(this).find('input[name="' + $('meta[name="csrf-name"]').attr('content') + '"]').val(meta.content);
		});
		cargar();
	});
</script>
</body>

</html>
@endsection
