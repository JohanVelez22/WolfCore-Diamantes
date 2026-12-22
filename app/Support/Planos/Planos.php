<?php

namespace App\Support\Planos;

/**
 * Carga las funciones de los archivos planos (funciones_planos.php, port literal del helper de CodeIgniter).
 */
class Planos
{
    public static function cargar(): void
    {
        require_once __DIR__.'/funciones_planos.php';
    }
}
