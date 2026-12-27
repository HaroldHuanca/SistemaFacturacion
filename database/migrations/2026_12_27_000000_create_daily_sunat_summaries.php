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

        Schema::create('tbl_resumenes_diarios', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedSmallInteger('id_empresa');
            $table->unsignedSmallInteger('id_usuario');
            $table->date('fecha_referencia');
            $table->date('fecha_generacion');
            $table->unsignedInteger('correlativo');
            $table->string('estado', 20);
            $table->string('ticket', 40)->nullable();
            $table->string('codigo', 40)->nullable();
            $table->text('mensaje')->nullable();
            $table->char('hash_xml', 64);
            $table->char('hash_zip', 64);
            $table->char('hash_cdr', 64)->nullable();
            $table->dateTime('enviado_en')->nullable();
            $table->dateTime('consultado_en')->nullable();
            $table->unique(['id_empresa', 'fecha_referencia', 'correlativo'], 'uq_rc_correlativo');
            $table->foreign('id_empresa')->references('id')->on('tbl_empresa');
            $table->foreign('id_usuario')->references('id')->on('tbl_usuarios');
        });

        Schema::create('tbl_resumen_detalles', function (Blueprint $table) {
            $table->unsignedInteger('id_resumen');
            $table->unsignedInteger('id_comprobante');
            $table->primary(['id_resumen', 'id_comprobante']);
            $table->foreign('id_resumen')->references('id')->on('tbl_resumenes_diarios');
            $table->foreign('id_comprobante')->references('id')->on('tbl_comprobantes');
        });
    }

    public function down(): void
    {
        throw new RuntimeException('La reversión requiere preservar los resúmenes diarios y sus correlativos.');
    }
};
