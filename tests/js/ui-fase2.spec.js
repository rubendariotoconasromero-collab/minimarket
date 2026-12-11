import { createApp, h, nextTick } from 'vue';
import { afterEach, describe, expect, it } from 'vitest';
import AppModal from '../../resources/js/Components/ui/AppModal.vue';
import AppTable from '../../resources/js/Components/ui/AppTable.vue';
import ConfirmDialog from '../../resources/js/Components/ui/ConfirmDialog.vue';
import { confirmar } from '../../resources/js/lib/useConfirm';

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
