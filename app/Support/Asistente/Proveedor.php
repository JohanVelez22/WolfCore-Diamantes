<?php

namespace App\Support\Asistente;

/**
 * Quien redacta la respuesta de Diamantes AI a partir de los datos que el sistema ya filtró por permisos.
 * Hoy solo existe SimuladorLocal (sin red). Un proveedor externo de IA necesita autorización del dueño:
 * recibiría solo estos datos ya filtrados y nunca podría ejecutar operaciones (docs/modulos/7-diamantes-ai.md).
 */
interface Proveedor
{
    /**
     * @param  array{intencion: string, datos: array<string, mixed>}  $consulta
     * @return array{texto: string, puntos: list<array{texto: string, url?: string}>}
     */
    public function responder(string $pregunta, array $consulta): array;

    /** Nombre visible del proveedor (se muestra en el panel y queda en el registro). */
    public function nombre(): string;
}
