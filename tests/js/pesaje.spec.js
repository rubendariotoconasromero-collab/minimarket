import { afterEach, beforeEach, expect, it, vi } from 'vitest';
import { createApp, nextTick } from 'vue';
import { barrasPesaje, imprimirEtiqueta } from '../../resources/js/lib/etiquetaPesaje';
import Pantalla from '../../resources/js/Pages/Pesaje/Index.vue';

vi.mock('@inertiajs/vue3', () => ({
    Head: { render: () => null },
    Link: { template: '<a><slot /></a>' },
    usePage: () => ({ props: {
        auth: { user: { id: 4, nombre: 'Ana' }, permisos: ['pesaje', 'pesaje_reimprimir', 'pesaje_anular'] },
        negocio: { nombre: 'Mercado' }, sucursal: { id: 1, nombre: 'Central' },
    } }),
}));

const carne = { id: 5, descripcion: 'Carne de res', precio_kg: 65 };
const bolsa = {
    ...carne, gramos: 1250, codigo: '980003', estado: 'pendiente', operador_id: 4,
    importe: '81.25', fecha: '2026-12-12T10:00:00Z', operador: 'Ana',
    eventos: [{ id: 1, tipo: 'intento_impresion', fecha: '2026-12-12T10:00:00Z' }],
};
const respuesta = (data, status = 200) => ({ ok: status < 400, status, json: async () => data });
const avanzar = ms => vi.advanceTimersByTimeAsync(ms);
const boton = texto => [...document.querySelectorAll('button')].find(b => b.textContent.includes(texto));
const imprimir = () => document.querySelector('.imprimir');
let app, contenedor, lectura, registrar, acciones, impresiones;

async function montar(emision = true) {
    app = createApp(Pantalla, { departamentos: [{ id: 2, nombre: 'Res' }], habilitada: true, emision });
    app.mount(contenedor);
    await avanzar(300);
}

beforeEach(async () => {
    vi.useFakeTimers();
    contenedor = document.createElement('div');
    document.body.append(contenedor);
    acciones = [];
    impresiones = [];
    lectura = { unidad: 'kg', conectada: true, estable: true, gramos: 1250, lecturas: 1 };
    registrar = vi.fn().mockResolvedValue(respuesta(bolsa, 201));
    vi.stubGlobal('print', () => impresiones.push(document.querySelector('#etiquetaPesaje').cloneNode(true)));
    vi.stubGlobal('fetch', vi.fn(async (url, opts) => {
        const ruta = url.split('?')[0];
        if (ruta === '/api/balanza/peso') {
            lectura.lecturas++;
            return respuesta({ ...lectura });
        }
        if (ruta === '/api/pesajes/productos') return respuesta([carne]);
        if (ruta === '/api/pesajes') return registrar(JSON.parse(opts.body));
        if (opts.method === 'POST') acciones.push([ruta, JSON.parse(opts.body)]);
        return respuesta(bolsa);
    }));
    await montar();
});

afterEach(() => {
    app.unmount();
    contenedor.remove();
    localStorage.clear();
    vi.unstubAllGlobals();
    vi.useRealTimers();
});

it('reproduce exactamente las barras CODE128C leídas en las dos pruebas físicas', () => {
    expect(barrasPesaje('980001')).toBe('11010011100111101000101101100110011001101100110110011001100011101011');
    expect(barrasPesaje('980002')).toBe('11010011100111101000101101100110011001100110100100110001100011101011');
});

