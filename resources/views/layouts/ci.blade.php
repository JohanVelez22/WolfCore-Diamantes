{{-- Página completa con el marco de CodeIgniter, en el mismo orden en que la armaban los controladores:
     V_Header + V_Menu + contenido + V_Footer + V_Modal_Negocio + scripts de la pantalla.
     Variables del controlador (como en CodeIgniter): $tittle, $linkActivo, $conDatatables, $sinMasScripts...
     - @section('contenido'): la(s) vista(s) de la pantalla (antes del pie).
     - @section('scripts'): los V_Script_* que CodeIgniter cargaba después del modal (cierran </body></html>
       cuando $sinMasScripts es false).
     - $sinModalNegocio = true: pantallas cuyo controlador no cargaba V_Modal_Negocio (p. ej. Ficha del Cliente). --}}
@include('ci.cabecera')
@include('ci.menu')
@yield('contenido')
@include('ci.pie')
@if (empty($sinModalNegocio))
@include('ci.modal_negocio')
@endif
@yield('scripts')
