<?php

use App\Http\Controllers\AjustesInventarioController;
use App\Http\Controllers\CajeroController;
use App\Http\Controllers\GastoCategoriaController;
use App\Http\Controllers\PagosQrConfigController;
use App\Http\Controllers\Api\BusquedaController;
use App\Http\Controllers\Api\DetallesController;
use App\Http\Controllers\BajaController;
use App\Http\Controllers\CompraController;
use App\Http\Controllers\CotizacionController;
use App\Http\Controllers\FacturaController;
use App\Http\Controllers\TrasladoController;
use App\Http\Controllers\Api\CajaController;
use App\Http\Controllers\Api\PantallaController;
use App\Http\Controllers\Api\QrController;
use App\Http\Controllers\Api\BalanzaController;
use App\Http\Controllers\Api\PesajeController;
use App\Http\Middleware\EnsureActiveBranch;
use App\Http\Controllers\Api\VentasController as ApiVentasController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\CierreCajaController;
use App\Http\Controllers\ClienteController;
use App\Http\Controllers\ConfiguracionController;
use App\Http\Controllers\CreditoController;
use App\Http\Controllers\DepartamentoController;
use App\Http\Controllers\GastoController;
use App\Http\Controllers\InventarioController;
use App\Http\Controllers\PantallaClienteController;
use App\Http\Controllers\ProductoController;
use App\Http\Controllers\PromocionController;
use App\Http\Controllers\ProveedorController;
use App\Http\Controllers\ReporteController;
use App\Http\Controllers\SucursalActualController;
use App\Http\Controllers\SucursalController;
use App\Http\Controllers\VentasPageController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    return redirect()->route('login');
});

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store']);
});

Route::post('/logout', [LoginController::class, 'destroy'])
    ->middleware('auth')
    ->name('logout');

