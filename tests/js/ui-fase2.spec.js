import { createPinia } from 'pinia';
import { createApp, h, nextTick, ref } from 'vue';
import { afterEach, describe, expect, it, vi } from 'vitest';
import CantidadModal from '../../resources/js/Components/pos/CantidadModal.vue';
import AppCombobox from '../../resources/js/Components/ui/AppCombobox.vue';
import AppInput from '../../resources/js/Components/ui/AppInput.vue';
import AppModal from '../../resources/js/Components/ui/AppModal.vue';
import AppPagination from '../../resources/js/Components/ui/AppPagination.vue';
import AppTable from '../../resources/js/Components/ui/AppTable.vue';
import ConfirmDialog from '../../resources/js/Components/ui/ConfirmDialog.vue';
import { confirmar } from '../../resources/js/lib/useConfirm';
import { usePosStore } from '../../resources/js/stores/pos';

const montados = [];

function montar(componente, props = {}, slots = {}) {
    const contenedor = document.createElement('div');
    document.body.appendChild(contenedor);
    const app = createApp({ render: () => h(componente, props, slots) });
    app.mount(contenedor);
    montados.push(app);
    return contenedor;
}

afterEach(() => {
    while (montados.length) montados.pop().unmount();
    document.body.innerHTML = '';
    vi.useRealTimers();
});

describe('AppInput', () => {
    it('aplica id y keydown una sola vez (sin duplicar attrs en el contenedor)', async () => {
        let veces = 0;
        montar(AppInput, {
            id: 'buscarProducto',
            onKeydown: () => { veces += 1; },
        });
        await nextTick();

        const inputs = document.querySelectorAll('#buscarProducto');
        expect(inputs.length).toBe(1);
        expect(inputs[0].tagName).toBe('INPUT');

        inputs[0].dispatchEvent(new KeyboardEvent('keydown', { key: 'Enter', bubbles: true }));
        expect(veces).toBe(1);
    });

    it('el @input del padre lee el valor NUEVO (modelo primero)', async () => {
        const valor = ref('1');
        const vistos = [];
        const contenedor = document.createElement('div');
        document.body.appendChild(contenedor);
        const app = createApp({
            render: () => h(AppInput, {
                modelValue: valor.value,
                'onUpdate:modelValue': (v) => { valor.value = v; },
                onInput: () => { vistos.push(valor.value); },
            }),
        });
        app.mount(contenedor);
        montados.push(app);
        await nextTick();

        const input = contenedor.querySelector('input');
        input.value = '5';
        input.dispatchEvent(new InputEvent('input', { bubbles: true }));
        await nextTick();

        expect(valor.value).toBe('5');
        expect(vistos).toEqual(['5']);
    });
});

describe('CantidadModal', () => {
    it('usa el importe nuevo (10) para calcular el precio por kg', async () => {
        const pinia = createPinia();
        const pos = usePosStore(pinia);
        pos.productoPendiente = { descripcion: 'Queso granel', tipo_venta: 'granel' };
        pos.precioPendiente = 1;
        pos.aceptarCantidad = vi.fn();

        const abierto = ref(false);
        const contenedor = document.createElement('div');
        document.body.appendChild(contenedor);
        const app = createApp({ render: () => h(CantidadModal, { modelValue: abierto.value }) });
        app.use(pinia);
        app.mount(contenedor);
        montados.push(app);

        abierto.value = true;
        await nextTick();
        await nextTick();

        const inputs = [...document.querySelectorAll('.ui-modal input[type="number"]')];
        const importe = inputs[inputs.length - 1];
        importe.value = '10';
        importe.dispatchEvent(new InputEvent('input', { bubbles: true }));
        await nextTick();

        expect(document.querySelector('.precio')?.textContent).toContain('10,00');

        const aceptar = [...document.querySelectorAll('.ui-modal button')].find((b) => b.textContent.includes('Aceptar'));
        aceptar?.click();
        await nextTick();
        expect(pos.aceptarCantidad).toHaveBeenCalledWith(1, 10);
    });
});

