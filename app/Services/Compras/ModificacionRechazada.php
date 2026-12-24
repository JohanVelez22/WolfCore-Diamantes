<?php

namespace App\Services\Compras;

use RuntimeException;

/** Modificación de una compra que dejaría artículos por fuera o un valor que no cuadra (WCD-FIX-015). Su mensaje se muestra tal cual. */
class ModificacionRechazada extends RuntimeException {}
