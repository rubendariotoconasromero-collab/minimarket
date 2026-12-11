import { createPinia, setActivePinia } from 'pinia';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { usePosStore } from '../../resources/js/stores/pos';
import { useUiStore } from '../../resources/js/stores/ui';

const productoUnidad = {
    id: 1, descripcion: 'Arroz 1kg', codigo_barras: '7751', tipo_venta: 'unidad',
    usa_inventario: true, existencia: 10, precio_venta: 7.5, precio_mayoreo: 6.8,
    precios_adicionales: [],
};
const productoGranel = {
    id: 2, descripcion: 'Pollo 1kg', codigo_barras: '7752', tipo_venta: 'granel',
    usa_inventario: true, existencia: 20, precio_venta: 21, precio_mayoreo: 19,
    precios_adicionales: [],
};

describe('POS store', () => {
    let pos;

    beforeEach(() => {
        window.alert = vi.fn();
        localStorage.clear();
        setActivePinia(createPinia());
        pos = usePosStore();
        pos.inicializar({
            permitir_sin_stock: false, iva_porcentaje: 13,
            puntos_habilitado: true, puntos_valor: 1, puntos_tipo: 'monto',
            qr_simulado: true, qr_voz: true,
        }, 'sess_test');
    });

    it('agrega productos y calcula totales', () => {
        pos.seleccionarProducto(productoUnidad);
        expect(pos.ticket.items).toHaveLength(1);
        expect(pos.totales.total).toBeCloseTo(7.5);

        pos.seleccionarProducto(productoUnidad);
        expect(pos.ticket.items).toHaveLength(1);
        expect(pos.ticket.items[0].cantidad).toBe(2);
        expect(pos.totales.total).toBeCloseTo(15);
    });

    it('respeta el stock disponible', () => {
        const ui = useUiStore();
        pos.seleccionarProducto(productoUnidad);
        pos.fijarCantidad(0, 11); // solo hay 10: debe rechazar
        expect(pos.ticket.items[0].cantidad).toBe(1);
        expect(window.alert).not.toHaveBeenCalled();
        expect(ui.toasts).toHaveLength(1);
        expect(ui.toasts[0].tipo).toBe('warning');
        expect(ui.toasts[0].mensaje).toContain('No hay stock suficiente');
        pos.fijarCantidad(0, 5);
        expect(pos.ticket.items[0].cantidad).toBe(5);
    });

    it('granel pide cantidad/importe y respeta el precio ajustado', () => {
        pos.seleccionarProducto(productoGranel);
        expect(pos.mostrarCantidad).toBe(true);
        pos.aceptarCantidad(2, 20); // precio unitario ajustado a 20
        expect(pos.ticket.items).toHaveLength(1);
        expect(pos.ticket.items[0].precio).toBe(20);
        expect(pos.totales.total).toBeCloseTo(40);
    });

    it('modo mayoreo usa el precio mayorista', () => {
        pos.modoMayoreo = true;
        pos.seleccionarProducto(productoUnidad);
        expect(pos.ticket.items[0].precio).toBe(6.8);
    });

    describe('etiqueta de báscula (PLU)', () => {
        const prodPlu = {
            id: 99, descripcion: 'Queso PLU', codigo_barras: '123', tipo_venta: 'granel',
            usa_inventario: true, existencia: 20, precio_venta: 25, precio_mayoreo: 0,
            precios_adicionales: [],
        };

        function mockFetchPorQ(mapa) {
            vi.stubGlobal('fetch', vi.fn(async (url) => {
                const q = new URL(url, 'http://localhost').searchParams.get('q') || '';
                return { ok: true, json: async () => mapa[q] ?? [] };
            }));
        }

        it('tipo peso: convierte gramos a kg y agrega directo', async () => {
            pos.config.bascula_prefijo = '20';
            pos.config.bascula_tipo = 'peso';
            mockFetchPorQ({ '123': [prodPlu] });

            const r = await pos.intentarBarcodeBalanza('2000123012507');
            expect(r.handled).toBe(true);
            expect(pos.ticket.items).toHaveLength(1);
            expect(pos.ticket.items[0].descripcion).toBe('Queso PLU');
            expect(pos.ticket.items[0].cantidad).toBeCloseTo(1.25);
            expect(pos.totales.total).toBeCloseTo(31.25);
        });

        it('tipo precio: convierte centavos a cantidad según precio por kg', async () => {
            pos.config.bascula_prefijo = '20';
            pos.config.bascula_tipo = 'precio';
            mockFetchPorQ({ '123': [prodPlu] });

            const r = await pos.intentarBarcodeBalanza('2000123012507');
            expect(r.handled).toBe(true);
            expect(pos.ticket.items[0].cantidad).toBeCloseTo(0.5); // Bs 12,50 / Bs 25
        });

        it('si existe producto con el código exacto no intercepta', async () => {
            pos.config.bascula_prefijo = '20';
            const exacto = { ...prodPlu, id: 100, codigo_barras: '2000123012507' };
            mockFetchPorQ({ '2000123012507': [exacto] });

            const r = await pos.intentarBarcodeBalanza('2000123012507');
            expect(r.handled).toBe(false);
            expect(pos.ticket.items).toHaveLength(0);
        });

        it('PLU no registrado devuelve error manejado', async () => {
            pos.config.bascula_prefijo = '20';
            mockFetchPorQ({});

            const r = await pos.intentarBarcodeBalanza('2099999010007');
            expect(r.handled).toBe(true);
            expect(r.error).toContain('99999');
            expect(pos.ticket.items).toHaveLength(0);
        });

        it('PLU inexistente no agrega un producto parecido', async () => {
            pos.config.bascula_prefijo = '20';
            mockFetchPorQ({ '99999': [{ ...prodPlu, id: 101, codigo_barras: '9999' }] });

            const r = await pos.intentarBarcodeBalanza('2099999010007');
            expect(r.handled).toBe(true);
            expect(r.error).toContain('99999');
            expect(pos.ticket.items).toHaveLength(0);
        });
    });

    it('mantiene tickets múltiples independientes', () => {
        pos.seleccionarProducto(productoUnidad);
        pos.nuevoTicket();
        expect(pos.ticket.items).toHaveLength(0);
        pos.activarTicket(0);
        expect(pos.ticket.items).toHaveLength(1);
    });
});
