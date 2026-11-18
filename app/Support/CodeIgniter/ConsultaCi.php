<?php

namespace App\Support\CodeIgniter;

use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Consultas con los mismos tipos que devolvía el driver "postgre" de CodeIgniter 3 (pg_fetch_object):
 * todo valor llega como texto, los booleanos como 't' / 'f' y NULL como null.
 *
 * Importa porque las vistas y la sesión compartida comparan así (admin == 't', menu_link == 'f'...).
 * PDO de Laravel devuelve booleanos e enteros nativos; aquí se convierten.
 */
class ConsultaCi
{
    /**
     * @param  array<int, mixed>  $parametros
     * @return array<int, stdClass>
     */
    public static function filas(string $sql, array $parametros = []): array
    {
        return array_map([self::class, 'comoCi'], DB::select($sql, $parametros));
    }

    /**
     * Primera fila o null.
     *
     * @param  array<int, mixed>  $parametros
     */
    public static function fila(string $sql, array $parametros = []): ?stdClass
    {
        $filas = self::filas($sql, $parametros);

        return $filas[0] ?? null;
    }

    public static function comoCi(object $fila): stdClass
    {
        $salida = new stdClass;
        foreach ((array) $fila as $columna => $valor) {
            $salida->{$columna} = self::valor($valor);
        }

        return $salida;
    }

    public static function valor(mixed $valor): ?string
    {
        return match (true) {
            $valor === null => null,
            $valor === true => 't',
            $valor === false => 'f',
            default => (string) $valor,
        };
    }
}
