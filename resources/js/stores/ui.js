import { defineStore } from 'pinia';
import { ref } from 'vue';

export const useUiStore = defineStore('ui', () => {
    const toasts = ref([]);

    function mostrar(mensaje, tipo = 'success', timeout = 4200) {
        const id = Date.now() + Math.random().toString(36).slice(2, 7);
        toasts.value.push({ id, mensaje, tipo });
        setTimeout(() => {
            toasts.value = toasts.value.filter((t) => t.id !== id);
        }, timeout);
        return id;
    }

    function cerrar(id) {
        toasts.value = toasts.value.filter((t) => t.id !== id);
    }

    const success = (m) => mostrar(m, 'success');
    const error = (m) => mostrar(m, 'error');
    const warning = (m) => mostrar(m, 'warning');

    return { toasts, mostrar, cerrar, success, error, warning };
});
