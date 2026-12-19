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

        Schema::table('tbl_empresa', function (Blueprint $table) {
            $table->char('ubigeo', 6)->nullable();
            $table->string('departamento', 100)->nullable();
            $table->string('provincia', 100)->nullable();
            $table->string('distrito', 100)->nullable();
        });

        Schema::create('tbl_envios_sunat_beta', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('id_comprobante');
            $table->unsignedSmallInteger('id_usuario');
            $table->string('resultado', 20);
            $table->string('codigo', 40)->nullable();
            $table->text('mensaje')->nullable();
            $table->string('ruta_cdr', 255)->nullable();
            $table->char('hash_cdr', 64)->nullable();
            $table->dateTime('enviado_en');
            $table->dateTime('finalizado_en')->nullable();
            $table->foreign('id_comprobante')->references('id')->on('tbl_comprobantes');
            $table->foreign('id_usuario')->references('id')->on('tbl_usuarios');
        });
    }

    public function down(): void
    {
        throw new RuntimeException('La reversión requiere preservar la bitácora de SUNAT Beta.');
    }
};
