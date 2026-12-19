<?php

return [
    // Nombre relativo dentro de storage/certificates para cada RUC del emisor.
    'serie_caja' => env('COMPROBANTES_SERIE_CAJA'),
    'beta_automatico' => env('SUNAT_BETA_AUTOMATICO', false),
    'hora_alerta' => env('SUNAT_HORA_ALERTA', '22:05'),
    'beta_base' => env('SUNAT_BETA_BASE'),
    'ruc_certificado' => env('COMPROBANTES_CERTIFICADO_RUC'),
    'clave_certificado' => env('COMPROBANTES_CERTIFICADO_CLAVE'),
];
