<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $mysql = in_array(DB::getDriverName(), ['mariadb', 'mysql'], true);

        Schema::create('tbl_afectaciones', function (Blueprint $table) use ($mysql) {
            $this->configureTable($table);
            $table->unsignedTinyInteger('id')->primary();
            $code = $table->string('codigo', 32)->unique();
            if ($mysql) {
                $code->charset('ascii')->collation('ascii_bin');
            }
            $table->string('descripcion', 150);
        });
        DB::table('tbl_afectaciones')->insert([
            ['id' => 1, 'codigo' => 'GRAVADO', 'descripcion' => 'Gravado'],
            ['id' => 2, 'codigo' => 'EXONERADO', 'descripcion' => 'Exonerado'],
            ['id' => 3, 'codigo' => 'INAFECTO', 'descripcion' => 'Inafecto'],
            ['id' => 4, 'codigo' => 'POR_REVISAR', 'descripcion' => 'Clasificacion pendiente de revision'],
        ]);

        Schema::create('tbl_unidades', function (Blueprint $table) {
            $this->configureTable($table);
            $table->tinyIncrements('id');
            $table->string('nombre', 100)->unique();
            $table->string('codigo', 8)->unique();
            $table->boolean('fraccionable')->default(false);
        });
        DB::table('tbl_unidades')->insert([
            ['nombre' => 'Unidad', 'codigo' => 'NIU', 'fraccionable' => false],
            ['nombre' => 'Kilogramo', 'codigo' => 'KGM', 'fraccionable' => true],
            ['nombre' => 'Litro', 'codigo' => 'LTR', 'fraccionable' => true],
        ]);

        Schema::create('tbl_categorias', function (Blueprint $table) {
            $this->configureTable($table);
            $table->smallIncrements('id');
            $table->string('nombre', 100)->unique();
            $table->boolean('activo')->default(true);
        });

        Schema::create('tbl_productos', function (Blueprint $table) {
            $this->configureTable($table);
            $table->smallIncrements('id');
            $table->string('codigo_interno', 50)->nullable()->unique();
            $table->string('descripcion', 200)->index();
            $table->unsignedTinyInteger('id_unidad');
            $table->unsignedSmallInteger('id_categoria');
            $table->decimal('precio_compra', 10, 4)->nullable();
            $table->dateTime('fecha_ultimo_costo', 6)->nullable();
            $table->unsignedTinyInteger('afectacion')->default(4);
            $table->string('motivo_revision')->nullable();
            $table->boolean('activo')->default(true);
            $table->dateTime('fecha_actualizacion', 6)->useCurrent()->useCurrentOnUpdate();
            $table->foreign('id_unidad')->references('id')->on('tbl_unidades');
            $table->foreign('id_categoria')->references('id')->on('tbl_categorias');
            $table->foreign('afectacion')->references('id')->on('tbl_afectaciones');
        });

        Schema::create('tbl_presentaciones', function (Blueprint $table) use ($mysql) {
            $this->configureTable($table);
            $table->mediumIncrements('id');
            $table->unsignedSmallInteger('id_producto');
            $table->string('nombre', 100);
            $barcode = $table->string('codigo_barras', 64)->nullable()->unique();
            if ($mysql) {
                $barcode->charset('ascii')->collation('ascii_bin');
            }
            $table->decimal('factor_conversion', 9, 3);
            $table->decimal('precio_venta', 10, 4);
            $table->boolean('activo')->default(true);
            $table->unique(['id_producto', 'nombre']);
            $table->unique(['id', 'id_producto']);
            $table->foreign('id_producto')->references('id')->on('tbl_productos');
        });

        if ($mysql) {
            DB::statement('ALTER TABLE tbl_productos ADD CHECK (precio_compra >= 0)');
            DB::statement('ALTER TABLE tbl_presentaciones ADD CHECK (codigo_barras IS NULL OR CHAR_LENGTH(TRIM(codigo_barras)) > 0), ADD CHECK (factor_conversion > 0), ADD CHECK (precio_venta >= 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('tbl_presentaciones');
        Schema::dropIfExists('tbl_productos');
        Schema::dropIfExists('tbl_categorias');
        Schema::dropIfExists('tbl_unidades');
        Schema::dropIfExists('tbl_afectaciones');
    }

    private function configureTable(Blueprint $table): void
    {
        $table->engine('InnoDB');
        $table->charset('utf8mb4');
        $table->collation('utf8mb4_spanish_ci');
    }
};
