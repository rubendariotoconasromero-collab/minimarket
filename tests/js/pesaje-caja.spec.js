import { createPinia, setActivePinia } from 'pinia';
import { BrowserMultiFormatReader } from '@zxing/browser';
import { createApp, h, nextTick, ref } from 'vue';
import { afterEach, beforeEach, expect, it, vi } from 'vitest';
import CartTable from '../../resources/js/Components/pos/CartTable.vue';
import ScannerModal from '../../resources/js/Components/pos/ScannerModal.vue';
import { LocalDB } from '../../resources/js/lib/db';
import { esCodigoPesaje } from '../../resources/js/lib/pesajeCaja';
import { usePosStore } from '../../resources/js/stores/pos';
import { useUiStore } from '../../resources/js/stores/ui';

const bolsa = {
    tipo: 'pesaje', codigo: '980006', producto_id: 9, descripcion: 'Pollo entero 1 kg',
    gramos: 70, precio_kg: '21.00', importe: '1.47', estado: 'pendiente',
};
const producto = {
    id: 9, descripcion: 'Pollo entero 1 kg', tipo_venta: 'granel', codigo_barras: '123',
    precio_venta: 21, precio_mayoreo: 18, precios_adicionales: [],
};
const respuesta = (data, status = 200) => ({ ok: status < 400, status, json: async () => data });
const cfg = { sucursal_id: 1, bascula_habilitada: true, bascula_prefijo: '20', bascula_tipo: 'peso' };
let pos, pinia, app, consultar;

function iniciar() {
    pinia = createPinia();
    setActivePinia(pinia);
    pos = usePosStore();
    return pos.inicializar(cfg, 'prueba');
}

beforeEach(async () => {
    vi.useFakeTimers();
    localStorage.clear();
    consultar = vi.fn(codigo => respuesta({ ...bolsa, codigo }));
    vi.stubGlobal('fetch', vi.fn(async (url) => {
        const { pathname, searchParams } = new URL(url, 'http://localhost');
        if (pathname.startsWith('/api/ventas/pesajes/')) return consultar(pathname.split('/').pop());
        if (pathname === '/api/buscar-productos') return respuesta(searchParams.get('q') === '123' ? [producto] : []);
        if (pathname.startsWith('/api/pantalla-cliente/')) return respuesta({});
        throw new Error('Solicitud inesperada ' + url);
    }));
    await iniciar();
});

afterEach(() => {
    app?.unmount();
    app = null;
    document.body.innerHTML = '';
    localStorage.clear();
    vi.restoreAllMocks();
    vi.unstubAllGlobals();
    vi.useRealTimers();
});

it.each([true, false])('muestra los datos impresos y permite solo quitar la bolsa, compacto %s', async compact => {
    pos.modoMayoreo = true;
    await pos.leerCodigo(' 980006\r\n');
    expect(fetch).toHaveBeenCalledTimes(1);
    expect(fetch.mock.calls[0][0]).toBe('/api/ventas/pesajes/980006?sucursal_id=1');
    expect(pos.mostrarCantidad).toBe(false);
    expect(pos.mostrarPrecio).toBe(false);
    expect(pos.totales).toMatchObject({ total: 1.47, n: 1 });
    const root = document.createElement('div');
    document.body.append(root);
    app = createApp({ render: () => h(CartTable, { compact }) });
    app.use(pinia).mount(root);
    for (const valor of ['Folio 980006', 'Pollo entero 1 kg', '0,070 kg', 'Bs 21,00/kg', 'Bs 1,47']) {
        expect(root.textContent).toContain(valor);
    }
    expect(root.querySelector('input')).toBeNull();
    pos.cambiarCantidad(0, 1);
    pos.fijarCantidad(0, 30);
    expect(pos.ticket.items[0].cantidad).toBe(0.07);
    root.querySelector('[aria-label="Quitar folio 980006"]').click();
    await nextTick();
    expect(pos.totales.total).toBe(0);
    expect(pos.bloqueoCobro).toBe('');
});

