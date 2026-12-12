<?php

return [
    'token_local' => env('LECTORES_TOKEN_LOCAL'),
    'teclados_permitidos' => array_filter(array_map('trim', explode(',', (string) env('LECTORES_TECLADOS_PERMITIDOS', '')))),
];
