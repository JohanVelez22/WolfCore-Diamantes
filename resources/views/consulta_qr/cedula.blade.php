{{-- consulta_qr/V_consulta_cedula_qr (Proyectodiamantes 3.9.0): logo del negocio y formulario de la cédula. --}}
<section class="section-container">

	<div class="text-center bg-primary">
		@if (!empty($negocio))
			<img class="block-center rounded" src="{!! base_url('assets/img/'.$negocio.'/2.png') !!}" alt="El Diamante - Joyería y Compraventa" height="100">
		@else
			<img class="block-center rounded" src="{!! base_url('assets/img/D01/2.png') !!}" alt="El Diamante - Joyería y Compraventa" height="100">
		@endif
	</div>

	<div class="row justify-content-center ">
		<form action="{!! base_url('consulta_vista_cedula') !!}" method="post">
			<div class="input-group margin w-100 p-3">
				<div class="input-group-prepend">
					<div class="input-group-text">
						<i class="fa fa-id-card"></i>
					</div>
				</div>
				<input type="text" name="Cedula" id="cedula" placeholder="Ingrese la cédula" class="form-control" pattern="[0-9]{4,20}" required>
				<span class="input-group-btn">
					<button type="submit" class="btn btn-primary">Buscar</button>
				</span>
			</div>
		</form>
	</div>
</section>