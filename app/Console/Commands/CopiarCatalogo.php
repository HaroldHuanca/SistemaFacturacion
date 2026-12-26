<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

class CopiarCatalogo extends Command
{
    protected $signature = 'tienda:copiar-catalogo {--origen=} {--destino=}
        {--socket-origen=} {--socket-destino=} {--series-prueba} {--aplicar}';

    protected $description = 'Añade productos faltantes desde otra base V3 local. Sin --aplicar solo compara.';

    private function conexion(string $lado): Connection
    {
        $nombre = (string) $this->option($lado);
        if (! preg_match('/^[a-zA-Z0-9_]{1,64}$/D', $nombre)) {
            throw new RuntimeException("Especifica --$lado con el nombre de la base.");
        }
        $config = DB::connection()->getConfig();
        if (! in_array($config['driver'], ['mysql', 'mariadb'], true)) {
            throw new RuntimeException('Configura MariaDB o MySQL en Laravel.');
        }
        $config['database'] = $nombre;
        $config['url'] = null;
        if ($socket = $this->option('socket-'.$lado)) {
            $config['unix_socket'] = $socket;
            $config['username'] = posix_getpwuid(posix_getuid())['name'];
            $config['password'] = '';
        }
        if (empty($config['unix_socket'])) {
            throw new RuntimeException('Usa un socket local.');
        }

        $config['name'] = 'catalogo_'.$lado;
        $db = DB::build($config);
        if ($db->selectOne('SELECT DATABASE() AS nombre')->nombre !== $nombre) {
            throw new RuntimeException("La conexión de $lado apunta a otra base.");
        }

        return $db;
    }

    public function handle(): int
    {
        try {
            $origen = $this->conexion('origen');
            $destino = $this->conexion('destino');
            if ($origen->getDatabaseName() === $destino->getDatabaseName()) {
                throw new RuntimeException('Elige bases con nombres distintos.');
            }
            $origen->statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
            $origen->beginTransaction();
            try {
                $destino->transaction(fn () => $this->copiar($origen, $destino));
            } finally {
                $origen->rollBack();
            }
            $this->info($this->option('aplicar') ? 'Carga confirmada.' : 'Vista previa sin escritura. Añade --aplicar para importar.');

            return self::SUCCESS;
        } catch (Throwable $e) {
            $this->error(get_class($e) === RuntimeException::class ? $e->getMessage() : 'No se completó la copia. Revisa acceso, migraciones y restricciones de las dos bases. Código '.$e->getCode());

            return self::FAILURE;
        }
    }

