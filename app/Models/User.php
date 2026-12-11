<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;

class User extends Authenticatable
{
    protected $table = 'usuarios';

    public $timestamps = false;

    protected $fillable = [
        'nombre',
        'usuario',
        'password_hash',
        'rol',
        'sucursal_id',
        'permisos',
        'activo',
    ];

    protected $hidden = [
        'password_hash',
    ];

    protected function casts(): array
    {
        return [
            'activo' => 'boolean',
            'permisos' => 'array',
            'sucursal_id' => 'integer',
        ];
    }

    public function getAuthPassword(): string
    {
        return (string) $this->password_hash;
    }

    public function esAdmin(): bool
    {
        return $this->rol === 'admin';
    }

    public function tienePermiso(string $permiso): bool
    {
        if ($this->esAdmin()) {
            return true;
        }

        $permisos = $this->permisos;

        return is_array($permisos) && in_array($permiso, $permisos, true);
    }
}
