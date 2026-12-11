<?php

namespace App\Domain\Configuracion;

use InvalidArgumentException;

class ConfiguracionInicial
{
    /**
     * Configuración por sucursal. Desarrollo conserva exactamente los valores
     * históricos de DemoSeeder; producción reemplaza los datos del negocio y
     * desactiva QR simulado, puntos y báscula.
     *
     * @param  array<string, string>  $negocio
     * @return array<string, string>
     */
    public static function valores(string $modo, array $negocio = []): array
    {
        $base = [
            'nombre_negocio' => 'Minimarket', 'moneda_simbolo' => 'Bs', 'moneda_posicion' => 'antes',
            'moneda_decimales' => '2', 'habilitar_vencimientos' => '1', 'habilitar_proveedores' => '1',
            'metodo_costeo' => 'ultimo_costo', 'alerta_vencimiento_meses' => '1',
            'permitir_venta_sin_stock' => '0', 'visor_imagen_habilitado' => '1',
            'mostrar_todo_el_catalogo' => '1', 'sincronizar_productos_nuevas_sucursales' => '1',
            'pin_administrativo' => '1234', 'ticket_ancho' => '80', 'ticket_encabezado' => 'Minimarket',
            'ticket_pie' => '¡Gracias por su compra!', 'mostrar_logo_ticket' => '1',
            'imprimir_cierre_auto' => '0', 'iva_porcentaje' => '13', 'fondo_inicial_caja' => '250',
            'qr_habilitado' => '1', 'qr_tipo_preferido' => 'dinamico', 'qr_voz_alerta' => '1',
            'qr_bip_alerta' => '1', 'qr_simulado' => '1', 'qr_moneda' => 'BOB',
            'habilitar_puntos' => '1', 'puntos_por_monto' => '100', 'puntos_otorgados' => '1',
            'valor_punto' => '1', 'tipo_descuento_punto' => 'monto',
            'bascula_habilitada' => '1', 'bascula_puerto' => 'usb',
            'bascula_etiquetas_prefijo' => '20', 'bascula_etiquetas_tipo' => 'precio',
        ];

        if ($modo === 'desarrollo') {
            return $base;
        }
        if ($modo !== 'produccion') {
            throw new InvalidArgumentException("Modo de configuración inválido: {$modo}. Use desarrollo o produccion.");
        }

        $nombre = trim((string) ($negocio['nombre_negocio'] ?? $negocio['nombre'] ?? ''));

        return array_merge($base, [
            'nombre_negocio' => $nombre,
            'rfc_negocio' => trim((string) ($negocio['nit'] ?? '')),
            'direccion_negocio' => trim((string) ($negocio['direccion'] ?? '')),
            'telefono_negocio' => trim((string) ($negocio['telefono'] ?? '')),
            'ticket_encabezado' => $nombre,
            'pin_administrativo' => (string) ($negocio['pin'] ?? ''),
            'fondo_inicial_caja' => (string) ($negocio['fondo_inicial_caja'] ?? '0'),
            'qr_simulado' => '0',
            'qr_habilitado' => '0',
            'habilitar_puntos' => '0',
            'bascula_habilitada' => '0',
        ]);
    }
}
