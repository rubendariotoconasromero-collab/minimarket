import { createApp, h, nextTick } from 'vue';
import { afterEach, describe, expect, it, vi } from 'vitest';
import AppCombobox from '../../resources/js/Components/ui/AppCombobox.vue';
import { crearColaSecuencial } from '../../resources/js/lib/colaSecuencial';

const montados = [];

function montar(componente, props = {}) {
    const contenedor = document.createElement('div');
    document.body.appendChild(contenedor);
    const app = createApp({ render: () => h(componente, props) });
    app.mount(contenedor);
    montados.push(app);
    return contenedor;
}

function escribir(input, texto) {
    input.value = texto;
    input.dispatchEvent(new InputEvent('input', { bubbles: true }));
}

afterEach(() => {
    while (montados.length) montados.pop().unmount();
    document.body.innerHTML = '';
    vi.useRealTimers();
});

describe('fix lector rápido', () => {
    it('3 códigos seguidos se procesan en orden con clearOnSubmit y una cola de 300 ms', async () => {
        vi.useFakeTimers();
        const procesados = [];
        const encolar = crearColaSecuencial();
        const onSubmit = (texto) => {
            encolar(async () => {
                await new Promise((resolve) => setTimeout(resolve, 300));
                procesados.push(texto);
            });
        };
        montar(AppCombobox, {
            search: async () => [],
            clearOnSubmit: true,
            'onSubmit-query': onSubmit,
        });
        await nextTick();

        const input = document.querySelector('input');
        for (const codigo of ['775000000001', '775000000003', '775000000016']) {
            escribir(input, codigo);
            input.dispatchEvent(new KeyboardEvent('keydown', { key: 'Enter', bubbles: true }));
            await nextTick();
        }

        expect(input.value).toBe('');
        expect(document.querySelector('[role="listbox"]')).toBeNull();

        await vi.advanceTimersByTimeAsync(1000);
        expect(procesados).toEqual(['775000000001', '775000000003', '775000000016']);
    });

    it('un segundo Enter vacío no emite submit-query', async () => {
        vi.useFakeTimers();
        const enviados = [];
        montar(AppCombobox, {
            search: async () => [],
            clearOnSubmit: true,
            'onSubmit-query': (texto) => enviados.push(texto),
        });
        await nextTick();

        const input = document.querySelector('input');
        escribir(input, '775000000001');
        input.dispatchEvent(new KeyboardEvent('keydown', { key: 'Enter', bubbles: true }));
        await nextTick();
        input.dispatchEvent(new KeyboardEvent('keydown', { key: 'Enter', bubbles: true }));
        await nextTick();

        expect(enviados).toEqual(['775000000001']);
        expect(input.value).toBe('');
        expect(document.querySelector('[role="listbox"]')).toBeNull();
    });

    it('dos códigos seguidos en el patrón Compras/Ajustes se procesan en orden', async () => {
        vi.useFakeTimers();
        const procesados = [];
        const encolar = crearColaSecuencial();
        const onSubmit = (texto) => {
            encolar(async () => {
                await new Promise((resolve) => setTimeout(resolve, 300));
                procesados.push(texto);
            });
        };
        montar(AppCombobox, {
            search: async () => [],
            clearOnSubmit: true,
            'onSubmit-query': onSubmit,
        });
        await nextTick();

        const input = document.querySelector('input');
        for (const codigo of ['775000000001', '775000000003']) {
            escribir(input, codigo);
            input.dispatchEvent(new KeyboardEvent('keydown', { key: 'Enter', bubbles: true }));
            await nextTick();
        }

        expect(input.value).toBe('');
        await vi.advanceTimersByTimeAsync(700);
        expect(procesados).toEqual(['775000000001', '775000000003']);
    });
});
