<?php

namespace App\Support\Avisos;

/**
 * Canal por el que sale un aviso (WhatsApp o Telegram). Hoy solo existe CanalSimulado: un canal real necesita
 * autorización del dueño, la cuenta oficial (WhatsApp Business de Meta o bot de Telegram) y sus credenciales.
 */
interface Canal
{
    /**
     * @param  array{nombre: string, canal: string, destino: string}  $destinatario
     * @return array{ok: bool, detalle: string}
     */
    public function enviar(array $destinatario, string $texto): array;
}
