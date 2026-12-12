import { router } from '@inertiajs/vue3';
import { onBeforeUnmount, onMounted } from 'vue';

// El sondeo de peso continúa sin interacción y no debe extender el turno del usuario.
export function useInactividad() {
    const eventos = ['mousemove', 'mousedown', 'keydown', 'touchstart', 'scroll', 'click'];
    let temporizador;
    function reiniciar() {
        clearTimeout(temporizador);
        temporizador = setTimeout(() => router.post('/logout'), 30 * 60 * 1000);
    }
    onMounted(() => {
        eventos.forEach(ev => window.addEventListener(ev, reiniciar, { passive: true }));
        reiniciar();
    });
    onBeforeUnmount(() => {
        clearTimeout(temporizador);
        eventos.forEach(ev => window.removeEventListener(ev, reiniciar));
    });
}
