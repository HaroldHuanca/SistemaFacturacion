<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('tbl_resumenes_diarios')) {
            return;
        }

        Schema::table('tbl_resumenes_diarios', function (Blueprint $table) {
            $table->char('tipo', 2)->default('RC');
            $table->date('fecha_folio')->nullable();
            $table->string('motivo_baja', 100)->nullable();
        });
        DB::table('tbl_resumenes_diarios')->update(['fecha_folio' => DB::raw('fecha_referencia')]);
        Schema::table('tbl_resumenes_diarios', function (Blueprint $table) {
            $table->date('fecha_folio')->change();
            $table->unique(['id_empresa', 'tipo', 'fecha_folio', 'correlativo'], 'uq_lote_correlativo');
        });
        Schema::table('tbl_resumenes_diarios', function (Blueprint $table) {
            $table->dropUnique('uq_rc_correlativo');
        });
    }

    public function down(): void
    {
        throw new RuntimeException('La reversión requiere preservar las bajas y sus correlativos.');
    }
};
