<?php

namespace App\Services\Gerencia;

use App\Support\CodeIgniter\ConsultaCi;
use stdClass;

/**
 * Flujo de caja por rango (Gerencia › Flujo de Caja, permiso 118). Solo lee dipei.caja (filas activas del negocio):
 * débito = caja_ingreso (entra), crédito = caja_egreso (sale), saldo acumulado desde el saldo inicial (todo lo
 * anterior a "desde"). Mismo SQL y cálculo que gerencia/M_FlujoCaja (Proyectodiamantes 3.9.0).
 */
class FlujoCajaService
{
    /**
     * Movimientos del rango. $tipos: null (todos) o lista de tipos de compra; $usuario: 0 = todos.
     *
     * @param  list<int>|null  $tipos
     * @return array{inicial: float, filas: array<int, stdClass>, dias: list<array{fecha: string, debitos: float|int, creditos: float|int, movimientos: int, saldo: float|int}>}
     */
    public function flujo(int $negocio, string $desde, string $hasta, ?array $tipos, int $usuario): array
    {
        $filtro = '';
        $p = [$negocio];
        if ($tipos !== null) {
            $filtro .= ' AND c.fk_tipo_compra IN ('.implode(', ', array_fill(0, count($tipos), '?')).')';
            array_push($p, ...array_map('intval', $tipos));
        }
        $inicial = (float) ConsultaCi::fila('SELECT COALESCE(sum(c.caja_ingreso - c.caja_egreso), 0) AS s FROM dipei.caja c
            WHERE c.fk_negocio = ? AND c.caja_activa'.$filtro.' AND c.caja_fecha < ?', [...$p, $desde])?->s;
        $pUsu = $p;
        $filtroUsu = $filtro;
        if ($usuario > 0) {
            $filtroUsu .= ' AND c.fk_usuario = ?';
            $pUsu[] = $usuario;
        }
        $filas = ConsultaCi::filas("SELECT c.caja_id, c.caja_fecha AS fecha, ct.caja_tipo AS operacion, btrim(c.caja_descripcion) AS descripcion,
                co.compra_compra AS contrato, c.fk_tipo_compra AS tipo, c.caja_ingreso AS debito, c.caja_egreso AS credito,
                COALESCE(u.usuario_usuario, 'SISTEMA') AS usuario
            FROM dipei.caja c
            LEFT JOIN dipei.caja_tipo ct ON ct.caja_tipo_id = c.fk_caja_tipo
            LEFT JOIN dipei.compra co ON co.compra_id = c.fk_compra
            LEFT JOIN dipei.usuario u ON u.usuario_id = c.fk_usuario
            WHERE c.fk_negocio = ? AND c.caja_activa".$filtroUsu.' AND c.caja_fecha BETWEEN ? AND ?
            ORDER BY c.caja_fecha, c.caja_id', [...$pUsu, $desde, $hasta]);
        // Saldo acumulado (con filtro de usuario el saldo es solo de sus movimientos, desde 0)
        $saldo = $usuario > 0 ? 0.0 : $inicial;
        $dias = [];
        foreach ($filas as $f) {
            $saldo += (float) $f->debito - (float) $f->credito;
            $f->saldo = round($saldo, 2);
            if (! isset($dias[$f->fecha])) {
                $dias[$f->fecha] = ['fecha' => $f->fecha, 'debitos' => 0, 'creditos' => 0, 'movimientos' => 0, 'saldo' => 0];
            }
            $dias[$f->fecha]['debitos'] += (float) $f->debito;
            $dias[$f->fecha]['creditos'] += (float) $f->credito;
            $dias[$f->fecha]['movimientos']++;
            $dias[$f->fecha]['saldo'] = $f->saldo;
        }

        return ['inicial' => $usuario > 0 ? 0.0 : $inicial, 'filas' => $filas, 'dias' => array_values($dias)];
    }

    /**
     * Usuarios con movimientos de caja en el negocio en los últimos 2 años (para el filtro).
     *
     * @return array<int, stdClass>
     */
    public function usuarios(int $negocio, string $fecha): array
    {
        return ConsultaCi::filas('SELECT DISTINCT u.usuario_id, u.usuario_usuario FROM dipei.caja c JOIN dipei.usuario u ON u.usuario_id = c.fk_usuario
            WHERE c.fk_negocio = ? AND c.caja_activa AND c.caja_fecha >= ?::date - 730 ORDER BY u.usuario_usuario', [$negocio, $fecha]);
    }
}
