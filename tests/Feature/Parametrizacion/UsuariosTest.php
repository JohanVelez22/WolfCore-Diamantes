<?php

namespace Tests\Feature\Parametrizacion;

use App\Services\Parametrizacion\DiasAtrasService;
use App\Services\Parametrizacion\UsuariosService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Configuracion;
use PHPUnit\Framework\Attributes\TestWith;
use stdClass;
use Tests\TestCase;

/**
 * Usuarios (docs/modulos/3-usuarios.md): lo que puede hacer quien no es administrador, el rol propio que no se
 * cambia, el bloqueo tras 5 claves anteriores erradas y la regla de contraseña. El HTML, lo escrito en la base y
 * los avisos se comparan contra CodeIgniter en tests/Paridad/casos/3-usuarios.php.
 */
class UsuariosTest extends TestCase
{
    private string $carpeta;

    protected function setUp(): void
    {
        parent::setUp();
        $this->carpeta = sys_get_temp_dir().DIRECTORY_SEPARATOR.'wolfcore_usuarios_'.bin2hex(random_bytes(4));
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

    public function test_quien_no_es_administrador_no_modifica_administradores_ni_crea_perfiles_de_administrador(): void
    {
        $falso = $this->falso();
        $this->conSesion([71])->post('/deshabilitar_usuario', ['csrf_diamond' => 'ficha', 'idUsuario' => '8'])
            ->assertOk()->assertHeader('Refresh', '0;url=http://wolfcore.test/usuarios');
        $this->assertStringContainsString('Solo un administrador puede modificar este usuario.', $this->archivoSesion());
        $this->conSesion([71])->post('/crear_usuarios', $this->nuevo(['tipoUsuario' => '2']))->assertOk();
        $this->assertStringContainsString('Solo un administrador puede crear usuarios con perfil de administrador.', $this->archivoSesion());
        $this->assertSame([], $falso->actualizados);
        $this->assertSame([], $falso->creados);
    }

    public function test_crear_guarda_login_en_minusculas_y_la_clave_cifrada(): void
    {
        $falso = $this->falso();
        $this->conSesion([71])->post('/crear_usuarios', $this->nuevo())->assertOk();
        $this->assertSame('nuevo.uno', $falso->creados[0]['usuario_usuario']);
        $this->assertSame('hash(Nueva123)', $falso->creados[0]['usuario_password']);
        $this->assertFalse($falso->creados[0]['usuario_admin']);
        $this->assertSame([6, 13, 3], [$falso->creados[0]['fk_perfil'], $falso->creados[0]['fk_negocio_id'], $falso->creados[0]['rango_fechas']]);
        $this->assertStringContainsString('usuario_guardado();', $this->archivoSesion());
    }

    public function test_el_administrador_no_cambia_su_propio_rol(): void
    {
        $falso = $this->falso();
        $this->conSesion([71], 't')->post('/actualizar_usuario', ['csrf_diamond' => 'ficha', 'idUsuario' => '25', 'negocioUsuario' => '13',
            'cedulaUsuario' => '1', 'nombresUsuario' => 'YO', 'direccionUsuario' => 'C', 'telefonoUsuario' => '3', 'emailUsuario' => 'a@b',
            'fechasUsuario' => '3', 'tipoUsuario' => '6'])->assertOk();
        $this->assertArrayNotHasKey('fk_perfil', $falso->actualizados[0]);
        $this->conSesion([71], 't')->post('/actualizar_usuario', ['csrf_diamond' => 'ficha', 'idUsuario' => '7', 'negocioUsuario' => '13',
            'cedulaUsuario' => '1', 'nombresUsuario' => 'OTRO', 'direccionUsuario' => 'C', 'telefonoUsuario' => '3', 'emailUsuario' => 'a@b',
            'fechasUsuario' => '3', 'tipoUsuario' => '4'])->assertOk();
        $this->assertSame(4, $falso->actualizados[1]['fk_perfil']);
    }

    public function test_cinco_claves_anteriores_erradas_bloquean_el_cambio(): void
    {
        $falso = $this->falso();
        $datos = ['csrf_diamond' => 'ficha', 'idUsuario' => '7', 'verificacionPassword' => 'mala', 'passwordUsuario' => 'Nueva123', 'verificacionUsuario' => 'Nueva123'];
        $this->conSesion([71]);
        for ($i = 0; $i < 5; $i++) {
            $this->post('/actualizar_password', $datos)->assertOk();
        }
        $this->post('/actualizar_password', ['verificacionPassword' => 'Clave123'] + $datos)->assertOk();
        $this->assertStringContainsString('Demasiados intentos con la contraseña anterior errada.', $this->archivoSesion());
        $this->assertSame([], $falso->actualizados);
    }

    public function test_codificar_password_responde_si_coincide_y_se_bloquea_tras_cinco_fallos(): void
    {
        $this->falso();
        $this->conSesion([71]);
        $datos = ['csrf_diamond' => 'ficha', 'idUsuario' => '7'];
        $this->assertSame('true', $this->post('/codificar_password', ['passwordUsuario' => 'Clave123'] + $datos)->assertOk()->getContent());
        for ($i = 0; $i < 5; $i++) {
            $this->assertSame('false', $this->post('/codificar_password', ['passwordUsuario' => 'mala'] + $datos)->getContent());
        }
        $this->assertSame('false', $this->post('/codificar_password', ['passwordUsuario' => 'Clave123'] + $datos)->getContent());
    }

    #[TestWith(['30', null, true, 'El máximo es 3 días'])]
    #[TestWith(['30', 3, true, 'El máximo es 3 días'])]
    #[TestWith(['2', 3, false, 'Solo un administrador'])]
    #[TestWith(['2', 3, true, ''])]
    #[TestWith(['10950', 10950, false, ''])]
    #[TestWith(['3', null, false, ''])]
    public function test_dias_hacia_atras_de_un_usuario(string $valor, ?int $actual, bool $esAdmin, string $error): void
    {
        $this->assertSame($error, substr(DiasAtrasService::errorDiasUsuario($valor, $actual, $esAdmin, 3), 0, strlen($error) ?: null));
        $this->assertSame('', DiasAtrasService::errorDiasUsuario($valor, $actual, $esAdmin, null), 'Sin la migración no cambia nada');
    }

    public function test_regla_de_contrasena(): void
    {
        $this->assertSame('', UsuariosService::errorPassword('Nueva123'));
        $this->assertSame('La contraseña debe tener entre 6 y 72 caracteres.', UsuariosService::errorPassword('Ab1'));
        $this->assertSame('La contraseña debe tener mayúsculas, minúsculas y números.', UsuariosService::errorPassword('nueva123'));
        $this->assertSame('La contraseña no debe tener espacios.', UsuariosService::errorPassword('Nueva 123'));
    }

    /**
     * @param  array<string, string>  $cambios
     * @return array<string, string>
     */
    private function nuevo(array $cambios = []): array
    {
        return $cambios + ['csrf_diamond' => 'ficha', 'negocioUsuario' => '13', 'cedulaUsuario' => '1', 'nombresUsuario' => 'NUEVO',
            'logUsuario' => ' Nuevo.Uno ', 'direccionUsuario' => 'C', 'telefonoUsuario' => '3', 'emailUsuario' => 'a@b', 'fechasUsuario' => '3',
            'tipoUsuario' => '6', 'passwordUsuario' => 'Nueva123', 'verificacionUsuario' => 'Nueva123'];
    }

    private function falso(): UsuariosService
    {
        $falso = new class extends UsuariosService
        {
            /** @var list<array<string, mixed>> */
            public array $creados = [];

            /** @var list<array<string, mixed>> */
            public array $actualizados = [];

            public function usuario(int $id): ?stdClass
            {
                return (object) ['id' => (string) $id, 'admin' => $id === 8 ? 't' : 'f', 'negocio' => '13', 'fechas' => '3', 'perfil' => '6'];
            }

            public function perfilesAsignables(string $control): array
            {
                return [2 => 'ADMINISTRADOR', 4 => 'ESTANDAR', 6 => 'CAJERO'];
            }

            public function loginExiste(string $login, int $excluir = 0): bool
            {
                return false;
            }

            public function errorRangoFechas(mixed $valor, bool $esAdmin, int $usuarioSesion, ?int $actual = null): string
            {
                return '';
            }

            public function passwordCoincide(int $id, string $password): bool
            {
                return $password === 'Clave123';
            }

            public function hashPassword(string $password): string
            {
                return "hash($password)";
            }

            public function crear(array $datos): int
            {
                $this->creados[] = $datos;

                return 9;
            }

            public function actualizar(array $datos): void
            {
                $this->actualizados[] = $datos;
            }
        };
        $this->app->instance(UsuariosService::class, $falso);

        return $falso;
    }

    private function archivoSesion(): string
    {
        return (string) file_get_contents($this->carpeta.DIRECTORY_SEPARATOR.'ci_session_diamond'.str_repeat('7', 32));
    }

    /**
     * @param  list<int>  $permisos
     */
    private function conSesion(array $permisos, string $admin = 'f'): static
    {
        $control = str_repeat('0', 140);
        foreach ($permisos as $p) {
            $control[$p - 1] = '1';
        }
        $datos = [
            '__ci_last_regenerate' => time(),
            'usuarioId' => '25', 'usuario' => 'prueba', 'negocioId' => '13', 'negocio' => 'NEGOCIO PRUEBA',
            'negocioPropietario' => 'NEGOCIO PRUEBA', 'negocioNit' => '900', 'negocioDireccion' => 'Calle 1', 'negocioTelefono' => '1',
            'negocioCodigo' => '01', 'admin' => $admin, 'mayor' => 0, 'control' => $control, 'fechaUsuario' => '2026-12-21',
            'fechaMin' => '2026-12-21', 'fechaMax' => '2026-12-21', 'cajeroInvitado' => false,
            'menuNivel0' => [], 'menuNivel1' => [], 'menuNivel2' => [], 'menuNivel3' => [],
            'key' => md5('25'.'230916'.'13'),
        ];
        file_put_contents($this->carpeta.DIRECTORY_SEPARATOR.'ci_session_diamond'.str_repeat('7', 32), SesionCi::codificar($datos));

        return $this->withUnencryptedCookies(['ci_session_diamond' => str_repeat('7', 32), 'csrf_diamond' => 'ficha']);
    }
}
