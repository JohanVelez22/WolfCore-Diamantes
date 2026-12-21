@extends('layouts.ci')

{{-- Información del Punto (negocio/V_Negocios + V_Script_Negocios, Proyectodiamantes 3.9.0). --}}
@section('contenido')
<!-- Main section-->
	<section class="section-container">
		<!-- Page content-->
		<div class="content-wrapper">
			<div class="content-heading">
				<div>
					Información del Punto <i class="fa fa-building"></i>
					<small>Datos, reglas y facturación de esta compraventa</small>
				</div>
			</div>

				<!-- START card-->
				<div class="card card-default mb-3">
					<form method="POST" action="{!! base_url() !!}actualizar_negocio" class="form-horizontal" id="actualizarInfo">
						<div class="card-header bg-light">
							<strong>
								Información General <i class="fa fa-store"></i>
							</strong>
							<a class="float-right" href="#" data-tool="card-collapse" data-toggle="tooltip" data-original-title="Minimizar" aria-label="Minimizar">
								<em class="fa fa-minus fa-lg"></em>
							</a>
							<a class="float-right" href="#" data-tool="card-refresh" data-toggle="tooltip" data-spinner="standart" data-original-title="Restablecer" data-dl-click="limpiarInfo();" aria-label="Restablecer">
								<em class="fa fa-sync-alt fa-lg text-primary"></em>
							</a>
							<a class="float-right" data-original-title="Guardar" data-toggle="tooltip" data-dl-click="actualizarInfo();" aria-label="Guardar">
								<em class="fa fa-save fa-lg text-success"></em>
							</a>
						</div>
						<div class="card-wrapper collapse show">
							<div class="card-body">
								<div class="form-inline mb-2">
									<label for="codigo" class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold text-center">Código</label>
									<div class="col-lg-4 col-md-4 col-sm-4">
										<div class="input-group mb-1">
											<div class="input-group-prepend">
												<div class="input-group-text">
													<i class="fa fa-code"></i>
												</div>
											</div>
												{!! form_input($Codigo_Negocio = array(
	'type'     => 'text',
	'id'       => 'codigo',
	'name'     => 'Codigo_Negocio',
	'class'    => 'form-control',
	'value'    => isset($negocio->codigo) ? $negocio->codigo : '',
	'required' => 'ok',
)) !!}
										</div>
									</div>

									<label for="nit" class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold text-center"> NIT </label>
									<div class="col-lg-4 col-md-4 col-sm-4">
										<div class="input-group mb-1">
											<div class="input-group-prepend">
												<div class="input-group-text">
													<i class="fa fa-registered"></i>
												</div>
											</div>
												{!! form_input($NIT_Negocio = array(
	'type'     => 'text',
	'id'       => 'nit',
	'name'     => 'NIT_Negocio',
	'class'    => 'form-control',
	'value'    => isset($negocio->nit) ? $negocio->nit : '',
	'required' => 'ok',
)) !!}
										</div>
									</div>
								</div>

								<div class="form-inline mb-2">
									<label for="nombre" class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold text-center">Nombre</label>
									<div class="col-lg-4 col-md-4 col-sm-4">
										<div class="input-group mb-2">
											<div class="input-group-prepend">
												<div class="input-group-text">
													<i class="fa fa-building"></i>
												</div>
											</div>
												{!! form_input($Nombre_Negocio = array(
	'type'     => 'text',
	'id'       => 'nombre',
	'name'     => 'Nombre_Negocio',
	'class'    => 'form-control',
	'value'    => isset($negocio->nombre) ? $negocio->nombre : '',
	'required' => 'ok',
)) !!}
										</div>
									</div>

									<label for="punto" class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold text-center"> Punto </label>
									<div class="col-lg-4 col-md-4 col-sm-4">
										<div class="input-group mb-2">
											<div class="input-group-prepend">
												<div class="input-group-text">
													<i class="fa fa-store-alt"></i>
												</div>
											</div>
												{!! form_input($Punto_Negocio = array(
	'type'     => 'text',
	'id'       => 'punto',
	'name'     => 'Punto_Negocio',
	'class'    => 'form-control',
	'value'    => isset($negocio->sucursal) ? $negocio->sucursal : '',
	'required' => 'ok',
)) !!}
										</div>
									</div>
								</div>

								<div class="form-inline mb-2">
									<label for="propietario" class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold text-center"> Propietario </label>
									<div class="col-lg-4 col-md-4 col-sm-4">
										<div class="input-group mb-1">
											<div class="input-group-prepend">
												<div class="input-group-text">
													<i class="fa fa-id-badge"></i>
												</div>
											</div>
												{!! form_input($Propietario_Negocio = array(
	'type'     => 'text',
	'id'       => 'propietario',
	'name'     => 'Propietario_Negocio',
	'class'    => 'form-control',
	'value'    => isset($negocio->propietario) ? $negocio->propietario : '',
	'required' => 'ok',
)) !!}
										</div>
									</div>

									<label for="telefono" class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold text-center"> Teléfono </label>
									<div class="col-lg-4 col-md-4 col-sm-4">
										<div class="input-group mb-1">
											<div class="input-group-prepend">
												<div class="input-group-text">
													<i class="fa fa-phone"></i>
												</div>
											</div>
												{!! form_input($Telefono_Negocio = array(
	'type'     => 'text',
	'id'       => 'telefono',
	'name'     => 'Telefono_Negocio',
	'class'    => 'form-control',
	'value'    => isset($negocio->telefono) ? $negocio->telefono : '',
	'required' => 'ok',
)) !!}
										</div>
									</div>
								</div>

								<div class="form-inline mb-2">
									<label for="direccion" class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold text-center">Dirección</label>
									<div class="col-lg-4 col-md-4 col-sm-4">
										<div class="input-group mb-1">
											<div class="input-group-prepend">
												<div class="input-group-text">
													<i class="fa fa-map-pin"></i>
												</div>
											</div>
												{!! form_input($Direccion_Negocio = array(
	'type'     => 'text',
	'id'       => 'direccion',
	'name'     => 'Direccion_Negocio',
	'class'    => 'form-control',
	'value'    => isset($negocio->direccion) ? $negocio->direccion : '',
	'required' => 'ok',
)) !!}
										</div>
									</div>

									<label for="email" class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold text-center">Email</label>
									<div class="col-lg-4 col-md-4 col-sm-4">
										<div class="input-group mb-1">
											<div class="input-group-prepend">
												<div class="input-group-text">
													<i class="fa fa-envelope"></i>
												</div>
											</div>
												{!! form_input($Email_Negocio = array(
	'type'     => 'email',
	'id'       => 'email',
	'name'     => 'Email_Negocio',
	'class'    => 'form-control',
	'value'    => isset($negocio->email) ? $negocio->email : '',
	'required' => 'ok',
)) !!}
										</div>
									</div>
								</div>

								<div class="form-inline mb-2">
									<label for="idEstado" class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold text-center">Departamento</label>
									<div class="col-lg-4 col-md-4 col-sm-4">
										<div class="input-group mb-1">
											<div class="input-group-prepend">
												<div class="input-group-text">
													<i class="fa fa-map-marker"></i>
												</div>
											</div>
												@php $select_estado = array(
	'id'    => 'idEstado',
	'name'  => 'Departamento_Negocio',
	'class' => 'form-control',
);
echo form_dropdown('Departamento_Negocio', $estados, isset($negocio->estado) ? $negocio->estado : '', $select_estado); @endphp
										</div>
									</div>

									<label for="idCiudad" class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold text-center">Municipio</label>
									<div class="col-lg-4 col-md-4 col-sm-4">
										<div class="input-group mb-1">
											<div class="input-group-prepend">
												<div class="input-group-text">
													<i class="fa fa-globe"></i>
												</div>
											</div>
												@php $select_ciudad = array(
	'id'    => 'idCiudad',
	'name'  => 'Municipio_Negocio',
	'class' => 'form-control',
);
echo form_dropdown('Municipio_Negocio', $ciudades, isset($negocio->ciudad) ? $negocio->ciudad : '', $select_ciudad); @endphp
										</div>
									</div>
								</div>
							</div>
						</div>
					</form>
				</div>
				<!-- END card-->
				<!-- START card-->
				<div class="card card-default mb-3">
					<form method="POST" action="{!! base_url() !!}actualizar_reglas" class="form-horizontal" id="actualizarReglas">
						<div class="card-header bg-dark text-white">
							<strong>
								Reglas <i class="fa fa-cart-plus"></i>
							</strong>
							<a class="float-right" href="#" data-tool="card-collapse" data-toggle="tooltip" data-original-title="Minimizar" aria-label="Minimizar">
								<em class="fa fa-minus fa-lg"></em>
							</a>
							<a class="float-right" href="#" data-tool="card-refresh" data-toggle="tooltip" data-spinner="standart" data-original-title="Restablecer" data-dl-click="limpiarReglas();" aria-label="Restablecer">
								<em class="fa fa-sync-alt fa-lg text-primary"></em>
							</a>
							<a class="float-right" data-original-title="Guardar" data-toggle="tooltip" data-dl-click="actualizarReglas();" aria-label="Guardar">
								<em class="fa fa-save fa-lg text-success"></em>
							</a>
						</div>
						<div class="card-wrapper collapse show">
							<div class="card-body mb-2">
								<div class="form-inline mb-2">
									<label for="plazo" class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold text-center"> Plazo </label>
									<div class="col-lg-4 col-md-4 col-sm-4">
										<div class="input-group mb-2">
											<div class="input-group-prepend">
												<div class="input-group-text">
													<i class="fa fa-clock"></i>
												</div>
											</div>
												{!! form_input($Meses_Plazo = array(
	'type'     => 'number',
	'id'       => 'plazo',
	'name'     => 'Meses_Plazo',
	'class'    => 'form-control',
	'value'    => isset($negocio->plazo) ? $negocio->plazo : '',
	'required' => 'ok',
)) !!}
										</div>
									</div>

									<label for="porcentaje" class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold text-center"> Porcentaje </label>
									<div class="col-lg-4 col-md-4 col-sm-4">
										<div class="input-group mb-2">
											<div class="input-group-prepend">
												<div class="input-group-text">
													<i class="fa fa-percent"></i>
												</div>
											</div>
												{!! form_input($Porcentaje_Compra = array(
	'type'     => 'number',
	'id'       => 'porcentaje',
	'name'     => 'Porcentaje_Compra',
	'class'    => 'form-control',
	'value'    => isset($negocio->sobrecosto) ? $negocio->sobrecosto : '',
	'required' => 'ok',
)) !!}
										</div>
									</div>
								</div>

								<div class="form-inline mb-2">
									<fieldset class="dl-grupo-radio">
										<legend class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold text-center">Activar IVA</legend>
										<div class="col-lg-2 col-md-2 col-sm-2">
											<label class="c-radio">
												<input id="ivaSi" type="radio" name="iva_Negocio_Activo" value="true"{!! $negocio->estado_iva == 't' ? ' checked' : '' !!}>
												<span class="fa fa-circle"></span> SI
											</label>
										</div>
										<div class="col-lg-2 col-md-2 col-sm-2">
											<label class="c-radio">
												<input id="ivaNo" type="radio" name="iva_Negocio_Activo" value="false"{!! $negocio->estado_iva == 'f' ? ' checked' : '' !!}>
												<span class="fa fa-circle"></span> NO
											</label>
										</div>
									</fieldset>

									<fieldset class="dl-grupo-radio">
										<legend class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold text-center">Tipo de consecutivo</legend>
										<div class="col-lg-2 col-md-2 col-sm-2">
											<label class="c-radio">
												<input id="automatico" type="radio" name="Consecutivo_Negocio" value="false"{!! $negocio->consecutivo == 'f' ? ' checked' : '' !!}>
												<span class="fa fa-circle"></span> Automático
											</label>
										</div>
										<div class="col-lg-2 col-md-2 col-sm-2">
											<label class="c-radio">
												<input id="manual" type="radio" name="Consecutivo_Negocio" value="true"{!! $negocio->consecutivo == 't' ? ' checked' : '' !!}>
												<span class="fa fa-circle"></span> Manual
											</label>
										</div>
									</fieldset>

									<fieldset class="dl-grupo-radio">
										<legend class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold text-center">Régimen</legend>
										<div class="col-lg-2 col-md-2 col-sm-2">
											<label class="c-radio">
												<input id="simplificado" type="radio" name="Regimen_Negocio" value="REGIMEN SIMPLIFICADO"{!! $negocio->regimen == 'REGIMEN SIMPLIFICADO' ? ' checked' : '' !!}>
												<span class="fa fa-circle"></span> Simplificado
											</label>
										</div>
										<div class="col-lg-2 col-md-2 col-sm-2">
											<label class="c-radio">
												<input id="comun" type="radio" name="Regimen_Negocio" value="REGIMEN COMUN"{!! $negocio->regimen == 'REGIMEN COMUN' ? ' checked' : '' !!}>
												<span class="fa fa-circle"></span> Común
											</label>
										</div>
									</fieldset>
								</div>
							</div>
						</div>
					</form>
				</div>
				<!-- END card-->

				@if ($negocio->factura == 't')
					<!-- START card-->
					<div class="card card-default">
						<form method="POST" action="{!! base_url() !!}actualizar_resoluciones" class="form-horizontal" id="actualizarResoluciones">
							<input type="hidden" name="facte" id="facteResoluciones" value="">
							<div class="card-header  bg-info">
								<strong>
									Datos Facturación <i class="fa fa-money-check-alt"></i>
								</strong>
								<a class="float-right" href="#" data-tool="card-collapse" data-toggle="tooltip" data-original-title="Minimizar" aria-label="Minimizar">
									<em class="fa fa-minus fa-lg"></em>
								</a>
								<a class="float-right" href="#" data-tool="card-refresh" data-toggle="tooltip" data-spinner="standart" data-original-title="Restablecer" data-dl-click="limpiarResoluciones();" aria-label="Restablecer">
									<em class="fa fa-sync-alt fa-lg"></em>
								</a>
								<a class="float-right" data-original-title="Guardar" data-toggle="tooltip" data-dl-click="actualizarResoluciones();" aria-label="Guardar">
									<em class="fa fa-save fa-lg"></em>
								</a>
							</div>
							<div class="row card-wrapper collapse show">
								<div class="col-lg-6 col-md-6 col-sm-6">
									<div class="card">
										<div class="card-header text-center">
											<strong>
												Facturación Retroventas <i class="fa fa-upload"></i> y Renovaciones <i class="fa fa-sync-alt"></i>
											</strong>
										</div>
										<div class="card-body">
											<div class="form-row">
												<div class="form-group col-lg-6 col-md-6 col-sm-6 mb-2">
													<label for="numero_sobrecostos" class="font-weight-bold text-center">
														Resolución DIAN
													</label>
													<div class="input-group mb-1">
														<div class="input-group-prepend">
															<div class="input-group-text">
																<i class="fa fa-file-alt"></i>
															</div>
														</div>
															{!! form_input($Numero_Resolucion = array(
	'type'  => 'number',
	'id'    => 'numero_sobrecostos',
	'name'  => 'Numero_Resolucion_Sobre',
	'class' => 'form-control',
	'value' => isset($sobre->codigo) ? $sobre->codigo : '',
)) !!}
													</div>
												</div>
												<div class="form-group col-lg-6 col-md-6 col-sm-6 mb-2">
													<label class="font-weight-bold text-center">
														Tipo
													</label>
													<div class="dl-radios">
														<div class="custom-control custom-radio custom-control-inline">
															<input id="habilita" type="radio" class="custom-control-input" name="Tipo_Resolucion_Sobrecostos" value="H"{!! isset($sobre->tipo) && $sobre->tipo == 'H' ? ' checked' : '' !!}>
															<label class="custom-control-label" for="habilita">
																Habilita
															</label>
														</div>
														<div class="custom-control custom-radio custom-control-inline">
															<input id="autoriza" type="radio" class="custom-control-input" name="Tipo_Resolucion_Sobrecostos" value="A"{!! isset($sobre->tipo) && $sobre->tipo == 'A' ? ' checked' : '' !!}>
															<label class="custom-control-label" for="autoriza">
																Autoriza
															</label>
														</div>
													</div>
												</div>
											</div>

											<div class="form-row">
												<div class="form-group col-lg-8 col-md-8 col-sm-8 mb-2">
													<label for="fecha_sobrecostos" class="font-weight-bold text-center">
														Fecha Resolución
													</label>
													<div class="input-group input-daterange mb-2">
														<div class="input-group-prepend">
															<div class="input-group-text">
																<i class="fa fa-calendar-check"></i>
															</div>
														</div>
															{!! form_input($Fecha_Resolucion = array(
	'type'  => 'text',
	'id'    => 'fecha_sobrecostos',
	'name'  => 'Fecha_Resolucion_Sobre',
	'class' => 'form-control',
)) !!}
													</div>
												</div>
												<div class="form-group col-lg-4 col-md-4 col-sm-4 mb-2">
													<label for="prefijo_sobrecostos" class="font-weight-bold text-center">
														Prefijo
													</label>
													<div class="input-group mb-2">
														<div class="input-group-prepend">
															<div class="input-group-text">
																<i class="fa fa-store-alt"></i>
															</div>
														</div>
															{!! form_input($Prefijo_Resolucion = array(
	'type'  => 'text',
	'id'    => 'prefijo_sobrecostos',
	'name'  => 'Prefijo_Resolucion_Sobre',
	'class' => 'form-control',
	'value' => isset($sobre->prefijo) ? $sobre->prefijo : '',
)) !!}
													</div>
												</div>
											</div>

											<div class="form-inline mb-2">
												<label for="inicio_res_sobrecostos" class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold text-center"> Numeración </label>
												<div class="col-lg-10 col-md-10 col-sm-10">
													<div class="input-group mb-2">
														<div class="input-group-prepend">
															<div class="input-group-text">
																<i class="fa fa-sort-numeric-down"></i>
															</div>
														</div>
															{!! form_input($Inicio_Resolucion = array(
	'type'  => 'number',
	'id'    => 'inicio_res_sobrecostos',
	'name'  => 'Inicio_Resolucion_Sobre',
	'class' => 'form-control',
	'value' => isset($sobre->inicioFactura) ? $sobre->inicioFactura : '',
)) !!}
														<div class="input-group-prepend">
															<div class="input-group-text">
																<i class="fa fa-minus fa-lg-square"></i>
															</div>
														</div>
															{!! form_input($Fin_Resolucion = array(
	'type'  => 'number',
	'id'    => 'fin_res_sobrecostos',
	'name'  => 'Fin_Resolucion_Sobre',
	'class' => 'form-control',
	'value' => isset($sobre->finFactura) ? $sobre->finFactura : '',
)) !!}
													</div>
												</div>
											</div>
										</div>
									</div>
								</div>
								<div class="col-lg-6 col-md-6 col-sm-6">
									<div class="card">
										<div class="card-header text-center">
											<strong>
												Facturación Ventas <i class="fa fa-shopping-cart"></i>
											</strong>
										</div>
										<div class="card-body mb-2">
											<div class="form-row">
												<div class="form-group col-lg-6 col-md-6 col-sm-6 mb-2">
													<label for="numero_Ventas" class="font-weight-bold text-center">
														Resolución DIAN
													</label>
													<div class="input-group mb-1">
														<div class="input-group-prepend">
															<div class="input-group-text">
																<i class="fa fa-file-alt"></i>
															</div>
														</div>
															{!! form_input($Numero_Resolucion = array(
	'type'  => 'number',
	'id'    => 'numero_Ventas',
	'name'  => 'Numero_Resolucion_Ventas',
	'class' => 'form-control',
	'value' => isset($ventas->codigo) ? $ventas->codigo : '',
)) !!}
													</div>
												</div>
												<div class="form-group col-lg-6 col-md-6 col-sm-6 mb-2">
													<label class="font-weight-bold text-center">
														Tipo
													</label>
													<div class="dl-radios">
														<div class="custom-control custom-radio custom-control-inline">
															<input id="habilita_ventas" type="radio" class="custom-control-input" name="Tipo_Resolucion_Ventas" value="H"{!! isset($ventas->tipo) && $ventas->tipo == 'H' ? ' checked' : '' !!}>
															<label class="custom-control-label" for="habilita_ventas">
																Habilita
															</label>
														</div>
														<div class="custom-control custom-radio custom-control-inline">
															<input id="autoriza_ventas" type="radio" class="custom-control-input" name="Tipo_Resolucion_Ventas" value="A"{!! isset($ventas->tipo) && $ventas->tipo == 'A' ? ' checked' : '' !!}>
															<label class="custom-control-label" for="autoriza_ventas">
																Autoriza
															</label>
														</div>
													</div>
												</div>
											</div>

											<div class="form-row">
												<div class="form-group col-lg-8 col-md-8 col-sm-8 mb-2">
													<label for="fecha_ventas" class="font-weight-bold text-center">
														Fecha Resolución
													</label>
													<div class="input-group input-daterange mb-2">
														<div class="input-group-prepend">
															<div class="input-group-text">
																<i class="fa fa-calendar-check"></i>
															</div>
														</div>
															{!! form_input($Fecha_Resolucion = array(
	'type'  => 'text',
	'id'    => 'fecha_ventas',
	'name'  => 'Fecha_Resolucion_Ventas',
	'class' => 'form-control',
)) !!}
													</div>
												</div>
												<div class="form-group col-lg-4 col-md-4 col-sm-4 mb-2">
													<label for="prefijo_ventas" class="font-weight-bold text-center">
														Prefijo
													</label>
													<div class="input-group mb-2">
														<div class="input-group-prepend">
															<div class="input-group-text">
																<i class="fa fa-store-alt"></i>
															</div>
														</div>
															{!! form_input($Prefijo_Resolucion = array(
	'type'  => 'text',
	'id'    => 'prefijo_ventas',
	'name'  => 'Prefijo_Resolucion_Ventas',
	'class' => 'form-control',
	'value' => isset($ventas->prefijo) ? $ventas->prefijo : '',
)) !!}
													</div>
												</div>
											</div>

											<div class="form-inline mb-2">
												<label for="inicio_res_ventas" class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold text-center"> Numeración </label>
												<div class="col-lg-10 col-md-10 col-sm-10">
													<div class="input-group mb-2">
														<div class="input-group-prepend">
															<div class="input-group-text">
																<i class="fa fa-sort-numeric-down"></i>
															</div>
														</div>
															{!! form_input($Inicio_Resolucion = array(
	'type'  => 'number',
	'id'    => 'inicio_res_ventas',
	'name'  => 'Inicio_Resolucion_Ventas',
	'class' => 'form-control',
	'value' => isset($ventas->inicioFactura) ? $ventas->inicioFactura : '',
)) !!}
														<div class="input-group-prepend">
															<div class="input-group-text">
																<i class="fa fa-minus fa-lg-square"></i>
															</div>
														</div>
															{!! form_input($Fin_Resolucion = array(
	'type'  => 'number',
	'id'    => 'fin_res_ventas',
	'name'  => 'Fin_Resolucion_Ventas',
	'class' => 'form-control',
	'value' => isset($ventas->finFactura) ? $ventas->finFactura : '',
)) !!}
													</div>
												</div>
											</div>
										</div>
									</div>
								</div>
							</div>
						</form>
					</div>
					<!-- START card-->

					<!--FACTURACIÓN ELECTRONICA-->
					<!-- START card-->
					<div class="card card-default">
						<form method="POST" action="{!! base_url() !!}actualizar_resoluciones" class="form-horizontal" id="actualizarResolucionesFe">
							<input type="hidden" name="facte" id="facteResolucionesFe" value="true">
							<div class="card-header bg-danger">
								<strong>
									Datos Facturación Electrónica<i class="fa fa-money-check-alt"></i>
								</strong>
								<a class="float-right" href="#" data-tool="card-collapse" data-toggle="tooltip" data-original-title="Minimizar" aria-label="Minimizar">
									<em class="fa fa-minus fa-lg"></em>
								</a>
								<a class="float-right" href="#" data-tool="card-refresh" data-toggle="tooltip" data-spinner="standart" data-original-title="Restablecer" data-dl-click="limpiarResolucionesFe();" aria-label="Restablecer">
									<em class="fa fa-sync-alt fa-lg"></em>
								</a>
								<a class="float-right" data-original-title="Guardar" data-toggle="tooltip" data-dl-click="actualizarResolucionesFe();" aria-label="Guardar">
									<em class="fa fa-save fa-lg"></em>
								</a>
							</div>
							<div class="row card-wrapper collapse show">
								<div class="col-lg-6 col-md-6 col-sm-6">
									<div class="card">
										<div class="card-header text-center">
											<strong>
												Facturación Retroventas <i class="fa fa-upload"></i> y Renovaciones <i class="fa fa-sync-alt"></i>
											</strong>
										</div>
										<div class="card-body">
											<div class="form-row">
												<div class="form-group col-lg-6 col-md-6 col-sm-6 mb-2">
													<label for="numero_sobrecostos" class="font-weight-bold text-center">
														Resolución DIAN
													</label>
													<div class="input-group mb-1">
														<div class="input-group-prepend">
															<div class="input-group-text">
																<i class="fa fa-file-alt"></i>
															</div>
														</div>
														{!! form_input($Numero_Resolucion = array(
	'type'  => 'number',
	'id'    => 'numero_sobrecostos',
	'name'  => 'Numero_Resolucion_Sobre',
	'class' => 'form-control',
	'value' => isset($sobreFe->codigo) ? $sobreFe->codigo : '',
)) !!}
													</div>
												</div>
												<div class="form-group col-lg-6 col-md-6 col-sm-6 mb-2">
													<label class="font-weight-bold text-center">
														Tipo
													</label>
													<div class="dl-radios">
														<div class="custom-control custom-radio custom-control-inline">
															<input id="habilitaFe" type="radio" class="custom-control-input" name="Tipo_Resolucion_Sobrecostos" value="H"{!! isset($sobreFe->tipo) && $sobreFe->tipo == 'H' ? ' checked' : '' !!}>
															<label class="custom-control-label" for="habilitaFe">
																Habilita
															</label>
														</div>
														<div class="custom-control custom-radio custom-control-inline">
															<input id="autorizaFe" type="radio" class="custom-control-input" name="Tipo_Resolucion_Sobrecostos" value="A"{!! isset($sobreFe->tipo) && $sobreFe->tipo == 'A' ? ' checked' : '' !!}>
															<label class="custom-control-label" for="autorizaFe">
																Autoriza
															</label>
														</div>
													</div>
												</div>
											</div>

											<div class="form-row">
												<div class="form-group col-lg-8 col-md-8 col-sm-8 mb-2">
													<label for="fecha_sobrecostos_fe" class="font-weight-bold text-center">
														Fecha Resolución
													</label>
													<div class="input-group input-daterange mb-2">
														<div class="input-group-prepend">
															<div class="input-group-text">
																<i class="fa fa-calendar-check"></i>
															</div>
														</div>
															{!! form_input($Fecha_Resolucion = array(
	'type'  => 'text',
	'id'    => 'fecha_sobrecostos_fe',
	'name'  => 'Fecha_Resolucion_Sobre',
	'class' => 'form-control',
)) !!}
													</div>
												</div>
												<div class="form-group col-lg-4 col-md-4 col-sm-4 mb-2">
													<label for="prefijo_sobrecostos" class="font-weight-bold text-center">
														Prefijo
													</label>
													<div class="input-group mb-2">
														<div class="input-group-prepend">
															<div class="input-group-text">
																<i class="fa fa-store-alt"></i>
															</div>
														</div>
															{!! form_input($Prefijo_Resolucion = array(
	'type'  => 'text',
	'id'    => 'prefijo_sobrecostos',
	'name'  => 'Prefijo_Resolucion_Sobre',
	'class' => 'form-control',
	'value' => isset($sobreFe->prefijo) ? $sobreFe->prefijo : '',
)) !!}
													</div>
												</div>
											</div>

											<div class="form-inline mb-2">
												<label for="inicio_res_sobrecostos" class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold text-center"> Numeración </label>
												<div class="col-lg-10 col-md-10 col-sm-10">
													<div class="input-group mb-2">
														<div class="input-group-prepend">
															<div class="input-group-text">
																<i class="fa fa-sort-numeric-down"></i>
															</div>
														</div>
															{!! form_input($Inicio_Resolucion = array(
	'type'  => 'number',
	'id'    => 'inicio_res_sobrecostos',
	'name'  => 'Inicio_Resolucion_Sobre',
	'class' => 'form-control',
	'value' => isset($sobreFe->inicioFactura) ? $sobreFe->inicioFactura : '',
)) !!}
														<div class="input-group-prepend">
															<div class="input-group-text">
																<i class="fa fa-minus fa-lg-square"></i>
															</div>
														</div>
															{!! form_input($Fin_Resolucion = array(
	'type'  => 'number',
	'id'    => 'fin_res_sobrecostos',
	'name'  => 'Fin_Resolucion_Sobre',
	'class' => 'form-control',
	'value' => isset($sobreFe->finFactura) ? $sobreFe->finFactura : '',
)) !!}
													</div>
												</div>
											</div>
										</div>
									</div>
								</div>
								<div class="col-lg-6 col-md-6 col-sm-6">
									<div class="card">
										<div class="card-header text-center">
											<strong>
												Facturación Ventas <i class="fa fa-shopping-cart"></i>
											</strong>
										</div>
										<div class="card-body mb-2">
											<div class="form-row">
												<div class="form-group col-lg-6 col-md-6 col-sm-6 mb-2">
													<label for="numero_Ventas" class="font-weight-bold text-center">
														Resolución DIAN
													</label>
													<div class="input-group mb-1">
														<div class="input-group-prepend">
															<div class="input-group-text">
																<i class="fa fa-file-alt"></i>
															</div>
														</div>
															{!! form_input($Numero_Resolucion = array(
	'type'  => 'number',
	'id'    => 'numero_Ventas',
	'name'  => 'Numero_Resolucion_Ventas',
	'class' => 'form-control',
	'value' => isset($ventasFe->codigo) ? $ventasFe->codigo : '',
)) !!}
													</div>
												</div>
												<div class="form-group col-lg-6 col-md-6 col-sm-6 mb-2">
													<label class="font-weight-bold text-center">
														Tipo
													</label>
													<div class="dl-radios">
														<div class="custom-control custom-radio custom-control-inline">
															<input id="habilita_ventasFe" type="radio" class="custom-control-input" name="Tipo_Resolucion_Ventas" value="H"{!! isset($ventasFe->tipo) && $ventasFe->tipo == 'H' ? ' checked' : '' !!}>
															<label class="custom-control-label" for="habilita_ventasFe">
																Habilita
															</label>
														</div>
														<div class="custom-control custom-radio custom-control-inline">
															<input id="autoriza_ventasFe" type="radio" class="custom-control-input" name="Tipo_Resolucion_Ventas" value="A"{!! isset($ventasFe->tipo) && $ventasFe->tipo == 'A' ? ' checked' : '' !!}>
															<label class="custom-control-label" for="autoriza_ventasFe">
																Autoriza
															</label>
														</div>
													</div>
												</div>
											</div>

											<div class="form-row">
												<div class="form-group col-lg-8 col-md-8 col-sm-8 mb-2">
													<label for="fecha_ventas_fe" class="font-weight-bold text-center">
														Fecha Resolución
													</label>
													<div class="input-group input-daterange mb-2">
														<div class="input-group-prepend">
															<div class="input-group-text">
																<i class="fa fa-calendar-check"></i>
															</div>
														</div>
															{!! form_input($Fecha_Resolucion = array(
	'type'  => 'text',
	'id'    => 'fecha_ventas_fe',
	'name'  => 'Fecha_Resolucion_Ventas',
	'class' => 'form-control',
)) !!}
													</div>
												</div>
												<div class="form-group col-lg-4 col-md-4 col-sm-4 mb-2">
													<label for="prefijo_ventas" class="font-weight-bold text-center">
														Prefijo
													</label>
													<div class="input-group mb-2">
														<div class="input-group-prepend">
															<div class="input-group-text">
																<i class="fa fa-store-alt"></i>
															</div>
														</div>
															{!! form_input($Prefijo_Resolucion = array(
	'type'  => 'text',
	'id'    => 'prefijo_ventas',
	'name'  => 'Prefijo_Resolucion_Ventas',
	'class' => 'form-control',
	'value' => isset($ventasFe->prefijo) ? $ventasFe->prefijo : '',
)) !!}
													</div>
												</div>
											</div>

											<div class="form-inline mb-2">
												<label for="inicio_res_ventas" class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold text-center"> Numeración </label>
												<div class="col-lg-10 col-md-10 col-sm-10">
													<div class="input-group mb-2">
														<div class="input-group-prepend">
															<div class="input-group-text">
																<i class="fa fa-sort-numeric-down"></i>
															</div>
														</div>
															{!! form_input($Inicio_Resolucion = array(
	'type'  => 'number',
	'id'    => 'inicio_res_ventas',
	'name'  => 'Inicio_Resolucion_Ventas',
	'class' => 'form-control',
	'value' => isset($ventasFe->inicioFactura) ? $ventasFe->inicioFactura : '',
)) !!}
														<div class="input-group-prepend">
															<div class="input-group-text">
																<i class="fa fa-minus fa-lg-square"></i>
															</div>
														</div>
															{!! form_input($Fin_Resolucion = array(
	'type'  => 'number',
	'id'    => 'fin_res_ventas',
	'name'  => 'Fin_Resolucion_Ventas',
	'class' => 'form-control',
	'value' => isset($ventasFe->finFactura) ? $ventasFe->finFactura : '',
)) !!}
													</div>
												</div>
											</div>
										</div>
									</div>
								</div>
							</div>
						</form>
					</div>
					<!-- START card-->
					<!--FIN FACTURACIÓN ELECTRONICA-->
				@endif
				<!-- START card-->
				<div class="card card-default mb-3">
					<form method="POST" action="{!! base_url() !!}actualizar_impresion" class="form-horizontal" id="actualizarImpresion">
						<div class="card-header">
							<strong>
								Datos Impresión <i class="fa fa-print"></i>
							</strong>
							<a class="float-right" href="#" data-tool="card-collapse" data-toggle="tooltip" data-original-title="Minimizar" aria-label="Minimizar">
								<em class="fa fa-minus fa-lg"></em>
							</a>
							<a class="float-right" href="#" data-tool="card-refresh" data-toggle="tooltip" data-spinner="standart" data-original-title="Restablecer" data-dl-click="limpiarImpresion();" aria-label="Restablecer">
								<em class="fa fa-sync-alt fa-lg text-primary"></em>
							</a>
							<a class="float-right" data-original-title="Guardar" data-toggle="tooltip" data-dl-click="actualizarImpresion();" aria-label="Guardar">
								<em class="fa fa-save fa-lg text-success"></em>
							</a>
						</div>
						<div class="card-wrapper collapse show">
							<div class="card-body">
								<div class="form-inline mb-2">
									<label for="no_gravados" class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold text-center"> Pie de Facturas Sobrecostos y Prórrogas</label>
									<div class="col-lg-4 col-md-4 col-sm-4">
										<div class="input-group mb-1" data-toggle="tooltip" title="Recuerde reemplazar los saltos de línea (Enter) por -e-">
											<div class="input-group-prepend">
												<div class="input-group-text">
													<i class="fas fa-file-invoice-dollar"></i>
												</div>
											</div>
												{!! form_textarea($No_Gravados_Negocio = array(
	'id'       => 'no_gravados',
	'name'     => 'No_Gravados_Negocio',
	'class'    => 'form-control',
	'rows'     => 4,
	'value'    => isset($negocio->pie_legal_no_gravados) ? $negocio->pie_legal_no_gravados : '',
	'required' => 'ok',
)) !!}
										</div>
									</div>

									<label for="gravados" class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold text-center"> Pie de Facturas Ventas</label>
									<div class="col-lg-4 col-md-4 col-sm-4">
										<div class="input-group mb-1" data-toggle="tooltip" title="Recuerde reemplazar los saltos de línea (Enter) por -e-">
											<div class="input-group-prepend">
												<div class="input-group-text">
													<i class="fas fa-file-invoice"></i>
												</div>
											</div>
												{!! form_textarea($Gravados_Negocio = array(
	'id'       => 'gravados',
	'name'     => 'Gravados_Negocio',
	'class'    => 'form-control',
	'rows'     => 4,
	'value'    => isset($negocio->pie_legal_gravados) ? $negocio->pie_legal_gravados : '',
	'required' => 'ok',
)) !!}
										</div>
									</div>
								</div>

								<div class="form-inline mb-2">
									<label for="no_gravados" class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold text-center"> Pie de Comercial</label>
									<div class="col-lg-4 col-md-4 col-sm-4">
										<div class="input-group mb-1" data-toggle="tooltip" title="Recuerde reemplazar los saltos de línea (Enter) por -e-">
											<div class="input-group-prepend">
												<div class="input-group-text">
													<i class="fas fa-comment"></i>
												</div>
											</div>
												{!! form_textarea($Comercial_Negocio = array(
	'id'       => 'no_gravados',
	'name'     => 'Comercial_Negocio',
	'class'    => 'form-control',
	'rows'     => 2,
	'value'    => isset($negocio->pie_comercial) ? $negocio->pie_comercial : '',
	'required' => 'ok',
)) !!}
										</div>
									</div>

									<label for="impresora" class="col-sm-2 col-md-2 col-xl-2 col-form-label font-weight-bold text-center"> Impresora </label>
									<div class="col-lg-4 col-md-4 col-sm-4">
										<div class="input-group mb-1" data-toggle="tooltip" title="Es el mismo nombre que debe tener en el administrador de impresoras">
											<div class="input-group-prepend">
												<div class="input-group-text">
													<i class="fa fa-print"></i>
												</div>
											</div>
												{!! form_input($Impresora_Negocio = array(
	'type'     => 'text',
	'id'       => 'impresora',
	'name'     => 'Impresora_Negocio',
	'class'    => 'form-control',
	'value'    => isset($negocio->impresora_pos) ? $negocio->impresora_pos : '',
	'required' => 'ok',
)) !!}
										</div>
									</div>
								</div>
							</div>
						</div>
					</form>
				</div>
				<!-- END card-->
			</div>
		</div>
	</section>
