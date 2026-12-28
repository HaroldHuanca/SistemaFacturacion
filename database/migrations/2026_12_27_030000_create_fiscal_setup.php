<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('tbl_empresa')) {
            Schema::table('tbl_empresa', function (Blueprint $table) {
                $table->char('codigo_establecimiento', 4)->default('0000');
            });
        }

        Schema::create('tbl_configuracion_fiscal', function (Blueprint $table) {
            $table->unsignedTinyInteger('id')->primary();
            $table->json('emisor')->nullable();
            $table->string('ruta_certificado', 100)->nullable();
            $table->char('ruc_certificado', 11)->nullable();
            $table->dateTime('certificado_expira_en')->nullable();
            $table->text('clave_certificado')->nullable();
            $table->char('ruc_sol', 11)->nullable();
            $table->text('usuario_sol')->nullable();
            $table->text('clave_sol')->nullable();
            $table->unsignedInteger('ultimo_b001')->nullable();
            $table->dateTime('preparado_en')->nullable();
        });
    }

    public function down(): void
    {
        throw new RuntimeException('La reversión requiere conservar la configuración y numeración fiscal.');
    }
};
