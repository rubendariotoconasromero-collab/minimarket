// Pila global de modales abiertos (compartida entre instancias de AppModal).
// El bloqueo y la restauración del scroll del body dependen SOLO de la pila:
// 0 -> 1 guarda el overflow previo y pone "hidden"; 1 -> 0 lo restaura,
// sin importar qué instancia abrió o cerró (clave con modales anidados).
export const pilaModales = [];
let overflowPrevio = '';
let bloqueado = false;

export function registrarApertura(instancia) {
    pilaModales.push(instancia);
    if (pilaModales.length === 1) {
        overflowPrevio = document.body.style.overflow;
        document.body.style.overflow = 'hidden';
        bloqueado = true;
    }
}

export function registrarCierre(instancia) {
    const idx = pilaModales.indexOf(instancia);
    if (idx >= 0) pilaModales.splice(idx, 1);
    if (pilaModales.length === 0 && bloqueado) {
        document.body.style.overflow = overflowPrevio;
        overflowPrevio = '';
        bloqueado = false;
    }
}