<!-- END Main section-->@endsection

@section('scripts')
	<!-- =============== CONSULT CITY ===============-->
	<script nonce="{!! csp_nonce() !!}">
		$(document).on('change', '#idEstado', function(event) {
			var estado = $(this).val();
			if(estado > 0){
				Ciudad.ajaxCiudad('{!! base_url() !!}consultar_ciudad',estado);
			}
		});
		function actualizarInfo() {
			$('#actualizarInfo').submit();
		}
		function limpiarInfo() {
			$('#actualizarInfo')[0].reset();
		}
		function actualizarReglas() {
			$('#actualizarReglas').submit();
		}
		function limpiarReglas() {
			$('#actualizarReglas')[0].reset();
		}
		function actualizarResoluciones() {
			$('#actualizarResoluciones').submit();
		}
		function actualizarResolucionesFe() {
			$('#actualizarResolucionesFe').submit();
		}
		function limpiarResoluciones() {
			$('#actualizarResoluciones')[0].reset();
		}
		function limpiarResolucionesFe() {
			$('#actualizarResolucionesFe')[0].reset();
		}
		function actualizarImpresion() {
			$('#actualizarImpresion').submit();
		}
		function limpiarImpresion() {
			$('#actualizarImpresion')[0].reset();
		}
		$(function () {
			$('[data-toggle="tooltip"]').tooltip()
		})
		$('#fecha_sobrecostos').daterangepicker({
			startDate           : moment('{!! js_texto(isset($sobre->fecha) ? $sobre->fecha : '') !!}'),
			endDate             : moment('{!! js_texto(isset($sobre->fechaFin) ? $sobre->fechaFin : '') !!}'),
			autoApply           : true,
			alwaysShowCalendars : true,
			ranges: {
				'1 meses'  : [moment(), moment().add(1, 'month')],
				'3 meses'  : [moment(), moment().add(3, 'month')],
				'6 meses'  : [moment(), moment().add(6, 'month')],
				'12 meses' : [moment(), moment().add(12, 'month')],
				'18 meses' : [moment(), moment().add(18, 'month')],
				'24 meses' : [moment(), moment().add(24, 'month')],
			},
			locale: {
				format           : 'YYYY-MM-DD',
				separator        : " a ",
				applyLabel       : "Guardar",
				cancelLabel      : "Cancelar",
				fromLabel        : "De",
				toLabel          : "Para",
				customRangeLabel : "Personalizado",
				weekLabel        : "S",
				daysOfWeek       : [
					"Do",
					"Lu",
					"Ma",
					"Mi",
					"Ju",
					"Vi",
					"Sa"
				],
				monthNames: [
					"Enero",
					"Febrero",
					"Marzo",
					"Abril",
					"Mayo",
					"Junio",
					"Julio",
					"Agosto",
					"Septiembre",
					"Octubre",
					"Noviembre",
					"Diciembre"
				],
			}
		});
		$('#fecha_ventas').daterangepicker({
			startDate           : moment('{!! js_texto(isset($ventas->fecha) ? $ventas->fecha : '') !!}'),
			endDate             : moment('{!! js_texto(isset($ventas->fechaFin) ? $ventas->fechaFin : '') !!}'),
			autoApply           : true,
			alwaysShowCalendars : true,
			ranges: {
				'1 meses'  : [moment(), moment().add(1, 'month')],
				'3 meses'  : [moment(), moment().add(3, 'month')],
				'6 meses'  : [moment(), moment().add(6, 'month')],
				'12 meses' : [moment(), moment().add(12, 'month')],
				'18 meses' : [moment(), moment().add(18, 'month')],
				'24 meses' : [moment(), moment().add(24, 'month')],
			},
			locale: {
				format           : 'YYYY-MM-DD',
				separator        : " a ",
				applyLabel       : "Guardar",
				cancelLabel      : "Cancelar",
				fromLabel        : "De",
				toLabel          : "Para",
				customRangeLabel : "Personalizado",
				weekLabel        : "S",
				daysOfWeek       : [
					"Do",
					"Lu",
					"Ma",
					"Mi",
					"Ju",
					"Vi",
					"Sa"
				],
				monthNames: [
					"Enero",
					"Febrero",
					"Marzo",
					"Abril",
					"Mayo",
					"Junio",
					"Julio",
					"Agosto",
					"Septiembre",
					"Octubre",
					"Noviembre",
					"Diciembre"
				],
			}
		});
		/*Facturación Elevtrónica*/
		$('#fecha_sobrecostos_fe').daterangepicker({
			startDate           : moment('{!! js_texto(isset($sobreFe->fecha) ? $sobreFe->fecha : '') !!}'),
			endDate             : moment('{!! js_texto(isset($sobreFe->fechaFin) ? $sobreFe->fechaFin : '') !!}'),
			autoApply           : true,
			alwaysShowCalendars : true,
			ranges: {
				'1 meses'  : [moment(), moment().add(1, 'month')],
				'3 meses'  : [moment(), moment().add(3, 'month')],
				'6 meses'  : [moment(), moment().add(6, 'month')],
				'12 meses' : [moment(), moment().add(12, 'month')],
				'18 meses' : [moment(), moment().add(18, 'month')],
				'24 meses' : [moment(), moment().add(24, 'month')],
			},
			locale: {
				format           : 'YYYY-MM-DD',
				separator        : " a ",
				applyLabel       : "Guardar",
				cancelLabel      : "Cancelar",
				fromLabel        : "De",
				toLabel          : "Para",
				customRangeLabel : "Personalizado",
				weekLabel        : "S",
				daysOfWeek       : [
					"Do",
					"Lu",
					"Ma",
					"Mi",
					"Ju",
					"Vi",
					"Sa"
				],
				monthNames: [
					"Enero",
					"Febrero",
					"Marzo",
					"Abril",
					"Mayo",
					"Junio",
					"Julio",
					"Agosto",
					"Septiembre",
					"Octubre",
					"Noviembre",
					"Diciembre"
				],
			}
		});
		$('#fecha_ventas_fe').daterangepicker({
			startDate           : moment('{!! js_texto(isset($ventasFe->fecha) ? $ventasFe->fecha : '') !!}'),
			endDate             : moment('{!! js_texto(isset($ventasFe->fechaFin) ? $ventasFe->fechaFin : '') !!}'),
			autoApply           : true,
			alwaysShowCalendars : true,
			ranges: {
				'1 meses'  : [moment(), moment().add(1, 'month')],
				'3 meses'  : [moment(), moment().add(3, 'month')],
				'6 meses'  : [moment(), moment().add(6, 'month')],
				'12 meses' : [moment(), moment().add(12, 'month')],
				'18 meses' : [moment(), moment().add(18, 'month')],
				'24 meses' : [moment(), moment().add(24, 'month')],
			},
			locale: {
				format           : 'YYYY-MM-DD',
				separator        : " a ",
				applyLabel       : "Guardar",
				cancelLabel      : "Cancelar",
				fromLabel        : "De",
				toLabel          : "Para",
				customRangeLabel : "Personalizado",
				weekLabel        : "S",
				daysOfWeek       : [
					"Do",
					"Lu",
					"Ma",
					"Mi",
					"Ju",
					"Vi",
					"Sa"
				],
				monthNames: [
					"Enero",
					"Febrero",
					"Marzo",
					"Abril",
					"Mayo",
					"Junio",
					"Julio",
					"Agosto",
					"Septiembre",
					"Octubre",
					"Noviembre",
					"Diciembre"
				],
			}
		});

	</script>
</body>
</html>@endsection
