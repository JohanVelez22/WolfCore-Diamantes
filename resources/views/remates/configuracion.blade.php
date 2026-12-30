@extends('layouts.ci')

{{-- WCD-REQ-011 · Configuración de Remates (167). Todos la ven; solo un administrador guarda (lo exige la base). --}}
@section('contenido')
@include('remates.estilos')
@php
	$oculto = '<input type="hidden" name="'.csrf_nombre().'" value="'.csrf_hash().'">';
	$tablas = ['remate_plantilla' => 'Motivo', 'remate_sede' => 'Fecha de remate', 'remate_regla' => 'Regla'];
@endphp
<section class="section-container"><div class="content-wrapper dl-tablero"><div class="container-fluid rm">
	<div class="rm-titulo"><div><h1>Configuración de remates <i class="fa fa-gear" aria-hidden="true"></i></h1><p class="rm-guia">Cuándo entra un contrato, fechas previstas y motivos para aplazar</p></div></div>
	@unless ($esAdmin)<p class="rm-observa">Usted puede ver la configuración. Solo un administrador la cambia.</p>@endunless
	<fieldset @disabled(! $esAdmin)>
	<div class="rm-bloque"><h2>Cuándo entra un contrato</h2>
		<p>Es candidato con <strong>{{ $meses }} meses de calendario sin pagar</strong>. A los <strong>{{ $referencia }} meses</strong> pide atención prioritaria y, si los pasa, una justificación para rematarlo. No es un límite. Nada se remata solo: decide la gerencia.</p>
		<p>Los dos números se cambian en Opciones › Centro de Configuración.</p>
		<p>Aquí se puede dejar otro número de meses para una sucursal o una categoría. Una regla nueva queda inactiva hasta que la dirección la apruebe y un administrador la active.</p>
		@foreach ([...$reglas, null] as $r)
			<form method="post" action="{{ base_url('remates_regla') }}" class="rm-mas rm-fila-regla align-items-end">{!! $oculto !!}
				@if ($r)<input type="hidden" name="sede" value="{{ $r->fk_negocio }}"><input type="hidden" name="categoria" value="{{ $r->fk_grupo }}"><div class="rm-doble"><strong>{{ $r->sede }}</strong><br>Categoría: {{ $r->categoria }}</div>
				@else
				<div><label for="nSede">Sucursal</label><select class="form-control" id="nSede" name="sede"><option value="">Todas</option>@foreach ($calendario as $c)<option value="{{ $c->id }}">{{ $c->sede }}</option>@endforeach</select></div>
				<div><label for="nCat">Categoría</label><select class="form-control" id="nCat" name="categoria"><option value="">Todas</option>@foreach ($categorias as $c)<option value="{{ $c->id }}">{{ $c->nombre }}</option>@endforeach</select></div>
				@endif
				<div><label>Meses sin pagar <input type="number" min="1" max="36" required class="form-control" name="meses" value="{{ $r?->meses }}"></label></div>
				<div><label>Quién aprobó y por qué <input type="text" maxlength="200" required class="form-control" name="motivo" value="{{ $r?->motivo }}"></label></div>
				@if ($r)<div><label class="rm-marca"><input type="checkbox" class="rm-caja" name="activa" value="1" @checked($r->activa === 't')> Activa</label></div>@endif
				<div @class(['rm-doble' => ! $r])><button class="btn rm-boton {{ $r ? 'rm-suave' : 'btn-primary' }}">{{ $r ? 'Guardar' : 'Agregar regla' }}</button></div>
			</form>
		@endforeach
	</div>
	<div class="rm-bloque"><h2>Fecha prevista por sucursal (opcional)</h2><p>Solo es un recordatorio. El remate se hace cuando la gerencia lo decida, con o sin fecha.</p>
		@foreach ($calendario as $c)
			<form method="post" action="{{ base_url('remates_calendario') }}" class="rm-mas rm-fila-fecha align-items-end">{!! $oculto !!}<input type="hidden" name="sede" value="{{ $c->id }}">
				<div><strong>{{ $c->sede }}</strong><br>Último: {{ $c->ultimo ? date('d/m/Y', strtotime($c->ultimo)) : 'ninguno' }}</div>
				<div><label>Próximo remate <input type="date" class="form-control" name="fecha" value="{{ $c->proxima_fecha }}"></label></div>
				<div><label>Cada cuántos días <input type="number" min="1" max="366" class="form-control" name="cada" value="{{ $c->cada_dias }}"></label></div>
				<div><label>Nota <input type="text" maxlength="200" class="form-control" name="nota" value="{{ $c->nota }}"></label></div>
				<div><button class="btn rm-boton rm-suave" aria-label="Guardar la fecha de {{ $c->sede }}">Guardar</button></div>
			</form>
		@endforeach
	</div>
	<div class="rm-bloque"><h2>Motivos para aplazar</h2><p>En el texto, {fecha} se cambia por la fecha elegida. Un motivo inactivo no se ofrece, pero lo ya aplazado con él se conserva.</p>
		@foreach ($plantillas as $m)
			<form method="post" action="{{ base_url('remates_motivo') }}" class="rm-mas rm-ancho rm-fila-motivo align-items-end">{!! $oculto !!}<input type="hidden" name="codigo" value="{{ $m->codigo }}">
				<div><label>{{ $m->codigo }} <textarea maxlength="60" rows="2" required class="form-control" name="nombre">{{ $m->nombre }}</textarea></label></div>
				<div><label>Texto automático <textarea maxlength="300" rows="2" class="form-control" name="texto">{{ $m->texto }}</textarea></label></div>
				<div><label class="rm-marca"><input type="checkbox" class="rm-caja" name="activo" value="1" @checked($m->activo === 't')> Activo</label><label class="rm-marca"><input type="checkbox" class="rm-caja" name="pide_fecha" value="1" @checked($m->pide_fecha === 't')> Pide fecha</label><label class="rm-marca"><input type="checkbox" class="rm-caja" name="bloquea" value="1" @checked($m->bloquea === 't')> Bloquea hasta verificar</label></div>
				<div><button class="btn rm-boton rm-suave" aria-label="Guardar el motivo {{ $m->codigo }}">Guardar</button></div>
			</form>
		@endforeach
	</div>
	</fieldset>
	<div class="rm-bloque"><h2>Historial de cambios</h2>
		@if ($cambios === [])<p>Nadie ha cambiado la configuración.</p>@else
		<table class="rm-lista"><thead><tr><th scope="col">Fecha</th><th scope="col">Usuario</th><th scope="col">Qué cambió</th></tr></thead><tbody>
			@foreach ($cambios as $c)
				@php $v = json_decode((string) $c->cambios, true) ?: []; @endphp
				<tr><td>{{ $c->fecha }}</td><td>{{ $c->usuario }}</td><td>{{ $tablas[$c->tabla] ?? $c->tabla }}: {{ collect($v)->except(['fk_usuario', 'actualizado'])->map(fn ($x, $k) => str_replace('_', ' ', $k).' '.(is_scalar($x) || $x === null ? json_encode($x, JSON_UNESCAPED_UNICODE) : implode(' → ', array_map(fn ($y) => json_encode($y, JSON_UNESCAPED_UNICODE), array_values((array) $x)))))->implode(', ') }}</td></tr>
			@endforeach
		</tbody></table>@endif
	</div>
</div></div></section>
@endsection
