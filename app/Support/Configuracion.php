<?php

namespace App\Support;

use App\Support\CodeIgniter\ConsultaCi;
use stdClass;

/**
 * Ajustes del Centro de Configuración (tabla dipei.configuracion): copia de la librería Configuracion de
 * CodeIgniter. Se lee una vez por petición; si la tabla no existe (base sin la migración) se usan los
 * valores por defecto.
 */
class Configuracion
{
    /** @var array<string, stdClass>|null */
    private ?array $filas = null;

    /** @return array<string, stdClass> */
    public function todos(): array
    {
        if ($this->filas !== null) {
            return $this->filas;
        }
        $this->filas = [];
        $existe = ConsultaCi::fila("SELECT to_regclass('dipei.configuracion') IS NOT NULL AS hay");
        if (! $existe || $existe->hay !== 't') {
            return $this->filas;
        }
        $filas = ConsultaCi::filas("SELECT c.configuracion_id, c.clave, c.grupo, c.orden, c.nombre, c.descripcion, c.tipo, c.valor, c.valor_defecto,
				c.minimo, c.maximo, c.opciones, c.variables, c.unidad, to_char(c.actualizado, 'YYYY-MM-DD HH24:MI') AS actualizado,
				u.usuario_usuario AS usuario
			FROM dipei.configuracion c LEFT JOIN dipei.usuario u ON u.usuario_id = c.fk_usuario
			ORDER BY c.grupo, c.orden, c.clave");
        foreach ($filas as $f) {
            $f->opciones = $f->opciones !== null ? (array) json_decode($f->opciones, true) : [];
            $f->variables = $f->variables !== null ? (array) json_decode($f->variables, true) : [];
            $this->filas[$f->clave] = $f;
        }

        return $this->filas;
    }

    public function olvidar(): void
    {
        $this->filas = null;
    }

    public function fila(string $clave): ?stdClass
    {
        return $this->todos()[$clave] ?? null;
    }

    public function valor(string $clave, mixed $defecto = null): mixed
    {
        $f = $this->fila($clave);
        if (! $f) {
            return $defecto;
        }
        [$ok, $valor] = self::validar($f, $f->valor);

        return $ok ? $valor : $defecto;
    }

    public function entero(string $clave, int $defecto): int
    {
        return (int) $this->valor($clave, (string) $defecto);
    }

    public function booleano(string $clave, bool $defecto): bool
    {
        return $this->valor($clave, $defecto ? '1' : '0') === '1';
    }

    /**
     * Configuracion::validar() de CodeIgniter, sin cambios de comportamiento.
     *
     * @return array{0: bool, 1: string}
     */
    public static function validar(stdClass $f, mixed $valor): array
    {
        $valor = is_scalar($valor) ? (string) $valor : '';
        $min = $f->minimo !== null ? (int) $f->minimo : null;
        $max = $f->maximo !== null ? (int) $f->maximo : null;
        switch ($f->tipo) {
            case 'entero':
                $v = trim(str_replace(' ', '', $valor));
                if (! preg_match('/^-?\d{1,9}$/', $v)) {
                    return [false, $f->nombre.': escriba un número entero.'];
                }
                $n = (int) $v;
                if (($min !== null && $n < $min) || ($max !== null && $n > $max)) {
                    return [false, $f->nombre.': debe estar entre '.$min.' y '.$max.($f->unidad ? ' '.$f->unidad : '').'.'];
                }

                return [true, (string) $n];
            case 'booleano':
                $v = strtolower(trim($valor));
                if (in_array($v, ['1', 'true', 'si', 'sí', 'on'], true)) {
                    return [true, '1'];
                }
                if (in_array($v, ['0', 'false', 'no', 'off', ''], true)) {
                    return [true, '0'];
                }

                return [false, $f->nombre.': valor sí/no no válido.'];
            case 'opcion':
                $opciones = is_array($f->opciones) ? $f->opciones : [];
                if (! array_key_exists($valor, $opciones)) {
                    return [false, $f->nombre.': elija una de las opciones de la lista.'];
                }

                return [true, $valor];
            case 'lista_enteros':
                $v = trim((string) preg_replace('/[\s;]+/', ',', $valor), ',');
                if ($v === '') {
                    return [true, ''];
                }
                if (! preg_match('/^\d{1,4}(,\d{1,4})*$/', $v)) {
                    return [false, $f->nombre.': escriba números enteros separados por coma (por ejemplo 7,3,0).'];
                }
                $lista = array_unique(array_map('intval', explode(',', $v)));
                if (count($lista) > 10) {
                    return [false, $f->nombre.': máximo 10 valores.'];
                }
                foreach ($lista as $n) {
                    if (($min !== null && $n < $min) || ($max !== null && $n > $max)) {
                        return [false, $f->nombre.': cada valor debe estar entre '.$min.' y '.$max.($f->unidad ? ' '.$f->unidad : '').'.'];
                    }
                }
                rsort($lista);

                return [true, implode(',', $lista)];
            case 'plantilla':
            case 'texto':
                $v = str_replace(["\r\n", "\r"], "\n", $valor);
                $v = preg_replace('/[\x00-\x09\x0B-\x1F\x7F]/u', '', $v);
                if ($v === null) {
                    return [false, $f->nombre.': el texto tiene caracteres no válidos.'];
                }
                $largo = mb_strlen(trim($v));
                if (($min !== null && $largo < $min) || ($max !== null && mb_strlen($v) > $max)) {
                    return [false, $f->nombre.': debe tener entre '.(int) $min.' y '.(int) $max.' caracteres.'];
                }
                if ($f->tipo === 'plantilla') {
                    preg_match_all('/\{([^{}]*)\}/', $v, $m);
                    $desconocidas = array_diff(array_unique($m[1]), array_keys(is_array($f->variables) ? $f->variables : []));
                    if ($desconocidas) {
                        return [false, $f->nombre.': variable desconocida {'.implode('}, {', $desconocidas).'}. Use solo las de la lista.'];
                    }
                }

                return [true, $v];
        }

        return [false, $f->nombre.': tipo de ajuste desconocido.'];
    }
}
