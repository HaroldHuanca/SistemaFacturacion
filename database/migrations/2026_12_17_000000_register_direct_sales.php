<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('tbl_ventas')) {
            return;
        }

        Schema::table('tbl_ventas', function (Blueprint $table) {
            $table->uuid('solicitud_directa_id')->nullable()->unique();
            $table->char('huella_solicitud_directa', 64)->nullable();
            $table->unsignedTinyInteger('tipo_comprobante_solicitado')->nullable();
            $table->unsignedInteger('id_serie_solicitada')->nullable();
        });
    }

    public function down(): void
    {
        throw new RuntimeException('La reversión requiere restaurar un respaldo que conserve las ventas directas.');
    }
};
