<?php

namespace App\Support\Asistente;

use Carbon\CarbonImmutable;

/**
 * Fechas de una pregunta en español ("ayer", "del 1 al 15 de diciembre", "noviembre", "últimos 7 días"). Si el texto trae
 * una fecha que no se entiende o que no existe, lo dice en vez de responder con otra.
 */
final class Periodo
{
    private const MESES = ['enero' => 1, 'febrero' => 2, 'marzo' => 3, 'abril' => 4, 'mayo' => 5, 'junio' => 6, 'julio' => 7,
        'agosto' => 8, 'septiembre' => 9, 'setiembre' => 9, 'octubre' => 10, 'noviembre' => 11, 'diciembre' => 12];

    private const SIN_SOPORTE = '/\b(trimestres?|semestres?|quincenas?|bimestres?|fin de semana|lunes|martes|miercoles|jueves|viernes|sabado|domingo|pasado manana)\b/';

    /**
     * @param  string  $texto  ya normalizado (Intencion::normalizar)
     * @param  string  $hoy  fecha de trabajo, AAAA-MM-DD
     * @return array{0: string, 1: string}|null [desde, hasta]; null si la pregunta no habla de fechas
     *
     * @throws ConsultaRechazada
     */
    public static function de(string $texto, string $hoy): ?array
    {
        $periodo = self::buscar($texto, CarbonImmutable::parse($hoy));
        if ($periodo === null) {
            return null;
        }
        [$desde, $hasta] = $periodo;
        if ($desde > $hasta) {
            throw new ConsultaRechazada('La fecha inicial ('.self::legible($desde).') es posterior a la final ('.self::legible($hasta).').');
        }
        if ($desde > $hoy) {
            throw new ConsultaRechazada('El '.self::legible($desde).' es posterior a su fecha de trabajo ('.self::legible($hoy).'): todavía no hay cifras.');
        }
        self::exigirMaximo($desde, $hasta);

        return [$desde, min($hasta, $hoy)];
    }

