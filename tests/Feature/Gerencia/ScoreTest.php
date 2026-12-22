<?php

namespace Tests\Feature\Gerencia;

use App\Services\Gerencia\ScoreService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Configuracion;
use Tests\TestCase;

/**
 * Gerencia › Score de Clientes (docs/modulos/1-score.md): permisos (115 y los del chip), filtros del ranking y textos del
 * chip. El HTML y el JSON se comparan contra CodeIgniter en tests/Paridad/casos/1-score.php.
 */
class ScoreTest extends TestCase
{
    private string $carpeta;

    /** @var list<array<int, mixed>> */
    public array $consultas = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->carpeta = sys_get_temp_dir().DIRECTORY_SEPARATOR.'wolfcore_score_'.bin2hex(random_bytes(4));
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
        $this->app->instance(ScoreService::class, new class($this) extends ScoreService
        {
            public function __construct(private ScoreTest $prueba) {}

            public function lista(int $negocio, array $f, int $limite = 100): array
            {
                $this->prueba->consultas[] = [$negocio, $f, $limite];

                return ['filas' => [], 'total' => 0];
            }

            public function cliente(int $negocio, string $cedula, int $personaId, string $fecha): ?\stdClass
            {
                $this->prueba->consultas[] = [$negocio, $cedula, $personaId, $fecha];

                return (object) ['persona_id' => 9, 'cedula' => '123', 'cliente' => 'ANA', 'score' => '870', 'segmento' => 'MINIMO', 'contratos' => '4',
                    'retiros_tiempo' => '3', 'retiros_tarde' => '0', 'perdidos' => '0', 'vigentes' => '1', 'vencidos' => '0', 'prorrogas' => '2',
                    'capital' => '1500000', 'calculado' => '2026-12-21 10:00'];
            }
        });
    }

    public function test_ranking_exige_115_y_el_chip_acepta_pantallas_de_consulta(): void
    {
        $ajax = ['X-Requested-With' => 'XMLHttpRequest'];
        $this->conSesion([52])->get('/score_clientes')->assertOk()->assertHeader('Refresh', '0;url=http://wolfcore.test/dashboard');
        $this->conSesion([52])->withHeaders($ajax)->get('/score_lista')->assertForbidden();
        $this->conSesion([60])->withHeaders($ajax)->get('/score_cliente?cedula=123')->assertForbidden();
        $this->conSesion([52])->withHeaders($ajax)->get('/score_cliente?cedula='.rawurlencode('12 3<x>'))->assertOk()
            ->assertJsonPath('texto', 'Score 870 · Riesgo mínimo')
            ->assertJsonPath('detalle', '4 contratos: 3 retirados a tiempo, 0 tarde, 0 perdidos, 1 vigentes (0 vencidos), 2 prórrogas. Capital histórico $ 1.500.000. Calculado: 2026-12-21 10:00.');
        $this->assertSame([[13, '123x', 0, '2026-12-21']], $this->consultas);
    }

    public function test_filtros_del_ranking_normalizados(): void
    {
        $this->conSesion([115])->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->get('/score_lista?segmento=alto&q='.rawurlencode('  ana  ').'&min_contratos=5000&orden=capital&pagina=-2')->assertOk()
            ->assertJsonPath('por_pagina', 100);
        $this->assertSame([[13, ['segmento' => 'ALTO', 'q' => 'ana', 'min_contratos' => 1000, 'orden' => 'capital', 'pagina' => 1], 100]], $this->consultas);
    }

    public function test_chip_sin_cedula_responde_400(): void
    {
        $this->conSesion([115])->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->get('/score_cliente')
            ->assertStatus(400)->assertExactJson(['ok' => false, 'mensaje' => 'Falta la cédula.']);
    }

    /** @param  list<int>  $permisos */
    private function conSesion(array $permisos): static
    {
        $control = str_repeat('0', 140);
        foreach ($permisos as $p) {
            $control[$p - 1] = '1';
        }
        $datos = [
            '__ci_last_regenerate' => time(),
            'usuarioId' => '25', 'usuario' => 'prueba', 'negocioId' => '13', 'negocio' => 'NEGOCIO PRUEBA',
            'negocioPropietario' => 'NEGOCIO PRUEBA', 'negocioNit' => '900', 'negocioDireccion' => 'Calle 1', 'negocioTelefono' => '1',
            'negocioCodigo' => '01', 'admin' => 'f', 'mayor' => 0, 'control' => $control, 'fechaUsuario' => '2026-12-21',
            'fechaMin' => '2026-12-21', 'fechaMax' => '2026-12-21', 'cajeroInvitado' => false,
            'menuNivel0' => [], 'menuNivel1' => [], 'menuNivel2' => [], 'menuNivel3' => [],
            'key' => md5('25'.'230916'.'13'),
        ];
        file_put_contents($this->carpeta.DIRECTORY_SEPARATOR.'ci_session_diamond'.str_repeat('7', 32), SesionCi::codificar($datos));

        return $this->withUnencryptedCookies(['ci_session_diamond' => str_repeat('7', 32)]);
    }
}
