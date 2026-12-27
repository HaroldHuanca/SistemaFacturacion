<?php

return [
    'impresora_ticket' => env('IMPRESORA_TICKET'),
    'serie_caja' => env('COMPROBANTES_SERIE_CAJA'),
    'beta_automatico' => env('SUNAT_BETA_AUTOMATICO', false),
    'hora_alerta' => env('SUNAT_HORA_ALERTA', '22:00'),
    'beta_emisor_ficticio' => env('SUNAT_BETA_EMISOR_FICTICIO', '20123456786'),
    'beta_receptores_ficticios' => env('SUNAT_BETA_RECEPTORES_FICTICIOS', ''),
    'beta_base' => env('SUNAT_BETA_BASE'),
    'ruc_certificado' => env('COMPROBANTES_CERTIFICADO_RUC'),
    'clave_certificado' => env('COMPROBANTES_CERTIFICADO_CLAVE'),
];
