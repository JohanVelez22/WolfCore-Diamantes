<?php

/**
 * WCD-FIN-018 · Contrato por el valor sugerido o por menos aprobado por un administrador (R-015).
 *
 * Con las funciones reales y los mismos pasos de la aplicación (ComprasService y ModificarComprasService): el cálculo del valor
 * sugerido, el límite exacto, que un rechazo no deje contrato, artículos ni caja, que la aprobación sirva una vez y solo por ese
 * valor, y que mayores, compras directas, abonos a capital, Modificar y artículos sin valor sugerido queden como deben.
 *
 * Todo pasa en UNA transacción que se deshace; las secuencias vuelven a su valor. Solo datos sintéticos.
 * Uso (copia cuyo nombre termine en _prueba con las migraciones de database/sql; lee .env.paridad):
 *   php tests/Financiero/valor_sugerido.php
 */

use App\Services\Compras\ComprasService;
use App\Services\Compras\ContratoAltoService;
use App\Services\Compras\ModificarComprasService;
use App\Services\Peticiones\PeticionesService;
use App\Support\Configuracion;
use App\Support\Peticiones\PeticionInvalida;
use App\Support\Peticiones\TipoPeticion;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

const DUENO = 13;
const PERSONA = 990302;
const AVALUADOR = 990001;

$raiz = dirname(__DIR__, 2);
$env = [];
foreach (is_file("$raiz/.env.paridad") ? file("$raiz/.env.paridad", FILE_IGNORE_NEW_LINES) : [] as $linea) {
    if (preg_match('/^([A-Z_]+)=(.*)$/', $linea, $m)) {
        $env[$m[1]] = $m[2];
    }
}
$dsn = [];
parse_str(str_replace(';', '&', (string) preg_replace('/^pgsql:/', '', (string) ($env['PARIDAD_PG_DSN'] ?? ''))), $dsn);
if (! str_ends_with((string) ($dsn['dbname'] ?? ''), '_prueba')) {
    fwrite(STDERR, "PARIDAD_PG_DSN debe apuntar a una base _prueba.\n");
    exit(2);
}
require "$raiz/vendor/autoload.php";
$app = require "$raiz/bootstrap/app.php";
$app->make(Kernel::class)->bootstrap();
// Un error que detiene la prueba termina con código 255; Laravel lo dejaba en 0, como si hubiera pasado (WCD-QA-010)
set_exception_handler(function (Throwable $e): void {
    fwrite(STDERR, $e."\n");
    exit(255);
});
config(['database.default' => 'pgsql', 'database.connections.pgsql' => ['url' => null, 'host' => $dsn['host'] ?? '127.0.0.1', 'port' => $dsn['port'] ?? '5432', 'database' => $dsn['dbname'],
    'username' => $env['PARIDAD_PG_USUARIO'] ?? '', 'password' => $env['PARIDAD_PG_CLAVE'] ?? ''] + (array) config('database.connections.pgsql')]);
DB::purge('pgsql');
DB::statement("SET TIME ZONE 'America/Bogota'");

$fallas = $hechas = 0;
function verificar(string $nombre, mixed $obtenido, mixed $esperado = true): void
{
    global $fallas, $hechas;
    $hechas++;
    $cumple = json_encode($obtenido, JSON_NUMERIC_CHECK) === json_encode($esperado, JSON_NUMERIC_CHECK);
    $fallas += $cumple ? 0 : 1;
    printf("%s  %s%s\n", $cumple ? 'OK   ' : 'FALLA', $nombre, $cumple ? '' : '  (esperado '.json_encode($esperado).', obtenido '.json_encode($obtenido).')');
}
$uno = fn (string $sql, array $p = []): mixed => array_values((array) DB::selectOne($sql, $p))[0] ?? null;
$rechazo = function (callable $accion): string {
    DB::statement('SAVEPOINT intento');
    try {
        $accion();
        DB::statement('RELEASE SAVEPOINT intento');

        return '';
    } catch (QueryException $e) {
        DB::statement('ROLLBACK TO SAVEPOINT intento');

        return preg_match('/DL: ([^\r\n]+)/', $e->getMessage(), $m) ? $m[1] : $e->getMessage();
    }
};

