<?php

use App\Modules\Acceso\Http\EnsureActiveUser;
use App\Modules\Acceso\Http\SellerController;
use App\Modules\Acceso\Http\SessionController;
use App\Modules\Compras\Http\CompraController;
use App\Modules\Facturacion\Http\BajaFiscalBetaController;
use App\Modules\Facturacion\Http\BoletaProduccionController;
use App\Modules\Facturacion\Http\ColaSunatBetaController;
use App\Modules\Facturacion\Http\ComprobanteLocalController;
use App\Modules\Facturacion\Http\ConfiguracionFiscalController;
use App\Modules\Facturacion\Http\EnvioSunatBetaController;
use App\Modules\Facturacion\Http\ImpresoraController;
use App\Modules\Facturacion\Http\ResumenDiarioBetaController;
use App\Modules\Facturacion\Http\ResumenProduccionController;
use App\Modules\Inventario\Http\InventarioController;
use App\Modules\Lectores\Http\DispositivosLinuxController;
use App\Modules\Lectores\Http\LectorController;
use App\Modules\Productos\Http\ProductoController;
use App\Modules\Terceros\Http\TercerosController;
use App\Modules\Ventas\Http\CierreCajaController;
use App\Modules\Ventas\Http\DevolucionController;
use App\Modules\Ventas\Http\HistorialVentasController;
use App\Modules\Ventas\Http\NotasCreditoController;
use App\Modules\Ventas\Http\SeriesDisponiblesController;
use App\Modules\Ventas\Http\VentaDirectaController;
use App\Modules\Ventas\Http\VentaIndividualController;
use App\Modules\Ventas\Http\VozCajaController;
use Illuminate\Support\Facades\Route;

Route::view('/acceso', 'access')->name('login')->middleware('cache.headers:no_store');

