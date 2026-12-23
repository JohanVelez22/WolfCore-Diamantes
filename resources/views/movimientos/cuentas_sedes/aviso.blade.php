{{-- WCD-FIN-008: aviso de plata entre sedes por prórrogas. $cuentasSedes = CuentasSedesService::resumen(). Sin pendientes no pinta nada. --}}
@foreach ($cuentasSedes['entregar'] as $r)
<div class="alert alert-warning" role="status"><i class="fa fa-people-arrows" aria-hidden="true"></i> <strong>Tiene ${{ pesos((float) $r->total) }} que NO son de esta sede: son de {{ $r->sede }}.</strong> {{ (int) $r->cantidad }} prórroga(s) pagadas aquí, por entregar. <a class="btn btn-secondary btn-sm" href="{{ base_url('cuentas_sedes') }}">Ver cuentas entre sedes</a></div>
@endforeach
@foreach ($cuentasSedes['cobrar'] as $r)
<div class="alert alert-info" role="status"><i class="fa fa-hand-holding-dollar" aria-hidden="true"></i> <strong>{{ $r->sede }} le tiene ${{ pesos((float) $r->total) }} de {{ (int) $r->cantidad }} prórroga(s) de esta sede.</strong> Cuando le lleguen, confírmelo. <a class="btn btn-secondary btn-sm" href="{{ base_url('cuentas_sedes') }}">Ver cuentas entre sedes</a></div>
@endforeach
