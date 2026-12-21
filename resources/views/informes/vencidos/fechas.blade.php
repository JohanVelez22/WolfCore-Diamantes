{{-- C_ImprimirContratosVencidos::cargarFechas (referencia): informes/vencidos/V_Buscar_Fechas_Vencidos dentro del marco de CodeIgniter --}}
@extends('layouts.ci')

@section('contenido')
<!-- Main section-->
	<section class="section-container">
		<!-- Page content-->
		<div class="content-wrapper">
			<div class="content-heading">
				<div>
					{!! html_escape($tittle) !!} <i class="fa fa-upload"></i>
					<small>Listados de contratos por fecha de remate</small>
				</div>
			</div>
			<!-- START card-->
			<div class="card border-info mb-3">
				<!-- START card-header-->
				<div class="card-header bg-info text-white">
					<strong>
						Fechas de Remate <i class="fa fa-upload"></i>
					</strong>
				</div>
				<!--- END card-header ---->
				<!--- START card-body ---->
				<div class="card-body">
					<p class="text-muted mb-2">Elija la fecha de remate para abrir su listado de contratos.</p>
					<div class="dl-fechas-grid">
						@foreach ($fechas as $row)
						<a href="{!! base_url('imprimir_contratos_vencidos?fecha='.rawurlencode($row->retiro_fecha)) !!}" target="_blank" rel="noopener" class="btn btn-secondary"><i class="fa fa-calendar-check" aria-hidden="true"></i> {!! html_escape($row->retiro_fecha) !!}</a>
						@endforeach
					</div>
				</div>
			</div>		
			<!--- END CARD ---->
		</div>
	</section>
	<script nonce="{!! csp_nonce() !!}">
		//DataTables se carga desde vendor/ en V_Footer (conDatatables): funciona sin internet
		$(document).ready( function () {
			if ($('#miTabla').length && $.fn.DataTable) $('#miTabla').DataTable();
		} );
	</script>
<!-- END Main section-->@endsection

@section('scripts')
@include('informes.vencidos.script')
@endsection
