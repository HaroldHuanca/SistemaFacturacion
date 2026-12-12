<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! in_array(DB::getDriverName(), ['mariadb', 'mysql'], true)) {
            return;
        }

        Schema::create('tbl_cobros_agrupados', function (Blueprint $table) {
            $table->increments('id');
            $table->uuid('solicitud_id')->unique();
            $table->unsignedSmallInteger('id_usuario');
            $table->decimal('total', 12, 2)->default(0);
            $table->dateTime('fecha_hora', 6)->useCurrent();
            $table->foreign('id_usuario')->references('id')->on('tbl_usuarios');
        });
        Schema::create('tbl_cobro_ventas', function (Blueprint $table) {
            $table->unsignedInteger('id_venta')->primary();
            $table->unsignedInteger('id_cobro');
            $table->foreign('id_venta')->references('id')->on('tbl_ventas');
            $table->foreign('id_cobro')->references('id')->on('tbl_cobros_agrupados');
        });
    }

    public function down(): void
    {
        if (in_array(DB::getDriverName(), ['mariadb', 'mysql'], true)) {
            Schema::dropIfExists('tbl_cobro_ventas');
            Schema::dropIfExists('tbl_cobros_agrupados');
        }
    }
};
