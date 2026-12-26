<?php

namespace App\Support\Asistente;

/**
 * Qué pide la pregunta. Se decide con palabras clave (sin IA externa) y en este orden: primero se
 * rechazan las operaciones, porque Diamantes AI solo consulta.
 */
enum Intencion: string
{
    case Operacion = 'operacion';
    case Comparar = 'comparar';
    case Informe = 'informe';
    case Operaciones = 'operaciones';
    case Caja = 'caja';
    case Cartera = 'cartera';
    case Almacen = 'almacen';
    case Ayuda = 'ayuda';
    case SinFuente = 'sin_fuente';
    case Buscar = 'buscar';

    /** Palabras (ya sin tildes y en minúscula) que marcan cada intención, en orden de prioridad. */
    private const PALABRAS = [
        'operacion' => ['anula', 'anular', 'borra', 'borrar', 'elimina', 'eliminar', 'modifica', 'modificar', 'cambia el saldo',
            'cambiar el saldo', 'ajusta', 'ajustar', 'transfiere', 'transferir', 'paga', 'pagar', 'registra', 'registrar',
            'crea un', 'crear un', 'haz una', 'hacer una', 'renueva el', 'renovar el', 'vende', 'envia', 'enviar', 'factura a'],
        'ayuda' => ['como hago', 'como se', 'como puedo', 'como cierro', 'como renuevo', 'como hago', 'pasos', 'manual', 'ayuda', 'explica', 'que hago'],
        // WCD-AI-004: no hay una fuente validada para esto; se dice en vez de responder otra cosa parecida
        'sin_fuente' => ['utilidad', 'ganancia', 'rentabilidad', 'proyeccion', 'proyectar', 'pronostico', 'prediccion'],
        'comparar' => ['compara', 'mes anterior', 'mes pasado', 'frente al mes', 'crecimiento', 'crecio'],
        'informe' => ['informe', 'resumen', 'reporte', 'como va el negocio', 'como vamos'],
        'caja' => ['caja', 'saldo', 'ingreso', 'egreso', 'efectivo', 'cuanto entro', 'cuanto salio'],
        'cartera' => ['vencen', 'vencid', 'vigente', 'cartera', 'capital', 'remate', 'por vencer'],
        'operaciones' => ['contratos nuevos', 'cuantos contratos', 'contratos se hicieron', 'contratos hicimos', 'renovaciones', 'retroventas', 'ventas', 'operaciones del mes'],
        'almacen' => ['almacen', 'separado', 'para venta', 'articulos', 'inventario'],
    ];

    public static function de(string $pregunta): self
    {
        $texto = ' '.self::normalizar($pregunta).' ';
        foreach (self::PALABRAS as $intencion => $palabras) {
            foreach ($palabras as $palabra) {
                // Las operaciones, por palabra completa: "¿cuántos contratos se registraron?" es una pregunta, no una orden
                if ($intencion === 'operacion' ? preg_match('/\b'.preg_quote($palabra, '/').'\b/', $texto) === 1 : str_contains($texto, $palabra)) {
                    return self::from($intencion);
                }
            }
        }

        return self::Buscar;
    }

    /** Minúsculas, sin tildes y con espacios simples. */
    public static function normalizar(string $texto): string
    {
        $texto = mb_strtolower(trim($texto));
        $texto = strtr($texto, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n', '¿' => '', '?' => '', '¡' => '', '!' => '']);

        return (string) preg_replace('/\s+/u', ' ', $texto);
    }
}
