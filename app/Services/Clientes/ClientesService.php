<?php

namespace App\Services\Clientes;

use App\Support\CapitalContrato;
use App\Support\CodeIgniter\ConsultaCi;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Consultas y cambios de clientes de misc/M_GlobalMisc (consultarCliente, consultarDocumentoCliente, getestados,
 * getciudad, resumenContrato, modificarCliente) y compras/M_GuardarCompras::guardarEvento, Proyectodiamantes
 * 3.9.0, con el mismo SQL.
 */
class ClientesService
{
    /**
     * Cliente(s) con esa cédula, con su ciudad y departamento (null busca cédula vacía, como el Query Builder).
     *
     * @return list<stdClass>
     */
    public function porCedula(mixed $cedula): array
    {
        $sql = 'SELECT persona_id, persona_cedula, persona_nombre, persona_apellido, persona_direccion, persona_telefono, persona_email,
                estado_id, estado_nombre, ciudad_id, ciudad_nombre, documento_tipo
            FROM dipei.persona JOIN dipei.ciudad ON ciudad_id = fk_ciudad JOIN dipei.estado ON estado_id = fk_estado';

        return $cedula === null ? ConsultaCi::filas($sql.' WHERE persona_cedula IS NULL') : ConsultaCi::filas($sql.' WHERE persona_cedula = ?', [$cedula]);
    }

    /**
     * Clientes cuyo nombre o apellido contiene el texto (en mayúsculas), máximo 100.
     *
     * @return list<stdClass>
     */
    public function documentosPorNombre(string $nombre): array
    {
        $texto = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtoupper(trim($nombre), 'UTF-8')).'%';

        return ConsultaCi::filas("SELECT persona_id, persona_cedula, persona_nombre, persona_apellido, persona_telefono FROM dipei.persona
            WHERE (persona_nombre LIKE ? ESCAPE '!' OR persona_apellido LIKE ? ESCAPE '!')
            ORDER BY persona_nombre, persona_apellido, persona_id LIMIT 100", [$texto, $texto]);
    }

