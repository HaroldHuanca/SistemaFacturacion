<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Modules\Inventario\Application\AjustarExistencia;
use App\Modules\Facturacion\Application\ConfiguracionFiscal;
use App\Modules\Productos\Infrastructure\CatalogoFiltradoLegacy;
use Brick\Math\BigDecimal;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Throwable;

class ImportarCatalogoProduccion extends Command
{
    protected $signature = 'tienda:importar-catalogo-produccion
        {--archivo=legacy/bdtienda_filtrada.sql : Respaldo SQL privado}
        {--base= : Confirma el nombre exacto de la conexión de destino}
        {--validacion : Permite únicamente una base aislada tienda_prueba_catalogo}
        {--apertura-provisional : Solo productos nuevos, saldo inicial 50 y mínimo 10 en Tienda principal}
        {--aplicar : Escribe el catálogo después de verificar el destino}';

    protected $description = 'Previsualiza o importa el catálogo filtrado de producción con apertura provisional opcional';

    public function handle(CatalogoFiltradoLegacy $origen, ConfiguracionFiscal $configuracion): int
    {
        try {
            $productos = $origen->leer($this->option('archivo'));
            $base = DB::getDatabaseName();
            $validacion = $this->option('validacion');
            if ($this->option('base') !== $base || ($validacion
                ? ! preg_match('/\Atienda_prueba_catalogo(?:_[a-z0-9]+)*\z/', $base)
                : ! $configuracion->baseProduccion())) {
                throw new InvalidArgumentException('Confirma la conexión con --base y usa la base autorizada de producción o --validacion en tienda_prueba_catalogo.');
            }

            $aplicar = (bool) $this->option('aplicar');
            $conteo = $productos->countBy('afectacion');
            $this->info(sprintf('Destino %s. Productos %d · GRAVADO %d · EXONERADO %d · POR_REVISAR %d.',
                $base, $productos->count(), $conteo->get('GRAVADO', 0), $conteo->get('EXONERADO', 0), $conteo->get('POR_REVISAR', 0)));
            $this->line('Filas con saldo negativo en origen: '.$productos->where('saldo_negativo', true)->count().'. Los saldos de apertura se cargan por separado.');
            $nuevos = DB::transaction(fn () => $this->importar($productos, $aplicar), 3);
            $this->info(sprintf('%s Nuevos: %d. Ya coincidentes: %d.',
                $aplicar ? 'Carga confirmada.' : 'Vista previa sin escritura.', $nuevos, $productos->count() - $nuevos));

            return self::SUCCESS;
        } catch (InvalidArgumentException $error) {
            $this->error($error->getMessage());
        } catch (Throwable $error) {
            $this->error('La carga no se aplicó. Revisa el archivo, la conexión y las migraciones. Código '.$error->getCode().'.');
        }

        return self::FAILURE;
    }