Route::prefix('api/v1')->middleware('cache.headers:no_store')->group(function () {
    Route::get('/sesion/csrf', [SessionController::class, 'token']);
    Route::post('/sesion', [SessionController::class, 'store'])->middleware('throttle:30,1');

    Route::middleware(['auth:web', EnsureActiveUser::class, 'auth.session'])->group(function () {
        Route::get('/productos', [ProductoController::class, 'index']);
        Route::get('/productos/presentaciones/sugerencias', [ProductoController::class, 'sugerirPresentaciones']);
        Route::get('/productos/catalogos', [ProductoController::class, 'catalogos']);
        Route::get('/productos/{id}', [ProductoController::class, 'show'])->whereNumber('id');
        Route::middleware('can:gestionar-productos')->group(function () {
            Route::post('/productos', [ProductoController::class, 'store']);
            Route::put('/productos/{id}', [ProductoController::class, 'update'])->whereNumber('id');
        });

        Route::get('/voz-caja', [VozCajaController::class, 'index']);
        Route::get('/voz-caja/{voz}/muestra', [VozCajaController::class, 'muestra']);
        Route::put('/voz-caja', [VozCajaController::class, 'guardar'])->middleware('can:configurar-voz-caja');

        Route::get('/lectores', [LectorController::class, 'index']);
        Route::get('/lectores/detectados', [DispositivosLinuxController::class, 'detectar'])->middleware('can:gestionar-lectores');
        Route::post('/lectores/detectados/autorizar', [DispositivosLinuxController::class, 'autorizar'])->middleware('can:gestionar-lectores');
        Route::post('/lectores/detectados/pruebas', [DispositivosLinuxController::class, 'probar'])->middleware('can:gestionar-lectores');
        Route::get('/lectores/detectados/pruebas/{token}', [DispositivosLinuxController::class, 'resultado'])->whereUuid('token')->middleware('can:gestionar-lectores');
        Route::delete('/lectores/detectados/pruebas/{token}', [DispositivosLinuxController::class, 'cancelarPrueba'])->whereUuid('token')->middleware('can:gestionar-lectores');
        Route::post('/lectores/detectados', [DispositivosLinuxController::class, 'registrar'])->middleware('can:gestionar-lectores');
        Route::get('/lectores/pendientes', [LectorController::class, 'pendientes']);
        Route::post('/lectores', [LectorController::class, 'guardar'])->middleware('can:gestionar-lectores');
        Route::put('/lectores/{lector}', [LectorController::class, 'guardar'])->whereNumber('lector')->middleware('can:gestionar-lectores');
        Route::post('/lectores/{lector}/reserva', [LectorController::class, 'reservar'])->whereNumber('lector');
        Route::post('/lectores/{lector}/liberar', [LectorController::class, 'liberar'])->whereNumber('lector');
        Route::post('/lectores/{lector}/lecturas', [LectorController::class, 'lecturas'])->whereNumber('lector');

        Route::get('/inventario', [InventarioController::class, 'index']);
        Route::get('/inventario/{producto}', [InventarioController::class, 'show'])->whereNumber('producto');
        Route::post('/inventario/{producto}/ajustes', [InventarioController::class, 'store'])
            ->whereNumber('producto')->middleware('can:ajustar-inventario');

        Route::get('/ventas', HistorialVentasController::class);
        Route::post('/ventas', [VentaDirectaController::class, 'store']);
        Route::post('/ventas/{venta}/cobro', [VentaDirectaController::class, 'cobrar'])->whereNumber('venta');
        Route::post('/ventas/cierre', CierreCajaController::class)->middleware('can:ajustar-inventario');
        Route::get('/ventas/notas', NotasCreditoController::class)->middleware('can:anular-venta-individual');
        Route::get('/ventas/series', SeriesDisponiblesController::class);
        Route::prefix('configuracion/fiscal')->middleware('can:gestionar-configuracion-fiscal')->group(function () {
            Route::get('/', [ConfiguracionFiscalController::class, 'index']);
            Route::middleware('throttle:8,1')->group(function () {
                Route::put('/emisor', [ConfiguracionFiscalController::class, 'emisor']);
                Route::post('/certificado', [ConfiguracionFiscalController::class, 'certificado']);
                Route::put('/sol', [ConfiguracionFiscalController::class, 'sol']);
                Route::post('/preparar', [ConfiguracionFiscalController::class, 'preparar']);
                Route::post('/activar', [ConfiguracionFiscalController::class, 'activar']);
            });
        });
        Route::get('/impresoras/trabajo', [ImpresoraController::class, 'trabajo'])
            ->middleware('signed:relative')->name('impresion.trabajo');
        Route::get('/impresoras', [ImpresoraController::class, 'index'])->middleware('can:gestionar-impresoras');
        Route::put('/impresoras', [ImpresoraController::class, 'guardar'])->middleware('can:gestionar-impresoras');
        Route::prefix('comprobantes/{comprobante}/sunat-produccion')->middleware('can:gestionar-configuracion-fiscal')->group(function () {
            Route::post('/', [BoletaProduccionController::class, 'enviar'])->whereNumber('comprobante')->middleware('throttle:10,1');
            Route::get('/cdr', [BoletaProduccionController::class, 'cdr'])->whereNumber('comprobante');
        });
        Route::prefix('comprobantes/sunat-produccion/resumenes')->middleware('can:gestionar-configuracion-fiscal')->group(function () {
            Route::get('/', [ResumenProduccionController::class, 'index']);
            Route::post('/', [ResumenProduccionController::class, 'generar'])->middleware('throttle:6,1');
            Route::post('/{resumen}/envio', [ResumenProduccionController::class, 'enviar'])->whereNumber('resumen')->middleware('throttle:6,1');
            Route::post('/{resumen}/consulta', [ResumenProduccionController::class, 'consultar'])->whereNumber('resumen')->middleware('throttle:15,1');
            Route::get('/{resumen}/{formato}', [ResumenProduccionController::class, 'archivo'])
                ->whereNumber('resumen')->whereIn('formato', ['xml', 'zip', 'cdr']);
        });
        Route::prefix('comprobantes/sunat-beta/resumenes')->middleware('can:anular-venta-individual')->group(function () {
            Route::get('/', [ResumenDiarioBetaController::class, 'index']);
            Route::post('/', [ResumenDiarioBetaController::class, 'generar'])->middleware('throttle:6,1');
            Route::post('/{resumen}/envio', [ResumenDiarioBetaController::class, 'enviar'])->whereNumber('resumen')->middleware('throttle:6,1');
            Route::post('/{resumen}/consulta', [ResumenDiarioBetaController::class, 'consultar'])->whereNumber('resumen')->middleware('throttle:15,1');
            Route::get('/{resumen}/{formato}', [ResumenDiarioBetaController::class, 'archivo'])
                ->whereNumber('resumen')->whereIn('formato', ['xml', 'zip', 'cdr']);
        });
        Route::get('/comprobantes/sunat-beta/cola', [ColaSunatBetaController::class, 'estado']);
        Route::post('/comprobantes/sunat-beta/cola', [ColaSunatBetaController::class, 'reenviar'])->middleware('throttle:6,1');
        Route::get('/comprobantes/{comprobante}/sunat-beta/cdr', [EnvioSunatBetaController::class, 'cdr'])
            ->whereNumber('comprobante');
        Route::post('/comprobantes/{comprobante}/sunat-beta', EnvioSunatBetaController::class)
            ->whereNumber('comprobante')->middleware('throttle:6,1');
        Route::post('/comprobantes/{comprobante}/ticket', [ComprobanteLocalController::class, 'ticket'])
            ->whereNumber('comprobante')->middleware('throttle:30,1');
        Route::post('/comprobantes/{comprobante}/baja-beta', BajaFiscalBetaController::class)
            ->whereNumber('comprobante')->middleware(['can:anular-venta-individual', 'throttle:6,1']);
        Route::get('/comprobantes/{comprobante}/devoluciones', [DevolucionController::class, 'show'])
            ->whereNumber('comprobante')->middleware('can:anular-venta-individual');
        Route::post('/comprobantes/{comprobante}/devoluciones', [DevolucionController::class, 'store'])
            ->whereNumber('comprobante')->middleware('can:anular-venta-individual');
        Route::get('/comprobantes/{comprobante}/{formato}', ComprobanteLocalController::class)
            ->whereNumber('comprobante')->whereIn('formato', ['pdf', 'xml', 'pdf-a4', 'pdf-58']);
        Route::get('/ventas-individuales', [VentaIndividualController::class, 'index']);
        Route::post('/ventas-individuales', [VentaIndividualController::class, 'store']);
        Route::post('/ventas-individuales/{venta}/cantidad', [VentaIndividualController::class, 'cantidad'])->whereNumber('venta');
        Route::post('/ventas-individuales/cobros', [VentaIndividualController::class, 'cobrarSeleccion']);
        Route::post('/ventas-individuales/{venta}/cobro', [VentaIndividualController::class, 'cobrar'])->whereNumber('venta');
        Route::post('/ventas-individuales/{venta}/anulacion', [VentaIndividualController::class, 'anular'])
            ->whereNumber('venta')->middleware('can:anular-venta-individual');

        Route::prefix('compras')->middleware('can:gestionar-compras')->group(function () {
            Route::get('/', [CompraController::class, 'index']);
            Route::get('/catalogos', [CompraController::class, 'catalogos']);
            Route::post('/proveedores', [TercerosController::class, 'store'])->defaults('catalogo', 'proveedores');
            Route::post('/', [CompraController::class, 'store']);
            Route::get('/{compra}', [CompraController::class, 'show'])->whereNumber('compra');
            Route::put('/{compra}', [CompraController::class, 'update'])->whereNumber('compra');
            Route::post('/{compra}/recepcion', [CompraController::class, 'recibir'])->whereNumber('compra');
        });

        Route::get('/tipos-documento', [TercerosController::class, 'documentos']);
        Route::get('/clientes', [TercerosController::class, 'index'])->defaults('catalogo', 'clientes');
        Route::post('/clientes', [TercerosController::class, 'store'])->defaults('catalogo', 'clientes');
        Route::middleware('can:administrar-terceros')->group(function () {
            Route::put('/clientes/{tercero}', [TercerosController::class, 'update'])->whereNumber('tercero')->defaults('catalogo', 'clientes');
            Route::get('/proveedores', [TercerosController::class, 'index'])->defaults('catalogo', 'proveedores');
            Route::post('/proveedores', [TercerosController::class, 'store'])->defaults('catalogo', 'proveedores');
            Route::put('/proveedores/{tercero}', [TercerosController::class, 'update'])->whereNumber('tercero')->defaults('catalogo', 'proveedores');
        });

        Route::get('/sesion', [SessionController::class, 'show']);
        Route::delete('/sesion', [SessionController::class, 'destroy']);

        Route::middleware('can:gestionar-vendedores')->group(function () {
            Route::get('/vendedores', [SellerController::class, 'index']);
            Route::post('/vendedores', [SellerController::class, 'store']);
            Route::patch('/vendedores/{id}', [SellerController::class, 'update'])->whereNumber('id');
            Route::put('/vendedores/{id}/contrasena', [SellerController::class, 'resetPassword'])->whereNumber('id');
        });
    });
});