describe('AppCombobox', () => {
    it('aplica el id solo al input (inheritAttrs:false)', async () => {
        montar(AppCombobox, { id: 'buscarProducto', options: [] });
        await nextTick();
        const inputs = document.querySelectorAll('#buscarProducto');
        expect(inputs.length).toBe(1);
        expect(inputs[0].tagName).toBe('INPUT');
    });

    it('en modo remoto, Enter sin marcar opción emite submit-query; con ↓/Enter elige', async () => {
        const enviados = [];
        const elegidos = [];
        montar(AppCombobox, {
            options: [{ value: 'viejo', label: 'Resultado viejo' }],
            filter: false,
            'onSubmit-query': (q) => enviados.push(q),
            onSelect: (op) => elegidos.push(op.value),
        });
        await nextTick();

        const input = document.querySelector('input');
        input.value = '2000123012507';
        input.dispatchEvent(new InputEvent('input', { bubbles: true }));
        await nextTick();

        input.dispatchEvent(new KeyboardEvent('keydown', { key: 'Enter', bubbles: true }));
        await nextTick();
        expect(elegidos).toEqual([]);
        expect(enviados).toEqual(['2000123012507']);

        input.dispatchEvent(new KeyboardEvent('keydown', { key: 'ArrowDown', bubbles: true }));
        await nextTick();
        input.dispatchEvent(new KeyboardEvent('keydown', { key: 'Enter', bubbles: true }));
        await nextTick();
        expect(elegidos).toEqual(['viejo']);
    });

    it('no se abre al enfocar; se abre al escribir y se cierra al perder el foco', async () => {
        vi.useFakeTimers();
        montar(AppCombobox, {
            options: [{ value: 'uno', label: 'Uno' }, { value: 'dos', label: 'Dos' }],
            placeholder: 'Buscar…',
        });
        await nextTick();

        const input = document.querySelector('input');
        input.dispatchEvent(new FocusEvent('focus', { bubbles: true }));
        await nextTick();
        expect(document.querySelector('[role="listbox"]')).toBeNull();

        input.value = 'u';
        input.dispatchEvent(new InputEvent('input', { bubbles: true }));
        await nextTick();
        expect(document.querySelector('[role="listbox"]')).not.toBeNull();

        input.dispatchEvent(new FocusEvent('blur', { bubbles: true }));
        vi.advanceTimersByTime(300);
        await nextTick();
        expect(document.querySelector('[role="listbox"]')).toBeNull();
    });

    it('sin filtro local emite la consulta para búsqueda remota', async () => {
        const consultas = [];
        montar(AppCombobox, {
            options: [],
            filter: false,
            'onUpdate:query': (q) => consultas.push(q),
        });
        await nextTick();

        const input = document.querySelector('input');
        input.value = 'coca';
        input.dispatchEvent(new InputEvent('input', { bubbles: true }));
        await nextTick();
        expect(consultas).toEqual(['coca']);
    });
});

describe('AppModal', () => {
    it('Escape cierra y el foco inicial entra al contenido', async () => {
        const emisiones = [];
        montar(AppModal, {
            modelValue: true,
            title: 'Demo',
            'onUpdate:modelValue': (v) => emisiones.push(v),
        }, {
            default: () => h('button', { type: 'button' }, 'Dentro'),
        });
        await nextTick();
        await nextTick();

        expect(document.body.textContent).toContain('Demo');
        expect(document.body.textContent).toContain('Dentro');

        document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }));
        await nextTick();
        expect(emisiones).toContain(false);
    });

    it('restaura el scroll con cierres en orden inverso (A y luego B)', async () => {
        const crear = (titulo) => {
            const contenedor = document.createElement('div');
            document.body.appendChild(contenedor);
            const app = createApp({ render: () => h(AppModal, { modelValue: true, title: titulo }) });
            app.mount(contenedor);
            return app;
        };
        const a = crear('A');
        const b = crear('B');
        await nextTick();
        await nextTick();
        expect(document.body.style.overflow).toBe('hidden');

        a.unmount();
        await nextTick();
        expect(document.body.style.overflow).toBe('hidden');

        b.unmount();
        await nextTick();
        expect(document.body.style.overflow).toBe('');
    });

    it('con dos modales abiertos, Escape cierra solo el de arriba', async () => {
        const abajo = [];
        const arriba = [];
        montar(AppModal, {
            modelValue: true,
            title: 'Abajo',
            'onUpdate:modelValue': (v) => abajo.push(v),
        });
        montar(AppModal, {
            modelValue: true,
            title: 'Arriba',
            'onUpdate:modelValue': (v) => arriba.push(v),
        });
        await nextTick();
        await nextTick();

        document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }));
        await nextTick();

        expect(arriba).toContain(false);
        expect(abajo).not.toContain(false);
    });
});

