<?php

namespace App\Http\Controllers\Gerencia;

use App\Http\Controllers\Controller;
use App\Services\Gerencia\PrevencimientosService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Gerencia\Gerencia;
use App\Support\Permisos;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gerencia › Pre-vencimientos (permiso 116, lo exige el middleware de las rutas): grupos Urgentes 0-7 / Alerta 8-15 /
 * Preventivo 16-30 / Vencidos, tabla y totales. Solo lee. Migrado de gerencia/C_Prevencimientos (Proyectodiamantes 3.9.0).
 * Tipos de compra: los de las pantallas de consulta o renovación que tenga el usuario (52/9/3 → 1, 53/10/4 → 3,
 * 54/11/5 → 4). Siguen en CodeIgniter: prevencimientos_exportar (Excel), prevencimientos_aviso y prevencimientos_enviar
 * (texto y envío del aviso por SMS o WhatsApp).
 */
class PrevencimientosController extends Controller
{
    /** @var array<int, list<int>> */
    private const PERMISOS_TIPO = [1 => [52, 9, 3], 3 => [53, 10, 4], 4 => [54, 11, 5]];

    /** @var array<int, string> */
    private const NOMBRE_TIPO = [1 => 'Normal', 3 => 'Mayores', 4 => 'Vehículos'];

    /** Permiso de la ficha del cliente */
    private const PERMISO_FICHA = 107;

    /** @var array<string, string> */
    private const GRUPOS = ['urgente' => 'Urgentes 0-7 días', 'alerta' => 'Alerta 8-15 días', 'preventivo' => 'Preventivo 16-30 días', 'vencido' => 'Vencidos'];

    public function __construct(private PrevencimientosService $prevencimientos, private Gerencia $gerencia, private SesionCi $sesion, private Permisos $permisos) {}

    /** GET prevencimientos */
    public function index(): Response
    {
        return response()->view('gerencia.prevencimientos', [
            'grupos' => self::GRUPOS,
            'tipos' => array_intersect_key(self::NOMBRE_TIPO, array_flip($this->tipos())),
            'puedeEnviar' => $this->puedeEnviar(),
            'verFicha' => $this->permisos->tiene(self::PERMISO_FICHA),
            'fechaTrabajo' => $this->gerencia->fechaTrabajo(),
            'tittle' => 'Pre-vencimientos',
            'linkActivo' => 116,
            'conDatatables' => true,
            'sinMasScripts' => false,
            'sinModalNegocio' => true,
        ]);
    }

    /** GET prevencimientos_datos (JSON): {ok, fecha, filas, ms} */
    public function datos(Request $request): Response
    {
        Gerencia::soloAjax($request);
        $t = microtime(true);
        $filas = $this->prevencimientos->lista((int) $this->sesion->get('negocioId'), $this->gerencia->fechaTrabajo(), $this->diasVencidos($request), $this->tipos());

        return Gerencia::json(['ok' => true, 'fecha' => $this->gerencia->fechaTrabajo(), 'filas' => $filas, 'ms' => round((microtime(true) - $t) * 1000, 1)]);
    }

    /**
     * Tipos de compra que el usuario puede ver.
     *
     * @return list<int>
     */
    private function tipos(): array
    {
        $tipos = [];
        foreach (self::PERMISOS_TIPO as $tipo => $permisos) {
            foreach ($permisos as $permiso) {
                if ($this->permisos->tiene($permiso)) {
                    $tipos[] = $tipo;
                    break;
                }
            }
        }

        return $tipos;
    }

    /** Días hacia atrás de vencidos (por defecto 90, máximo 3650). */
    private function diasVencidos(Request $request): int
    {
        $d = $request->query('vencidos');

        return $d === null || $d === '' ? 90 : max(0, min(3650, (int) (is_scalar($d) ? $d : 0)));
    }

    /** ¿Se puede enviar desde aquí? (integraciones activas y permiso de la pantalla de Mensajes) */
    private function puedeEnviar(): bool
    {
        return (bool) config('wolfcore.integraciones_externas') && $this->permisos->tiene(88);
    }
}
