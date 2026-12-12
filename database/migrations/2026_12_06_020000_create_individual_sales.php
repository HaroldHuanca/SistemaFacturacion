<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // El procedimiento y sus invariantes transaccionales se prueban en MariaDB.
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        $sql = file_get_contents(__DIR__.'/sql/ventas_individuales.sql');
        foreach (explode(';', $sql) as $statement) {
            if (trim($statement) !== '') {
                DB::unprepared($statement);
            }
        }

        $mode = DB::selectOne('SELECT @@session.sql_mode AS modo')->modo;
        DB::statement("SET SESSION sql_mode = 'STRICT_TRANS_TABLES,NO_ENGINE_SUBSTITUTION'");
        try {
            DB::unprepared(file_get_contents(__DIR__.'/sql/registrar_venta_individual.sql'));
        } finally {
            DB::statement('SET SESSION sql_mode = ?', [$mode]);
        }
    }

    public function down(): void
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        DB::unprepared('DROP PROCEDURE IF EXISTS sp_registrar_venta_individual');
        DB::unprepared('DROP VIEW IF EXISTS vw_ventas_individuales_hoy, tbl_venta_detalles');
        DB::unprepared('ALTER TABLE tbl_movimientos_inventario DROP FOREIGN KEY fk_movimiento_venta_individual');

        foreach (['tbl_pagos', 'tbl_venta_individual', 'tbl_ventas', 'tbl_lector_rutas', 'tbl_dispositivos', 'tbl_clientes', 'tbl_medios_pago', 'tbl_estados_fiscales', 'tbl_estados_venta', 'tbl_tipos_documento'] as $table) {
            DB::getSchemaBuilder()->dropIfExists($table);
        }
    }
};
