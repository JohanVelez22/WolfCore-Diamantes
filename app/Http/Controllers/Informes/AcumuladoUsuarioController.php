<?php

namespace App\Http\Controllers\Informes;

use App\Http\Controllers\Controller;
use App\Services\Informes\AcumuladoUsuarioService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Permisos;
use App\Support\Respuestas;
use Illuminate\Http\Request;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Informes › Acumulado por usuario (permiso 85; lo exigen los middleware de la ruta).
 *
 * Migrado de C_Informes::acumuladoUsuario (formulario, ruta acumulado_usuario) y
 * C_InformesAcumuladoUsuario::informeXUsuario (resultado, ruta informe_usuarios).
 */
class AcumuladoUsuarioController extends Controller
{
    public function __construct(private AcumuladoUsuarioService $informe, private SesionCi $sesion, private Permisos $permisos) {}

    public function formulario(): Response
    {
        $datos = [
            'tittle' => 'Acumulado por Usuario',
            'linkActivo' => 85,
            'sinMasScripts' => true,
        ];

        return response()->view('informes.usuario.formulario', $datos);
    }

    public function informe(Request $request): Response
    {
        // El informe "Mayor" solo con el permiso 5 (mayores); cualquier otro valor es "Menor"
        $informeTipo = ($request->request->get('tipoInforme') === '5' && $this->permisos->tiene(5)) ? '5' : '1';
        $fechaDesde = $request->request->get('fechaDesde');
        $fechaHasta = $request->request->get('fechaHasta');
        $propio = $request->request->get('propio');

        // form_validation 'fechaDesde' required: sin datos POST o sin fecha vuelve al formulario
        if ($request->request->count() === 0 || ! is_string($fechaDesde) || trim($fechaDesde) === '') {
            return Respuestas::refrescar(base_url('acumulado_usuario'));
        }
        if (! $this->fechasValidas($fechaDesde, $fechaHasta)) {
            $this->sesion->flash('error', 'Las fechas del informe no son válidas.');

            return Respuestas::refrescar(base_url('acumulado_usuario'));
        }
        $negocioId = (int) $this->sesion->get('negocioId');
        $hasta = is_string($fechaHasta) ? $fechaHasta : '';
        $datosReporte = [
            'fechaReporte' => $fechaDesde.($hasta != '' ? ' al '.$hasta : ''),
            'tamañoHoja' => 'letter',
            'orientacionHoja' => 'portrait',
        ];
        $filas = $propio
            ? $this->informe->getAcumuladoPropio($negocioId, $informeTipo, $fechaDesde, $hasta)
            : $this->informe->getAcumuladoAjeno($negocioId, $informeTipo, $fechaDesde, $hasta);

        return response()->view('informes.usuario.resultado', [
            'tittle' => ($propio ? 'Acumulado Propio' : 'Acumulado Ajeno').($informeTipo == '5' ? ' Mayor' : ''),
            'conDatatables' => true,
            'informeTipo' => $informeTipo,
            'datosReporte' => $datosReporte,
            'data' => $filas,
            'linkActivo' => 85,
            'sinMasScripts' => false,
        ]);
    }

    /**
     * fechas_validas() de CodeIgniter: cada fecha vacía o aceptada por fecha_sql().
     */
    private function fechasValidas(mixed ...$fechas): bool
    {
        foreach ($fechas as $fecha) {
            if ($fecha === null || trim((string) $fecha) === '') {
                continue;
            }
            try {
                AcumuladoUsuarioService::fechaSql((string) $fecha);
            } catch (InvalidArgumentException) {
                return false;
            }
        }

        return true;
    }
}
