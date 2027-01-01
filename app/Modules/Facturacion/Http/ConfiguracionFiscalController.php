<?php

namespace App\Modules\Facturacion\Http;

use App\Modules\Facturacion\Application\ConfiguracionFiscal;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class ConfiguracionFiscalController
{
    public function __construct(private ConfiguracionFiscal $configuracion) {}

    public function index(): JsonResponse
    {
        abort_unless(Schema::hasTable('tbl_configuracion_fiscal') && Schema::hasTable('tbl_empresa'), 503,
            'Aplica las migraciones fiscales en esta base para abrir la configuración.');

        return response()->json($this->configuracion->estado());
    }

    public function emisor(Request $request): JsonResponse
    {
        $actor = $this->confirmar($request);
        $emisor = $request->validate([
            'ruc' => ['required', 'string', 'regex:/\A[0-9]{11}\z/'],
            'razon_social' => ['required', 'string', 'max:255'],
            'direccion' => ['required', 'string', 'max:255'],
            'ubigeo' => ['required', 'string', 'regex:/\A[0-9]{6}\z/'],
            'departamento' => ['required', 'string', 'max:100'],
            'provincia' => ['required', 'string', 'max:100'],
            'distrito' => ['required', 'string', 'max:100'],
            'regimen' => ['required', 'string', 'max:100'],
            'codigo_establecimiento' => ['required', 'string', 'regex:/\A[0-9]{4}\z/'],
        ]);
        $this->configuracion->guardarEmisor($emisor, $actor);

        return $this->index();
    }

    public function certificado(Request $request): JsonResponse
    {
        $actor = $this->confirmar($request);
        $datos = $request->validate([
            'certificado' => ['required', 'file', 'max:1024', 'extensions:p12,pfx'],
            'password_certificado' => ['required', 'string', 'max:255'],
        ]);
        $archivo = $datos['certificado']->get();
        abort_unless(is_string($archivo) && $archivo !== '', 422, 'El certificado está vacío o no se pudo leer.');
        $this->configuracion->guardarCertificado($archivo, $datos['password_certificado'], $actor);

        return $this->index();
    }

    public function sol(Request $request): JsonResponse
    {
        $actor = $this->confirmar($request);
        $datos = $request->validate([
            'usuario_sol' => ['required', 'string', 'regex:/\A[A-Za-z0-9]{1,50}\z/'],
            'password_sol' => ['required', 'string', 'max:255'],
        ]);
        $this->configuracion->guardarSol($datos['usuario_sol'], $datos['password_sol'], $actor);

        return $this->index();
    }

    public function preparar(Request $request): JsonResponse
    {
        $actor = $this->confirmar($request);
        $datos = $request->validate([
            'ultimo_b001' => ['required', 'integer', 'between:0,99999998'],
            'corte_confirmado' => ['accepted'],
        ]);
        $this->configuracion->preparar((int) $datos['ultimo_b001'], $actor);

        return $this->index();
    }

    public function activar(Request $request): JsonResponse
    {
        $actor = $this->confirmar($request);
        abort_unless($this->configuracion->estado()['activar_disponible'], 409, 'Revisa los requisitos de activación.');
        $datos = $request->validate([
            'see_directo' => ['accepted'], 'ultimo_rc' => ['required', 'integer', 'between:0,99998'],
            'siguiente' => ['required', 'integer', 'between:1,99999999'],
        ]);
        $this->configuracion->activar($actor, (int) $datos['ultimo_rc'], (int) $datos['siguiente']);

        return $this->index();
    }

    private function confirmar(Request $request): int
    {
        $local = in_array($request->server('REMOTE_ADDR'), ['127.0.0.1', '::1'], true)
            && in_array(Str::lower($request->getHost()), ['localhost', '127.0.0.1', '[::1]', '::1'], true);
        abort_unless($request->isSecure() || $local, 403, 'Abre la configuración desde la PC del servidor o entra por HTTPS.');
        abort_unless(Schema::hasTable('tbl_configuracion_fiscal'), 503, 'Aplica la migración de configuración fiscal.');
        $request->validate(['password' => ['required', 'string', 'max:255', 'current_password:web']],
            ['password.current_password' => 'La contraseña de tu cuenta no es correcta.']);

        return (int) $request->user()->id;
    }
}
