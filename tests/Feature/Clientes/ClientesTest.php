<?php

namespace Tests\Feature\Clientes;

use App\Services\Clientes\ClientesService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Configuracion;
use Illuminate\Support\Facades\DB;
use stdClass;
use Tests\TestCase;

/**
 * Clientes (docs/modulos/3-clientes.md): cédula inexistente sin escrituras, registro en Eventos con los valores
 * anteriores, comodines del buscador y resumen solo con id numérico. El HTML, el JSON y lo escrito se comparan
 * contra CodeIgniter en tests/Paridad/casos/3-clientes.php.
 */
class ClientesTest extends TestCase
{
    private string $carpeta;

    protected function setUp(): void
    {
        parent::setUp();
        $this->carpeta = sys_get_temp_dir().DIRECTORY_SEPARATOR.'wolfcore_clientes_'.bin2hex(random_bytes(4));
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

    public function test_cedula_inexistente_deja_el_aviso_y_no_escribe(): void
    {
        $falso = $this->falso([]);
        $this->conSesion([86])->post('/modificar_clientes', ['csrf_diamond' => 'ficha', 'Cedula_Cliente' => '999'])
            ->assertStatus(303)->assertHeader('Location', 'http://wolfcore.test/actualizar_clientes');
        $this->assertStringContainsString('No existe un cliente con ese documento.', $this->archivoSesion());
        $this->assertSame([], $falso->actualizados);
        $this->assertSame([], $falso->eventos);
    }

    public function test_guardar_actualiza_y_deja_en_eventos_lo_anterior_y_lo_nuevo(): void
    {
        $falso = $this->falso([
            (object) ['persona_id' => '5', 'persona_cedula' => '123', 'persona_telefono' => '300', 'persona_nombre' => 'ANA', 'persona_apellido' => 'RUIZ',
                'persona_direccion' => 'CALLE 1', 'persona_email' => 'a@b', 'ciudad_id' => '66001'],
        ]);
        $this->conSesion([86])->post('/modificar_clientes', ['csrf_diamond' => 'ficha', 'Cedula_Cliente' => '123', 'Telefono_Cliente' => '311',
            'Nombres_Cliente' => 'ANA MARIA', 'Apellidos_Cliente' => 'RUIZ', 'Direccion_Cliente' => 'CALLE 2', 'Email_Cliente' => 'c@d',
            'Municipio_Cliente' => '66170', 'Observacion_Modifiacion' => 'Pidió el cambio', 'idCliente' => '5'])
            ->assertStatus(303)->assertHeader('Location', 'http://wolfcore.test/actualizar_clientes?estado=true');
        $this->assertSame('123', $falso->actualizados[0][0]);
        $this->assertSame('ANA MARIA', $falso->actualizados[0][1]['persona_nombre']);
        $evento = $falso->eventos[0];
        $this->assertSame(['25', '13', 'persona', '5'], [$evento['fk_usuario'], $evento['fk_negocio'], $evento['evento_tabla'], $evento['evento_key']]);
        $detalle = json_decode($evento['evento_descripcion'], true)['Modificacion de Cliente'][0];
        $this->assertSame(['Pidió el cambio', 'ANA', 'ANA MARIA', '66001', '66170'],
            [$detalle['Observacion'], $detalle['Nombre Anteriro'], $detalle['Nombre Nuevo'], $detalle['Ciudad Anterior'], $detalle['Ciudad Nueva']]);
    }

    public function test_buscador_escapa_comodines_y_busca_en_mayusculas(): void
    {
        DB::shouldReceive('select')->once()->withArgs(fn (string $sql, array $valores) => str_contains($sql, "ESCAPE '!'")
            && $valores === ['%ÑA!%!_!!%', '%ÑA!%!_!!%'])->andReturn([]);
        $this->assertSame([], (new ClientesService)->documentosPorNombre(' ña%_! '));
    }

    public function test_resumen_sin_id_numerico_no_consulta(): void
    {
        $this->falso([]);
        $this->conSesion([51])->get('/contrato_resumen?compra=1x')->assertOk()
            ->assertExactJson(['ok' => false, 'mensaje' => 'El contrato no existe en este negocio.']);
    }

    /**
     * @param  list<stdClass>  $filas
     */
    private function falso(array $filas): ClientesService
    {
        $falso = new class($filas) extends ClientesService
        {
            /** @var list<array{0: mixed, 1: array<string, mixed>}> */
            public array $actualizados = [];

            /** @var list<array<string, mixed>> */
            public array $eventos = [];

            /** @param  list<stdClass>  $filas */
            public function __construct(private array $filas) {}

            public function porCedula(mixed $cedula): array
            {
                return $this->filas;
            }

            public function documentoRegistrado(string $documento): bool
            {
                return $this->filas !== [];
            }

            public function resumenContrato(int $compra, int $negocio): ?array
            {
                throw new \LogicException('No debía consultar');
            }

            public function actualizarPorCedula(mixed $cedula, array $datos): void
            {
                $this->actualizados[] = [$cedula, $datos];
            }

            public function guardarEvento(array $datos): void
            {
                $this->eventos[] = $datos;
            }
        };
        $this->app->instance(ClientesService::class, $falso);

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
