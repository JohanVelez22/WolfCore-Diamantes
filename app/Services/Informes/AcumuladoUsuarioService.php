<?php

namespace App\Services\Informes;

use App\Support\CodeIgniter\ConsultaCi;
use InvalidArgumentException;
use stdClass;

/**
 * Informe acumulado por usuario: ingresos de caja (dipei.caja) por usuario, negocio y tipo de caja.
 * Traducción 1:1 de M_AcumuladoXUsuario (CodeIgniter): mismas condiciones, mismo orden y mismo GROUP BY,
 * para que el resultado sea idéntico (paridad, docs/PARIDAD.md).
 *
 * HALLAZGO conservado a propósito (docs/HALLAZGOS.md H-01): en getAcumuladoPropio la condición
 * "u.fk_negocio_id NOT IN (SELECT u1.usuario_id ...)" compara un id de negocio con ids de usuario.
 * Se migra igual; corregirlo cambia cifras y se decide aparte.
 */
class AcumuladoUsuarioService
{
    /**
     * Ingresos de caja en el negocio entre las fechas (hasta hoy si no hay fecha final).
     *
     * @param  string  $informeTipo  '1' = solo tipos de compra 1 y 2 (sin mayores ni vehículos); otro = todos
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
        if ($informeTipo == '1') {
            $donde[] = "fk_tipo_compra IN ('1', '2')";
            $donde[] = 'fk_caja_tipo not in(1, 2, 3)';
        }
        if ($propio) {
            $donde[] = 'c.fk_negocio = ?';
            $donde[] = 'u.fk_negocio_id NOT IN(SELECT u1.usuario_id FROM dipei.usuario u1 WHERE u1.fk_negocio_id=?)';
        } else {
            $donde[] = 'c.fk_negocio <> ?';
            $donde[] = 'c.fk_usuario IN(SELECT u1.usuario_id FROM dipei.usuario u1 WHERE u1.fk_negocio_id=?)';
        }
        array_push($parametros, $negocioId, $negocioId);
        // CodeIgniter interpolaba las fechas entre comillas (BETWEEN 'AAAA-MM-DD' AND 'now()'). Un parámetro preparado
        // llega a PostgreSQL con tipo "unknown", igual que ese literal, y toma el tipo de caja_fecha: mismo resultado.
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
