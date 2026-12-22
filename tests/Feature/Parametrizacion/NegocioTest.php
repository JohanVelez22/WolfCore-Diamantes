<?php

namespace Tests\Feature\Parametrizacion;

use App\Services\Parametrizacion\NegocioService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Configuracion;
use stdClass;
use Tests\TestCase;

/**
 * Información del Punto (docs/modulos/3-negocio.md): versionado de info_factura (la vigente se inactiva y la
 * nueva conserva lo que no cambió), sin escritura cuando falta un campo o el permiso, y reversa cuando la versión
 * nueva no se crea. El HTML y lo escrito en la base se comparan contra CodeIgniter en tests/Paridad/casos/3-negocio.php.
 */
class NegocioTest extends TestCase
{
    private string $carpeta;

    protected function setUp(): void
    {
        parent::setUp();
        $this->carpeta = sys_get_temp_dir().DIRECTORY_SEPARATOR.'wolfcore_negocio_'.bin2hex(random_bytes(4));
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

    public function test_cambio_de_datos_crea_version_nueva_con_lo_que_no_cambio(): void
    {
        $falso = $this->falso();
        $this->conSesion([76])->post('/actualizar_negocio', $this->datosInfo())
            ->assertOk()->assertHeader('Refresh', '0;url=http://wolfcore.test/negocio');
        $this->assertSame([31], $falso->inactivadas);
        $this->assertSame([[
            'fk_negocio' => '13', 'negocio_direccion' => 'CALLE 2', 'negocio_nit' => '901', 'negocio_nombre' => 'NUEVO',
            'negocio_propietario' => 'ANA', 'negocio_regimen' => 'COMUN', 'negocio_sucursal' => 'CENTRO', 'negocio_telefono' => '300',
            'pie_comercial' => 'GRACIAS', 'pie_legal_gravados' => 'G', 'pie_legal_no_gravados' => 'NG',
        ]], $falso->creadas);
        $this->assertSame([['negocio_id' => '13', 'negocio_globus' => 'D01', 'negocio_email' => 'a@b.co', 'fk_ciudad' => '66001']], $falso->negocios);
        $this->assertStringContainsString('negocio_actualizado();', $this->archivoSesion());
    }

    public function test_sin_cambios_en_info_factura_no_versiona(): void
    {
        $falso = $this->falso();
        $falso->vigente = null;
        $falso->filasNegocio = 0;
        $this->conSesion([76])->post('/actualizar_impresion', ['csrf_diamond' => 'ficha', 'No_Gravados_Negocio' => 'NG', 'Gravados_Negocio' => 'G',
            'Comercial_Negocio' => 'GRACIAS', 'Impresora_Negocio' => 'POS'])->assertOk();
        $this->assertSame([], $falso->inactivadas);
        $this->assertSame([], $falso->creadas);
        $this->assertStringContainsString('negocio_sin_actualizar();', $this->archivoSesion());
    }

    public function test_campo_vacio_o_solo_espacios_no_escribe_y_deja_error_datos(): void
    {
        $falso = $this->falso();
        $this->conSesion([76])->post('/actualizar_reglas', ['csrf_diamond' => 'ficha', 'Meses_Plazo' => '4', 'Porcentaje_Compra' => ' ',
            'Consecutivo_Negocio' => 'false', 'Regimen_Negocio' => 'COMUN'])->assertOk();
        $this->assertSame([], $falso->negocios);
        $this->assertSame([], $falso->creadas);
        $this->assertStringContainsString('error_datos();', $this->archivoSesion());
    }

    public function test_si_la_version_nueva_no_se_crea_se_reversa_y_avisa(): void
    {
        $falso = $this->falso();
        $falso->idNuevo = 0;
        $this->conSesion([76])->post('/actualizar_negocio', $this->datosInfo())->assertOk();
        $sesion = $this->archivoSesion();
        $this->assertStringContainsString('error_datos();', $sesion);
        $this->assertStringContainsString('No se pudieron guardar los datos del negocio.', $sesion);
    }

    public function test_sin_permiso_76_no_escribe(): void
    {
        $falso = $this->falso();
        $this->conSesion([3])->post('/actualizar_negocio', $this->datosInfo())
            ->assertOk()->assertHeader('Refresh', '0;url=http://wolfcore.test/dashboard');
        $this->assertSame([], $falso->negocios);
        $this->assertSame([], $falso->inactivadas);
    }

    /** @return array<string, string> */
    private function datosInfo(): array
    {
        return ['csrf_diamond' => 'ficha', 'Codigo_Negocio' => 'D01', 'NIT_Negocio' => '901', 'Nombre_Negocio' => 'NUEVO', 'Punto_Negocio' => 'CENTRO',
            'Propietario_Negocio' => 'ANA', 'Telefono_Negocio' => '300', 'Direccion_Negocio' => 'CALLE 2', 'Municipio_Negocio' => '66001',
            'Email_Negocio' => 'a@b.co'];
    }

    private function falso(): NegocioService
    {
        $falso = new class extends NegocioService
        {
            public ?stdClass $vigente;

            public int $filasNegocio = 1;

            public int $idNuevo = 32;

            /** @var list<array<string, mixed>> */
            public array $negocios = [];

            /** @var list<mixed> */
            public array $inactivadas = [];

            /** @var list<array<string, mixed>> */
            public array $creadas = [];

            public function __construct()
            {
                $this->vigente = (object) ['info_id' => 31, 'direccion' => 'CALLE 1', 'nit' => '900', 'nombre' => 'VIEJO', 'propietario' => 'LUIS',
                    'regimen' => 'COMUN', 'sucursal' => 'NORTE', 'telefono' => '1', 'pie_comercial' => 'GRACIAS', 'pie_legal_gravados' => 'G',
                    'pie_legal_no_gravados' => 'NG'];
            }

            public function siCambiaInfoFactura(array $valores): ?stdClass
            {
                return $this->vigente;
            }

            public function actualizarNegocio(array $datos): int
            {
                $this->negocios[] = $datos;

                return $this->filasNegocio;
            }

            public function inactivarInfoFactura(mixed $infoId): int
            {
                $this->inactivadas[] = $infoId;

                return 1;
            }

            public function crearInfoFactura(array $datos): int
            {
                $this->creadas[] = $datos;

                return $this->idNuevo;
            }
        };
        $this->app->instance(NegocioService::class, $falso);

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
