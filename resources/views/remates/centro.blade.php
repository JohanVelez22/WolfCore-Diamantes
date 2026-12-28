@extends('layouts.ci')

{{-- WCD-REQ-011 · Centro de Remates. Datos de CentroRematesController::pantalla; la lista la pinta remates.centro_script. --}}
@section('contenido')
@include('remates.estilos')
<section class="section-container">
	<div class="content-wrapper dl-tablero">
		<div class="container-fluid rm" id="rm">
			<div class="rm-titulo">
				<div><h1>Centro de Remates</h1><strong>{{ $sede }}</strong></div>
				<ol class="rm-pasos" id="rmPasos"><li><strong>Revisar</strong></li><li><strong>Aplazar excepciones</strong></li><li><strong>Confirmar</strong></li></ol>
				<div class="rm-acciones">
					<button type="button" class="btn rm-boton rm-suave" id="rmActualizar"><i class="fa fa-rotate" aria-hidden="true"></i> <span></span></button>
				</div>
			</div>
			<div class="rm-cabeza"><dl id="rmCabeza"></dl></div>
			<div class="rm-aviso" id="rmPrevia" hidden>
				<p><strong>Esto es una vista previa del remate de hoy.</strong> Para empezar a decidir, prepárelo. Nada se retira hasta que confirme.</p>
				<button type="button" class="btn btn-primary rm-boton" id="rmPreparar"><i class="fa fa-play" aria-hidden="true"></i> Preparar el remate</button>
			</div>
			<div class="rm-tarjetas" id="rmTarjetas" role="group" aria-label="Filtrar por estado"></div>
			<div class="rm-filtros">
				<div><label for="rmBuscar">Buscar</label><input type="search" class="form-control" id="rmBuscar" autocomplete="off" placeholder="Contrato, cédula, nombre o artículo"></div>
				<div><label for="rmVer">Mostrar</label>
					<select class="form-control" id="rmVer">
						<option value="">Todos los contratos</option><option value="PENDIENTES">Lo que hay que resolver</option><option value="LISTO">Listos</option><option value="PAGO_RECIENTE">Listos que pagaron hace poco</option><option value="APLAZADO">Aplazados</option><option value="PROMESAS">Promesas de pago</option>
						<option value="PROMESA_VENCIDA">Promesas vencidas</option><option value="REVISAR">Por revisar</option><option value="ORIGINALES">Sin renovaciones (originales)</option><option value="RENOVACIONES">Con renovaciones</option>
						<option value="RENOVADO">Renovados en este periodo</option><option value="OTRA_SEDE">Pagos en otra sucursal</option><option value="VIGENTE">No entran todavía</option>
					</select></div>
				<div><label for="rmCategoria">Categoría</label><select class="form-control" id="rmCategoria"><option value="">Todas</option></select></div>
				<div><label for="rmOrden">Ordenar por</label><select class="form-control" id="rmOrden"><option value="">Lo que pide atención</option><option value="dias">Más días vencido</option><option value="capital">Mayor capital</option><option value="numero">Número de contrato</option><option value="cliente">Cliente</option></select></div>
				<button type="button" class="btn rm-boton rm-suave" id="rmMas" aria-expanded="false" aria-controls="rmFiltrosMas">Más filtros</button>
			</div>
			<div class="rm-mas" id="rmFiltrosMas" hidden>
				<div><label for="rmDesde">Venció desde</label><input type="date" class="form-control" id="rmDesde"></div>
				<div><label for="rmHasta">Venció hasta</label><input type="date" class="form-control" id="rmHasta"></div>
				<div><label for="rmMin">Capital desde</label><input type="text" inputmode="numeric" class="form-control" id="rmMin" placeholder="$ 0"></div>
				<div><label for="rmMax">Capital hasta</label><input type="text" inputmode="numeric" class="form-control" id="rmMax" placeholder="Sin tope"></div>
				<div class="align-self-end"><button type="button" class="btn rm-boton rm-suave w-100" id="rmLimpiar">Quitar filtros</button></div>
			</div>
			<p id="rmCuenta" role="status" aria-live="polite" class="mb-2"></p>
			<table class="rm-tabla" aria-describedby="rmCuenta">
				<caption class="sr-only">Contratos del remate</caption>
				<thead><tr><th scope="col"><input type="checkbox" id="rmTodos" aria-label="Marcar todos los que se muestran"></th><th scope="col">Contrato</th><th scope="col">Cliente</th><th scope="col">Artículo</th><th scope="col" class="rm-num">Capital</th><th scope="col" class="rm-num">Días vencido</th><th scope="col">Estado</th><th scope="col">Acción</th></tr></thead>
				<tbody id="rmFilas"></tbody>
			</table>
			<div class="text-center mt-3"><button type="button" class="btn rm-boton rm-suave" id="rmVerMas" hidden></button></div>
			<div class="rm-barra">
				<p><strong id="rmMarcados"></strong><span class="rm-guardado d-block" id="rmGuardado"></span></p>
				<button type="button" class="btn btn-warning rm-boton" id="rmAplazarVarios" hidden><i class="fa fa-calendar-plus" aria-hidden="true"></i> Aplazar marcados</button>
				<button type="button" class="btn rm-boton rm-suave" id="rmBorrador"><i class="fa fa-floppy-disk" aria-hidden="true"></i> Guardar borrador</button>
				<button type="button" class="btn rm-boton rm-suave" id="rmResumen"><i class="fa fa-list" aria-hidden="true"></i> Ver resumen</button>
				<button type="button" class="btn btn-success rm-boton" id="rmConfirmar" @if (! $puedeConfirmar) data-sin-permiso="1" @endif><i class="fa fa-check" aria-hidden="true"></i> Confirmar remate</button>
			</div>

			<dialog class="rm-ventana" id="rmVAplazar" aria-labelledby="rmVAplazarT">
				<form method="dialog" id="rmFAplazar">
					<header><h2 id="rmVAplazarT"></h2><button type="button" class="btn rm-boton rm-suave" data-cerrar>Cerrar</button></header>
					<div class="rm-cuerpo">
						<div id="rmADatos"></div>
						<fieldset class="rm-motivos"><legend class="h5">¿Por qué se aplaza?</legend>
							@foreach ($plantillas as $p)<label><input type="radio" name="plantilla" value="{{ $p->codigo }}" required> {{ $p->nombre }}</label>@endforeach
						</fieldset>
						<div id="rmAFecha" class="mt-3" hidden>
							<label for="rmAFechaI">¿Hasta qué fecha?</label>
							<div class="rm-acciones"><button type="button" class="btn rm-boton rm-suave" data-dias="0">Hoy</button><button type="button" class="btn rm-boton rm-suave" data-dias="1">Mañana</button><button type="button" class="btn rm-boton rm-suave" data-dias="3">3 días</button><button type="button" class="btn rm-boton rm-suave" data-dias="8">8 días</button><button type="button" class="btn rm-boton rm-suave" data-dias="15">15 días</button><button type="button" class="btn rm-boton rm-suave" id="rmAProximo" hidden>Próximo remate</button>
								<input type="date" class="form-control w-auto" id="rmAFechaI"></div>
						</div>
						<div id="rmASede" class="mt-3" hidden><label for="rmASedeI">¿En qué sucursal dice que pagó?</label><select class="form-control" id="rmASedeI"><option value="">Elija la sucursal</option>@foreach ($sedes as $s)<option value="{{ (int) $s->id }}">{{ $s->sede }}</option>@endforeach</select></div>
						<div id="rmAResp" class="mt-3" hidden><label for="rmARespI">¿Quién lo autorizó?</label><input type="text" class="form-control" id="rmARespI" maxlength="80" autocomplete="off"></div>
						<div class="rm-observa" role="status" aria-live="polite"><strong>Quedará escrito:</strong><br><span id="rmATexto">Elija el motivo y el texto se escribe solo.</span></div>
						<label for="rmAObs" id="rmAObsT">Agregar algo más (opcional)</label><textarea class="form-control" id="rmAObs" rows="2" maxlength="300"></textarea>
						<div id="rmARevision" class="mt-3" role="status" aria-live="polite"></div>
						<p class="mt-3 mb-0">Aplazar no cambia el capital, los intereses, el vencimiento ni la caja.</p>
					</div>
					<footer><button type="button" class="btn rm-boton rm-suave" data-cerrar>Cancelar</button><button type="submit" class="btn btn-warning rm-boton" id="rmAGuardar">Guardar aplazamiento</button></footer>
				</form>
			</dialog>
			<dialog class="rm-ventana" id="rmVIncluir" aria-labelledby="rmVIncluirT">
				<form method="dialog" id="rmFIncluir">
					<header><h2 id="rmVIncluirT"></h2><button type="button" class="btn rm-boton rm-suave" data-cerrar>Cerrar</button></header>
					<div class="rm-cuerpo"><p id="rmIPorque"></p><label for="rmINota">¿Qué se verificó o qué pasó?</label><textarea class="form-control" id="rmINota" rows="3" maxlength="300" minlength="5" required></textarea><p class="mt-3 mb-0">El contrato se vuelve a evaluar. Si cumple la regla, queda listo para el remate; no se retira hasta confirmar.</p></div>
					<footer><button type="button" class="btn rm-boton rm-suave" data-cerrar>Cancelar</button><button type="submit" class="btn btn-primary rm-boton">Quitar el aplazamiento</button></footer>
				</form>
			</dialog>
			<dialog class="rm-ventana rm-lado" id="rmVComparar" aria-labelledby="rmVCompararT"><div><header><h2 id="rmVCompararT"></h2><button type="button" class="btn rm-boton rm-suave" data-cerrar>Cerrar</button></header><div class="rm-cuerpo" id="rmCComparar" tabindex="0"></div></div></dialog>
			<dialog class="rm-ventana" id="rmVResumen" aria-labelledby="rmVResumenT">
				<form method="dialog" id="rmFResumen">
					<header><h2 id="rmVResumenT">Resumen del remate</h2><button type="button" class="btn rm-boton rm-suave" data-cerrar>Cerrar</button></header>
					<div class="rm-cuerpo"><div id="rmRCuerpo"></div>
						<div id="rmRConfirma" hidden><label for="rmRNota">Nota para el acta (opcional)</label><input type="text" class="form-control" id="rmRNota" maxlength="300" autocomplete="off">
							<label class="d-flex align-items-center mt-3 mb-0"><input type="checkbox" class="rm-caja mr-2" id="rmRSeguro"> Revisé el resumen y autorizo este remate</label></div></div>
					<footer><a class="btn rm-boton rm-suave" target="_blank" rel="noopener" href="{{ base_url('centro_remates_resumen?formato=pdf') }}">PDF</a><a class="btn rm-boton rm-suave" href="{{ base_url('centro_remates_resumen?formato=excel') }}">Excel</a>
						<button type="button" class="btn rm-boton rm-suave" id="rmRCancelarLote">Cancelar la preparación</button><button type="submit" class="btn btn-success rm-boton" id="rmRConfirmar" disabled>Confirmar remate</button></footer>
				</form>
			</dialog>
		</div>
	</div>
</section>
@endsection

@section('scripts')
<script type="application/json" id="rmDatos" nonce="{!! csp_nonce() !!}">{!! json_encode($datos, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) !!}</script>
<script type="application/json" id="rmFijos" nonce="{!! csp_nonce() !!}">{!! json_encode(['plantillas' => array_column($plantillas, null, 'codigo'), 'casos' => App\Services\Remates\CentroRematesService::CASOS, 'varios' => $puedeVarios, 'filtro' => $filtro], JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) !!}</script>
@include('remates.centro_script')
@endsection
