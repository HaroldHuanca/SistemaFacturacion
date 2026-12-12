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

        $sql = file_get_contents(__DIR__.'/sql/registrar_venta_individual.sql');
        $sql = str_replace('CREATE PROCEDURE sp_registrar_venta_individual(', 'CREATE PROCEDURE sp_registrar_venta_individual_pendiente(', $sql, $renames);
        $sql = preg_replace('/^ IF NOT EXISTS\\(SELECT 1 FROM tbl_medios_pago WHERE id=1 AND habilitado=TRUE\\) THEN\\R.*?^ END IF;\\R^ IF v_importe>0 THEN INSERT INTO tbl_pagos[^\\r\\n]*\\R/ms', '', $sql, -1, $removals);
        if ($renames !== 1 || $removals !== 1) {
            throw new RuntimeException('No se pudo derivar el procedimiento de venta pendiente de su versión V3.');
        }

        DB::unprepared(<<<'SQL'
            CREATE TABLE IF NOT EXISTS tbl_auditoria (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                id_usuario SMALLINT UNSIGNED,
                id_dispositivo SMALLINT UNSIGNED,
                entidad VARCHAR(60) NOT NULL,
                id_entidad VARCHAR(80) NOT NULL,
                accion VARCHAR(50) NOT NULL,
                detalle TEXT,
                fecha_hora DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
                FOREIGN KEY(id_usuario) REFERENCES tbl_usuarios(id),
                FOREIGN KEY(id_dispositivo) REFERENCES tbl_dispositivos(id),
                INDEX(entidad,id_entidad,fecha_hora)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci
            SQL);

        $mode = DB::selectOne('SELECT @@session.sql_mode AS modo')->modo;
        DB::statement("SET SESSION sql_mode = 'STRICT_TRANS_TABLES,NO_ENGINE_SUBSTITUTION'");
        try {
            DB::unprepared($sql);
        } finally {
            DB::statement('SET SESSION sql_mode = ?', [$mode]);
        }
    }

    public function down(): void
    {
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::unprepared('DROP PROCEDURE IF EXISTS sp_registrar_venta_individual_pendiente');
        }

        // La tabla compartida puede contener auditoría de ventas u otros módulos.
    }
};
