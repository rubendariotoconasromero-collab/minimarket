<?php

namespace App\Http\Controllers\Api;

use App\Domain\Configuracion\ConfiguracionService;
use App\Domain\Pesaje\PesajeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PesajeController
{
    public function __construct(private readonly PesajeService $pesajes) {}

    public function pantalla(ConfiguracionService $config): Response
    {
        return Inertia::render('Pesaje/Index', [
            'departamentos' => $this->pesajes->departamentos(),
            'habilitada' => (string) $config->get('bascula_habilitada', '0') === '1',
            'emision' => $this->pesajes->emisionActiva(),
        ]);
    }

    public function productos(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'departamento_id' => ['nullable', 'integer', 'min:1'],
            'page' => ['nullable', 'integer', 'min:1', 'max:100000'],
        ]);

        return response()->json($this->pesajes->productos(
            $datos['q'] ?? '', $datos['departamento_id'] ?? null, $datos['page'] ?? 1
        ));
    }

    public function index(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'estado' => ['nullable', 'in:pendiente,anulado,cobrado'],
            'fecha' => ['nullable', 'date_format:Y-m-d'],
            'operador_id' => ['nullable', 'integer', 'min:1'],
        ]);
        $consulta = $this->pesajes->autorizados($request->user());
        $operadores = (clone $consulta)->selectRaw('operador_id, MAX(operador) as nombre')
            ->groupBy('operador_id')->orderBy('nombre')->get();
        $consulta->when($datos['fecha'] ?? null, fn ($q, $fecha) => $q->whereDate('fecha', $fecha))
            ->when($datos['operador_id'] ?? null, fn ($q, $id) => $q->where('operador_id', $id))
            ->when($datos['estado'] ?? null, fn ($q, $estado) => $q->where('estado', $estado));
        $resumen = (clone $consulta)->selectRaw('estado, COUNT(*) as cantidad, SUM(gramos) as gramos, SUM(importe) as importe')
            ->groupBy('estado')->get()->keyBy('estado');
        $pagina = $consulta->conTicket()->orderByDesc('id')->simplePaginate(30)->withQueryString();

        return response()->json($pagina->toArray() + compact('resumen', 'operadores'));
    }

    public function show(Request $request, string $codigo): JsonResponse
    {
        return response()->json($this->pesajes->autorizados($request->user())
            ->conTicket()->with('eventos')->where('codigo', $codigo)->firstOrFail());
    }

    public function paraCaja(string $codigo): JsonResponse
    {
        return response()->json($this->pesajes->paraCaja($codigo));
    }

    public function store(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'client_uuid' => ['required', 'uuid'],
            'sucursal_id' => ['required', 'integer', 'min:1'],
            'producto_id' => ['required', 'integer', 'min:1'],
            'gramos' => ['required', 'integer', 'min:1', 'max:4294967295'],
            'precio_kg' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:999999999999.99'],
        ]);
        $pesaje = $this->pesajes->emitir($request->user(), $datos);

        return response()->json($pesaje, $pesaje->wasRecentlyCreated ? 201 : 200);
    }

    public function imprimir(Request $request, string $codigo): JsonResponse
    {
        return response()->json($this->pesajes->accion(
            $request->user(), $codigo, 'intento_impresion', 'Primera impresión solicitada'
        ));
    }

    public function reimprimir(Request $request, string $codigo): JsonResponse
    {
        return response()->json($this->pesajes->accion($request->user(), $codigo, 'reimpresion', $this->motivo($request)));
    }

    public function anular(Request $request, string $codigo): JsonResponse
    {
        return response()->json($this->pesajes->accion($request->user(), $codigo, 'anulacion', $this->motivo($request)));
    }

    private function motivo(Request $request): string
    {
        return $request->validate(['motivo' => ['required', 'string', 'max:255']])['motivo'];
    }
}