    /** @return array{0: string, 1: string}|null */
    private static function buscar(string $texto, CarbonImmutable $hoy): ?array
    {
        $meses = implode('|', array_keys(self::MESES));
        $dia = fn (CarbonImmutable $d): string => $d->format('Y-m-d');

        // "del 1 al 15 de diciembre de 2026"
        if (preg_match("/\b(\d{1,2})(?: al?| hasta(?: el)?| y(?: el)?) (\d{1,2}) de ($meses)(?: (?:de |del )?(\d{4}))?\b/", $texto, $p)) {
            $anio = $p[4] ?? null;

            return [self::diaDelMes((int) $p[1], $p[3], $anio, $hoy), self::diaDelMes((int) $p[2], $p[3], $anio, $hoy)];
        }

        $fechas = [];
        preg_match_all("/\b(?:(\d{4})-(\d{1,2})-(\d{1,2})|(\d{1,2})[\/-](\d{1,2})[\/-](\d{4})|(\d{1,2}) de ($meses)(?: (?:de |del )?(\d{4}))?)\b/", $texto, $todas, PREG_SET_ORDER);
        foreach ($todas as $p) {
            $fechas[] = match (true) {
                $p[1] !== '' => self::fecha((int) $p[1], (int) $p[2], (int) $p[3]),
                $p[4] !== '' => self::fecha((int) $p[6], (int) $p[5], (int) $p[4]),
                default => self::diaDelMes((int) $p[7], $p[8], $p[9] ?? null, $hoy),
            };
        }
        if (count($fechas) > 2) {
            throw new ConsultaRechazada('Encontré más de dos fechas. Pregunte por un día o por un rango, por ejemplo "del 1 al 15 de diciembre".');
        }
        if ($fechas) {
            // "desde el 1 de diciembre" llega hasta hoy
            return [$fechas[0], $fechas[1] ?? (preg_match('/\bdesde\b/', $texto) ? $dia($hoy) : $fechas[0])];
        }

        if (preg_match(self::SIN_SOPORTE, $texto, $p)) {
            throw new ConsultaRechazada('No sé qué fechas son "'.$p[1].'". Escriba el rango, por ejemplo "del 1 al 15 de diciembre".');
        }
        if (preg_match('/\b\d{1,2}\/\d{1,2}\b/', $texto)) {
            throw new ConsultaRechazada('Escriba la fecha completa, por ejemplo 05/12/2026 o "5 de diciembre".');
        }
        if (preg_match('/\bultimos (\d{1,3}) dias\b/', $texto, $p) && (int) $p[1] > 0) {
            return [$dia($hoy->subDays((int) $p[1] - 1)), $dia($hoy)];
        }
        if (preg_match('/\b(antier|anteayer|antes de ayer)\b/', $texto)) {
            return [$dia($hoy->subDays(2)), $dia($hoy->subDays(2))];
        }
        if (preg_match('/\bayer\b/', $texto)) {
            return [$dia($hoy->subDay()), preg_match('/\bhoy\b/', $texto) ? $dia($hoy) : $dia($hoy->subDay())];
        }
        if (preg_match('/\b(hoy|del dia|de este dia)\b/', $texto)) {
            return [$dia($hoy), $dia($hoy)];
        }
        if (preg_match('/\b(semana pasada|semana anterior|ultima semana)\b/', $texto)) {
            $lunes = $hoy->startOfWeek(CarbonImmutable::MONDAY)->subWeek();

            return [$dia($lunes), $dia($lunes->addDays(6))];
        }
        if (preg_match('/\bsemana\b/', $texto)) {
            return [$dia($hoy->startOfWeek(CarbonImmutable::MONDAY)), $dia($hoy)];
        }
        if (preg_match('/\b(mes pasado|mes anterior|ultimo mes)\b/', $texto)) {
            $mes = $hoy->startOfMonth()->subMonth();

            return [$dia($mes), $dia($mes->endOfMonth())];
        }
        if (preg_match_all("/\b($meses)\b(?: (?:de |del )?(\d{4})\b)?/", $texto, $p, PREG_SET_ORDER)) {
            // "de octubre a noviembre" es un rango; "octubre y diciembre" no
            if (count($p) > 2 || (count($p) === 2 && ! preg_match("/\b(?:$meses)(?: (?:de |del )?\d{4})? (?:a|hasta) (?:$meses)\b/", $texto))) {
                throw new ConsultaRechazada('Pregunte por un mes a la vez, o por un rango seguido, por ejemplo "de octubre a noviembre".');
            }
            $ultimo = $p[count($p) - 1];
            $fin = CarbonImmutable::parse(self::diaDelMes(1, $ultimo[1], $ultimo[2] ?? null, $hoy));
            $inicio = CarbonImmutable::parse(self::diaDelMes(1, $p[0][1], $p[0][2] ?? null, $hoy));
            if ($inicio > $fin && ($p[0][2] ?? '') === '') {
                $inicio = $inicio->subYear();
            }

            return [$dia($inicio), $dia($fin->endOfMonth())];
        }
        if (preg_match('/\b(este mes|del mes|en el mes|mes actual|mensual)\b/', $texto)) {
            return [$dia($hoy->startOfMonth()), $dia($hoy)];
        }
        if (preg_match('/\b(ano pasado|ano anterior)\b/', $texto)) {
            return [$dia($hoy->startOfYear()->subYear()), $dia($hoy->startOfYear()->subDay())];
        }
        if (preg_match('/\b(este ano|del ano|en el ano|ano actual|anual)\b/', $texto)) {
            return [$dia($hoy->startOfYear()), $dia($hoy)];
        }
        if (preg_match('/\b(?:ano |de |del |en )(20\d{2})\b/', $texto, $p)) {
            return [$p[1].'-01-01', $p[1].'-12-31'];
        }

        return null;
    }

    /** Sin año: la última vez que pasó esa fecha ("5 de diciembre" en enero es el del año anterior). */
    private static function diaDelMes(int $dia, string $mes, ?string $anio, CarbonImmutable $hoy): string
    {
        $numero = self::MESES[$mes];
        $elegido = $anio !== null && $anio !== '' ? (int) $anio : ($numero > $hoy->month ? $hoy->year - 1 : $hoy->year);

        return self::fecha($elegido, $numero, $dia);
    }

    private static function fecha(int $anio, int $mes, int $dia): string
    {
        if ($anio < 2000 || $anio > 2100 || ! checkdate($mes, $dia, $anio)) {
            throw new ConsultaRechazada(sprintf('La fecha %02d/%02d/%d no existe. Revísela y pregunte otra vez.', $dia, $mes, $anio));
        }

        return sprintf('%04d-%02d-%02d', $anio, $mes, $dia);
    }

    public static function esFecha(string $fecha): bool
    {
        return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $fecha, $p) === 1 && checkdate((int) $p[2], (int) $p[3], (int) $p[1]);
    }

    /** @throws ConsultaRechazada */
    public static function exigirMaximo(string $desde, string $hasta): void
    {
        if (CarbonImmutable::parse($desde)->diffInDays(CarbonImmutable::parse($hasta)) >= Consulta::MAXIMO_DIAS) {
            throw new ConsultaRechazada('Puedo consultar hasta un año a la vez. Escriba un rango más corto.');
        }
    }

    /** "19/12/2026" */
    public static function legible(string $fecha): string
    {
        return implode('/', array_reverse(explode('-', $fecha)));
    }

    /** "del 01/12/2026 al 19/12/2026" o "del 19/12/2026" */
    public static function rango(string $desde, string $hasta): string
    {
        return 'del '.self::legible($desde).($desde === $hasta ? '' : ' al '.self::legible($hasta));
    }
}
