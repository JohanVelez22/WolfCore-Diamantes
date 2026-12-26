{{-- C_BajaCompras (referencia): compras/baja/V_Constancia_Baja dentro del marco de CodeIgniter --}}
@php $sesion = app(\App\Support\CodeIgniter\SesionCi::class); $consulta = request()->query->all(); @endphp
@extends('layouts.ci')

@section('contenido')
	@php /*
		 * Constancia de baja (GET constancia_baja?compra=<id>). Datos: C_BajaCompras::constancia
		 * ($baja, $articulos). Se imprime con el botón (la skin imprime en blanco y negro sin menú).
		 */; @endphp
	<section class="section-container">
		<div class="content-wrapper">
			<div class="content-heading">
				<div>
					Constancia de Baja
					<small>Compra {!! (int) $baja->compra_compra !!} · {!! html_escape($baja->tipo) !!}</small>
				</div>
				<div class="ml-auto d-print-none">
					<a href="{!! base_url($baja->fk_tipo_compra == 5 ? 'baja_compras_almacen_mayores' : 'baja_compras_almacen') !!}" class="btn btn-secondary"><i class="fa fa-arrow-left"></i> Dar de Baja</a>
					<button type="button" class="btn btn-primary" id="btnImprimirConstancia" data-dl-click="window.print();"><i class="fa fa-print"></i> Imprimir</button>
				</div>
			</div>
			<div class="container-fluid">
				<div class="card mb-3" id="constanciaBaja">
					<div class="card-header"><i class="fa fa-thumbs-down"></i> Compra {!! (int) $baja->compra_compra !!} dada de baja</div>
					<div class="card-body">
						<div class="row mb-3">
							<div class="col-sm-6 col-md-3"><small class="text-muted d-block">Punto</small><strong>{!! html_escape($baja->negocio_globus) !!}</strong></div>
							<div class="col-sm-6 col-md-3"><small class="text-muted d-block">Fecha de la compra</small><strong>{!! html_escape($baja->compra_fechaco) !!}</strong></div>
							<div class="col-sm-6 col-md-3"><small class="text-muted d-block">Fecha de la baja</small><strong id="constanciaFecha">{!! html_escape($baja->fecha_baja) !!}</strong></div>
							<div class="col-sm-6 col-md-3"><small class="text-muted d-block">{{ empty($solicitud) ? 'Dada de baja por' : 'Aprobada por' }}</small><strong>{!! html_escape($baja->usuario_usuario ?: '—') !!}</strong> <small>{!! html_escape($baja->usuario_nombre) !!}</small></div>
						</div>
						@if (! empty($solicitud))
						<p class="mb-3" id="constanciaSolicitud">Solicitud N.º {{ $solicitud->peticion_id }}, hecha por <strong>{{ $solicitud->solicita }}</strong> {{ $solicitud->solicita_nombre }} el {{ $solicitud->fecha }}.@if ($solicitud->peticion_respuesta) Nota del administrador: {{ $solicitud->peticion_respuesta }}@endif</p>
						@endif
						<div class="table-responsive">
							<table class="table table-sm">
								<thead>
									<tr><th>Artículo</th><th>Grupo</th><th>Subgrupo</th><th>Detalle</th><th class="text-right">Peso estimado</th><th class="text-right">Peso</th><th class="text-right">Valor</th></tr>
								</thead>
								<tbody>
									@foreach ($articulos as $a)
										<tr>
											<td>{!! (int) $a->deco_conse !!}</td>
											<td>{!! html_escape($a->grupo) !!}</td>
											<td>{!! html_escape($a->subgrupo) !!}</td>
											<td>{!! html_escape($a->deco_descrip) !!}</td>
											<td class="text-right">{!! $a->deco_peso_oro !== null ? html_escape($a->deco_peso_oro) : '';/* seguro: html_escape o vacío */ !!}</td>
											<td class="text-right">{!! $a->deco_peso !== null ? html_escape($a->deco_peso) : '';/* seguro: html_escape o vacío */ !!}</td>
											<td class="text-right">{!! pesos((float) $a->deco_valor) !!}</td>
										</tr>
									@endforeach
								</tbody>
							</table>
						</div>
						<div class="row mb-3">
							<div class="col-sm-4"><small class="text-muted d-block">Costo (valor de la compra)</small><strong>$ {!! pesos((float) $baja->compra_valorico) !!}</strong></div>
							<div class="col-sm-4"><small class="text-muted d-block">Valor de venta</small><strong>$ {!! pesos((float) $baja->compra_valsal) !!}</strong></div>
							<div class="col-sm-4"><small class="text-muted d-block">Origen</small><strong>{!! $baja->fk_compra_origen ? 'Rematado al almacén' : 'Compra directa' !!}</strong></div>
						</div>
						<small class="text-muted d-block">Motivo</small>
						<p class="font-weight-bold" id="constanciaMotivo">{!! html_escape((! empty($solicitud) ? $solicitud->peticion_motivo : $baja->motivo) ?: 'Sin motivo registrado (baja anterior a noviembre de 2026)') !!}</p>
						<div class="row mt-5">
							<div class="col-6 text-center"><hr class="mb-1">Responsable</div>
							<div class="col-6 text-center"><hr class="mb-1">Administrador</div>
						</div>
					</div>
				</div>
			</div>
		</div>
	</section>
</body>

</html>
@endsection
