<?php

namespace App\Http\Controllers\Clientes;

use App\Http\Controllers\Controller;
use App\Services\Clientes\FichaClienteService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Permisos;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Consultas › Ficha del Cliente (permiso 107, lo exige el middleware de la ruta): todo el historial del cliente en
 * el negocio de la sesión. Solo lectura. Migrado de clientes/C_FichaCliente (Proyectodiamantes 3.9.0).
 * Los números de contrato llevan a la Consulta del tipo si el usuario tiene ese permiso (52-54).
 */
class FichaClienteController extends Controller
{
    public const PERMISO = 107;

    /**
     * Tipo de contrato => [permiso, ruta de su Consulta].
     *
     * @var array<int, array{0: int, 1: string}>
     */
    private const CONSULTA = [1 => [52, 'consulta_compras'], 3 => [53, 'consulta_compras_mayores'], 4 => [54, 'consulta_compras_vehiculos']];

    public function __construct(private FichaClienteService $ficha, private SesionCi $sesion, private Permisos $permisos) {}

    /** GET ficha_cliente?cedula=: buscador y, si el documento existe, la ficha completa. */
    public function __invoke(Request $request): Response
    {
        $cedula = trim((string) $request->query('cedula', ''));
        $negocio = (int) $this->sesion->get('negocioId');
        $persona = ($cedula !== '' && preg_match('/^[0-9A-Za-z\-]{3,20}$/', $cedula)) ? $this->ficha->persona($cedula) : null;
        $datos = [
            'tittle' => 'Ficha del Cliente',
            'linkActivo' => self::PERMISO,
            'cedula' => $cedula,
            'persona' => $persona,
            'enlaces' => $this->enlacesConsulta(),
            'sinMasScripts' => false,
            'sinModalNegocio' => true,
        ];
        if ($persona) {
            $id = (int) $persona->persona_id;
            $datos += [
                'totales' => $this->ficha->totales($negocio, $id),
                'contratos' => $this->ficha->contratos($negocio, $id),
                'renovaciones' => $this->ficha->renovaciones($negocio, $id),
                'retiros' => $this->ficha->retiros($negocio, $id),
                'separados' => $this->ficha->separados($negocio, $id),
                'facturas' => $this->ficha->facturas($negocio, $id),
                'movimientos' => $this->ficha->movimientos($negocio, $id),
            ];
        }

        return response()->view('clientes.ficha', $datos);
    }

    /**
     * Tipo de contrato => ruta de su Consulta, solo los que el usuario puede abrir.
     *
     * @return array<int, string>
     */
    private function enlacesConsulta(): array
    {
        $enlaces = [];
        foreach (self::CONSULTA as $tipo => [$permiso, $ruta]) {
            if ($this->permisos->tiene($permiso)) {
                $enlaces[$tipo] = $ruta;
            }
        }

        return $enlaces;
    }
}
