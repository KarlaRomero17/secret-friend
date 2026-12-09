<?php

namespace App\Exceptions;

use RuntimeException;

class NoValidAssignmentException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct(
            'No existe una combinación válida con las restricciones actuales. Revisa las exclusiones e inténtalo de nuevo.'
        );
    }
}
