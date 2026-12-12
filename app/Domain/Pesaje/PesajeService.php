<?php

namespace App\Domain\Pesaje;

use App\Domain\Configuracion\ConfiguracionService;
use App\Models\Configuracion;
use App\Models\Departamento;
use App\Models\Pesaje;
use App\Models\Producto;
use App\Models\Promocion;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PesajeService
{
    public function __construct(
        private readonly ConfiguracionService $config,
        private readonly BalanzaService $balanza,
    ) {}

    public function emisionActiva(bool $bloquear = false): bool
    {
        $consulta = Configuracion::where('sucursal_id', $this->config->sucursalActualId())
            ->where('clave', 'pesaje_emision');

        return ($bloquear ? $consulta->sharedLock() : $consulta)->value('valor') === '1';
    }

    private function granel(): Builder
    {
        return Producto::query()->where('activo', true)->where('tipo_venta', 'granel')
            ->whereIn('id', DB::table('producto_sucursal')->select('producto_id')
                ->where('sucursal_id', $this->config->sucursalActualId()));
    }

    public function departamentos(): Collection
    {
        return Departamento::whereIn('id', $this->granel()->select('departamento_id'))
            ->orderBy('nombre')->get(['id', 'nombre']);
    }

    public function productos(string $texto, ?int $departamento, int $pagina = 1): Collection
    {
        $productos = $this->granel()
            ->when($texto !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('descripcion', 'like', "%{$texto}%")->orWhere('codigo_barras', $texto)))
            ->when($departamento, fn ($q) => $q->where('departamento_id', $departamento))
            ->orderBy('descripcion')->orderBy('id')->forPage($pagina, 100)
            ->get(['id', 'descripcion', 'departamento_id', 'imagen', 'precio_venta']);
        $promos = Promocion::vigentes()->whereIn('producto_id', $productos->modelKeys())
            ->get()->groupBy('producto_id');

        return $productos->map(fn (Producto $p) => [
            'id' => $p->id,
            'descripcion' => $p->descripcion,
            'departamento_id' => $p->departamento_id,
            'imagen' => $p->imagen,
            'precio_kg' => $this->precio($p, $promos->get($p->id)?->first()),
        ]);
    }

    private function precio(Producto $producto, ?Promocion $promo): float
    {
        return $promo?->precioConPromocion($producto->precio_venta) ?? $producto->precio_venta;
    }

    public function autorizados(User $usuario): Builder
    {
        $consulta = Pesaje::where('sucursal_id', $this->config->sucursalActualId());
        if (! $usuario->tienePermiso('pesaje_reimprimir') && ! $usuario->tienePermiso('pesaje_anular')) {
            $consulta->where('operador_id', $usuario->id);
        }

        return $consulta;
    }

    // Caja recibe solo los datos impresos, sin acceso al historial ni al operador.
    public function paraCaja(string $codigo): array
    {
        $pesaje = Pesaje::where('codigo', $codigo)->first();
        if (! $pesaje) {
            // Antes de reservar el prefijo ya podían existir códigos comerciales exactos.
            if (Producto::where('codigo_barras', $codigo)->where('activo', true)->exists()) {
                return ['tipo' => 'producto', 'codigo' => $codigo];
            }
            abort(404, "No existe la etiqueta $codigo.");
        }
        abort_if($pesaje->sucursal_id !== $this->config->sucursalActualId(), 403, "La etiqueta $codigo pertenece a otra sucursal.");
        abort_if($pesaje->estado === 'anulado', 409, "La etiqueta $codigo está anulada.");
        abort_if($pesaje->estado !== 'pendiente' || $pesaje->venta_item_id !== null, 409, "La etiqueta $codigo ya fue cobrada.");

        return ['tipo' => 'pesaje'] + $pesaje->only([
            'codigo', 'producto_id', 'descripcion', 'gramos', 'precio_kg', 'importe', 'estado',
        ]);
    }

    public function emitir(User $usuario, array $datos): Pesaje
    {
        $sucursal = $this->config->sucursalActualId();
        $buscar = fn () => Pesaje::where('client_uuid', $datos['client_uuid'])->first();
        if ($previo = $buscar()) {
            return $this->reintento($previo, $usuario, $sucursal, $datos);
        }

        // Leer antes de tomar bloqueos. Un reintento ya registrado no necesita la balanza.
        abort_unless($this->emisionActiva(), 409, 'Emisión pausada para esta sucursal.');
        $peso = $this->balanza->leer();
        if (! $peso['estable'] || $peso['lecturas'] < 1 || $peso['gramos'] <= 0) {
            throw ValidationException::withMessages(['gramos' => 'Espera un peso positivo y estable con la balanza conectada.']);
        }

        try {
            return DB::transaction(function () use ($usuario, $sucursal, $datos, $peso, $buscar) {
                $producto = $this->granel()->lockForUpdate()->find($datos['producto_id']);
                if ($previo = $buscar()) {
                    return $this->reintento($previo, $usuario, $sucursal, $datos);
                }
                // Si se pausó durante la lectura, no crear una bolsa nueva.
                abort_unless($this->emisionActiva(true), 409, 'Emisión pausada para esta sucursal.');
                if (! $producto) {
                    throw ValidationException::withMessages(['producto_id' => 'Producto a granel no disponible en esta sucursal.']);
                }

                $promo = Promocion::vigentes()->where('producto_id', $producto->id)->lockForUpdate()->first();
                $precio = $this->precio($producto, $promo);
                $gramos = $peso['gramos'];
                if ($gramos !== (int) $datos['gramos'] || $precio !== (float) $datos['precio_kg']) {
                    abort(response()->json([
                        'message' => 'El peso o el precio cambió. Confirma los valores actuales.',
                        'gramos' => $gramos, 'precio_kg' => $precio,
                    ], 409));
                }

                // Misma cantidad y redondeo por línea que en VentasService.
                $importe = round(($gramos / 1000) * $precio, 2);
                if ($importe <= 0 || $importe >= 1_000_000_000_000) {
                    throw ValidationException::withMessages(['importe' => 'El importe está fuera del rango de venta.']);
                }

                $pesaje = Pesaje::create([
                    'client_uuid' => $datos['client_uuid'], 'sucursal_id' => $sucursal,
                    'operador_id' => $usuario->id, 'operador' => $usuario->nombre,
                    'producto_id' => $producto->id, 'descripcion' => $producto->descripcion,
                    'fecha' => now(), 'gramos' => $gramos, 'precio_kg' => $precio,
                    'importe' => $importe, 'estado' => 'pendiente', 'venta_item_id' => null,
                ]);
                $pesaje->update(['codigo' => $this->codigo($pesaje->id)]);
                $this->registrar($pesaje, $usuario, 'emision', 'Pesaje confirmado');

                return $pesaje;
            }, 3);
        } catch (UniqueConstraintViolationException $e) {
            // El índice único decide también entre solicitudes simultáneas con productos distintos.
            $previo = $buscar() ?? throw $e;

            return $this->reintento($previo, $usuario, $sucursal, $datos);
        }
    }

    private function reintento(Pesaje $previo, User $usuario, int $sucursal, array $datos): Pesaje
    {
        abort_unless($previo->operador_id === $usuario->id && $previo->sucursal_id === $sucursal
            && $previo->producto_id === (int) $datos['producto_id'] && $previo->gramos === (int) $datos['gramos']
            && (float) $previo->precio_kg === (float) $datos['precio_kg'],
            409, 'El identificador de solicitud ya está en uso.');

        return $previo;
    }

    private function codigo(int $id): string
    {
        // Reservar 980001 y 980002 para pruebas. CODE128C agrupa las cifras por pares.
        $numero = (string) ($id + 2);
        $longitud = max(4, strlen($numero) + strlen($numero) % 2);
        do {
            $codigo = '98'.str_pad($numero, $longitud, '0', STR_PAD_LEFT);
            abort_if(strlen($codigo) > 16, 409, 'No se pudo asignar un código libre.');
            $longitud += 2;
        } while (Producto::where('codigo_barras', $codigo)->exists());

        return $codigo;
    }

    public function accion(User $usuario, string $codigo, string $tipo, string $motivo): Pesaje
    {
        return DB::transaction(function () use ($usuario, $codigo, $tipo, $motivo) {
            $pesaje = $this->autorizados($usuario)->where('codigo', $codigo)->lockForUpdate()->firstOrFail();
            abort_unless($pesaje->estado === 'pendiente', 409, 'La etiqueta ya fue cobrada o anulada.');

            if ($tipo === 'intento_impresion') {
                abort_unless($pesaje->operador_id === $usuario->id, 403);
                abort_if($pesaje->eventos()->whereIn('tipo', ['intento_impresion', 'reimpresion'])->exists(),
                    409, 'Ya existe un intento de impresión. Solicita una reimpresión.');
            } elseif ($tipo === 'anulacion') {
                $pesaje->update(['estado' => 'anulado']);
            }

            $this->registrar($pesaje, $usuario, $tipo, $motivo);

            return $pesaje;
        }, 3);
    }

    private function registrar(Pesaje $pesaje, User $usuario, string $tipo, string $motivo): void
    {
        $pesaje->eventos()->create([
            'usuario_id' => $usuario->id, 'fecha' => now(), 'tipo' => $tipo, 'motivo' => $motivo,
        ]);
    }
}
