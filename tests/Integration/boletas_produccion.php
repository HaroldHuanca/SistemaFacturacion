<?php

use App\Models\User;
use App\Modules\Facturacion\Application\ConfiguracionFiscal;
use App\Modules\Facturacion\Application\ResumenDiarioBeta;
use App\Modules\Facturacion\Infrastructure\ServicioSunatProduccion;
use App\Modules\Ventas\Application\RegistrarVentaDirecta;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

function verificar(bool $valido, string $paso): void
{
    if (! $valido) {
        throw new RuntimeException($paso);
    }
    echo "OK $paso\n";
}

verificar($app->environment('testing') && DB::selectOne('SELECT DATABASE() AS nombre')->nombre === 'tienda_prueba_catalogo'
    && str_starts_with((string) getenv('DB_SOCKET'), '/tmp/') && ! DB::table('tbl_configuracion_fiscal')->exists(), 'base aislada');
$raiz = sys_get_temp_dir().'/fiscal-'.Str::uuid();
config(['filesystems.disks.certificados_fiscales.root' => $raiz.'/cert',
    'filesystems.disks.comprobantes.root' => $raiz.'/docs',
    'comprobantes.produccion_base' => 'tienda_simulada', 'comprobantes.fecha_inicio_produccion' => '2020-01-01']);