it('desplaza la etiqueta de red sin cambiar las barras ni la calibración directa de la L60', () => {
    const muestra = { ...bolsa, codigo: '980005', descripcion: 'QUESO BALANZA PRUEBA', gramos: 70, precio_kg: 20, importe: '1.40' };
    imprimirEtiqueta(muestra, 'Minimarket', 'balanza');
    imprimirEtiqueta(muestra, 'Minimarket', 'red');
    const [directa, red] = impresiones;
    expect(directa.querySelector('text').getAttribute('x')).toBe('29');
    expect(directa.querySelector('rect').getAttribute('y')).toBe('11');
    expect(red.textContent).toBe(directa.textContent);
    expect(red.querySelectorAll('rect').length).toBe(directa.querySelectorAll('rect').length);
    red.querySelectorAll('text, rect').forEach((nodo, i) => {
        const base = directa.querySelectorAll('text, rect')[i];
        expect(Number(nodo.getAttribute('x'))).toBeCloseTo(Number(base.getAttribute('x')) - 6);
        expect(Number(nodo.getAttribute('y'))).toBeCloseTo(Number(base.getAttribute('y')) + 4.5);
        expect(nodo.getAttribute('width')).toBe(base.getAttribute('width'));
    });
});

it('pausa la emisión sin ocultar el historial de la sucursal', async () => {
    app.unmount();
    const anteriores = lectura.lecturas;
    await montar(false);
    expect(lectura.lecturas).toBe(anteriores);
    expect(document.body.textContent).toContain('Emisión pausada');
    expect(boton('Historial')).toBeTruthy();
    expect(imprimir().disabled).toBe(true);
    expect(registrar).not.toHaveBeenCalled();
});

it('conserva la elección del puesto al volver a abrir Carnicería', async () => {
    const selector = document.querySelector('#perfil-l60');
    expect(selector.value).toBe('red');
    selector.value = 'balanza';
    selector.dispatchEvent(new Event('change'));
    await nextTick();
    app.unmount();
    await montar();
    expect(document.querySelector('#perfil-l60').value).toBe('balanza');
    boton('Carne de res').click();
    await nextTick();
    imprimir().click();
    await avanzar(0);
    expect(impresiones[0].querySelector('text').getAttribute('x')).toBe('29');
});

it('imprime una sola etiqueta ante doble toque y espera un cero estable incluso al recargar', async () => {
    expect(fetch).toHaveBeenCalledWith('/api/balanza/peso?sucursal_id=1', expect.objectContaining({ cache: 'no-store' }));
    expect(imprimir().disabled).toBe(true);
    boton('Carne de res').click();
    await nextTick();
    expect(document.querySelector('.total').textContent).toContain('81,25');
    imprimir().click();
    imprimir().click();
    await avanzar(0);
    expect(registrar).toHaveBeenCalledTimes(1);
    expect(acciones.map(a => a[0])).toEqual(['/api/pesajes/980003/imprimir']);
    expect(impresiones).toHaveLength(1);
    const svg = impresiones[0];
    expect(svg.getAttribute('width')).toBe('40mm');
    expect(svg.getAttribute('height')).toBe('30mm');
    expect(svg.textContent).toContain('1,250 kg × Bs 65,00/kg');
    expect(svg.textContent).toContain('Bs 81,25');
    expect(svg.textContent).toContain('980003');
    expect(document.querySelector('#etiquetaPesaje')).toBeNull();
    expect(imprimir().disabled).toBe(true);
    app.unmount();
    await montar();
    expect(boton('Carne de res').disabled).toBe(true);
    lectura.gramos = 0;
    lectura.estable = false;
    await avanzar(300);
    expect(boton('Carne de res').disabled).toBe(true);
    lectura.estable = true;
    await avanzar(300);
    expect(boton('Carne de res').disabled).toBe(false);
    boton('Carne de res').click();
    lectura.gramos = 1250;
    await avanzar(300);
    imprimir().click();
    await avanzar(0);
    expect(registrar.mock.calls[1][0].client_uuid).not.toBe(registrar.mock.calls[0][0].client_uuid);
});

