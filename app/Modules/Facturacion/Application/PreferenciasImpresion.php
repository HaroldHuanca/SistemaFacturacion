<?php

namespace App\Modules\Facturacion\Application;

use App\Modules\Facturacion\Infrastructure\ColasCups;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

class PreferenciasImpresion
{
    public const FORMATOS = ['escpos-58', 'pdf-58', 'pdf-80', 'pdf-a4'];

    public function actual(): ?array
    {
        $ruta = $this->ruta();
        if (File::exists($ruta)) {
            $preferencia = json_decode(File::get($ruta), true);
            if (is_array($preferencia) && is_string($preferencia['cola'] ?? null) && preg_match(ColasCups::NOMBRE, $preferencia['cola'])
                && in_array($preferencia['formato'] ?? null, self::FORMATOS, true)) {
                return $preferencia;
            }

            return null;
        }

        $cola = trim((string) config('comprobantes.impresora_ticket'));

        return preg_match(ColasCups::NOMBRE, $cola) ? ['cola' => $cola, 'formato' => 'escpos-58'] : null;
    }

    public function guardar(array $preferencia): void
    {
        $ruta = $this->ruta();
        File::ensureDirectoryExists(dirname($ruta), 0700);
        File::replace($ruta, json_encode($preferencia, JSON_THROW_ON_ERROR)."\n");
    }

    private function ruta(): string
    {
        return Storage::disk('local')->path('impresion/ticket.json');
    }
}
