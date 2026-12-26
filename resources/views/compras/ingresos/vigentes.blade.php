{{-- C_Compras (referencia): compras/ingresos/V_Compras_Vigentes dentro del marco de CodeIgniter --}}
@php $sesion = app(\App\Support\CodeIgniter\SesionCi::class); @endphp
@extends('layouts.ci')

@section('contenido')
<!-- Main section-->
<section class="section-container">
	<!-- Page content-->
	<div class="content-wrapper">
		<div class="content-heading">
			<div class="text-justify">
				{!! html_escape($tittle) !!}
				<small>Ingreso de información de
					{!! html_escape($tittle) !!}
				</small>
			</div>
			<label class="col-sm-6 col-md-6 col-xl-6 col-form-label font-weight-bold"></label>
@if (! empty($listaGuiada))
@include('compras.ingresos.precontratos')
@endif
			<div class="col-lg-3 col-md-3 col-sm-3"{!! empty($listaGuiada) ? '' : ' hidden' !!}>
				<div class="input-group mb-1">
					<div class="input-group-prepend">
						<div class="input-group-text">
							<i class="fa fa-newspaper"></i>
						</div>
					</div>
					<select name="preContratos" id="listaPreContratos" aria-label="Precontratos guardados" class="form-control">
					</select>

					<button id="eliminarPreContrato" aria-label="Eliminar el precontrato elegido" title="Eliminar el precontrato elegido" type="button" class="btn btn-danger btn-sm ">
						<i class="far fa-trash-alt"></i>
					</button>
				</div>
			</div>
		</div>

		{!! form_open('guardar_compras', ['class' => 'form-horizontal', 'enctype' => 'multipart/form-data']) !!}
		<!-- START card-->
		@php if ($tipo_compra == 4): @endphp
			<div class="card bg-{!! html_escape($cardColor) !!}">
				<!-- START card-header-->
				<div class="card-header text-white">
				@php else: @endphp
					<div class="card border-{!! html_escape($cardColor) !!}">
						<!-- START card-header-->
						<div class="card-header bg-{!! html_escape($cardColor) !!} text-white">
						@php endif; @endphp
						<strong>
							Información del Cliente <i class="fa fa-user"></i>
						</strong>
						<a class="float-right" href="#" data-tool="card-collapse" data-toggle="tooltip"
							data-original-title="Minimizar" aria-label="Minimizar">
							<em class="fa fa-minus"></em>
						</a>
					</div>
					<div class="card-wrapper">
						@php if ($tipo_compra == 4): @endphp
							<div class="card-body bg-secondary text-dark" id="informacionCliente">
							@php else: @endphp
								<div class="card-body" id="informacionCliente">
								@php endif; @endphp
								<div class="form-inline">
									<label for="cedula"
										class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold">Documento de
										Identidad</label>
									<div class="col-lg-4 col-md-4 col-sm-4">
										<div class="input-group mb-1">
											<div class="input-group-prepend">
												<div class="input-group-text">
													<i class="fa fa-id-card"></i>
												</div>
											</div>
											{!! form_input($Cedula_Cliente = array(
												'type' => 'text',
												'id' => 'cedula',
												'name' => 'Cedula_Cliente',
												'class' => 'form-control',
												'autofocus' => 'autofocus',
												'placeholder' => 'Ingrese por favor la cédula',
												'required' => 'ok'
											)) !!}
										</div>
										<input type="hidden" name="tipo_compra" id="tipo_compra"
											value="{!! html_escape($tipo_compra) !!}">
										<input type="hidden" name="rutaCompras" id="rutaCompras"
											value="{!! html_escape($rutaCompras) !!}">
										<input type="hidden" name="idCliente" id="idCliente" value="">
										<input type="hidden" name="idCompra" id="idCompra"
											value="{!! isset($_GET['idCompra']) ? html_escape($_GET['idCompra']) : 'false' !!}">
										<!-- Guarda el compra id tmp de la tabla compra tmp, con este se puede eliminar a la hora generar el contrato o a la hora de precionar el boton eliminar -->
										<input type="hidden" name="PreContratoId" id="idPreContrato">
									</div>

									<label for="telefono"
										class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold">Teléfono</label>
									<div class="col-lg-4 col-md-4 col-sm-4">
										<div class="input-group mb-1">
											<div class="input-group-prepend">
												<div class="input-group-text">
													<i class="fa fa-phone-square"></i>
												</div>
											</div>
											{!! form_input($Telefono_Cliente = array(
												'type' => 'number',
												'id' => 'telefono',
												'name' => 'Telefono_Cliente',
												'class' => 'form-control',
												'placeholder' => 'Ingrese por favor el teléfono',
												'required' => 'ok',
												'pattern' => '^\d{10}$',  // Permite solo 10 números
												'maxlength' => '10',  // Restringe a 10 dígitos
												'data-dl-keypress' => 'dlTeclaDigito(event)', // Bloquea letras
												'data-dl-input' => 'dlSoloDigitos(this)'
											)) !!}
										</div>
									</div>
								</div>

								<div class="form-inline">
									<label for="nombres"
										class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold">Nombres</label>
									<div class="col-lg-4 col-md-4 col-sm-4">
										<div class="input-group mb-2">
											<div class="input-group-prepend">
												<div class="input-group-text">
													<i class="fa fa-font"></i>
												</div>
											</div>
											{!! form_input($Nombres_Cliente = array(
												'type' => 'text',
												'id' => 'nombres',
												'name' => 'Nombres_Cliente',
												'class' => 'form-control',
												'placeholder' => 'Ingrese por favor los nombres',
												'required' => 'ok'
											)) !!}
										</div>
									</div>

									<label for="apellidos"
										class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold">Apellidos</label>
									<div class="col-lg-4 col-md-4 col-sm-4">
										<div class="input-group mb-2">
											<div class="input-group-prepend">
												<div class="input-group-text">
													<i class="fa fa-bold"></i>
												</div>
											</div>
											{!! form_input($Apellidos_Cliente = array(
												'type' => 'text',
												'id' => 'apellidos',
												'name' => 'Apellidos_Cliente',
												'class' => 'form-control',
												'placeholder' => 'Ingrese por favor los apellidos',
												'required' => 'ok'
											)) !!}
										</div>
									</div>
								</div>

								<div class="form-inline">
									<label for="direccion"
										class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold">Dirección</label>
									<div class="col-lg-4 col-md-4 col-sm-4">
										<div class="input-group mb-1">
											<div class="input-group-prepend">
												<div class="input-group-text">
													<i class="fa fa-address-book"></i>
												</div>
											</div>
											{!! form_input($Direccion_Cliente = array(
												'type' => 'text',
												'id' => 'direccion',
												'name' => 'Direccion_Cliente',
												'class' => 'form-control',
												'placeholder' => 'Ingrese por favor la dirección',
												'required' => 'ok'
											)) !!}
										</div>
									</div>

									<label for="email"
										class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold">Email</label>
									<div class="col-lg-4 col-md-4 col-sm-4">
										<div class="input-group mb-1">
											<div class="input-group-prepend">
												<div class="input-group-text">
													<i class="fa fa-envelope"></i>
												</div>
											</div>
											{!! form_input($Email_Cliente = array(
												'type' => 'email',
												'id' => 'email',
												'name' => 'Email_Cliente',
												'class' => 'form-control',
												'placeholder' => 'Ingrese por favor el email',
												'required' => 'ok'
											)) !!}
										</div>
									</div>
								</div>

								<div class="form-inline">
									<label for="idEstado"
										class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold">Departamento</label>
									<div class="col-lg-4 col-md-4 col-sm-4">
										<div class="input-group mb-1">
											<div class="input-group-prepend">
												<div class="input-group-text">
													<i class="fa fa-map-marker"></i>
												</div>
											</div>
											@php $select_estado = array(
												'id' => 'idEstado',
												'name' => 'Departamento_Cliente',
												'class' => 'form-control',
												'required' => 'true'
											);
											echo form_dropdown('Departamento_Cliente', $estados, '01', $select_estado); @endphp
										</div>
									</div>

									<label for="idCiudad"
										class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold">Municipio</label>
									<div class="col-lg-4 col-md-4 col-sm-4">
										<div class="input-group mb-1">
											<div class="input-group-prepend">
												<div class="input-group-text">
													<i class="fa fa-globe"></i>
												</div>
											</div>
											@php $select_ciudad = array(
												'id' => 'idCiudad',
												'name' => 'Municipio_Cliente',
												'class' => 'form-control',
												'required' => 'true'
											);
											echo form_dropdown('Municipio_Cliente', $ciudades, '0', $select_ciudad); @endphp
										</div>
									</div>
								</div>
							</div>
						</div>
					</div>
					<!-- END card-->
					<!-- START card-->
					@php if ($tipo_compra == 4): @endphp
						<div class="card bg-{!! html_escape($cardColor) !!} mb-3">
						@php else: @endphp
							<div class="card border-{!! html_escape($cardColor) !!} mb-3">
							@php endif; @endphp
							<!-- START card-header-->
							<div class="card-header bg-{!! html_escape($cardColor) !!} text-white">
								<strong>
									@php if ($tipo_compra == 4): @endphp
										Información del Vehículo <i class="fa fa-car"></i>
									@php else: @endphp
										Información de los Artículos <i class="icon-social-dropbox"></i>
									@php endif; @endphp
								</strong>
							</div>
							<!-- END card-header-->

							<!-- START card-body-->
							<div class="card-body text-dark bg-secondary">
								<div class="form-inline">
									<label for="fecha"
										class="col-sm-1 col-md-1 col-xl-1 col-form-label font-weight-bold"> Fecha
									</label>
									<div class="col-lg-3 col-md-3 col-sm-3">
										<div class="input-group mb-2">
											<div class="input-group-prepend">
												<div class="input-group-text">
													<i class="fa fa-calendar-check"></i>
												</div>
											</div>
											{!! form_input($Fecha_Compra = array(
												'type' => 'date',
												'id' => 'fecha',
												'name' => 'Fecha_Compra',
												'class' => 'form-control',
												'value' => $sesion->get('fechaUsuario'),
												'min' => $sesion->get('fechaMin'),
												'max' => $sesion->get('fechaMax'),
												'required' => 'ok'
											)) !!}
										</div>
									</div>

									<label for="numero"
										class="col-sm-1 col-md-1 col-xl-1 col-form-label font-weight-bold">Compra
										Nº</label>
									<div class="col-lg-3 col-md-3 col-sm-3">
										<div class="input-group mb-1">
											<div class="input-group-prepend">
												<div class="input-group-text">
													<i class="fa fa-sort-numeric-down"></i>
												</div>
											</div>
											@php if ($sesion->get('manual') == 't'): @endphp
												{!! form_input($Numero_Compra = array(
													'type' => 'number',
													'id' => 'numero',
													'name' => 'Numero_Compra',
													'data-dl-change' => 'consultarNumeroCompra(this.value)',
													'class' => 'form-control',
													'required' => 'ok'
												)) !!}
											@php else: @endphp
												{!! form_input($Numero_Compra = array(
													'type' => 'number',
													'id' => 'numero',
													'name' => 'Numero_Compra',
													'class' => 'form-control',
													'value' => isset($numeroCompra) ? $numeroCompra : '',
													'readonly' => 'ok'
												)) !!}
											@php endif; @endphp
										</div>
									</div>

									<label for="avaluador"
										class="col-sm-1 col-md-1 col-xl-1 col-form-label font-weight-bold"> Avaluador
									</label>
									<div class="col-lg-3 col-md-3 col-sm-3">
										<div class="input-group mb-1">
											<div class="input-group-prepend">
												<div class="input-group-text">
													<i class="fa fa-user-tie"></i>
												</div>
											</div>
											@php $select_avaluador = array(
												'id' => 'avaluador',
												'name' => 'Avaluador_Articulo',
												'class' => 'form-control',
												'required' => 'true'
											);
											echo form_dropdown('Avaluador_Articulo', $avaluador, '0', $select_avaluador); @endphp
										</div>
									</div>
								</div>

								@php if ($tipo_compra == 4): @endphp
									<div class="row justify-content-center align-items-center mb-4">
										<div class="col-lg-10 col-md-10 col-sm-10">
											<table class=" table table-sm">
												<thead class="text-center">
													<tr class="font-weight-bold">
														<th>
															Placa <i class="fa fa-registered"></i>
														</th>
														<th>
															Clase <i class="fa fa-object-group"></i>
														</th>
														<th>
															Marca <i class="fa fa-tag"></i>
														</th>
														<th>
															Servicio <i class="fa fa-taxi"></i>
														</th>
														<th>
															Modelo <i class="fa fa-calendar"></i>
														</th>
														<th>
															Color <i class="fa fa-palette"></i>
														</th>
													</tr>
												</thead>
												<tbody class='text-center'>
													<tr>
														<td>
															{!! form_input($Placa_Vehiculo = array(
																'type' => 'text',
																'id' => 'placa', 'aria-label' => 'Placa',
																'name' => 'Placa_Vehiculo',
																'class' => 'form-control',
																'required' => 'true'
															)) !!}
														</td>
														<td>
															{!! form_input($Clase_Vehiculo = array(
																'type' => 'text',
																'id' => 'clase', 'aria-label' => 'Clase de vehículo',
																'name' => 'Clase_Vehiculo',
																'class' => 'form-control',
																'required' => 'true'
															)) !!}
														</td>
														<td>
															{!! form_input($Marca_Vehiculo = array(
																'type' => 'text',
																'id' => 'marca', 'aria-label' => 'Marca',
																'name' => 'Marca_Vehiculo',
																'class' => 'form-control',
																'required' => 'true'
															)) !!}
														</td>
														<td>
															{!! form_input($Servicio_Vehiculo = array(
																'type' => 'text',
																'id' => 'servicio', 'aria-label' => 'Servicio',
																'name' => 'Servicio_Vehiculo',
																'class' => 'form-control',
																'required' => 'true'
															)) !!}
														</td>
														<td>
															{!! form_input($Modelo_Vehiculo = array(
																'type' => 'text',
																'id' => 'modelo', 'aria-label' => 'Modelo',
																'name' => 'Modelo_Vehiculo',
																'class' => 'form-control',
																'required' => 'true'
															)) !!}
														</td>
														<td>
															{!! form_input($Color_Vehiculo = array(
																'type' => 'text',
																'id' => 'valor', 'aria-label' => 'Color',
																'name' => 'Color_Vehiculo',
																'class' => 'form-control',
																'required' => 'true'
															)) !!}
														</td>
													</tr>
												</tbody>
												<thead class="text-center">
													<tr class="font-weight-bold">
														<th>
															Línea <i class="fa fa-bus"></i>
														</th>
														<th>
															Ciudad <i class="fa fa-map"></i>
														</th>
														<th>
															Cilindraje <i class="fa fa-closed-captioning"></i>
														</th>
														<th>
															Motor N° <i class="fa fa-cogs"></i>
														</th>
														<th>
															Chasis N° <i class="fa fa-code-branch"></i>
														</th>
														<th>
															Kilometraje <i class="fa fa-road"></i>
														</th>
													</tr>
												</thead>
												<tbody class='text-center'>
													<tr>
														<td>
															{!! form_input($Linea_Vehiculo = array(
																'type' => 'text',
																'id' => 'linea', 'aria-label' => 'Línea',
																'name' => 'Linea_Vehiculo',
																'class' => 'form-control',
																'required' => 'true'
															)) !!}
														</td>
														<td>
															{!! form_input($Ciudad_Vehiculo = array(
																'type' => 'text',
																'id' => 'ciudad', 'aria-label' => 'Ciudad de matrícula',
																'name' => 'Ciudad_Vehiculo',
																'class' => 'form-control',
																'required' => 'true'
															)) !!}
														</td>
														<td>
															{!! form_input($Cilindraje_Vehiculo = array(
																'type' => 'number',
																'id' => 'cilindraje', 'aria-label' => 'Cilindraje',
																'name' => 'Cilindraje_Vehiculo',
																'class' => 'form-control',
																'required' => 'true'
															)) !!}
														</td>
														<td>
															{!! form_input($Motor_Vehiculo = array(
																'type' => 'text',
																'id' => 'motor', 'aria-label' => 'Motor N°',
																'name' => 'Motor_Vehiculo',
																'class' => 'form-control',
																'required' => 'true'
															)) !!}
														</td>
														<td>
															{!! form_input($Chasis_Vehiculo = array(
																'type' => 'text',
																'id' => 'chasis', 'aria-label' => 'Chasis N°',
																'name' => 'Chasis_Vehiculo',
																'class' => 'form-control',
																'required' => 'true'
															)) !!}
														</td>
														<td>
															{!! form_input($Kilometraje_Vehiculo = array(
																'type' => 'number',
																'id' => 'kilometraje', 'aria-label' => 'Kilometraje',
																'name' => 'Kilometraje_Vehiculo',
																'class' => 'form-control',
																'required' => 'true'
															)) !!}
														</td>
													</tr>
												</tbody>
											</table>
										</div>
									</div>
									<div class="form-inline mb-2">
										<label for="plazo"
											class="col-sm-1 col-md-1 col-xl-1 col-form-label font-weight-bold"> Plazo
										</label>
										<div class="col-lg-3 col-md-3 col-sm-3">
											<div class="input-group mb-2">
												<div class="input-group-prepend">
													<div class="input-group-text">
														<i class="fa fa-clock"></i>
													</div>
												</div>
												{!! form_input($Meses_Plazo = array(
													'type' => 'number',
													'id' => 'plazo',
													'name' => 'Meses_Plazo',
													'class' => 'form-control',
													'min' => 1,
													'max' => $sesion->get('plazo'),
													'value' => $sesion->get('plazo'),
													'required' => 'true'
												)) !!}
											</div>
										</div>

										<label for="porcentaje"
											class="col-sm-1 col-md-1 col-xl-1 col-form-label font-weight-bold"> Porcentaje
										</label>
										<div class="col-lg-3 col-md-3 col-sm-3">
											<div class="input-group mb-2">
												<div class="input-group-prepend">
													<div class="input-group-text">
														<i class="fa fa-percent"></i>
													</div>
												</div>
												{!! form_input($Porcentaje_Compra = array(
													'type' => 'number',
													'id' => 'porcentaje',
													'name' => 'Porcentaje_Compra',
													'class' => 'form-control',
													'min' => 4,
													'max' => $sesion->get('sobre'),
													'value' => $sesion->get('sobre'),
													'required' => 'true'
												)) !!}
											</div>
										</div>

										<label for="valor1"
											class="col-sm-1 col-md-1 col-xl-1 col-form-label font-weight-bold"> Valor
										</label>
										<div class="col-lg-3 col-md-3 col-sm-3">
											<div class="input-group mb-2">
												<div class="input-group-prepend">
													<div class="input-group-text">
														<i class="fa fa-money-bill-alt"></i>
													</div>
												</div>
												{!! form_input($Valor_Articulo = array(
													'type' => 'text',
													'id' => 'valor1', 'aria-label' => 'Valor del artículo 1',
													'name' => 'Valor_Articulo1',
													'class' => 'form-control',
													'data-dl-keyup' => 'autoFormato(this)',
													'data-dl-change' => 'autoFormato(this)',
													'required' => 'true',
													'min' => 0
												)) !!}
											</div>
										</div>
									</div>
								@php else: @endphp
									<div class="row justify-content-center align-items-center mb-4">
										<div class="col-lg-12 col-md-12 col-sm-12">
											<table id="tablaArticulos" class=" table table-sm">
												<thead class="text-center">
													<tr class="font-weight-bold">
														<th> Artículo <i class="fa fa-sort-numeric-down"></i> </th>
														<th width="15%"> Grupo <i class="fa fa-object-ungroup"></i> </th>
														<th width="15%"> Subgrupo <i class="fa fa-object-group"></i> </th>
														<th width="35%"> Detalle <i class="fa fa-info-circle"></i> </th>
														<th width="10%"> Peso Estimado <i class="fas fa-piggy-bank"></i> </th>
														<th width="10%"> Peso Real <i class="fa fa-weight"></i> </th>
														<th width="15%"> Valor <i class="fa fa-money-bill-alt"></i> </th>
														<th>
															<button id="Agregar" aria-label="Agregar otro artículo" title="Agregar otro artículo" type="button"
																class="btn btn-success btn-sm">
																<em class="fa fa-plus-circle"></em>
															</button>
														</th>
													</tr>
												</thead>
												<tbody class='text-center'>
													<tr>
														<td class="font-weight-bold"> 1 </td>
														<td>
															@php $select_grupo = array(
																'id' => 'grupo1', 'aria-label' => 'Grupo del artículo 1',
																'name' => 'Grupo_Articulo1',
																'data-dl-change' => 'consultarSubgrupo(1)',
																'data-dl-blur' => 'habilitarPeso(1)',
																'class' => 'form-control',
																'required' => 'true'
															);
															echo form_dropdown('Grupo_Articulo1', $grupos, 3, $select_grupo); @endphp
														</td>
														<td>
															<div class="input-group">
																@php $select_subgrupo = array(
																	'id' => 'subgrupo1', 'aria-label' => 'Subgrupo del artículo 1',
																	'name' => 'Subgrupo_Articulo1',
																	'data-dl-blur' => 'quitarPeso(1)',
																	'class' => 'form-control',
																	'required' => 'true'
																);
																$subgrupo = array('0' => 'Primero Seleccione el Grupo');
																echo form_dropdown('Subgrupo_Articulo1', $subgrupo, '0', $select_subgrupo); @endphp
															</div>
														</td>
														<td>
															{!! form_input($Detalle_Articulo = array(
																'type' => 'text',
																'id' => 'detalle1', 'aria-label' => 'Detalle del artículo 1',
																'name' => 'Detalle_Articulo1', 'maxlength' => '200',
																'class' => 'form-control',
																'required' => 'true'
															)) !!}
														</td>
														<td>
															{!! form_input($Precioso_Oro = array(
																'type' => 'number',
																'id' => 'precioso1', 'aria-label' => 'Peso estimado del artículo 1',
																'name' => 'Precioso_Oro1',
																'class' => 'form-control',
																'step' => 'any',
																'min' => '0',
																'required' => 'true',
																'style' => 'appearance: none; -webkit-appearance: none; -moz-appearance: textfield;',
																'data-dl-blur' => 'validarPreciosoVsPeso(1)'
															)) !!}
														</td>
														<td>
															{!! form_input($Peso_Articulo = array(
																'type' => 'number',
																'id' => 'peso1', 'aria-label' => 'Peso real del artículo 1',
																'name' => 'Peso_Articulo1',
																'class' => 'form-control',
																'step' => 'any',
																'min' => '0',
																'required' => 'true',
																'style' => 'appearance: none; -webkit-appearance: none; -moz-appearance: textfield;',
																'data-dl-blur' => 'validarPreciosoVsPeso(1)'
															)) !!}
														</td>
														<td>
															{!! form_input($Valor_Articulo = array(
																'type' => 'text',
																'id' => 'valor1', 'aria-label' => 'Valor del artículo 1',
																'name' => 'Valor_Articulo1',
																'class' => 'form-control',
																'data-dl-keyup' => 'autoFormato(this)',
																'data-dl-change' => 'autoFormato(this)',
																'data-dl-keypress' => 'agregarFila()',
																'required' => 'true',
																'min' => '0'
															)) !!}
														</td>
													</tr>
												</tbody>
											</table>
											<input type="hidden" name="TotalFilas" id="TotalFilas" value="1">
										</div>
									</div>
									<div class="form-inline mb-2">
										<label for="plazo"
											class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold"> Plazo
										</label>
										<div class="col-lg-4 col-md-4 col-sm-4">
											<div class="input-group mb-2">
												<div class="input-group-prepend">
													<div class="input-group-text">
														<i class="fa fa-clock"></i>
													</div>
												</div>
												{!! form_input($Meses_Plazo = array(
													'type' => 'number',
													'id' => 'plazo',
													'name' => 'Meses_Plazo',
													'class' => 'form-control',
													'min' => 1,
													'max' => $sesion->get('plazo'),
													'value' => $sesion->get('plazo'),
													'required' => 'true'
												)) !!}
											</div>
										</div>

										<label for="porcentaje"
											class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold"> Porcentaje
										</label>
										<div class="col-lg-4 col-md-4 col-sm-4">
											<div class="input-group mb-2">
												<div class="input-group-prepend">
													<div class="input-group-text">
														<i class="fa fa-percent"></i>
													</div>
												</div>
												{!! form_input($Porcentaje_Compra = array(
													'type' => 'number',
													'id' => 'porcentaje',
													'name' => 'Porcentaje_Compra',
													'class' => 'form-control',
													'min' => 4,
													'max' => $sesion->get('sobre'),
													'value' => $sesion->get('sobre'),
													'required' => 'true'
												)) !!}
											</div>
										</div>
									</div>
								@php endif; @endphp

								<div class="form-inline mb-2">
									<label
										class="col-sm-2 col-md-2 col-lg-2 col-form-label font-weight-bold">Observaciones</label>
									<div class="col-sm-10 col-md-10 col-lg-10">
										<div class="input-group">
											<span class="input-group-append input-group-addon">
												<span class="input-group-text">
													<i class="fa fa-info-circle"></i>
												</span>
											</span>
											<textarea class="form-control note-editor" rows="2" id="Observacion_Compra" aria-label="Observaciones del contrato"
												name="Observacion_Compra"></textarea>
										</div>
									</div>
								</div>
								@include('compras.ingresos.fotos_compra') {{-- Cámara y fotos (también en Compras Almacén) --}}
							</div>
							<!-- END card-body-->

@if (! empty($contratoDesde) || ! empty($sugeridos))
@include('compras.ingresos.aprobacion')
@endif
							<!-- START card-footer-->
							<div class="card-footer bg-{!! html_escape($cardColor) !!}">
								<div class="dl-acciones">
									<button type="submit" class="btn btn-success btn-lg" id="guardarContrato">
										<em class="fa fa-save"></em> Aceptar
									</button>
									<button type="button" class="btn btn-warning btn-lg" id="btnPrecontrato">
										<em class="fas fa-clock text-mac"></em> Guardar
									</button>
									<button type="reset" class="btn btn-secondary btn-lg">
										<em class="fa fa-times-circle"></em> Cancelar
									</button>
								</div>
							</div>
							<!-- END card-footer-->
							<!--- END CARD ---->
							{!! form_close() !!}
						</div>
					</div>
</section>
@include('compras.ingresos.pedir_foto')
@endsection

@section('scripts')
@include('compras.script')
@endsection
