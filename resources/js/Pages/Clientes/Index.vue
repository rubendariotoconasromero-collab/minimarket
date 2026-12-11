<script>
import AppLayout from '../../Layouts/AppLayout.vue';
export default { layout: AppLayout };
</script>

<script setup>
import { Link, router, useForm } from '@inertiajs/vue3';
import { Pencil, Plus, Power, Users, Wallet } from 'lucide-vue-next';
import { computed, ref } from 'vue';
import AppBadge from '../../Components/ui/AppBadge.vue';
import AppButton from '../../Components/ui/AppButton.vue';
import AppField from '../../Components/ui/AppField.vue';
import AppInput from '../../Components/ui/AppInput.vue';
import AppModal from '../../Components/ui/AppModal.vue';
import AppPagination from '../../Components/ui/AppPagination.vue';
import AppSelect from '../../Components/ui/AppSelect.vue';
import AppTable from '../../Components/ui/AppTable.vue';
import FilterBar from '../../Components/ui/FilterBar.vue';
import PageHeader from '../../Components/ui/PageHeader.vue';
import { useConfirm } from '../../lib/useConfirm';

const props = defineProps({
    clientes: { type: Object, required: true },
    filtros: { type: Object, required: true },
    total: { type: Number, default: 0 },
});

const money = (n) => 'Bs ' + Number(n || 0).toLocaleString('es-BO', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const { confirmar } = useConfirm();

const q = ref(props.filtros.q ?? '');
const limit = ref(props.filtros.limit ?? 10);
function filtrar() {
    router.get('/clientes', { q: q.value, limit: limit.value }, { preserveState: true });
}
function pageUrl(n) {
    return '/clientes?' + new URLSearchParams({ q: props.filtros.q ?? '', limit: props.filtros.limit ?? 10, page: n }).toString();
}

const mostrandoModal = ref(false);
const form = useForm({ id: null, nombre: '', rfc: '', email: '', direccion: '', telefono: '', limite_credito: 0, puntos: 0 });

function abrirNuevo() {
    form.reset();
    form.id = null;
    mostrandoModal.value = true;
}
function abrirEdicion(c) {
    form.id = c.id;
    form.nombre = c.nombre;
    form.rfc = c.rfc ?? '';
    form.email = c.email ?? '';
    form.direccion = c.direccion ?? '';
    form.telefono = c.telefono ?? '';
    form.limite_credito = c.limite_credito;
    form.puntos = c.puntos;
    mostrandoModal.value = true;
}
function guardar() {
    const opts = { onSuccess: () => { mostrandoModal.value = false; } };
    if (form.id) form.put(`/clientes/${form.id}`, opts);
    else form.post('/clientes', opts);
}
async function desactivar(c) {
    const ok = await confirmar({ titulo: 'Desactivar cliente', mensaje: '¿Desactivar este cliente?', textoConfirmar: 'Sí, desactivar', tono: 'danger' });
    if (ok) router.delete(`/clientes/${c.id}`);
}

const columnas = [
    { key: 'nombre', label: 'Nombre' }, { key: 'telefono', label: 'Celular' },
    { key: 'email', label: 'Email' }, { key: 'rfc', label: 'NIT/CI' },
    { key: 'limite', label: 'Límite crédito', align: 'right' },
    { key: 'saldo', label: 'Saldo actual', align: 'right' },
    { key: 'puntos', label: 'Puntos', align: 'right' },
    { key: 'estado', label: 'Estado' }, { key: 'acciones', label: 'Acciones', align: 'right' },
];
const links = computed(() => {
    const l = [];
    if (props.clientes.prev_page_url) l.push({ url: pageUrl(props.clientes.current_page - 1), label: 'Anterior' });
    l.push({ url: null, label: String(props.clientes.current_page ?? 1), active: true });
    if (props.clientes.next_page_url) l.push({ url: pageUrl(props.clientes.current_page + 1), label: 'Siguiente' });
    return l;
});
</script>

<template>
    <div>
        <PageHeader title="Clientes" :subtitle="`${props.total} clientes registrados`" :icon="Users">
            <template #actions>
                <AppButton :icon="Plus" @click="abrirNuevo">Nuevo cliente</AppButton>
                <AppButton as="link" href="/creditos" variant="secondary" :icon="Wallet">Reporte de saldos</AppButton>
            </template>
        </PageHeader>

        <FilterBar as-form @submit="filtrar">
            <AppInput v-model="q" type="text" aria-label="Buscar clientes" placeholder="Buscar por nombre o celular…" class="filtro-q" />
            <AppSelect v-model="limit" class="filtro-mini" aria-label="Resultados por página" @change="filtrar">
                <option :value="10">10</option><option :value="25">25</option><option :value="50">50</option><option :value="100">100</option>
            </AppSelect>
            <AppButton type="submit">Buscar</AppButton>
            <AppButton v-if="props.filtros.q" as="link" href="/clientes" variant="ghost">Limpiar</AppButton>
        </FilterBar>

        <section class="card">
            <AppTable :columns="columnas" :rows="props.clientes.data" dense empty-title="No se encontraron clientes">
                <template #cell-nombre="{ row }"><b>{{ row.nombre }}</b></template>
                <template #cell-telefono="{ row }">{{ row.telefono || '—' }}</template>
                <template #cell-email="{ row }">{{ row.email || '—' }}</template>
                <template #cell-rfc="{ row }">{{ row.rfc || '—' }}</template>
                <template #cell-limite="{ row }"><span class="num">{{ money(row.limite_credito) }}</span></template>
                <template #cell-saldo="{ row }">
                    <b class="num" :class="Number(row.saldo_actual) > 0 ? 'text-danger-text' : 'text-success-text'">{{ money(row.saldo_actual) }}</b>
                </template>
                <template #cell-puntos="{ row }"><span class="num">{{ row.puntos }} pts</span></template>
                <template #cell-estado="{ row }"><AppBadge :tone="row.activo ? 'success' : 'gray'">{{ row.activo ? 'Activo' : 'Inactivo' }}</AppBadge></template>
                <template #cell-acciones="{ row }">
                    <span class="acciones">
                        <AppButton variant="secondary" size="sm" :icon="Pencil" @click="abrirEdicion(row)">Editar</AppButton>
                        <AppButton v-if="row.activo" variant="danger" size="sm" icon-only :icon="Power" :aria-label="`Desactivar ${row.nombre}`" @click="desactivar(row)" />
                    </span>
                </template>
            </AppTable>
            <AppPagination :links="links" :from="props.clientes.from ?? 0" :to="props.clientes.to ?? 0" :total="props.clientes.total ?? 0" />
        </section>

        <AppModal v-model="mostrandoModal" :title="form.id ? 'Editar cliente' : 'Nuevo cliente'" size="lg">
            <form id="cliente-form" @submit.prevent="guardar">
                <div class="grid gap-3 sm:grid-cols-2">
                    <AppField label="Nombre *" :error="form.errors.nombre"><AppInput v-model="form.nombre" type="text" required /></AppField>
                    <AppField label="NIT/CI"><AppInput v-model="form.rfc" type="text" /></AppField>
                    <AppField label="Celular"><AppInput v-model="form.telefono" type="text" inputmode="tel" /></AppField>
                    <AppField label="Email"><AppInput v-model="form.email" type="email" /></AppField>
                    <AppField label="Límite de crédito (Bs)"><AppInput v-model="form.limite_credito" type="number" step="any" min="0" /></AppField>
                    <AppField label="Puntos"><AppInput v-model="form.puntos" type="number" min="0" /></AppField>
                    <AppField label="Dirección" class="sm:col-span-2"><AppInput v-model="form.direccion" type="text" /></AppField>
                </div>
            </form>
            <template #footer>
                <AppButton variant="ghost" @click="mostrandoModal = false">Cancelar</AppButton>
                <AppButton type="submit" form="cliente-form" :loading="form.processing">Guardar</AppButton>
            </template>
        </AppModal>
    </div>
</template>

<style scoped>
.card { background: var(--surface); border: 1px solid var(--line); border-radius: var(--radius-lg); padding: 14px; box-shadow: var(--shadow-sm); }
.filtro-q { min-width: 220px; flex: 1 1 240px; }
.filtro-mini { width: 110px; }
.acciones { display: inline-flex; gap: 4px; justify-content: flex-end; }
.num { font-variant-numeric: tabular-nums; }
</style>
