<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tbl_configuracion_fiscal', function (Blueprint $table) {
            $table->dateTime('activado_en')->nullable();
            $table->unsignedInteger('ultimo_rc_corte')->nullable();
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Conserva la fecha y la numeración del corte de producción.');
    }
};
