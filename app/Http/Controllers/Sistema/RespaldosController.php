<?php

namespace App\Http\Controllers\Sistema;

use App\Http\Controllers\Controller;
use App\Services\Sistema\RespaldosService;
use App\Support\Permisos;
use App\Support\Sistema\Respaldos;
use App\Support\Vista;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Herramientas › Copias de Seguridad (sistema/C_Respaldos de Proyectodiamantes 3.9.0, permiso 100), en SOLO LECTURA:
 * la pantalla (respaldos) y la lista AJAX (respaldos_lista). Los botones de la pantalla (crear, verificar, descargar,
 * conservar, eliminar, retención, probar restauración y borrar base) siguen llamando a CodeIgniter.
 */
class RespaldosController extends Controller
{
    public function __construct(private Respaldos $respaldos, private RespaldosService $consultas, private Permisos $permisos) {}

    /** respaldos: pantalla con el estado, la retención y la ayuda. */
    public function index(): Response
    {
        $dir = $this->respaldos->dir();

        return response()->view('sistema.respaldos', [
            'tittle' => 'Copias de Seguridad',
            'linkActivo' => 100,
            'conDatatables' => true,
            'sinMasScripts' => false,
            'sinModalNegocio' => true,
            'problemas' => $this->respaldos->problemas(),
            'estado' => $this->respaldos->estado(),
            'cfg' => $this->respaldos->config(),
            'espacio' => $this->consultas->espacioUsado(),
            'libre' => $dir !== '' && is_dir($dir) ? @disk_free_space($dir) : false,
            'pendientes' => $this->consultas->basesVerificacionPendientes(),
            'puedeDescargar' => $this->permisos->tiene(102),
            'versionDump' => $this->respaldos->versionBinario('pg_dump'),
            'raiz' => str_replace('/', DIRECTORY_SEPARATOR, rtrim((string) config('wolfcore.ruta_publica_ci'), '/\\')),
            'php' => PHP_BINARY,
        ]);
    }

    /** respaldos_lista (solo AJAX): filas de la tabla con el plan de retención y los comandos. */
    public function lista(Request $request): Response
    {
        if (! Vista::esAjax($request)) {
            abort(404);
        }
        $plan = $this->respaldos->planRetencion();
        $filas = [];
        foreach ($this->consultas->listar() as $r) {
            $restaurado = $r->restaurado_detalle ? json_decode($r->restaurado_detalle, true) : null;
            $filas[] = [
                'id' => (int) $r->respaldo_id,
                'fecha' => substr($r->respaldo_fecha, 0, 19),
                'tipo' => $r->respaldo_tipo,
                'estado' => $r->respaldo_estado,
                'usuario' => $r->fk_usuario ? ($r->usuario_nombre ?: $r->usuario_usuario) : 'Tarea automática',
                'ip' => $r->respaldo_ip,
                'archivo' => $r->respaldo_archivo,
                'tamano' => $r->respaldo_tamano ? Respaldos::tamano($r->respaldo_tamano) : '',
                'bytes' => (float) $r->respaldo_tamano + (float) $r->respaldo_archivos_tamano,
                'sha256' => $r->respaldo_sha256 ? trim($r->respaldo_sha256) : '',
                'archivos' => $r->respaldo_archivos ? Respaldos::tamano($r->respaldo_archivos_tamano).' · '.(int) $r->respaldo_archivos_cuenta.' archivos' : '',
                'duracion' => $r->respaldo_duracion_ms !== null ? round($r->respaldo_duracion_ms / 1000, 1) : null,
                'mensaje' => (string) $r->respaldo_mensaje,
                'verificado' => $r->verificado_fecha ? ['ok' => $r->verificado_ok === 't', 'fecha' => substr($r->verificado_fecha, 0, 16), 'mensaje' => $r->verificado_mensaje] : null,
                'restaurado' => $r->restaurado_fecha ? ['ok' => $r->restaurado_ok === 't' ? true : ($r->restaurado_ok === 'f' ? false : null),
                    'fecha' => substr($r->restaurado_fecha, 0, 16), 'base' => $r->restaurado_base, 'borrada' => (bool) $r->restaurado_base_borrada, 'detalle' => $restaurado] : null,
                'conservar' => $r->respaldo_conservar === 't',
                'retencion' => $r->respaldo_estado === 'OK' ? ($plan[$r->respaldo_id] ?? null) : '',
                'descargas' => (int) $r->descargas,
                'eliminado' => $r->eliminado_fecha ? substr($r->eliminado_fecha, 0, 16).' · '.($r->eliminado_motivo === 'RETENCION' ? 'por retención' : 'por '.($r->eliminado_usuario ?: 'un usuario')) : '',
                'comandos' => $r->respaldo_estado === 'OK' ? $this->respaldos->comandos($r) : null,
            ];
        }
        $estado = $this->respaldos->estado();
        $espacio = $this->consultas->espacioUsado();

        return response(json_encode([
            'ok' => true,
            'mensaje' => '',
            'filas' => $filas,
            'alerta' => $estado['alerta'],
            'ultimo' => $estado['ultimo'] ? ['id' => (int) $estado['ultimo']->respaldo_id, 'fecha' => substr($estado['ultimo']->respaldo_fecha, 0, 16), 'horas' => round($estado['horas'], 1)] : null,
            'espacio' => Respaldos::tamano($espacio['bytes']).' en '.$espacio['cantidad'].' respaldo(s)',
            'eliminaria' => count(array_filter($plan, fn ($m) => $m === null)),
        ]), 200, ['Content-Type' => 'application/json; charset=UTF-8']);
    }
}
