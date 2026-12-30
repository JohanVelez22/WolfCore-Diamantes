<?php

namespace Tests\Feature;

use App\Support\CodeIgniter\SesionCi;
use App\Support\Configuracion;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as Rutas;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * WCD-SEC-017: ninguna ruta queda abierta por descuido. Recorre TODAS las del programa, una por una: sin sesión no
 * responden, con una sesión sin permisos las que piden permiso no pasan, y las que solo piden sesión están en una lista
 * que hay que cambiar a propósito (cada una revisa el permiso en su controlador). Sin base de datos.
 */
class PermisosRutasTest extends TestCase
{
    /** Entrada, salida, páginas de error y la consulta del cliente por QR firmado. */
    private const PUBLICAS = ['/', 'cerrar_sesion', 'consulta_vista_cedula', 'consulta_vista_cliente', 'error404', 'error500', 'i', 'iniciar_sesion', 'inicio',
        'mantenimiento', 'misc/C_Login', 'misc/C_Login/cerrarSesion'];

    private const SOLO_SESION = ['abonar_compras', 'automatizaciones', 'automatizaciones/simular', 'buscar_global', 'cambiar_negocio', 'compras/C_ModificarCompras/consultarCompras',
        'constancia_baja', 'consultar_ciudad', 'consultar_ciudad_cliente', 'consultar_estado_cliente', 'consultar_grupo', 'consultar_subgrupo', 'corregir_datos_compra',
        'dar_baja_compra', 'dashboard', 'dashboard/estadisticas', 'diamantes_ai/archivo', 'diamantes_ai/consulta', 'foto_compra', 'imagenes/C_Imagenes',
        'imagenes/C_Imagenes/contar', 'imagenes/C_Imagenes/foto', 'imagenes/C_Imagenes/index', 'informes/C_RetirarComprasVencidas/getComprasVencidas', 'interfaz_actual',
        'interfaz_nueva', 'misc/C_GlobalMisc/cambiarFecha', 'modificar_compras_datos', 'notificaciones', 'operacion_lista', 'peticiones', 'peticiones/aprobar',
        'peticiones/rechazar', 'precios_oro_guardar', 'precios_oro_subgrupo', 'precios_oro_vigentes', 'renovar_compras', 'retirar_compras', 'score_recalcular',
        'separar_compras', 'sesion_actividad', 'subir_imagenes', 'vender_compras', 'ver_mayores'];

    private string $carpeta;

    protected function setUp(): void
    {
        parent::setUp();
        $this->carpeta = sys_get_temp_dir().DIRECTORY_SEPARATOR.'wolfcore_permisos_'.bin2hex(random_bytes(4));
        mkdir($this->carpeta);
        config(['wolfcore.sesion.ruta' => $this->carpeta, 'wolfcore.url_base' => 'http://wolfcore.test/', 'funciones.funciones.negocio_solo_consulta' => false]);
        $this->app->instance(Configuracion::class, new class extends Configuracion
        {
            public function todos(): array
            {
                return [];
            }
        });
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->carpeta.DIRECTORY_SEPARATOR.'*') ?: []);
        rmdir($this->carpeta);
        parent::tearDown();
    }

    /** @return array<string, Route> las rutas del programa por su dirección */
    private function rutas(): array
    {
        $rutas = [];
        foreach (Rutas::getRoutes() as $ruta) {
            if (in_array('ci', $ruta->gatherMiddleware(), true)) {
                $rutas[$ruta->uri()] = $ruta;
            }
        }
        $this->assertGreaterThan(300, count($rutas));

        return $rutas;
    }

    private function pedir(Route $ruta, array $cookies): TestResponse
    {
        $token = str_repeat('e', 32);
        $metodo = in_array('GET', $ruta->methods(), true) ? 'GET' : 'POST';

        return $this->call($metodo, '/'.preg_replace('/\{[^}]+\}/', '1', $ruta->uri()), $metodo === 'POST' ? ['csrf_diamond' => $token] : [],
            $cookies + ['csrf_diamond' => $token], [], $metodo === 'POST' ? ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest'] : []);
    }

    /** @param list<string> $piden */
    private function pide(Route $ruta, string ...$piden): bool
    {
        return array_filter($ruta->gatherMiddleware(), fn ($m): bool => is_string($m) && array_filter($piden, fn (string $p): bool => str_starts_with($m, $p)) !== []) !== [];
    }

    public function test_las_rutas_sin_sesion_o_sin_permiso_son_solo_las_conocidas(): void
    {
        $publicas = $soloSesion = [];
        foreach ($this->rutas() as $uri => $ruta) {
            if (! $this->pide($ruta, 'ci.sesion')) {
                $publicas[] = $uri;
            } elseif (! $this->pide($ruta, 'ci.permiso', 'ci.operativo')) {
                $soloSesion[] = $uri;
            }
        }
        $this->assertEqualsCanonicalizing(self::PUBLICAS, $publicas);
        $this->assertEqualsCanonicalizing(self::SOLO_SESION, $soloSesion);
    }

    public function test_ninguna_ruta_responde_sin_sesion(): void
    {
        $abiertas = [];
        foreach ($this->rutas() as $uri => $ruta) {
            if (in_array($uri, self::PUBLICAS, true)) {
                continue;
            }
            $r = $this->pedir($ruta, []);
            if ($r->headers->get('Refresh') !== '0;url=http://wolfcore.test/' && $r->getStatusCode() !== 401) {
                $abiertas[$uri] = $r->getStatusCode();
            }
        }
        $this->assertSame([], $abiertas);
    }

    public function test_sin_permisos_ninguna_ruta_que_los_pide_deja_pasar(): void
    {
        $abiertas = [];
        foreach ($this->rutas() as $uri => $ruta) {
            if (! $this->pide($ruta, 'ci.permiso', 'ci.operativo')) {
                continue;
            }
            $id = str_repeat('7', 32);
            file_put_contents($this->carpeta.DIRECTORY_SEPARATOR.'ci_session_diamond'.$id, SesionCi::codificar([
                '__ci_last_regenerate' => time(), 'usuarioId' => '25', 'usuario' => 'prueba', 'negocioId' => '13', 'negocio' => 'PRUEBA', 'negocioCodigo' => '01',
                'admin' => 'f', 'control' => str_repeat('0', 180), 'fechaUsuario' => date('Y-m-d'), 'fechaMin' => date('Y-m-d'), 'fechaMax' => date('Y-m-d'),
                'cajeroInvitado' => false, 'menuNivel0' => [], 'menuNivel1' => [], 'menuNivel2' => [], 'menuNivel3' => [], 'key' => md5('25'.'230916'.'13'),
            ]));
            $r = $this->pedir($ruta, ['ci_session_diamond' => $id]);
            $avisado = (SesionCi::decodificar((string) file_get_contents($this->carpeta.DIRECTORY_SEPARATOR.'ci_session_diamond'.$id)) ?? [])['dl_aviso_pendiente'][1] ?? '';
            if ($r->getStatusCode() !== 403 && ! ($r->headers->has('Refresh') && $avisado !== '')) {
                $abiertas[$uri] = $r->getStatusCode().' '.$r->headers->get('Refresh').' '.$avisado;
            }
        }
        $this->assertSame([], $abiertas);
    }
}
