<?php

namespace App\Domain\Configuracion;

use App\Models\Configuracion;
use App\Models\Sucursal;
use Illuminate\Support\Facades\Auth;

class ConfiguracionService
{
    /** @var array<string, mixed> */
    private array $cache = [];

    public function sucursalActualId(): int
    {
        $desdeSesion = session('sucursal_id');
        if ($desdeSesion) {
            return (int) $desdeSesion;
        }

        $usuario = Auth::user();
        if ($usuario && ! empty($usuario->sucursal_id)) {
            return (int) $usuario->sucursal_id;
        }

        $primera = Sucursal::query()->where('activa', true)->orderBy('id')->first();

        return $primera ? (int) $primera->id : 1;
    }

    public function sucursalActual(): ?Sucursal
    {
        return Sucursal::find($this->sucursalActualId());
    }

    public function get(string $clave, mixed $default = null, ?int $sucursalId = null): mixed
    {
        $sucursalId = $sucursalId ?? $this->sucursalActualId();
        $key = $sucursalId . ':' . $clave;

        if (! array_key_exists($key, $this->cache)) {
            $fila = Configuracion::query()
                ->where('sucursal_id', $sucursalId)
                ->where('clave', $clave)
                ->first();
            $this->cache[$key] = $fila ? $fila->valor : $default;
        }

        return $this->cache[$key];
    }

    /** @return array<string, string|null> */
    public function all(?int $sucursalId = null): array
    {
        $sucursalId = $sucursalId ?? $this->sucursalActualId();

        return Configuracion::query()
            ->where('sucursal_id', $sucursalId)
            ->pluck('valor', 'clave')
            ->toArray();
    }

    public function set(string $clave, mixed $valor, ?int $sucursalId = null): void
    {
        $sucursalId = $sucursalId ?? $this->sucursalActualId();

        Configuracion::updateOrCreate(
            ['sucursal_id' => $sucursalId, 'clave' => $clave],
            ['valor' => $valor === null ? null : (string) $valor]
        );

        unset($this->cache[$sucursalId . ':' . $clave]);
    }

    /** @param array<string, mixed> $valores */
    public function setMany(array $valores, ?int $sucursalId = null): void
    {
        foreach ($valores as $clave => $valor) {
            $this->set($clave, $valor, $sucursalId);
        }
    }
}
