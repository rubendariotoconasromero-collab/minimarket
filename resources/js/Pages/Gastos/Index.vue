<script>
import AppLayout from '../../Layouts/AppLayout.vue';
export default { layout: AppLayout };
</script>

<script setup>
import { router, useForm } from '@inertiajs/vue3';
import { Plus, Trash2, Wallet } from 'lucide-vue-next';
import { computed, ref } from 'vue';
import AppBadge from '../../Components/ui/AppBadge.vue';
import AppButton from '../../Components/ui/AppButton.vue';
import AppCheckbox from '../../Components/ui/AppCheckbox.vue';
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
    gastos: { type: Object, required: true },
    totalPeriodo: { type: Number, default: 0 },
    categorias: { type: Array, default: () => [] },
    usuarios: { type: Array, default: () => [] },
    filtros: { type: Object, required: true },
});

const money = (n) => 'Bs ' + Number(n || 0).toLocaleString('es-BO', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const { confirmar } = useConfirm();

const fUsuario = ref(props.filtros.usuario_id ?? 0);
const fDesde = ref(props.filtros.desde ?? '');
const fHasta = ref(props.filtros.hasta ?? '');
const fLimit = ref(props.filtros.limit ?? 10);

function filtrar() {
    router.get('/gastos', { usuario_id: fUsuario.value, desde: fDesde.value, hasta: fHasta.value, limit: fLimit.value }, { preserveState: true });
}

const mostrandoModal = ref(false);
const form = useForm({ categoria_id: '', concepto: '', monto: '', notas: '', afecta_caja: true });
function abrirNuevo() {
    form.reset();
    form.afecta_caja = true;
    mostrandoModal.value = true;
}
function pageUrl(n) {
    return '/gastos?' + new URLSearchParams({
        usuario_id: props.filtros.usuario_id ?? 0, desde: props.filtros.desde ?? '',
        hasta: props.filtros.hasta ?? '', limit: props.filtros.limit ?? 10, page: n,
    }).toString();
}
async function eliminarGasto(id) {
    const ok = await confirmar({ titulo: 'Eliminar gasto', mensaje: '¿Eliminar este gasto?', textoConfirmar: 'Sí, eliminar', tono: 'danger' });
    if (ok) router.delete(`/gastos/${id}`);
}

const columnas = [
    { key: 'fecha', label: 'Fecha' }, { key: 'usuario', label: 'Usuario' },
    { key: 'categoria', label: 'Categoría' }, { key: 'concepto', label: 'Concepto' },
    { key: 'notas', label: 'Notas' }, { key: 'tipo', label: 'Tipo' },
    { key: 'monto', label: 'Monto', align: 'right' }, { key: 'acciones', label: '', align: 'right' },
];
const links = computed(() => {
    const l = [];
    if (props.gastos.prev_page_url) l.push({ url: pageUrl(props.gastos.current_page - 1), label: 'Anterior' });
    l.push({ url: null, label: String(props.gastos.current_page ?? 1), active: true });
    if (props.gastos.next_page_url) l.push({ url: pageUrl(props.gastos.current_page + 1), label: 'Siguiente' });
    return l;
});
</script>

<template>
    <div>
        <PageHeader title="Gastos" :subtitle="`${money(props.totalPeriodo)} en gastos del periodo`" :icon="Wallet">
            <template #actions>
                <AppButton variant="danger" :icon="Plus" @click="abrirNuevo">Nuevo gasto</AppButton>
            </template>
        </PageHeader>

        <FilterBar as-form @submit="filtrar">
            <AppSelect v-model="fLimit" class="filtro-mini" aria-label="Resultados por página" @change="filtrar">
                <option :value="10">10</option><option :value="25">25</option><option :value="50">50</option><option :value="100">100</option>
            </AppSelect>
            <AppSelect v-model="fUsuario" class="filtro-sel" aria-label="Usuario">
                <option :value="0">Todos los usuarios</option>
                <option v-for="u in props.usuarios" :key="u.id" :value="u.id">{{ u.nombre }}</option>
            </AppSelect>
            <AppInput v-model="fDesde" type="date" class="filtro-fecha" aria-label="Desde" />
            <AppInput v-model="fHasta" type="date" class="filtro-fecha" aria-label="Hasta" />
            <AppButton type="submit">Buscar</AppButton>
        </FilterBar>

        <section class="card">
            <AppTable :columns="columnas" :rows="props.gastos.data" dense empty-title="No hay gastos en este período">
                <template #cell-fecha="{ row }">{{ new Date(row.created_at).toLocaleString('es-BO') }}</template>
                <template #cell-usuario="{ row }">{{ row.usuario }}</template>
                <template #cell-categoria="{ row }">{{ row.categoria || 'General' }}</template>
                <template #cell-concepto="{ row }"><b>{{ row.concepto }}</b></template>
                <template #cell-notas="{ row }">{{ row.notas || '—' }}</template>
                <template #cell-tipo="{ row }">
                    <AppBadge :tone="row.afecta_caja ? 'warning' : 'gray'">{{ row.afecta_caja ? 'Caja chica' : 'No afecta caja' }}</AppBadge>
                </template>
                <template #cell-monto="{ row }"><b class="num text-danger-text">{{ money(row.monto) }}</b></template>
                <template #cell-acciones="{ row }">
                    <AppButton variant="danger" size="sm" icon-only :icon="Trash2" aria-label="Eliminar gasto" @click="eliminarGasto(row.id)" />
                </template>
            </AppTable>
            <AppPagination :links="links" :from="props.gastos.from ?? 0" :to="props.gastos.to ?? 0" :total="props.gastos.total ?? 0" />
        </section>

        <AppModal v-model="mostrandoModal" title="Nuevo gasto" size="sm">
            <form id="gasto-form" @submit.prevent="form.post('/gastos', { preserveScroll: true, onSuccess: () => { mostrandoModal = false; } })">
                <div class="grid gap-3 sm:grid-cols-2">
                    <AppField label="Categoría">
                        <AppSelect v-model="form.categoria_id">
                            <option value="">General</option>
                            <option v-for="c in props.categorias" :key="c.id" :value="c.id">{{ c.nombre }}</option>
                        </AppSelect>
                    </AppField>
                    <AppField label="Monto *">
                        <AppInput v-model="form.monto" type="number" step="any" min="0" required placeholder="0.00">
                            <template #suffix>Bs</template>
                        </AppInput>
                    </AppField>
                </div>
                <AppField label="Concepto *" class="mt-3">
                    <AppInput v-model="form.concepto" type="text" required />
                </AppField>
                <AppField label="Notas" class="mt-3">
                    <AppInput v-model="form.notas" type="text" />
                </AppField>
                <AppCheckbox
                    v-model="form.afecta_caja"
                    label="Descontar de caja chica (se resta del efectivo esperado al cerrar)"
                    class="mt-3"
                />
            </form>
            <template #footer>
                <AppButton variant="ghost" @click="mostrandoModal = false">Cancelar</AppButton>
                <AppButton type="submit" form="gasto-form" variant="danger" :loading="form.processing">Registrar gasto</AppButton>
            </template>
        </AppModal>
    </div>
</template>

<style scoped>
.card { background: var(--surface); border: 1px solid var(--line); border-radius: var(--radius-lg); padding: 14px; box-shadow: var(--shadow-sm); }
.filtro-mini { width: 110px; }
.filtro-sel { width: 190px; }
.filtro-fecha { width: 160px; }
.num { font-variant-numeric: tabular-nums; }
</style>
