<?php

namespace Tests\Unit;

use App\Support\Sistema\EstadoSistema;
use PHPUnit\Framework\TestCase;

/**
 * Panel del Centro de Configuración: evaluación de la versión de PHP (M_EstadoSistema::evaluarPhp) con versiones de
 * ejemplo, igual que la prueba de CodeIgniter. El panel completo se compara contra CodeIgniter en la paridad.
 */
class EstadoSistemaTest extends TestCase
{
    public function test_evalua_la_version_de_php_contra_la_lista(): void
    {
        $minimos = ['8.1' => null, '8.2' => '8.2.35', '8.3' => '8.3.36'];
        $fin = ['8.2' => '2026-12-31', '8.3' => '2027-12-31'];
        $this->assertSame('error', EstadoSistema::evaluarPhp('8.1.30', $minimos, $fin, '2026-12-22')[0]);
        $this->assertSame('error', EstadoSistema::evaluarPhp('8.3.20', $minimos, $fin, '2026-12-22')[0]);
        $this->assertSame(['aviso', 'Con los parches conocidos, pero la rama 8.2 deja de recibirlos el 2026-12-31.'], EstadoSistema::evaluarPhp('8.2.40', $minimos, $fin, '2026-12-22'));
        $this->assertSame('error', EstadoSistema::evaluarPhp('8.2.40', $minimos, $fin, '2027-01-02')[0]);
        $this->assertSame(['ok', 'Con los parches de seguridad conocidos (mínima 8.3.36).'], EstadoSistema::evaluarPhp('8.3.36', $minimos, $fin, '2026-12-22'));
        $this->assertSame('aviso', EstadoSistema::evaluarPhp('9.0.1', $minimos, $fin, '2026-12-22')[0]);
    }
}
