<?php

namespace App\Http\Controllers\Clientes;

use App\Http\Controllers\Controller;
use App\Services\Clientes\ClientesService;
use App\Services\Peticiones\PeticionesService;
use App\Support\CodeIgniter\SesionCi;
use App\Support\Peticiones\PeticionInvalida;
use App\Support\Peticiones\Revision;
use App\Support\Peticiones\TipoPeticion;
use App\Support\Respuestas;
use App\Support\Vista;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Clientes: migrado de clientes/C_Clientes (Proyectodiamantes 3.9.0). Consulta de Clientes (51) y su resumen de
 * contrato, buscador de clientes por nombre (permiso operativo) y Actualizar Clientes (86), que cambia
 * dipei.persona y deja en dipei.evento los valores anteriores y nuevos con la observación.
 * Las búsquedas de compras que abre la consulta siguen en CodeIgniter.
 */
class ClientesController extends Controller
{
    public function __construct(private SesionCi $sesion, private ClientesService $clientes) {}

    /** GET consulta_clientes[?cedula=]: pantalla Consulta de Clientes. */
    public function consulta(Request $request): Response
    {
        $cedula = $request->query('cedula');

        return response()->view('clientes.consulta', [
            'tittle' => 'Consulta de Clientes',
            'consultasClientes' => true,
            'cedulaCliente' => ! empty($cedula) ? $cedula : null,
            'linkActivo' => 51,
            'tipoBusqueda' => 1,
            'sinMasScripts' => false,
        ]);
    }

    /** GET contrato_resumen?compra=: resumen del contrato (solo del negocio de la sesión) en JSON. */
    public function resumenContrato(Request $request): Response
    {
        $compra = (string) (is_string($request->query('compra')) ? $request->query('compra') : '');
        $resumen = ctype_digit($compra) ? $this->clientes->resumenContrato((int) $compra, (int) $this->sesion->get('negocioId')) : null;

        return Respuestas::json($resumen ? ['ok' => true, 'contrato' => $resumen] : ['ok' => false, 'mensaje' => 'El contrato no existe en este negocio.']);
    }

    /** POST AJAX clientes/C_Clientes/consultaInfoCliente (nombreCliente): documentos de los clientes con ese nombre. */
    public function documentosPorNombre(Request $request): Response
    {
        $nombre = $_POST['nombreCliente'] ?? null;
        if (! Vista::esAjax($request) || empty($nombre)) {
            return response('');
        }

        return response(json_encode($this->clientes->documentosPorNombre((string) $nombre)));
    }

    /** GET actualizar_clientes[?estado=true]: pantalla Actualizar Clientes. */
    public function actualizar(): Response
    {
        return response()->view('clientes.modificar', [
            'tittle' => 'Actualizar Clientes',
            'estados' => $this->clientes->estados(),
            'ciudades' => $this->clientes->ciudades(),
            'consultasClientes' => true,
            'cardColor' => 'info',
            'linkActivo' => 86,
            'sinMasScripts' => false,
        ]);
    }

    /**
     * POST modificar_clientes: actualiza los clientes con la cédula Cedula_Cliente y registra en dipei.evento lo
     * anterior y lo nuevo (con las mismas claves, incluidas sus erratas, que lee la pantalla Eventos).
     */
    public function guardar(Request $request): Response
    {
        if (Revision::activa($request)) {
            return $this->enviarARevision($request);
        }
        $cedula = $request->post('Cedula_Cliente');
        $filas = $this->clientes->porCedula($cedula);
        if ($filas === []) {
            $this->sesion->flash('error', 'No existe un cliente con ese documento.');

            return Respuestas::redirigir('actualizar_clientes');
        }
        $anterior = end($filas);
        $this->clientes->actualizarPorCedula($cedula, [
            'persona_cedula' => $request->post('Cedula_Cliente'),
            'persona_telefono' => $request->post('Telefono_Cliente'),
            'persona_nombre' => $request->post('Nombres_Cliente'),
            'persona_apellido' => $request->post('Apellidos_Cliente'),
            'persona_direccion' => $request->post('Direccion_Cliente'),
            'persona_email' => $request->post('Email_Cliente'),
            'fk_ciudad' => $request->post('Municipio_Cliente'),
        ]);
        $this->clientes->guardarEvento([
            'fk_usuario' => $this->sesion->get('usuarioId'),
            'fk_negocio' => $this->sesion->get('negocioId'),
            'evento_tabla' => 'persona',
            'evento_key' => $anterior->persona_id,
            'evento_descripcion' => json_encode(['Modificacion de Cliente' => [[
                'Observacion' => $request->post('Observacion_Modifiacion'),
                'ClienteId' => $request->post('idCliente'),
                'Cedula Anteriror' => $anterior->persona_cedula,
                'Cedula Nueva' => $request->post('Cedula_Cliente'),
                'Telefono Anterior' => $anterior->persona_telefono,
                'Telefono Nuevo' => $request->post('Telefono_Cliente'),
                'Nombre Anteriro' => $anterior->persona_nombre,
                'Nombre Nuevo' => $request->post('Nombres_Cliente'),
                'Apellido Anterior' => $anterior->persona_apellido,
                'Apellido Nuevo' => $request->post('Apellidos_Cliente'),
                'Direccion Anterior' => $anterior->persona_direccion,
                'Direccion Nuevo' => $request->post('Direccion_Cliente'),
                'Email Anterior' => $anterior->persona_email,
                'Email Nuevo' => $request->post('Email_Cliente'),
                'Ciudad Anterior' => $anterior->ciudad_id,
                'Ciudad Nueva' => $request->post('Municipio_Cliente'),
            ]]]),
        ]);

        return Respuestas::redirigir('actualizar_clientes?estado=true');
    }

    /** Modo revisión (WCD-REQ-003): los datos nuevos quedan como petición; se aplican cuando un administrador apruebe. */
    private function enviarARevision(Request $request): Response
    {
        $entrada = ['cedula' => $request->post('Cedula_Cliente'), 'telefono' => $request->post('Telefono_Cliente'),
            'nombre' => $request->post('Nombres_Cliente'), 'apellido' => $request->post('Apellidos_Cliente'),
            'direccion' => $request->post('Direccion_Cliente'), 'email' => $request->post('Email_Cliente'), 'ciudad' => $request->post('Municipio_Cliente')];
        try {
            $id = app(PeticionesService::class)->crear(TipoPeticion::ActualizarCliente, array_filter($entrada, 'is_scalar'),
                (string) $request->post('Observacion_Modifiacion'), (int) $this->sesion->get('usuarioId'), (string) $this->sesion->get('usuario'),
                (int) $this->sesion->get('negocioId'), 'actualizar_clientes');
        } catch (PeticionInvalida $error) {
            $this->sesion->flash('error', $error->getMessage());

            return Respuestas::redirigir('actualizar_clientes');
        }
        $this->sesion->flash('ok', "Enviado a revisión (petición N.º {$id}). Un administrador la aprobará o la rechazará y le llegará el aviso en la campana.");

        return Respuestas::redirigir('actualizar_clientes');
    }
}
