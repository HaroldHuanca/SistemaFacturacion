<?php

namespace App\Modules\Facturacion\Application;

use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class RutasComprobante
{
    public static function entorno(): string
    {
        $base = DB::getDatabaseName();

        if (app(ConfiguracionFiscal::class)->baseProduccion()) {
            return 'produccion';
        }

        return $base === config('comprobantes.beta_base') && preg_match('/(?:^|_)(piloto|pruebas?)(?:_|$)/i', $base)
            ? 'beta' : 'local';
    }

    public static function carpeta(string $entorno, string $fecha, string $ruc, string $serie, int $numero): string
    {
        if (! in_array($entorno, ['beta', 'local', 'produccion'], true) || ! preg_match('/\A[0-9]{11}\z/', $ruc)
            || ! preg_match('/\A[BF][A-Z0-9]{3}\z/', $serie) || $numero < 1 || $numero > 99999999
            || ! preg_match('/\A([0-9]{4})-(0[1-9]|1[0-2])-/', $fecha, $partes)) {
            throw new InvalidArgumentException('Los datos del comprobante no permiten construir su ruta.');
        }

        return "$entorno/$ruc/{$partes[1]}/{$partes[2]}/$serie-$numero";
    }

    public static function nombre(string $ruc, int $tipo, string $serie, int $numero): string
    {
        return sprintf('%s-%02d-%s-%d', $ruc, $tipo, $serie, $numero);
    }

    public static function archivoValido(?string $ruta, string $extension): bool
    {
        if (! $ruta || ! in_array($extension, ['xml', 'pdf'], true)) {
            return false;
        }

        return (bool) preg_match(
            '~\A(?:comprobantes/[0-9]{11}/[0-9a-f]{64}|(?:beta|local|produccion)/[0-9]{11}/[0-9]{4}/(?:0[1-9]|1[0-2])/[BF][A-Z0-9]{3}-[0-9]{1,8}/[0-9]{11}-(?:01|03|07)-[BF][A-Z0-9]{3}-[0-9]{1,8})\.'
            .$extension.'\z~',
            $ruta
        );
    }
}
