<?php

namespace Tests\Feature\Sistema;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Log;
use PDOException;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

/** WCD-SEC-016: un error de la base se registra con su motivo y su consulta, sin los datos del cliente. */
class RegistroSinDatosTest extends TestCase
{
    #[TestWith(['DETAIL'])]
    #[TestWith(['DETALLE'])]
    public function test_el_error_de_la_base_se_registra_sin_valores(string $etiqueta): void
    {
        $registro = Log::spy();
        report(new QueryException('pgsql', 'UPDATE dipei.persona SET persona_nombre = ? WHERE persona_id = ?', ['MARIA PRUEBA', 5],
            new PDOException("SQLSTATE[23503]: ERROR:  insert or update violates foreign key\n{$etiqueta}:  Failing row contains (5, MARIA PRUEBA, 3000000000).")));

        $registro->shouldHaveReceived('error')->once()->withArgs(function (string $mensaje, array $contexto): bool {
            $todo = $mensaje.json_encode($contexto);

            return str_contains($todo, 'violates foreign key') && str_contains($todo, 'persona_nombre = ?')
                && ! str_contains($todo, 'MARIA') && ! str_contains($todo, '3000000000');
        });
    }
}
