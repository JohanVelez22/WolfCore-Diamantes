{{-- Página pública de la consulta por QR, en el orden de C_info_contrato: V_Header (sin menú ni modal de negocio),
     el formulario de la cédula, los datos del contrato si hubo consulta y V_Footer. Con $soloCabecera (etiqueta de
     un tipo de compra sin pantalla) solo sale V_Header, como en CodeIgniter. --}}
@include('ci.cabecera')
@if (empty($soloCabecera))
@include('consulta_qr.cedula')
@isset($datos)
@include('consulta_qr.datos_contrato', $datos)
@endisset
@include('ci.pie')
@endif
