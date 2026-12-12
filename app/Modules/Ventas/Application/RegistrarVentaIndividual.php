<?php

namespace App\Modules\Ventas\Application;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use PDO;
use PDOException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;

class RegistrarVentaIndividual
{
    public const TERMINAL = 'web-caja-principal';

    public function ejecutar(User $usuario, array $datos): array
    {
        $connection = DB::connection();
        $terminal = $connection->table('tbl_dispositivos as d')
            ->join('tbl_almacenes as a', 'a.id', '=', 'd.id_almacen')
            ->where('d.identificador', self::TERMINAL)
            ->where(['d.tipo' => 'PC', 'd.activo' => true, 'a.activo' => true])
            ->where(fn ($query) => $query->whereNull('d.id_usuario')->orWhere('d.id_usuario', $usuario->id))
            ->value('d.id');

        if (! $terminal) {
            throw new ConflictHttpException('La caja web no está habilitada para esta cuenta.');
        }

        $pdo = $connection->getPdo();
        if ($pdo->inTransaction()) {
            throw new \LogicException('El procedimiento de venta requiere una conexión sin transacción activa.');
        }

        for ($intento = 1; $intento <= 3; $intento++) {
            try {
                $statement = $pdo->prepare('CALL sp_registrar_linea_caja(?, ?, ?, ?, ?, ?)');
                try {
                    $statement->execute([
                        $usuario->id, $terminal, $datos['presentacion'], $datos['cantidad'],
                        strtolower($datos['solicitud_id']), isset($datos['solicita_comprobante']) ? (int) $datos['solicita_comprobante'] : null,
                    ]);
                    $venta = $statement->fetch(PDO::FETCH_ASSOC);
                } finally {
                    $statement->closeCursor();
                }
                if ($venta === false) {
                    throw new ServiceUnavailableHttpException(null, 'No se pudo confirmar el resultado. Reintenta la misma solicitud.');
                }

                return [
                    'id' => (int) $venta['id'],
                    'id_venta' => isset($venta['id_venta']) ? (int) $venta['id_venta'] : null,
                    'importe' => (string) $venta['importe'],
                    'stock_posterior' => (string) $venta['stock_posterior'],
                    'advertencia_stock' => (bool) $venta['advertencia_stock'],
                    'repetida' => (bool) $venta['repetida'],
                ];
            } catch (PDOException $error) {
                $driverCode = (int) ($error->errorInfo[1] ?? 0);
                if (in_array($driverCode, [1020, 1205, 1213], true) || $error->getCode() === '40001') {
                    if ($intento < 3) {
                        usleep(25000 * $intento);

                        continue;
                    }
                    throw new ServiceUnavailableHttpException(1, 'La caja está ocupada. Reintenta la misma solicitud.');
                }
                if ($error->getCode() === '45000') {
                    $mensaje = $error->errorInfo[2] ?? '';
                    if ($mensaje === 'Clave de solicitud ya usada con otros datos') {
                        throw new ConflictHttpException('Esa solicitud ya se usó con otros datos.');
                    }

                    throw ValidationException::withMessages(['venta' => match ($mensaje) {
                        'Presentacion no habilitada' => 'La presentación seleccionada no está habilitada.',
                        'Cantidad incompatible con la unidad base' => 'La cantidad no se puede representar en la unidad base.',
                        'Una entrega gratuita requiere un flujo explicito, no una venta pagada' => 'El importe de la venta debe ser mayor que cero.',
                        default => 'La cuenta o la caja no está habilitada para registrar esta venta.',
                    }]);
                }
                if ($error->getCode() === '22003') {
                    throw ValidationException::withMessages(['cantidad' => 'La cantidad, el importe o el saldo supera el rango admitido.']);
                }

                throw $error;
            }
        }

        throw new \LogicException('No se obtuvo resultado del registro de venta.');
    }
}
