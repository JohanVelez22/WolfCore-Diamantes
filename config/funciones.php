<?php

/*
|--------------------------------------------------------------------------
| Funciones y permisos que difieren entre instancias
|--------------------------------------------------------------------------
| Valor por defecto = comportamiento actual de cada empresa (docs/PLAN_MIGRACION.md §9): la migración no le
| cambia reglas a nadie. Los permisos son posiciones (1..n) de la cadena de control del perfil
| (dipei.perfil.perfil_control); se nombran aquí porque algunos ids chocan entre instancias
| (130/131: Otras Compraventas y Pendientes en Mekano).
*/

$instancias = [
    'diamantes' => [
        'funciones' => [
            // Franja "negocio cerrado: solo consulta" (columna dipei.negocio.negocio_solo_consulta)
            'negocio_solo_consulta' => true,
            // Fallback del negocio por defecto del usuario sin negocio (M_Login::getUsuario: '%DIAMANTE%')
            'negocio_defecto_like' => '%DIAMANTE%',
            // Lista de negocios del administrador guardada en la sesión ya escapada (M_Login::getNegocios de D)
            'negocios_sesion_escapados' => true,
            // Migas de pan en la barra superior (Dollar, diseño v9; Diamantes las quitó en v10)
            'migas' => false,
        ],
        'permisos' => [
            'acumulado_usuario' => 85,
            'editar_password' => 71,
            'eventos' => 84,
            'otras_compraventas' => 130,
            'pendientes_mekano' => 131,
        ],
    ],
    'dollar' => [
        'funciones' => [
            'negocio_solo_consulta' => false,
            'negocio_defecto_like' => '%DIAMANTE%',
            'negocios_sesion_escapados' => false,
            'migas' => true,
        ],
        'permisos' => [
            'acumulado_usuario' => 85,
            'editar_password' => 71,
            'eventos' => 84,
            'otras_compraventas' => null,
            'pendientes_mekano' => 130,
        ],
    ],
];

return $instancias[env('WOLFCORE_INSTANCIA', 'diamantes')] ?? $instancias['diamantes'];
