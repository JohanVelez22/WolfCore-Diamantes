<?php

namespace App\Services\Informes;

use App\Services\Dashboard\CifrasTableroService;
use App\Support\CodeIgniter\ConsultaCi;
use InvalidArgumentException;
use stdClass;

/**
 * Informe acumulado por usuario: ingresos de caja (dipei.caja) por usuario, negocio y tipo de caja.
 * Traducción 1:1 de M_AcumuladoXUsuario de Proyectodiamantes 3.9.0: mismas condiciones, mismo orden y mismo
 * GROUP BY, para que el resultado sea idéntico (paridad, docs/PARIDAD.md).
 *
 * Filtro de tipos de compra: criterio único de caja (helpers/caja_helper.php de CodeIgniter): el informe
 * "Mayor" (5) cuenta todos los tipos; cualquier otro, solo los de menores (1 y 2). El informe "Propio" cuenta
 * la caja de este negocio movida por usuarios de este negocio (la versión 3.9.0 corrigió H-01 / D-05).
 */
class AcumuladoUsuarioService
{
    /**
     * Ingresos de caja en el negocio entre las fechas (hasta hoy si no hay fecha final).
     *
     * @param  string  $informeTipo  '5' = informe Mayor (todos los tipos de compra); otro = solo menores (1 y 2)
     * @return list<stdClass>
     */
    public function getAcumuladoPropio(int $negocioId, mixed $informeTipo, string $fechaDesde, string $fechaHasta): array
    {
        return $this->consultar($negocioId, $informeTipo, $fechaDesde, $fechaHasta, true);
    }

    /**
     * Lo mismo, pero de la caja de OTROS negocios donde operaron los usuarios de este negocio.
     *
     * @return list<stdClass>
     */
    public function getAcumuladoAjeno(int $negocioId, mixed $informeTipo, string $fechaDesde, string $fechaHasta): array
    {
        return $this->consultar($negocioId, $informeTipo, $fechaDesde, $fechaHasta, false);
    }

    /**
     * @return list<stdClass>
     */
    private function consultar(int $negocioId, mixed $informeTipo, string $fechaDesde, string $fechaHasta, bool $propio): array
    {
        $desde = self::fechaSql($fechaDesde);
        $hasta = $fechaHasta === '' ? null : self::fechaSql($fechaHasta);

        $donde = [];
        $parametros = [];
        if ((string) $informeTipo !== '5') {
            $donde[] = 'c.fk_tipo_compra IN ('.implode(',', CifrasTableroService::TIPOS_COMPRA_MENOR).')';
        }
        if ($propio) {
            $donde[] = 'c.fk_negocio = ?';
            $donde[] = 'u.fk_negocio_id = ?';
        } else {
            $donde[] = 'c.fk_negocio <> ?';
            $donde[] = 'c.fk_usuario IN(SELECT u1.usuario_id FROM dipei.usuario u1 WHERE u1.fk_negocio_id=?)';
        }
        array_push($parametros, $negocioId, $negocioId);
        // CodeIgniter interpola las fechas ya validadas entre comillas (BETWEEN 'AAAA-MM-DD' AND 'now()'). Un parámetro
        // preparado llega a PostgreSQL con tipo "unknown", igual que ese literal, y toma el tipo de caja_fecha.
        $donde[] = 'caja_fecha BETWEEN ? AND ?';
        array_push($parametros, $desde, $hasta ?? 'now()');

        $negocioJoin = $propio ? 'u.fk_negocio_id=n.negocio_id' : 'c.fk_negocio=n.negocio_id';
        $sql = 'SELECT usuario_usuario, negocio_nombre, caja_tipo, SUM(caja_ingreso) AS total'
            .' FROM dipei.caja c'
            .' JOIN dipei.usuario u ON c.fk_usuario=u.usuario_id'
            .' JOIN dipei.negocio n ON '.$negocioJoin
            .' JOIN dipei.info_factura if ON if.fk_negocio=n.negocio_id AND info_estado'
            .' JOIN dipei.caja_tipo ct ON c.fk_caja_tipo=ct.caja_tipo_id'
            .' WHERE '.implode(' AND ', $donde)
            .' GROUP BY usuario_usuario, negocio_nombre, caja_tipo'
            .' ORDER BY negocio_nombre ASC, usuario_usuario ASC, caja_tipo ASC';

        return ConsultaCi::filas($sql, $parametros);
    }

    /**
     * fecha_sql() de CodeIgniter: AAAA-MM-DD (o con /) válida, o excepción.
     */
    public static function fechaSql(string $valor): string
    {
        $texto = trim($valor);
        if (! preg_match('#^(\d{4})[-/](\d{1,2})[-/](\d{1,2})$#', $texto, $p) || ! checkdate((int) $p[2], (int) $p[3], (int) $p[1])) {
            throw new InvalidArgumentException('Fecha no válida para la consulta.');
        }

        return $texto;
    }
}
