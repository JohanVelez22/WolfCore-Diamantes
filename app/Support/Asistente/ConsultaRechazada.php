<?php

namespace App\Support\Asistente;

use RuntimeException;

/** La pregunta no se puede responder con seguridad (fecha o sede que no se reconoce, sede ajena): el mensaje es para el usuario. */
class ConsultaRechazada extends RuntimeException {}