$secuencias = DB::select("SELECT format('%I.%I', schemaname, sequencename) AS s, COALESCE(last_value, start_value) AS valor, (last_value IS NOT NULL)::integer AS usada FROM pg_sequences WHERE schemaname = 'dipei'");
DB::beginTransaction();
try {
    $poner = function (string $clave, int $valor): void {
        DB::update('UPDATE dipei.configuracion SET valor = ? WHERE clave = ?', [(string) $valor, $clave]);
        app(Configuracion::class)->olvidar();
    };
    // Un cajero y un administrador sintéticos: no dependen de los usuarios de la copia
    $crearUsuario = fn (string $nombre, bool $admin): int => (int) $uno('INSERT INTO dipei.usuario (usuario_usuario, usuario_password, usuario_admin, fk_negocio_id) VALUES (?, ?, ?, ?) RETURNING usuario_id', [$nombre, 'x', $admin ? 'true' : 'false', DUENO]);
    [$cajero, $admin] = [$crearUsuario('p_cajero', false), $crearUsuario('p_admin', true)];
    DB::insert('INSERT INTO dipei.persona (persona_id, fk_ciudad, persona_cedula, persona_nombre, persona_apellido, persona_direccion, persona_telefono, persona_email, persona_fecha)
        VALUES ('.PERSONA.", 66001, 'PARIDAD302', 'CLIENTE', 'DE PARIDAD', 'CALLE 302', '3020000000', 'cliente@prueba.local', '2026-01-01') ON CONFLICT (persona_id) DO NOTHING");
    DB::insert('INSERT INTO dipei.avaluador (avaluador_id, avaluador_fecha_creacion, fk_negocio, avaluador_nombre, avaluador_direccion, avaluador_telefono, avaluador_estado)
        VALUES ('.AVALUADOR.", '2026-01-01', ".DUENO.", 'AVALUADOR PARIDAD', 'CALLE 1 # 2-3', '3000000000', true) ON CONFLICT (avaluador_id) DO NOTHING");
    // Precio fijo para la prueba: 5 g a $100.000 = $500.000 en el subgrupo CON; el subgrupo SIN no tiene precio
    [$con, $sin] = array_map(fn (object $f): int => (int) $f->fk_subgrupo, DB::select('SELECT min(fk_subgrupo) AS fk_subgrupo FROM dipei.oro_pureza_subgrupo x JOIN dipei.oro_pureza p ON p.pureza_id = x.fk_pureza AND p.pureza_estado GROUP BY fk_pureza ORDER BY fk_pureza LIMIT 2'));
    $precio = fn (int $subgrupo, float $gramo) => DB::insert('INSERT INTO dipei.oro_precio (fk_negocio, fk_pureza, valor_contrato, valor_compra) SELECT ?, fk_pureza, ?, 1 FROM dipei.oro_pureza_subgrupo WHERE fk_subgrupo = ?
        ON CONFLICT (fk_negocio, fk_pureza) DO UPDATE SET valor_contrato = EXCLUDED.valor_contrato', [DUENO, $gramo, $subgrupo]);
    $precio($con, 100000);
    $precio($sin, 0);
    $servicio = app(ComprasService::class);
    $modificar = app(ModificarComprasService::class);
    $altos = app(ContratoAltoService::class);
    $peticiones = app(PeticionesService::class);
    $gestor = ['id' => $admin, 'usuario' => 'p_admin', 'negocio' => DUENO, 'fechaMin' => '2026-01-01', 'fechaMax' => '2026-12-31'];
    $art = fn (int $valor, array $c = []): array => ['deco_conse' => $c['conse'] ?? 1, 'fk_subgrupo' => $c['subgrupo'] ?? $con, 'deco_descrip' => $c['detalle'] ?? 'CADENA',
        'deco_peso' => $c['peso'] ?? '5', 'deco_peso_oro' => $c['oro'] ?? null, 'deco_valor' => $valor, 'deco_valminven' => ''];
    $numero = 990640000;
    $guardar = function (array $articulos, int $usuario, array $c = []) use ($servicio, &$numero): int {
        $parametros = [PERSONA, DUENO, $usuario, AVALUADOR, ++$numero, $c['tipo'] ?? 1, '2026-12-01', 4, array_sum(array_column($articulos, 'deco_valor')), 10, 'PRUEBA FIN-018', '47', 1, null, 'false', 0];

        return (int) $servicio->guardarCompra(isset($c['sufijo']) ? [...$parametros, $c['sufijo'], '2026-12-01'] : $parametros, $articulos, $c['tipo'] ?? 1);
    };
    $todo = fn (): array => (array) DB::selectOne('SELECT (SELECT count(*) FROM dipei.compra) AS compras, (SELECT count(*) FROM dipei.deco) AS articulos, (SELECT count(*) FROM dipei.caja) AS caja, (SELECT coalesce(sum(caja_egreso), 0) FROM dipei.caja) AS egreso');
    $aprobacion = fn (int $id): ?array => ($f = DB::selectOne('SELECT fk_usuario_aprueba AS quien, contratado::float AS valor, fk_peticion AS peticion FROM dipei.contrato_alto WHERE fk_compra = ?', [$id])) ? (array) $f : null;
    $pedir = function (array $articulos) use ($peticiones, $cajero): int|string {
        try {
            return $peticiones->crear(TipoPeticion::ContratoAlto, ['persona' => PERSONA, 'cedula' => 'PARIDAD302', 'tipo_compra' => 1, 'valor' => array_sum(array_column($articulos, 'deco_valor')), 'detalle' => $articulos,
                'plazo' => 4, 'porcentaje' => 10, 'articulos' => count($articulos).' artículo(s)'], 'Cliente de varios años', $cajero, 'p_cajero', DUENO, 'contratos');
        } catch (PeticionInvalida $e) {
            return $e->getMessage();
        }
    };
    $poner('contrato_valor_aprueba', 5000000);

    // ---------------------------------------------------------------- 1. el valor sugerido
    $sugerido = fn (mixed $peso, mixed $oro, int $subgrupo): mixed => $uno('SELECT dipei.fn_valor_sugerido(?, ?, ?::numeric, ?::numeric)::float', [DUENO, $subgrupo, $peso, $oro]);
    verificar('peso total, o el del oro si se escribió, por el valor por gramo', [$sugerido('5', null, $con), $sugerido('5', '0', $con), $sugerido('5', '3.25', $con)], [500000, 500000, 325000]);
    verificar('sin precio, sin peso o sin pureza no hay sugerido', [$sugerido('5', null, $sin), $sugerido(null, null, $con), $sugerido('0', '0', $con), $sugerido('5', null, 0)], [null, null, null, null]);

    // ---------------------------------------------------------------- 2. el límite
    $poner('contrato_sugerido_aprueba', 0);
    verificar('apagada la regla, nada cambia', $rechazo(fn () => $guardar([$art(100000)], $cajero)), '');
    $poner('contrato_sugerido_aprueba', 1);
    verificar('un peso por encima del sugerido se guarda sin aprobación', [$rechazo(fn () => $guardar([$art(500001)], $cajero)), $altos->hastaElSugerido(1, DUENO, [$art(500001)])], ['', []]);
    $antes = $todo();
    $falta = fn (string $valor): string => 'El artículo CADENA vale $ '.$valor.' y su valor sugerido es $ 500.000. Por el valor sugerido o por menos lo debe aprobar un administrador. Pida la aprobación con el motivo y guarde el contrato cuando esté aprobado.';
    verificar('igual o por debajo, un cajero no lo guarda', [$rechazo(fn () => $guardar([$art(500000)], $cajero)), $rechazo(fn () => $guardar([$art(499999)], $cajero))], [$falta('500.000'), $falta('499.999')]);
    verificar('basta un artículo, aunque el total pase del sugerido', $rechazo(fn () => $guardar([$art(900000), $art(500000, ['conse' => 2])], $cajero)) !== '');
    verificar('en contratos mayores también', $rechazo(fn () => $guardar([$art(500000)], $cajero, ['tipo' => 3])) !== '');
    verificar('los rechazos no dejaron contratos, artículos ni caja', $todo(), $antes);
    verificar('no cambia la compra directa, lo que no tiene sugerido ni el contrato que nace de un abono', [
        $rechazo(fn () => $guardar([$art(100000)], $cajero, ['tipo' => 2])), $rechazo(fn () => $guardar([$art(100000, ['subgrupo' => $sin])], $cajero)),
        $rechazo(fn () => $guardar([$art(100000, ['peso' => '0'])], $cajero)), $rechazo(fn () => $guardar([$art(100000)], $cajero, ['sufijo' => 2])),
    ], ['', '', '', '']);
    verificar('un administrador lo guarda directamente y queda a su nombre', $aprobacion($guardar([$art(400000)], $admin)), ['quien' => $admin, 'valor' => 400000, 'peticion' => null]);
    $id = $guardar([$art(6000000), $art(300000, ['conse' => 2])], $admin);
    verificar('con las dos reglas a la vez queda una sola constancia', $uno('SELECT count(*) FROM dipei.contrato_alto WHERE fk_compra = ?', [$id]), 1);

    // ---------------------------------------------------------------- 3. pedir y aprobar
    verificar('por encima del sugerido no se puede pedir', is_string($pedir([$art(500001)])));
    $peticion = $pedir([$art(450000)]);
    verificar('la petición muestra el valor y el sugerido', str_contains((string) $uno('SELECT peticion_resumen FROM dipei.peticion WHERE peticion_id = ?', [$peticion]), 'CADENA por $ 450.000 (sugerido $ 500.000)'));
    verificar('pendiente todavía no sirve', $rechazo(fn () => $guardar([$art(450000)], $cajero)), $falta('450.000'));
    $peticiones->aprobar((int) $peticion, $gestor);
    verificar('aprobada sirve por ese valor y no por otro', $rechazo(fn () => $guardar([$art(440000)], $cajero)), 'El administrador aprobó un contrato de $ 450.000 para este cliente y este vale $ 440.000. Pida la aprobación de nuevo.');
    verificar('un contrato por encima del sugerido no la gasta', [$rechazo(fn () => $guardar([$art(600000)], $cajero)), $altos->aprobado(PERSONA, DUENO, 1)], ['', 450000]);
    $id = $guardar([$art(450000)], $cajero);
    verificar('se guarda y queda anotado quién aprobó y con qué petición', $aprobacion($id), ['quien' => $admin, 'valor' => 450000, 'peticion' => $peticion]);
    verificar('no sirve otra vez', $rechazo(fn () => $guardar([$art(450000)], $cajero)), $falta('450.000'));
    $grande = [$art(5500000), $art(450000, ['conse' => 2])];
    $peticiones->aprobar((int) $pedir($grande), $gestor);
    verificar('contrato alto con un artículo por debajo: exige el valor exacto', $rechazo(fn () => $guardar([$art(5500000), $art(440000, ['conse' => 2])], $cajero)) !== '');
    verificar('y con el valor aprobado se guarda con la misma aprobación', $aprobacion($guardar($grande, $cajero))['valor'], 5950000);

    // ---------------------------------------------------------------- 4. modificar
    $id = $guardar([$art(700000)], $cajero);
    $cambiar = fn (int $usuario, int $valor, ?array $nuevos, string $quitar = ''): mixed => $modificar->modificar([$id, DUENO, $usuario, AVALUADOR, '2026-12-01', 4, $valor, 10, '', 'PRUEBA', null, $quitar], $nuevos, 1, $id);
    verificar('un cajero no agrega un artículo por debajo del sugerido', $rechazo(fn () => $cambiar($cajero, 900000, [$art(200000, ['conse' => 2])])),
        'El artículo CADENA quedaría en $ 200.000 y su valor sugerido es $ 500.000. Un artículo por el valor sugerido o por menos solo lo puede agregar un administrador.');
    verificar('sí por encima', $rechazo(fn () => $cambiar($cajero, 1300000, [$art(600000, ['conse' => 2])])), '');
    verificar('y corrige otros datos sin tocar los artículos', $rechazo(fn () => $cambiar($cajero, 0, null)), '');
    verificar('un administrador sí lo agrega', $rechazo(fn () => $cambiar($admin, 1500000, [$art(200000, ['conse' => 3])])), '');
} finally {
    DB::rollBack();
    foreach ($secuencias as $s) {
        DB::select('SELECT setval(?::regclass, ?, ?::integer = 1)', [$s->s, $s->valor, $s->usada]);
    }
}
printf("\n%s: %d comprobaciones, %d fallas\n", $fallas ? 'HAY FALLAS' : 'TODO CUADRA', $hechas, $fallas);
exit($fallas ? 1 : 0);
