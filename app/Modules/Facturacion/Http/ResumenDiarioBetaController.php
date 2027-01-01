<?php

namespace App\Modules\Facturacion\Http;

use App\Modules\Facturacion\Application\ResumenDiarioBeta;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class ResumenDiarioBetaController
{
    public function __construct(private ResumenDiarioBeta $resumenes) {}

    public function index(Request $request): JsonResponse
    {
        $fecha = $this->fecha($request);
        if (! $this->disponible()) {
            return response()->json(['habilitado' => false]);
        }

        return response()->json($this->resumenes->listar($fecha)->toArray() + [
            'habilitado' => true, 'pendientes' => $this->resumenes->pendientes($fecha),
        ]);
    }

    public function generar(Request $request): JsonResponse
    {
        $this->habilitado();
        $request->validate([($this->resumenes->produccion() ? 'confirmar_produccion' : 'operacion_ficticia') => ['accepted']]);

        return response()->json(['id' => $this->resumenes->generar($this->fecha($request), $request->user()->id)], 201);
    }

    public function enviar(Request $request, int $resumen): JsonResponse
    {
        $this->habilitado();
        $request->validate([($this->resumenes->produccion() ? 'confirmar_produccion' : 'operacion_ficticia') => ['accepted']]);

        return response()->json($this->resumenes->enviar($resumen));
    }

    public function consultar(int $resumen): JsonResponse
    {
        $this->habilitado();

        return response()->json($this->resumenes->consultar($resumen));
    }

    public function archivo(int $resumen, string $formato): Response
    {
        $this->habilitado();
        $archivo = $this->resumenes->descargar($resumen, $formato);

        return response($archivo['contenido'], 200, [
            'Content-Type' => $formato === 'xml' ? 'application/xml' : 'application/zip',
            'Content-Disposition' => 'attachment; filename="'.$archivo['nombre'].'"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function fecha(Request $request): string
    {
        $hoy = now('America/Lima')->toDateString();
        $datos = $request->validate(['fecha' => ['sometimes', 'required', 'date_format:Y-m-d', 'before_or_equal:'.$hoy]]);

        return $datos['fecha'] ?? $hoy;
    }

    protected function disponible(): bool
    {
        return ResumenDiarioBeta::habilitado();
    }

    private function habilitado(): void
    {
        abort_unless($this->disponible(), 409, 'El resumen diario está deshabilitado para esta base.');
    }
}
