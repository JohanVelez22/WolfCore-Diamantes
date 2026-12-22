{{-- C_Prevencimientos (referencia): gerencia/V_Prevencimientos y V_Script_Prevencimientos dentro del marco de CodeIgniter (sin modal de negocio, como el original) --}}
@extends('layouts.ci')

@section('contenido')
	@php /*
		 * Gerencia > Pre-vencimientos (permiso 116). Datos: C_Prevencimientos::index ($grupos, $tipos visibles,
		 * $puedeEnviar). La tabla la llena V_Script_Prevencimientos con prevencimientos_datos.
		 * Skin: dl-tablero, dl-kpi (los chips son botones con aria-pressed), card, table, modal.
		 */
		$iconos = array('urgente' => array('danger', 'fa fa-fire'), 'alerta' => array('warning', 'fa fa-bell'),
			'preventivo' => array('info', 'fa fa-calendar'), 'vencido' => array('inverse', 'fa fa-calendar-xmark')); @endphp
	<section class="section-container">
		<div class="content-wrapper dl-tablero">
			<div class="content-heading">
				<div>
					Pre-vencimientos
					<small>Contratos que vencen en los próximos 30 días y vencidos, para avisar a tiempo · fecha de trabajo <strong>{!! html_escape($fechaTrabajo) !!}</strong></small>
				</div>
			</div>
			<div class="container-fluid">
				@if ( ! $tipos)
					<div class="alert alert-warning">Su perfil no tiene permiso de consulta o renovación de contratos: no hay contratos para mostrar.</div>
				@endif
				<!-- Chips (filtran la tabla) -->
				<div class="row dl-kpis mb-3" id="pvChips">
					@foreach ($grupos as $k => $nombre)
						<div class="col-6 col-lg-3 d-flex">
							<button type="button" class="dl-kpi dl-kpi-listo w-100 text-left border-0" data-tono="{!! html_escape($iconos[$k][0]) !!}" data-grupo="{!! html_escape($k) !!}" aria-pressed="false" id="pvChip-{!! html_escape($k) !!}">
								<span class="dl-kpi-icono" aria-hidden="true"><i class="{!! html_escape($iconos[$k][1]) !!}"></i></span>
								<span class="dl-kpi-cuerpo d-block"><span class="dl-kpi-titulo d-block">{!! html_escape($nombre) !!}</span>
									<span class="dl-kpi-valor d-block" data-cantidad>—</span><span class="dl-kpi-pie d-block" data-valor></span></span>
							</button>
						</div>
					@endforeach
				</div>

				<div class="card mb-3">
					<div class="card-body">
						<form class="form-row align-items-end mb-2" id="formPv" autocomplete="off">
							<div class="col-6 col-md-3 mb-2"><label for="pvVencidos">Vencidos de los últimos</label>
								<select class="form-control" id="pvVencidos" name="vencidos">
									<option value="30">30 días</option><option value="90" selected>90 días</option><option value="365">1 año</option><option value="3650">Todos</option>
								</select></div>
							<div class="col-6 col-md-3 mb-2"><label for="pvTipo">Tipo</label>
								<select class="form-control" id="pvTipo"><option value="">Todos</option>
									@foreach ($tipos as $id => $n)<option value="{!! html_escape($id) !!}">{!! html_escape($n) !!}</option>@endforeach
								</select></div>
							<div class="col-md-3 mb-2"><label for="pvBuscar">Buscar</label><input type="search" class="form-control" id="pvBuscar" placeholder="Contrato, cliente, cédula o teléfono"></div>
							<div class="col-md-3 mb-2 text-md-right">
								<button type="button" class="btn btn-secondary" id="pvTodos">Ver todos</button>
								<a class="btn btn-secondary" id="pvExcel" href="#" data-base="{!! base_url('prevencimientos_exportar') !!}"><i class="fa fa-file-excel" aria-hidden="true"></i> Excel</a>
							</div>
						</form>
						<!-- Totales de lo que se ve -->
						<div class="d-flex flex-wrap mb-2" id="pvTotales" aria-live="polite"></div>
						<div class="table-responsive">
							<table class="table table-sm table-hover w-100" id="tblPv">
								<thead><tr><th>Contrato</th><th>Cliente</th><th>Teléfono</th><th>Vence</th><th class="text-right">Días</th><th class="text-right">Plazo</th>
									<th>Clase / artículo</th><th class="text-right">Prórrogas</th><th class="text-right">Valor prórroga</th><th class="text-right">Capital</th>
									<th class="text-right">Peso</th><th></th></tr></thead>
								<tbody><tr><td colspan="12" class="text-muted">Cargando…</td></tr></tbody>
							</table>
						</div>
						<small class="text-muted" id="pvInfo"></small>
					</div>
				</div>
			</div>
		</div>
	</section>

	<!-- Aviso al cliente -->
	<div class="modal fade" id="modalAviso" tabindex="-1" role="dialog" aria-labelledby="modalAvisoTitulo" aria-hidden="true">
		<div class="modal-dialog" role="document">
			<div class="modal-content">
				<div class="modal-header">
					<h5 class="modal-title" id="modalAvisoTitulo">Aviso al cliente</h5>
					<button type="button" class="close" data-dismiss="modal" aria-label="Cerrar"><span aria-hidden="true">&times;</span></button>
				</div>
				<div class="modal-body">
					<p class="small text-muted mb-1">Teléfono: <strong id="avisoTelefono"></strong></p>
					<label for="avisoTexto">Mensaje (puede corregirlo antes de copiar)</label>
					<textarea class="form-control" id="avisoTexto" rows="6" maxlength="480"></textarea>
					<small class="form-text text-muted"><span id="avisoLargo">0</span> / 480 caracteres.
						{!! $puedeEnviar ? '' : 'El envío por SMS o WhatsApp está desactivado en este equipo: copie el texto y envíelo desde el teléfono del negocio.' !!}</small>
				</div>
				<div class="modal-footer">
					<input type="hidden" id="avisoCompra">
					<button type="button" class="btn btn-primary" id="btnCopiarAviso"><i class="fa fa-copy" aria-hidden="true"></i> Copiar</button>
					@if ($puedeEnviar)
						<button type="button" class="btn btn-success" id="btnEnviarSms" data-canal="sms"><i class="fa fa-comment-sms" aria-hidden="true"></i> Enviar SMS</button>
						<button type="button" class="btn btn-success" id="btnEnviarWp" data-canal="whatsapp"><i class="fab fa-whatsapp" aria-hidden="true"></i> Enviar WhatsApp</button>
					@endif
					<button type="button" class="btn btn-secondary" data-dismiss="modal">Cerrar</button>
				</div>
			</div>
		</div>
	</div>
