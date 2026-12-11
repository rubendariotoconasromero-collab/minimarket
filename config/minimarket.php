<?php

return [
    /*
     * Modo de carga inicial:
     * desarrollo | development | dev | local
     * produccion | producción | production | prod
     * Si se omite, local/testing usan desarrollo y el resto produccion.
     */
    'carga_inicial' => env('CARGA_INICIAL'),

    'negocio' => [
        'nombre' => env('NEGOCIO_NOMBRE'),
        'nit' => env('NEGOCIO_NIT', ''),
        'direccion' => env('NEGOCIO_DIRECCION', ''),
        'telefono' => env('NEGOCIO_TELEFONO', ''),
    ],

    'sucursal' => [
        'nombre' => env('SUCURSAL_NOMBRE'),
    ],

    'admin' => [
        'nombre' => env('ADMIN_NOMBRE', 'Administrador'),
        'usuario' => env('ADMIN_USUARIO'),
        'password' => env('ADMIN_PASSWORD'),
        'pin' => env('PIN_ADMINISTRATIVO'),
        'fondo_inicial_caja' => env('FONDO_INICIAL_CAJA', '0'),
    ],
];
