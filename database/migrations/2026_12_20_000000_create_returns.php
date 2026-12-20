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
        Schema::create('tbl_devoluciones', function (Blueprint $table) {
            $table->increments('id');
            $table->uuid('solicitud_id')->unique();
            $table->char('huella', 64);
            $table->unsignedInteger('id_comprobante_original');
            $table->unsignedInteger('id_nota')->unique();
            $table->unsignedInteger('id_pago');
            $table->unsignedSmallInteger('id_usuario');
            $table->decimal('reembolso', 12, 2);
            $table->char('codigo_motivo', 2);
            $table->string('motivo', 255);
            $table->dateTime('fecha_hora', 6);
            $table->foreign('id_comprobante_original')->references('id')->on('tbl_comprobantes');
            $table->foreign('id_nota')->references('id')->on('tbl_comprobantes');
            $table->foreign('id_pago')->references('id')->on('tbl_pagos');
            $table->foreign('id_usuario')->references('id')->on('tbl_usuarios');
        });
        Schema::create('tbl_devolucion_detalles', function (Blueprint $table) {
            $table->unsignedInteger('id_devolucion');
            $table->unsignedInteger('id_detalle_original');
            $table->unsignedInteger('id_movimiento')->nullable()->unique();
            $table->decimal('cantidad', 16, 6);
            $table->decimal('base_imponible', 10, 2);
            $table->decimal('igv', 10, 2);
            $table->decimal('importe', 10, 2);
            $table->primary(['id_devolucion', 'id_detalle_original']);
            $table->foreign('id_devolucion')->references('id')->on('tbl_devoluciones');
            $table->foreign('id_detalle_original')->references('id')->on('tbl_comprobante_detalles');
            $table->foreign('id_movimiento')->references('id')->on('tbl_movimientos_inventario');
        });
    }

    public function down(): void
    {
        throw new RuntimeException('La reversión requiere preservar las devoluciones y sus notas.');
    }
};
