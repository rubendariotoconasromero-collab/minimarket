import { createPinia } from 'pinia';
import { createApp, h, nextTick } from 'vue';
import { afterEach, beforeEach, expect, it, vi } from 'vitest';
import CantidadModal from '../../resources/js/Components/pos/CantidadModal.vue';
import { usePosStore } from '../../resources/js/stores/pos';

const queso = { id: 1, descripcion: 'Queso', tipo_venta: 'granel', precio_venta: 20 };
let app, pos, socket;

beforeEach(() => {
    vi.useFakeTimers();
    vi.stubGlobal('WebSocket', class {
        constructor(url) { this.url = url; socket = this; }
        close = vi.fn();
    });
    const pinia = createPinia();
    pos = usePosStore(pinia);
    pos.inicializar({ bascula_habilitada: true, bascula_ip: '192.168.1.6' });
    app = createApp({
        render: () => h(CantidadModal, {
            modelValue: pos.mostrarCantidad,
            'onUpdate:modelValue': (open) => { pos.mostrarCantidad = open; },
        }),
    });
    app.use(pinia);
    app.mount(document.createElement('div'));
    pos.seleccionarProducto(queso);
});

afterEach(() => {
    app.unmount();
    localStorage.clear();
    vi.unstubAllGlobals();
    vi.useRealTimers();
});

function boton(texto) {
    return [...document.querySelectorAll('.ui-modal button')].find((b) => b.textContent.includes(texto));
}

async function emitir(lecturas, gramos, estable = true) {
    const data = JSON.stringify({ conectada: true, unidad: 'kg', gramos, estable, lecturas });
    socket.onmessage({ data });
    await nextTick();
}

it('por HTTPS consulta el mismo origen, invalida la lectura al fallar y se detiene al cancelar', async () => {
    pos.mostrarCantidad = false;
    await nextTick();
    vi.stubGlobal('location', new URL('https://minimarket.innovasoft.online/ventas'));
    const respuesta = (lecturas) => ({
        ok: true,
        json: async () => ({ conectada: true, estable: true, unidad: 'kg', gramos: 36, lecturas }),
    });
    const consultar = vi.fn().mockResolvedValueOnce(respuesta(100))
        .mockResolvedValueOnce(respuesta(103)).mockResolvedValue({ ok: false });
    vi.stubGlobal('fetch', consultar);
    pos.seleccionarProducto(queso);
    await vi.advanceTimersByTimeAsync(0);
    expect(consultar).toHaveBeenCalledWith('/api/balanza/peso', expect.objectContaining({ cache: 'no-store' }));
    expect(boton('Agregar').disabled).toBe(true);
    await vi.advanceTimersByTimeAsync(300);
    expect(document.querySelector('.medidas').textContent).toContain('Bs 0,72');
    expect(boton('Agregar').disabled).toBe(false);
    await vi.advanceTimersByTimeAsync(300);
    expect(boton('Agregar').disabled).toBe(true);
    boton('Cancelar').click();
    await vi.advanceTimersByTimeAsync(3000);
    expect(consultar).toHaveBeenCalledTimes(3);
});

it('lee el peso en vivo y agrega una sola vez el peso confirmado con el precio seleccionado', async () => {
    await nextTick();
    expect(socket.url).toBe('ws://192.168.1.6:5000/ws');
    await emitir(1, 0);
    expect(boton('Agregar').disabled).toBe(true);
    await emitir(2, 70, false);
    expect(boton('Agregar').disabled).toBe(true);
    await emitir(3, 36);
    expect(document.querySelector('.medidas').textContent).toContain('0,036 kg');
    expect(document.querySelector('.medidas').textContent).toContain('Bs 0,72');
    await emitir(4, 36);
    expect(pos.ticket.items).toHaveLength(0);
    boton('Agregar').click();
    await nextTick();
    expect(pos.ticket.items).toHaveLength(1);
    expect(pos.ticket.items[0].cantidad).toBe(0.036);
    expect(pos.totales.total).toBe(0.72);
    expect(socket.close).toHaveBeenCalledOnce();

    pos.modoMayoreo = true;
    pos.seleccionarProducto({ ...queso, id: 2, precio_mayoreo: 12.5 });
    await nextTick();
    await emitir(5, 36);
    expect(boton('Agregar').disabled).toBe(true);
    await emitir(6, 101);
    expect(document.querySelector('.medidas').textContent).toContain('Bs 1,26');
    boton('Agregar').click();
    expect(pos.totales.total).toBe(1.98);
});

it('invalida un contador detenido, reintenta y permite pasar a captura manual', async () => {
    await nextTick();
    await emitir(1, 70);
    await emitir(2, 70);
    expect(boton('Agregar').disabled).toBe(false);
    vi.advanceTimersByTime(800);
    await emitir(2, 70);
    vi.advanceTimersByTime(250);
    await nextTick();
    expect(boton('Agregar').disabled).toBe(true);
    expect(document.querySelector('.medidas').textContent).not.toContain('0,070');
    const anterior = socket;
    vi.advanceTimersByTime(2000);
    expect(socket).not.toBe(anterior);
    await emitir(3, 70);
    await emitir(4, 70);
    boton('Ingresar peso').click();
    await nextTick();
    expect(socket.close).toHaveBeenCalledOnce();
    expect(document.querySelector('.qty-input input').value).toBe('');
    boton('Cancelar').click();
    expect(pos.ticket.items).toHaveLength(0);
});
