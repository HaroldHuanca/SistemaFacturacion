<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class ImportarCatalogoPiloto extends Command
{
    protected $signature = 'tienda:importar-catalogo-piloto
        {--base= : Confirma el nombre de la base aislada tienda_piloto}
        {--archivo=legacy/tiendadb_datos.sql : Ruta al respaldo privado}
        {--verificar : Lee las tablas admitidas e informa sus filas}';

    protected $description = 'Importa el catálogo histórico en una base aislada de piloto';

    public function handle(): int
    {
        $base = $this->option('base');
        if (! $this->option('verificar') && (! app()->environment('local', 'testing')
            || ! is_string($base) || ! preg_match('/\Atienda_piloto(?:_[a-z0-9]+)*\z/', $base)
            || $base !== DB::connection()->getDatabaseName()
            || ! in_array(DB::getDriverName(), ['mariadb', 'mysql'], true))) {
            $this->error('Selecciona una base aislada tienda_piloto y confirma su nombre con --base.');

            return self::INVALID;
        }

        try {
            $ruta = $this->option('archivo');
            if (! is_file($ruta) || ! is_readable($ruta)) {
                throw new InvalidArgumentException('Coloca el respaldo privado en legacy/tiendadb_datos.sql o indica --archivo.');
            }

            $sql = (string) file_get_contents($ruta);
            $categorias = array_column($this->filas($sql, 'categorias', 2), 1, 0);
            $unidades = array_column($this->filas($sql, 'unidades', 3), 1, 0);
            $productos = $this->filas($sql, 'productos', 11);
            $clientes = $this->filas($sql, 'clientes', 4);
            $proveedores = $this->filas($sql, 'proveedores', 4);
            $this->info(sprintf('Respaldo leído. Categorías: %d, productos: %d, clientes: %d, proveedores: %d.',
                count($categorias), count($productos), count($clientes), count($proveedores)));
            if ($this->option('verificar')) {
                return self::SUCCESS;
            }

            $nuevos = DB::transaction(function () use ($categorias, $unidades, $productos, $clientes, $proveedores) {
                $almacen = DB::table('tbl_almacenes')->where(['nombre' => 'Tienda principal', 'activo' => true])
                    ->lockForUpdate()->value('id');
                $administrador = DB::table('tbl_usuarios')->where(['rol' => User::ADMINISTRADOR, 'activo' => true])
                    ->orderBy('id')->value('id');
                if (! $almacen || ! $administrador) {
                    throw new InvalidArgumentException('Ejecuta las migraciones y crea un administrador activo antes de importar.');
                }
                if ($this->callSilent('ventas:habilitar-caja-web') !== self::SUCCESS) {
                    throw new InvalidArgumentException('Comprueba el estado de la caja web del piloto.');
                }

                return [
                    'Productos' => $this->productos($productos, $categorias, $unidades, $almacen, $administrador),
                    'Clientes' => $this->terceros('tbl_clientes', $clientes, [0 => 0, 1 => 1, 2 => 2, 253 => 2, 254 => 1, 255 => 0]),
                    'Proveedores' => $this->terceros('tbl_proveedores', $proveedores, [0 => 0, 1 => 2, 254 => 2, 255 => 0]),
                ];
            }, 3);
        } catch (InvalidArgumentException $error) {
            $this->error($error->getMessage());

            return self::FAILURE;
        } catch (QueryException $error) {
            $this->error('La importación se revirtió. Revisa la conexión, el esquema y los permisos. Código SQLSTATE '.$error->getCode().'.');

            return self::FAILURE;
        }

        foreach ($nuevos as $nombre => $cantidad) {
            $this->info("{$nombre} nuevos: {$cantidad}.");
        }

        return self::SUCCESS;
    }

    private function filas(string $sql, string $tabla, int $columnas): array
    {
        $inicio = '/^\h*INSERT\s+INTO\s+`?tbl_'.$tabla.'`?\s+VALUES\s*/mi';
        if (! preg_match($inicio, $sql, $coincidencia, PREG_OFFSET_CAPTURE)) {
            throw new InvalidArgumentException("El respaldo no contiene un bloque compatible para tbl_{$tabla}.");
        }
        $posicion = $coincidencia[0][1] + strlen($coincidencia[0][0]);
        $campo = <<<'REGEX'
            '(?:[^'\\]|\\.|'')*'|NULL|-?\d+(?:\.\d+)?
            REGEX;
        $filas = [];
        do {
            if (! preg_match('/\G\s*\(((?:(?:'.$campo.')\s*,\s*)*?(?:'.$campo.'))\)\s*([,;])/si',
                $sql, $tupla, PREG_OFFSET_CAPTURE, $posicion)) {
                throw new InvalidArgumentException("Formato inesperado en tbl_{$tabla}, fila ".(count($filas) + 1).'.');
            }
            $posicion += strlen($tupla[0][0]);
            preg_match_all('/'.$campo.'/si', $tupla[1][0], $valores);
            if (count($valores[0]) !== $columnas) {
                throw new InvalidArgumentException("Número inesperado de columnas en tbl_{$tabla}.");
            }
            $filas[] = array_map(function (string $valor) {
                if ($valor[0] !== "'") {
                    return strtoupper($valor) === 'NULL' ? null : $valor;
                }

                return strtr(substr($valor, 1, -1), ["''" => "'", "\\'" => "'", '\\\\' => '\\', '\\n' => "\n", '\\r' => "\r", '\\t' => "\t"]);
            }, $valores[0]);
        } while ($tupla[2][0] === ',');

        return $filas;
    }

    private function productos(array $filas, array $categorias, array $unidades, int $almacen, int $actor): int
    {
        $afectaciones = [0 => 4, 1 => 1, 2 => 2, 253 => 2, 254 => 1, 255 => 4];
        $unidad = DB::table('tbl_unidades')->where('codigo', 'NIU')->value('id');
        $inicial = DB::table('tbl_tipos_movimiento')->where('codigo', 'INICIAL')->value('id');
        $categoriasDestino = [];
        $creados = 0;

        foreach ($filas as [$origen, $barras, $presentacion, $categoria, $nombre, $costo, $precio, , , $estado]) {
            if ($barras === null || $barras === '' || ! isset($categorias[$categoria], $unidades[$presentacion], $afectaciones[$estado])) {
                throw new InvalidArgumentException("Datos de catálogo incompatibles en producto histórico #{$origen}.");
            }
            if (DB::table('tbl_presentaciones')->where('codigo_barras', $barras)->exists()) {
                continue;
            }

            $categoriasDestino[$categoria] ??= DB::table('tbl_categorias')->where('nombre', $categorias[$categoria])->value('id')
                ?? DB::table('tbl_categorias')->insertGetId(['nombre' => $categorias[$categoria]]);
            $activo = (int) $estado < 253;
            $id = DB::table('tbl_productos')->insertGetId([
                'descripcion' => $nombre, 'id_unidad' => $unidad, 'id_categoria' => $categoriasDestino[$categoria],
                'precio_compra' => $costo, 'afectacion' => $afectaciones[$estado], 'activo' => $activo,
                'motivo_revision' => $afectaciones[$estado] === 4 ? 'NO TRIBUTA en catálogo histórico' : null,
            ]);
            DB::table('tbl_presentaciones')->insert([
                'id_producto' => $id, 'nombre' => $unidades[$presentacion], 'codigo_barras' => $barras,
                'factor_conversion' => '1.000', 'precio_venta' => $precio, 'activo' => $activo,
            ]);
            $clave = ['id_producto' => $id, 'id_almacen' => $almacen];
            DB::table('tbl_existencias')->insert($clave + ['cantidad' => '100.000', 'stock_minimo' => '50.000']);
            DB::table('tbl_movimientos_inventario')->insert($clave + [
                'id_usuario' => $actor, 'tipo' => $inicial, 'cantidad' => '100.000', 'stock_anterior' => '0.000',
                'stock_posterior' => '100.000', 'motivo' => 'Saldo inicial de piloto con catálogo histórico',
            ]);
            $creados++;
        }

        return $creados;
    }

    private function terceros(string $tabla, array $filas, array $tipos): int
    {
        $creados = 0;
        foreach ($filas as [$origen, $documento, $nombre, $estado]) {
            $tipo = $tipos[$estado] ?? null;
            $documento = $tipo === 0 ? null : trim((string) $documento);
            if ($tipo === null || $documento === '') {
                throw new InvalidArgumentException("Documento incompatible en {$tabla}, fila histórica #{$origen}.");
            }

            $datos = ['tipo_documento' => $tipo, 'documento' => $documento];
            $coincidencia = DB::table($tabla)->where($datos);
            if ($tipo === 0) {
                $coincidencia->where('nombre', $nombre);
            }
            if ($coincidencia->exists()) {
                continue;
            }

            DB::table($tabla)->insert($datos + ['nombre' => $nombre, 'activo' => (int) $estado < 253]);
            $creados++;
        }

        return $creados;
    }
}
