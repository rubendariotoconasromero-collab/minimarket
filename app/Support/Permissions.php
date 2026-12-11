<?php

namespace App\Support;

class Permissions
{
    /** @return array<string,string> clave => etiqueta */
    public static function modulos(): array
    {
        return config('permissions.modulos', []);
    }

    /** @return list<string> */
    public static function claves(): array
    {
        return array_keys(self::modulos());
    }

    /** @return list<string> */
    public static function cajeroDefault(): array
    {
        return config('permissions.cajero_default', []);
    }
}
