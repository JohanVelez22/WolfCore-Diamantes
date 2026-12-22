<?php

namespace App\Support;

use Illuminate\Console\Events\CommandStarting;
use RuntimeException;

/**
 * Bloquea los comandos de Artisan que borran o reescriben la base cuando la conexión no apunta a una base
 * desechable (WCD-SEC-002, fase 1 del plan maestro).
 *
 * Por qué existe: Laravel trabaja directamente sobre el esquema `dipei`, que contiene datos reales de clientes,
 * contratos y caja (ADR-002). Un `migrate:fresh`, `db:wipe` o `db:seed` lanzado por error contra
 * `wolfcore_diamantes` o `wolfcore_dollar` borraría información histórica que no se puede reconstruir.
 * `DB::prohibitDestructiveCommands()` de Laravel solo protege en producción; aquí se protege en todos los
 * entornos, porque las copias locales también son datos reales.
 *
 * Regla: un comando de la lista solo corre si la base de la conexión por defecto es SQLite en memoria o su
 * nombre cumple el patrón de bases desechables (por defecto termina en `_prueba`, `_test` o `_sintetica`;
 * se cambia con WOLFCORE_PATRON_BASE_DESECHABLE). No hay forma de saltarse la regla desde la línea de
 * comandos: para trabajar sobre otra base hay que cambiar el patrón en el .env, a propósito.
 */
class ProteccionBase
{
    /** Comandos que borran tablas, datos o reescriben el esquema. */
    public const COMANDOS_DESTRUCTIVOS = [
        'db:wipe',
        'db:seed',
        'migrate',
        'migrate:fresh',
        'migrate:install',
        'migrate:refresh',
        'migrate:reset',
        'migrate:rollback',
        'schema:dump',
    ];

    public const PATRON_POR_DEFECTO = '/_(prueba|test|sintetica)$/';

    /**
     * Escucha de CommandStarting: lanza la excepción antes de que el comando se conecte a la base.
     *
     * @throws RuntimeException si el comando es destructivo y la base no es desechable.
     */
    public function __invoke(CommandStarting $evento): void
    {
        $this->verificar((string) $evento->command, config('database.default'), config('database.connections'));
    }

    /**
     * @param  array<string, array<string, mixed>>  $conexiones
     *
     * @throws RuntimeException
     */
    public function verificar(string $comando, ?string $conexion, array $conexiones): void
    {
        if (! in_array($comando, self::COMANDOS_DESTRUCTIVOS, true)) {
            return;
        }
        $config = $conexiones[$conexion] ?? [];
        $base = (string) ($config['database'] ?? '');
        if ($this->esDesechable((string) ($config['driver'] ?? ''), $base)) {
            return;
        }

        throw new RuntimeException(sprintf(
            'WolfCore: "%s" está bloqueado sobre la base "%s" (conexión %s). Solo se permite en bases desechables '
            .'que cumplan %s. Ver docs/enterprise/DATABASE-AUDIT.md.',
            $comando, $base, $conexion ?? '(ninguna)', $this->patron(),
        ));
    }

    public function esDesechable(string $driver, string $base): bool
    {
        if ($driver === 'sqlite' && $base === ':memory:') {
            return true;
        }

        return $base !== '' && preg_match($this->patron(), $base) === 1;
    }

    private function patron(): string
    {
        $patron = (string) config('wolfcore.patron_base_desechable', self::PATRON_POR_DEFECTO);

        // Un patrón vacío o inválido no puede abrir la puerta: se vuelve al de por defecto.
        return ($patron !== '' && @preg_match($patron, '') !== false) ? $patron : self::PATRON_POR_DEFECTO;
    }
}
