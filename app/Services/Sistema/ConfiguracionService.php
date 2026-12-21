<?php

namespace App\Services\Sistema;

use App\Support\CodeIgniter\ConsultaCi;
use App\Support\Configuracion;
use Illuminate\Support\Facades\DB;
use stdClass;
use Throwable;

/**
 * Escrituras del Centro de Configuración: guardar, guardarParametroVencido, activarParametroVencido y solape de
 * sistema/M_Configuracion (Proyectodiamantes 3.9.0), con el mismo SQL. Tablas dipei.configuracion,
 * configuracion_historial y parametros_vencidos (las reglas que deciden qué contratos entran al Proceso de
 * Remate). El panel de estado y la pantalla siguen en CodeIgniter (dependen de Respaldos, Estado del Sistema,
 * facturación y Plan de Cuentas).
 */
class ConfiguracionService
{
    /** Tipos de contrato que usan parámetros de vencidos (pantallas de Proceso de Remate). */
    public const TIPOS_VENCIDOS = [1 => 'Normal', 3 => 'Mayores', 4 => 'Vehículos'];

    public function __construct(private Configuracion $configuracion) {}

    /**
     * Guarda los ajustes (clave => valor) en una transacción. Valida todo antes de escribir: si un valor no es
     * válido no se guarda ninguno. Solo escribe los que cambian y deja el antes/después en el historial.
     *
     * @param  array<mixed, mixed>  $valores
     * @return array{ok: bool, mensaje: string, cambios: list<array<string, mixed>>, errores: array<mixed, string>}
     */
    public function guardar(array $valores, mixed $usuario, string $ip, string $motivo): array
    {
        $filas = $this->configuracion->todos();
        $errores = [];
        $nuevos = [];
        foreach ($valores as $clave => $valor) {
            if (! isset($filas[$clave])) {
                $errores[$clave] = 'Ajuste desconocido: '.$clave.'.';

                continue;
            }
            [$ok, $v] = Configuracion::validar($filas[$clave], $valor);
            if (! $ok) {
                $errores[$clave] = $v;

                continue;
            }
            $nuevos[$clave] = $v;
        }
        if ($errores) {
            return ['ok' => false, 'mensaje' => implode(' ', $errores), 'cambios' => [], 'errores' => $errores];
        }
        $cambios = [];
        $usuarioId = (int) $usuario ?: null;
        DB::beginTransaction();
        try {
            foreach ($nuevos as $clave => $v) {
                // Bloquea la fila: dos administradores guardando a la vez no pierden el antes/después.
                $actual = ConsultaCi::fila('SELECT configuracion_id, valor, nombre FROM dipei.configuracion WHERE clave = ? FOR UPDATE', [$clave]);
                if (! $actual || $actual->valor === $v) {
                    continue;
                }
                DB::update('UPDATE dipei.configuracion SET valor = ?, actualizado = now(), fk_usuario = ? WHERE configuracion_id = ?',
                    [$v, $usuarioId, (int) $actual->configuracion_id]);
                DB::insert('INSERT INTO dipei.configuracion_historial (fk_configuracion, clave, valor_antes, valor_despues, motivo, fk_usuario, ip)
                    VALUES (?, ?, ?, ?, ?, ?, ?)', [(int) $actual->configuracion_id, $clave, $actual->valor, $v,
                    $motivo !== '' ? mb_substr($motivo, 0, 200) : null, $usuarioId, mb_substr($ip, 0, 45)]);
                $cambios[] = ['clave' => $clave, 'nombre' => $actual->nombre, 'antes' => $actual->valor, 'despues' => $v];
            }
            DB::commit();
        } catch (Throwable $e) {
            DB::rollBack();
            report($e);
            $this->configuracion->olvidar();

            return ['ok' => false, 'mensaje' => 'No se pudieron guardar los ajustes; no se cambió nada.', 'cambios' => [], 'errores' => []];
        }
        $this->configuracion->olvidar();

