<?php

namespace App\Support\Asistente;

/**
 * Lo que se va a consultar, ya entendido y validado: temas, operaciones, periodo y sedes. Es lo único que sale de un
 * Interprete; las cifras las pone después ConsultaSedesService desde la base (WCD-AI-004).
 */
final readonly class Consulta
{
    public const TEMAS = ['caja', 'operaciones', 'cartera', 'almacen', 'deudas'];

    public const OPERACIONES = ['contratos', 'renovaciones', 'retroventas', 'ventas', 'abonos', 'compras'];

    public const FORMATOS = ['xlsx', 'pdf', 'txt'];

    /** Días que cabe pedir de una vez (un año completo) */
    public const MAXIMO_DIAS = 366;

    /**
     * @param  list<string>  $temas
     * @param  list<string>  $operaciones
     * @param  list<int>  $sedes
     * @param  list<string>  $ignoradas  palabras de la pregunta que no se tuvieron en cuenta
     */
    public function __construct(
        public array $temas,
        public array $operaciones,
        public string $desde,
        public string $hasta,
        public array $sedes,
        public bool $todas = false,
        public ?string $formato = null,
        public bool $simple = false,
        public array $ignoradas = [],
    ) {}

    /** @return array<string, string> parámetros de diamantes_ai/archivo; al volver se validan otra vez con desdeParametros() */
    public function parametros(): array
    {
        return ['temas' => implode(',', $this->temas), 'operaciones' => implode(',', $this->operaciones),
            'desde' => $this->desde, 'hasta' => $this->hasta, 'sedes' => $this->todas ? 'todas' : implode(',', $this->sedes)];
    }

    /**
     * Arma la consulta de una descarga. Nada de lo que llega se da por bueno: temas y operaciones de la lista, fechas
     * reales y sedes que el usuario puede ver.
     *
     * @param  array<string, mixed>  $datos
     *
     * @throws ConsultaRechazada
     */
    public static function desdeParametros(array $datos, ContextoConsulta $contexto): self
    {
        $lista = fn (string $clave): array => is_string($datos[$clave] ?? null) ? array_values(array_unique(array_filter(explode(',', $datos[$clave]), fn (string $v): bool => $v !== ''))) : [];
        $temas = $lista('temas');
        $operaciones = $lista('operaciones');
        $desde = is_string($datos['desde'] ?? null) ? $datos['desde'] : '';
        $hasta = is_string($datos['hasta'] ?? null) ? $datos['hasta'] : '';
        if ($temas === [] || array_diff($temas, self::TEMAS) || array_diff($operaciones, self::OPERACIONES)
            || ! Periodo::esFecha($desde) || ! Periodo::esFecha($hasta) || $desde > $hasta) {
            throw new ConsultaRechazada('La descarga no es válida. Vuelva a hacer la pregunta.');
        }
        Periodo::exigirMaximo($desde, $hasta);
        $todas = ($datos['sedes'] ?? null) === 'todas';
        $sedes = $todas ? array_keys($contexto->permitidas()) : array_map('intval', $lista('sedes'));
        if ($sedes === []) {
            throw new ConsultaRechazada('Falta la sucursal de la descarga. Vuelva a hacer la pregunta.');
        }
        $contexto->exigirPermitidas($sedes);

        return new self($temas, $operaciones, $desde, $hasta, $sedes, $todas);
    }
}
