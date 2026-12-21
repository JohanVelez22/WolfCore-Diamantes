<?php

namespace App\Support;

use App\Support\CodeIgniter\SesionCi;

/**
 * libraries/Limite_intentos de CodeIgniter: contador de fallos en la sesión compartida
 * (limite_intentos[clave] = ['n' => fallos, 'ultimo' => hora]); con 5 fallos bloquea 15 minutos.
 */
class LimiteIntentos
{
    public const MAX_FALLOS = 5;

    public const MINUTOS = 15;

    public function __construct(private SesionCi $sesion) {}

    /** ¿Está bloqueado el contador? Si el bloqueo ya venció, lo reinicia. */
    public function bloqueado(string $clave): bool
    {
        $registro = $this->leer($clave);
        if ($registro['n'] < self::MAX_FALLOS) {
            return false;
        }
        if (time() - $registro['ultimo'] >= self::MINUTOS * 60) {
            $this->exito($clave);

            return false;
        }

        return true;
    }

    /** Registra un fallo (y lo deja en el log al llegar al límite). */
    public function fallo(string $clave): void
    {
        $registro = $this->leer($clave);
        $registro['n']++;
        $registro['ultimo'] = time();
        $todos = (array) $this->sesion->get('limite_intentos', []);
        $todos[$clave] = $registro;
        $this->sesion->put('limite_intentos', $todos);
        if ($registro['n'] === self::MAX_FALLOS) {
            logger()->error('Límite de intentos "'.$clave.'" alcanzado por el usuario '.(int) $this->sesion->get('usuarioId', 0).'.');
        }
    }

    /** Reinicia el contador (comprobación correcta). */
    public function exito(string $clave): void
    {
        $todos = $this->sesion->get('limite_intentos');
        if (is_array($todos)) {
            unset($todos[$clave]);
            $this->sesion->put('limite_intentos', $todos);
        }
    }

    /** @return array{n: int, ultimo: int} */
    private function leer(string $clave): array
    {
        $todos = (array) $this->sesion->get('limite_intentos', []);
        $registro = isset($todos[$clave]) ? (array) $todos[$clave] : [];

        return ['n' => (int) ($registro['n'] ?? 0), 'ultimo' => (int) ($registro['ultimo'] ?? 0)];
    }
}
