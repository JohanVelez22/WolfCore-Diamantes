<?php

namespace App\Services\Avisos;

use App\Support\Avisos\Canal;
use App\Support\Avisos\TipoAviso;
use App\Support\CodeIgniter\ConsultaCi;

/**
 * Avisos a administradores y gerencia (WCD-NOT-001): lee los eventos nuevos de dipei.evento (los escriben
 * CodeIgniter y Laravel), se queda con anulaciones, bajas y modificaciones, y manda un mensaje por cada operación
 * a cada destinatario configurado. Solo lee la base; recuerda hasta qué evento avisó en storage/app/avisos.
 * No incluye datos del cliente (nombre, cédula, teléfono): solo sede, usuario, número de registro y observación.
 */
class AvisosService
{
    private const LIMITE = 500;

    private const LARGO_OBSERVACION = 120;

    public function __construct(private Canal $canal, private ?string $archivoCursor = null)
    {
        $this->archivoCursor ??= storage_path('app/avisos/ultimo_evento.txt');
    }

    /**
     * Destinatarios de config('wolfcore.avisos.destinatarios'): "Nombre|canal|destino;Nombre|canal|destino".
     *
     * @return list<array{nombre: string, canal: string, destino: string}>
     */
    public function destinatarios(): array
    {
        $lista = [];
        foreach (explode(';', (string) config('wolfcore.avisos.destinatarios', '')) as $parte) {
            $campos = array_map('trim', explode('|', $parte));
            if (count($campos) === 3 && in_array($campos[1], ['whatsapp', 'telegram'], true) && $campos[2] !== '') {
                $lista[] = ['nombre' => $campos[0], 'canal' => $campos[1], 'destino' => $campos[2]];
            }
        }

        return $lista;
    }

    /**
     * Avisa las operaciones nuevas desde el último evento avisado (o desde $desde). La primera vez, sin $desde,
     * solo marca el punto de partida: no manda el historial.
     *
     * @return array{desde: int, hasta: int, mensajes: list<string>, enviados: int}
     */
    public function procesar(?int $desde = null, bool $enviar = true): array
    {
        $tope = $this->ultimoEventoDeLaBase();
        $desde ??= $this->cursor();
        if ($desde === null) {
            $this->guardarCursor($tope);

            return ['desde' => $tope, 'hasta' => $tope, 'mensajes' => [], 'enviados' => 0];
        }
        $eventos = $this->eventos($desde, $tope);
        $hasta = $eventos ? (int) end($eventos)->evento_id : $desde;
        $mensajes = $this->mensajes($eventos);
        $enviados = 0;
        if ($enviar) {
            foreach ($mensajes as $texto) {
                foreach ($this->destinatarios() as $destinatario) {
                    $enviados += $this->canal->enviar($destinatario, $texto)['ok'] ? 1 : 0;
                }
            }
            $this->guardarCursor($hasta);
        }

        return ['desde' => $desde, 'hasta' => $hasta, 'mensajes' => $mensajes, 'enviados' => $enviados];
    }

    /**
     * Manda un texto ya armado a todos los destinatarios (avisos de la bandeja de peticiones). Devuelve cuántos salieron.
     */
    public function avisarTexto(string $texto): int
    {
        $enviados = 0;
        foreach ($this->destinatarios() as $destinatario) {
            $enviados += $this->canal->enviar($destinatario, $texto."\nWolfCore Diamantes · aviso automático")['ok'] ? 1 : 0;
        }

        return $enviados;
    }

    /**
     * Un mensaje por operación: los eventos de una misma petición (evento_peticion) se avisan una sola vez.
     *
     * @param  list<object>  $eventos
     * @return list<string>
     */
    public function mensajes(array $eventos): array
    {
        $vistos = [];
        $mensajes = [];
        foreach ($eventos as $e) {
            $tipo = TipoAviso::de((string) $e->evento_tabla, $e->evento_descripcion);
            $clave = $e->evento_peticion ?: 'evento-'.$e->evento_id;
            if ($tipo === null || isset($vistos[$clave])) {
                continue;
            }
            $vistos[$clave] = true;
            $mensajes[] = $this->texto($tipo, $e);
        }

        return $mensajes;
    }

    private function texto(TipoAviso $tipo, object $e): string
    {
        $registro = $e->evento_compra ?: $e->evento_key;
        $observacion = trim((string) $e->evento_observacion);
        $lineas = [
            ($tipo->urgente() ? '⚠️ ' : 'ℹ️ ').$tipo->titulo(),
            'Sede: '.($e->sede ?? 'sin sede'),
            'Usuario: '.($e->usuario ?? 'desconocido'),
            'Fecha: '.substr((string) $e->evento_fecha, 0, 16),
        ];
        if ($registro) {
            $lineas[] = 'Registro: '.$registro;
        }
        if ($observacion !== '') {
            $lineas[] = 'Observación: '.mb_substr($observacion, 0, self::LARGO_OBSERVACION);
        }
        $lineas[] = 'WolfCore Diamantes · aviso automático';

        return implode("\n", $lineas);
    }

    /** @return list<object> */
    protected function eventos(int $desde, int $hasta): array
    {
        return ConsultaCi::filas("SELECT e.evento_id, e.evento_tabla, e.evento_descripcion, e.evento_observacion, e.evento_peticion,
				e.evento_compra, e.evento_key, to_char(e.evento_fecha AT TIME ZONE 'America/Bogota', 'YYYY-MM-DD HH24:MI') AS evento_fecha,
				u.usuario_usuario AS usuario, COALESCE(NULLIF(trim(n.negocio_nombre_alias), ''), n.negocio_globus) AS sede
			FROM dipei.evento e
			LEFT JOIN dipei.usuario u ON u.usuario_id = e.fk_usuario
			LEFT JOIN dipei.negocio n ON n.negocio_id = e.fk_negocio
			WHERE e.evento_id > ? AND e.evento_id <= ?
			  AND e.evento_tabla IN ('retiro', 'abono', 'separado', 'movimiento', 'compra', 'deco', 'persona')
			ORDER BY e.evento_id LIMIT ".self::LIMITE, [$desde, $hasta]);
    }

    /** Último id entregado por la secuencia (no max(evento_id): hay ids puestos a mano muy altos). */
    protected function ultimoEventoDeLaBase(): int
    {
        return (int) (ConsultaCi::fila('SELECT last_value FROM dipei.evento_evento_id_seq')->last_value ?? 0);
    }

    public function cursor(): ?int
    {
        return is_file($this->archivoCursor) ? (int) trim((string) file_get_contents($this->archivoCursor)) : null;
    }

    private function guardarCursor(int $evento): void
    {
        if (! is_dir(dirname($this->archivoCursor))) {
            mkdir(dirname($this->archivoCursor), 0775, true);
        }
        file_put_contents($this->archivoCursor, (string) $evento, LOCK_EX);
    }
}
