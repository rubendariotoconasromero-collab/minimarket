<script>
import AppLayout from '../../Layouts/AppLayout.vue';
export default { layout: AppLayout };
</script>

<script setup>
import { Link, router, useForm } from '@inertiajs/vue3';
import { ArrowRightLeft, Check, Minus, Plus, Search, Trash2 } from 'lucide-vue-next';
import { computed, ref } from 'vue';
import AppBadge from '../../Components/ui/AppBadge.vue';
import AppButton from '../../Components/ui/AppButton.vue';
import AppCheckbox from '../../Components/ui/AppCheckbox.vue';
import AppField from '../../Components/ui/AppField.vue';
import AppInput from '../../Components/ui/AppInput.vue';
import AppModal from '../../Components/ui/AppModal.vue';
import AppSelect from '../../Components/ui/AppSelect.vue';
import AppTable from '../../Components/ui/AppTable.vue';
import AppTabs from '../../Components/ui/AppTabs.vue';
import PageHeader from '../../Components/ui/PageHeader.vue';
import StatusBadge from '../../Components/ui/StatusBadge.vue';
import { apiGet, buscarProductos } from '../../lib/api';
import { useConfirm } from '../../lib/useConfirm';

const props = defineProps({
    tab: { type: String, default: 'nuevo' },
    historial: { type: Array, required: true },
    destinos: { type: Array, default: () => [] },
    sucursalActualId: { type: Number, required: true },
});

const fmtCant = (n) => String(Number(n || 0));
const { confirmar } = useConfirm();

// Nuevo traslado
const form = useForm({
    sucursal_destino_id: '', enviar_ahora: true, auto_recibir: false, comentarios: '', items_json: '[]',
});
const buscar = ref('');
const resultados = ref([]);
const mostrarResultados = ref(false);
const items = ref([]);
let timer = null;

async function buscarProducto() {
    resultados.value = await buscarProductos(buscar.value, { limit: 15 });
    mostrarResultados.value = true;
}
function onEscribir() { clearTimeout(timer); timer = setTimeout(buscarProducto, 220); }
function agregar(p) {
    const ex = items.value.find((i) => i.producto_id === p.id);
    if (ex) ex.cantidad += 1;
    else items.value.push({ producto_id: p.id, descripcion: p.descripcion, codigo_barras: p.codigo_barras, existencia: p.existencia, cantidad: 1 });
    mostrarResultados.value = false;
    buscar.value = '';
}
function cambiarCant(idx, delta) {
    const it = items.value[idx];
    it.cantidad = Math.max(0, Math.round(((Number(it.cantidad) + delta) + Number.EPSILON) * 1000) / 1000);
    if (it.cantidad <= 0) items.value.splice(idx, 1);
}
const totalUnidades = computed(() => items.value.reduce((s, i) => s + Number(i.cantidad || 0), 0));
function guardar() {
    form.items_json = JSON.stringify(items.value.map((i) => ({ producto_id: i.producto_id, cantidad: i.cantidad })));
    form.post('/traslados', { preserveScroll: true });
}

// Detalle / recepción
const mostrarDetalle = ref(false);
const detalle = ref(null);
const mostrarRecepcion = ref(false);
const recForm = useForm({});
const recItems = ref([]);

async function verDetalle(id) {
    mostrarDetalle.value = true;
    try { detalle.value = await apiGet(`/api/traslados/${id}`); } catch (_) { detalle.value = null; }
}
async function abrirRecepcion(id) {
    try {
        const t = await apiGet(`/api/traslados/${id}`);
        recItems.value = t.items || [];
        const data = { _id: t.id };
        recItems.value.forEach((i) => { data['rec_' + i.id] = i.cantidad_enviada; data['fecha_' + i.id] = ''; });
        Object.assign(recForm, data);
        mostrarRecepcion.value = true;
    } catch (_) {}
}
function confirmarRecepcion() {
    recForm.post(`/traslados/${recForm._id}/recibir`, { preserveScroll: true, onSuccess: () => { mostrarRecepcion.value = false; } });
}
async function cancelarTraslado(id) {
    const ok = await confirmar({ titulo: 'Cancelar traslado', mensaje: '¿Cancelar este traslado?', textoConfirmar: 'Sí, cancelar', tono: 'danger' });
    if (ok) router.post(`/traslados/${id}/cancelar`);
}