describe('AppPagination', () => {
    it('traduce Anterior/Siguiente y decodifica entidades de Laravel', async () => {
        montar(AppPagination, {
            from: 1,
            to: 10,
            total: 30,
            links: [
                { url: null, label: '&laquo; Previous' },
                { url: '/?page=1', label: '1', active: true },
                { url: '/?page=2', label: '2' },
                { url: '/?page=2', label: 'Next &raquo;' },
            ],
        });
        await nextTick();

        const texto = document.body.textContent;
        expect(texto).toContain('Anterior');
        expect(texto).toContain('Siguiente');
        expect(texto).not.toContain('&laquo;');
        expect(texto).not.toContain('&raquo;');
    });

    it('pinta la página actual (active, sin url) como activa y no deshabilitada', async () => {
        montar(AppPagination, {
            from: 1,
            to: 10,
            total: 30,
            links: [
                { url: null, label: 'Anterior' },
                { url: null, label: '1', active: true },
                { url: '/?page=2', label: 'Siguiente' },
            ],
        });
        await nextTick();

        const actual = [...document.querySelectorAll('.ui-pager__btn')].find((b) => b.textContent.trim() === '1');
        expect(actual).toBeTruthy();
        expect(actual.classList.contains('ui-pager__btn--active')).toBe(true);
        expect(actual.classList.contains('ui-pager__btn--disabled')).toBe(false);
        expect(actual.getAttribute('aria-current')).toBe('page');
    });
});

describe('useConfirm', () => {
    it('resuelve true con Aceptar y false con Cancelar', async () => {
        montar(ConfirmDialog);
        await nextTick();

        const promesaAcepta = confirmar({ mensaje: '¿Seguro?', textoConfirmar: 'Sí, aceptar' });
        await nextTick();
        await nextTick();
        expect(document.body.textContent).toContain('¿Seguro?');
        const btnAceptar = [...document.querySelectorAll('button')].find((b) => b.textContent.trim() === 'Sí, aceptar');
        btnAceptar?.click();
        await expect(promesaAcepta).resolves.toBe(true);

        const promesaCancela = confirmar({ mensaje: '¿Otra vez?' });
        await nextTick();
        await nextTick();
        const btnCancelar = [...document.querySelectorAll('button')].find((b) => b.textContent.trim() === 'Cancelar');
        btnCancelar?.click();
        await expect(promesaCancela).resolves.toBe(false);
    });

    it('una segunda confirmación resuelve la primera con false', async () => {
        montar(ConfirmDialog);
        await nextTick();

        const primera = confirmar({ mensaje: 'Primera' });
        const segunda = confirmar({ mensaje: 'Segunda' });
        await nextTick();
        await nextTick();

        await expect(primera).resolves.toBe(false);
        expect(document.body.textContent).toContain('Segunda');

        const btnCancelar = [...document.querySelectorAll('button')].find((b) => b.textContent.trim() === 'Cancelar');
        btnCancelar?.click();
        await expect(segunda).resolves.toBe(false);
    });
});

describe('AppTable', () => {
    it('muestra el estado vacío integrado', async () => {
        montar(AppTable, {
            columns: [{ key: 'nombre', label: 'Nombre' }],
            rows: [],
            emptyTitle: 'Sin ventas hoy',
            emptyHint: 'Cuando vendas, aparecerán aquí',
        });
        await nextTick();
        expect(document.body.textContent).toContain('Sin ventas hoy');
        expect(document.body.textContent).toContain('Cuando vendas, aparecerán aquí');
    });
});
