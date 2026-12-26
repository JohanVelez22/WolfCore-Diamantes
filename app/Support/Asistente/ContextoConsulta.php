<?php

namespace App\Support\Asistente;

use App\Support\CodeIgniter\SesionCi;

/**
 * Quién pregunta y desde dónde. Un administrador puede ver todas las sedes de su lista (las mismas a las que puede
 * cambiarse con F2); cualquier otro usuario, solo la sede en la que está trabajando.
 */
final readonly class ContextoConsulta
{
    /** @param array<int, string> $sedes id => "D01- NOMBRE", todas las que existen (para reconocerlas aunque no pueda verlas) */
    public function __construct(public array $sedes, public int $actual, public string $fecha, public bool $administrador) {}

    public static function deSesion(SesionCi $sesion): self
    {
        $actual = (int) $sesion->get('negocioId');
        $sedes = [];
        foreach ((array) $sesion->get('negocios', []) as $id => $nombre) {
            $sedes[(int) $id] = html_entity_decode((string) $nombre, ENT_QUOTES);
        }
        $sedes[$actual] ??= $sesion->get('negocioCodigo').'- '.$sesion->get('negocio');
        $fecha = (string) $sesion->get('fechaUsuario');

        return new self($sedes, $actual, Periodo::esFecha($fecha) ? $fecha : date('Y-m-d'), $sesion->get('admin') === 't');
    }

    /** @return array<int, string> */
    public function permitidas(): array
    {
        return $this->administrador ? $this->sedes : [$this->actual => $this->sedes[$this->actual]];
    }

    /**
     * @param  list<int>  $sedes
     *
     * @throws ConsultaRechazada
     */
    public function exigirPermitidas(array $sedes): void
    {
        if (array_diff($sedes, array_keys($this->permitidas()))) {
            throw new ConsultaRechazada('Su usuario solo puede consultar la sucursal en la que está trabajando ('.$this->nombre($this->actual).'). Las demás las ve un administrador.');
        }
    }

    public function codigo(int $sede): string
    {
        return trim(explode('-', $this->sedes[$sede] ?? (string) $sede, 2)[0]);
    }

    /** "D04 · COMPRAVENTA EL DIAMANTE NO4" */
    public function nombre(int $sede): string
    {
        $partes = array_map('trim', explode('-', $this->sedes[$sede] ?? 'Sede '.$sede, 2));

        return implode(' · ', array_filter($partes, fn (string $p): bool => $p !== ''));
    }
}
