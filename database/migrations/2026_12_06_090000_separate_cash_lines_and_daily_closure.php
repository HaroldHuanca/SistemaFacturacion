<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        foreach (explode(';', file_get_contents(__DIR__.'/sql/cierre_caja.sql')) as $statement) {
            if (trim($statement) !== '') {
                DB::unprepared($statement);
            }
        }

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE VIEW vw_ventas_individuales_hoy AS
            SELECT vi.*, COALESCE(v.estado, IF(vi.anulada,2,1)) AS estado, v.estado_fiscal
            FROM tbl_venta_individual vi LEFT JOIN tbl_ventas v ON v.id=vi.id_venta
            WHERE vi.fecha_hora>=CURRENT_DATE AND vi.fecha_hora<CURRENT_DATE+INTERVAL 1 DAY
            SQL);
        if (Schema::hasTable('tbl_comprobante_ventas')) {
            DB::unprepared(<<<'SQL'
                CREATE OR REPLACE VIEW vw_ventas_pendientes_emision AS
                SELECT v.* FROM tbl_ventas v LEFT JOIN tbl_comprobante_ventas cv ON cv.id_venta=v.id
                WHERE v.estado=1 AND v.id_cierre IS NULL AND cv.id_venta IS NULL
                SQL);
        }

        $mode = DB::selectOne('SELECT @@session.sql_mode AS modo')->modo;
        DB::statement("SET SESSION sql_mode = 'STRICT_TRANS_TABLES,NO_ENGINE_SUBSTITUTION'");
        try {
            DB::unprepared(file_get_contents(__DIR__.'/sql/registrar_linea_caja.sql'));
        } finally {
            DB::statement('SET SESSION sql_mode = ?', [$mode]);
        }
    }

    public function down(): void
    {
        throw new RuntimeException('Este cambio conserva capturas sin cabecera. La reversión requiere reconciliar el historial y restaurar un respaldo verificado.');
    }
};
