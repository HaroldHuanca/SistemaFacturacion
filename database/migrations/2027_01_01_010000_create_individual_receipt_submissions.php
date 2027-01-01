<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('tbl_comprobantes')) {
            return;
        }
        Schema::create('tbl_envios_boletas_produccion', function (Blueprint $table) {
            $table->unsignedInteger('id_comprobante')->primary();
            $table->unsignedSmallInteger('id_usuario');
            $table->dateTime('enviado_en');
            $table->string('resultado', 20);
            $table->string('codigo', 60)->nullable();
            $table->text('mensaje');
            $table->string('ruta_cdr')->nullable();
            $table->char('hash_cdr', 64)->nullable();
            $table->foreign('id_comprobante')->references('id')->on('tbl_comprobantes');
            $table->foreign('id_usuario')->references('id')->on('tbl_usuarios');
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Se debe conservar la trazabilidad de los envíos reales.');
    }
};
