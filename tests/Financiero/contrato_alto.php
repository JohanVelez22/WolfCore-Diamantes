<?php

/**
 * WCD-FIN-015 y WCD-CON-002 · Contrato de valor alto aprobado por un administrador y precontratos (R-013 y R-014).
 *
 * Con las funciones reales: desde qué valor se pide, que un rechazo no deje contrato, caja ni número gastado, que la aprobación
 * sirva una vez y solo para ese cliente, sede, tipo y valor, que no se pueda saltar por Modificar, y que un abono a capital y una
 * compra directa sigan igual. Después, que ocultar o eliminar un precontrato no mueva el consecutivo.
 *
 * Todo pasa en UNA transacción que se deshace; las secuencias vuelven a su valor. Solo datos sintéticos.
 * Uso (copia cuyo nombre termine en _prueba con las migraciones de database/sql; lee .env.paridad):
 *   php tests/Financiero/contrato_alto.php
 */

use App\Services\Compras\ComprasService;
use App\Services\Compras\ContratoAltoService;
use App\Services\Peticiones\PeticionesService;
use App\Support\Configuracion;
use App\Support\Peticiones\PeticionInvalida;
use App\Support\Peticiones\TipoPeticion;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

const DUENO = 13;
const OTRA_SEDE = 16;
const PERSONA = 970302; // Lejos del consecutivo automático: con otras pruebas en la base llegaba justo a 990302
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
    // Un cajero y dos administradores sintéticos: no dependen de los usuarios de la copia
    $crearUsuario = fn (string $nombre, bool $admin): int => (int) $uno('INSERT INTO dipei.usuario (usuario_usuario, usuario_password, usuario_admin, fk_negocio_id) VALUES (?, ?, ?, ?) RETURNING usuario_id', [$nombre, 'x', $admin ? 'true' : 'false', DUENO]);
    [$cajero, $admin, $otroAdmin] = [$crearUsuario('p_cajero', false), $crearUsuario('p_admin', true), $crearUsuario('p_admin2', true)];
    DB::insert('INSERT INTO dipei.persona (persona_id, fk_ciudad, persona_cedula, persona_nombre, persona_apellido, persona_direccion, persona_telefono, persona_email, persona_fecha)
        VALUES ('.PERSONA.", 66001, 'PARIDAD302', 'CLIENTE', 'DE PARIDAD', 'CALLE 302', '3020000000', 'cliente@prueba.local', '2026-01-01') ON CONFLICT (persona_id) DO NOTHING");
    DB::insert('INSERT INTO dipei.avaluador (avaluador_id, avaluador_fecha_creacion, fk_negocio, avaluador_nombre, avaluador_direccion, avaluador_telefono, avaluador_estado)
        VALUES ('.AVALUADOR.", '2026-01-01', ".DUENO.", 'AVALUADOR PARIDAD', 'CALLE 1 # 2-3', '3000000000', true) ON CONFLICT (avaluador_id) DO NOTHING");
    $otra = (int) $uno("INSERT INTO dipei.persona (fk_ciudad, persona_cedula, persona_nombre, persona_apellido, persona_direccion, persona_telefono, persona_email) VALUES (66001, 'PARIDAD303', 'OTRO', 'CLIENTE', 'CALLE 303', '3030000000', 'otro@prueba.local') RETURNING persona_id");
    $contrato = fn (int $valor, int $usuario, array $c = []): int => (int) $uno("SELECT dipei.fn_compra_nueva(?, ?, ?, ?, ?, ?, '2026-12-01', 4, ?, 10, 'PRUEBA FIN-015', '47', 1, ?, ?, 0, ?, '2026-12-01')",
        [$c['persona'] ?? PERSONA, $c['sede'] ?? DUENO, $usuario, AVALUADOR, $c['numero'] ?? 990630001, $c['tipo'] ?? 1, $valor, $c['origen'] ?? null, ($c['vencida'] ?? false) ? 'true' : 'false', $c['sufijo'] ?? 1]);
    $todo = fn (): array => (array) DB::selectOne('SELECT (SELECT count(*) FROM dipei.compra) AS compras, (SELECT count(*) FROM dipei.caja) AS caja, (SELECT coalesce(sum(caja_egreso), 0) FROM dipei.caja) AS egreso');
    $altos = app(ContratoAltoService::class);
    $peticiones = app(PeticionesService::class);
    $gestor = ['id' => $admin, 'usuario' => 'p_admin', 'negocio' => DUENO, 'fechaMin' => '2026-01-01', 'fechaMax' => '2026-12-31'];
    $pedir = function (int $valor, array $c = []) use ($peticiones, $cajero): int|string {
        try {
            return $peticiones->crear(TipoPeticion::ContratoAlto, ['persona' => $c['persona'] ?? PERSONA, 'cedula' => 'PARIDAD302', 'tipo_compra' => $c['tipo'] ?? 1, 'valor' => $valor,
                'plazo' => 4, 'porcentaje' => 10, 'articulos' => '1 artículo: CADENA'], $c['motivo'] ?? 'Cliente de varios años', $cajero, 'p_cajero', DUENO, 'contratos');
        } catch (PeticionInvalida $e) {
            return $e->getMessage();
        }
    };

    // ---------------------------------------------------------------- 1. desde qué valor
    $poner('contrato_valor_aprueba', 0);
    verificar('con 0 no se pide aprobación a nadie', $rechazo(fn () => $contrato(9000000, $cajero)), '');
    $poner('contrato_valor_aprueba', 5000000);
    verificar('$4.999.999 se guarda sin aprobación', $rechazo(fn () => $contrato(4999999, $cajero)), '');
    $antes = $todo();
    $falta = 'Un contrato desde $ 5.000.000 lo debe aprobar un administrador y este vale $ 5.000.000. Pida la aprobación con el motivo y guárdelo cuando esté aprobado.';
    verificar('$5.000.000 de un cajero se rechaza', $rechazo(fn () => $contrato(5000000, $cajero)), $falta);
    verificar('en mayores y vehículos también', [$rechazo(fn () => $contrato(5000000, $cajero, ['tipo' => 3])), $rechazo(fn () => $contrato(5000000, $cajero, ['tipo' => 4]))], [$falta, $falta]);
    verificar('decir que viene de otro contrato o de vencidas no lo salta', [$rechazo(fn () => $contrato(5000000, $cajero, ['origen' => 1, 'numero' => 990639001])), $rechazo(fn () => $contrato(5000000, $cajero, ['vencida' => true, 'numero' => 990639002]))], [$falta, $falta]);
    verificar('los rechazos no dejaron contratos ni caja', $todo(), $antes);
    verificar('la compra directa no cambia', [$rechazo(fn () => $contrato(8000000, $cajero, ['tipo' => 2])), $rechazo(fn () => $contrato(8000000, $cajero, ['tipo' => 5]))], ['', '']);
    $id = $contrato(6000000, $otroAdmin);
    verificar('un administrador lo guarda directamente y queda a su nombre', (array) DB::selectOne('SELECT fk_usuario_aprueba AS quien, contratado::float AS valor, fk_peticion AS peticion FROM dipei.contrato_alto WHERE fk_compra = ?', [$id]),
        ['quien' => $otroAdmin, 'valor' => 6000000, 'peticion' => null]);
    DB::update('UPDATE dipei.usuario SET usuario_estado = false WHERE usuario_id = ?', [$otroAdmin]);
    verificar('un administrador inactivo no', $rechazo(fn () => $contrato(6000000, $otroAdmin)) !== '');

    // ---------------------------------------------------------------- 2. pedir y aprobar
    verificar('pedir por menos del valor o con un motivo corto no se acepta', [is_string($pedir(4999999)), is_string($pedir(6000000, ['motivo' => 'corto']))], [true, true]);
    $peticion = $pedir(6000000);
    verificar('la petición queda pendiente y no se repite', [is_int($peticion), $pedir(7000000)], [true, 'Este cliente ya tiene un contrato en revisión. Espere la respuesta del administrador.']);
    verificar('pendiente todavía no sirve', $rechazo(fn () => $contrato(6000000, $cajero)) !== '');
    $peticiones->rechazar((int) $peticion, $gestor, 'No aplica');
    verificar('rechazada tampoco', $rechazo(fn () => $contrato(6000000, $cajero)) !== '');
    $peticion = $pedir(6000000);
    verificar('un cajero no la puede resolver ni entrando a la base', $rechazo(fn () => DB::update("UPDATE dipei.peticion SET peticion_estado = 'aprobada', fk_usuario_resuelve = ? WHERE peticion_id = ?", [$cajero, $peticion])) !== '');
    verificar('aprobada: queda autorizado ese valor', [$peticiones->aprobar((int) $peticion, $gestor)['estado'], $altos->aprobado(PERSONA, DUENO, 1)], ['aprobada', 6000000]);
    verificar('no sirve para más valor, otro cliente, otra sede ni otro tipo', [
        $rechazo(fn () => $contrato(6000001, $cajero)), $rechazo(fn () => $contrato(6000000, $cajero, ['persona' => $otra])) !== '',
        $rechazo(fn () => $contrato(6000000, $cajero, ['sede' => OTRA_SEDE])) !== '', $rechazo(fn () => $contrato(6000000, $cajero, ['tipo' => 3])) !== '',
    ], ['El administrador aprobó un contrato hasta por $ 6.000.000 para este cliente, no por $ 6.000.001.', true, true, true]);
    $peticion2 = $pedir(5500000);
    $peticiones->aprobar((int) $peticion2, $gestor);
    verificar('una aprobación nueva reemplaza la anterior', [$altos->aprobado(PERSONA, DUENO, 1), $rechazo(fn () => $contrato(6000000, $cajero)) !== ''], [5500000, true]);
    $id = $contrato(5200000, $cajero);
    verificar('se guarda por un valor menor al aprobado y queda anotado', (array) DB::selectOne('SELECT fk_usuario_aprueba AS quien, contratado::float AS valor, fk_peticion AS peticion FROM dipei.contrato_alto WHERE fk_compra = ?', [$id]),
        ['quien' => $admin, 'valor' => 5200000, 'peticion' => $peticion2]);
    verificar('la aprobación no sirve otra vez, ni revive la anterior', $rechazo(fn () => $contrato(5000000, $cajero)), $falta);

    // ---------------------------------------------------------------- 3. modificar y abonar
    $modificar = fn (int $id, int $usuario, int $valor): string => (string) $uno("SELECT dipei.fn_compra_modificar(?, ?, ?, ?, '2026-12-01', 4, ?, 10, '', 'PRUEBA', NULL, '')", [$id, DUENO, $usuario, AVALUADOR, $valor]);
    $bajo = $contrato(1000000, $cajero);
    verificar('un cajero no sube un contrato a ese valor por Modificar', str_contains($rechazo(fn () => $modificar($bajo, $cajero, 5000000)), 'solo lo puede subir a ese valor un administrador'));
    verificar('sí lo sube por debajo de ese valor', $rechazo(fn () => $modificar($bajo, $cajero, 4000000)), '');
    verificar('un administrador sí', $rechazo(fn () => $modificar($bajo, $admin, 9000000)), '');
    verificar('un cajero corrige otro dato de un contrato alto sin cambiar su valor', [$rechazo(fn () => $modificar($bajo, $cajero, 9000000)), $rechazo(fn () => $modificar($bajo, $cajero, 0))], ['', '']);
    verificar('el contrato que nace de un abono a capital no pide aprobación', $rechazo(fn () => $contrato(8000000, $cajero, ['sufijo' => 2])), '');

    // ---------------------------------------------------------------- 4. precontratos
    $servicio = app(ComprasService::class);
    $numero = fn (): int => $servicio->numeroContrato(1, DUENO);
    $consecutivo = $numero();
    $pre = fn (int $dias): int => (int) $uno("INSERT INTO dipei.compra_tmp (fk_negocio, fk_usuario, fk_avaluador, fk_persona, compra_fechaco, compra_plazo, compra_valactual, fecha_creacion_compra, fk_tipo_compra, deco_tmp)
        VALUES (?, ?, ?, ?, '2026-12-01', 4, 800000, now() - make_interval(days => ?), 1, '{\"Articulos\":[{\"detalle\":\"ANILLO\"},{\"detalle\":\"CADENA\"}]}') RETURNING compra_tmp_id", [DUENO, $cajero, AVALUADOR, $otra, $dias]);
    [$hoy, $siete, $ocho] = [$pre(0), $pre(7), $pre(8)];
    $lista = function (int $dias, int $sede = DUENO) use ($servicio, $hoy, $siete, $ocho): array {
        return array_values(array_map(fn (array $p): array => [$p['dias'], $p['anterior']], array_filter($servicio->listaPrecontratos(1, $sede, $dias), fn (array $p): bool => in_array($p['id'], [$hoy, $siete, $ocho], true))));
    };
    verificar('a los 8 días pasa a los anteriores; antes no', $lista(8), [[0, false], [7, false], [8, true]]);
    verificar('con 0 días no se oculta ninguno', array_column($lista(0), 1), [false, false, false]);
    verificar('otra sede no los ve', $lista(8, OTRA_SEDE), []);
    verificar('guardar precontratos no mueve el consecutivo', $numero(), $consecutivo);
    DB::delete('DELETE FROM dipei.compra_tmp WHERE compra_tmp_id = ?', [$ocho]);
    verificar('eliminar uno tampoco', [$numero(), count($lista(8))], [$consecutivo, 2]);
} finally {
    DB::rollBack();
    foreach ($secuencias as $s) {
        DB::select('SELECT setval(?::regclass, ?, ?::integer = 1)', [$s->s, $s->valor, $s->usada]);
    }
}
printf("\n%s: %d comprobaciones, %d fallas\n", $fallas ? 'HAY FALLAS' : 'TODO CUADRA', $hechas, $fallas);
exit($fallas ? 1 : 0);
