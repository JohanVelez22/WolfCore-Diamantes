<?php

namespace App\Http\Controllers\Sistema;

use App\Http\Controllers\Controller;
use App\Services\Sistema\RespaldosService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Permisos;
use App\Support\Respuestas;
use App\Support\Sistema\Respaldos;
use App\Support\Vista;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Herramientas › Copias de Seguridad (sistema/C_Respaldos de Proyectodiamantes 3.9.0, permiso 100): la pantalla
 * (respaldos), la lista AJAX (respaldos_lista), marcar «Conservar» (respaldos_conservar) y la descarga del archivo
 * (respaldos_descargar, permiso 102). Crear, verificar, eliminar, retención, probar restauración y borrar la base de
 * verificación siguen en CodeIgniter (ejecutan pg_dump/pg_restore y borran archivos).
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

    /** POST respaldos_conservar (AJAX): marca o desmarca «Conservar». Campos id, conservar (1/0). */
    public function conservar(Request $request): Response
    {
        if (! Vista::esAjax($request)) {
            abort(404);
        }
        $r = $this->consultas->obtener($request->input('id'));
        if (! $r || $r->respaldo_estado !== 'OK') {
            return $this->responder(false, 'El respaldo no existe o ya no tiene archivos.');
        }
        $si = $request->input('conservar') === '1';
        $this->consultas->actualizar((int) $r->respaldo_id, ['respaldo_conservar' => $si]);

        return $this->responder(true, $si ? 'Respaldo #'.$r->respaldo_id.' marcado para conservar: la retención no lo elimina.' : 'Respaldo #'.$r->respaldo_id.' vuelve a la política de retención.');
    }

    /**
     * POST respaldos_descargar (formulario, permiso 102 en la ruta): envía el archivo. Campos id y parte (bd = la base
     * .dump, archivos = el .zip de fotos y planos). Solo archivos registrados en dipei.respaldo y dentro de BACKUP_DIR;
     * la descarga queda registrada (y en Eventos por el disparador de auditoría).
     */
    public function descargar(Request $request, SesionCi $sesion): Response
    {
        if ($request->getRealMethod() !== 'POST') {
            abort(404);
        }
        $r = $this->consultas->obtener($request->input('id'));
        $parte = $request->input('parte') === 'archivos' ? 'archivos' : 'bd';
        $nombre = $r && $r->respaldo_estado === 'OK' ? ($parte === 'archivos' ? $r->respaldo_archivos : $r->respaldo_archivo) : null;
        $ruta = $nombre ? $this->respaldos->ruta((string) $nombre) : null;
        if (! $ruta || ! is_file($ruta)) {
            return Respuestas::errorGeneral('El archivo del respaldo no existe.', 404, 'Copia de seguridad');
        }
        $this->consultas->actualizar((int) $r->respaldo_id, [
            'descargas' => (int) $r->descargas + 1,
            'descargado_fecha' => date('Y-m-d H:i:s'),
            'descargado_por' => (int) $sesion->get('usuarioId'),
        ]);
        $sha = $parte === 'archivos' ? $r->respaldo_archivos_sha256 : $r->respaldo_sha256;

        return new StreamedResponse(function () use ($ruta): void {
            @set_time_limit(0);
            $f = fopen($ruta, 'rb');
            while ($f !== false && ! feof($f)) {
                echo fread($f, 1048576);
                flush();
            }
            if ($f !== false) {
                fclose($f);
            }
        }, 200, [
            'Content-Type' => 'application/octet-stream',
            'Content-Disposition' => 'attachment; filename="'.$nombre.'"',
            'Content-Length' => (string) filesize($ruta),
            'Cache-Control' => 'no-store, private', // reemplaza el de la sesión; Expires y Pragma de la sesión se mantienen
            'Pragma' => 'no-cache',
            'X-Content-Type-Options' => 'nosniff',
            'X-Respaldo-SHA256' => trim((string) $sha),
        ]);
    }

    /** Respuesta JSON estándar de la pantalla ({ok, mensaje} + extra). */
    private function responder(bool $ok, string $mensaje): Response
    {
        return response((string) json_encode(['ok' => $ok, 'mensaje' => $mensaje]), 200, ['Content-Type' => 'application/json; charset=UTF-8']);
    }
}
