{{-- C_ArticulosOtras (referencia): compras/consultas/V_Articulos_Otras dentro del marco de CodeIgniter (sin modal de negocio, como el original) --}}
@extends('layouts.ci')

@section('contenido')
@php /*
 * Consultas › Otras Compraventas (C_ArticulosOtras, permiso 130): filtros y resultados.
 * $negocios, $grupos, $negocioSesion, $limite.
 */; @endphp
	<section class="section-container">
		<div class="content-wrapper">
			<div class="content-heading">
				<div>Artículos en otras compraventas
					<small>Busque por grupo, peso o valor en los demás negocios del grupo</small>
				</div>
			</div>
			<div class="card mb-3">
				<div class="card-header"><i class="fa fa-filter" aria-hidden="true"></i> ¿Qué busca?</div>
				<div class="card-body">
					<form id="aoFiltros" class="dl-ao-filtros" autocomplete="off" novalidate>
						<fieldset class="dl-ao-campo dl-ao-ancho">
							<legend>Compraventas <small class="text-muted">(sin marcar = todas las demás)</small></legend>
							<div class="dl-ao-negocios">
								@foreach ($negocios as $n)
									@if ((int) $n->negocio_id !== $negocioSesion)
										<label class="dl-ao-negocio"><input type="checkbox" name="negocios[]" value="{!! (int) $n->negocio_id !!}"> <span>{!! html_escape($n->nombre) !!}</span></label>
									@endif
								@endforeach
							</div>
						</fieldset>
						<div class="dl-ao-campo">
							<label for="aoEstado">Artículos</label>
							<select id="aoEstado" name="estado" class="form-control">
								<option value="venta">Para venta (almacén)</option>
								<option value="contrato">En contrato vigente</option>
							</select>
						</div>
						<div class="dl-ao-campo">
							<label for="aoGrupo">Grupo</label>
							<select id="aoGrupo" name="grupo" class="form-control">
								<option value="">Todos</option>
								@foreach ($grupos as $g)
									<option value="{!! (int) $g->grupo_id !!}">{!! html_escape($g->grupo_nombre) !!}</option>
								@endforeach
							</select>
						</div>
						<div class="dl-ao-campo">
							<label for="aoTexto">Descripción</label>
							<input type="text" id="aoTexto" name="texto" class="form-control" maxlength="60" placeholder="Ej.: anillo, 18K, cadena">
						</div>
						<fieldset class="dl-ao-campo dl-ao-rango">
							<legend>Peso real (gramos)</legend>
							<div class="dl-ao-par">
								<input type="text" name="peso_min" class="form-control" inputmode="decimal" placeholder="Desde" aria-label="Peso real desde">
								<span aria-hidden="true">a</span>
								<input type="text" name="peso_max" class="form-control" inputmode="decimal" placeholder="Hasta" aria-label="Peso real hasta">
							</div>
						</fieldset>
						<fieldset class="dl-ao-campo dl-ao-rango">
							<legend>Valor ($)</legend>
							<div class="dl-ao-par">
								<input type="text" name="valor_min" class="form-control dl-ao-pesos" inputmode="numeric" placeholder="Desde" aria-label="Valor desde">
								<span aria-hidden="true">a</span>
								<input type="text" name="valor_max" class="form-control dl-ao-pesos" inputmode="numeric" placeholder="Hasta" aria-label="Valor hasta">
							</div>
						</fieldset>
						<div class="dl-ao-acciones">
							<button type="submit" class="btn btn-primary btn-lg"><i class="fa fa-magnifying-glass" aria-hidden="true"></i> Buscar</button>
							<button type="reset" class="btn btn-secondary btn-lg">Limpiar</button>
						</div>
					</form>
				</div>
			</div>
			<div class="card">
				<div class="card-header"><i class="fa fa-gem" aria-hidden="true"></i> Resultados <span id="aoResumen" class="text-muted"></span></div>
				<div class="card-body">
					<div class="table-responsive">
						<table class="table table-sm table-hover dl-tabla-contratos" id="aoTabla">
							<thead><tr><th>Compraventa</th><th>Número</th><th>Artículo</th><th class="text-right">Peso real</th><th class="text-right">Peso estimado</th><th class="text-right" id="aoColValor">Precio de venta</th><th>Fecha</th></tr></thead>
							<tbody id="aoCuerpo"><tr><td class="dl-vacio" colspan="7">Elija los filtros y pulse Buscar.</td></tr></tbody>
						</table>
					</div>
				</div>
			</div>
		</div>
	</section>
	<script nonce="{!! csp_nonce() !!}">
		$(function () {
			var LIMITE = {!! (int) $limite !!};
			var esc = function (t) { return $('<div>').text(t == null ? '' : String(t)).html(); };
			var pesos = function (v) { return '$' + Math.round(Number(v) || 0).toLocaleString('es-CO'); };
			var gramos = function (v) { return v === null || v === undefined || Number(v) === 0 ? '—' : Number(v).toLocaleString('es-CO') + ' g'; };
			$('.dl-ao-pesos').on('input', function () { var d = this.value.replace(/[^0-9]/g, ''); this.value = d ? Number(d).toLocaleString('es-CO') : ''; });
			$('#aoFiltros').on('reset', function () { setTimeout(function () { $('#aoCuerpo').html('<tr><td class="dl-vacio" colspan="7">Elija los filtros y pulse Buscar.</td></tr>'); $('#aoResumen').text(''); }, 0); });
			$('#aoFiltros').on('submit', function (e) {
				e.preventDefault();
				var venta = $('#aoEstado').val() !== 'contrato';
				$('#aoColValor').text(venta ? 'Precio de venta' : 'Valor prestado');
				$('#aoCuerpo').html('<tr><td class="dl-vacio" colspan="7"><i class="fa fa-spinner fa-spin" aria-hidden="true"></i> Buscando…</td></tr>');
				$.getJSON(base_url() + 'articulos_otras_buscar', $(this).serialize()).done(function (r) {
					if (!r || !r.ok) { $('#aoCuerpo').html('<tr><td class="dl-vacio text-danger" colspan="7">' + esc((r && r.mensaje) || 'No se pudo buscar.') + '</td></tr>'); $('#aoResumen').text(''); return; }
					if (!r.filas.length) { $('#aoCuerpo').html('<tr><td class="dl-vacio" colspan="7">No hay artículos con esos filtros.</td></tr>'); $('#aoResumen').text('· 0 artículos'); return; }
					$('#aoResumen').text('· ' + r.filas.length.toLocaleString('es-CO') + ' artículo(s)' + (r.mas ? ' (se muestran los primeros ' + LIMITE + '; afine los filtros)' : ''));
					$('#aoCuerpo').html(r.filas.map(function (a) {
						return '<tr><td><b>' + esc(a.codigo) + '</b><br><small>' + esc(a.negocio) + '</small></td>'
							+ '<td>' + esc(a.numero) + '<br><small>' + esc(a.tipo) + (a.sede_compra ? '<br>Trasladado de ' + esc(a.sede_compra) : '') + '</small></td>'
							+ '<td class="dl-celda-texto"><b>' + esc(a.subgrupo || a.grupo) + '</b><br>' + esc(a.descripcion) + '</td>'
							+ '<td class="text-right text-nowrap">' + gramos(a.peso_real) + '</td>'
							+ '<td class="text-right text-nowrap">' + gramos(a.peso_estimado) + '</td>'
							+ '<td class="text-right text-nowrap"><b>' + pesos(venta ? a.precio_venta : a.valor) + '</b></td>'
							+ '<td class="text-nowrap">' + esc(a.fecha) + '</td></tr>';
					}).join(''));
				}).fail(function () {
					$('#aoCuerpo').html('<tr><td class="dl-vacio text-danger" colspan="7">No se pudo buscar. Revise la conexión e intente de nuevo.</td></tr>');
				});
			});
		});
	</script>
@endsection
