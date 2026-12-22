{{-- C_Informes::informeInventariosAppMovil: informes/inventario/V_Inventarios_App_Movil (referencia) dentro del marco de CodeIgniter --}}
@extends('layouts.ci')

@section('contenido')
	<!-- Main section-->
	<section class ="section-container">
		<!-- Page content-->
		<div class="content-wrapper">
			<div class="content-heading">
				<div>
					Informe Inventarios Realizados desde la App Móvil <i class="fas fa-file-alt"></i>
					<small>Conteos de inventario hechos desde el celular</small>
				</div>
			</div>
			<div class="container-fluid">
				{!! form_open('informe_inventarios_app', 'class="form-horizontal" id="informe_inventarios_app" data-dl-reenviar') !!}
					<!-- START card-->
					<div class="card border-primary mb-3">
						<!-- START card-header-->
						<div class="card-header bg-primary text-white">
							<strong>
								Inventarios desde la App Móvil <i class="fas fa-calendar-check"></i>
							</strong>
						</div>
						<!-- END card-header-->
						<!-- START card-body-->
						<div class="card-body">
							<div class="form-group row mb-4">
								<label for="inventariosCerrados" class="col-sm-2 col-md-2 col-lg-2 col-form-label font-weight-bold text-center"> Inventarios Cerrados </label>
								<div class="col-lg-10 col-md-10 col-sm-10">
									<div class="input-group mb-1">
										<div class="input-group-prepend">
											<div class="input-group-text">
												<i class="fas fa-clipboard-list"></i>
											</div>
										</div>
											<select name="inventariosCerrados" id="inventariosCerrados" class="form-control" required>
												<option value="">Seleccione un inventario</option>
												@php $fechaInicio = ''; 
													$fechaCierre = ''; 
													foreach ($inventarios as $row) {
														$fechaInicio = explode(' ', $row->fechaIncio); 
														$fechaCierre = explode(' ', $row->fechaCierre); 
														echo'<option value="'.html_escape($row->idInventario).'">Inventario '.html_escape($row->idInventario).': Fecha de inicio:'.html_escape($fechaInicio[0])." | Fecha de cierre: ".html_escape($fechaCierre[0]).'</option>';
													} @endphp
											</select>
									</div>
								</div>
							</div>
						</div>
						<!-- END card-body-->
						<!-- START card-footer-->
						<div class="card-footer bg-primary">
							<button type="submit" class="btn btn-success btn-lg"> 
								<em class="fa fa-file-pdf"></em> Generar 
							</button>
							<button type="button" class="btn btn-secondary btn-lg"> 
								<em class="fa fa-times-circle"></em> Cancelar 
							</button>
						</div>
						<!-- END card-footer-->
					{!! form_close() !!}
				</div>
			</div>
		</div>
	</section>
	<!-- END Main section-->
@endsection

@section('scripts')
@include('informes.inventario.script')
@endsection
