<?php

namespace App\Modules\Facturacion\Application;

use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class EnvioBetaOcupado extends ConflictHttpException
{
    public function __construct()
    {
        parent::__construct('Ya hay un envío o una generación de resumen en curso.');
    }
}
