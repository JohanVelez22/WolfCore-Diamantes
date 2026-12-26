<?php

namespace Tests\Unit;

use App\Support\Asistente\Consulta;
use App\Support\Asistente\ConsultaRechazada;
use App\Support\Asistente\ContextoConsulta;
use App\Support\Asistente\InterpreteReglas;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

/**
 * WCD-AI-004 · Qué entiende Diamantes AI de cada pregunta (docs/modulos/7-diamantes-ai.md): sedes, fechas, temas y archivo.
 * Lo que no entiende lo dice; no responde con otra cosa. Fecha de trabajo de las pruebas: sábado 19/12/2026, sede 13 (D01).
 */
class InterpreteReglasTest extends TestCase
{
    private const SEDES = [13 => 'D01- COMPRAVENTA UNO', 22 => 'D04- COMPRAVENTA EL DIAMANTE N° 4', 31 => 'D29- DIAMANTE NORTE', 40 => '21- JOYERIA EL FARO'];

    /** @param list<int> $sedes */
    #[DataProvider('preguntas')]
    public function test_entiende_la_pregunta(string $pregunta, string $temas, string $operaciones, string $desde, string $hasta, array $sedes, ?string $formato = null): void
    {
        $c = $this->interpretar($pregunta);

        $this->assertNotNull($c);
        $this->assertSame([$temas, $operaciones, $desde, $hasta, $sedes, $formato, []],
            [implode(',', $c->temas), implode(',', $c->operaciones), $c->desde, $c->hasta, $c->sedes, $c->formato, $c->ignoradas]);
    }

    /** @return iterable<string, array<int, mixed>> */
    public static function preguntas(): iterable
    {
        $todas = [13, 22, 31, 40];
        yield 'cajas de cada sucursal' => ['Dime las cajas de cada sucursal', 'caja', '', '2026-12-19', '2026-12-19', $todas];
        yield 'contratos y renovaciones' => ['¿Cuántos contratos y renovaciones hizo cada negocio este mes?', 'operaciones', 'contratos,renovaciones', '2026-12-01', '2026-12-19', $todas];
        yield 'en qué sucursal' => ['¿En cuál sucursal hicieron más contratos ayer?', 'operaciones', 'contratos', '2026-12-18', '2026-12-18', $todas];
        yield 'sede por código' => ['cuántos contratos hicieron en D04 en noviembre', 'operaciones', 'contratos', '2026-11-01', '2026-11-30', [22]];
        yield 'sede por número' => ['ventas de la sede 4 ayer', 'operaciones', 'ventas', '2026-12-18', '2026-12-18', [22]];
        yield 'sede por nombre' => ['renovaciones del faro la semana pasada en pdf', 'operaciones', 'renovaciones', '2026-12-07', '2026-12-13', [40], 'pdf'];
        yield 'varias sedes' => ['caja de las sedes 4 y 29', 'caja', '', '2026-12-19', '2026-12-19', [22, 31]];
        yield 'rango en excel' => ['contratos de D29 del 1 al 15 de diciembre en Excel', 'operaciones', 'contratos', '2026-12-01', '2026-12-15', [31], 'xlsx'];
        yield 'mes pasado no es comparar' => ['renovaciones del mes pasado por sucursal', 'operaciones', 'renovaciones', '2026-11-01', '2026-11-30', $todas];
        yield 'rango de meses' => ['ventas de octubre a noviembre en txt', 'operaciones', 'ventas', '2026-10-01', '2026-11-30', [13], 'txt'];
        yield 'mes que no ha llegado es del año anterior' => ['contratos de enero del 2026 en D01', 'operaciones', 'contratos', '2026-01-01', '2026-01-31', [13]];
        yield 'deudas' => ['¿Quién le debe a quién?', 'deudas', '', '2026-12-01', '2026-12-19', $todas];
        yield 'informe' => ['informe del mes de todas las sucursales', 'caja,operaciones,cartera,almacen', '', '2026-12-01', '2026-12-19', $todas];
    }

