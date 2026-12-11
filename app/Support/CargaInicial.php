<?php

namespace App\Support;

use InvalidArgumentException;

class CargaInicial
{
    private const ALIASES = [
        'desarrollo' => 'desarrollo',
        'development' => 'desarrollo',
        'dev' => 'desarrollo',
        'local' => 'desarrollo',
        'produccion' => 'produccion',
        'producción' => 'produccion',
        'production' => 'produccion',
        'prod' => 'produccion',
    ];

    private const VALORES_VALIDOS = 'desarrollo, development, dev, local, produccion, producción, production, prod';

    public static function modo(): string
    {
        $appEnv = strtolower(trim((string) config('app.env', 'production')));
        $raw = config('minimarket.carga_inicial');
        $limpio = trim((string) $raw);

        if ($limpio === '') {
            $modo = in_array($appEnv, ['local', 'testing'], true) ? 'desarrollo' : 'produccion';
        } else {
            $normalizado = mb_strtolower($limpio);
            if (! isset(self::ALIASES[$normalizado])) {
                throw new InvalidArgumentException(
                    "CARGA_INICIAL inválida: \"{$limpio}\". Valores válidos: " . self::VALORES_VALIDOS . '.'
                );
            }
            $modo = self::ALIASES[$normalizado];
        }

        if ($modo === 'desarrollo' && $appEnv === 'production') {
            throw new InvalidArgumentException(
                'No se cargan datos de prueba (usuarios admin/admin, demo/demo) en un entorno de producción.'
            );
        }

        return $modo;
    }

    /**
     * Valida y devuelve los datos necesarios para una instalación de producción.
     *
     * @return array{nombre_negocio:string,nit:string,direccion:string,telefono:string,sucursal_nombre:string,admin_nombre:string,admin_usuario:string,admin_password:string,pin:string,fondo_inicial_caja:string}
     */
    public static function datosProduccion(): array
    {
        $negocio = (array) config('minimarket.negocio', []);
        $sucursal = (array) config('minimarket.sucursal', []);
        $admin = (array) config('minimarket.admin', []);

        $nombreNegocio = trim((string) ($negocio['nombre'] ?? ''));
        $sucursalNombre = trim((string) ($sucursal['nombre'] ?? ''));
        $adminNombre = trim((string) ($admin['nombre'] ?? ''));
        $adminUsuario = trim((string) ($admin['usuario'] ?? ''));
        $adminPassword = (string) ($admin['password'] ?? '');
        $pin = trim((string) ($admin['pin'] ?? ''));
        $fondo = trim((string) ($admin['fondo_inicial_caja'] ?? '0'));

        $errores = [];

        if ($nombreNegocio === '') {
            $errores[] = 'NEGOCIO_NOMBRE es obligatorio.';
        }
        if ($sucursalNombre === '') {
            $errores[] = 'SUCURSAL_NOMBRE es obligatorio.';
        }
        if ($adminUsuario === '') {
            $errores[] = 'ADMIN_USUARIO es obligatorio.';
        }
        if (trim($adminPassword) === '' || mb_strlen($adminPassword) < 8) {
            $errores[] = 'ADMIN_PASSWORD es obligatoria y debe tener al menos 8 caracteres.';
        } else {
            $passwordNormalizada = mb_strtolower($adminPassword);
            $obvias = ['admin', 'password', '12345678', 'demo', mb_strtolower($nombreNegocio)];
            if ($adminUsuario !== '' && $passwordNormalizada === mb_strtolower($adminUsuario)) {
                $errores[] = 'ADMIN_PASSWORD no puede ser igual a ADMIN_USUARIO.';
            } elseif (in_array($passwordNormalizada, $obvias, true)) {
                $errores[] = 'ADMIN_PASSWORD es demasiado obvia.';
            }
        }
        if (! preg_match('/^\d{4,6}$/', $pin)) {
            $errores[] = 'PIN_ADMINISTRATIVO debe tener entre 4 y 6 dígitos.';
        } elseif (in_array($pin, ['0000', '1234', '1111', '123456'], true)) {
            $errores[] = 'PIN_ADMINISTRATIVO es demasiado obvio.';
        }
        if (! is_numeric($fondo) || (float) $fondo < 0) {
            $errores[] = 'FONDO_INICIAL_CAJA debe ser un número mayor o igual a 0.';
        }

        if ($errores !== []) {
            throw new InvalidArgumentException("Datos de producción inválidos:\n- " . implode("\n- ", $errores));
        }

        return [
            'nombre_negocio' => $nombreNegocio,
            'nit' => trim((string) ($negocio['nit'] ?? '')),
            'direccion' => trim((string) ($negocio['direccion'] ?? '')),
            'telefono' => trim((string) ($negocio['telefono'] ?? '')),
            'sucursal_nombre' => $sucursalNombre,
            'admin_nombre' => $adminNombre !== '' ? $adminNombre : 'Administrador',
            'admin_usuario' => $adminUsuario,
            'admin_password' => $adminPassword,
            'pin' => $pin,
            'fondo_inicial_caja' => (string) (float) $fondo,
        ];
    }
}