it('la cámara procesa un solo fotograma y detiene la captura si el resultado llega antes de los controles', async () => {
    const abierto = ref(false);
    const stop = vi.fn();
    const resultado = { getText: () => '980006' };
    vi.spyOn(BrowserMultiFormatReader.prototype, 'decodeFromVideoDevice')
        .mockImplementation(async (_, video, leer) => {
            leer(resultado);
            leer(resultado);
            return { stop };
        });
    app = createApp({ render: () => h(ScannerModal, {
        modelValue: abierto.value,
        'onUpdate:modelValue': valor => { abierto.value = valor; },
        onCodigo: codigo => pos.leerCodigo(codigo),
    }) });
    app.use(pinia).mount(document.createElement('div'));
    abierto.value = true;
    await vi.advanceTimersByTimeAsync(0);
    expect(abierto.value).toBe(false);
    expect(stop).toHaveBeenCalledOnce();
    expect(consultar).toHaveBeenCalledOnce();
    expect(pos.ticket.items[0].pesaje_codigo).toBe('980006');
});

it('serializa las lecturas rápidas y separa dos bolsas iguales de la venta por kilo', async () => {
    await Promise.all(['980006', '980006', '980007'].map(c => pos.leerCodigo(c)));
    expect(pos.ticket.items.map(i => i.pesaje_codigo)).toEqual(['980006', '980007']);
    expect(useUiStore().toasts[0].mensaje).toContain('este ticket');
    expect(pos.totales.total).toBe(2.94);
    pos.seleccionarProducto(producto);
    pos.aceptarCantidad(1, 21);
    expect(pos.ticket.items).toHaveLength(3);
    expect(pos.totales.total).toBe(23.94);
    pos.nuevoTicket();
    await pos.leerCodigo('980006');
    expect(pos.ticket.items).toHaveLength(0);
    expect(useUiStore().toasts.at(-1).mensaje).toContain('ticket T1');
    pos.activarTicket(0);
    pos.quitarItem(0);
    pos.activarTicket(1);
    await pos.leerCodigo('980006');
    expect(pos.totales.total).toBe(1.47);
});

it('el ticket restaurado se reconstruye desde el servidor, sin confiar en el precio local', async () => {
    await pos.leerCodigo('980006');
    pos.ticket.items[0].precio = 1;
    pos.ticket.items[0].importe_pesaje = 0.07;
    pos.setDescuentoTicket(0);
    const restaurar = iniciar();
    expect(pos.totales.total).toBe(0);
    await restaurar;
    expect(pos.ticket.items[0]).toMatchObject({ precio: 21, pesaje_codigo: '980006' });
    expect(pos.totales.total).toBe(1.47);
    consultar.mockReturnValueOnce(respuesta({ message: 'La etiqueta está anulada.' }, 409));
    await iniciar();
    expect(pos.ticket.items[0].error_pesaje).toContain('anulada');
    expect(pos.totales.total).toBe(0);
    expect(pos.bloqueoCobro).toBeTruthy();
});

it('conserva la bolsa y permite recuperar la validación si la red falla al restaurar', async () => {
    await pos.leerCodigo('980006');
    consultar.mockRejectedValueOnce(new TypeError('offline'));
    await iniciar();
    expect(pos.ticket.items[0].pesaje_codigo).toBe('980006');
    expect(pos.totales.total).toBe(0);
    await pos.revalidarPesajes();
    expect(pos.totales.total).toBe(1.47);
});

it.each([[403, 'otra sucursal'], [409, 'anulada'], [409, 'cobrada'], [404, 'no existe']])(
    'informa el error %i %s sin buscar coincidencias parciales', async (status, message) => {
        consultar.mockReturnValueOnce(respuesta({ message }, status));
        await pos.leerCodigo('980006');
        expect(fetch).toHaveBeenCalledTimes(1);
        expect(pos.ticket.items).toHaveLength(0);
        expect(useUiStore().toasts[0].mensaje).toContain(message);
    },
);

it('no inserta el folio en otra pestaña si el cajero cambia de ticket durante la consulta', async () => {
    let resolver;
    consultar.mockImplementationOnce(() => new Promise(resolve => { resolver = resolve; }));
    const leyendo = pos.leerCodigo('980006');
    expect(pos.bloqueoCobro).toBeTruthy();
    await Promise.resolve();
    pos.nuevoTicket();
    resolver(respuesta(bolsa));
    await leyendo;
    expect(pos.tickets.flatMap(t => t.items)).toHaveLength(0);
    expect(useUiStore().toasts.at(-1).mensaje).toContain('Cambió el ticket');
});

