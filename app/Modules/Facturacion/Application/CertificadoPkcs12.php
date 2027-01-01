<?php

namespace App\Modules\Facturacion\Application;

use Illuminate\Validation\ValidationException;
use Symfony\Component\Process\Process;

final class CertificadoPkcs12
{
    public static function leer(#[\SensitiveParameter] string $archivo, #[\SensitiveParameter] string $clave): array
    {
        // La cola de OpenSSL puede contener errores de operaciones anteriores.
        while (openssl_error_string() !== false) {
        }

        $datos = [];
        if (! @openssl_pkcs12_read($archivo, $datos, $clave)) {
            $errores = '';
            while (($error = openssl_error_string()) !== false) {
                $errores .= strtolower($error)."\n";
            }
            if (str_contains($errores, 'unsupported') && ! str_contains($errores, 'mac verify failure')) {
                $convertido = self::convertir($archivo, $clave);
                if (! @openssl_pkcs12_read($convertido, $datos, $clave)) {
                    self::rechazar('No se pudo verificar la copia convertida del PKCS#12.');
                }
                $archivo = $convertido;
            } else {
                self::rechazar(match (true) {
                    str_contains($errores, 'mac verify failure') => 'No se pudo verificar la integridad del PKCS#12. Comprueba la contraseña de exportación y que el archivo sea una copia íntegra del original.',
                    str_contains($errores, 'asn1 encoding') => 'No se reconoce la estructura PKCS#12. Selecciona el archivo original .p12 o .pfx completo.',
                    default => 'No se pudo abrir el PKCS#12. Comprueba el archivo y su contraseña de exportación.',
                });
            }
        }
        if (! isset($datos['cert'], $datos['pkey'])) {
            self::rechazar('El PKCS#12 debe incluir el certificado y su clave privada. Solicita una exportación que incluya ambos.');
        }
        if (! openssl_x509_check_private_key($datos['cert'], $datos['pkey'])) {
            self::rechazar('La clave privada no corresponde al certificado.');
        }

        return ['cert' => $datos['cert'], 'archivo' => $archivo];
    }

    private static function convertir(#[\SensitiveParameter] string $archivo, #[\SensitiveParameter] string $clave): string
    {
        $mensaje = 'No se pudo convertir el PKCS#12 antiguo. Solicita una exportación con cifrado AES compatible con OpenSSL 3.';
        if (strpbrk($clave, "\r\n\0") !== false) {
            self::rechazar($mensaje);
        }
        try {
            $proceso = new Process(
                ['/usr/bin/php', '-n', '-d', 'display_errors=0', '-d', 'log_errors=0', base_path('tools/fiscal/convertir-pkcs12.php')],
                base_path(), ['OPENSSL_CONF' => base_path('tools/fiscal/lectura-pkcs12.cnf')],
                $clave."\n".$archivo, 10
            );
            $codigo = $proceso->run();
        } catch (\Throwable) {
            self::rechazar($mensaje);
        }
        if ($codigo !== 0 || $proceso->getOutput() === '') {
            self::rechazar($mensaje);
        }

        return $proceso->getOutput();
    }

    private static function rechazar(string $mensaje): never
    {
        throw ValidationException::withMessages(['certificado' => $mensaje]);
    }
}
