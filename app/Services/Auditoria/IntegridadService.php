<?php

namespace App\Services\Auditoria;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Auditoría de integridad de solo lectura sobre el esquema dipei (WCD-FIN-001, fases 7, 8 y 9 del plan maestro).
 *
 * Por qué existe: la auditoría del respaldo de producción del 2026-12-19 encontró facturas con número repetido,
 * prórrogas registradas dos veces en segundos (doble clic) y movimientos de caja con fechas imposibles
 * (docs/enterprise/FINDINGS-2026-12.md). Mientras CodeIgniter siga escribiendo, estos casos pueden volver a
 * aparecer; esta auditoría los detecta cada día sin modificar nada, para conciliarlos a tiempo.
 *
 * Cómo funciona: cada comprobación es una consulta agregada que devuelve una fila por caso (sin datos personales:
 * solo ids técnicos, números de documento, fechas y valores). Todo corre dentro de una transacción
 * READ ONLY, así que ni por error puede escribir. Funciona con el esquema original (producción) y con el de
 * WolfCore, porque solo usa tablas y columnas que existen en los dos.
 *
 * No corrige nada: decidir qué hacer con cada caso es del negocio (anular, renumerar, conciliar).
 */
class IntegridadService
{
    /**
     * Comprobaciones disponibles: clave => [severidad, descripción, SQL]. El SQL recibe :desde (fecha).
     *
     * @return array<string, array{severidad: string, descripcion: string, sql: string}>
     */
    public function comprobaciones(): array
    {
        return [
            'facturas_numero_repetido' => [
                'severidad' => 'P0',
                'descripcion' => 'Facturas con el mismo número en la misma resolución (MAX()+1 sin bloqueo en dipei.fn_*)',
                'sql' => 'SELECT fk_resolucion AS resolucion, factura_factura AS numero, COUNT(*) AS veces,
                                 MIN(factura_fecha)::text AS fecha
                            FROM dipei.factura
                           WHERE factura_fecha >= :desde AND factura_factura IS NOT NULL
                           GROUP BY fk_resolucion, factura_factura
                          HAVING COUNT(*) > 1
                           ORDER BY MIN(factura_fecha)',
            ],
            'prorrogas_numero_repetido' => [
                'severidad' => 'P0',
                'descripcion' => 'Prórrogas con el mismo consecutivo en el mismo negocio y tipo de compra',
                'sql' => 'SELECT fk_nego AS negocio, fk_tipo_compra AS tipo, prorroga_numero AS numero, COUNT(*) AS veces,
                                 MIN(prorroga_fecha)::text AS fecha
                            FROM dipei.prorroga
                           WHERE prorroga_fecha >= :desde AND prorroga_numero IS NOT NULL
                           GROUP BY fk_nego, fk_tipo_compra, prorroga_numero
                          HAVING COUNT(*) > 1
                           ORDER BY MIN(prorroga_fecha)',
            ],
            'prorrogas_sin_numero' => [
                'severidad' => 'P1',
                'descripcion' => 'Prórrogas sin consecutivo (el comprobante sale sin número)',
                'sql' => 'SELECT fk_nego AS negocio, fk_tipo_compra AS tipo, COUNT(*) AS veces,
                                 MIN(prorroga_fecha)::text AS desde, MAX(prorroga_fecha)::text AS hasta
                            FROM dipei.prorroga
                           WHERE prorroga_fecha >= :desde AND prorroga_numero IS NULL
                           GROUP BY fk_nego, fk_tipo_compra',
            ],
            'prorrogas_probable_doble_clic' => [
                'severidad' => 'P0',
                'descripcion' => 'Prórrogas activas del mismo contrato, mismo valor y meses, creadas con menos de 60 s de diferencia',
                'sql' => 'SELECT a.fk_compra AS compra, a.prorroga_id AS primera, b.prorroga_id AS segunda,
                                 a.prorroga_valor AS valor, a.prorroga_fecha::text AS fecha,
                                 ROUND(EXTRACT(EPOCH FROM (b.prorroga_fecha_creacion - a.prorroga_fecha_creacion)))::int AS segundos
                            FROM dipei.prorroga a
                            JOIN dipei.prorroga b
                              ON b.fk_compra = a.fk_compra AND b.prorroga_id > a.prorroga_id
                             AND b.prorroga_valor = a.prorroga_valor AND b.prorroga_meses = a.prorroga_meses
                             AND b.prorroga_fecha = a.prorroga_fecha
                             AND b.prorroga_fecha_creacion - a.prorroga_fecha_creacion < INTERVAL \'60 seconds\'
                           WHERE a.prorroga_activa AND b.prorroga_activa AND a.prorroga_fecha >= :desde
                           ORDER BY a.prorroga_fecha',
            ],
            'caja_fecha_futura' => [
                'severidad' => 'P1',
                'descripcion' => 'Movimientos de caja con fecha posterior a hoy (fecha mal digitada: descuadra cierres e informes)',
                'sql' => 'SELECT caja_id AS caja, fk_negocio AS negocio, caja_fecha::text AS fecha,
                                 caja_ingreso AS ingreso, caja_egreso AS egreso
                            FROM dipei.caja
                           WHERE caja_fecha > CURRENT_DATE AND caja_activa
                           ORDER BY caja_fecha',
            ],
            'abono_capital_sin_contrato_nuevo' => [
                'severidad' => 'P0',
                'descripcion' => 'Abonos a capital cuyo contrato nuevo no existe (el original se retiró y el nuevo no se creó)',
                'sql' => 'SELECT r.compra_fk_origen AS contrato_original, r.compra_fk_abono AS contrato_nuevo,
                                 r.total_abono AS abono
                            FROM dipei.compra_rel_abono r
                           WHERE NOT EXISTS (SELECT 1 FROM dipei.compra c WHERE c.compra_id = r.compra_fk_abono)',
            ],
        ];
    }

    /**
     * Ejecuta las comprobaciones en una transacción de solo lectura.
     *
     * @param  list<string>|null  $solo  claves a ejecutar (null = todas)
     * @return array<string, array{severidad: string, descripcion: string, casos: list<array<string, mixed>>, error: ?string}>
     */
    public function auditar(string $desde, ?array $solo = null): array
    {
        $resultado = [];
        DB::transaction(function () use ($desde, $solo, &$resultado) {
            DB::statement('SET TRANSACTION READ ONLY');
            foreach ($this->comprobaciones() as $clave => $comprobacion) {
                if ($solo !== null && ! in_array($clave, $solo, true)) {
                    continue;
                }
                $resultado[$clave] = [
                    'severidad' => $comprobacion['severidad'],
                    'descripcion' => $comprobacion['descripcion'],
                    'casos' => [],
                    'error' => null,
                ];
                // Un punto de guardado por comprobación: si una tabla no existe en esta base, se informa y se sigue.
                DB::statement('SAVEPOINT comprobacion');
                try {
                    $parametros = str_contains($comprobacion['sql'], ':desde') ? ['desde' => $desde] : [];
                    $resultado[$clave]['casos'] = array_map(
                        fn (object $fila): array => (array) $fila,
                        DB::select($comprobacion['sql'], $parametros),
                    );
                    DB::statement('RELEASE SAVEPOINT comprobacion');
                } catch (QueryException $e) {
                    DB::statement('ROLLBACK TO SAVEPOINT comprobacion');
                    $resultado[$clave]['error'] = strtok($e->getPrevious()?->getMessage() ?? $e->getMessage(), "\n");
                }
            }
        });

        return $resultado;
    }
}
