// Invoca un listener recibido por attrs (puede ser función o arreglo de funciones).
// Se usa en los controles del kit para garantizar que el v-model interno se
// actualice ANTES de ejecutar el @input/@change del padre.
export function invocarHandler(handler, evento) {
    if (Array.isArray(handler)) {
        handler.forEach((h) => { if (typeof h === 'function') h(evento); });
        return;
    }
    if (typeof handler === 'function') handler(evento);
}
