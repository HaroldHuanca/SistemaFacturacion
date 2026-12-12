<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['tbl_clientes' => 'clientehabitual', 'tbl_proveedores' => 'proveedorhabitual'] as $tabla => $nombre) {
            if (Schema::hasTable($tabla)) {
                $registro = ['nombre' => $nombre, 'tipo_documento' => 0];
                if (! DB::table($tabla)->where($registro)->exists()) {
                    DB::table($tabla)->insert($registro);
                }
            }
        }
    }

    public function down(): void
    {
        // Los registros pueden estar vinculados a operaciones comerciales.
    }
};
