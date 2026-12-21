<?php

namespace Tests\Feature;

use App\Support\ProteccionBase;
use Illuminate\Support\Facades\Artisan;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

/**
 * WCD-SEC-002: los comandos que borran o reescriben la base solo corren contra bases desechables.
 */
class ProteccionBaseTest extends TestCase
{
    /** @return array<string, array{string}> */
    public static function comandosDestructivos(): array
    {
        return array_combine(ProteccionBase::COMANDOS_DESTRUCTIVOS, array_map(fn ($c) => [$c], ProteccionBase::COMANDOS_DESTRUCTIVOS));
    }

    #[DataProvider('comandosDestructivos')]
    public function test_bloquea_comandos_destructivos_sobre_la_base_real(string $comando): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('está bloqueado sobre la base "wolfcore_diamantes"');

        (new ProteccionBase)->verificar($comando, 'pgsql', ['pgsql' => ['driver' => 'pgsql', 'database' => 'wolfcore_diamantes']]);
    }

    public function test_artisan_db_wipe_se_detiene_antes_de_tocar_la_base_real(): void
    {
        config(['database.default' => 'pgsql', 'database.connections.pgsql.database' => 'wolfcore_dollar']);

        $this->expectException(RuntimeException::class);
        Artisan::call('db:wipe', ['--force' => true]);
    }

    public function test_permite_bases_desechables_y_comandos_de_lectura(): void
    {
        $proteccion = new ProteccionBase;
        $real = ['pgsql' => ['driver' => 'pgsql', 'database' => 'wolfcore_diamantes']];

        $proteccion->verificar('migrate:fresh', 'pgsql', ['pgsql' => ['driver' => 'pgsql', 'database' => 'wolfcore_diamantes_prueba']]);
        $proteccion->verificar('db:wipe', 'sqlite', ['sqlite' => ['driver' => 'sqlite', 'database' => ':memory:']]);
        $proteccion->verificar('route:list', 'pgsql', $real);
        $proteccion->verificar('migrate:status', 'pgsql', $real);

        $this->assertFalse($proteccion->esDesechable('pgsql', 'wolfcore_prueba_real'));
        $this->assertFalse($proteccion->esDesechable('sqlite', '/var/data/wolfcore.sqlite'));
    }

    public function test_un_patron_vacio_o_invalido_no_abre_la_puerta(): void
    {
        foreach (['', '/(/', '/.*/'] as $patron) {
            config(['wolfcore.patron_base_desechable' => $patron]);
            $abierta = (new ProteccionBase)->esDesechable('pgsql', 'wolfcore_diamantes');
            // '/.*/' es un patrón válido y explícito: abrir la puerta así exige cambiar el .env a propósito
            $this->assertSame($patron === '/.*/', $abierta, "patrón {$patron}");
        }
    }
}