const tabs = [
    { value: 'nuevo', label: 'Nuevo traslado', href: '/traslados?tab=nuevo' },
    { value: 'historial', label: 'Historial', href: '/traslados?tab=historial' },
];

const columnasItems = [
    { key: 'producto', label: 'Producto' },
    { key: 'cantidad', label: 'Cantidad' },
    { key: 'acciones', label: '', align: 'right' },
];
const columnasHist = [
    { key: 'folio', label: 'Folio / fecha' }, { key: 'ruta', label: 'Ruta' },
    { key: 'comentarios', label: 'Comentarios' }, { key: 'cantidades', label: 'Env./rec.' },
    { key: 'estado', label: 'Estado' }, { key: 'usuario', label: 'Responsable' },
    { key: 'acciones', label: 'Acciones', align: 'right' },
];
const columnasDetalle = [
    { key: 'producto', label: 'Producto' }, { key: 'enviada', label: 'Cant. enviada', align: 'right' },
    { key: 'recibida', label: 'Recibida', align: 'right' }, { key: 'perdida', label: 'Pérdida', align: 'right' },
];
const columnasRec = [
    { key: 'producto', label: 'Producto' }, { key: 'enviado', label: 'Enviado', align: 'right' },
    { key: 'recibido', label: 'Recibido (real)' },
];
</script>

