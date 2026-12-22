@extends('layouts.ci')

{{-- movimientos/V_Modificar_Movimientos (Proyectodiamantes 3.9.0), convertida literal. --}}
@section('contenido')
	@php
		/*
		 * Modificar > Movimientos (permiso 105). Datos: C_ModificarMovimientos::index ($conceptos para el
		 * filtro, $autoriza = permiso 109, $fechaUsuario). Búsqueda, resultados y la ventana de corrección
		 * los maneja V_Script_Modificar_Movimientos.php por AJAX.
		 */
		$hasta = $fechaUsuario ? $fechaUsuario : date('Y-m-d');
		$desde = date('Y-m-d', strtotime($hasta.' -7 day'));
	@endphp
	<section class="section-container">
		<div class="content-wrapper">
			<div class="content-heading">
				<div>
					Modificar Movimientos <i class="fa fa-exchange-alt"></i>
					<small>Corregir ingresos y egresos de caja sin anularlos</small>
				</div>
			</div>
			<div class="container-fluid">
				<div class="alert alert-info">
					<i class="fa fa-circle-info"></i>
					Se puede corregir el <strong>concepto</strong>, el <strong>tercero</strong>, la <strong>observación</strong>, el <strong>valor</strong> y la <strong>fecha</strong>
					de un ingreso o egreso hecho a mano, siempre con el motivo. La caja se corrige con él.
					No se puede si está anulado, si lo generó otra operación (retiros, separados), si está fuera de su rango de fechas
					o si la caja de ese día (o de uno posterior) ya está <strong>cerrada</strong>.
				</div>

				<form id="formBuscarMov" autocomplete="off">
					<div class="card mb-3">
						<div class="card-header"><i class="fa fa-search"></i> Buscar movimientos</div>
						<div class="card-body">
							<div class="form-row">
								<div class="col-6 col-md-2 mb-3">
									<label for="busNumero">Número</label>
									<input type="number" min="1" class="form-control" id="busNumero" name="numero">
								</div>
								<div class="col-6 col-md-2 mb-3">
									<label for="busClase">Clase</label>
									<select class="form-control" id="busClase" name="clase">
										<option value="">Ingresos y egresos</option>
										<option value="I">Ingresos</option>
										<option value="E">Egresos</option>
									</select>
								</div>
								<div class="col-6 col-md-2 mb-3">
									<label for="busTipo">Caja</label>
									<select class="form-control" id="busTipo" name="tipoCompra">
										<option value="">Todas</option>
										<option value="1">Menores</option>
										<option value="3">Mayores (Movimientos M)</option>
									</select>
								</div>
								<div class="col-6 col-md-2 mb-3">
									<label for="busDesde">Desde</label>
									<input type="date" class="form-control" id="busDesde" name="desde" value="{!! html_escape($desde) !!}">
								</div>
								<div class="col-6 col-md-2 mb-3">
									<label for="busHasta">Hasta</label>
									<input type="date" class="form-control" id="busHasta" name="hasta" value="{!! html_escape($hasta) !!}">
								</div>
								<div class="col-6 col-md-2 mb-3">
									<label for="busEstado">Estado</label>
									<select class="form-control" id="busEstado" name="estado">
										<option value="activos">Activos</option>
										<option value="">Todos</option>
										<option value="anulados">Anulados</option>
									</select>
								</div>
								<div class="col-md-4 mb-3">
									<label for="busConcepto">Concepto</label>
									<select class="form-control" id="busConcepto" name="concepto">
										<option value="">Todos</option>
										@php foreach ($conceptos as $c): @endphp
											<option value="{!! (int) $c->id !!}" data-signo="{!! (int) $c->signo !!}">{!! (int) $c->signo === 1 ? 'Ingreso' : 'Egreso' !!} · {!! html_escape($c->nombre) !!}</option>
										@php endforeach; @endphp
									</select>
								</div>
								<div class="col-md-4 mb-3">
									<label for="busTercero">Tercero (documento o nombre)</label>
									<input type="text" class="form-control" id="busTercero" name="tercero" maxlength="60">
								</div>
								<div class="col-md-4 mb-3">
									<label for="busTexto">Observación contiene</label>
									<input type="text" class="form-control" id="busTexto" name="texto" maxlength="60">
								</div>
							</div>
						</div>
						<div class="card-footer">
							<button type="submit" class="btn btn-primary" id="btnBuscarMov"><i class="fa fa-search"></i> Buscar</button>
							<button type="reset" class="btn btn-secondary"><i class="fa fa-eraser"></i> Limpiar</button>
						</div>
					</div>
				</form>

				<div class="card mb-3">
					<div class="card-header"><i class="fa fa-list"></i> Resultados <span class="badge badge-info ml-2" id="movTotal">0</span></div>
					<div class="card-body">
						<p class="text-muted mb-2 d-none" id="movLimite">Se muestran los 200 más recientes: precise la búsqueda para ver otros.</p>
						<div class="table-responsive">
							<table class="table table-sm table-hover" id="tablaMovimientos">
								<thead>
									<tr>
										<th>Nº</th><th>Clase</th><th>Fecha</th><th>Concepto</th><th>Tercero</th>
										<th class="text-right">Valor</th><th>Observación</th><th>Usuario</th><th>Estado</th><th></th>
									</tr>
								</thead>
								<tbody>
									<tr><td colspan="10" class="text-center text-muted">Use los filtros y pulse Buscar.</td></tr>
								</tbody>
							</table>
						</div>
					</div>
				</div>
			</div>
		</div>
	</section>

	<!-- Ventana de corrección -->
	<div class="modal fade" id="modalMovimiento" tabindex="-1" role="dialog" aria-labelledby="modalMovTitulo" aria-hidden="true">
		<div class="modal-dialog modal-lg" role="document">
			<div class="modal-content">
				<div class="modal-header">
					<h4 class="modal-title" id="modalMovTitulo">Movimiento</h4>
					<button type="button" class="close" data-dismiss="modal" aria-label="Cerrar"><span aria-hidden="true">&times;</span></button>
				</div>
				<form id="formModMov" autocomplete="off">
					<div class="modal-body">
						<div class="alert alert-warning d-none" id="movBloqueo"></div>
						<input type="hidden" id="modId" name="id">
						<input type="hidden" id="modPersona" name="personaId">
						<div class="form-row">
							<div class="col-md-6 mb-3">
								<label for="modConcepto">Concepto</label>
								<select class="form-control" id="modConcepto" name="concepto" required></select>
							</div>
							<div class="col-md-6 mb-3">
								<label for="modCedula">Tercero (documento)</label>
								<div class="input-group">
									<input type="text" class="form-control" id="modCedula" maxlength="20" required>
									<div class="input-group-append">
										<button type="button" class="btn btn-secondary" id="btnTercero" aria-label="Buscar tercero"><i class="fa fa-search"></i></button>
									</div>
								</div>
								<small class="form-text text-muted" id="modTerceroNombre"></small>
							</div>
							<div class="col-md-6 mb-3">
								<label for="modValor">Valor</label>
								<div class="input-group">
									<div class="input-group-prepend"><span class="input-group-text">$</span></div>
									<input type="text" inputmode="numeric" class="form-control" id="modValor" name="valor" required>
								</div>
							</div>
							<div class="col-md-6 mb-3">
								<label for="modFecha">Fecha</label>
								<input type="date" class="form-control" id="modFecha" name="fecha" required>
								<small class="form-text text-muted" id="modRango"></small>
							</div>
							<div class="col-12 mb-3">
								<label for="modObs">Observación</label>
								<input type="text" class="form-control" id="modObs" name="obs" maxlength="200">
							</div>
							<div class="col-12 mb-3">
								<label for="modMotivo">Motivo de la modificación <span class="text-danger">*</span></label>
								<input type="text" class="form-control" id="modMotivo" name="motivo" minlength="10" maxlength="200" required
									placeholder="Ej.: el valor real del recibo es $45.000">
							</div>
						</div>
						<div class="alert alert-secondary mb-3" id="modCaja"></div>
						<div class="alert alert-danger d-none" id="modAvisos"></div>
						<div class="form-group d-none" id="modAutorizarGrupo">
							<div class="checkbox c-checkbox">
								<label><input type="checkbox" id="modAutorizar" value="1"><span class="fa fa-check"></span>
									Entiendo la advertencia y autorizo la corrección (queda registrada a mi nombre).</label>
							</div>
						</div>
						<div id="modHistorialCaja" class="d-none">
							<h5 class="mt-2"><i class="fa fa-clock-rotate-left"></i> Modificaciones anteriores</h5>
							<div class="table-responsive">
								<table class="table table-sm">
									<thead><tr><th>Fecha</th><th>Usuario</th><th>Motivo</th><th>Cambios</th></tr></thead>
									<tbody id="modHistorial"></tbody>
								</table>
							</div>
						</div>
					</div>
					<div class="modal-footer">
						<a class="btn btn-secondary" id="modImprimir" href="#" target="_blank" rel="noopener"><i class="fa fa-print"></i> Comprobante</a>
						<button type="button" class="btn btn-secondary" data-dismiss="modal">Cerrar</button>
						<button type="submit" class="btn btn-success" id="btnGuardarMov"><i class="fa fa-save"></i> Guardar corrección</button>
					</div>
				</form>
			</div>
		</div>
	</div>
	<script nonce="{!! csp_nonce() !!}">var movAutoriza = {!! $autoriza ? 'true' : 'false' !!};</script>
@endsection

@section('scripts')
@include('movimientos.modificar_script')
@endsection
