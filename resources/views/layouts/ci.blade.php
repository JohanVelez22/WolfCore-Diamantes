{{-- Página completa con el marco de CodeIgniter, en el mismo orden en que la armaban los controladores:
     V_Header + V_Menu + contenido + V_Footer + V_Modal_Negocio + scripts de la pantalla.
     Variables del controlador (como en CodeIgniter): $tittle, $linkActivo, $conDatatables, $sinMasScripts...
     - @section('contenido'): la(s) vista(s) de la pantalla (antes del pie).
     - @section('scripts'): los V_Script_* que CodeIgniter cargaba después del modal (cierran </body></html>
       cuando $sinMasScripts es false). --}}
@include('ci.cabecera')
@include('ci.menu')
@yield('contenido')
@include('ci.pie')
@include('ci.modal_negocio')
@yield('scripts')
