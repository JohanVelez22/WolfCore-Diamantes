<?php

// Ola 1 · Búsqueda global (misc/C_BusquedaGlobal). Ficha: docs/modulos/1-busqueda-global.md

use App\Http\Controllers\Busqueda\BusquedaGlobalController;
use Illuminate\Support\Facades\Route;

// CodeIgniter: $route['buscar_global']['get'] (otro método no encuentra la ruta: 404)
Route::middleware('ci.sesion')->get('buscar_global', [BusquedaGlobalController::class, 'buscar']);