    #[TestWith(['¿Cuántos contratos hizo María ayer?', ['maria']])]
    #[TestWith(['cuántos contratos de motos hicimos hoy', ['motos']])]
    #[TestWith(['quién hizo más renovaciones este mes', ['quien']])]
    #[TestWith(['cuántos contratos anulados hubo ayer', ['anulados']])]
    public function test_avisa_la_parte_que_no_tuvo_en_cuenta(string $pregunta, array $ignoradas): void
    {
        $c = $this->interpretar($pregunta);

        $this->assertSame($ignoradas, $c?->ignoradas);
        $this->assertFalse($c->simple);
    }

    #[TestWith(['caja de la sede 99', 'No reconozco la sucursal'])]
    #[TestWith(['caja del 31 de noviembre', 'no existe'])]
    #[TestWith(['caja del 5 de enero de 2027', 'todavía no hay cifras'])]
    #[TestWith(['cuántas ventas hubo el lunes', 'No sé qué fechas son'])]
    #[TestWith(['contratos del 1/1/2024 al 1/12/2026', 'hasta un año'])]
    #[TestWith(['cuántos contratos vencieron en noviembre', 'como están hoy'])]
    #[TestWith(['compara el mes pasado de todas las sedes', 'Solo comparo meses'])]
    #[TestWith(['hazme un excel', 'qué quiere en el archivo'])]
    public function test_lo_que_no_puede_responder_lo_dice(string $pregunta, string $mensaje): void
    {
        $this->expectException(ConsultaRechazada::class);
        $this->expectExceptionMessage($mensaje);
        $this->interpretar($pregunta);
    }

    #[TestWith(['buscar el contrato 1234'])]
    #[TestWith(['¿Cómo renuevo un contrato?'])]
    #[TestWith(['Anula el contrato 5'])]
    #[TestWith(['¿Cuál fue la ganancia de la sede 4?'])]
    #[TestWith(['cuánto debe el cliente Pérez'])]
    #[TestWith(['compara este mes con el anterior'])]
    public function test_lo_que_no_es_de_cifras_por_sede_sigue_su_camino(string $pregunta): void
    {
        $this->assertNull($this->interpretar($pregunta));
    }

    #[TestWith(['caja de todas las sucursales'])]
    #[TestWith(['contratos de D04 ayer'])]
    #[TestWith(['renovaciones del faro este mes'])]
    public function test_quien_no_es_administrador_solo_pregunta_por_su_sede(string $pregunta): void
    {
        $this->expectException(ConsultaRechazada::class);
        $this->expectExceptionMessage('solo puede consultar la sucursal en la que está trabajando (D01 · COMPRAVENTA UNO)');
        $this->interpretar($pregunta, administrador: false);
    }

    public function test_un_enlace_de_descarga_cambiado_a_mano_se_valida(): void
    {
        $bien = ['temas' => 'caja', 'operaciones' => '', 'desde' => '2026-12-01', 'hasta' => '2026-12-19', 'sedes' => '13'];
        $cajero = new ContextoConsulta(self::SEDES, 13, '2026-12-19', false);
        $this->assertSame([13], Consulta::desdeParametros($bien, $cajero)->sedes);
        $this->assertSame([13], Consulta::desdeParametros(['sedes' => 'todas'] + $bien, $cajero)->sedes);
        foreach ([['sedes' => '22'], ['sedes' => '13,22'], ['sedes' => '999'], ['sedes' => ''], ['temas' => 'usuarios'], ['temas' => ['caja']],
            ['operaciones' => 'x'], ['desde' => '2026-13-01'], ['desde' => "2026-12-01'"], ['desde' => '2020-01-01'], ['hasta' => '2026-11-01']] as $cambio) {
            try {
                Consulta::desdeParametros($cambio + $bien, $cajero);
                $this->fail('Aceptó '.json_encode($cambio));
            } catch (ConsultaRechazada) {
                $this->addToAssertionCount(1);
            }
        }
    }

    private function interpretar(string $pregunta, bool $administrador = true): ?Consulta
    {
        return (new InterpreteReglas)->interpretar($pregunta, new ContextoConsulta(self::SEDES, 13, '2026-12-19', $administrador));
    }
}
