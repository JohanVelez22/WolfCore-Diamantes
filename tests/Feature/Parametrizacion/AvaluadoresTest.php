<?php

namespace Tests\Feature\Parametrizacion;

use App\Services\Parametrizacion\AvaluadoresService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Configuracion;
use App\Support\ContextoAuditoria;
use Illuminate\Database\Connection;
use Illuminate\Database\Events\ConnectionEstablished;
use Illuminate\Http\Request;
use Mockery;
use Tests\TestCase;

/**
 * Avaluadores (docs/modulos/3-avaluadores.md): qué se escribe, cuándo no se escribe nada y la alerta que
 * queda para la pantalla siguiente; además, el contexto de auditoría que Laravel fija en la conexión. El HTML y
 * lo escrito en la base se comparan contra CodeIgniter en tests/Paridad/casos/3-avaluadores.php.
 */
class AvaluadoresTest extends TestCase
{
    private string $carpeta;

    protected function setUp(): void
    {
        parent::setUp();
        $this->carpeta = sys_get_temp_dir().DIRECTORY_SEPARATOR.'wolfcore_avaluadores_'.bin2hex(random_bytes(4));
        mkdir($this->carpeta);
        config(['wolfcore.sesion.ruta' => $this->carpeta, 'wolfcore.url_base' => 'http://wolfcore.test/']);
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

    public function test_crear_guarda_el_avaluador_activo_con_nombre_y_apellidos(): void
    {
        $falso = $this->falso();
        $this->conSesion([77])->post('/crear_avaluador', ['csrf_diamond' => 'ficha', 'negocioAvaluador' => '13', 'nombresAvaluador' => 'ANA',
            'apellidosAvaluador' => 'ROJAS', 'telefonoAvaluador' => '300', 'direccionAvaluador' => 'CALLE 1'])
            ->assertOk()->assertHeader('Refresh', '0;url=http://wolfcore.test/avaluadores');
        $this->assertSame([['fk_negocio' => '13', 'avaluador_nombre' => 'ANA ROJAS', 'avaluador_direccion' => 'CALLE 1',
            'avaluador_telefono' => '300', 'avaluador_estado' => 'true']], $falso->creados);
        $this->assertStringContainsString('avaluador_guardado();', $this->archivoSesion());
    }

    public function test_campo_vacio_o_solo_espacios_no_escribe_y_deja_la_alerta_de_error(): void
    {
        $falso = $this->falso();
        $this->conSesion([77])->post('/crear_avaluador', ['csrf_diamond' => 'ficha', 'negocioAvaluador' => '13', 'nombresAvaluador' => 'ANA',
            'apellidosAvaluador' => '  ', 'telefonoAvaluador' => '300', 'direccionAvaluador' => 'CALLE 1'])->assertOk();
        $this->assertStringContainsString('avaluador_error();', $this->archivoSesion());
        $this->conSesion([77])->post('/actualizar_avaluador', ['csrf_diamond' => 'ficha', 'idAvaluador' => '5'])->assertOk();
        $this->assertStringContainsString('usuario_error();', $this->archivoSesion());
        $this->assertSame([], $falso->creados);
        $this->assertSame([], $falso->actualizados);
    }

    public function test_el_listado_muestra_telefono_y_direccion_bajo_su_titulo(): void
    {
        $this->falso();
        config(['funciones.funciones.negocio_solo_consulta' => false]);
        $html = $this->conSesion([77])->get('/avaluadores')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('#<th>Teléfono</th>\s*<th>Dirección</th>#u', $html);
        $this->assertMatchesRegularExpression('#>3001112233</td>\s*<td[^>]*>CALLE 9</td>#', $html);
    }

    public function test_habilitar_y_deshabilitar_solo_por_post_con_id_numerico(): void
    {
        $falso = $this->falso();
        $this->conSesion([77])->get('/deshabilitar_avaluador?idAvaluador=5')->assertOk()->assertHeader('Refresh', '0;url=http://wolfcore.test/avaluadores');
        $this->conSesion([77])->post('/habilitar_avaluador', ['csrf_diamond' => 'ficha', 'idAvaluador' => '5 OR 1=1'])->assertOk();
        $this->assertSame([], $falso->actualizados);
        $this->conSesion([77])->post('/deshabilitar_avaluador', ['csrf_diamond' => 'ficha', 'idAvaluador' => '5'])->assertOk();
        $this->assertSame([['avaluador_id' => 5, 'avaluador_estado' => 'false']], $falso->actualizados);
        $this->assertStringContainsString('usuario_inactivo();', $this->archivoSesion());
    }

    public function test_sin_permiso_77_no_escribe(): void
    {
        $falso = $this->falso();
        $this->conSesion([3])->post('/deshabilitar_avaluador', ['csrf_diamond' => 'ficha', 'idAvaluador' => '5'])
            ->assertOk()->assertHeader('Refresh', '0;url=http://wolfcore.test/dashboard');
        $this->assertSame([], $falso->actualizados);
    }

    public function test_la_conexion_lleva_usuario_negocio_ip_y_ruta_para_la_auditoria(): void
    {
        $sesion = Mockery::mock(SesionCi::class);
        $sesion->shouldReceive('get')->with('usuarioId', '')->andReturn('25');
        $sesion->shouldReceive('get')->with('negocioId', '')->andReturn('13');
        $this->app->instance(SesionCi::class, $sesion);
        $this->app->instance('request', Request::create('/crear_avaluador', 'POST', [], [], [], ['REMOTE_ADDR' => '10.0.0.5']));
        $conexion = Mockery::mock(Connection::class);
        $conexion->shouldReceive('getName')->andReturn('pgsql');
        $conexion->shouldReceive('getDriverName')->andReturn('pgsql');
        $conexion->shouldReceive('select')->once()->withArgs(function (string $sql, array $valores): bool {
            return str_contains($sql, "set_config('diamond.usuario_id'") && $valores[0] === '25' && $valores[1] === '13'
                && $valores[2] === '10.0.0.5' && preg_match('/^[0-9a-f]{16}$/', $valores[3]) === 1 && $valores[4] === 'crear_avaluador';
        })->andReturn([]);

        (new ContextoAuditoria)->handle(new ConnectionEstablished($conexion));
    }

    private function falso(): AvaluadoresService
    {
        $falso = new class extends AvaluadoresService
        {
            /** @var list<array<string, mixed>> */
            public array $creados = [];

            /** @var list<array<string, mixed>> */
            public array $actualizados = [];

            public function avaluadores(mixed $negocio): ?array
            {
                return [(object) ['avaluador_id' => '5', 'avaluador_fecha_creacion' => '2026-01-02', 'avaluador_nombre' => 'ANA ROJAS', 'avaluador_direccion' => 'CALLE 9',
                    'avaluador_telefono' => '3001112233', 'avaluador_estado' => 't', 'negocio_globus' => '01']];
            }

            public function crear(array $datos): int
            {
                $this->creados[] = $datos;

                return 7;
            }

            public function actualizar(array $datos): int
            {
                $this->actualizados[] = $datos;

                return 1;
            }
        };
        $this->app->instance(AvaluadoresService::class, $falso);

        return $falso;
    }

    private function archivoSesion(): string
    {
        return (string) file_get_contents($this->carpeta.DIRECTORY_SEPARATOR.'ci_session_diamond'.str_repeat('7', 32));
    }

    /**
     * @param  list<int>  $permisos
     */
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

        return $this->withUnencryptedCookies(['ci_session_diamond' => str_repeat('7', 32), 'csrf_diamond' => 'ficha']);
    }
}
