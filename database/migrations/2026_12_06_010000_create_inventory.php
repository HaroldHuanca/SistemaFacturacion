<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $mysql = in_array(DB::getDriverName(), ['mysql', 'mariadb'], true);
        Schema::create('tbl_almacenes', function (Blueprint $table) {
            $this->configure($table);
            $table->tinyIncrements('id');
            $table->string('nombre', 100)->unique();
            $table->boolean('activo')->default(true);
        });
        DB::table('tbl_almacenes')->insert(['nombre' => 'Tienda principal']);

        Schema::create('tbl_tipos_movimiento', function (Blueprint $table) use ($mysql) {
            $this->configure($table);
            $table->unsignedTinyInteger('id')->primary();
            $codigo = $table->string('codigo', 32)->unique();
            if ($mysql) {
                $codigo->charset('ascii')->collation('ascii_bin');
            }
            $table->string('descripcion', 150);
        });
        DB::table('tbl_tipos_movimiento')->insert([
            ['id' => 1, 'codigo' => 'VENTA', 'descripcion' => 'Salida por venta'],
            ['id' => 2, 'codigo' => 'COMPRA', 'descripcion' => 'Entrada por compra'],
            ['id' => 3, 'codigo' => 'BONIFICACION', 'descripcion' => 'Entrada por bonificacion'],
            ['id' => 4, 'codigo' => 'AJUSTE', 'descripcion' => 'Ajuste de inventario'],
            ['id' => 5, 'codigo' => 'INICIAL', 'descripcion' => 'Saldo inicial'],
            ['id' => 6, 'codigo' => 'REVERSO', 'descripcion' => 'Reversion de movimiento'],
        ]);

        Schema::create('tbl_existencias', function (Blueprint $table) {
            $this->configure($table);
            $table->unsignedSmallInteger('id_producto');
            $table->unsignedTinyInteger('id_almacen');
            $table->decimal('cantidad', 9, 3)->default(0);
            $table->decimal('stock_minimo', 9, 3)->default(0);
            $table->primary(['id_producto', 'id_almacen']);
            $table->foreign('id_producto')->references('id')->on('tbl_productos');
            $table->foreign('id_almacen')->references('id')->on('tbl_almacenes');
        });

        Schema::create('tbl_movimientos_inventario', function (Blueprint $table) {
            $this->configure($table);
            $table->increments('id');
            $table->unsignedSmallInteger('id_producto');
            $table->unsignedTinyInteger('id_almacen');
            $table->unsignedSmallInteger('id_usuario');
            $table->unsignedTinyInteger('tipo');
            $table->decimal('cantidad', 9, 3)->comment('Firmada: positiva entrada, negativa salida');
            $table->decimal('stock_anterior', 9, 3);
            $table->decimal('stock_posterior', 9, 3);
            $table->unsignedInteger('id_venta_individual')->nullable()->unique();
            $table->unsignedInteger('id_compra_detalle')->nullable()->unique();
            $table->unsignedInteger('id_bonificacion')->nullable()->unique();
            $table->unsignedInteger('id_reverso_de')->nullable()->unique();
            $table->string('motivo', 255);
            $table->dateTime('fecha_hora', 6)->useCurrent();
            $table->foreign(['id_producto', 'id_almacen'], 'fk_movimiento_existencia')->references(['id_producto', 'id_almacen'])->on('tbl_existencias');
            $table->foreign('id_usuario')->references('id')->on('tbl_usuarios');
            $table->foreign('tipo')->references('id')->on('tbl_tipos_movimiento');
            $table->foreign('id_reverso_de')->references('id')->on('tbl_movimientos_inventario');
            $table->index(['id_producto', 'id_almacen', 'fecha_hora', 'id'], 'idx_movimiento_fecha');
        });

        if ($mysql) {
            DB::statement('ALTER TABLE tbl_existencias ADD CHECK (stock_minimo >= 0)');
            DB::statement('ALTER TABLE tbl_movimientos_inventario ADD CHECK (cantidad <> 0), ADD CHECK (stock_posterior = stock_anterior + cantidad)');
            DB::statement(<<<'SQL'
                ALTER TABLE tbl_movimientos_inventario ADD CHECK (
                    (tipo=1 AND cantidad<0 AND id_venta_individual IS NOT NULL AND id_compra_detalle IS NULL AND id_bonificacion IS NULL AND id_reverso_de IS NULL) OR
                    (tipo=2 AND cantidad>0 AND id_compra_detalle IS NOT NULL AND id_venta_individual IS NULL AND id_bonificacion IS NULL AND id_reverso_de IS NULL) OR
                    (tipo=3 AND cantidad>0 AND id_bonificacion IS NOT NULL AND id_venta_individual IS NULL AND id_compra_detalle IS NULL AND id_reverso_de IS NULL) OR
                    (tipo=6 AND id_reverso_de IS NOT NULL AND id_venta_individual IS NULL AND id_compra_detalle IS NULL AND id_bonificacion IS NULL) OR
                    (tipo IN (4,5) AND id_venta_individual IS NULL AND id_compra_detalle IS NULL AND id_bonificacion IS NULL AND id_reverso_de IS NULL)
                )
                SQL);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('tbl_movimientos_inventario');
        Schema::dropIfExists('tbl_existencias');
        Schema::dropIfExists('tbl_tipos_movimiento');
        Schema::dropIfExists('tbl_almacenes');
    }

    private function configure(Blueprint $table): void
    {
        $table->engine('InnoDB');
        $table->charset('utf8mb4');
        $table->collation('utf8mb4_spanish_ci');
    }
};
