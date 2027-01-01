<?php

namespace App\Modules\Facturacion\Http;

use App\Modules\Facturacion\Application\ConfiguracionFiscal;
use App\Modules\Facturacion\Application\ResumenDiarioBeta;
use App\Modules\Facturacion\Infrastructure\ServicioSunatProduccion;

final class ResumenProduccionController extends ResumenDiarioBetaController
{
    public function __construct(ServicioSunatProduccion $servicio)
    {
        parent::__construct(app()->makeWith(ResumenDiarioBeta::class, ['sunat' => $servicio]));
    }

    protected function disponible(): bool
    {
        return app(ConfiguracionFiscal::class)->activa();
    }
}
