<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $usesMariaDbSyntax = in_array(DB::getDriverName(), ['mariadb', 'mysql'], true);

        Schema::create('tbl_roles', function (Blueprint $table) use ($usesMariaDbSyntax) {
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_spanish_ci');
            $table->unsignedTinyInteger('id')->primary();
            $code = $table->string('codigo', 32)->unique();
            if ($usesMariaDbSyntax) {
                $code->charset('ascii')->collation('ascii_bin');
            }
            $table->string('descripcion', 150);
        });

        DB::table('tbl_roles')->insert([
            ['id' => 1, 'codigo' => 'ADMINISTRADOR', 'descripcion' => 'Administrador'],
            ['id' => 2, 'codigo' => 'VENDEDOR', 'descripcion' => 'Vendedor'],
        ]);

        Schema::create('tbl_usuarios', function (Blueprint $table) {
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_spanish_ci');
            $table->smallIncrements('id');
            $table->string('nombre_usuario', 50)->unique();
            $table->string('contrasena', 255);
            $table->string('correo', 254)->nullable()->unique();
            $table->unsignedSmallInteger('intentos')->default(0);
            $table->dateTime('bloqueado_hasta', 6)->nullable();
            $table->unsignedTinyInteger('rol')->default(2);
            $table->boolean('activo')->default(true);
            $table->dateTime('creado_en', 6)->useCurrent();
            $table->foreign('rol')->references('id')->on('tbl_roles');
        });

        if ($usesMariaDbSyntax) {
            DB::statement('ALTER TABLE tbl_usuarios ADD CONSTRAINT chk_usuarios_activo CHECK (activo IN (0,1))');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('tbl_usuarios');
        Schema::dropIfExists('tbl_roles');
    }
};
