<?php

namespace App\Http\Controllers;

use App\Domain\Configuracion\ConfiguracionService;
use App\Domain\Stock\StockService;
use App\Models\GastoCategoria;
use App\Models\Sucursal;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ConfiguracionController extends Controller
{
    public function __construct(
        private readonly ConfiguracionService $configuracion,
        private readonly StockService $stock,
    ) {}

    public function show(Request $request): Response
    {
        $usuarios = User::query()
            ->leftJoin('sucursales as s', 's.id', '=', 'usuarios.sucursal_id')
            ->select('usuarios.*', 's.nombre as sucursal_nombre')
            ->orderBy('usuarios.id')
            ->get();

        return Inertia::render('Configuracion/Index', [
            'tab' => $request->query('tab', 'general'),
            'config' => $this->configuracion->all(),
            'sucursalActual' => $this->configuracion->sucursalActual()?->nombre,
            'sucursalActualId' => $this->configuracion->sucursalActualId(),
            'usuarios' => $usuarios,
            'sucursales' => Sucursal::orderBy('nombre')->get(['id', 'nombre']),
            'categoriasGasto' => GastoCategoria::orderBy('id')->get(),
            'permisosCatalogo' => \App\Support\Permissions::modulos(),
        ]);
    }

    public function updateGeneral(Request $request): RedirectResponse
    {
        $datos = $request->validate([
            'nombre_negocio' => ['nullable', 'string', 'max:120'],
            'rfc_negocio' => ['nullable', 'string', 'max:40'],
            'telefono_negocio' => ['nullable', 'string', 'max:50'],
            'direccion_negocio' => ['nullable', 'string', 'max:255'],
            'moneda_simbolo' => ['required', 'string', 'max:10'],
            'moneda_posicion' => ['required', 'in:antes,despues'],
            'moneda_decimales' => ['required', 'integer', 'min:0', 'max:4'],
            'metodo_costeo' => ['required', 'in:ultimo_costo,costo_promedio'],
            'alerta_vencimiento_meses' => ['required', 'integer', 'in:1,3,6'],
            'pantalla_cliente_fit_mode' => ['nullable', 'in:cover,contain,fill'],
            'pantalla_cliente_panel_pos_h' => ['nullable', 'in:izquierda,derecha'],
            'pantalla_cliente_panel_pos_v' => ['nullable', 'in:arriba,abajo'],
            'pin_administrativo' => ['nullable', 'string', 'max:20'],
        ]);

        $valores = $datos;
        foreach ([
            'habilitar_vencimientos',
            'habilitar_proveedores',
            'permitir_venta_sin_stock',
            'visor_imagen_habilitado',
        ] as $flag) {
            $valores[$flag] = $request->boolean($flag) ? '1' : '0';
        }

        foreach (['media_h_file' => 'pantalla_cliente_media_h', 'media_v_file' => 'pantalla_cliente_media_v'] as $input => $clave) {
            if ($request->hasFile($input)) {
                $path = $request->file($input)->store('uploads/config', 'public');
                $valores[$clave] = '/storage/' . $path;
            }
        }

        $this->configuracion->setMany($valores);

        return back()->with('success', 'Configuración general guardada.');
    }

    public function updateImpresora(Request $request): RedirectResponse
    {
        $datos = $request->validate([
            'ticket_ancho' => ['required', 'in:58,80'],
            'ticket_encabezado' => ['nullable', 'string', 'max:120'],
            'ticket_pie' => ['nullable', 'string', 'max:255'],
            'ticket_logo' => ['nullable', 'string', 'max:255'],
            'logo_file' => ['nullable', 'image', 'max:2048'],
        ]);

        $valores = [
            'ticket_ancho' => $datos['ticket_ancho'],
            'ticket_encabezado' => $datos['ticket_encabezado'] ?? '',
            'ticket_pie' => $datos['ticket_pie'] ?? '',
            'mostrar_logo_ticket' => $request->boolean('mostrar_logo_ticket') ? '1' : '0',
            'imprimir_cierre_auto' => $request->boolean('imprimir_cierre_auto') ? '1' : '0',
        ];

        if ($request->hasFile('logo_file')) {
            $path = $request->file('logo_file')->store('uploads/config', 'public');
            $valores['ticket_logo'] = '/storage/' . $path;
        } elseif (! empty($datos['ticket_logo'] ?? null)) {
            $valores['ticket_logo'] = $datos['ticket_logo'];
        }

        $this->configuracion->setMany($valores);

        return back()->with('success', 'Configuración de tickets guardada.');
    }

    public function updatePuntos(Request $request): RedirectResponse
    {
        $datos = $request->validate([
            'puntos_por_monto' => ['required', 'numeric', 'min:1'],
            'puntos_otorgados' => ['required', 'integer', 'min:0'],
            'valor_punto' => ['required', 'numeric', 'min:0'],
            'tipo_descuento_punto' => ['required', 'in:monto,porcentaje'],
        ]);
        $datos['habilitar_puntos'] = $request->boolean('habilitar_puntos') ? '1' : '0';
        $this->configuracion->setMany($datos);

        return back()->with('success', 'Programa de puntos guardado.');
    }

    public function updateFacturacion(Request $request): RedirectResponse
    {
        $datos = $request->validate([
            'iva_porcentaje' => ['required', 'numeric', 'min:0', 'max:100'],
        ]);
        $this->configuracion->set('iva_porcentaje', $datos['iva_porcentaje']);

        return back()->with('success', 'Configuración de facturación guardada.');
    }

    public function updateBascula(Request $request): RedirectResponse
    {
        $datos = $request->validate([
            'bascula_modelo' => ['nullable', 'string', 'max:80'],
            'pesaje_emision' => ['sometimes', 'boolean'],
            'bascula_ip' => ['nullable', 'ipv4'],
            'bascula_puerto' => ['required', 'in:usb,COM1,COM2,COM3,COM4'],
            'bascula_etiquetas_prefijo' => ['nullable', 'string', 'max:10'],
            'bascula_etiquetas_tipo' => ['nullable', 'in:precio,peso'],
        ]);
        $datos['bascula_habilitada'] = $request->boolean('bascula_habilitada') ? '1' : '0';
        if ($request->has('pesaje_emision')) {
            $datos['pesaje_emision'] = $request->boolean('pesaje_emision') ? '1' : '0';
        }
        $this->configuracion->setMany($datos);

        return back()->with('success', 'Configuración de báscula guardada.');
    }

    public function updateDatos(Request $request): RedirectResponse
    {
        $this->configuracion->setMany([
            'mostrar_todo_el_catalogo' => $request->boolean('mostrar_todo_el_catalogo') ? '1' : '0',
            'sincronizar_productos_nuevas_sucursales' => $request->boolean('sincronizar_productos_nuevas_sucursales') ? '1' : '0',
        ]);

        return back()->with('success', 'Preferencias de sincronización guardadas.');
    }

    public function sincronizarCatalogo(): RedirectResponse
    {
        $sucursales = Sucursal::where('activa', true)->pluck('id');
        $productoIds = DB::table('productos')->where('activo', true)->pluck('id');

        foreach ($sucursales as $sid) {
            $filas = $productoIds->map(fn ($pid) => [
                'producto_id' => $pid, 'sucursal_id' => $sid, 'stock' => 0,
            ])->all();
            if ($filas) {
                DB::table('producto_sucursal')->insertOrIgnore($filas);
            }
        }

        return back()->with('success', 'Catálogo sincronizado a todas las sucursales.');
    }

    public function reiniciarInventario(Request $request): RedirectResponse
    {
        $datos = $request->validate([
            'motivo_reset' => ['nullable', 'string', 'max:255'],
        ]);

        $sucursalId = $this->configuracion->sucursalActualId();
        $motivo = $datos['motivo_reset'] ?? 'Reinicio de inventario a 0';
        $rows = DB::table('producto_sucursal')
            ->where('sucursal_id', $sucursalId)
            ->where('stock', '<>', 0)
            ->get(['producto_id', 'stock']);

        foreach ($rows as $r) {
            $this->stock->mover((int) $r->producto_id, $sucursalId, -(float) $r->stock, 'ajuste', $motivo, 'RESET', $request->user()->id, null, true);
        }

        return back()->with('success', 'Inventario de la sucursal reiniciado a 0.');
    }

    public function limpiarConservando(Request $request): RedirectResponse
    {
        $this->validarPin($request, $this->configuracion->sucursalActualId());

        DB::transaction(function () {
            foreach ([
                'pesajes', 'devoluciones', 'venta_items', 'ventas', 'cotizacion_items', 'cotizaciones',
                'compra_items', 'compras', 'orden_items', 'ordenes_compra', 'gastos', 'caja_turnos',
                'creditos_abonos', 'qr_pagos', 'movimientos_kardex', 'ajuste_items', 'ajustes',
                'traslado_items', 'traslados', 'bajas', 'promociones', 'stock_lotes',
            ] as $tabla) {
                DB::table($tabla)->delete();
            }
            DB::table('clientes')->update(['saldo_actual' => 0, 'puntos' => 0]);
            DB::table('producto_sucursal')->update(['stock' => 0, 'fecha_vencimiento' => null]);
            DB::table('pantalla_sesiones')->delete();
        });

        return redirect()->route('configuracion.index', ['tab' => 'datos'])
            ->with('success', 'Sistema limpio conservando el catálogo (stock en 0).');
    }

    public function borrarTodo(Request $request): RedirectResponse
    {
        $this->validarPin($request, $this->configuracion->sucursalActualId());

        if ((string) $request->input('confirm_text') !== 'BORRAR') {
            throw ValidationException::withMessages(['confirm_text' => 'Escribe BORRAR para confirmar el borrado total.']);
        }

        DB::transaction(function () {
            foreach ([
                'pesajes', 'devoluciones', 'venta_items', 'ventas', 'cotizacion_items', 'cotizaciones',
                'compra_items', 'compras', 'orden_items', 'ordenes_compra', 'gastos', 'caja_turnos',
                'creditos_abonos', 'qr_pagos', 'movimientos_kardex', 'ajuste_items', 'ajustes',
                'traslado_items', 'traslados', 'bajas', 'promociones', 'stock_lotes',
                'producto_precios_extra', 'producto_componentes', 'producto_sucursal', 'productos',
                'clientes', 'proveedores', 'pantalla_sesiones',
            ] as $tabla) {
                DB::table($tabla)->delete();
            }
        });

        return redirect()->route('configuracion.index', ['tab' => 'datos'])
            ->with('success', 'Todos los datos del negocio fueron borrados. Se conservan sucursales, usuarios y configuración.');
    }

    private function validarPin(Request $request, int $sucursalId): void
    {
        $esperado = (string) $this->configuracion->get('pin_administrativo', '', $sucursalId);
        $pin = (string) $request->input('pin_confirmacion', '');
        if ($esperado === '' || ! hash_equals($esperado, $pin)) {
            throw ValidationException::withMessages(['pin_confirmacion' => 'PIN administrativo incorrecto.']);
        }
    }
}
