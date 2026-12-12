<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class CargarDatosPiloto extends Command
{
    protected $signature = 'tienda:cargar-datos-piloto {--base= : Confirma el nombre de la base aislada tienda_piloto}';

    protected $description = 'Carga productos y existencias ficticios en una base aislada de piloto';

    public function handle(): int
    {
        $base = $this->option('base');
        if (! app()->environment('local', 'testing') || ! is_string($base)
            || ! preg_match('/\Atienda_piloto(?:_[a-z0-9]+)*\z/', $base)
            || $base !== DB::connection()->getDatabaseName()
            || ! in_array(DB::getDriverName(), ['mariadb', 'mysql'], true)) {
            $this->error('Usa APP_ENV=local, una base MariaDB/MySQL tienda_piloto y confirma su nombre con --base.');

            return self::INVALID;
        }

        if (! Schema::hasTable('tbl_cierres_caja')) {
            $this->error('Ejecuta php artisan migrate en la base del piloto primero.');

            return self::FAILURE;
        }

        return DB::transaction(function () {
            $almacen = DB::table('tbl_almacenes')->where(['nombre' => 'Tienda principal', 'activo' => true])
                ->lockForUpdate()->value('id');
            $administrador = DB::table('tbl_usuarios')->where(['rol' => User::ADMINISTRADOR, 'activo' => true])
                ->orderBy('id')->value('id');
            if (! $almacen || ! $administrador) {
                $this->error('Habilita Tienda principal y crea el administrador con php artisan acceso:crear-administrador.');

                return self::FAILURE;
            }

            if (DB::table('tbl_productos')->whereNull('codigo_interno')
                ->orWhere('codigo_interno', 'not like', 'PILOTO-%')->exists()) {
                $this->error('La base contiene productos ajenos al piloto. Usa un esquema aislado nuevo.');

                return self::FAILURE;
            }

            if ($this->callSilent('ventas:habilitar-caja-web') !== self::SUCCESS) {
                $this->error('Comprueba que la caja web existente esté activa y pertenezca a Tienda principal.');

                return self::FAILURE;
            }

            $categoria = DB::table('tbl_categorias')->where('nombre', 'Catálogo ficticio del piloto')->value('id')
                ?? DB::table('tbl_categorias')->insertGetId(['nombre' => 'Catálogo ficticio del piloto']);
            $unidades = DB::table('tbl_unidades')->pluck('id', 'codigo');
            $afectaciones = DB::table('tbl_afectaciones')->pluck('id', 'codigo');
            $inicial = DB::table('tbl_tipos_movimiento')->where('codigo', 'INICIAL')->value('id');
            $productos = [
                ['PILOTO-AGUA', 'Agua ficticia 500 ml', 'NIU', 'GRAVADO', '1.2000', [
                    ['Botella', '2000000000015', '1.000', '2.50'],
                    ['Paquete de 6', '2000000000022', '6.000', '13.50'],
                ]],
                ['PILOTO-AGUA-600', 'Agua ficticia 600ml', 'NIU', 'GRAVADO', '1.3500', [
                    ['unitaria', '2000000000046', '1.000', '2.80'],
                    ['paquete de 6 unidades', '2000000000053', '6.000', '15.00'],
                ]],
                ['PILOTO-ARROZ', 'Arroz ficticio a granel', 'KGM', 'GRAVADO', '3.5000', [
                    ['Kilogramo', '2000000000039', '1.000', '5.40'],
                ]],
                ['PILOTO-MANZANA', 'Manzana ficticia a granel', 'KGM', 'EXONERADO', '4.1000', [
                    ['Kilogramo', null, '1.000', '6.80'],
                ]],
                ['PILOTO-GALLETA', 'Galletas ficticias de vainilla', 'NIU', 'POR_REVISAR', '0.6500', [
                    ['Paquete', null, '1.000', '1.00'],
                ]],
            ];

            $creados = 0;
            foreach ($productos as [$codigo, $descripcion, $unidad, $afectacion, $costo, $presentaciones]) {
                if (DB::table('tbl_productos')->where('codigo_interno', $codigo)->exists()) {
                    continue;
                }

                $producto = DB::table('tbl_productos')->insertGetId([
                    'codigo_interno' => $codigo, 'descripcion' => $descripcion, 'id_unidad' => $unidades[$unidad],
                    'id_categoria' => $categoria, 'afectacion' => $afectaciones[$afectacion], 'precio_compra' => $costo,
                    'motivo_revision' => $afectacion === 'POR_REVISAR' ? 'Producto ficticio para probar la revisión' : null,
                ]);
                foreach ($presentaciones as [$nombre, $barras, $factor, $precio]) {
                    DB::table('tbl_presentaciones')->insert([
                        'id_producto' => $producto, 'nombre' => $nombre, 'codigo_barras' => $barras,
                        'factor_conversion' => $factor, 'precio_venta' => $precio,
                    ]);
                }
                DB::table('tbl_existencias')->insert([
                    'id_producto' => $producto, 'id_almacen' => $almacen, 'cantidad' => '100.000', 'stock_minimo' => '50.000',
                ]);
                DB::table('tbl_movimientos_inventario')->insert([
                    'id_producto' => $producto, 'id_almacen' => $almacen, 'id_usuario' => $administrador, 'tipo' => $inicial,
                    'cantidad' => '100.000', 'stock_anterior' => '0.000', 'stock_posterior' => '100.000',
                    'motivo' => 'Saldo inicial de catálogo ficticio',
                ]);
                $creados++;
            }

            foreach (['tbl_clientes' => 'Cliente ficticio del piloto', 'tbl_proveedores' => 'Proveedor ficticio del piloto'] as $tabla => $nombre) {
                if (! DB::table($tabla)->where('nombre', $nombre)->exists()) {
                    DB::table($tabla)->insert(['nombre' => $nombre, 'tipo_documento' => 0]);
                }
            }

            $this->info("Caja web disponible. Productos ficticios nuevos: {$creados}.");

            return self::SUCCESS;
        }, 3);
    }
}