    /**
     * Departamentos con $estado primero.
     *
     * @return array<string, string>
     */
    public function estados(int $estado = 66): array
    {
        $lista = [];
        foreach (ConsultaCi::filas('SELECT estado_id, estado_nombre, (case when estado_id = '.$estado.' then 1 else 0 end) orden
            FROM dipei.estado ORDER BY orden DESC') as $fila) {
            $lista[$fila->estado_id] = $fila->estado_nombre;
        }

        return $lista;
    }

    /**
     * Ciudades del departamento con $ciudad primero (por defecto Risaralda / Pereira).
     *
     * @return array<string, string>
     */
    public function ciudades(int $estado = 66, int $ciudad = 66001): array
    {
        $lista = [];
        foreach (ConsultaCi::filas('SELECT ciudad_id, ciudad_nombre, (case when ciudad_id = '.$ciudad.' then 1 else 0 end) orden
            FROM dipei.ciudad WHERE fk_estado = '.$estado.' ORDER BY orden DESC') as $fila) {
            $lista[$fila->ciudad_id] = $fila->ciudad_nombre;
        }

        return $lista;
    }

    /**
     * Resumen del contrato del negocio para la ventana flotante de Consulta de Clientes, o null si la compra no
     * es del negocio. Las fotos son los números de public/imagen/<negocio>/compras/<id>/<id>_<n>.jpg de CodeIgniter.
     *
     * @return array<string, mixed>|null
     */
    public function resumenContrato(int $compra, int $negocio): ?array
    {
        $cabecera = ConsultaCi::fila("SELECT c.compra_id, c.compra_compra, c.fk_tipo_compra, tc.descripcion_compra AS tipo, ec.estado_compra AS estado,
                c.fk_estado_compra AS estado_id, to_char(c.compra_fechaco, 'YYYY-MM-DD') AS fecha, to_char(c.compra_fecvenci, 'YYYY-MM-DD') AS vence,
                to_char(c.compra_feculpago, 'YYYY-MM-DD') AS ultimo_pago, c.compra_plazo AS plazo, ".CapitalContrato::original('c')." AS valor_inicial,
                c.compra_valactual AS valor_actual, c.compra_sobre AS sobrecosto, round(c.compra_valactual * c.compra_sobre) AS cuota_mensual,
                CASE WHEN c.compra_fecvenci < current_date
                     THEN (date_part('year', age(current_date, c.compra_fecvenci)) * 12 + date_part('month', age(current_date, c.compra_fecvenci))
                           + CASE WHEN date_part('day', age(current_date, c.compra_fecvenci)) > 0 THEN 1 ELSE 0 END)::integer
                     ELSE 0 END AS meses_vencidos,
                c.compra_obser AS observacion, trim(p.persona_nombre || ' ' || COALESCE(p.persona_apellido, '')) AS cliente, p.persona_cedula AS cedula
            FROM dipei.compra c
            JOIN dipei.tipo_compra tc ON tc.tipo_compra_id = c.fk_tipo_compra
            JOIN dipei.estado_compra ec ON ec.estado_compra_id = c.fk_estado_compra
            LEFT JOIN dipei.persona p ON p.persona_id = c.fk_persona
            WHERE c.compra_id = ? AND c.fk_negocio = ?", [$compra, $negocio]);
        if (! $cabecera) {
            return null;
        }
        $resumen = (array) $cabecera;
        $resumen['articulos'] = array_map(fn (stdClass $fila) => (array) $fila, ConsultaCi::filas('SELECT sg.subgrupo_nombre AS subgrupo,
                d.deco_descrip AS descripcion, d.deco_peso AS peso_real, d.deco_peso_oro AS peso_estimado, d.deco_valor AS valor
            FROM dipei.deco d LEFT JOIN dipei.subgrupo sg ON sg.subgrupo_id = d.fk_subgrupo
            WHERE d.fk_compra = ? AND d.deco_estado ORDER BY d.deco_id', [$compra]));
        $resumen['renovaciones'] = array_map(fn (stdClass $fila) => (array) $fila, ConsultaCi::filas("SELECT to_char(prorroga_fecha, 'YYYY-MM-DD') AS fecha,
                prorroga_meses AS meses, prorroga_valor AS valor
            FROM dipei.prorroga WHERE fk_compra = ? AND prorroga_activa ORDER BY prorroga_fecha DESC, prorroga_id DESC LIMIT 24", [$compra]));
        $vehiculo = (int) $resumen['fk_tipo_compra'] === 4
            ? ConsultaCi::fila('SELECT vehiculo_placa AS placa, vehiculo_marca AS marca, vehiculo_linea AS linea, vehiculo_modelo AS modelo,
                vehiculo_clase AS clase FROM dipei.vehiculo WHERE fk_compra = ? LIMIT 1', [$compra])
            : null;
        $resumen['vehiculo'] = $vehiculo ? (array) $vehiculo : null;
        $fotos = [];
        foreach (glob($this->rutaPublica().'public/imagen/'.$negocio.'/compras/'.$compra.'/'.$compra.'_*.jpg') ?: [] as $archivo) {
            if (preg_match('/_(\d*)\.jpg$/', $archivo, $m)) {
                $fotos[] = (int) $m[1];
            }
        }
        sort($fotos);
        $resumen['fotos'] = $fotos;

        return $resumen;
    }

    /**
     * Indica si el documento ya está registrado en dipei.persona (gancho Validar_documento: los heredados pasan tal cual).
     */
    public function documentoRegistrado(string $documento): bool
    {
        return DB::selectOne('SELECT 1 AS hay FROM dipei.persona WHERE persona_cedula = ? LIMIT 1', [substr($documento, 0, 50)]) !== null;
    }

    /**
     * Actualiza los clientes con esa cédula.
     *
     * @param  array<string, mixed>  $datos  columnas de dipei.persona
     */
    public function actualizarPorCedula(mixed $cedula, array $datos): void
    {
        $asignaciones = implode(', ', array_map(fn (string $columna) => "$columna = ?", array_keys($datos)));
        if ($cedula === null) {
            DB::update("UPDATE dipei.persona SET $asignaciones WHERE persona_cedula IS NULL", array_values($datos));

            return;
        }
        DB::update("UPDATE dipei.persona SET $asignaciones WHERE persona_cedula = ?", [...array_values($datos), $cedula]);
    }

    /**
     * Registro manual en dipei.evento (M_GuardarCompras::guardarEvento); IP, petición y ruta salen del contexto
     * de auditoría de la conexión.
     *
     * @param  array<string, mixed>  $datos  columnas de dipei.evento
     */
    public function guardarEvento(array $datos): void
    {
        $columnas = implode(', ', array_keys($datos));
        $marcas = implode(', ', array_fill(0, count($datos), '?'));
        DB::insert("INSERT INTO dipei.evento ($columnas) VALUES ($marcas)", array_values($datos));
    }

    /** FCPATH de CodeIgniter (donde está public/imagen). */
    private function rutaPublica(): string
    {
        $ruta = (string) config('wolfcore.ruta_publica_ci', '');

        return $ruta === '' ? public_path().'/' : rtrim($ruta, '/\\').'/';
    }
}
