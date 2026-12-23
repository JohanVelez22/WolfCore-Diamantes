<?php

namespace App\Http\Controllers\Asistente;

use App\Http\Controllers\Busqueda\BusquedaGlobalController;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Dashboard\DashboardController;
use App\Support\Asistente\Intencion;
use App\Support\Asistente\Manuales;
use App\Support\Asistente\Proveedor;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Vista;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * Diamantes AI en modo de solo consulta (WCD-AI-001): GET diamantes_ai/consulta?q= (solo AJAX/JSON, con sesión).
 * No existe en CodeIgniter. Responde con las mismas cifras del tablero y los mismos resultados de la búsqueda
 * global, que ya salen filtrados por los permisos del usuario, y con renglones de los manuales por perfil.
 * Nunca escribe en la base ni llama servicios externos; cada consulta queda en storage/logs/asistente-*.log.
 */
class DiamantesAiController extends Controller
{
    private const LARGO_MAXIMO = 200;

    /** Palabras de relleno que se quitan antes de buscar un cliente, un contrato o una pantalla */
    private const RELLENO = ['buscar', 'busca', 'buscame', 'encuentra', 'el', 'la', 'los', 'las', 'del', 'de', 'cliente', 'clientes',
        'contrato', 'contratos', 'numero', 'no', 'nro', 'pantalla', 'abrir', 'abre', 'ir', 'a', 'al', 'quiero', 'ver', 'muestrame', 'por', 'favor'];

    public function __construct(
        private SesionCi $sesion,
        private Proveedor $proveedor,
        private Manuales $manuales,
    ) {}

    public function consulta(Request $request): Response
    {
        if (! config('wolfcore.asistente.activo')) {
            abort(404);
        }
        if (! Vista::esAjax($request) && stripos((string) $request->headers->get('Accept'), 'application/json') === false) {
            abort(404);
        }
        $q = $request->query('q');
        $pregunta = mb_substr(trim((string) preg_replace('/\s+/u', ' ', is_string($q) ? $q : '')), 0, self::LARGO_MAXIMO);
        if (mb_strlen($pregunta) < 2) {
            return $this->json(['ok' => false, 'texto' => 'Escriba una pregunta.', 'puntos' => []]);
        }

        $intencion = Intencion::de($pregunta);
        $datos = $this->datos($intencion, $pregunta);
        $respuesta = $this->proveedor->responder($pregunta, ['intencion' => $intencion->value, 'datos' => $datos]);

        Log::channel('asistente')->info('consulta', [
            'usuario' => $this->sesion->get('usuario'),
            'negocio' => $this->sesion->get('negocioId'),
            'intencion' => $intencion->value,
            'proveedor' => $this->proveedor->nombre(),
            'pregunta' => $pregunta,
            'resultados' => count($respuesta['puntos']),
        ]);

        return $this->json(['ok' => true, 'intencion' => $intencion->value, 'proveedor' => $this->proveedor->nombre()] + $respuesta);
    }

    /**
     * Junta solo los datos que necesita la intención, con los permisos del usuario.
     *
     * @return array<string, mixed>
     */
    private function datos(Intencion $intencion, string $pregunta): array
    {
        return match ($intencion) {
            Intencion::Caja, Intencion::Cartera, Intencion::Almacen, Intencion::Operaciones, Intencion::Informe => app(DashboardController::class)->datosTablero(),
            Intencion::Comparar => ['comparacion' => app(DashboardController::class)->comparacionMes()],
            Intencion::Ayuda => ['manuales' => $this->manuales->buscar($pregunta)],
            Intencion::Operacion => [],
            Intencion::Buscar => ['grupos' => app(BusquedaGlobalController::class)->resultados($this->termino($pregunta)),
                'manuales' => $this->manuales->buscar($pregunta, 2)],
        };
    }

    /** La pregunta sin palabras de relleno: lo que se le pasa a la búsqueda global (máximo 60 caracteres). */
    private function termino(string $pregunta): string
    {
        $palabras = array_filter(explode(' ', $pregunta), fn (string $p): bool => ! in_array(Intencion::normalizar(trim($p, '#.:,')), self::RELLENO, true));

        return mb_substr(trim(implode(' ', $palabras), " #.:,\t"), 0, 60);
    }

    /** @param  array<string, mixed>  $datos */
    private function json(array $datos): Response
    {
        $json = json_encode($datos, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);

        return response((string) $json, 200, ['Content-Type' => 'application/json; charset=utf-8', 'Cache-Control' => 'no-store']);
    }
}
