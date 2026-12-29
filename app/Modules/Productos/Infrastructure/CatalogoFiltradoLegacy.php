<?php

namespace App\Modules\Productos\Infrastructure;

use Brick\Math\BigDecimal;
use Illuminate\Support\Collection;
use InvalidArgumentException;

class CatalogoFiltradoLegacy
{
    private const TABLAS = [
        'tunidad' => ['claveUnidad', 'Unidad'],
        'tcategoria' => ['claveCategoria', 'Categoria'],
        'productosFiltrados' => [
            'claveProducto', 'claveUnidad', 'claveCategoria', 'Descripcion', 'precioCompra', 'precioVenta',
            'tributacion', 'cantidad', 'cantidadMinima', 'exonerado', 'INVENTARIO',
        ],
    ];

    public function leer(string $ruta): Collection
    {
        if (! is_file($ruta) || ! is_readable($ruta)) {
            throw new InvalidArgumentException('Coloca el SQL privado del catálogo filtrado o indica --archivo.');
        }
        $sql = file_get_contents($ruta);
        if (! is_string($sql) || ! mb_check_encoding($sql, 'UTF-8')
            || ! preg_match("/^SET SQL_MODE\\s*=\\s*'NO_BACKSLASH_ESCAPES';/mi", $sql)) {
            throw new InvalidArgumentException('Se esperaba el respaldo UTF-8 con NO_BACKSLASH_ESCAPES.');
        }

        $unidades = $this->nombres($sql, 'tunidad');
        $categorias = $this->nombres($sql, 'tcategoria');
        $productos = collect();
        $claves = [];
        foreach ($this->filas($sql, 'productosFiltrados') as $i => $fila) {
            [$clave, $unidad, $categoria, $descripcion, $costo, $precio, $tributa, $saldo, , $exonerado] = $fila;
            $n = $i + 1;
            if (! is_string($clave) || ! preg_match('/\A[A-Za-z0-9]{1,15}\z/', $clave)
                || isset($claves[strtoupper($clave)]) || ! isset($unidades[$unidad], $categorias[$categoria])
                || ! is_string($descripcion) || trim($descripcion) === '' || mb_strlen($descripcion) > 200
                || ! in_array($tributa, ['0', '1'], true) || ($tributa === '1' && ! in_array($exonerado, ['0', '1'], true))) {
                throw new InvalidArgumentException("Datos de catálogo incompatibles o clave repetida en la fila $n.");
            }
            $claves[strtoupper($clave)] = true;
            $afectacion = match (true) {
                $tributa === '0' => 'POR_REVISAR',
                $exonerado === '1' => 'EXONERADO',
                default => 'GRAVADO',
            };
            $productos->push([
                'clave' => $clave, 'fila' => $n, 'descripcion' => trim($descripcion),
                'presentacion' => $unidades[$unidad], 'categoria' => $categorias[$categoria],
                'precio_compra' => $costo === null ? null : $this->precio($costo, $n, minimo: '0'),
                'precio_venta' => $this->precio($precio, $n, minimo: '0.0001'),
                'afectacion' => $afectacion,
                'saldo_negativo' => $saldo !== null && str_starts_with($saldo, '-') && BigDecimal::of($saldo)->isNegative(),
            ]);
        }

        return $productos;
    }

    private function nombres(string $sql, string $tabla): array
    {
        $nombres = [];
        foreach ($this->filas($sql, $tabla) as [$id, $nombre]) {
            if (! $id || ! ctype_digit($id) || isset($nombres[$id]) || ! is_string($nombre)
                || trim($nombre) === '' || mb_strlen($nombre) > 100) {
                throw new InvalidArgumentException("Catálogo de referencia inválido en $tabla.");
            }
            $nombres[$id] = trim($nombre);
        }

        return $nombres;
    }

    private function filas(string $sql, string $tabla): array
    {
        $patron = preg_quote($tabla, '/');
        preg_match('/^CREATE TABLE `'.$patron.'`\s*\(\R(.*?)^\)/ms', $sql, $estructura);
        preg_match_all('/^\h+`([A-Za-z][A-Za-z0-9_]*)`\h+/m', $estructura[1] ?? '', $columnas);
        if ($columnas[1] !== self::TABLAS[$tabla]) {
            throw new InvalidArgumentException("El orden de las columnas de $tabla no coincide con el formato admitido.");
        }
        preg_match_all('/^\h*INSERT INTO `'.$patron.'`\h+([^\r\n]*)/mi', $sql, $bloques);
        if (! $bloques[1]) {
            throw new InvalidArgumentException("El respaldo no contiene filas de $tabla.");
        }

        $campo = <<<'REGEX'
            '(?:[^']|'')*'|NULL|-?\d+(?:\.\d+)?
            REGEX;
        $tupla = '/\G\h*\(\h*((?:'.$campo.')(?:\h*,\h*(?:'.$campo.'))*)\h*\)\h*([,;])/i';
        $filas = [];
        foreach ($bloques[1] as $bloque) {
            if (! preg_match('/\AVALUES\h*/i', $bloque, $inicio)) {
                throw new InvalidArgumentException("Se esperaba INSERT VALUES en $tabla.");
            }
            $posicion = strlen($inicio[0]);
            do {
                if (! preg_match($tupla, $bloque, $coincide, 0, $posicion)) {
                    throw new InvalidArgumentException("Formato de INSERT inesperado en $tabla, fila ".(count($filas) + 1).'.');
                }
                $posicion += strlen($coincide[0]);
                preg_match_all('/'.$campo.'/i', $coincide[1], $valores);
                if (count($valores[0]) !== count(self::TABLAS[$tabla])) {
                    throw new InvalidArgumentException("Número de valores inesperado en $tabla, fila ".(count($filas) + 1).'.');
                }
                $filas[] = array_map(static function ($valor) {
                    if (str_starts_with($valor, "'")) {
                        return str_replace("''", "'", substr($valor, 1, -1));
                    }

                    return strtoupper($valor) === 'NULL' ? null : $valor;
                }, $valores[0]);
            } while ($coincide[2] === ',');
            if (trim(substr($bloque, $posicion)) !== '') {
                throw new InvalidArgumentException("Hay contenido adicional en una sentencia de $tabla.");
            }
        }

        return $filas;
    }

    private function precio(?string $valor, int $fila, string $minimo): string
    {
        if ($valor === null || ! preg_match('/\A[0-9]{1,6}(?:\.[0-9]{1,4})?\z/', $valor)
            || BigDecimal::of($valor)->isLessThan($minimo)) {
            throw new InvalidArgumentException("Precio o costo fuera de rango en la fila $fila.");
        }

        return (string) BigDecimal::of($valor)->toScale(4);
    }
}
