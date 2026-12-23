<?php

namespace App\Support\Avisos;

use Illuminate\Support\Facades\Log;

/**
 * No envía nada: deja cada mensaje en la bandeja de salida simulada (storage/app/avisos/bandeja_salida.jsonl)
 * y en storage/logs/avisos-*.log, con el número enmascarado. Sirve para probar los avisos sin envíos reales.
 */
class CanalSimulado implements Canal
{
    public function __construct(private ?string $archivo = null)
    {
        $this->archivo ??= storage_path('app/avisos/bandeja_salida.jsonl');
    }

    public function enviar(array $destinatario, string $texto): array
    {
        $registro = ['fecha' => date('Y-m-d H:i:s'), 'canal' => $destinatario['canal'], 'nombre' => $destinatario['nombre'],
            'destino' => self::enmascarar($destinatario['destino']), 'texto' => $texto, 'simulado' => true];
        if (! is_dir(dirname($this->archivo))) {
            mkdir(dirname($this->archivo), 0775, true);
        }
        file_put_contents($this->archivo, json_encode($registro, JSON_UNESCAPED_UNICODE)."\n", FILE_APPEND | LOCK_EX);
        Log::channel('avisos')->info('aviso simulado', $registro);

        return ['ok' => true, 'detalle' => 'simulado'];
    }

    /** Deja ver solo los últimos 3 caracteres del número o del chat. */
    public static function enmascarar(string $destino): string
    {
        return strlen($destino) <= 3 ? '***' : str_repeat('•', strlen($destino) - 3).substr($destino, -3);
    }

    /**
     * Últimos mensajes de la bandeja simulada, del más nuevo al más viejo.
     *
     * @return list<array<string, mixed>>
     */
    public function ultimos(int $cantidad = 30): array
    {
        if (! is_file($this->archivo)) {
            return [];
        }
        $lineas = array_slice(file($this->archivo, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [], -$cantidad);

        return array_reverse(array_values(array_filter(array_map(fn (string $l): mixed => json_decode($l, true), $lineas), 'is_array')));
    }
}
