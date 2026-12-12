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

        Schema::create('tbl_lectores_linux', function (Blueprint $table) {
            $table->unsignedSmallInteger('id_lector')->primary();
            $table->char('huella', 64)->charset('ascii')->collation('ascii_bin')->unique();
            $table->foreign('id_lector')->references('id')->on('tbl_dispositivos');
        });
    }

    public function down(): void
    {
        if (in_array(DB::getDriverName(), ['mariadb', 'mysql'], true)) {
            Schema::dropIfExists('tbl_lectores_linux');
        }
    }
};