it('conserva los códigos comerciales exactos con prefijo 98 y las etiquetas EAN-13', async () => {
    expect(esCodigoPesaje('98010000')).toBe(true);
    expect(esCodigoPesaje('9812345678901')).toBe(false);
    consultar.mockReturnValueOnce(respuesta({ tipo: 'producto', codigo: '989898' }));
    const anterior = fetch.getMockImplementation();
    fetch.mockImplementation((url, opts) => url.includes('q=989898')
        ? respuesta([{ ...producto, id: 4, codigo_barras: '989898', tipo_venta: 'unidad' }]) : anterior(url, opts));
    await pos.leerCodigo('989898');
    await pos.leerCodigo('2000123012507');
    expect(pos.ticket.items[0].pesaje_codigo).toBeUndefined();
    expect(pos.ticket.items[0].codigo_barras).toBe('989898');
    expect(pos.ticket.items[1]).toMatchObject({ producto_id: 9, cantidad: 1.25, precio: 21 });
    expect(pos.mostrarCantidad).toBe(false);
    expect(consultar).toHaveBeenCalledTimes(1);
});

it('recupera el mismo intento tras perder la respuesta sin pasar por la cola offline', async () => {
    const offline = vi.spyOn(LocalDB, 'addVentaOffline');
    pos.seleccionarProducto({ ...producto, id: 5, tipo_venta: 'unidad', precio_venta: 6.5 });
    await pos.leerCodigo('980006');
    const original = fetch.getMockImplementation();
    const intentos = [];
    fetch.mockImplementation(async (url, opts) => {
        if (url === '/api/ventas/validar-pesajes') return respuesta({ ok: true, subtotal: 7.97 });
        if (url !== '/api/ventas') return original(url, opts);
        intentos.push(JSON.parse(opts.body));
        if (intentos.length === 1) throw new TypeError('offline');
        return respuesta({ ok: true, venta_id: 12, duplicada: true });
    });
    await pos.validarCobro();
    await expect(pos.cobrar({ metodo_pago: 'efectivo', pago_recibido: 10 })).rejects.toThrow('Sin confirmación');
    expect(intentos[0].items[1]).toMatchObject({ pesaje_codigo: '980006', gramos: 70, importe: 1.47, cantidad: 0.07 });
    expect(intentos[0].client_uuid).toHaveLength(36);
    await iniciar();
    pos.vaciarTicket();
    pos.quitarItem(0);
    pos.cerrarTicket(0);
    expect(pos.ticket.items).toHaveLength(2);
    expect(consultar).toHaveBeenCalledTimes(1);
    await expect(pos.cobrar({})).resolves.toMatchObject({ venta: { venta_id: 12, duplicada: true } });
    expect(intentos[1]).toEqual(intentos[0]);
    expect(pos.ticket.cobroPendiente).toBeUndefined();
    expect(pos.ticket.items).toHaveLength(0);
    expect(offline).not.toHaveBeenCalled();
});

it('ante un rechazo conserva el carrito y avisa para conciliar el QR autorizado', async () => {
    await pos.leerCodigo('980006');
    fetch.mockResolvedValueOnce(respuesta({ error: 'Etiqueta cobrada' }, 422));
    await expect(pos.cobrar({ metodo_pago: 'qr', qr_id: 'SIM-123' })).rejects.toThrow('Etiqueta cobrada');
    expect(pos.ticket.cobroPendiente).toBeUndefined();
    expect(pos.ticket.avisoPago).toContain('SIM-123');
    expect(pos.ticket.items).toHaveLength(1);
    pos.vaciarTicket();
    expect(pos.ticket.items).toHaveLength(0);
});

it('no inicia un cobro con etiquetas si falla la validación previa', async () => {
    await pos.leerCodigo('980006');
    fetch.mockResolvedValueOnce(respuesta({ error: 'Sin stock' }, 422));
    await expect(pos.validarCobro()).rejects.toThrow('Sin stock');
    expect(fetch.mock.calls.some(([url]) => url === '/api/ventas')).toBe(false);
    expect(pos.ticket.items).toHaveLength(1);
});
