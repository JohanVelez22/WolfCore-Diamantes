<?php

namespace App\Http\Controllers\Acceso;

use App\Http\Controllers\Controller;
use App\Support\Configuracion;
use Symfony\Component\HttpFoundation\Response;

/**
 * Aviso de actividad para el cierre por inactividad (misc/C_Sesion de Proyectodiamantes 3.9.0; ruta sesion_actividad).
 * La llama assets/js/inactividad.js como máximo una vez por minuto. El middleware ci.sesion renueva la marca
 * ultimaActividad (o responde como Verificar::logueado() si ya venció). No toca la base de datos.
 */
class ActividadController extends Controller
{
    /** POST sesion_actividad: {ok, minutos} (minutos del ajuste sesion_inactividad_min; 0 = desactivado). */
    public function actividad(Configuracion $configuracion): Response
    {
        return response((string) json_encode(['ok' => true, 'minutos' => $configuracion->entero('sesion_inactividad_min', 0)]), 200,
            ['Content-Type' => 'application/json; charset=UTF-8']);
    }
}
