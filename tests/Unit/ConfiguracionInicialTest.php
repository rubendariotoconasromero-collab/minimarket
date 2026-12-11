<?php

namespace Tests\Unit;

use App\Domain\Configuracion\ConfiguracionInicial;
use InvalidArgumentException;
use Tests\TestCase;

class ConfiguracionInicialTest extends TestCase
{
    /** @return array<string, string> */
    private function desarrolloEsperado(): array
    {
        return [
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
    }

    public function test_desarrollo_es_identico_al_arreglo_historico(): void
    {
        $this->assertSame($this->desarrolloEsperado(), ConfiguracionInicial::valores('desarrollo'));
        $this->assertCount(35, ConfiguracionInicial::valores('desarrollo'));
    }

    public function test_produccion_cambia_datos_del_negocio_y_desactiva_riesgos(): void
    {
        $valores = ConfiguracionInicial::valores('produccion', [
            'nombre_negocio' => 'Mi Negocio Real',
            'nit' => '123456789',
            'direccion' => 'Calle 1',
            'telefono' => '70000000',
            'pin' => '8642',
            'fondo_inicial_caja' => '0',
        ]);

        $this->assertSame('Mi Negocio Real', $valores['nombre_negocio']);
        $this->assertSame('Mi Negocio Real', $valores['ticket_encabezado']);
        $this->assertSame('123456789', $valores['rfc_negocio']);
        $this->assertSame('Calle 1', $valores['direccion_negocio']);
        $this->assertSame('70000000', $valores['telefono_negocio']);
        $this->assertSame('8642', $valores['pin_administrativo']);
        $this->assertSame('0', $valores['fondo_inicial_caja']);
        $this->assertSame('0', $valores['qr_simulado']);
        $this->assertSame('0', $valores['qr_habilitado']);
        $this->assertSame('0', $valores['habilitar_puntos']);
        $this->assertSame('0', $valores['bascula_habilitada']);

        $this->assertSame(
            array_keys($this->desarrolloEsperado()),
            array_values(array_diff(array_keys($valores), ['rfc_negocio', 'direccion_negocio', 'telefono_negocio']))
        );
        $this->assertCount(38, $valores);
    }

    public function test_modo_invalido_falla(): void
    {
        $this->expectException(InvalidArgumentException::class);

        ConfiguracionInicial::valores('staging');
    }
}
