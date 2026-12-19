<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('tbl_envios_sunat_beta')) {
            return;
        }

        Schema::create('tbl_cola_envios_beta', function (Blueprint $table) {
            $table->unsignedInteger('id_comprobante')->primary();
            $table->unsignedSmallInteger('id_usuario');
            $table->string('estado', 20)->index();
            $table->dateTime('actualizado_en');
            $table->foreign('id_comprobante')->references('id')->on('tbl_comprobantes');
            $table->foreign('id_usuario')->references('id')->on('tbl_usuarios');
        });
    }

    public function down(): void
    {
        throw new RuntimeException('La reversión requiere preservar los pendientes de envío Beta.');
    }
};