Route::middleware('auth')->group(function () {
    Route::get('/dashboard', function () {
        $configuracion = app(\App\Domain\Configuracion\ConfiguracionService::class);
        $sucursalId = $configuracion->sucursalActualId();

        $hoy = \Illuminate\Support\Facades\DB::table('ventas')
            ->where('sucursal_id', $sucursalId)
            ->where('estado', 'completada')
            ->whereDate('created_at', today())
            ->selectRaw('COUNT(*) as n, COALESCE(SUM(total),0) as t')
            ->first();

        $stockBajo = \Illuminate\Support\Facades\DB::table('producto_sucursal as ps')
            ->join('productos as p', 'p.id', '=', 'ps.producto_id')
            ->where('ps.sucursal_id', $sucursalId)
            ->where('p.activo', true)
            ->where('p.usa_inventario', true)
            ->whereColumn('ps.stock', '<=', 'ps.minimo')
            ->where('ps.minimo', '>', 0)
            ->orderBy('ps.stock')
            ->limit(5)
            ->get(['p.descripcion', 'ps.stock', 'ps.minimo']);

        $meses = max(1, (int) ($configuracion->get('alerta_vencimiento_meses', '1', $sucursalId) ?: 1));
        $porVencer = \Illuminate\Support\Facades\DB::table('stock_lotes as l')
            ->join('productos as p', 'p.id', '=', 'l.producto_id')
            ->select('p.descripcion', \Illuminate\Support\Facades\DB::raw('MIN(l.fecha_vencimiento) as fecha_vencimiento'), \Illuminate\Support\Facades\DB::raw('SUM(l.cantidad) as cantidad'))
            ->where('l.sucursal_id', $sucursalId)
            ->where('l.cantidad', '>', 0)
            ->whereDate('l.fecha_vencimiento', '<=', now()->addMonths($meses)->toDateString())
            ->groupBy('p.id', 'p.descripcion')
            ->orderBy('fecha_vencimiento')
            ->limit(5)
            ->get();

        return Inertia::render('Dashboard', [
            'kpis' => [
                'ventas_hoy_total' => (float) ($hoy->t ?? 0),
                'ventas_hoy_n' => (int) ($hoy->n ?? 0),
                'productos' => (int) \Illuminate\Support\Facades\DB::table('productos')->where('activo', true)->count(),
                'clientes' => (int) \Illuminate\Support\Facades\DB::table('clientes')->where('activo', true)->count(),
            ],
            'stockBajoLista' => $stockBajo,
            'porVencerLista' => $porVencer,
        ]);
    })->name('dashboard');

    Route::post('/sucursal-actual', SucursalActualController::class)->name('sucursal.actual');

    Route::middleware('permiso:configuracion')->group(function () {
        Route::get('/configuracion', [ConfiguracionController::class, 'show'])->name('configuracion.index');
        Route::put('/configuracion/general', [ConfiguracionController::class, 'updateGeneral'])->name('configuracion.general');
        Route::put('/configuracion/impresora', [ConfiguracionController::class, 'updateImpresora'])->name('configuracion.impresora');
        Route::put('/configuracion/puntos', [ConfiguracionController::class, 'updatePuntos'])->name('configuracion.puntos');
        Route::put('/configuracion/facturacion', [ConfiguracionController::class, 'updateFacturacion'])->name('configuracion.facturacion');
        Route::put('/configuracion/bascula', [ConfiguracionController::class, 'updateBascula'])->name('configuracion.bascula');
        Route::put('/configuracion/datos', [ConfiguracionController::class, 'updateDatos'])->name('configuracion.datos');
        Route::post('/configuracion/sincronizar', [ConfiguracionController::class, 'sincronizarCatalogo'])->name('configuracion.sincronizar');
        Route::post('/configuracion/reiniciar-inventario', [ConfiguracionController::class, 'reiniciarInventario'])->name('configuracion.reiniciar');
        Route::post('/configuracion/limpiar', [ConfiguracionController::class, 'limpiarConservando'])->name('configuracion.limpiar');
        Route::post('/configuracion/borrar-todo', [ConfiguracionController::class, 'borrarTodo'])->name('configuracion.borrarTodo');
        Route::put('/configuracion/pagos-qr', [PagosQrConfigController::class, 'update'])->name('configuracion.pagosQr');
        Route::post('/configuracion/pagos-qr/estatico', [PagosQrConfigController::class, 'generarEstatico'])->name('configuracion.qrEstatico');
        Route::post('/configuracion/cajeros', [CajeroController::class, 'store'])->name('configuracion.cajeros.store');
        Route::put('/configuracion/cajeros/{usuario}', [CajeroController::class, 'update'])->name('configuracion.cajeros.update');
        Route::delete('/configuracion/cajeros/{usuario}', [CajeroController::class, 'destroy'])->name('configuracion.cajeros.destroy');
        Route::post('/configuracion/categorias-gasto', [GastoCategoriaController::class, 'store'])->name('configuracion.catGasto.store');
        Route::put('/configuracion/categorias-gasto/{categoria}', [GastoCategoriaController::class, 'update'])->name('configuracion.catGasto.update');
        Route::delete('/configuracion/categorias-gasto/{categoria}', [GastoCategoriaController::class, 'destroy'])->name('configuracion.catGasto.destroy');

        Route::get('/sucursales', [SucursalController::class, 'index'])->name('sucursales.index');
        Route::post('/sucursales', [SucursalController::class, 'store'])->name('sucursales.store');
        Route::put('/sucursales/{sucursal}', [SucursalController::class, 'update'])->name('sucursales.update');
        Route::post('/sucursales/{sucursal}/toggle', [SucursalController::class, 'toggle'])->name('sucursales.toggle');
    });

    // Buscadores JSON para el frontend (POS, ajustes, compras…)
    Route::middleware('permiso:ventas|pos|productos|inventario|ajustes_inventario|compras|cotizaciones|traslados|bajas|impresion_codigo')
        ->group(function () {
            Route::get('/api/buscar-productos', [BusquedaController::class, 'productos'])->name('api.productos');
            Route::get('/api/productos/{producto}', [BusquedaController::class, 'show'])->name('api.productos.show');
        });
    Route::get('/api/buscar-clientes', [BusquedaController::class, 'clientes'])->name('api.clientes');

    Route::middleware('permiso:productos')->group(function () {
        Route::get('/productos', [ProductoController::class, 'index'])->name('productos.index');
        Route::post('/productos', [ProductoController::class, 'store'])->name('productos.store');
        Route::put('/productos/{producto}', [ProductoController::class, 'update'])->name('productos.update');
        Route::delete('/productos/{producto}', [ProductoController::class, 'destroy'])->name('productos.destroy');
        Route::post('/productos/{producto}/activar', [ProductoController::class, 'activar'])->name('productos.activar');
        Route::post('/productos/actualizacion-masiva', [ProductoController::class, 'actualizacionMasiva'])->name('productos.masiva');
        Route::post('/productos/eliminar-varios', [ProductoController::class, 'eliminarVarios'])->name('productos.eliminarVarios');
        Route::post('/productos/importar', [ProductoController::class, 'importar'])->name('productos.importar');
        Route::get('/productos/exportar', [ProductoController::class, 'exportar'])->name('productos.exportar');
        Route::get('/productos/plantilla', [ProductoController::class, 'plantilla'])->name('productos.plantilla');
        Route::get('/productos/{producto}/kardex', [ProductoController::class, 'kardex'])->name('productos.kardex');

        Route::post('/departamentos', [DepartamentoController::class, 'store'])->name('departamentos.store');
        Route::put('/departamentos/{departamento}', [DepartamentoController::class, 'update'])->name('departamentos.update');
        Route::delete('/departamentos/{departamento}', [DepartamentoController::class, 'destroy'])->name('departamentos.destroy');

        Route::post('/promociones', [PromocionController::class, 'store'])->name('promociones.store');
        Route::delete('/promociones/{promocion}', [PromocionController::class, 'destroy'])->name('promociones.destroy');
    });

    Route::middleware('permiso:inventario')->group(function () {
        Route::get('/inventario', [InventarioController::class, 'index'])->name('inventario.index');
        Route::get('/inventario/historial', [InventarioController::class, 'historial'])->name('inventario.historial');
        Route::post('/inventario/movimientos', [InventarioController::class, 'movimiento'])->name('inventario.movimiento');
        Route::post('/inventario/ajuste-masivo', [InventarioController::class, 'ajusteMasivo'])->name('inventario.ajusteMasivo');
        Route::get('/inventario/exportar', [InventarioController::class, 'exportar'])->name('inventario.exportar');
    });

    Route::middleware('permiso:ajustes_inventario')->group(function () {
        Route::get('/ajustes-inventario', [AjustesInventarioController::class, 'index'])->name('ajustes.index');
        Route::post('/ajustes-inventario/conteo', [AjustesInventarioController::class, 'conteo'])->name('ajustes.conteo');
        Route::post('/ajustes-inventario/excel', [AjustesInventarioController::class, 'excel'])->name('ajustes.excel');
    });

    // --- Núcleo comercial (Fase 3) ---
    Route::middleware('permiso:clientes')->group(function () {
        Route::get('/clientes', [ClienteController::class, 'index'])->name('clientes.index');
        Route::post('/clientes', [ClienteController::class, 'store'])->name('clientes.store');
        Route::put('/clientes/{cliente}', [ClienteController::class, 'update'])->name('clientes.update');
        Route::delete('/clientes/{cliente}', [ClienteController::class, 'destroy'])->name('clientes.destroy');
    });

    Route::middleware('permiso:creditos')->group(function () {
        Route::get('/creditos', [CreditoController::class, 'index'])->name('creditos.index');
        Route::post('/creditos/abonos', [CreditoController::class, 'abonar'])->name('creditos.abonar');
    });

    Route::middleware('permiso:gastos')->group(function () {
        Route::get('/gastos', [GastoController::class, 'index'])->name('gastos.index');
        Route::post('/gastos', [GastoController::class, 'store'])->name('gastos.store');
        Route::delete('/gastos/{gasto}', [GastoController::class, 'destroy'])->name('gastos.destroy');
    });

    Route::get('/api/balanza/peso', BalanzaController::class)
        ->middleware(['permiso:ventas|pos|pesaje', EnsureActiveBranch::class])->name('api.balanza.peso');

    Route::get('/pesaje', [PesajeController::class, 'pantalla'])
        ->middleware(['permiso:pesaje', EnsureActiveBranch::class])->name('pesaje.index');

    Route::prefix('api/pesajes')->middleware(['permiso:pesaje', EnsureActiveBranch::class])
        ->name('api.pesajes.')->controller(PesajeController::class)->group(function () {
            Route::get('/productos', 'productos')->name('productos');
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->name('store');
            Route::get('/{codigo}', 'show')->whereNumber('codigo')->name('show');
            Route::post('/{codigo}/imprimir', 'imprimir')->whereNumber('codigo')->name('imprimir');
            Route::post('/{codigo}/reimprimir', 'reimprimir')->whereNumber('codigo')
                ->middleware('permiso:pesaje_reimprimir')->name('reimprimir');
            Route::post('/{codigo}/anular', 'anular')->whereNumber('codigo')
                ->middleware('permiso:pesaje_anular')->name('anular');
        });

    Route::middleware('permiso:ventas')->group(function () {
        Route::get('/ventas', [VentasPageController::class, 'index'])->name('ventas.index');
    });

    Route::middleware('permiso:pos')->group(function () {
        Route::get('/pos', [VentasPageController::class, 'pos'])->name('pos.index');
    });

    Route::middleware('permiso:cierre_caja')->group(function () {
        Route::get('/cierre-caja', [CierreCajaController::class, 'index'])->name('cierre.index');
        Route::post('/cierre-caja/abrir', [CierreCajaController::class, 'abrir'])->name('cierre.abrir');
        Route::post('/cierre-caja/cerrar', [CierreCajaController::class, 'cerrar'])->name('cierre.cerrar');
    });

    // API del POS (sesión autenticada)
    Route::post('/api/clientes', [BusquedaController::class, 'storeCliente'])->name('api.clientes.store');
    Route::get('/api/clientes/{cliente}', [BusquedaController::class, 'showCliente'])->whereNumber('cliente')->name('api.clientes.show');
    Route::middleware('permiso:ventas|pos')->group(function () {
        Route::get('/api/ventas/pesajes/{codigo}', [PesajeController::class, 'paraCaja'])
            ->middleware(EnsureActiveBranch::class)->where('codigo', '98(?:[0-9]{2}){2,7}')
            ->name('api.ventas.pesaje');
        Route::post('/api/ventas/validar-pesajes', [ApiVentasController::class, 'validarPesajes'])
            ->middleware(EnsureActiveBranch::class)->name('api.ventas.validar-pesajes');
        Route::post('/api/ventas', [ApiVentasController::class, 'store'])->middleware(EnsureActiveBranch::class)->name('api.ventas.store');
        Route::get('/api/ventas-hoy', [ApiVentasController::class, 'hoy'])->name('api.ventas.hoy');
        Route::post('/api/qr/generar', [QrController::class, 'generar'])->name('api.qr.generar');
        Route::get('/api/qr/{qrId}', [QrController::class, 'verificar'])->name('api.qr.verificar');
        Route::post('/api/qr/simular', [QrController::class, 'simular'])->name('api.qr.simular');
        Route::post('/api/qr/reclamar', [QrController::class, 'reclamar'])->name('api.qr.reclamar');
        Route::post('/api/qr/sincronizar', [QrController::class, 'sincronizar'])->name('api.qr.sincronizar');
    });
    Route::middleware('permiso:ventas|pos|reportes|facturas')->group(function () {
        Route::get('/api/ventas/{venta}', [ApiVentasController::class, 'show'])->name('api.ventas.show');
    });
    Route::middleware('permiso:ventas|pos|reportes')->group(function () {
        Route::post('/api/ventas/{venta}/devoluciones', [ApiVentasController::class, 'devolver'])->name('api.ventas.devolver');
        Route::post('/api/ventas/{venta}/cancelar', [ApiVentasController::class, 'cancelar'])->name('api.ventas.cancelar');
    });
    Route::middleware('permiso:ventas|pos|cierre_caja')->group(function () {
        Route::post('/api/caja/resumen', [CajaController::class, 'resumen'])->name('api.caja.resumen');
        Route::post('/api/caja/abrir', [CajaController::class, 'abrir'])->name('api.caja.abrir');
        Route::post('/api/caja/cerrar', [CajaController::class, 'cerrar'])->name('api.caja.cerrar');
    });
    Route::post('/api/pantalla-cliente/{sessionId}', [PantallaController::class, 'store'])->name('api.pantalla.store');
    Route::get('/api/cotizaciones-pendientes', [DetallesController::class, 'cotizacionesPendientes'])->name('api.cotizaciones.pendientes');
    Route::get('/api/cotizaciones/{id}', [DetallesController::class, 'cotizacion'])->whereNumber('id')->name('api.cotizaciones.show');
    Route::get('/api/compras/{id}', [DetallesController::class, 'compra'])->whereNumber('id')->name('api.compras.show');
    Route::get('/api/ordenes/{id}', [DetallesController::class, 'orden'])->whereNumber('id')->name('api.ordenes.show');
    Route::get('/api/traslados/{id}', [DetallesController::class, 'traslado'])->whereNumber('id')->name('api.traslados.show');

    // --- Proveedores: accesibles desde Productos o Compras ---
    Route::middleware('permiso:productos|compras')->group(function () {
        Route::post('/proveedores', [ProveedorController::class, 'store'])->name('proveedores.store');
        Route::put('/proveedores/{proveedor}', [ProveedorController::class, 'update'])->name('proveedores.update');
        Route::delete('/proveedores/{proveedor}', [ProveedorController::class, 'destroy'])->name('proveedores.destroy');
    });

    Route::middleware('permiso:cotizaciones')->group(function () {
        Route::get('/cotizaciones', [CotizacionController::class, 'index'])->name('cotizaciones.index');
        Route::post('/cotizaciones', [CotizacionController::class, 'store'])->name('cotizaciones.store');
        Route::delete('/cotizaciones/{cotizacion}', [CotizacionController::class, 'destroy'])->name('cotizaciones.destroy');
        Route::post('/cotizaciones/{cotizacion}/vender', [CotizacionController::class, 'vender'])->name('cotizaciones.vender');
    });

    Route::middleware('permiso:facturas')->group(function () {
        Route::get('/facturas', [FacturaController::class, 'index'])->name('facturas.index');
    });

    Route::middleware('permiso:compras')->group(function () {
        Route::get('/compras', [CompraController::class, 'index'])->name('compras.index');
        Route::post('/compras/generar-orden', [CompraController::class, 'generarOrden'])->name('compras.generarOrden');
        Route::post('/compras/orden-manual', [CompraController::class, 'crearOrdenManual'])->name('compras.ordenManual');
        Route::post('/compras/{id}/recibir', [CompraController::class, 'recibirOrden'])->whereNumber('id')->name('compras.recibir');
        Route::post('/compras/{id}/cancelar-orden', [CompraController::class, 'cancelarOrden'])->whereNumber('id')->name('compras.cancelarOrden');
        Route::post('/compras/directa', [CompraController::class, 'compraDirecta'])->name('compras.directa');
        Route::get('/compras/{id}/exportar', [CompraController::class, 'exportarOrden'])->whereNumber('id')->name('compras.exportar');
    });

    Route::middleware('permiso:traslados')->group(function () {
        Route::get('/traslados', [TrasladoController::class, 'index'])->name('traslados.index');
        Route::post('/traslados', [TrasladoController::class, 'store'])->name('traslados.store');
        Route::post('/traslados/{id}/recibir', [TrasladoController::class, 'recibir'])->whereNumber('id')->name('traslados.recibir');
        Route::post('/traslados/{id}/cancelar', [TrasladoController::class, 'cancelar'])->whereNumber('id')->name('traslados.cancelar');
    });

    Route::middleware('permiso:bajas')->group(function () {
        Route::get('/bajas', [BajaController::class, 'index'])->name('bajas.index');
        Route::post('/bajas', [BajaController::class, 'store'])->name('bajas.store');
    });

    Route::middleware('permiso:reportes')->group(function () {
        Route::get('/reportes', [ReporteController::class, 'index'])->name('reportes.index');
        Route::get('/reportes/exportar-ventas', [ReporteController::class, 'exportarVentas'])->name('reportes.exportarVentas');
        Route::get('/reportes/exportar-vendidos', [ReporteController::class, 'exportarVendidos'])->name('reportes.exportarVendidos');
    });

    Route::middleware('permiso:configuracion')->group(function () {
        Route::get('/cola-offline', function () {
            return \Inertia\Inertia::render('ColaOffline/Index');
        })->name('cola-offline.index');
    });

    Route::middleware('permiso:impresion_codigo')->group(function () {
        Route::get('/etiquetas', function () {
            return \Inertia\Inertia::render('Etiquetas/Index');
        })->name('etiquetas.index');
    });
});

// Catálogo de componentes UI (solo entorno local, requiere sesión)
if (app()->isLocal()) {
    Route::middleware('auth')->get('/dev/componentes', function () {
        return Inertia::render('Dev/Componentes');
    })->name('dev.componentes');
}

// Pantalla pública del cliente (sin layout, por session_id)
Route::get('/pantalla-cliente/{sessionId}', [PantallaClienteController::class, 'show'])->name('pantalla.show');
Route::get('/api/pantalla-cliente/{sessionId}', [PantallaController::class, 'show'])->name('api.pantalla.show');
