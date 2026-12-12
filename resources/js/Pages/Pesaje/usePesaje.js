import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { apiPost, money } from '../../lib/api';
import { escucharPeso } from '../../lib/balanza';
import { imprimirEtiqueta, kilos } from '../../lib/etiquetaPesaje';
import { uuid } from '../../lib/uuid';

export function usePesaje({ sucursal, usuario, negocio, habilitada, perfil }) {
    const producto = ref(null);
    const peso = ref({ estado: habilitada ? 'Conectando…' : 'Balanza desactivada' });
    const ocupado = ref(false);
    const aviso = ref('');
    const cambio = ref('');
    const ultimo = ref(null);
    const esperaCero = ref(false);
    const pendiente = ref(null);
    const clave = 'mm_pesaje_' + sucursal + '_' + usuario;
    const bloqueo = 'mm_cero_' + sucursal;
    let detener;
    let activa = true;

    function sincronizar() {
        esperaCero.value = !!localStorage.getItem(bloqueo);
        pendiente.value = JSON.parse(localStorage.getItem(clave) || 'null');
    }

    onMounted(() => {
        sincronizar();
        window.addEventListener('storage', sincronizar);
        if (!habilitada) return;
        detener = escucharPeso(null, lectura => {
            peso.value = lectura;
            if (lectura.ceroEstable && esperaCero.value && !ocupado.value) {
                localStorage.removeItem(bloqueo);
                esperaCero.value = false;
                producto.value = null;
            }
        }, { sucursalId: sucursal });
    });
    onBeforeUnmount(() => {
        activa = false;
        detener?.();
        window.removeEventListener('storage', sincronizar);
    });

    const importe = computed(() => {
        if (!producto.value || !(peso.value.gramos > 0)) return 0;
        const centavos = Math.round(producto.value.precio_kg * 100);
        return Math.round(centavos * peso.value.gramos / 1000) / 100;
    });
    const bloqueado = computed(() => ocupado.value || esperaCero.value || !!pendiente.value);
    const listo = computed(() => !bloqueado.value && importe.value > 0 && peso.value.vence > Date.now());

    function seleccionar(p) {
        if (bloqueado.value) return;
        cambio.value = aviso.value = '';
        producto.value = p;
    }

    async function emitir() {
        if (ocupado.value) return;
        sincronizar();
        if (!pendiente.value) {
            if (!listo.value || !(peso.value.vence > Date.now())) return;
            const datos = {
                sucursal_id: sucursal, producto_id: producto.value.id, gramos: peso.value.gramos,
                precio_kg: producto.value.precio_kg, client_uuid: uuid(),
            };
            // Guardar antes del POST para recuperar el mismo folio incluso tras recargar.
            localStorage.setItem(clave, JSON.stringify(datos));
            pendiente.value = datos;
        }
        ocupado.value = true;
        aviso.value = cambio.value = '';
        let emitido;
        try {
            emitido = await apiPost('/api/pesajes', pendiente.value, { signal: AbortSignal.timeout?.(15000) });
            localStorage.setItem(bloqueo, emitido.codigo);
            esperaCero.value = true;
            ultimo.value = emitido;
            localStorage.removeItem(clave);
            pendiente.value = null;
            if (!activa) return;
            if (emitido.estado !== 'pendiente') {
                aviso.value = 'Este folio ya está ' + emitido.estado + '.';
                return;
            }
            const original = await apiPost('/api/pesajes/' + emitido.codigo + '/imprimir', { sucursal_id: sucursal },
                { signal: AbortSignal.timeout?.(15000) });
            if (activa) imprimirEtiqueta(original, negocio, perfil.value);
        } catch (e) {
            if (emitido) {
                aviso.value = 'Folio ' + emitido.codigo + ' guardado. Revisa su impresión en Historial.';
            } else if (e.status === 409 || e.status === 422) {
                localStorage.removeItem(clave);
                pendiente.value = null;
                if (e.status === 409 && e.data?.gramos != null && e.data?.precio_kg != null) {
                    if (producto.value) producto.value = { ...producto.value, precio_kg: e.data.precio_kg };
                    cambio.value = 'Lectura actualizada a ' + kilos(e.data.gramos) + ' y ' + money(e.data.precio_kg) + '/kg. Revisa el importe.';
                    peso.value = { estado: 'Verificando peso…' };
                } else {
                    aviso.value = Object.values(e.data?.errors ?? {})[0]?.[0] || e.message;
                }
            } else {
                aviso.value = e.status === 401 || e.status === 419
                    ? 'Sesión vencida. Vuelve a iniciar sesión para recuperar la solicitud.'
                    : 'No se pudo confirmar la emisión. Reintenta con la misma solicitud.';
            }
        } finally {
            ocupado.value = false;
        }
    }

    return { producto, peso, ocupado, aviso, cambio, ultimo, esperaCero, pendiente, importe, bloqueado, listo, seleccionar, emitir };
}
