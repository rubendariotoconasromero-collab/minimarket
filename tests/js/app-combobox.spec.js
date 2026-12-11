import { createApp, h, nextTick, ref } from 'vue';
import { afterEach, describe, expect, it, vi } from 'vitest';
import AppCombobox from '../../resources/js/Components/ui/AppCombobox.vue';
import AppModal from '../../resources/js/Components/ui/AppModal.vue';

const montados = [];

function montar(componente, props = {}, slots = {}) {
    const contenedor = document.createElement('div');
    document.body.appendChild(contenedor);
    const app = createApp({ render: () => h(componente, props, slots) });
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

describe('AppCombobox live search', () => {
    it('busca con debounce, elige con teclado y no reabre la lista', async () => {
        vi.useFakeTimers();
        const elegidos = [];
        const buscar = vi.fn(async () => [{ id: 7, label: 'Producto siete' }]);
        montar(AppCombobox, {
            search: buscar,
            debounce: 220,
            onSelect: (op) => elegidos.push(op.id),
        });
        await nextTick();

        const input = document.querySelector('input');
        escribir(input, 'pro');
        await nextTick();
        expect(document.querySelector('[role="listbox"]')).not.toBeNull();
        expect(document.body.textContent).toContain('Buscando');

        await vi.advanceTimersByTimeAsync(220);
        await nextTick();
        expect(buscar).toHaveBeenCalledWith('pro');
        expect(document.querySelectorAll('[role="option"]')).toHaveLength(1);

        input.dispatchEvent(new KeyboardEvent('keydown', { key: 'ArrowDown', bubbles: true }));
        input.dispatchEvent(new KeyboardEvent('keydown', { key: 'Enter', bubbles: true }));
        await nextTick();
        await nextTick();

        expect(elegidos).toEqual([7]);
        expect(document.querySelector('[role="listbox"]')).toBeNull();
        expect(input.value).toBe('');
        expect(document.activeElement).toBe(input);

        await vi.advanceTimersByTimeAsync(500);
        await nextTick();
        expect(document.querySelector('[role="listbox"]')).toBeNull();
    });

    it('al abrir no hay opción resaltada y ↓ + Enter elige la primera', async () => {
        const elegidos = [];
        montar(AppCombobox, {
            options: [{ value: 'uno', label: 'Uno' }, { value: 'dos', label: 'Dos' }],
            onSelect: (op) => elegidos.push(op.value),
        });
        await nextTick();

        const input = document.querySelector('input');
        escribir(input, 'o');
        await nextTick();
        expect(document.querySelectorAll('[role="option"]')).toHaveLength(2);
        expect(document.querySelector('[role="option"][aria-selected="true"]')).toBeNull();
        expect(input.getAttribute('aria-activedescendant')).toBeNull();

        input.dispatchEvent(new KeyboardEvent('keydown', { key: 'ArrowDown', bubbles: true }));
        input.dispatchEvent(new KeyboardEvent('keydown', { key: 'Enter', bubbles: true }));
        await nextTick();

        expect(elegidos).toEqual(['uno']);
    });

    it('dos ↓ + Enter eligen la segunda opción', async () => {
        const elegidos = [];
        montar(AppCombobox, {
            options: [{ value: 'uno', label: 'Uno' }, { value: 'dos', label: 'Dos' }],
            onSelect: (op) => elegidos.push(op.value),
        });
        await nextTick();

        const input = document.querySelector('input');
        escribir(input, 'o');
        await nextTick();

        input.dispatchEvent(new KeyboardEvent('keydown', { key: 'ArrowDown', bubbles: true }));
        input.dispatchEvent(new KeyboardEvent('keydown', { key: 'ArrowDown', bubbles: true }));
        input.dispatchEvent(new KeyboardEvent('keydown', { key: 'Enter', bubbles: true }));
        await nextTick();

        expect(elegidos).toEqual(['dos']);
    });

    it('cierra con clic afuera', async () => {
        montar(AppCombobox, {
            options: [{ value: 'uno', label: 'Uno' }],
        });
        await nextTick();

        const input = document.querySelector('input');
        escribir(input, 'u');
        await nextTick();
        expect(document.querySelector('[role="listbox"]')).not.toBeNull();

        document.body.dispatchEvent(new Event('pointerdown', { bubbles: true }));
        await nextTick();
        expect(document.querySelector('[role="listbox"]')).toBeNull();
    });

    it('Escape dentro de AppModal cierra solo la lista; el segundo cierra el modal', async () => {
        const abierto = ref(true);
        const contenedor = document.createElement('div');
        document.body.appendChild(contenedor);
        const app = createApp({
            setup() {
                return () => h(AppModal, {
                    modelValue: abierto.value,
                    'onUpdate:modelValue': (v) => { abierto.value = v; },
                }, {
                    default: () => h(AppCombobox, {
                        options: [{ value: 'uno', label: 'Uno' }],
                    }),
                });
            },
        });
        app.mount(contenedor);
        montados.push(app);
        await nextTick();
        await nextTick();

        const input = document.querySelector('.ui-modal input');
        escribir(input, 'u');
        await nextTick();
        expect(document.querySelector('[role="listbox"]')).not.toBeNull();

        input.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }));
        await nextTick();
        expect(document.querySelector('[role="listbox"]')).toBeNull();
        expect(document.querySelector('.ui-modal')).not.toBeNull();

        input.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }));
        await nextTick();
        await nextTick();
        expect(document.querySelector('.ui-modal')).toBeNull();
    });

    it('Enter inmediato cancela el debounce y el efecto ocurre una sola vez', async () => {
        vi.useFakeTimers();
        let efecto = 0;
        const buscar = vi.fn(async () => {
            efecto += 1;
            return [{ id: 1, label: 'Producto' }];
        });
        const enviar = vi.fn(async () => {
            efecto += 1;
            await new Promise((resolve) => setTimeout(resolve, 300));
        });
        montar(AppCombobox, {
            search: buscar,
            'onSubmit-query': enviar,
        });
        await nextTick();

        const input = document.querySelector('input');
        escribir(input, '2000123012507');
        input.dispatchEvent(new KeyboardEvent('keydown', { key: 'Enter', bubbles: true }));
        await nextTick();

        expect(enviar).toHaveBeenCalledTimes(1);
        expect(buscar).not.toHaveBeenCalled();
        expect(efecto).toBe(1);
        expect(document.querySelector('[role="listbox"]')).toBeNull();

        await vi.advanceTimersByTimeAsync(600);
        await nextTick();
        expect(efecto).toBe(1);
        expect(document.querySelector('[role="listbox"]')).toBeNull();
    });

    it('Enter sin opción marcada emite submit-query y no elige', async () => {
        vi.useFakeTimers();
        const enviados = [];
        const elegidos = [];
        montar(AppCombobox, {
            search: async () => [{ id: 1, label: 'Uno' }],
            'onSubmit-query': (q) => enviados.push(q),
            onSelect: (op) => elegidos.push(op.id),
        });
        await nextTick();

        const input = document.querySelector('input');
        escribir(input, 'uno');
        await vi.advanceTimersByTimeAsync(220);
        await nextTick();

        input.dispatchEvent(new KeyboardEvent('keydown', { key: 'Enter', bubbles: true }));
        await nextTick();

        expect(enviados).toEqual(['uno']);
        expect(elegidos).toEqual([]);
    });

    it('en remoto, clearOnSelect=false deja escrito el nombre elegido', async () => {
        vi.useFakeTimers();
        montar(AppCombobox, {
            search: async () => [{ id: 1, label: 'Arroz 1 kg' }],
            clearOnSelect: false,
        });
        await nextTick();

        const input = document.querySelector('input');
        escribir(input, 'arr');
        await vi.advanceTimersByTimeAsync(220);
        await nextTick();

        input.dispatchEvent(new KeyboardEvent('keydown', { key: 'ArrowDown', bubbles: true }));
        input.dispatchEvent(new KeyboardEvent('keydown', { key: 'Enter', bubbles: true }));
        await nextTick();
        await nextTick();

        expect(input.value).toBe('Arroz 1 kg');
        expect(document.querySelector('[role="listbox"]')).toBeNull();
    });

    it('mostrarResultados abre la lista sin volver a buscar', async () => {
        const buscar = vi.fn(async () => []);
        const contenedor = document.createElement('div');
        document.body.appendChild(contenedor);
        const app = createApp(AppCombobox, { search: buscar });
        const vm = app.mount(contenedor);
        montados.push(app);
        await nextTick();

        vm.mostrarResultados('a', [{ id: 1, label: 'Arroz' }, { id: 2, label: 'Aceite' }]);
        await nextTick();

        expect(buscar).not.toHaveBeenCalled();
        expect(document.querySelector('input').value).toBe('a');
        expect(document.querySelectorAll('[role="option"]')).toHaveLength(2);
        expect(document.querySelector('[role="option"][aria-selected="true"]')).toBeNull();
    });

    it('clearOnSelect=false conserva el texto elegido', async () => {
        const elegidos = [];
        montar(AppCombobox, {
            options: [{ value: 'uno', label: 'Uno' }],
            clearOnSelect: false,
            onSelect: (op) => elegidos.push(op.value),
        });
        await nextTick();

        const input = document.querySelector('input');
        escribir(input, 'u');
        await nextTick();
        document.querySelector('[role="option"]').dispatchEvent(new Event('mousedown', { bubbles: true }));
        await nextTick();

        expect(elegidos).toEqual(['uno']);
        expect(input.value).toBe('Uno');
        expect(document.querySelector('[role="listbox"]')).toBeNull();
    });
});
