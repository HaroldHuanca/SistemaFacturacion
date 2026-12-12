<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        Schema::create('tbl_lecturas_usb', function (Blueprint $table) {
            $table->increments('id');
            $table->uuid('solicitud_id')->unique();
            $table->unsignedSmallInteger('id_lector');
            $table->string('codigo', 64)->charset('ascii')->collation('ascii_bin');
            $table->uuid('reserva')->nullable();
            $table->dateTime('recibida_en', 6)->useCurrent();
            $table->dateTime('atendida_en', 6)->nullable();
            $table->foreign('id_lector')->references('id')->on('tbl_dispositivos');
            $table->index(['reserva', 'atendida_en', 'id'], 'idx_lecturas_destino');
        });
    }

    public function down(): void
    {
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            Schema::dropIfExists('tbl_lecturas_usb');
        }
    }
};
