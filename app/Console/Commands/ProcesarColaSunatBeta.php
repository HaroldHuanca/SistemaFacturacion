<?php

namespace App\Console\Commands;

use App\Modules\Facturacion\Application\ColaSunatBeta;
use App\Modules\Facturacion\Application\EnviarComprobanteBeta;
use App\Modules\Facturacion\Infrastructure\ServicioSunatBeta;
use Illuminate\Console\Command;

class ProcesarColaSunatBeta extends Command
{
    protected $signature = 'sunat:procesar-beta {--continuo}';

    protected $description = 'Procesa envíos Beta en segundo plano';

    public function handle(ColaSunatBeta $cola, EnviarComprobanteBeta $envio, ServicioSunatBeta $beta): int
    {
        if (! $cola->habilitada()) {
            return self::SUCCESS;
        }

        do {
            $cola->procesarUno($envio, $beta);
            if (! $this->option('continuo')) {
                break;
            }
            sleep(5);
        } while (true);

        return self::SUCCESS;
    }
}
