<?php

namespace App\Http\Controllers\Remates;

use App\Support\ErrorOperacion;
use App\Support\Respuestas;
use DateTimeImmutable;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/** Lo que comparten las pantallas de Remates: sede, usuario y fecha de la sesión, y la lectura de lo que envía la persona. */
trait DatosDeRemates
{
    private function negocio(): int
    {
        return (int) $this->sesion->get('negocioId');
    }

    private function usuario(): int
    {
        return (int) $this->sesion->get('usuarioId');
    }

    /** Fecha de caja de la sesión, la misma con que quedan los retiros. */
    private function hoy(): string
    {
        return date('Y-m-d', strtotime((string) $this->sesion->get('fechaUsuario')) ?: time());
    }

    private function entero(mixed $valor): int
    {
        return is_scalar($valor) && ctype_digit((string) $valor) && strlen((string) $valor) < 10 ? (int) $valor : 0;
    }

    /** @return list<int> sin repetidos ni valores raros */
    private function enteros(Request $request, string $campo): array
    {
        return array_values(array_unique(array_filter(array_map($this->entero(...), (array) ($request->request->all()[$campo] ?? [])))));
    }

    private function texto(Request $request, string $campo, int $largo = 200): string
    {
        $valor = $request->request->all()[$campo] ?? null;

        return is_scalar($valor) ? mb_substr(trim((string) $valor), 0, $largo) : '';
    }

    private function fechaValida(string $fecha): bool
    {
        $leida = DateTimeImmutable::createFromFormat('!Y-m-d', $fecha);

        return $leida !== false && $leida->format('Y-m-d') === $fecha;
    }

    /** Motivo que dio la base para rechazar la operación, o null si fue otra falla (queda en la bitácora). */
    private function rechazo(Throwable $error): ?string
    {
        if (preg_match('/REMATE: ([^\r\n]+)/', $error->getMessage(), $m)) {
            return rtrim(mb_strtoupper(mb_substr($m[1], 0, 1)).mb_substr($m[1], 1), '.').'.';
        }
        $mensaje = ErrorOperacion::mensaje($error, '');
        if ($mensaje !== '') {
            return $mensaje;
        }
        report($error);

        return null;
    }

    private function sinActualizar(): Response
    {
        $this->sesion->flash('error', 'Falta actualizar la base: aplique database/sql/2026-12_centro_remates.sql.');

        return Respuestas::redirigir('dashboard');
    }
}
