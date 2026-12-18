<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        foreach (explode(';', file_get_contents(__DIR__.'/sql/comprobantes_locales.sql')) as $sentencia) {
            if (trim($sentencia) !== '') {
                DB::unprepared($sentencia);
            }
        }
    }

    public function down(): void
    {
        throw new RuntimeException('La reversión requiere un respaldo que preserve los correlativos y comprobantes.');
    }
};
