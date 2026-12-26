<?php

namespace Tests\Feature;

use App\Modules\Facturacion\Application\GenerarComprobanteLocal;
use App\Modules\Ventas\Application\GenerarBoletaDeCobro;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class SerieCajaTest extends TestCase
{
    public static function opciones(): array
    {
        return [
            'código' => ['B001', false, true],
            'ID explícito' => ['17', true, true],
            'única activa' => [null, false, true],
            'ambigua' => ['B001', true, false],
            'sin configurar y varias' => [null, true, false],
            'factura' => ['F001', false, false],
            'inactiva' => ['B002', false, false],
        ];
    }

    #[DataProvider('opciones')]
    public function test_seleccion_de_boleta(?string $opcion, bool $otra, bool $valida): void
    {
        $this->assertSame(':memory:', DB::getDatabaseName());
        config(['comprobantes.serie_caja' => $opcion]);
        DB::statement('CREATE TABLE tbl_comprobantes (id INTEGER)');
        DB::statement('CREATE TABLE tbl_empresa (id INTEGER, activo INTEGER)');
        DB::statement('INSERT INTO tbl_empresa VALUES (1,1),(2,1),(3,0)');
        DB::statement('CREATE TABLE tbl_series (id INTEGER, id_empresa INTEGER, tipo INTEGER, activo INTEGER, serie TEXT)');
        DB::statement("INSERT INTO tbl_series VALUES (17,1,3,1,'B001'),(18,1,1,1,'F001'),(19,1,3,0,'B002'),(20,3,3,1,'B001')");
        if ($otra) {
            DB::statement("INSERT INTO tbl_series VALUES (21,2,3,1,'B001')");
        }
        $generador = $this->createMock(GenerarComprobanteLocal::class);
        if ($valida) {
            DB::statement('CREATE TABLE tbl_clientes (id INTEGER, nombre TEXT, tipo_documento INTEGER, activo INTEGER)');
            DB::statement("INSERT INTO tbl_clientes VALUES (1,'clientehabitual',0,1)");
            DB::statement('CREATE TABLE tbl_ventas (id INTEGER PRIMARY KEY, id_usuario, id_cliente, id_almacen, fecha_hora, solicita_comprobante, total, tipo_comprobante_solicitado, id_serie_solicitada)');
            DB::statement('CREATE TABLE tbl_venta_individual (id INTEGER, id_venta INTEGER)');
            $generador->expects($this->once())->method('generar')->with(1, 17, 3)->willReturn(9);
        } else {
            $generador->expects($this->never())->method('generar');
            $this->expectException(HttpException::class);
            $this->expectExceptionMessage('No se encontró una única serie');
        }
        $lineas = collect([(object) ['id' => 1, 'afectacion' => 1, 'importe' => '2.50']]);
        $resultado = (new GenerarBoletaDeCobro($generador))->ejecutar($lineas, 1, 1);
        $this->assertSame(9, $resultado['comprobante']);
    }
}
