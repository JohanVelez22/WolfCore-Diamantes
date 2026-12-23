{{-- WCD-FIN-008 y 009: aviso de plata entre sucursales por prórrogas. $cuentasSedes = CuentasSedesService::resumen(). Sin nada pendiente no pinta nada. --}}
@foreach ($cuentasSedes['entregar'] as $r)
<div class="alert alert-warning" role="status"><i class="fa fa-people-arrows" aria-hidden="true"></i> <strong>Tiene ${{ pesos((float) $r->total) }} que NO son de esta sucursal: son de {{ $r->sede }}.</strong> {{ (int) $r->cantidad }} prórroga(s) cobradas aquí, por entregar. <a class="btn btn-secondary btn-sm" href="{{ base_url('cuentas_sedes?ver=entregar') }}">Registrar entrega</a></div>
@endforeach
@foreach ($cuentasSedes['llega'] as $r)
<div class="alert alert-info" role="status"><i class="fa fa-truck" aria-hidden="true"></i> <strong>Vienen en camino ${{ pesos((float) $r->total) }} de {{ $r->sede }}.</strong> Cuando llegue el mensajero, cuente el dinero y confirme. <a class="btn btn-secondary btn-sm" href="{{ base_url('cuentas_sedes?ver=recibir') }}">Confirmar recepción</a></div>
@endforeach
@foreach ($cuentasSedes['cobrar'] as $r)
<div class="alert alert-info" role="status"><i class="fa fa-hand-holding-dollar" aria-hidden="true"></i> <strong>{{ $r->sede }} le tiene ${{ pesos((float) $r->total) }} de {{ (int) $r->cantidad }} prórroga(s) de esta sucursal.</strong> El cliente ya pagó. <a class="btn btn-secondary btn-sm" href="{{ base_url('cuentas_sedes?ver=recibir') }}">Ver detalle</a></div>
@endforeach
@foreach ($cuentasSedes['faltante'] as $r)
<div class="alert alert-danger" role="status"><i class="fa fa-triangle-exclamation" aria-hidden="true"></i> <strong>Faltan ${{ pesos((float) $r->total) }} en un traslado con {{ $r->sede }}.</strong> <a class="btn btn-secondary btn-sm" href="{{ base_url('cuentas_sedes?ver=diferencias') }}">Ver diferencia</a></div>
@endforeach
