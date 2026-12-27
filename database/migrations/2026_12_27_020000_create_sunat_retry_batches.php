<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('tbl_cola_envios_beta')) {
            return;
        }

        Schema::create('tbl_reenvios_beta', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedSmallInteger('id_usuario');
            $table->dateTime('creado_en');
            $table->foreign('id_usuario')->references('id')->on('tbl_usuarios');
        });

        Schema::create('tbl_reenvio_beta_detalles', function (Blueprint $table) {
            $table->unsignedInteger('id_reenvio');
            $table->unsignedInteger('id_comprobante');
            $table->string('resultado', 20)->default('espera');
            $table->primary(['id_reenvio', 'id_comprobante']);
            $table->index(['id_comprobante', 'resultado']);
            $table->foreign('id_reenvio')->references('id')->on('tbl_reenvios_beta');
            $table->foreign('id_comprobante')->references('id')->on('tbl_comprobantes');
        });
    }

    public function down(): void
    {
        throw new RuntimeException('La reversión requiere preservar la bitácora de reenvíos Beta.');
    }
};
