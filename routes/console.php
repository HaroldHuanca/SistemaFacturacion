<?php

use App\Modules\Lectores\Application\AdaptadorLocal;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('lectores:adaptador {--puerto=8000} {--permitir-teclado=*}', function (AdaptadorLocal $adaptador) {
    $puerto = filter_var($this->option('puerto'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 65535]]);
    if ($puerto === false) {
        $this->error('Indica un puerto entre 1 y 65535.');

        return 1;
    }

    try {
        $process = $adaptador->proceso($puerto, $this->option('permitir-teclado') ?: null);
    } catch (InvalidArgumentException $error) {
        $this->error($error->getMessage());

        return 1;
    }

    return $process->run(fn ($type, $output) => $this->output->write($output));
})->purpose('Arranca el adaptador USB con la configuración local de Laravel');
