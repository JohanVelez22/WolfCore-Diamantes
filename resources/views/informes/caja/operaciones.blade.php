{{-- C_InformesCaja::informeCaja por operación (referencia): informes/caja/V_CajaOperaciones; la tabla sale de renovaciones, retroventas, ventas, recibidos o movimientos --}}
@php $sesion = app(\App\Support\CodeIgniter\SesionCi::class); @endphp
@extends('layouts.ci')

@section('contenido')
	<!-- Main section-->
	<section class ="section-container">
		<!-- Page content-->
		<div class="content-wrapper">
			<div class="content-heading">
				<div>
					{{ \App\Support\Interfaz::nueva() ? 'Informe de Caja' : 'Informes y Reportes Detallado' }} <i class="fas fa-file-alt"></i>
					<small>Operaciones del rango elegido, por tipo</small>
				</div>
			</div>
			<div class="container-fluid">
				<!-- START card-->
				<div class="card mb-3">
					<!-- START card-header-->
					<div class="card-header">
						<p class="text-center">
							@if ($sesion->get('negocio')!=$sesion->get('negocioPropietario'))
								<b>{!! html_escape($sesion->get('negocioPropietario')) !!}</b>
								<br>
							@endif
							<b>{!! html_escape($sesion->get('negocio')) !!}</b>
							<br>
							<b>{!! html_escape($sesion->get('negocioNit')) !!}</b>
							<br>
							<b>{!! html_escape($sesion->get('negocioDireccion')) !!}</b>
							<br>
							<b>{!! html_escape($sesion->get('negocioTelefono')) !!}</b>
						</p>
						<p class="text-center font-weight-bold">
							{!! html_escape($tittle) !!}
						</p>
						<p class="text-right">
							<span class="text-right">
								<b> Impresión:</b> {!! date('Y-m-d') !!}
								<br>
								<b> Fecha:</b> {!! html_escape($datosReporte['fechaReporte']) !!}
							</span>
						</p>
					</div>
					<!-- END card-header-->
					<!-- START card-body-->
					<div class="card-body">
						<div class="table-responsive">
							<!-- Tablas de Diferentes Tipos de Movimientos-->
							@if ($datosReporte['operacionTipo']==1)
								@include('informes.caja.renovaciones')
							@elseif ($datosReporte['operacionTipo']==2)
								@include('informes.caja.retroventas')
							@elseif ($datosReporte['operacionTipo']==3)
								@include('informes.caja.ventas')
							@elseif ($datosReporte['operacionTipo']==4)
								@include('informes.caja.recibidos')
							@elseif ($datosReporte['operacionTipo']==5 || $datosReporte['operacionTipo']==6)
								@include('informes.caja.movimientos')
							@endif
						</div>
					</div>
					<!-- END card-body-->
				</div>
			</div>
		</div>
	</section>
	<!-- END Main section-->
@endsection

@section('scripts')
@include('informes.caja.script')
@endsection
