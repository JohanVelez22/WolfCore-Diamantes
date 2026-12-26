<?php

namespace App\Http\Controllers\Asistente;

use App\Http\Controllers\Busqueda\BusquedaGlobalController;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Dashboard\DashboardController;
use App\Services\Asistente\ConsultaSedesService;
use App\Support\Asistente\ArchivoConsulta;
use App\Support\Asistente\Consulta;
use App\Support\Asistente\ConsultaRechazada;
use App\Support\Asistente\ContextoConsulta;
use App\Support\Asistente\Intencion;
use App\Support\Asistente\Interprete;
use App\Support\Asistente\Manuales;
use App\Support\Asistente\Proveedor;
use App\Support\Asistente\RedactorSedes;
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
        private Interprete $interprete,
        private ConsultaSedesService $sedes,
        private ArchivoConsulta $archivos,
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

        // WCD-AI-004: cifras por sede, por periodo o en archivo. Lo de siempre (la sede y el mes de hoy) sigue por el tablero
        try {
            $consulta = $this->interprete->interpretar($pregunta, ContextoConsulta::deSesion($this->sesion));
        } catch (ConsultaRechazada $e) {
            $this->registrar('consulta', ['intencion' => 'aclarar', 'pregunta' => $pregunta, 'resultados' => 0]);

            return $this->json(['ok' => true, 'intencion' => 'aclarar', 'proveedor' => $this->proveedor->nombre(), 'texto' => $e->getMessage(), 'puntos' => []]);
        }
        if ($consulta !== null && ! $consulta->simple) {
            return $this->porSedes($consulta, $pregunta);
        }

        $intencion = Intencion::de($pregunta);
        $datos = $this->datos($intencion, $pregunta);
        $respuesta = $this->proveedor->responder($pregunta, ['intencion' => $intencion->value, 'datos' => $datos]);

        $this->registrar('consulta', ['intencion' => $intencion->value, 'pregunta' => $pregunta, 'resultados' => count($respuesta['puntos'])]);

        return $this->json(['ok' => true, 'intencion' => $intencion->value, 'proveedor' => $this->proveedor->nombre()] + $respuesta);
    }

    /**
     * WCD-AI-004: GET diamantes_ai/archivo. Descarga en Excel, PDF o TXT de lo que se acaba de consultar. No confía en el
     * enlace: vuelve a validar temas, fechas, sedes y permisos, y consulta otra vez la base.
     */
    public function archivo(Request $request): Response
    {
        $formato = $request->query('formato');
        if (! config('wolfcore.asistente.activo') || ! in_array($formato, Consulta::FORMATOS, true)) {
            abort(404);
        }
        $contexto = ContextoConsulta::deSesion($this->sesion);
        try {
            $consulta = Consulta::desdeParametros($request->query(), $contexto);
        } catch (ConsultaRechazada $e) {
            return $this->rechazo($e->getMessage());
        }
        ['secciones' => $secciones, 'negados' => $negados] = $this->sedes->secciones($consulta, $contexto, conDetalle: true);
        if ($secciones === []) {
            return $this->rechazo(RedactorSedes::sinPermiso($negados));
        }
        $this->registrar('archivo', ['formato' => $formato] + $consulta->parametros());

        return $this->archivos->descargar($formato, $secciones, 'diamantes_ai_'.implode('_', $consulta->temas).'_'.$consulta->desde.'_'.$consulta->hasta,
            'Generado por Diamantes AI el '.date('d/m/Y H:i').' para '.$this->sesion->get('usuario').' con datos del sistema.');
    }

    private function porSedes(Consulta $consulta, string $pregunta): Response
    {
        ['secciones' => $secciones, 'negados' => $negados] = $this->sedes->secciones($consulta, ContextoConsulta::deSesion($this->sesion));
        $archivos = [];
        foreach ($secciones ? ['xlsx' => 'Excel', 'pdf' => 'PDF', 'txt' => 'TXT'] : [] as $formato => $nombre) {
            $archivos[] = ['formato' => $formato, 'nombre' => $nombre, 'url' => Vista::url('diamantes_ai/archivo?'.http_build_query(['formato' => $formato] + $consulta->parametros()))];
        }
        $respuesta = RedactorSedes::redactar($secciones, $negados, $consulta->ignoradas);
        $this->registrar('consulta', ['intencion' => implode(',', $consulta->temas), 'pregunta' => $pregunta, 'resultados' => count($respuesta['puntos'])] + $consulta->parametros());

        return $this->json(['ok' => true, 'intencion' => implode(',', $consulta->temas), 'proveedor' => $this->proveedor->nombre()] + $respuesta
            + ['archivos' => $archivos, 'descargar' => $archivos && $consulta->ignoradas === [] ? $consulta->formato : null]);
    }

    private function rechazo(string $texto): Response
    {
        return response($texto, 403, ['Content-Type' => 'text/plain; charset=utf-8', 'Cache-Control' => 'no-store']);
    }

    /** @param  array<string, mixed>  $datos */
    private function registrar(string $accion, array $datos): void
    {
        Log::channel('asistente')->info($accion, ['usuario' => $this->sesion->get('usuario'), 'negocio' => $this->sesion->get('negocioId'),
            'proveedor' => $this->proveedor->nombre()] + $datos);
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
            Intencion::Operacion, Intencion::SinFuente => [],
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