@endsection

@section('scripts')
<script src="{!! asset_v('assets/js/gerencia.js') !!}"></script>
<script nonce="{!! csp_nonce() !!}">
	/*
	 * Pre-vencimientos: carga la lista (prevencimientos_datos), cuenta y suma cada chip, filtra la
	 * tabla por chip, tipo y texto, recalcula los totales de lo visible y arma el enlace de Excel con
	 * el mismo filtro. "Preparar aviso" pide el texto (prevencimientos_aviso), lo deja editable,
	 * lo copia al portapapeles y, si está habilitado, lo envía (prevencimientos_enviar).
	 */
	$(document).ready(function(){
		var filas = [], grupo = '';
		//Enlace a la ficha del cliente (ronda 7, operaciones) solo si el usuario tiene ese permiso
		var fichas = {!! $verFicha ? 'true' : 'false' !!};
		var tipos = { 1: 'Normal', 3: 'Mayores', 4: 'Vehículos' };
		var tonos = { urgente: 'danger', alerta: 'warning', preventivo: 'info', vencido: 'secondary' };

		function visibles() {
			var tipo = $('#pvTipo').val(), q = $('#pvBuscar').val().toLowerCase().trim();
			return filas.filter(function(f){
				return (!grupo || f.grupo === grupo) && (!tipo || String(f.tipo) === tipo)
					&& (!q || [f.numero, f.cliente, f.cedula, f.telefono].join(' ').toLowerCase().indexOf(q) >= 0);
			});
		}
		function pintar() {
			var v = visibles(), t = { capital: 0, prorroga: 0, peso: 0 };
			var html = v.map(function(f){
				t.capital += Number(f.capital); t.prorroga += Number(f.valor_prorroga); t.peso += Number(f.peso);
				var dias = Number(f.dias);
				return '<tr data-compra="' + f.compra_id + '" data-grupo="' + f.grupo + '"><td class="text-nowrap"><strong>' + Ger.e(f.numero) + '</strong> <small class="text-muted">' + Ger.e(tipos[f.tipo] || '') + '</small></td>'
					+ '<td>' + (fichas ? '<a href="' + base_url('ficha_cliente?cedula=' + encodeURIComponent(f.cedula)) + '" title="Ficha del cliente">' + Ger.e(f.cliente) + '</a>' : Ger.e(f.cliente)) + '<small class="d-block text-muted">' + Ger.e(f.cedula) + '</small></td><td class="text-nowrap">' + Ger.e(f.telefono || '—') + '</td>'
					+ '<td class="text-nowrap">' + Ger.e(f.vence) + '</td><td class="text-right"><span class="badge badge-' + tonos[f.grupo] + '">' + (dias < 0 ? 'hace ' + Math.abs(dias) : dias) + '</span></td>'
					+ '<td class="text-right">' + Ger.e(f.plazo) + '</td><td>' + Ger.e(f.clase) + '<small class="d-block text-muted">' + Ger.e(f.articulo || '') + '</small></td>'
					+ '<td class="text-right">' + Ger.num(f.prorrogas) + '</td><td class="text-right text-nowrap">' + Ger.pesos(f.valor_prorroga) + '</td>'
					+ '<td class="text-right text-nowrap">' + Ger.pesos(f.capital) + '</td><td class="text-right text-nowrap">' + Ger.num(f.peso, 2) + ' g</td>'
					+ '<td><button type="button" class="btn btn-secondary btn-sm btn-aviso" aria-label="Preparar aviso del contrato ' + Ger.e(f.numero) + '"><i class="fa fa-message" aria-hidden="true"></i> Preparar aviso</button></td></tr>';
			}).join('');
			$('#tblPv tbody').html(html || '<tr><td colspan="12" class="text-muted">No hay contratos con este filtro.</td></tr>');
			$('#pvTotales').html('<span class="badge badge-primary mr-2 mb-1" id="pvTotCantidad">' + Ger.num(v.length) + ' contratos</span>'
				+ '<span class="badge badge-green mr-2 mb-1" id="pvTotCapital">Capital ' + Ger.pesos(t.capital) + '</span>'
				+ '<span class="badge badge-info mr-2 mb-1" id="pvTotProrroga">Prórrogas (1 mes) ' + Ger.pesos(t.prorroga) + '</span>'
				+ '<span class="badge badge-yellow mr-2 mb-1" id="pvTotPeso">Peso ' + Ger.num(t.peso, 2) + ' g</span>');
			$('#pvExcel').attr('href', $('#pvExcel').data('base') + '?' + $.param({ grupo: grupo, vencidos: $('#pvVencidos').val() }));
			$('#pvChips [data-grupo]').each(function(){ $(this).attr('aria-pressed', $(this).data('grupo') === grupo ? 'true' : 'false'); });
		}
		function cargar() {
			Ger.json('prevencimientos_datos', { vencidos: $('#pvVencidos').val() }).done(function(r){
				filas = r.filas;
				$.each(tonos, function(g){
					var de = filas.filter(function(f){ return f.grupo === g; });
					var chip = $('#pvChip-' + g);
					chip.find('[data-cantidad]').text(Ger.num(de.length));
					chip.find('[data-valor]').text(Ger.pesos(de.reduce(function(s, f){ return s + Number(f.capital); }, 0)));
				});
				$('#pvInfo').text('Consulta: ' + r.ms + ' ms · a la fecha de trabajo ' + r.fecha);
				pintar();
				$('body').attr('data-prevencimientos', 'listo');
			}).fail(function(){ swal('Error', 'No se pudo cargar la lista.', 'error'); });
		}
		$('#pvChips').on('click', '[data-grupo]', function(){ grupo = grupo === $(this).data('grupo') ? '' : $(this).data('grupo'); pintar(); });
		$('#pvTodos').on('click', function(){ grupo = ''; $('#pvBuscar').val(''); $('#pvTipo').val(''); pintar(); });
		$('#pvTipo').on('change', pintar);
		$('#pvBuscar').on('input', pintar);
		$('#pvVencidos').on('change', cargar);
		$('#formPv').on('submit', function(e){ e.preventDefault(); });

		/* Aviso al cliente */
		$('#tblPv').on('click', '.btn-aviso', function(){
			var compra = $(this).closest('tr').data('compra');
			$.ajax({ type: 'post', url: base_url('prevencimientos_aviso'), dataType: 'json', data: { compra: compra } }).done(function(r){
				if (!r.ok) { swal('Aviso', r.mensaje, 'warning'); return; }
				$('#avisoCompra').val(compra);
				$('#avisoTelefono').text(r.telefono || 'sin teléfono');
				$('#avisoTexto').val(r.mensaje).trigger('input');
				$('#modalAvisoTitulo').text('Aviso del contrato ' + r.numero);
				$('#modalAviso').modal('show');
			}).fail(function(){ swal('Error', 'No se pudo preparar el aviso.', 'error'); });
		});
		$('#avisoTexto').on('input', function(){ $('#avisoLargo').text(this.value.length); });
		$('#btnCopiarAviso').on('click', function(){
			var texto = $('#avisoTexto').val();
			var listo = function(){ swal({ title: 'Copiado', text: 'El mensaje quedó en el portapapeles.', icon: 'success', timer: 1500 }); };
			if (navigator.clipboard && window.isSecureContext) {
				navigator.clipboard.writeText(texto).then(listo, function(){ $('#avisoTexto').trigger('select'); document.execCommand('copy'); listo(); });
			} else {
				$('#avisoTexto').trigger('select');
				document.execCommand('copy');
				listo();
			}
		});
		$('#btnEnviarSms, #btnEnviarWp').on('click', function(){
			var b = $(this).prop('disabled', true);
			$.ajax({ type: 'post', url: base_url('prevencimientos_enviar'), dataType: 'json',
				data: { compra: $('#avisoCompra').val(), canal: b.data('canal'), mensaje: $('#avisoTexto').val() } })
			.done(function(r){ swal(r.ok ? 'Enviado' : 'No se envió', r.mensaje, r.ok ? 'success' : 'warning'); })
			.fail(function(x){ swal('No se envió', (x.responseJSON && x.responseJSON.mensaje) || 'Error al enviar.', 'warning'); })
			.always(function(){ b.prop('disabled', false); });
		});
		cargar();
	});
</script>
</body>

</html>
@endsection