Http::preventStrayRequests();
DB::connection()->setDatabaseName('tienda_simulada');
DB::beginTransaction();
try {
    $f = app(ConfiguracionFiscal::class);
    $ruc = '20123456786';
    $f->guardarEmisor(['ruc' => $ruc, 'razon_social' => 'Empresa ficticia', 'direccion' => 'Local ficticio',
        'ubigeo' => '080108', 'departamento' => 'Cusco', 'provincia' => 'Cusco', 'distrito' => 'Wanchaq',
        'regimen' => 'Ficticio', 'codigo_establecimiento' => '0000'], 1);
    $k = openssl_pkey_new(['private_key_bits' => 2048]);
    $cert = openssl_csr_sign(openssl_csr_new(['commonName' => 'Prueba '.$ruc], $k), null, $k, 1);
    openssl_pkcs12_export($cert, $p12, $k, 'fixture');
    $f->guardarCertificado($p12, 'fixture', 1);
    $f->guardarSol('USUARIO', 'clave&ficticia', 1);
    $f->preparar(20, 1);
    verificar(! $f->activa() && $f->estado()['activar_disponible'], 'preparar no activa');
    $controller = app(App\Modules\Facturacion\Http\ResumenProduccionController::class);
    $request = Illuminate\Http\Request::create('/','GET');
    verificar(! $controller->index($request)->getData()->habilitado, 'sin acceso previo a activación');
    $f->activar(1, 7, 21);
    $venta = app(RegistrarVentaDirecta::class);
    $solicitud = ['solicitud_id' => (string) Str::uuid(), 'tipo' => 3, 'cliente' => null,
        'serie' => DB::table('tbl_series')->where('serie', 'B001')->value('id'),
        'lineas' => [['presentacion' => 1, 'cantidad' => '1', 'precio' => '1.25']]];
    $user = User::findOrFail(1);
    $id = $venta->ejecutar($user, $solicitud)['comprobante'];
    verificar($venta->ejecutar($user, $solicitud)['repetida'], 'idempotencia de venta');
    $doc = DB::table('tbl_comprobantes')->find($id);
    $xml = Storage::disk('comprobantes')->get($doc->ruta_xml);
    verificar(str_contains($xml, 'SignatureValue') && str_contains($xml, 'B001-21'), 'boleta firmada');
    $servicio = app(ServicioSunatProduccion::class);
    $rc = app()->makeWith(ResumenDiarioBeta::class, ['sunat' => $servicio]);
    $fecha = now('America/Lima')->toDateString();
    $folio = 'RC-'.str_replace('-', '', $fecha).'-8';
    verificar($controller->index($request)->getData()->pendientes === 1, 'controlador de producción encuentra boleta');
    $lote = $rc->generar($fecha, 1);
    verificar($rc->pendientes($fecha) === 0 && str_contains($rc->descargar($lote, 'xml')['contenido'], $folio), 'RC reservado y correlativo');
    $cdr = $servicio->empaquetar("R-$ruc-$folio.xml", <<<XML
        <ApplicationResponse xmlns="urn:oasis:names:specification:ubl:schema:xsd:ApplicationResponse-2"
            xmlns:cac="urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2"
            xmlns:cbc="urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2">
            <cac:DocumentResponse><cac:Response><cbc:ReferenceID>{$folio}</cbc:ReferenceID>
            <cbc:ResponseCode>0</cbc:ResponseCode><cbc:Description>Ficticia</cbc:Description></cac:Response></cac:DocumentResponse>
        </ApplicationResponse>
        XML);
    $fechaCompacta = str_replace('-', '', $fecha);
    $rechazo = $servicio->empaquetar("R-$ruc-".substr($folio, 0, -1).'9.xml', <<<XML
        <ApplicationResponse xmlns="urn:oasis:names:specification:ubl:schema:xsd:ApplicationResponse-2"
            xmlns:cac="urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2"
            xmlns:cbc="urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2">
            <cac:DocumentResponse><cac:Response><cbc:ReferenceID>RC-{$fechaCompacta}-9</cbc:ReferenceID>
            <cbc:ResponseCode>2992</cbc:ResponseCode><cbc:Description>Ficticio</cbc:Description></cac:Response></cac:DocumentResponse>
        </ApplicationResponse>
        XML);
    $individual = app(App\Modules\Facturacion\Application\EnviarBoletaProduccion::class);
    $llamadas = 0;
    Http::fake(function ($request) use (&$llamadas, $cdr, $ruc, $rechazo) {
        verificar($request->url() === ServicioSunatProduccion::URL && str_contains($request->body(), $ruc.'USUARIO')
            && str_contains($request->body(), 'clave&amp;ficticia'), 'destino y SOAP simulado');
        if (str_contains($request->body(), 'sendBill')) {
            $numero = ++$llamadas + 16;
            $serie = "B001-$numero";
            verificar(str_contains($request->body(), "<fileName>$ruc-03-$serie.zip</fileName>"), 'un solo folio en sendBill');
            if ($numero === 27) {
                return Http::response('<Envelope><Body><Fault><faultcode>Client.0306</faultcode><faultstring>Error</faultstring></Fault></Body></Envelope>', 500);
            }
            $codigo = $numero === 26 ? '2001' : '0';
            $nota = $numero === 25 ? '<cbc:Note>4001 - Revisar</cbc:Note><cbc:Note>4002 - Otra observación</cbc:Note>' : '';
            $referencia = $numero === 28 ? 'B001-999' : $serie;
            $zip = app(ServicioSunatProduccion::class)->empaquetar("R-$ruc-03-$serie.xml", <<<XML
                <ApplicationResponse xmlns="urn:oasis:names:specification:ubl:schema:xsd:ApplicationResponse-2"
                  xmlns:cac="urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2"
                  xmlns:cbc="urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2">
                  {$nota}<cac:DocumentResponse><cac:Response><cbc:ReferenceID>{$referencia}</cbc:ReferenceID>
                  <cbc:ResponseCode>{$codigo}</cbc:ResponseCode><cbc:Description>Ficticia</cbc:Description></cac:Response></cac:DocumentResponse>
                </ApplicationResponse>
                XML);

            return Http::response('<Envelope><Body><applicationResponse>'.base64_encode($zip).'</applicationResponse></Body></Envelope>');
        }
        $payload = match (++$llamadas) {
            1 => '<ticket>123</ticket>', 2 => '<statusCode>98</statusCode>',
            3 => '<statusCode>0</statusCode><content>'.base64_encode($cdr).'</content>',
            4 => '<ticket>124</ticket>',
            5 => '<statusCode>99</statusCode><content>'.base64_encode($cdr).'</content>',
            6 => '<statusCode>99</statusCode><content>'.base64_encode($rechazo).'</content>',
            7 => '<sinTicket/>',
            default => throw new LogicException('Envío duplicado'),
        };

        return Http::response('<s:Envelope xmlns:s="http://schemas.xmlsoap.org/soap/envelope/"><s:Body>'.$payload.'</s:Body></s:Envelope>');
    });
    try {
        $individual->enviar($id, 'B001-21', 1);
        throw new RuntimeException('Una boleta reservada en RC no admite envío individual');
    } catch (Symfony\Component\HttpKernel\Exception\HttpException $e) {
        verificar($e->getStatusCode() === 409 && $llamadas === 0, 'RC impide enviar individualmente');
    }
    verificar($rc->enviar($lote)['ticket'] === '123' && $rc->enviar($lote)['ticket'] === '123' && $llamadas === 1, 'ticket sin reenvío');
    verificar($rc->consultar($lote)['estado'] === 'en_proceso', 'ticket en proceso');
    verificar($rc->consultar($lote)['estado'] === 'aceptado' && $rc->descargar($lote, 'cdr')['contenido'] === $cdr, 'CDR y aceptación');
    verificar(DB::table('tbl_comprobantes')->find($id)->estado === 4 && DB::table('tbl_pagos')->count() === 1
        && DB::table('tbl_movimientos_inventario')->where('tipo', 1)->count() === 1, 'un cobro y una salida');
    $solicitud['solicitud_id'] = (string) Str::uuid();
    $venta->ejecutar($user, $solicitud);
    $segundo = $rc->generar($fecha, 1);
    $rc->enviar($segundo);
    verificar($rc->consultar($segundo)['estado'] === 'en_proceso', 'CDR ajeno no acepta el resumen');
    $solicitud['solicitud_id'] = (string) Str::uuid();
    $venta->ejecutar($user, $solicitud);
    verificar($rc->consultar($segundo)['estado'] === 'rechazado' && $rc->pendientes($fecha) === 2, 'rechazo confirmado libera solo los documentos pendientes');
    $tercero = $rc->generar($fecha, 1);
    verificar($rc->enviar($tercero)['estado'] === 'incierto', 'respuesta sin ticket');
    try {
        $rc->enviar($tercero);
        throw new RuntimeException('Reenvío indebido');
    } catch (Symfony\Component\HttpKernel\Exception\HttpException $e) {
        verificar($e->getStatusCode() === 409 && $llamadas === 7, 'bloqueo de reenvío incierto');
    }
    foreach ([24 => 'aceptado', 25 => 'observado', 26 => 'rechazado', 27 => 'error_soap', 28 => 'incierto'] as $numero => $estado) {
        $solicitud['solicitud_id'] = (string) Str::uuid();
        $id = $venta->ejecutar($user, $solicitud)['comprobante'];
        $respuesta = $individual->enviar($id, "B001-$numero", 1);
        verificar($respuesta['resultado'] === $estado && $rc->pendientes($fecha) === 0, "individual $estado excluido de RC");
        if ($numero <= 26) {
            verificar(str_starts_with($individual->descargar($id)[0], 'PK'), 'descarga del CDR');
        }
        if ($numero === 25) {
            verificar(str_contains($respuesta['mensaje'], '4001') && str_contains($respuesta['mensaje'], '4002'), 'ambas observaciones');
        }
        try {
            $individual->enviar($id, "B001-$numero", 1);
            throw new RuntimeException('Se repitió el envío');
        } catch (Symfony\Component\HttpKernel\Exception\HttpException $e) {
            verificar($e->getStatusCode() === 409 && $llamadas === $numero - 16, 'sin duplicados');
        }
    }
    $request->setUserResolver(fn () => $user);
    $historial = app(App\Modules\Ventas\Http\HistorialVentasController::class)($request)->getData();
    verificar($historial->data[0]->individual->resultado === 'incierto', 'historial de producción');
} finally {
    DB::rollBack();
    Illuminate\Support\Facades\File::deleteDirectory($raiz);
}
