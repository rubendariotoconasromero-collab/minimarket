<?php

// Catálogo de permisos por módulo (spec 01 §20 / FR-CONF-03).
// El rol Admin siempre tiene acceso total; estos permisos aplican al Cajero.

return [
    'modulos' => [
        'ventas' => 'Ventas',
        'pos' => 'POS Visual',
        'pesaje' => 'Pesaje y emisión de etiquetas',
        'pesaje_reimprimir' => 'Pesaje · Reimprimir etiquetas de la sucursal',
        'pesaje_anular' => 'Pesaje · Anular etiquetas de la sucursal',
        'cotizaciones' => 'Cotizaciones',
        'creditos' => 'Créditos',
        'clientes' => 'Clientes',
        'productos' => 'Productos',
        'inventario' => 'Inventario',
        'ajustes_inventario' => 'Ajustes de Inventario',
        'cierre_caja' => 'Cierre de Caja',
        'facturas' => 'Facturas',
        'compras' => 'Compras',
        'gastos' => 'Gastos',
        'traslados' => 'Traslados',
        'bajas' => 'Bajas',
        'impresion_codigo' => 'Impresión de Código',
        'reportes' => 'Reportes',
        'configuracion' => 'Configuración',
    ],

    'cajero_default' => [
        'ventas', 'pos', 'cotizaciones', 'creditos', 'clientes',
        'facturas', 'cierre_caja', 'gastos',
    ],
];
