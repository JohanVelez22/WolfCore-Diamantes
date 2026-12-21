<?php

namespace App\Services\Parametrizacion;

use App\Support\CodeIgniter\ConsultaCi;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * M_Negocio de Proyectodiamantes 3.9.0 (dipei.negocio e info_factura, que se versiona: cada cambio de datos de
 * facturación inactiva la versión vigente y crea una nueva) y M_GlobalMisc::getestados / getCiudadesOpciones,
 * con el mismo SQL. Las resoluciones de facturación siguen en CodeIgniter.
 */
class NegocioService
{
    private const COLUMNAS = 'negocio_id AS id, negocio_globus AS codigo, negocio_nombre AS nombre, negocio_nit AS nit, negocio_direccion AS direccion,
        negocio_telefono AS telefono, negocio_email AS email, negocio_plazo AS plazo, negocio_sucursal AS sucursal, negocio_propietario AS propietario,
        negocio_sobre AS sobrecosto, negocio_manual AS consecutivo, negocio_regimen AS regimen, fk_persona AS persona, negocio_factura AS factura,
        estado_id AS estado, ciudad_id AS ciudad, pie_legal_gravados, pie_legal_no_gravados, pie_comercial, impresora_pos, info_id, estado_iva';

    /** Negocio con su info_factura vigente, ciudad y departamento. */
    public function datos(int $negocio): ?stdClass
    {
        return ConsultaCi::fila('SELECT '.self::COLUMNAS.' FROM dipei.negocio
            JOIN dipei.info_factura ON fk_negocio = negocio_id JOIN dipei.ciudad ON ciudad_id = fk_ciudad JOIN dipei.estado ON estado_id = fk_estado
            WHERE negocio_id='.$negocio.' AND info_estado=true');
    }

    /** Resolución vigente (activa y sin vencer) del tipo V o S, con la última factura emitida. */
    public function resolucion(mixed $negocio, string $tipo): ?stdClass
    {
        return ConsultaCi::fila('SELECT resolucion_fecha AS fecha, resolucion_fecha_fin AS "fechaFin", resolucion_codigo AS codigo, resolucion_prefijo AS prefijo,
                resolucion_iniciofact AS "inicioFactura", resolucion_finfact AS "finFactura", resolucion_autoriza_habilita AS tipo,
                (SELECT MAX(factura_factura) FROM dipei.factura WHERE fk_resolucion=resolucion_id) AS factura_actual
            FROM dipei.resolucion WHERE (resolucion_fecha_fin >= (current_date)) AND fk_negocio= ? AND resolucion_tipo= ? AND resolucion_estado = TRUE', [$negocio, $tipo]);
    }

    /**
     * M_Negocio::verificarDatosNegocio: si ya hay una info_factura con exactamente esos valores devuelve null (no
     * hay nada que versionar); si no, los datos vigentes del negocio.
     *
     * @param  array<string, mixed>  $valores  columnas de dipei.info_factura (con fk_negocio)
     */
    public function siCambiaInfoFactura(array $valores): ?stdClass
    {
        $condiciones = [];
        $parametros = [];
        foreach ($valores as $columna => $valor) {
            if ($valor === null) {
                $condiciones[] = "$columna IS NULL";
            } elseif (is_bool($valor)) {
                $condiciones[] = "$columna = ".($valor ? 'TRUE' : 'FALSE');
            } else {
                $condiciones[] = "$columna = ?";
                $parametros[] = $valor;
            }
        }
        if (DB::select('SELECT info_id FROM dipei.info_factura WHERE '.implode(' AND ', $condiciones), $parametros) !== []) {
            return null;
        }

        return $this->datos((int) $valores['fk_negocio']);
    }

    /**
     * Actualiza dipei.negocio (el id también va en el SET, como el Query Builder). Devuelve las filas afectadas.
     *
     * @param  array<string, mixed>  $datos
     */
    public function actualizarNegocio(array $datos): int
    {
        return $this->actualizar('dipei.negocio', 'negocio_id', $datos);
    }

    /** Inactiva una versión de info_factura. Devuelve las filas afectadas. */
    public function inactivarInfoFactura(mixed $infoId): int
    {
        return $this->actualizar('dipei.info_factura', 'info_id', ['info_id' => $infoId, 'info_estado' => false]);
    }

    /**
     * Crea una versión de info_factura y devuelve su id.
     *
     * @param  array<string, mixed>  $datos
     */
    public function crearInfoFactura(array $datos): int
    {
        $columnas = implode(', ', array_keys($datos));
        $marcas = implode(', ', array_fill(0, count($datos), '?'));

        return (int) DB::selectOne("INSERT INTO dipei.info_factura ($columnas) VALUES ($marcas) RETURNING info_id", array_values($datos))->info_id;
    }

    /**
     * Departamentos con Risaralda primero.
     *
     * @return array<string, string>
     */
    public function estados(): array
    {
        $lista = [];
        foreach (ConsultaCi::filas('SELECT estado_id, estado_nombre,(case when estado_id = 66 then 1 else 0 end) orden FROM dipei.estado ORDER BY orden DESC') as $fila) {
            $lista[$fila->estado_id] = $fila->estado_nombre;
        }

        return $lista;
    }

    /**
     * Ciudades activas por nombre, con la opción inicial "Primero Seleccione el Departamento" (66001).
     *
     * @return array<string, string>
     */
    public function ciudadesOpciones(): array
    {
        $filas = ConsultaCi::filas('SELECT ciudad_id, ciudad_nombre FROM dipei.ciudad WHERE ciudad_estado = TRUE ORDER BY ciudad_nombre ASC');
        if ($filas === []) {
            return [];
        }
        $lista = [htmlspecialchars('66001', ENT_QUOTES) => htmlspecialchars(' Primero Seleccione el Departamento', ENT_QUOTES)];
        foreach ($filas as $fila) {
            $lista[htmlspecialchars((string) $fila->ciudad_id, ENT_QUOTES)] = htmlspecialchars((string) $fila->ciudad_nombre, ENT_QUOTES);
        }

        return $lista;
    }

    /** @param  array<string, mixed>  $datos */
    private function actualizar(string $tabla, string $llave, array $datos): int
    {
        $asignaciones = implode(', ', array_map(fn (string $columna) => "$columna = ?", array_keys($datos)));

        return DB::update("UPDATE $tabla SET $asignaciones WHERE $llave = ?", [...array_values($datos), $datos[$llave]]);
    }
}