Route::view('/productos', 'productos')->middleware(['auth:web', EnsureActiveUser::class, 'auth.session', 'cache.headers:no_store']);

Route::view('/inventario', 'inventario')->middleware(['auth:web', EnsureActiveUser::class, 'auth.session', 'cache.headers:no_store']);

Route::view('/ventas-individuales', 'ventas-individuales')->middleware(['auth:web', EnsureActiveUser::class, 'auth.session', 'cache.headers:no_store']);

Route::view('/compras', 'compras')->middleware(['auth:web', EnsureActiveUser::class, 'auth.session', 'can:gestionar-compras', 'cache.headers:no_store']);

Route::view('/clientes', 'terceros', ['catalogo' => 'clientes'])->middleware(['auth:web', EnsureActiveUser::class, 'auth.session', 'cache.headers:no_store']);
Route::view('/proveedores', 'terceros', ['catalogo' => 'proveedores'])->middleware(['auth:web', EnsureActiveUser::class, 'auth.session', 'can:administrar-terceros', 'cache.headers:no_store']);

Route::view('/ventas', 'ventas')->middleware(['auth:web', EnsureActiveUser::class, 'auth.session', 'cache.headers:no_store']);

Route::view('/ventas/notas', 'notas-credito')->middleware(['auth:web', EnsureActiveUser::class, 'auth.session', 'can:anular-venta-individual', 'cache.headers:no_store']);
Route::view('/ventas/resumenes', 'resumenes-diarios')->middleware(['auth:web', EnsureActiveUser::class, 'auth.session', 'can:anular-venta-individual', 'cache.headers:no_store']);
Route::view('/ventas/historial', 'historial-ventas')->middleware(['auth:web', EnsureActiveUser::class, 'auth.session', 'cache.headers:no_store']);
Route::view('/compras/historial', 'compras')->middleware(['auth:web', EnsureActiveUser::class, 'auth.session', 'can:gestionar-compras', 'cache.headers:no_store']);

Route::view('/lectores', 'lectores')->middleware(['auth:web', EnsureActiveUser::class, 'auth.session', 'can:gestionar-lectores', 'cache.headers:no_store']);

Route::view('/impresoras', 'impresoras')->middleware(['auth:web', EnsureActiveUser::class, 'auth.session', 'can:gestionar-impresoras', 'cache.headers:no_store']);

Route::view('/configuracion/fiscal', 'configuracion-fiscal')
    ->middleware(['auth:web', EnsureActiveUser::class, 'auth.session', 'can:gestionar-configuracion-fiscal', 'cache.headers:no_store']);
