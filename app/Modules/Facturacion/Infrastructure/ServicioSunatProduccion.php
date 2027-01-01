<?php

namespace App\Modules\Facturacion\Infrastructure;

use App\Modules\Facturacion\Application\ConfiguracionFiscal;
use Illuminate\Support\Facades\Crypt;

final class ServicioSunatProduccion extends ServicioSunatBeta
{
    public const URL = 'https://e-factura.sunat.gob.pe/ol-ti-itcpfegem/billService';

    protected function acceso(string $ruc, string $operacion): array
    {
        abort_unless(in_array($operacion, ['sendBill', 'sendSummary', 'getStatus'], true), 409, 'Operación no habilitada.');
        $config = app(ConfiguracionFiscal::class)->credenciales($ruc);
        $usuario = Crypt::decryptString($config->usuario_sol);
        $clave = Crypt::decryptString($config->clave_sol);
        abort_unless($usuario !== '' && $clave !== '' && ! str_starts_with($usuario, $ruc),
            409, 'Guarda el usuario SOL sin anteponer el RUC.');

        return [self::URL, $ruc.$usuario, $clave];
    }
}
