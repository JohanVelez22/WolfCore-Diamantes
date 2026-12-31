<?php

namespace Tests\Feature\Dashboard;

use App\Services\Dashboard\CifrasTableroService;
use App\Services\Dashboard\PanelService;
use App\Services\Movimientos\CuentasSedesService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Configuracion;
use Illuminate\Testing\TestResponse;
use Mockery\MockInterface;
use stdClass;
use Tests\TestCase;

/**
 * Tablero (docs/modulos/1-dashboard.md) sin base de datos: qué bloques ve cada permiso y cómo se suman las
 * cifras. Las consultas SQL se comparan contra CodeIgniter en tests/Paridad/casos/1-dashboard.php.
 */
class DashboardTest extends TestCase
{
    private string $carpeta;

    /** @var array<string, list<array<int, mixed>>> llamadas recibidas por el servicio de cifras falso */
    private array $llamadas = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->carpeta = sys_get_temp_dir().DIRECTORY_SEPARATOR.'wolfcore_dashboard_'.bin2hex(random_bytes(4));
        mkdir($this->carpeta);
        config([
            'wolfcore.sesion.ruta' => $this->carpeta,
            'wolfcore.url_base' => 'http://wolfcore.test/',
            'funciones.funciones.negocio_solo_consulta' => false,
        ]);
        $this->app->instance(Configuracion::class, new class extends Configuracion
        {
            public function todos(): array
            {
                return [];
            }
        });
        $this->falsearCifras();
        $this->falsearPanel(factura: 'f', remates: 0);
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->carpeta.DIRECTORY_SEPARATOR.'*') ?: []);
        rmdir($this->carpeta);
        parent::tearDown();
    }

    public function test_estadisticas_sin_ajax_ni_json_es_404_como_show_404(): void
    {
        $this->conSesion([58])->get('/dashboard/estadisticas')
            ->assertStatus(404)
            ->assertSee('404 Page Not Found');
    }

    public function test_estadisticas_por_post_es_404_porque_la_ruta_es_solo_get(): void
    {
        $token = str_repeat('c', 32);
        $this->conSesion([58], ['csrf_diamond' => $token])
            ->post('/dashboard/estadisticas', ['csrf_diamond' => $token], ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertStatus(404);
    }

    public function test_sin_permisos_todos_los_bloques_van_en_null(): void
    {
        $json = $this->estadisticas([]);

        $this->assertTrue($json['ok']);
        $this->assertNull($json['cartera']);
        $this->assertNull($json['almacen']);
        $this->assertNull($json['caja']);
        $this->assertSame(['vencimientos' => null, 'cartera_tipo' => null, 'caja_dia' => null, 'operaciones' => null], $json['graficos']);
        $this->assertSame([], $this->llamadas);
    }

    public function test_cartera_suma_los_tipos_permitidos_y_llena_las_semanas_sin_vencimientos(): void
    {
        // 52 = consulta de normales (tipo 1), 10 = renovación de mayores (tipo 3); vehículos (4) sin permiso
        $json = $this->estadisticas([52, 10], '2026-12-21');

        $this->assertSame([1, 3], $this->llamadas['cartera'][0][1]);
        $this->assertSame(['2026-12-21', '2026-12-27'], array_slice($this->llamadas['cartera'][0], 2));
        $this->assertSame(['vigentes' => 15, 'capital' => 1500000, 'por_vencer' => 3, 'por_vencer_valor' => 300000, 'vencidos' => 2,
            'vencidos_valor' => 200000, 'en_remate' => 1, 'dias' => 7], $json['cartera']);
        $this->assertSame([['tipo' => 'Normal', 'contratos' => 10, 'capital' => 1000000],
            ['tipo' => 'Mayores', 'contratos' => 5, 'capital' => 500000]], $json['graficos']['cartera_tipo']);
        $this->assertCount(6, $json['graficos']['vencimientos']);
        $this->assertSame(['desde' => '2026-12-21', 'cantidad' => 0, 'valor' => 0], $json['graficos']['vencimientos'][0]);
        $this->assertSame(['desde' => '2026-12-28', 'cantidad' => 4, 'valor' => 400000], $json['graficos']['vencimientos'][1]);
        $this->assertNull($json['caja']);
    }

    public function test_caja_sin_permiso_5_suma_solo_menores_y_agrupa_las_operaciones(): void
    {
        $json = $this->estadisticas([58], '2026-12-03');

        $this->assertSame(['2026-12-01', '2026-12-03', true], array_slice($this->llamadas['cajaMes'][0], 1));
        $caja = $json['caja'];
        $this->assertSame(70000, $caja['ingresos_hoy']);
        $this->assertSame(120000, $caja['egresos_hoy']);
        $this->assertSame(170000, $caja['ingresos_mes']);
        $this->assertSame(['n' => 3, 'valor' => 120000], $caja['recibidos']);
        $this->assertSame(['n' => 2, 'valor' => 100000], $caja['renovaciones']);
        $this->assertSame(['n' => 1, 'valor' => 70000], $caja['retroventas']);
        $this->assertSame(987654, $caja['saldo']);
        $this->assertSame(['2026-12-01', '2026-12-02', '2026-12-03'], array_column($json['graficos']['caja_dia'], 'fecha'));
        $this->assertSame(['fecha' => '2026-12-02', 'ingresos' => 0, 'egresos' => 0], $json['graficos']['caja_dia'][1]);
        $this->assertSame('Contratos nuevos', $json['graficos']['operaciones'][0]['nombre']);
        $this->assertNull($json['cartera']);
    }

    public function test_caja_con_permiso_5_incluye_todos_los_tipos(): void
    {
        $this->estadisticas([58, 5], '2026-12-03');

        $this->assertFalse($this->llamadas['cajaMes'][0][3]);
    }

    public function test_fecha_de_trabajo_invalida_usa_hoy(): void
    {
        $json = $this->estadisticas([], 'no-es-fecha');

        $this->assertSame(date('Y-m-d'), $json['fecha']);
    }

    public function test_pagina_muestra_solo_las_secciones_permitidas_y_el_aviso_de_remate(): void
    {
        $this->falsearPanel(factura: 'f', remates: 3);

        $this->conSesion([58, 29])->get('/dashboard')
            ->assertOk()
            ->assertSee('id="sec-caja"', false)
            ->assertDontSee('id="sec-cartera"', false)
            ->assertDontSee('id="sec-almacen"', false)
            ->assertSee('3 contrato(s) en proceso de remate sin decisión')
            ->assertDontSee('Progreso de deudas entre negocios')
            ->assertSee('Punto 01 &lt;X&gt;', false);
    }

    /** WCD-NOT-002: la ventana sale al entrar, una sola vez por sede, y ofrece la operación solo a quien puede hacerla. */
    public function test_ventana_de_deudas_entre_sedes_sale_una_vez(): void
    {
        $this->falsearPanel(factura: 'f', remates: 0);
        $this->falsearSedes(urgente: true);

        $this->conSesion([150, 151])->get('/dashboard')->assertOk()->assertSee('id="wc-sedes"', false)
            ->assertSee('Tiene $80.000 que NO son de esta sucursal')->assertSee('Registrar entrega')->assertDontSee('Otras sucursales');
        $this->get('/dashboard')->assertOk()->assertDontSee('id="wc-sedes"', false)->assertSee('Tiene $80.000 que NO son de esta sucursal');
    }

    /** WCD-NOT-003 (R-024): pasado el día de entrega, la ventana sale cada vez que se abre el Panel. */
    public function test_ventana_insiste_si_el_dinero_esta_atrasado(): void
    {
        $this->falsearPanel(factura: 'f', remates: 0);
        $this->falsearSedes(urgente: true, atrasado: true);

        $this->conSesion([150, 151])->get('/dashboard')->assertOk()->assertSee('id="wc-sedes"', false)->assertSee('wc-sedes-atrasado', false);
        $this->get('/dashboard')->assertOk()->assertSee('id="wc-sedes"', false);
    }

    public function test_ventana_vuelve_a_salir_al_dia_siguiente_con_la_sesion_abierta(): void
    {
        $this->falsearPanel(factura: 'f', remates: 0);
        $this->falsearSedes(urgente: true);

        $this->conSesion([150])->get('/dashboard')->assertSee('id="wc-sedes"', false);
        $sesion = $this->carpeta.DIRECTORY_SEPARATOR.'ci_session_diamond'.str_repeat('7', 32);
        file_put_contents($sesion, str_replace('"'.date('Y-m-d').':13"', '"2026-01-01:13"', (string) file_get_contents($sesion)));
        $this->get('/dashboard')->assertSee('id="wc-sedes"', false);
    }

    public function test_ventana_de_deudas_segun_el_permiso(): void
    {
        $this->falsearPanel(factura: 'f', remates: 0);
        $this->falsearSedes(urgente: true);

        $this->conSesion([58])->get('/dashboard')->assertOk()->assertDontSee('id="wc-sedes"', false)->assertDontSee('$80.000');
        $this->conSesion([150])->get('/dashboard')->assertSee('Ver detalle')->assertDontSee('Registrar entrega');
        // El 152 ve además lo de otras sedes, sin repetir lo de la suya
        $this->conSesion([150, 152])->get('/dashboard')->assertSee('Otras sucursales')
            ->assertSee('D04 tiene $50.000 de D07')->assertSee('Lleva 5 días sin entregarlo.');
    }

    public function test_ventana_no_sale_si_solo_falta_que_otra_sede_confirme(): void
    {
        $this->falsearPanel(factura: 'f', remates: 0);
        $this->falsearSedes(urgente: false);

        $this->conSesion([150])->get('/dashboard')->assertOk()->assertDontSee('id="wc-sedes"', false);
    }

    /** Los recordatorios de Mekano son otro aviso: no abren la ventana de sucursales. */
    public function test_ventana_no_sale_por_avisos_de_mekano(): void
    {
        $this->falsearPanel(factura: 'f', remates: 0, mekano: true);

        $this->conSesion([131, 150])->get('/dashboard')->assertOk()->assertSee('Nota pendiente en Mekano')->assertDontSee('id="wc-sedes"', false);
    }

    private function falsearSedes(bool $urgente, bool $atrasado = false): void
    {
        $this->mock(CuentasSedesService::class, function (MockInterface $m) use ($urgente, $atrasado): void {
            $m->shouldReceive('avisos')->with(13)->andReturn([['clave' => $urgente ? 'entregar' : 'sale', 'texto' => 'Tiene $80.000 que NO son de esta sucursal', 'detalle' => '1 prórroga',
                'url' => 'http://wolfcore.test/cuentas_sedes?ver=entregar', 'icono' => 'fa-truck', 'urgente' => $urgente, 'atrasado' => $atrasado]]);
            $m->shouldReceive('demorados')->with(13)->andReturn([['texto' => 'D04 tiene $50.000 de D07', 'detalle' => 'Lleva 5 días sin entregarlo.', 'url' => '', 'atrasado' => true]]);
        });
    }

    public function test_pagina_con_facturacion_muestra_resoluciones_y_deudas(): void
    {
        $this->falsearPanel(factura: 't', remates: 0);

        $this->conSesion([])->get('/dashboard')
            ->assertOk()
            ->assertSee('Sobrecostos y renovaciones')
            ->assertSee('Sin resolución activa')
            ->assertSee('Progreso de deudas entre negocios')
            ->assertSee('$1.250.000', false)
            ->assertDontSee('en proceso de remate');
    }

    public function test_sin_la_cookie_sale_el_diseno_actual_igual_que_codeigniter(): void
    {
        $this->conSesion([58], [], ['menuNivel1' => $this->menu(['compras'])])->get('/dashboard')
            ->assertOk()
            ->assertSee('id="sec-caja"', false)
            ->assertSee('<body class="offsidebar-open" id="bodyDiamond">', false)
            ->assertDontSee('wc-tablero', false)
            ->assertDontSee('wc-barra-movil', false)
            ->assertSee('<span class="dl-buscar-texto">Buscar…</span>', false)
            ->assertDontSee('wc-ai-abrir', false)
            ->assertDontSee('wc-confirmar', false)
            ->assertDontSee('id="wc-pref"', false);
    }

    public function test_diseno_nuevo_conserva_los_ids_de_las_cifras_y_los_permisos(): void
    {
        $this->falsearPanel(factura: 'f', remates: 3);

        $this->conSesion([58, 29], ['wc_interfaz' => 'nueva'], ['menuNivel1' => $this->menu(['compras', 'operaciones_diarias'])])
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('<body class="offsidebar-open wc-nueva" id="bodyDiamond">', false)
            ->assertSee('wc-tablero', false)
            ->assertSee('id="kpi-saldo"', false)
            ->assertSee('id="kpi-ingresoshoy"', false)
            ->assertSee('id="graf-caja"', false)
            ->assertSee('Buscar cliente, contrato o pantalla…', false)
            ->assertSee('id="wc-ai-abrir"', false)
            ->assertSee('id="wc-ai-flota"', false)
            // WCD-UX-045: la fecha del menú del usuario en español, no con el reloj en inglés de la plantilla
            ->assertSee('data-wc-ahora', false)
            ->assertDontSee('data-now=', false)
            // Sin permisos de cartera ni almacén: esas cifras no aparecen
            ->assertDontSee('id="kpi-vigentes"', false)
            ->assertDontSee('id="kpi-venta"', false)
            ->assertDontSee('id="graf-vencimientos"', false)
            ->assertSee('3 contrato(s) en proceso de remate sin decisión')
            ->assertSee('Volver al diseño anterior')
            ->assertSee('wc-barra-movil', false)
            ->assertSee('<span>Caja</span>', false)
            ->assertSee('<span>Nuevo</span>', false)
            // WCD-UX-005 y WCD-UX-008: panel «Ver» y confirmación con resumen de contratos y renovaciones
            ->assertSee('id="wc-pref"', false)
            ->assertSee('Confirmar y crear contrato', false)
            ->assertSee('Confirmar renovación', false);
    }

    public function test_accesos_frecuentes_salen_solo_del_menu_del_perfil(): void
    {
        $respuesta = $this->conSesion([], ['wc_interfaz' => 'nueva'], ['menuNivel1' => $this->menu(['consulta_clientes', 'indicadores'])])
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('href="http://wolfcore.test/consulta_clientes"', false)
            ->assertSee('href="http://wolfcore.test/indicadores"', false)
            ->assertDontSee('Contrato nuevo')
            // La barra del celular no ofrece Caja sin el Informe de Caja en el menú
            ->assertDontSee('<span>Caja</span>', false);
        $this->assertStringNotContainsString('id="kpi-saldo"', (string) $respuesta->getContent());
        // Solo los dos accesos del menú del perfil (la hoja "Accesos" de la barra sigue igual que en CodeIgniter)
        $this->assertSame(2, substr_count((string) $respuesta->getContent(), 'class="wc-acceso"'));
    }

    public function test_diseno_nuevo_apagado_por_configuracion_ignora_la_cookie(): void
    {
        config(['wolfcore.interfaz_nueva' => false]);

        $this->conSesion([58], ['wc_interfaz' => 'nueva'])->get('/dashboard')
            ->assertOk()
            ->assertSee('id="sec-caja"', false)
            ->assertSee('data-now=', false)
            ->assertDontSee('wc-tablero', false);
    }

    public function test_activar_y_quitar_la_vista_previa_pone_y_borra_la_cookie(): void
    {
        $activar = $this->conSesion([])->get('/interfaz_nueva')->assertRedirect('http://wolfcore.test/dashboard');
        $this->assertMatchesRegularExpression('/^wc_interfaz=nueva; expires=/', (string) $this->cookieDe($activar, 'wc_interfaz'));

        $quitar = $this->conSesion([])->get('/interfaz_actual')->assertRedirect('http://wolfcore.test/dashboard');
        $this->assertStringContainsString('wc_interfaz=deleted', (string) $this->cookieDe($quitar, 'wc_interfaz'));
    }

    public function test_diseno_inicial_nuevo_no_ofrece_volver_y_el_de_siempre_dura_hasta_cerrar(): void
    {
        config(['wolfcore.interfaz_inicial' => 'nueva']);

        $this->conSesion([58])->get('/dashboard')->assertOk()->assertSee('wc-tablero', false)->assertDontSee('Volver al diseño anterior');

        // Un navegador que guardó el diseño anterior también abre con el nuevo
        $this->conSesion([58], ['wc_interfaz' => 'anterior'])->get('/dashboard')->assertOk()->assertSee('wc-tablero', false);

        $quitar = $this->conSesion([])->get('/interfaz_actual')->assertRedirect('http://wolfcore.test/dashboard');
        $cookie = (string) $this->cookieDe($quitar, 'wc_interfaz');
        $this->assertStringStartsWith('wc_interfaz=actual;', $cookie);
        $this->assertStringNotContainsString('expires', $cookie);

        $this->conSesion([58], ['wc_interfaz' => 'actual'])->get('/dashboard')->assertOk()->assertDontSee('wc-tablero', false);
    }

    public function test_vista_previa_sin_sesion_no_pone_la_cookie(): void
    {
        $respuesta = $this->get('/interfaz_nueva');

        $this->assertNull($this->cookieDe($respuesta, 'wc_interfaz'));
    }

    /**
     * Opciones de menú con enlace, como las deja C_Login::adquirirMenu en la sesión.
     *
     * @param  list<string>  $rutas
     * @return list<stdClass>
     */
    private function menu(array $rutas): array
    {
        return array_map(function (string $ruta): stdClass {
            $nodo = new stdClass;
            $nodo->menu_id = 1000;
            $nodo->menu_id_padre = 999;
            $nodo->menu_link = 't';
            $nodo->menu_referencia = $ruta;
            $nodo->menu_nombre = $ruta;

            return $nodo;
        }, $rutas);
    }

    private function cookieDe(TestResponse $respuesta, string $nombre): ?string
    {
        foreach ($respuesta->headers->all('set-cookie') as $linea) {
            if (str_starts_with($linea, $nombre.'=')) {
                return $linea;
            }
        }

        return null;
    }

    /**
     * @param  list<int>  $permisos
     * @return array<string, mixed>
     */
    private function estadisticas(array $permisos, ?string $fecha = null): array
    {
        $extra = $fecha !== null ? ['fechaUsuario' => $fecha] : [];
        $respuesta = $this->conSesion($permisos, [], $extra)
            ->get('/dashboard/estadisticas', ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->assertHeader('Content-Type', 'application/json; charset=UTF-8');
        $this->assertStringContainsString('no-store', (string) $respuesta->headers->get('Cache-Control'));

        return json_decode((string) $respuesta->getContent(), true);
    }

    /**
     * Sesión de CodeIgniter con los permisos dados (posiciones de la cadena de control).
     *
     * @param  list<int>  $permisos
     * @param  array<string, string>  $cookies
     * @param  array<string, mixed>  $extra
     */
    private function conSesion(array $permisos, array $cookies = [], array $extra = []): static
    {
        $control = str_repeat('0', 160);
        foreach ($permisos as $p) {
            $control[$p - 1] = '1';
        }
        $id = str_repeat('7', 32);
        $datos = array_merge([
            '__ci_last_regenerate' => time(),
            'usuarioId' => '25', 'usuario' => 'prueba', 'negocioId' => '13', 'negocio' => 'NEGOCIO PRUEBA',
            'negocioCodigo' => '01', 'admin' => 'f', 'control' => $control, 'fechaUsuario' => date('Y-m-d'),
            'fechaMin' => date('Y-m-d'), 'fechaMax' => date('Y-m-d'), 'cajeroInvitado' => false,
            'menuNivel0' => [], 'menuNivel1' => [], 'menuNivel2' => [], 'menuNivel3' => [],
            'key' => md5('25'.'230916'.'13'),
        ], $extra);
        file_put_contents($this->carpeta.DIRECTORY_SEPARATOR.'ci_session_diamond'.$id, SesionCi::codificar($datos));

        return $this->withUnencryptedCookies(['ci_session_diamond' => $id] + $cookies);
    }

    /** Servicio de cifras con filas fijas, como las devuelve ConsultaCi (todo texto). */
    private function falsearCifras(): void
    {
        $llamadas = &$this->llamadas;
        $this->app->instance(CifrasTableroService::class, new class($llamadas) extends CifrasTableroService
        {
            public function __construct(private array &$llamadas) {}

            public function cartera(int $negocio, array $tipos, string $fecha, string $hasta): array
            {
                $this->llamadas['cartera'][] = [$negocio, $tipos, $fecha, $hasta];

                return [
                    (object) ['tipo' => '1', 'vigentes' => '10', 'capital' => '1000000', 'por_vencer' => '2', 'por_vencer_valor' => '200000', 'vencidos' => '1', 'vencidos_valor' => '100000', 'en_remate' => '1'],
                    (object) ['tipo' => '3', 'vigentes' => '5', 'capital' => '500000', 'por_vencer' => '1', 'por_vencer_valor' => '100000', 'vencidos' => '1', 'vencidos_valor' => '100000', 'en_remate' => '0'],
                ];
            }

            public function vencimientosPorSemana(int $negocio, array $tipos, string $fecha, int $semanas): array
            {
                return [(object) ['semana' => '1', 'cantidad' => '4', 'valor' => '400000'], (object) ['semana' => '9', 'cantidad' => '1', 'valor' => '1']];
            }

            public function almacen(int $negocio, array $tipos): stdClass
            {
                return (object) ['para_venta' => '0', 'para_venta_valor' => '0', 'separados' => '0', 'separados_saldo' => '0'];
            }

            public function cajaMes(int $negocio, string $desde, string $fecha, bool $soloNormales): array
            {
                $this->llamadas['cajaMes'][] = [$negocio, $desde, $fecha, $soloNormales];

                return [
                    (object) ['operacion' => '3', 'hoy' => 'f', 'cantidad' => '2', 'ingresos' => '100000', 'egresos' => '0'],
                    (object) ['operacion' => '0', 'hoy' => 't', 'cantidad' => '1', 'ingresos' => '70000', 'egresos' => '0'],
                    (object) ['operacion' => '21', 'hoy' => 't', 'cantidad' => '3', 'ingresos' => '0', 'egresos' => '120000'],
                ];
            }

            public function cajaPorDia(int $negocio, string $desde, string $fecha, bool $soloNormales): array
            {
                return [(object) ['fecha' => '2026-12-01', 'ingresos' => '100000', 'egresos' => '0'], (object) ['fecha' => '2026-12-03', 'ingresos' => '70000', 'egresos' => '120000']];
            }

            public function saldoCaja(int $negocio, string $fecha): float
            {
                return 987654.0;
            }
        });
    }

    private function falsearPanel(string $factura, int $remates, bool $mekano = false): void
    {
        $this->app->instance(PanelService::class, new class($factura, $remates, $mekano) extends PanelService
        {
            public function __construct(private string $factura, private int $remates, private bool $mekano) {}

            public function datosNegocio(int $negocioId): ?stdClass
            {
                return (object) ['nombre' => 'NEGOCIO PRUEBA', 'codigo' => '01 <X>', 'factura' => $this->factura, 'propietario' => 'Dueño',
                    'sobrecosto' => '10', 'plazo' => '4', 'consecutivo' => 'f', 'regimen' => 'Común', 'nit' => '900'];
            }

            public function datosResolucion(int $negocioId, string $tipo): ?stdClass
            {
                return null;
            }

            public function deudasPorGrupo(int $negocioId): array
            {
                return [(object) ['grupo_id' => '7', 'negocio_actual' => '01-A', 'contraparte' => '02-B', 'etapa_1' => '1250000', 'etapa_2' => '0', 'etapa_3' => '0', 'etapa_4' => '0']];
            }

            public function rematesSinDecision(int $negocioId): int
            {
                return $this->remates;
            }

            public function mekanoDisponible(): bool
            {
                return $this->mekano;
            }

            public function recordatoriosMekano(int $negocioId, string $fecha, int $dia): array
            {
                return [['clave' => 'notas_credito', 'texto' => 'Nota pendiente en Mekano', 'detalle' => '1 nota', 'urgente' => true]];
            }
        });
    }
}
