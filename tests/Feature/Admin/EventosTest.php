<?php

namespace Tests\Feature\Admin;

use App\Services\Admin\EventosService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Configuracion;
use Tests\TestCase;

/**
 * Administración › Eventos (docs/modulos/1-eventos.md): permiso 84, filtros saneados, cursor "antes", página y caída
 * de la línea de tiempo sin contrato. El HTML se compara con CodeIgniter en tests/Paridad/casos/1-eventos.php.
 */
class EventosTest extends TestCase
{
    private string $carpeta;

    /** @var list<array<int, mixed>> */
    public array $consultas = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->carpeta = sys_get_temp_dir().DIRECTORY_SEPARATOR.'wolfcore_eventos_'.bin2hex(random_bytes(4));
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
        $this->app->instance(EventosService::class, new class($this) extends EventosService
        {
            public function __construct(private EventosTest $prueba) {}

            public function listarOperaciones(int $idNegocio, array $filtros = [], int $limite = 100, ?string $antes = null): array
            {
                $this->prueba->consultas[] = ['operaciones', $idNegocio, $filtros, $limite, $antes];

                return ['eventos' => [], 'haySiguiente' => false, 'siguiente' => null];
            }

            public function listarEventos(int $idNegocio, array $filtros = [], int $limite = 500, int $desde = 0): array
            {
                $this->prueba->consultas[] = ['detalle', $idNegocio, $filtros, $limite, $desde];

                return [];
            }

            public function listarUsuariosEventos(): array
            {
                return [];
            }

            public function listarTablasEventos(): array
            {
                return ['compra'];
            }

            public function catalogosEventos(array $eventos = []): array
            {
                return [];
            }
        });
    }

    public function test_exige_el_permiso_84(): void
    {
        $this->conSesion([60])->get('/eventos')->assertOk()->assertHeader('Refresh', '0;url=http://wolfcore.test/dashboard');
        $this->assertSame([], $this->consultas);
    }

    public function test_sistema_de_diseno_exige_el_permiso_84(): void
    {
        $this->conSesion([60])->get('/sistema_diseno')->assertOk()->assertHeader('Refresh', '0;url=http://wolfcore.test/dashboard');
        $this->conSesion([84])->get('/sistema_diseno')->assertOk()->assertSee('Sistema de diseño');
    }

    public function test_filtros_invalidos_se_descartan_y_linea_sin_contrato_vuelve_a_operaciones(): void
    {
        $this->conSesion([84])->get('/eventos?vista=linea&fecha_inicio=2026-02-31&fecha_fin=2026-11-30&usuario=x&tabla=Compra;&operacion=BORRAR'
            .'&contrato=1234567890&antes='.rawurlencode("2026-11-01' or 1=1"))->assertOk();
        $vacios = ['fechaInicio' => '', 'fechaFin' => '2026-11-30', 'usuario' => '', 'tabla' => '', 'operacion' => '', 'contrato' => ''];
        $this->assertSame([['operaciones', 13, $vacios, 100, null]], $this->consultas);
    }

    public function test_cursor_valido_y_pagina_del_detalle(): void
    {
        $this->conSesion([84])->get('/eventos?usuario=0&operacion=EVENTO&antes='.rawurlencode('2026-11-04 21:17:46.951031-05'))->assertOk();
        $this->conSesion([84])->get('/eventos?vista=detalle&pagina=3&tabla=prorroga')->assertOk();
        $this->assertSame('2026-11-04 21:17:46.951031-05', $this->consultas[0][4]);
        $this->assertSame(['0', 'EVENTO'], [$this->consultas[0][2]['usuario'], $this->consultas[0][2]['operacion']]);
        $this->assertSame(['detalle', 13, 500, 1000], [$this->consultas[1][0], $this->consultas[1][1], $this->consultas[1][3], $this->consultas[1][4]]);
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
