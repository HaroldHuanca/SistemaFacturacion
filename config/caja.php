<?php

return [
    'nombre_lan' => env('CAJA_NOMBRE_LAN', 'Caja principal'),
    'instalacion' => substr(hash('sha256', gethostname()."\0".base_path()."\0".env('DB_DATABASE', '')), 0, 32),
];
