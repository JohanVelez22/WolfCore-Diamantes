<?php

namespace App\Support\Asistente;

/**
 * Entiende una pregunta sobre cifras de las sedes. Solo dice QUÉ consultar (Consulta): nunca ve ni escribe cifras. Un modelo
 * de IA autorizado por el dueño entraría aquí, y lo que devuelva pasaría por las mismas validaciones y permisos.
 */
interface Interprete
{
    /**
     * @return Consulta|null null si la pregunta no es de cifras (buscar un cliente, un paso de los manuales...)
     *
     * @throws ConsultaRechazada si habla de una fecha o de una sede que no se reconoce o que el usuario no puede ver
     */
    public function interpretar(string $pregunta, ContextoConsulta $contexto): ?Consulta;
}
