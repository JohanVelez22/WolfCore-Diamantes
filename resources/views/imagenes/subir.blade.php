@extends('layouts.ci')

{{-- imagenes/V_Imagenes (Proyectodiamantes 3.9.0). --}}
@php $sesion = app(\App\Support\CodeIgniter\SesionCi::class); @endphp
@section('contenido')
<!-- Main section-->
	<section class="section-container">
		<!-- Page content-->
		<div class="content-wrapper">
			<div class="content-heading">
				<div>
					{!! html_escape($tittle) !!} <i class="fas fa-images"></i>
				</div>
			</div>
			{{-- Los avisos de esta pantalla salen en SweetAlert (al final): no se repiten con V_Alertas. --}}
			<!-- START card-->
			<div class="card bg-gray-light">
				<!-- START card-header-->
				<div class="card-header">
					<strong>
						Imágenes de Compras <i class="fas fa-images"></i>
					</strong>
				</div>
				<!-- END card-header-->
				{!! form_open_multipart(base_url('imagenes/C_Imagenes/subirImagen')) !!}
					<!-- START card-body-->
					<div class="card-body bg-secondary" id="comprasAlmacenConsultas">
						<div class="form-inline mb-2">
							<label for="imagen" class="col-sm-4 col-md-4 col-xl-4 col-form-label font-weight-bold">
								Imágenes de Compras
								<br>
								<small>Permite formatos jpg, png y hasta 3 imágenes</small>
							</label>
							<div class="col-lg-4 col-md-4 col-sm-4">
								<div class="input-group mb-1">
									<div class="input-group-prepend">
										<div class="input-group-text">
											<i class="fas fa-image"></i>
										</div>
									</div>
									<input class="form-control filestyle"  type="file" data-input="false" name="imagen[]" data-classbutton="btn btn-secondary" data-classinput="form-control inline" data-text="" data-icon="&lt;span class='fa fa-upload mr-2'&gt;&lt;/span&gt;" accept="image/jpg, image/png, image/jpeg, image/gif" multiple required>
									<input type="hidden" name="idCompra" value="{!! html_escape((string) $idCompraTexto) !!}">
									<input type="hidden" name="MAX_FILE_SIZE" value="10000000000" />
								</div>
							</div>
						</div>
					</div>
					<!-- END card-footer-->
					<!-- START card-footer-->
					<div class="card-footer">
						<div class="dl-acciones">
							<button type="submit" class="btn btn-success btn-lg"> 
								<i class="fas fa-upload"></i> Subir 
							</button>
						</div>
					</div>
					<!-- END card-footer-->
				{!! form_close() !!}
			</div>
			<!--- END CARD ---->
		</div>
	</section>
<!-- END Main section-->
{{-- avisoMostrado lo pasa el controlador: el resultado de la subida lo muestra esta pantalla (SweetAlert lo carga V_Footer). --}}
<script nonce="{!! csp_nonce() !!}">
	document.addEventListener("DOMContentLoaded", function () {
		@if ($sesion->flashdata('ok'))
			swal("¡Hecho!", "{!! js_texto($sesion->flashdata('ok')) !!}", "success");
		@elseif ($sesion->flashdata('alerta'))
			swal("¡Error!", "{!! js_texto($sesion->flashdata('alerta')) !!}", "error");
		@endif
	});
</script>
@endsection