<template>
    <div>
        <PageHeader title="Traslados" subtitle="Movimientos de stock entre sucursales (lotes con su vencimiento)" :icon="ArrowRightLeft" />

        <AppTabs mode="url" :model-value="props.tab" :tabs="tabs" />

        <template v-if="props.tab === 'nuevo'">
            <form class="card" @submit.prevent="guardar">
                <div class="grid gap-3 sm:grid-cols-2">
                    <AppField label="Sucursal origen">
                        <AppInput type="text" value="Esta sucursal" disabled />
                    </AppField>
                    <AppField label="Sucursal destino" :error="form.errors.sucursal_destino_id">
                        <AppSelect v-model="form.sucursal_destino_id" required>
                            <option value="">Seleccionar sucursal…</option>
                            <option v-for="d in props.destinos" :key="d.id" :value="d.id">{{ d.nombre }}</option>
                        </AppSelect>
                    </AppField>
                </div>

                <div class="opciones">
                    <AppCheckbox v-model="form.enviar_ahora" label="Enviar inmediatamente — deduce stock del origen al guardar (FEFO por lotes)" />
                    <AppCheckbox v-model="form.auto_recibir" label="Traslado directo (auto-recibir) — aumenta stock en destino conservando lotes" />
                </div>

                <div class="buscador">
                    <AppField label="Agregar productos">
                        <AppInput v-model="buscar" type="text" placeholder="Buscar producto…" autocomplete="off" @input="onEscribir">
                            <template #prefix><Search :size="16" /></template>
                        </AppInput>
                    </AppField>
                    <div v-if="mostrarResultados" class="resultados">
                        <button v-for="p in resultados" :key="p.id" type="button" class="resultado" @click="agregar(p)">
                            <b>{{ p.descripcion }}</b>
                            <span class="muted text-xs">{{ p.codigo_barras || '' }} · Stock origen: {{ p.existencia }}</span>
                        </button>
                        <p v-if="!resultados.length" class="vacio">Sin resultados</p>
                    </div>
                </div>

                <AppTable :columns="columnasItems" :rows="items" dense empty-title="No has agregado productos al traslado">
                    <template #cell-producto="{ row }">
                        <b>{{ row.descripcion }}</b><br>
                        <span class="muted text-xs">{{ row.codigo_barras || '' }} · Stock origen: {{ row.existencia ?? 0 }}</span>
                    </template>
                    <template #cell-cantidad="{ row }">
                        <span class="qty">
                            <AppButton variant="secondary" size="sm" icon-only :icon="Minus" aria-label="Disminuir cantidad" @click="cambiarCant(items.indexOf(row), -1)" />
                            <AppInput v-model="row.cantidad" type="number" step="any" min="0" class="qty__input" :aria-label="`Cantidad de ${row.descripcion}`" />
                            <AppButton variant="secondary" size="sm" icon-only :icon="Plus" aria-label="Aumentar cantidad" @click="cambiarCant(items.indexOf(row), 1)" />
                        </span>
                    </template>
                    <template #cell-acciones="{ row }">
                        <AppButton variant="danger" size="sm" icon-only :icon="Trash2" aria-label="Quitar producto" @click="items.splice(items.indexOf(row), 1)" />
                    </template>
                </AppTable>

                <p class="muted text-sm mt-2">Total: <b class="text-fg">{{ totalUnidades }} unidades</b></p>
                <p v-if="form.errors.items_json" class="error-text">{{ form.errors.items_json }}</p>

                <AppField label="Comentarios / observaciones" class="mt-3 max-w-xl">
                    <AppInput v-model="form.comentarios" type="text" placeholder="Sin comentarios" />
                </AppField>
                <AppButton type="submit" class="mt-4" :disabled="!items.length" :loading="form.processing">Guardar traslado</AppButton>
            </form>
        </template>

        <template v-else>
            <section class="card">
                <div class="card-head">
                    <h3 class="card-title">Historial</h3>
                    <AppButton as="link" href="/traslados?tab=nuevo" variant="success" size="sm" :icon="Plus">Nuevo traslado</AppButton>
                </div>
                <AppTable :columns="columnasHist" :rows="props.historial" dense empty-title="Sin traslados">
                    <template #cell-folio="{ row }">
                        <b>{{ row.folio || ('TR-' + row.id) }}</b><br>
                        <span class="muted text-xs">{{ new Date(row.created_at).toLocaleString('es-BO') }}</span>
                    </template>
                    <template #cell-ruta="{ row }">{{ row.origen }} → {{ row.destino }}</template>
                    <template #cell-comentarios="{ row }">{{ row.comentarios || 'Sin comentarios' }}</template>
                    <template #cell-cantidades="{ row }"><span class="num">{{ fmtCant(row.cant_env) }} / {{ fmtCant(row.cant_rec) }}</span></template>
                    <template #cell-estado="{ row }"><StatusBadge :status="row.estado" /></template>
                    <template #cell-usuario="{ row }">{{ row.usuario }}</template>
                    <template #cell-acciones="{ row }">
                        <span class="acciones">
                            <AppButton variant="secondary" size="sm" @click="verDetalle(row.id)">Detalle</AppButton>
                            <AppButton
                                v-if="row.estado === 'enviado' && Number(row.sucursal_destino_id) === Number(props.sucursalActualId)"
                                variant="success" size="sm" :icon="Check" @click="abrirRecepcion(row.id)"
                            >Verificar recepción</AppButton>
                            <AppButton v-if="row.estado === 'enviado'" variant="danger" size="sm" icon-only :icon="Trash2" aria-label="Cancelar traslado" @click="cancelarTraslado(row.id)" />
                        </span>
                    </template>
                </AppTable>
            </section>
        </template>

        <AppModal v-model="mostrarDetalle" :title="`Detalle de traslado ${detalle?.folio || ''}`" size="lg">
            <template v-if="detalle">
                <p class="muted text-sm"><b>Estado:</b> {{ detalle.estado }} · <b>Fecha:</b> {{ detalle.created_at }}</p>
                <AppTable :columns="columnasDetalle" :rows="detalle.items" dense>
                    <template #cell-producto="{ row }">{{ row.descripcion }}</template>
                    <template #cell-enviada="{ row }"><span class="num">{{ row.cantidad_enviada }}</span></template>
                    <template #cell-recibida="{ row }"><span class="num">{{ row.cantidad_recibida ?? '—' }}</span></template>
                    <template #cell-perdida="{ row }">
                        <b class="num" :class="row.cantidad_recibida !== null && Number(row.cantidad_recibida) < Number(row.cantidad_enviada) ? 'text-danger-text' : ''">
                            {{ row.cantidad_recibida !== null ? (Number(row.cantidad_enviada) - Number(row.cantidad_recibida)) : '—' }}
                        </b>
                    </template>
                </AppTable>
            </template>
            <p v-else class="muted py-6 text-center">Cargando…</p>
            <template #footer>
                <AppButton variant="secondary" @click="mostrarDetalle = false">Cerrar</AppButton>
            </template>
        </AppModal>

        <AppModal v-model="mostrarRecepcion" title="Verificar recepción" size="lg">
            <p class="muted text-sm">Revisa físicamente los productos recibidos e ingresa la cantidad real. La diferencia se registra como pérdida. Los lotes conservan su vencimiento.</p>
            <form id="rec-form" @submit.prevent="confirmarRecepcion">
                <AppTable :columns="columnasRec" :rows="recItems" dense>
                    <template #cell-producto="{ row }"><b>{{ row.descripcion }}</b></template>
                    <template #cell-enviado="{ row }"><span class="num">{{ row.cantidad_enviada }}</span></template>
                    <template #cell-recibido="{ row }">
                        <AppInput v-model="recForm['rec_' + row.id]" type="number" step="any" min="0" class="w-36" :aria-label="`Recibido de ${row.descripcion}`" />
                    </template>
                </AppTable>
            </form>
            <template #footer>
                <AppButton variant="ghost" @click="mostrarRecepcion = false">Cancelar</AppButton>
                <AppButton type="submit" form="rec-form" variant="success" :loading="recForm.processing">Confirmar recepción</AppButton>
            </template>
        </AppModal>
    </div>
