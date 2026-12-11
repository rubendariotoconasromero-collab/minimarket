<script>
import AppLayout from '../../Layouts/AppLayout.vue';
export default { layout: AppLayout };
</script>

<script setup>
import { onMounted, ref } from 'vue';
import { CloudUpload, RefreshCw, Trash2 } from 'lucide-vue-next';
import AppBadge from '../../Components/ui/AppBadge.vue';
import AppButton from '../../Components/ui/AppButton.vue';
import AppTable from '../../Components/ui/AppTable.vue';
import PageHeader from '../../Components/ui/PageHeader.vue';
import { money } from '../../lib/api';
import { LocalDB } from '../../lib/db';
import { useConfirm } from '../../lib/useConfirm';
import { usePosStore } from '../../stores/pos';

const pos = usePosStore();
const { confirmar } = useConfirm();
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
    const ok = await confirmar({
        titulo: 'Descartar venta pendiente',
        mensaje: '¿Descartar esta venta pendiente? Se eliminará de la cola local y NO se registrará.',
        textoConfirmar: 'Sí, descartar',
        tono: 'danger',
    });
    if (!ok) return;
    await LocalDB.borrarPendiente(id);
    mensaje.value = 'Venta descartada de la cola.';
    await cargar();
}

onMounted(cargar);

const columnas = [
    { key: 'guardada', label: 'Guardada' }, { key: 'metodo', label: 'Método' },
    { key: 'items', label: 'Ítems', align: 'right' }, { key: 'cliente', label: 'Cliente' },
    { key: 'total', label: 'Total aprox.', align: 'right' }, { key: 'error', label: 'Error de sincronización' },
    { key: 'acciones', label: 'Acciones', align: 'right' },
];
</script>

<template>
    <div>
        <PageHeader
            title="Cola offline"
            subtitle="Ventas guardadas sin conexión en este equipo, pendientes de sincronización"
            :icon="CloudUpload"
        >
            <template #actions>
                <AppButton variant="success" :icon="CloudUpload" @click="sincronizar">Sincronizar ahora</AppButton>
                <AppButton variant="secondary" :icon="RefreshCw" @click="cargar">Actualizar</AppButton>
            </template>
        </PageHeader>

        <p v-if="mensaje" class="mensaje">{{ mensaje }}</p>

        <section class="card">
            <AppTable :columns="columnas" :rows="pendientes" empty-title="No hay ventas pendientes en este equipo">
                <template #cell-guardada="{ row }">
                    {{ new Date(row.creado).toLocaleString('es-BO') }}<br>
                    <span class="muted text-xs">{{ row.payload?.client_uuid || '' }}</span>
                </template>
                <template #cell-metodo="{ row }">{{ row.payload?.metodo_pago || '—' }}</template>
                <template #cell-items="{ row }"><span class="num">{{ row.payload?.items?.length ?? 0 }}</span></template>
                <template #cell-cliente="{ row }">{{ row.payload?.cliente_id ? ('#' + row.payload.cliente_id) : 'Público General' }}</template>
                <template #cell-total="{ row }"><b class="num">{{ money(totalPayload(row.payload)) }}</b></template>
                <template #cell-error="{ row }">
                    <AppBadge v-if="row.error" tone="danger">{{ row.error }}</AppBadge>
                    <span v-else class="muted">—</span>
                </template>
                <template #cell-acciones="{ row }">
                    <AppButton variant="danger" size="sm" :icon="Trash2" @click="descartar(row.id)">Descartar</AppButton>
                </template>
            </AppTable>
        </section>

        <p class="nota">
            Nota: la cola vive en el navegador de cada caja (IndexedDB). Esta vista revisa la cola de <b>este</b> equipo.
            Si una venta falla al sincronizar (p. ej. por stock), queda aquí con el motivo para que la revises o descartes.
        </p>
    </div>
</template>

<style scoped>
.card { background: var(--surface); border: 1px solid var(--line); border-radius: var(--radius-lg); padding: 14px; box-shadow: var(--shadow-sm); }
.mensaje { margin: 0 0 12px; padding: 10px 12px; border-radius: 10px; background: var(--info-soft); color: var(--info); font-size: 13px; font-weight: 600; }
.nota { margin-top: 12px; max-width: 780px; font-size: 12.5px; color: var(--muted); }
.muted { color: var(--muted); }
.text-xs { font-size: 12px; }
.num { font-variant-numeric: tabular-nums; }
</style>
