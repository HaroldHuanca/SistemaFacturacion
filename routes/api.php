<?php

use App\Modules\Lectores\Http\DispositivosLinuxController;
use App\Modules\Lectores\Http\LectorController;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

Route::get('/v1/health', function () {
    try {
        DB::selectOne('SELECT 1');
    } catch (PDOException) {
        return response()->json(['status' => 'unavailable'], 503)
            ->header('Cache-Control', 'no-store');
    }

    return response()->json(['status' => 'ok'])
        ->header('X-Tienda-Caja', config('caja.instalacion'))
        ->header('Cache-Control', 'no-store');
});

Route::post('/v1/lectores/local/lecturas', [LectorController::class, 'capturar']);

Route::post('/v1/lectores/local/dispositivos', [DispositivosLinuxController::class, 'sincronizar']);
