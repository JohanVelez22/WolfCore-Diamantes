{{-- consulta_qr/V_datos_contrato (Proyectodiamantes 3.9.0): estado, valores, artículos y prórrogas del contrato, o el aviso. --}}
<div class="container">
	<div class="row justify-content-center">
		<h1 class="text-info">Estado del contrato: </h1>
	</div>
</div>
<div class="container">
	<div class="row justify-content-center">
		<h1 class="text-info"> {!! html_escape(isset($estadoCompra) ? $estadoCompra : '') !!}</h1>
	</div>
</div>
<div class="row justify-content-center">
	<h1 class="text-danger">{!! isset($compraCompra) ? html_escape($compraCompra) : (isset($error) && $error !== 'Error' ? html_escape($error) : '¡No hay resultado!') !!}</h1>
</div>
<!-- Sección de contacto por WhatsApp -->
<div class="container">
	<div class="alert alert-secondary text-center" role="alert">
		@php if (!isset($idNegocio) || $idNegocio != "D14") {; @endphp
			<h4 class="text-dark">
				📢 ¿Tienes dudas? Contáctanos por WhatsApp al </br>
				<a href="https://wa.me/3112388491" target="_blank" class="text-success font-weight-bold">
					+57 311 238 8491
				</a>
			</h4>
		@php } else {; @endphp
			<h4 class="text-dark">
				📢 ¿Tienes dudas? Contáctanos por WhatsApp al </br>
				<a href="https://wa.me/3103702153" target="_blank" class="text-success font-weight-bold">
					+57 310 370 2153
				</a>
			</h4>
		@php } @endphp
	</div>
