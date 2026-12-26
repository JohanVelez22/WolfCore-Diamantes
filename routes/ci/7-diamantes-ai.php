<?php

// WCD-AI-001 · Diamantes AI en modo de solo consulta (no existe en CodeIgniter). Ficha: docs/modulos/7-diamantes-ai.md

use App\Http\Controllers\Asistente\DiamantesAiController;
use Illuminate\Support\Facades\Route;

Route::middleware('ci.sesion')->get('diamantes_ai/consulta', [DiamantesAiController::class, 'consulta']);
// WCD-AI-004: la respuesta en Excel, PDF o TXT
Route::middleware('ci.sesion')->get('diamantes_ai/archivo', [DiamantesAiController::class, 'archivo']);