it('bloquea peso negativo, cero, inestable, sin conexión o vencido', async () => {
    boton('Carne de res').click();
    for (const [gramos, estable, conectada] of [[-2, true, true], [0, true, true], [15, false, true], [15, true, false]]) {
        Object.assign(lectura, { gramos, estable, conectada });
        await avanzar(300);
        expect(imprimir().disabled).toBe(true);
    }
    Object.assign(lectura, { gramos: 1250, conectada: true });
    await avanzar(600);
    expect(imprimir().disabled).toBe(false);
    fetch.mockImplementation(() => new Promise(() => {}));
    await avanzar(1100);
    expect(imprimir().disabled).toBe(true);
    expect(registrar).not.toHaveBeenCalled();
});

it('exige confirmar un nuevo precio y un nuevo peso antes de imprimir', async () => {
    registrar.mockResolvedValueOnce(respuesta({ precio_kg: 60, gramos: 1500 }, 409));
    boton('Carne de res').click();
    await nextTick();
    imprimir().click();
    await avanzar(0);
    expect(impresiones).toHaveLength(0);
    expect(imprimir().disabled).toBe(true);
    lectura.gramos = 1500;
    await avanzar(300);
    expect(document.querySelector('.total').textContent).toContain('90,00');
    boton('Confirmar e imprimir').click();
    await avanzar(0);
    expect(registrar.mock.calls[1][0]).toMatchObject({ gramos: 1500, precio_kg: 60 });
});

it('recupera la solicitud perdida con el mismo UUID y los valores originales', async () => {
    registrar.mockRejectedValueOnce(new TypeError('Sin conexión'));
    boton('Carne de res').click();
    await nextTick();
    imprimir().click();
    await avanzar(0);
    expect(acciones).toHaveLength(0);
    app.unmount();
    lectura.gramos = 0;
    await montar();
    boton('Recuperar solicitud').click();
    await avanzar(0);
    expect(registrar.mock.calls[1][0]).toEqual(registrar.mock.calls[0][0]);
    expect(impresiones).toHaveLength(1);
});

it('recupera el folio desde el historial si falla la primera solicitud de impresión', async () => {
    const procesar = fetch.getMockImplementation();
    let fallo = true;
    fetch.mockImplementation((url, opts) => {
        if (url.endsWith('/imprimir') && fallo) {
            fallo = false;
            throw new TypeError('Sin conexión');
        }
        if (url.startsWith('/api/pesajes/980003?')) return respuesta({ ...bolsa, eventos: [] });
        return procesar(url, opts);
    });
    boton('Carne de res').click();
    await nextTick();
    imprimir().click();
    await avanzar(0);
    expect(impresiones).toHaveLength(0);
    expect(document.body.textContent).toContain('Folio 980003 guardado');
    boton('Folio 980003').click();
    await avanzar(0);
    document.querySelector('.ui-modal .acciones button').click();
    await avanzar(0);
    expect(registrar).toHaveBeenCalledTimes(1);
    expect(impresiones).toHaveLength(1);
    expect(acciones[0][0]).toBe('/api/pesajes/980003/imprimir');
});

it('reimprime desde historial con el motivo y el peso originales del folio', async () => {
    boton('Carne de res').click();
    await nextTick();
    imprimir().click();
    await avanzar(0);
    lectura.gramos = 1900;
    await avanzar(300);
    boton('Folio 980003').click();
    await avanzar(0);
    boton('Reimprimir').click();
    await nextTick();
    const motivo = document.querySelector('#motivo');
    expect(boton('Reimprimir etiqueta').disabled).toBe(true);
    motivo.value = 'Se acabó el papel';
    motivo.dispatchEvent(new Event('input', { bubbles: true }));
    await nextTick();
    boton('Reimprimir etiqueta').click();
    await avanzar(0);
    expect(registrar).toHaveBeenCalledTimes(1);
    expect(acciones[1]).toEqual(['/api/pesajes/980003/reimprimir', { motivo: motivo.value, sucursal_id: 1 }]);
    expect(impresiones[1].querySelector('text').getAttribute('x')).toBe('23');
    expect(impresiones[1].outerHTML).toBe(impresiones[0].outerHTML);
});
