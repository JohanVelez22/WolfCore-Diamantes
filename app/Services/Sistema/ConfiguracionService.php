<?php

namespace App\Services\Sistema;

use App\Support\CodeIgniter\ConsultaCi;
use App\Support\Configuracion;
use App\Support\ErrorOperacion;
use Illuminate\Support\Facades\DB;
use stdClass;
use Throwable;

/**
 * Escrituras del Centro de Configuración: guardar, guardarParametroVencido, activarParametroVencido y solape de
 * sistema/M_Configuracion (Proyectodiamantes 3.9.0), con el mismo SQL. Tablas dipei.configuracion,
 * configuracion_historial y parametros_vencidos (las reglas que deciden qué contratos entran al Proceso de
 * Remate). Lecturas de la pantalla: parametrosVencidos, contratosPorParametro e historial. El panel de estado está en
 * EstadoConfiguracionService.
 */
class ConfiguracionService
{
    /** Tipos de contrato que usan parámetros de vencidos (pantallas de Proceso de Remate). */
    public const TIPOS_VENCIDOS = [1 => 'Normal', 3 => 'Mayores', 4 => 'Vehículos'];

    public function __construct(private Configuracion $configuracion) {}

    /**
     * Reglas de dipei.parametros_vencidos (activas e inactivas) de los tipos 1, 3 y 4, en el orden en que las recorre
     * Proceso de Remate. Vacío si la migración no está aplicada (sin ajustes en dipei.configuracion).
     *
     * @return list<stdClass>
     */
    public function parametrosVencidos(): array
    {
        if (! $this->configuracion->todos()) {
            return [];
        }

        return ConsultaCi::filas('SELECT parametro_id, tipo_compra, parametro_desde, parametro_hasta, parametro_meses, parametro_activo
			FROM dipei.parametros_vencidos WHERE tipo_compra IN (1, 3, 4) ORDER BY tipo_compra, parametro_id');
    }

    /**
     * Contratos que cada regla activa enviaría hoy al Proceso de Remate (solo cuenta): dipei.fn_compras_vencidas con
     * el día anterior a la fecha de trabajo y corte el 17 del mes anterior a ese día.
     *
     * @return array<int, int> parametro_id => cantidad
     */
    public function contratosPorParametro(int $negocio, string $fecha): array
    {
        $dia = date('Y-m-d', (int) strtotime($fecha.' -1 day'));
        $corte = date('Y-m-17', (int) strtotime($dia.' -1 month'));
        if (! $this->configuracion->todos()) {
            return [];
        }
        // Una sola consulta para todas las reglas (WCD-PERF-002): antes se pedían las reglas otra vez y se hacía una por regla.
        $filas = ConsultaCi::filas('SELECT p.parametro_id, (SELECT count(DISTINCT v.compra) FROM dipei.fn_compras_vencidas(?::date, ?::integer, p.tipo_compra::integer,
                p.parametro_meses::integer, p.parametro_desde::integer, p.parametro_hasta::integer, 3, ?::date, false) v) AS n
            FROM dipei.parametros_vencidos p
            WHERE p.tipo_compra IN (1, 3, 4) AND p.parametro_activo AND p.parametro_hasta IS NOT NULL
            ORDER BY p.tipo_compra, p.parametro_id', [$dia, $negocio, $corte]);

        return array_map(intval(...), array_column($filas, 'n', 'parametro_id'));
    }

    /**
     * Últimos $limite cambios de ajustes: fecha, ajuste, antes, después, usuario, IP y motivo.
     *
     * @return list<stdClass>
     */
    public function historial(int $limite = 50): array
    {
        if (! $this->configuracion->todos()) {
            return [];
        }

        return ConsultaCi::filas("SELECT to_char(h.fecha, 'YYYY-MM-DD HH24:MI') AS fecha, h.clave, c.nombre, h.valor_antes, h.valor_despues,
				COALESCE(u.usuario_usuario, 'SISTEMA') AS usuario, h.ip, h.motivo
			FROM dipei.configuracion_historial h
			JOIN dipei.configuracion c ON c.configuracion_id = h.fk_configuracion
			LEFT JOIN dipei.usuario u ON u.usuario_id = h.fk_usuario
			ORDER BY h.fecha DESC, h.historial_id DESC LIMIT ?", [$limite]);
    }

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

            return ['ok' => false, 'mensaje' => ErrorOperacion::mensaje($e, 'No se pudieron guardar los ajustes; no se cambió nada.'), 'cambios' => [], 'errores' => []];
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
