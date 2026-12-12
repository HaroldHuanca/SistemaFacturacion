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

        foreach (explode(';', file_get_contents(__DIR__.'/sql/compras.sql')) as $statement) {
            if (trim($statement) !== '') {
                DB::unprepared($statement);
            }
        }
    }

    public function down(): void
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        DB::unprepared('ALTER TABLE tbl_movimientos_inventario DROP FOREIGN KEY fk_movimiento_compra_detalle, DROP FOREIGN KEY fk_movimiento_bonificacion');
        foreach (['tbl_bonificaciones', 'tbl_compras_detalles', 'tbl_compras', 'tbl_proveedores', 'tbl_tipos_sustento', 'tbl_estados_compra'] as $table) {
            DB::getSchemaBuilder()->dropIfExists($table);
        }
    }
};
