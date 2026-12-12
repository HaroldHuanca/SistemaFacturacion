<?php

namespace App\Console\Commands;

use App\Modules\Ventas\Application\RegistrarVentaIndividual;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class EnableWebRegister extends Command
{
    protected $signature = 'ventas:habilitar-caja-web';

    protected $description = 'Registra la caja web compartida en Tienda principal';

    public function handle(): int
    {
        $habilitada = DB::transaction(function () {
            $almacen = DB::table('tbl_almacenes')->where(['nombre' => 'Tienda principal', 'activo' => true])->lockForUpdate()->first();
            if (! $almacen) {
                return false;
            }
            $terminal = DB::table('tbl_dispositivos')->where('identificador', RegistrarVentaIndividual::TERMINAL);
            $existente = $terminal->first();
            if ($existente) {
                return $existente->tipo === 'PC'
                    && (int) $existente->id_almacen === (int) $almacen->id
                    && (bool) $existente->activo;
            }

            DB::table('tbl_dispositivos')->insert([
                'identificador' => RegistrarVentaIndividual::TERMINAL,
                'nombre' => 'Caja web principal',
                'tipo' => 'PC',
                'id_almacen' => $almacen->id,
            ]);

            return true;
        }, 3);

        if (! $habilitada) {
            $this->error('Comprueba el estado de Tienda principal y de la caja web existente.');

            return self::FAILURE;
        }

        $this->info('Caja web principal disponible.');

        return self::SUCCESS;
    }
}
