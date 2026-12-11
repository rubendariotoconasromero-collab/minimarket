<script>
import AppLayout from '../../Layouts/AppLayout.vue';
export default { layout: AppLayout };
</script>

<script setup>
import { onMounted, ref } from 'vue';
import { money } from '../../lib/api';
import { LocalDB } from '../../lib/db';
import { usePosStore } from '../../stores/pos';

const pos = usePosStore();
const pendientes = ref([]);
const mensaje = ref('');

async function cargar() {
    try { pendientes.value = await LocalDB.pendientes(); }
    catch (_) { pendientes.value = []; }
}

function totalPayload(p) {
    const items = p?.items ?? [];
    const subtotal = items.reduce((s, i) => s + Number(i.cantidad || 0) * Number(i.precio || 0) - Number(i.descuento || 0), 0);
    return Math.max(0, subtotal - Number(p?.descuento_global || 0));
}

async function sincronizar() {
    const r = await pos.sincronizarPendientes();
    if (r.ok) mensaje.value = `Sincronizadas ${r.ok} venta(s).`;
    else if (r.errores?.length) mensaje.value = 'Errores: ' + r.errores.join(' · ');
    else mensaje.value = 'Sin conexión o sin pendientes por sincronizar.';
    await cargar();
}

async function descartar(id) {
    if (!confirm('¿Descartar esta venta pendiente? Se eliminará de la cola local y NO se registrará.')) return;
    await LocalDB.borrarPendiente(id);
    mensaje.value = 'Venta descartada de la cola.';
    await cargar();
}

onMounted(cargar);
</script>

<template>
    <div>
        <div class="mb-5 rounded-2xl bg-gradient-to-r from-blue-800 via-blue-600 to-blue-500 p-5 text-white">
            <h1 class="text-xl font-bold uppercase tracking-wide">Cola Offline</h1>
            <p class="text-sm text-blue-100">Ventas guardadas sin conexión en este equipo, pendientes de sincronización</p>
        </div>

        <div class="mb-4 flex flex-wrap items-center gap-2">
            <button type="button" class="rounded-xl bg-emerald-600 px-4 py-2.5 text-sm font-bold text-white" @click="sincronizar">↥ Sincronizar Ahora</button>
            <button type="button" class="rounded-xl border border-slate-600 px-4 py-2.5 text-sm font-bold" @click="cargar">⟳ Actualizar</button>
            <span v-if="mensaje" class="text-sm text-slate-300">{{ mensaje }}</span>
        </div>

        <div class="overflow-x-auto rounded-2xl border border-slate-700 bg-white/15">
            <table class="w-full text-left text-sm">
                <thead>
                    <tr class="border-b border-slate-700 text-xs uppercase text-slate-400">
                        <th class="px-3 py-2">Guardada</th><th class="px-3 py-2">Método</th><th class="px-3 py-2">Ítems</th>
                        <th class="px-3 py-2">Cliente</th><th class="px-3 py-2">Total aprox.</th><th class="px-3 py-2">Error de sincronización</th><th class="px-3 py-2">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="reg in pendientes" :key="reg.id" class="border-b border-slate-700">
                        <td class="px-3 py-2">{{ new Date(reg.creado).toLocaleString('es-BO') }}<br><span class="text-xs text-slate-400">{{ reg.payload?.client_uuid || '' }}</span></td>
                        <td class="px-3 py-2">{{ reg.payload?.metodo_pago || '—' }}</td>
                        <td class="px-3 py-2">{{ reg.payload?.items?.length ?? 0 }}</td>
                        <td class="px-3 py-2">{{ reg.payload?.cliente_id ? ('#' + reg.payload.cliente_id) : 'Público General' }}</td>
                        <td class="px-3 py-2 font-bold">{{ money(totalPayload(reg.payload)) }}</td>
                        <td class="px-3 py-2 text-red-400">{{ reg.error || '—' }}</td>
                        <td class="whitespace-nowrap px-3 py-2">
                            <button type="button" class="rounded-lg bg-red-600 px-2 py-1 text-xs font-bold text-white" @click="descartar(reg.id)">Descartar</button>
                        </td>
                    </tr>
                    <tr v-if="!pendientes.length"><td colspan="7" class="px-3 py-8 text-center text-slate-400">No hay ventas pendientes en este equipo ✔</td></tr>
                </tbody>
            </table>
        </div>

        <p class="mt-3 max-w-3xl text-xs text-slate-400">
            Nota: la cola vive en el navegador de cada caja (IndexedDB). Esta vista revisa la cola de **este** equipo.
            Si una venta falla al sincronizar (p. ej. por stock), queda aquí con el motivo para que la revises o descartes.
        </p>
    </div>
</template>
