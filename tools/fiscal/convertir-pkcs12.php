<?php

// Entrada privada por tubería. La única salida permitida es el PKCS#12 cifrado.
if (PHP_SAPI !== 'cli') {
    exit(1);
}
$clave = fgets(STDIN, 1025);
if ($clave === false || ! str_ends_with($clave, "\n")) {
    exit(1);
}
$clave = substr($clave, 0, -1);
$archivo = stream_get_contents(STDIN, 1048577);
if ($clave === '' || ! $archivo || strlen($archivo) > 1048576
    || ! openssl_pkcs12_read($archivo, $datos, $clave)
    || ! isset($datos['cert'], $datos['pkey'])
    || ! openssl_x509_check_private_key($datos['cert'], $datos['pkey'])) {
    exit(1);
}
$opciones = isset($datos['extracerts']) ? ['extracerts' => $datos['extracerts']] : [];
if (! openssl_pkcs12_export($datos['cert'], $salida, $datos['pkey'], $clave, $opciones)) {
    exit(1);
}
echo $salida;