</template>

<style scoped>
.card { background: var(--surface); border: 1px solid var(--line); border-radius: var(--radius-lg); padding: 18px; box-shadow: var(--shadow-sm); }
.card-head { display: flex; align-items: center; justify-content: space-between; gap: 10px; margin-bottom: 12px; flex-wrap: wrap; }
.card-title { margin: 0; font-size: 15px; font-weight: 700; }
.opciones { display: flex; flex-direction: column; gap: 4px; margin: 12px 0; }
.buscador { position: relative; max-width: 560px; margin: 12px 0; }
.resultados {
    position: absolute; left: 0; right: 0; top: 100%; z-index: 30; margin-top: 4px; max-height: 256px; overflow-y: auto;
    background: var(--surface); border: 1px solid var(--line); border-radius: 12px; box-shadow: var(--shadow-lg); padding: 6px;
}
.resultado {
    display: flex; flex-direction: column; align-items: flex-start; gap: 2px; width: 100%;
    text-align: left; padding: 9px 10px; border: 0; border-radius: 8px;
    background: transparent; color: var(--fg); font: inherit; font-size: 13px; cursor: pointer;
}
.resultado:hover { background: var(--surface-2); }
.vacio { margin: 0; padding: 10px; color: var(--muted); font-size: 13px; }
.qty { display: inline-flex; align-items: center; gap: 4px; }
.qty__input { width: 84px; text-align: center; }
.acciones { display: inline-flex; gap: 4px; justify-content: flex-end; flex-wrap: wrap; }
.muted { color: var(--muted); }
.text-xs { font-size: 12px; }
.text-sm { font-size: 13px; }
.text-fg { color: var(--fg); }
.num { font-variant-numeric: tabular-nums; }
.error-text { color: var(--danger-text); font-size: 13px; font-weight: 700; }
</style>