</div>
<br>
<div class="container">
	<div class="row">
		@if (!isset($error))
			<div class="col-sm-6">
				<div class="card bg-secondary border-warning">
					<div class="card-header bg-warning text-center text-white text-white">
						<strong>
							Información del Contrato <i class="far fa-newspaper"></i>
						</strong>
					</div>
					<div class="col-12">
						<label for="fecha" class=" col-form-label font-weight-bold text-center"> Fecha Inicio
						</label>

						<div class="input-group ">
							<div class="input-group-prepend">
								<div class="input-group-text">
									<i class="fa fa-calendar-check"></i>
								</div>
							</div>
							<input type="text" class="form-control" name="fechaIncio" id="" value="@php if (isset($fechaInicio)) {
																										echo html_escape($fechaInicio);
																									} @endphp" disabled>
						</div>

						<label for="vencimiento" class=" col-form-label font-weight-bold text-center"> Fecha
							Vencimiento </label>

						<div class="input-group ">
							<div class="input-group-prepend">
								<div class="input-group-text">
									<i class="fa fa-calendar-times"></i>
								</div>
							</div>
							<input type="text" class="form-control" name="fechaVencimiento" id="" value="@php if (isset($fechaVencimiento)) {
																												echo html_escape($fechaVencimiento);
																											} @endphp" disabled>
						</div>

						<label for="valor" class=" col-form-label font-weight-bold text-center"> Valor
							Contrato </label>

						<div class="input-group mb-2">
							<div class="input-group-prepend">
								<div class="input-group-text">
									<i class="fa fa-money-bill-alt"></i>
								</div>
							</div>
							<input type="text" class="form-control" name="fechaVencimiento" id="" value="@php if (isset($valorContrato)) {
																												echo html_escape($valorContrato);
																											} @endphp" disabled>
						</div>


						<label for="retroventa" class=" col-form-label font-weight-bold text-center"> Total
							Retiro</label>

						<div class="input-group mb-2">
							<div class="input-group-prepend">
								<div class="input-group-text">
									<i class="fa fa-upload"></i>
								</div>
							</div>
							<input type="text" class="form-control" name="fechaVencimiento" id="" value="@php if (isset($valorRetiro)) {
																												echo html_escape($valorRetiro);
																											} @endphp" disabled>
						</div>

						<label for="porcentaje" class=" col-form-label font-weight-bold text-center">
							Porcentaje </label>
						<div class="input-group mb-2">
							<div class="input-group-prepend">
								<div class="input-group-text">
									<i class="fa fa-percent"></i>
								</div>
							</div>
							<input type="text" class="form-control" name="fechaVencimiento" id="" value="@php if (isset($porcentaje)) {
																												echo html_escape($porcentaje);
																											} @endphp" disabled>
						</div>

					</div>
				</div>
			</div>
			<div class="col-sm-6">
				<div class="card bg-secundary border-info">
					<div class="card-header bg-info text-center text-white text-white">
						<strong>
							Información <i class="fa fa-info-circle"></i>
						</strong>
					</div>
					<div class="card-body">
						<div class="row">
							<div class="col-12">
								<div class="nav-tabs-custom">
									<ul class="nav nav-tabs">
										<li> <a class="nav-link active" href="#articulos" data-toggle="tab">Artículos</a></li>
										<li><a class="nav-link " href="#prorrogas" data-toggle="tab">Prórrogas</a></li>
									</ul>
									<div class="tab-content">
										<div class="tab-pane active" id="articulos">
											<div class="card border-0">
												<div class="card-header bg-transparent px-0">
													<h3 class="h5 mb-0">Artículos</h3>
												</div>
												<div class="card-body">
													<div id="acordeonArticulos">
														@if ($tipoCompra == '4')
															@php $i = 0; @endphp
															@php foreach ($descripcion as $row) {; @endphp
																@php $i++; @endphp
																<div class="card mb-2">
																	<div class="card-header">
																		<h4 class="h6 mb-0">
																			<a data-toggle="collapse" data-parent="#acordeonArticulos" href="#articulo{!! html_escape($i) !!}">
																				<strong>{!! html_escape($row->clase) !!}</strong> - <small>{!! html_escape($row->placa) !!}</small>
																			</a>
																		</h4>
																	</div>
																	<div id="articulo{!! html_escape($i) !!}" class="collapse show">
																		<div class="card-body">
																			<b>Marca:</b> {!! html_escape($row->marca) !!}<br>
																			<b>Modelo:</b> {!! html_escape($row->modelo) !!}<br>
																			<b>Cilindraje:</b> {!! html_escape($row->cilindraje) !!}<br>
																			<b>Chasis No:</b> {!! html_escape($row->chasis) !!}<br>
																			<b>Motor No:</b> {!! html_escape($row->motor) !!}<br>
																		</div>
																	</div>
																</div>
															@php } @endphp
														@endif
														@if ($tipoCompra == '1' || $tipoCompra == '3')
															@php $i = 0; @endphp
															@php foreach ($descripcion as $row) {; @endphp
																@php $i++; @endphp
																<div class="card mb-2">
																	<div class="card-header">
																		<h4 class="h6 mb-0">
																			<a data-toggle="collapse" data-parent="#acordeonArticulos" href="#articulo{!! html_escape($i) !!}">
																				<strong>{!! html_escape($row->subgrupo) !!}</strong> <small>{!! html_escape($row->descripcion) !!}</small>
																			</a>
																		</h4>
																	</div>
																	<div id="articulo{!! html_escape($i) !!}" class="collapse show">
																		<div class="card-body">
																			Por valor de ${!! pesos($row->valor) !!}
																			@php if (isset($row->peso)) {; @endphp
																				Peso en Gramos: {!! html_escape($row->peso) !!}
																			@php } @endphp
																		</div>
																	</div>
																</div>
															@php } @endphp
														@endif
													</div>
												</div>
											</div>
										</div>
										<div class="tab-pane" id="prorrogas">
											<div class="card border-0">
												<div class="card-header bg-transparent px-0">
													<h3 class="h5 mb-0">Prórrogas</h3>
												</div>
												<div class="card-body">
													<div id="acordeonProrrogas">
														@php $i = 0; @endphp
														@php foreach ($listadoProrrogas as $row) {; @endphp
															@php $i++; @endphp
															<div class="card mb-2">
																<div class="card-header">
																	<h4 class="h6 mb-0">
																		<a data-toggle="collapse" data-parent="#acordeonProrrogas" href="#prorroga{!! html_escape($i) !!}">
																			@php if($tipoCompra == '1' ){; @endphp
																				<strong>N° Factura {!! html_escape($row->factura_factura) !!} - </strong><small>Fecha:{!! html_escape($row->prorroga_fecha) !!}</small>
																			@php }else{; @endphp
																				<strong>N° Prórroga {!! html_escape($row->numero_prorroga) !!} - </strong><small>Fecha:{!! html_escape($row->prorroga_fecha) !!}</small>
																			@php } @endphp
																		</a>
																	</h4>
																</div>
																<div id="prorroga{!! html_escape($i) !!}" class="collapse show">
																	<div class="card-body">
																		Valor: ${!! pesos($row->prorroga_valor) !!}
																		- Meses: {!! html_escape($row->prorroga_meses) !!}
																	</div>
																</div>
															</div>
														@php } @endphp
													</div>
												</div>
											</div>
										</div>
									</div>
								</div>
							</div>
						</div>
					</div>
				</div>
			</div>
		@endif
	</div>
</div>