        return ['ok' => true, 'mensaje' => $cambios ? (count($cambios) === 1 ? 'Ajuste guardado.' : count($cambios).' ajustes guardados.') : 'No había cambios que guardar.',
            'cambios' => $cambios, 'errores' => []];
    }

    /**
     * Crea ($id 0) o cambia una regla de vencidos. Valida: tipo 1, 3 o 4; meses pagados de 0 a 999 con hasta >=
     * desde; meses vencidos de 1 a 120; y que el rango no se cruce con otra regla ACTIVA del mismo tipo.
     *
     * @return array<string, mixed> ok, mensaje y, si se guardó, id
     */
    public function guardarParametroVencido(mixed $id, mixed $tipo, mixed $desde, mixed $hasta, mixed $meses, mixed $negocio): array
    {
        foreach ([$desde, $hasta, $meses] as $v) {
            if (! preg_match('/^\d{1,3}$/', trim(is_scalar($v) || $v === null ? (string) $v : 'x'))) {
                return ['ok' => false, 'mensaje' => 'Escriba números enteros en meses pagados (desde y hasta) y meses vencidos.'];
            }
        }
        [$tipo, $desde, $hasta, $meses, $id] = [(int) $tipo, (int) $desde, (int) $hasta, (int) $meses, (int) $id];
        if (! isset(self::TIPOS_VENCIDOS[$tipo])) {
            return ['ok' => false, 'mensaje' => 'Elija el tipo de contrato (Normal, Mayores o Vehículos).'];
        }
        if ($hasta < $desde) {
            return ['ok' => false, 'mensaje' => 'Meses pagados: «hasta» no puede ser menor que «desde».'];
        }
        if ($meses < 1 || $meses > 120) {
            return ['ok' => false, 'mensaje' => 'Meses vencidos: de 1 a 120.'];
        }
        DB::beginTransaction();
        try {
            DB::select('SELECT parametro_id FROM dipei.parametros_vencidos WHERE tipo_compra = ? FOR UPDATE', [$tipo]);
            $rechazo = null;
            if ($id > 0 && ! ConsultaCi::fila('SELECT 1 AS x FROM dipei.parametros_vencidos WHERE parametro_id = ?', [$id])) {
                $rechazo = 'La regla ya no existe.';
            } elseif ($choque = $this->solape($tipo, $desde, $hasta, $id)) {
                $rechazo = 'Se cruza con la regla activa de '.self::TIPOS_VENCIDOS[$tipo].' de '.$choque->parametro_desde.' a '
                    .($choque->parametro_hasta === null ? 'sin límite' : $choque->parametro_hasta).' meses pagados: un contrato quedaría en las dos. Ajuste los rangos.';
            }
            if ($rechazo !== null) {
                DB::commit();

                return ['ok' => false, 'mensaje' => $rechazo];
            }
            if ($id > 0) {
                DB::update('UPDATE dipei.parametros_vencidos SET tipo_compra = ?, parametro_desde = ?, parametro_hasta = ?, parametro_meses = ? WHERE parametro_id = ?',
                    [$tipo, $desde, $hasta, $meses, $id]);
            } else {
                $id = (int) DB::selectOne('INSERT INTO dipei.parametros_vencidos (fk_negocio, tipo_compra, parametro_desde, parametro_hasta, parametro_meses, adicional, parametro_activo)
                    VALUES (?, ?, ?, ?, ?, 0, true) RETURNING parametro_id', [(int) $negocio, $tipo, $desde, $hasta, $meses])->parametro_id;
            }
            DB::commit();
        } catch (Throwable $e) {
            DB::rollBack();
            report($e);

            return ['ok' => false, 'mensaje' => 'No se pudo guardar la regla.'];
        }

        return ['ok' => true, 'id' => $id, 'mensaje' => 'Regla de '.self::TIPOS_VENCIDOS[$tipo].' guardada: de '.$desde.' a '.$hasta
            .' meses pagados, al remate desde '.$meses.($meses === 1 ? ' mes vencido.' : ' meses vencidos.')];
    }

    /**
     * Activa o desactiva una regla (al activarla revisa que tenga «hasta» y que no se cruce).
     *
     * @return array{ok: bool, mensaje: string}
     */
    public function activarParametroVencido(int $id, bool $activo): array
    {
        DB::beginTransaction();
        try {
            $f = ConsultaCi::fila('SELECT parametro_id, tipo_compra, parametro_desde, parametro_hasta FROM dipei.parametros_vencidos WHERE parametro_id = ? FOR UPDATE', [$id]);
            $error = null;
            if (! $f) {
                $error = 'La regla no existe.';
            } elseif ($activo && $f->parametro_hasta === null) {
                $error = 'La regla no tiene «hasta»: edítela antes de activarla.';
            } elseif ($activo && ($choque = $this->solape($f->tipo_compra, $f->parametro_desde, $f->parametro_hasta, $f->parametro_id))) {
                $error = 'No se puede activar: se cruza con la regla activa de '.$choque->parametro_desde.' a '.$choque->parametro_hasta.' meses pagados.';
            }
            if ($error === null) {
                DB::update('UPDATE dipei.parametros_vencidos SET parametro_activo = ? WHERE parametro_id = ?', [$activo ? 't' : 'f', $id]);
            }
            DB::commit();
        } catch (Throwable $e) {
            DB::rollBack();
            report($e);
            $error ??= 'No se pudo cambiar la regla.';
        }
        if ($error !== null) {
            return ['ok' => false, 'mensaje' => $error];
        }

        return ['ok' => true, 'mensaje' => $activo ? 'Regla activada.' : 'Regla desactivada: Proceso de Remate ya no la usa.'];
    }

    /** Regla activa del tipo (distinta de $id) cuyo rango de meses pagados se cruza con [desde, hasta], o null. */
    private function solape(mixed $tipo, mixed $desde, mixed $hasta, mixed $id): ?stdClass
    {
        return ConsultaCi::fila('SELECT parametro_id, parametro_desde, parametro_hasta FROM dipei.parametros_vencidos
			WHERE tipo_compra = ? AND parametro_activo AND parametro_id <> ? AND parametro_desde <= ? AND COALESCE(parametro_hasta, 2147483647) >= ?
			ORDER BY parametro_desde LIMIT 1', [(int) $tipo, (int) $id, (int) $hasta, (int) $desde]);
    }
}
