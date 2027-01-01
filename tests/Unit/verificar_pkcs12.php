<?php

use App\Modules\Facturacion\Application\CertificadoPkcs12;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Process\Process;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$key = openssl_pkey_new(['private_key_bits' => 2048]);
$cert = openssl_csr_sign(openssl_csr_new(['commonName' => 'Prueba local'], $key), null, $key, 1);
openssl_pkcs12_export($cert, $file, $key, ' prueba ');
openssl_x509_export($cert, $pem);
openssl_pkey_export($key, $private);

function verificarCarga(string $archivo, string $clave, string $esperado): void
{
    try {
        CertificadoPkcs12::leer($archivo, $clave);
        $resultado = 'aceptado';
    } catch (ValidationException $error) {
        $resultado = $error->errors()['certificado'][0];
    }
    if (! str_contains($resultado, $esperado)) {
        throw new RuntimeException('No se obtuvo el resultado esperado: '.$esperado);
    }
    echo "OK $esperado\n";
}

verificarCarga($file, 'prueba', 'integridad');
verificarCarga('incompleto', 'prueba', 'estructura');
verificarCarga($file, ' prueba ', 'aceptado');
foreach (['-nokeys' => 'clave privada', '-legacy' => 'aceptado'] as $opcion => $esperado) {
    $proceso = new Process(['openssl', 'pkcs12', '-export', $opcion, '-passout', 'pass:prueba']);
    $proceso->setInput($private.$pem)->mustRun();
    verificarCarga($proceso->getOutput(), 'prueba', $esperado);
}

$original = $proceso->getOutput();
verificarCarga($original, 'incorrecta', 'integridad');
$copia = CertificadoPkcs12::leer($original, 'prueba')['archivo'];
if ($copia === $original || ! openssl_pkcs12_read($copia, $datos, 'prueba')
    || openssl_x509_fingerprint($datos['cert']) !== openssl_x509_fingerprint($cert)
    || ! openssl_x509_check_private_key($datos['cert'], $datos['pkey'])) {
    throw new RuntimeException('La copia no conserva la identidad.');
}
echo "OK copia legible con la misma identidad y clave privada\n";
$inspeccion = new Process(['openssl', 'pkcs12', '-info', '-noout', '-passin', 'pass:prueba']);
$inspeccion->setInput($copia)->mustRun();
if (substr_count($inspeccion->getErrorOutput(), 'AES-256-CBC') < 2
    || CertificadoPkcs12::leer($file, ' prueba ')['archivo'] !== $file) {
    throw new RuntimeException('Verificar cifrado y preservación del archivo moderno.');
}
echo "OK AES-256 y archivo moderno intacto\n";