    private function importar(Collection $productos, bool $aplicar): int
    {
        // Comparte el bloqueo con las cargas de catálogo y las operaciones de inventario en Tienda principal.
        $almacen = DB::table('tbl_almacenes')->where(['nombre' => 'Tienda principal', 'activo' => true])->lockForUpdate()->first();
        $unidad = DB::table('tbl_unidades')->where('codigo', 'NIU')->value('id');
        $afectaciones = DB::table('tbl_afectaciones')->pluck('id', 'codigo');
        if (! $almacen || ! $unidad || ! $afectaciones->has(['GRAVADO', 'EXONERADO', 'POR_REVISAR'])) {
            throw new InvalidArgumentException('Aplica las migraciones V3 y comprueba los catálogos de Tienda principal.');
        }

        $actor = null;
        if ($this->option('apertura-provisional')) {
            $actor = DB::table('tbl_usuarios')->where(['rol' => User::ADMINISTRADOR, 'activo' => true])->lockForUpdate()->sole()->id;
            $this->info('Solo productos nuevos: apertura provisional de 50 unidades y mínimo 10. Se conserva todo saldo existente.');
        }
        $categorias = [];
        $nuevos = 0;
        foreach ($productos as $fila) {
            $codigo = $fila['clave'];
            $interno = ctype_digit($codigo) ? null : $codigo;
            $barras = $interno === null ? $codigo : null;
            $coincidencia = $this->encontrar($fila, $interno, $barras);
            $categoria = $fila['categoria'];
            if (! array_key_exists($categoria, $categorias)) {
                $categorias[$categoria] = DB::table('tbl_categorias')->where('nombre', $categoria)->value('id')
                    ?? ($aplicar ? DB::table('tbl_categorias')->insertGetId(['nombre' => $categoria]) : null);
            }
            $datos = [
                'codigo_interno' => $interno, 'descripcion' => $fila['descripcion'], 'id_unidad' => $unidad,
                'id_categoria' => $categorias[$categoria], 'precio_compra' => $fila['precio_compra'],
                'afectacion' => $afectaciones[$fila['afectacion']], 'activo' => true,
            ];
            $presentacion = [
                'nombre' => $fila['presentacion'], 'codigo_barras' => $barras,
                'factor_conversion' => '1.000', 'precio_venta' => $fila['precio_venta'], 'activo' => true,
            ];
            if ($coincidencia) {
                $this->comprobarCoincidencia($coincidencia, $datos, $presentacion, $fila['fila']);

                continue;
            }
            $nuevos++;
            if ($aplicar) {
                $datos['motivo_revision'] = $fila['afectacion'] === 'POR_REVISAR' ? 'Tributación desactivada en el catálogo filtrado' : null;
                $id = DB::table('tbl_productos')->insertGetId($datos);
                DB::table('tbl_presentaciones')->insert($presentacion + ['id_producto' => $id]);
                if ($actor !== null) {
                    app(AjustarExistencia::class)->ejecutar($id, $almacen->id, $actor, [
                        'cantidad' => '50.000', 'ultimo_movimiento' => 0,
                        'motivo' => 'Apertura provisional por importación. Pendiente de conteo físico.',
                    ]);
                    DB::table('tbl_existencias')->where(['id_producto' => $id, 'id_almacen' => $almacen->id])
                        ->update(['stock_minimo' => '10.000']);
                }
            }
        }

        return $nuevos;
    }

    private function encontrar(array $fila, ?string $interno, ?string $barras): ?object
    {
        $porInterno = DB::table('tbl_productos')->where('codigo_interno', $fila['clave'])->first();
        $porBarras = DB::table('tbl_presentaciones')->where('codigo_barras', $fila['clave'])->first();
        if (($porInterno && ($interno === null || $porBarras)) || ($porBarras && $barras === null)) {
            throw new InvalidArgumentException('Identificador ya usado con otra clase de código en la fila '.$fila['fila'].'.');
        }

        return $porInterno ?? ($porBarras ? DB::table('tbl_productos')->find($porBarras->id_producto) : null);
    }

    private function comprobarCoincidencia(object $existente, array $producto, array $presentacion, int $fila): void
    {
        $unica = DB::table('tbl_presentaciones')->where('id_producto', $existente->id)->limit(2)->get();
        if ($unica->count() === 1 && $this->coincide($existente, $producto) && $this->coincide($unica->first(), $presentacion)) {
            return;
        }

        throw new InvalidArgumentException("La fila $fila difiere del catálogo de destino. Revisa la coincidencia antes de importar.");
    }

    private function coincide(object $existente, array $esperado): bool
    {
        foreach ($esperado as $campo => $valor) {
            $actual = $existente->$campo;
            if ($actual === null || $valor === null) {
                if ($actual !== $valor) {
                    return false;
                }
            } elseif (in_array($campo, ['precio_compra', 'precio_venta', 'factor_conversion'], true)) {
                if (! BigDecimal::of((string) $actual)->isEqualTo($valor)) {
                    return false;
                }
            } elseif ((string) $actual !== (string) $valor) {
                return false;
            }
        }

        return true;
    }
}
