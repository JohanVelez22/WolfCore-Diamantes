<?php

namespace App\Support\Peticiones;

use DomainException;

/** Petición que no se puede crear, aprobar ni rechazar; el mensaje es para el usuario. */
class PeticionInvalida extends DomainException {}
