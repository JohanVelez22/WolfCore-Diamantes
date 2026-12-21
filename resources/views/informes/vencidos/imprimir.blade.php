{{-- C_ImprimirComprasVencidas (referencia): informes/vencidos/V_Imprimir_Vencidos dentro del marco de CodeIgniter --}}
@php $sesion = app(\App\Support\CodeIgniter\SesionCi::class); @endphp
@extends('layouts.ci')

@section('contenido')
<!-- Main section-->
	<section class="section-container">
		<!-- Page content-->
		<div class="content-wrapper">
			<div class="content-heading">
				<div>
					{!! html_escape($tittle) !!} <i class="fa fa-upload"></i>
					<small>Listado de vencidos para imprimir y firmar</small>
				</div>
			</div>
			<!-- START card-->
			<div class="card border-info mb-3">
				<!-- START card-header-->
				<div class="card-header bg-info text-white">
					<strong>
						Información de los Retiros <i class="fa fa-upload"></i>
					</strong>
				</div>
				<!--- END card-header ---->
				<!--- START card-body ---->
				<form action="{!! base_url('guardar_retroventa_vencida_auto') !!}" method="post">
					<div class="card-body text-dark bg-secondary">
						<div class="form-inline mb-4">
							<label for="fechaVencidos" class="col-sm-2 col-md-2 col-lg-2 col-form-label font-weight-bold text-center">
								Fecha
							</label>
							<div class="col-lg-4 col-md-4 col-sm-4">
								<div class="input-group mb-2">
									<div class="input-group-prepend">
										<div class="input-group-text">
											<i class="fa fa-calendar-check"></i>
										</div>
									</div>
									{!! form_input($fechaRetiros = array(
											'type'     => 'date',
											'id'       => 'fechaVencidos',
											'name'     => 'fechaVencidos',
											'class'    => 'form-control',
											'value'    => $sesion->get('fechaUsuario'),
											'required' => 'ok'
										)) !!}
									{!! form_input($tipoVencidos = array(
											'type'  => 'hidden',
											'id'    => 'tipoVencidos',
											'name'  => 'tipoVencidos',
											'value' => $tipoCompras
										)) !!}
									{!! form_input($campoRuta = array(
											'type'  => 'hidden',
											'id'    => 'ruta',
											'name'  => 'ruta',
											'value' => $ruta
										)) !!}
								</div>
							</div>
							<button id="btnConsultarRetirosVencidos" type="button" class="btn btn-primary mb-2"> 
								<em class="fa fa-search"></em> Buscar 
							</button>
						</div>
						<div class="table-responsive">
							<table class="table table-sm table-hover text-center" id="tblImpresionVencidos" width="100%">
								<caption>{!! html_escape($tittle) !!}</caption>
								<thead>
									<tr class="table-dark">
										<th class="text-dark">Imprimir </th>
										<th class="text-dark">Compra</th>
										<th class="text-dark">Descripción</th>
										<th class="text-dark">Valor</th>
										<th class="text-dark">Sobrecosto</th>
										<th class="text-dark">Total</th>
									</tr>
								</thead>
								<tbody class="text-center" id="comprasVencidas">
								</tbody>
							</table>
						</div>
					</div>
					<!-- END card-body-->
					<div class="card-footer bg-info">
						<div class="dl-acciones">
							<button type="submit" class="btn btn-secondary btn-lg" id="btnImprimirVencidos"> 
								<em class="fa fa-print"></em> Imprimir 
							</button>
							<button type="reset" class="btn btn-secondary btn-lg"> 
								<em class="fas fa-times-circle"></em> Cancelar 
							</button>
						</div>
					</div>
				</form>
			</div>		
			<!--- END CARD ---->
		</div>
	</section>
<!-- END Main section-->@endsection

@section('scripts')
@include('informes.vencidos.script')
@endsection
