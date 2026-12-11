import { reactive } from 'vue';

// Confirmación única del sistema (Fase 2): una sola instancia <ConfirmDialog />
// montada en el layout resuelve la promesa que devuelve `confirmar()`.
export const estadoConfirmacion = reactive({
    open: false,
    titulo: 'Confirmar',
    mensaje: '',
    textoConfirmar: 'Aceptar',
    textoCancelar: 'Cancelar',
    tono: 'danger', // danger|primary
});

let resolverActual = null;

export function confirmar(opciones = {}) {
    // Si queda una confirmación pendiente, se resuelve con false antes de abrir la nueva.
    if (resolverActual) {
        resolverActual(false);
        resolverActual = null;
    }
    Object.assign(estadoConfirmacion, {
        titulo: opciones.titulo ?? 'Confirmar',
        mensaje: opciones.mensaje ?? '',
        textoConfirmar: opciones.textoConfirmar ?? 'Aceptar',
        textoCancelar: opciones.textoCancelar ?? 'Cancelar',
        tono: opciones.tono ?? 'danger',
    });
    estadoConfirmacion.open = true;
    return new Promise((resolve) => { resolverActual = resolve; });
}

export function resolverConfirmacion(valor) {
    estadoConfirmacion.open = false;
    resolverActual?.(valor);
    resolverActual = null;
}

export function useConfirm() {
    return { confirmar, estado: estadoConfirmacion, resolver: resolverConfirmacion };
}