    private function copiar(Connection $src, Connection $dst): void
    {
        $aplicar = $this->option('aplicar');
        $this->line($src->getDatabaseName().' a '.$dst->getDatabaseName());
        $almacen = $dst->table('tbl_almacenes')->where(['nombre' => 'Tienda principal', 'activo' => 1])->lockForUpdate()->value('id');
        $actor = $dst->table('tbl_usuarios')->where(['rol' => 1, 'activo' => 1])->orderBy('id')->value('id');
        $tipo = $dst->table('tbl_tipos_movimiento')->where('codigo', 'INICIAL')->value('id');
        $desde = $src->table('tbl_almacenes')->where('nombre', 'Tienda principal')->value('id');
        if (! $actor || ! $tipo || ! $almacen || ! $desde) {
            throw new RuntimeException('Se requiere Tienda principal en ambas bases y un administrador activo en el destino.');
        }
        $saldos = $src->table('tbl_existencias')->where('id_almacen', $desde)->get()->keyBy('id_producto');
        $presentaciones = $src->table('tbl_presentaciones')->get()->groupBy('id_producto');
        $codigos = $dst->table('tbl_productos')->whereNotNull('codigo_interno')->pluck('id', 'codigo_interno');
        $barras = $dst->table('tbl_presentaciones')->whereNotNull('codigo_barras')->pluck('id_producto', 'codigo_barras');
        $categorias = $dst->table('tbl_categorias')->pluck('id', 'nombre');
        $nombres = $src->table('tbl_categorias')->get()->keyBy('id');
        foreach (['tbl_unidades', 'tbl_afectaciones'] as $tabla) {
            if ($src->table($tabla)->orderBy('id')->get()->all() != $dst->table($tabla)->orderBy('id')->get()->all()) {
                throw new RuntimeException("Catálogos incompatibles en $tabla.");
            }
        }
        $nuevos = $omitidos = $filas = 0;
        foreach ($src->table('tbl_productos')->orderBy('id')->get() as $producto) {
            $id = $producto->id;
            $items = $presentaciones->get($id, collect());
            $claves = $items->pluck('codigo_barras')->filter(fn ($v) => $v !== null)->map(fn ($v) => $barras->get($v));
            if ($producto->codigo_interno !== null) {
                $claves->push($codigos->get($producto->codigo_interno));
            }
            if (! $claves->count() || $claves->uniqueStrict()->count() !== 1) {
                throw new RuntimeException("Identificación incompleta o conflictiva en producto $id. No se importó el lote.");
            }
            if ($claves->first() !== null) {
                $omitidos++;

                continue;
            }
            $nuevos++;
            $filas += $items->count();
            if (! $aplicar) {
                continue;
            }
            $categoria = $nombres[$producto->id_categoria];
            if (! $categorias->has($categoria->nombre)) {
                $categorias[$categoria->nombre] = $dst->table('tbl_categorias')->insertGetId(['nombre' => $categoria->nombre, 'activo' => $categoria->activo]);
            }
            $producto->id_categoria = $categorias[$categoria->nombre];
            unset($producto->id);
            $nuevo = $dst->table('tbl_productos')->insertGetId((array) $producto);
            foreach ($items as $item) {
                unset($item->id);
                $item->id_producto = $nuevo;
                $dst->table('tbl_presentaciones')->insert((array) $item);
            }
            if ($saldo = $saldos->get($id)) {
                $clave = ['id_producto' => $nuevo, 'id_almacen' => $almacen];
                $dst->table('tbl_existencias')->insert($clave + ['cantidad' => $saldo->cantidad, 'stock_minimo' => $saldo->stock_minimo]);
                if ($saldo->cantidad !== '0.000') {
                    $dst->table('tbl_movimientos_inventario')->insert($clave + ['id_usuario' => $actor, 'tipo' => $tipo, 'cantidad' => $saldo->cantidad, 'stock_anterior' => '0.000', 'stock_posterior' => $saldo->cantidad, 'motivo' => 'Saldo inicial de catálogo importado']);
                }
            }
        }
        $this->info("Productos nuevos $nuevos, presentaciones nuevas $filas, productos existentes $omitidos.");
        if ($this->option('series-prueba')) {
            $this->series($dst, $aplicar);
        }
    }

    private function series(Connection $dst, bool $aplicar): void
    {
        if (! preg_match('/(?:^|_)(piloto|pruebas?|revision)(?:_|$)/i', $dst->getDatabaseName())) {
            throw new RuntimeException('Usa --series-prueba solo en una base de piloto, revisión o pruebas.');
        }
        $empresa = $dst->table('tbl_empresa')->where(['ruc' => '20123456786', 'activo' => 1])->value('id');
        if (! $empresa && $dst->table('tbl_empresa')->exists()) {
            throw new RuntimeException('Revisa el emisor existente antes de crear series ficticias.');
        }
        if (! $empresa && $aplicar) {
            $empresa = $dst->table('tbl_empresa')->insertGetId(['ruc' => '20123456786', 'razon_social' => 'Emisor ficticio de pruebas', 'direccion' => 'Av. Ficticia 123', 'ubigeo' => '150101', 'departamento' => 'LIMA', 'provincia' => 'LIMA', 'distrito' => 'LIMA']);
        }
        foreach (['B001' => 3, 'F001' => 1, 'BC01' => 7, 'FC01' => 7] as $serie => $tipo) {
            if ($tipo === 7 && $dst->table('tbl_series')->where(['id_empresa' => $empresa, 'tipo' => 7, 'activo' => true])
                ->where('serie', 'like', $serie[0].'%')->where('serie', '<>', $serie)->exists()) {
                throw new RuntimeException("Ya existe otra serie activa para el prefijo de $serie. Revisa la configuración.");
            }
            $actual = $dst->table('tbl_series')->where('serie', $serie)->get();
            if ($actual->isNotEmpty()) {
                $fila = $actual->first();
                if ($actual->count() !== 1 || ! $fila->activo || $fila->tipo != $tipo || $fila->id_empresa != $empresa) {
                    throw new RuntimeException("Conflicto de serie $serie.");
                }
                $this->line("$serie activa. Contador conservado.");
            } else {
                $this->line("$serie nueva para pruebas.");
                if ($aplicar) {
                    $dst->table('tbl_series')->insert(['id_empresa' => $empresa, 'tipo' => $tipo, 'serie' => $serie]);
                }
            }
        }
    }
}
