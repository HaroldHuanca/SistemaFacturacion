<?php

namespace App\Modules\Facturacion\Application;

use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ConfiguracionFiscal
{
    private const TABLA = 'tbl_configuracion_fiscal';

    public function estado(): array
    {
        $config = DB::table(self::TABLA)->find(1);
        $guardado = (bool) $config?->emisor;
        $emisor = $guardado ? json_decode($config->emisor, true, flags: JSON_THROW_ON_ERROR) : $this->emisorRegistrado();
        $ruc = $emisor['ruc'] ?? null;
        $empresa = $ruc ? DB::table('tbl_empresa')->where('ruc', $ruc)->value('id') : null;
        $series = [];
        foreach ([3 => 'B001', 1 => 'F001'] as $tipo => $codigo) {
            $serie = $empresa ? DB::table('tbl_series')->where([
                'id_empresa' => $empresa, 'tipo' => $tipo, 'serie' => $codigo,
            ])->first() : null;
            $ultimo = $serie ? $this->ultimoCorrelativo($serie) : 0;
            $series[$codigo] = $ultimo >= 99999999 ? null : $ultimo + 1;
        }

        $activo = $this->baseProduccion() && ! empty($config->activado_en);
        $listo = $this->baseProduccion() && $this->fechaHabilitada() && ! empty($config->preparado_en)
            && $config->ruc_sol === $ruc && $config->usuario_sol && $config->clave_sol
            && $config->ruc_certificado === $ruc && $config->certificado_expira_en > now('America/Lima')->toDateTimeString()
            && $config->ruta_certificado && Storage::disk('certificados_fiscales')->exists($config->ruta_certificado);

        return [
            'emisor' => $emisor,
            'emisor_guardado' => $guardado,
            'certificado' => $config?->certificado_expira_en ? [
                'ruc' => $config->ruc_certificado,
                'vence_en' => $config->certificado_expira_en,
                'disponible' => Storage::disk('certificados_fiscales')->exists($config->ruta_certificado),
            ] : null,
            'sol_configurado' => (bool) ($ruc && $config?->ruc_sol === $ruc && $config->usuario_sol && $config->clave_sol),
            'base_produccion' => $this->baseProduccion(),
            'inicio' => $this->inicio(),
            'fecha_habilitada' => $this->fechaHabilitada(),
            'ultimo_b001' => $config?->ultimo_b001,
            'preparado_en' => $config?->preparado_en,
            'siguientes' => $series,
            'produccion_activa' => $activo,
            'activar_disponible' => $listo && ! $activo,
            'motivo_activacion' => $activo ? 'B001 activa. Envía cada boleta y consulta su CDR en Historial de ventas, o usa Resúmenes diarios.'
                : 'Solo boletas B001 del SEE del contribuyente. La activación habilita documentos reales. Los resúmenes se envían por separado.',
        ];
    }

    private function emisorRegistrado(): ?array
    {
        $activos = DB::table('tbl_empresa')->where('activo', true)->limit(2)->get([
            'ruc', 'razon_social', 'direccion', 'ubigeo', 'departamento', 'provincia', 'distrito', 'regimen',
            'codigo_establecimiento',
        ]);
        if ($activos->count() !== 1) {
            return null;
        }
        $emisor = (array) $activos->first();
        if ($emisor['codigo_establecimiento'] === '0000') {
            // La migración asignó 0000 a los registros anteriores aunque el local no se hubiese verificado.
            $emisor['codigo_establecimiento'] = '';
        }

        return array_map(fn ($valor) => (string) $valor, $emisor);
    }

    public function guardarEmisor(array $emisor, int $actor): void
    {
        DB::transaction(function () use ($emisor, $actor) {
            $config = $this->bloquear();
            abort_if(! empty($config->activado_en), 409, 'El emisor está activo. Revisa el cambio con el administrador técnico.');
            $anterior = $config->emisor ? json_decode($config->emisor, true, flags: JSON_THROW_ON_ERROR) : [];
            if ($emisor == $anterior) {
                return;
            }
            DB::table(self::TABLA)->where('id', 1)->update([
                'emisor' => json_encode($emisor, JSON_THROW_ON_ERROR), 'preparado_en' => null,
                'ultimo_b001' => ($anterior['ruc'] ?? null) === $emisor['ruc'] ? $config->ultimo_b001 : null,
            ]);
            $this->auditar($actor, 'GUARDAR_EMISOR_FISCAL', ['campos' => array_keys(array_diff_assoc($emisor, $anterior))]);
        });
    }

    public function guardarCertificado(#[\SensitiveParameter] string $archivo, #[\SensitiveParameter] string $clave, int $actor): void
    {
        $this->exigirBase();
        $ruta = Str::uuid().'.p12';
        $disco = Storage::disk('certificados_fiscales');

        try {
            $anterior = DB::transaction(function () use ($archivo, $clave, $actor, $ruta, $disco) {
                $config = $this->bloquear();
                $emisor = $this->emisor($config);
                $certificado = CertificadoPkcs12::leer($archivo, $clave);
                $info = openssl_x509_parse($certificado['cert']);
                abort_unless($info && $info['validFrom_time_t'] <= time() && $info['validTo_time_t'] > time(),
                    422, 'El certificado debe estar vigente.');
                $identidad = json_encode($info['subject'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
                abort_unless(preg_match('/(?<![0-9])'.preg_quote($emisor['ruc'], '/').'(?![0-9])/', $identidad),
                    422, 'El RUC del emisor debe figurar en el titular del certificado.');
                abort_unless($disco->put($ruta, $certificado['archivo']), 503, 'No se pudo guardar el certificado en el servidor.');
                DB::table(self::TABLA)->where('id', 1)->update([
                    'ruta_certificado' => $ruta, 'ruc_certificado' => $emisor['ruc'],
                    'certificado_expira_en' => (new DateTimeImmutable('@'.$info['validTo_time_t']))->setTimezone(new DateTimeZone('America/Lima'))->format('Y-m-d H:i:s'),
                    'clave_certificado' => Crypt::encryptString($clave),
                ]);
                $this->auditar($actor, 'GUARDAR_CERTIFICADO_FISCAL');

                return $config->ruta_certificado;
            });
        } catch (\Throwable $error) {
            if ($disco->exists($ruta)) {
                $disco->delete($ruta);
            }
            throw $error;
        }
        if ($anterior && preg_match('/\A[a-f0-9-]{36}\.p12\z/', $anterior)) {
            $disco->delete($anterior);
        }
    }

    public function guardarSol(#[\SensitiveParameter] string $usuario, #[\SensitiveParameter] string $clave, int $actor): void
    {
        $this->exigirBase();
        DB::transaction(function () use ($usuario, $clave, $actor) {
            $emisor = $this->emisor($this->bloquear());
            abort_if(str_starts_with($usuario, $emisor['ruc']), 422, 'Ingresa solo el nombre de usuario secundario, sin el RUC.');
            DB::table(self::TABLA)->where('id', 1)->update([
                'ruc_sol' => $emisor['ruc'],
                'usuario_sol' => Crypt::encryptString($usuario), 'clave_sol' => Crypt::encryptString($clave),
            ]);
            $this->auditar($actor, 'GUARDAR_CREDENCIALES_SOL');
        });
    }

    public function preparar(int $ultimoBoleta, int $actor): void
    {
        $this->exigirBase();
        abort_unless($this->fechaHabilitada(), 409, 'La preparación de series estará disponible a partir del '.$this->inicio().'.');
        DB::transaction(function () use ($ultimoBoleta, $actor) {
            $config = $this->bloquear();
            $emisor = $this->emisor($config);
            abort_if(! empty($config->activado_en), 409, 'La numeración de producción ya está activa.');
            $empresa = DB::table('tbl_empresa')->where('ruc', $emisor['ruc'])->lockForUpdate()->first();
            abort_if(DB::table('tbl_empresa')->where('ruc', '<>', $emisor['ruc'])->where('activo', true)->exists(),
                409, 'La base tiene otro emisor activo. Revisa el emisor antes de preparar las series.');
            $ficha = $emisor + ['activo' => true];
            if ($empresa) {
                DB::table('tbl_empresa')->where('id', $empresa->id)->update($ficha);
                $id = $empresa->id;
            } else {
                $id = DB::table('tbl_empresa')->insertGetId($ficha);
            }
            $boleta = $this->prepararSerie($id, 3, 'B001', $ultimoBoleta);
            $factura = $this->prepararSerie($id, 1, 'F001', null);
            DB::table(self::TABLA)->where('id', 1)->update([
                'ultimo_b001' => $boleta - 1, 'preparado_en' => now('America/Lima'),
            ]);
            $this->auditar($actor, 'PREPARAR_SERIES_FISCALES', ['siguiente_b001' => $boleta, 'siguiente_f001' => $factura]);
        }, 3);
    }

    public function activa(): bool
    {
        return $this->baseProduccion() && ! empty(DB::table(self::TABLA)->find(1)?->activado_en);
    }

    public function comprobarEmisionPermitida(int $tipo = 7): void
    {
        if ($this->baseProduccion()) {
            abort_unless($tipo === 3 && $this->activa(), 409, 'Se requiere producción activa y una boleta B001.');
        }
    }

    public function activar(int $actor, int $ultimoRc, int $siguiente): void
    {
        $this->exigirBase();
        DB::transaction(function () use ($actor, $ultimoRc, $siguiente) {
            $config = $this->bloquear();
            $estado = $this->estado();
            abort_unless($estado['activar_disponible'] && $estado['siguientes']['B001'] === $siguiente,
                409, 'Verifica el certificado, el usuario SOL, el corte y el siguiente folio.');
            $ruc = $this->emisor($config)['ruc'];
            abort_unless(DB::table('tbl_empresa as e')->join('tbl_series as s', 's.id_empresa', '=', 'e.id')
                ->where(['e.ruc' => $ruc, 'e.activo' => true, 's.activo' => true, 's.tipo' => 3, 's.serie' => 'B001'])
                ->lockForUpdate()->first(), 409, 'Falta la serie B001 activa.');
            abort_if(str_starts_with(Crypt::decryptString($config->usuario_sol), $ruc), 409, 'Guarda el usuario SOL sin anteponer el RUC.');
            Crypt::decryptString($config->clave_sol);
            Crypt::decryptString($config->clave_certificado);
            DB::table(self::TABLA)->where('id', 1)->update(['activado_en' => now('America/Lima'), 'ultimo_rc_corte' => $ultimoRc]);
            $this->auditar($actor, 'ACTIVAR_BOLETAS', ['siguiente_b001' => $siguiente, 'ultimo_rc' => $ultimoRc]);
        });
    }

    public function credenciales(string $ruc): object
    {
        $this->exigirBase();
        $config = DB::table(self::TABLA)->find(1);
        abort_unless(! empty($config->activado_en) && $config->ruc_sol === $ruc && $config->ruc_certificado === $ruc
            && $this->emisor($config)['ruc'] === $ruc, 409, 'El emisor no coincide con la configuración activa.');

        return $config;
    }

    private function prepararSerie(int $empresa, int $tipo, string $codigo, ?int $ultimoAnterior): int
    {
        $clave = ['id_empresa' => $empresa, 'tipo' => $tipo, 'serie' => $codigo];
        $fila = DB::table('tbl_series')->where($clave)->lockForUpdate()->first();
        $ultimo = $fila ? $this->ultimoCorrelativo($fila) : 0;
        abort_if($ultimoAnterior !== null && $ultimoAnterior < $ultimo, 409,
            'El último B001 ingresado es menor al correlativo ya registrado.');
        $contador = $ultimoAnterior ?? $ultimo;
        abort_if($contador >= 99999999, 409, 'La serie '.$codigo.' agotó su numeración.');
        if ($fila) {
            DB::table('tbl_series')->where('id', $fila->id)->update(['contador' => $contador, 'activo' => true]);
        } else {
            DB::table('tbl_series')->insert($clave + ['contador' => $contador, 'activo' => true]);
        }

        return $contador + 1;
    }

    private function ultimoCorrelativo(object $serie): int
    {
        return max((int) $serie->contador, (int) DB::table('tbl_comprobantes')->where('id_serie', $serie->id)->max('correlativo'));
    }

    private function bloquear(): object
    {
        DB::table(self::TABLA)->insertOrIgnore(['id' => 1]);

        return DB::table(self::TABLA)->lockForUpdate()->find(1);
    }

    private function emisor(object $config): array
    {
        abort_unless($config->emisor, 409, 'Guarda primero los datos del emisor.');

        return json_decode($config->emisor, true, flags: JSON_THROW_ON_ERROR);
    }

    private function auditar(int $actor, string $accion, array $detalle = []): void
    {
        DB::table('tbl_auditoria')->insert([
            'id_usuario' => $actor, 'entidad' => self::TABLA, 'id_entidad' => '1',
            'accion' => $accion, 'detalle' => json_encode($detalle, JSON_THROW_ON_ERROR),
            'fecha_hora' => now('America/Lima'),
        ]);
    }

    public function baseProduccion(): bool
    {
        $base = DB::getDatabaseName();

        return $base && $base === config('comprobantes.produccion_base') && $base !== config('comprobantes.beta_base')
            && ! preg_match('/(?:^|_)(piloto|pruebas?|revision)(?:_|$)/i', $base);
    }

    private function exigirBase(): void
    {
        abort_unless($this->baseProduccion(), 409, 'Esta base no está autorizada como base de producción.');
    }

    private function inicio(): string
    {
        return (string) config('comprobantes.fecha_inicio_produccion');
    }

    private function fechaHabilitada(): bool
    {
        $fecha = $this->inicio();
        $inicio = preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $fecha) ? DateTimeImmutable::createFromFormat('!Y-m-d', $fecha) : false;

        return $inicio && $inicio->format('Y-m-d') === $fecha && now('America/Lima')->toDateString() >= $fecha;
    }
}
