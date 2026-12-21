{{-- C_InformeInventario: informes/inventario/V_Informe_Inventario (referencia) dentro del marco de CodeIgniter --}}
@php $sesion = app(\App\Support\CodeIgniter\SesionCi::class); @endphp
@extends('layouts.ci')

@section('contenido')
	<!-- Main section-->
	<section class ="section-container">
		<!-- Page content-->
		<div class="content-wrapper">
			<div class="content-heading">
				<div>
					{!! html_escape($tittle) !!} <i class="fas fa-file-alt"></i>
					<small>Artículos del inventario según los filtros</small>
				</div>
			</div>
			<div class="container-fluid">
				<!-- START card-->
				<div class="card mb-3">
					<!-- START card-header-->
					<div class="card-header">
						<p class="text-center">
							@if (isset($global) && $global == true)
								<b>Informe Global de las Compraventas:</b><br>
								@foreach ($negociosGlobal as $n)
									<b>{!! html_escape($n->negocio_globus.'-'.$n->nombre) !!}</b><br>
								@endforeach
							@else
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
							@endif
						</p>
						<p class="text-center font-weight-bold">
							{!! html_escape($subtittle) !!}
						</p>
						<p class="text-right">
							<span class="text-right">
								<b> Impresión:</b> {!! date('Y-m-d') !!}
							</span>
						</p>
						<p class="text-left">
						</p>
					</div>
					<!-- END card-header-->
					<!-- START card-body-->
					<div class="card-body">
						<div class="table-responsive">
							<!-- Tablas de Diferentes Tipos de Inventarios-->
							@if ($inventarioTipo==1)
								@include('informes.inventario.descripcion')
							@elseif ($inventarioTipo==2)
								@include('informes.inventario.detallado')
							@elseif ($inventarioTipo==3)
								@include('informes.inventario.vehiculo_descripcion')
							@elseif ($inventarioTipo==4)
								@include('informes.inventario.vehiculo_detallado') 
							@elseif ($inventarioTipo==5)
								@include('informes.inventario.acumulado')
							@elseif ($inventarioTipo==6)
								@include('informes.inventario.formulario_almacen')
							@elseif ($inventarioTipo==7)
								{{-- 7: inventario con la app móvil (informe_inventarios_app), sigue en CodeIgniter --}}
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
@include('informes.inventario.script')
@endsection
