<script>
import AppLayout from '../../Layouts/AppLayout.vue';
export default { layout: AppLayout };
</script>

<script setup>
import { router, useForm } from '@inertiajs/vue3';
import { Banknote, CreditCard, HandCoins, Wallet } from 'lucide-vue-next';
import { ref } from 'vue';
import AppBadge from '../../Components/ui/AppBadge.vue';
import AppButton from '../../Components/ui/AppButton.vue';
import AppField from '../../Components/ui/AppField.vue';
import AppInput from '../../Components/ui/AppInput.vue';
import AppModal from '../../Components/ui/AppModal.vue';
import AppSelect from '../../Components/ui/AppSelect.vue';
import AppTable from '../../Components/ui/AppTable.vue';
import FilterBar from '../../Components/ui/FilterBar.vue';
import PageHeader from '../../Components/ui/PageHeader.vue';
import StatCard from '../../Components/ui/StatCard.vue';

const props = defineProps({
    deudores: { type: Array, required: true },
    clientes: { type: Array, default: () => [] },
    filtroCliente: { type: Number, default: 0 },
    totalCreditos: { type: Number, default: 0 },
    totalPagado: { type: Number, default: 0 },
    pendiente: { type: Number, default: 0 },
    activos: { type: Number, default: 0 },
    abonosRecientes: { type: Array, default: () => [] },
});

const money = (n) => 'Bs ' + Number(n || 0).toLocaleString('es-BO', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

const filtro = ref(props.filtroCliente ?? 0);
const mostrandoAbono = ref(false);
const abonoClienteNombre = ref('');
const form = useForm({ cliente_id: '', monto: '', metodo_pago: 'efectivo', referencia: '' });

function filtrar() {
    router.get('/creditos', { cliente: filtro.value }, { preserveState: true });
}
function abrirAbono(c) {
    form.cliente_id = c.id;
    form.monto = c.saldo_actual;
    form.metodo_pago = 'efectivo';
    form.referencia = '';
    form.clearErrors();
    abonoClienteNombre.value = c.nombre;
    mostrandoAbono.value = true;
}

const columnas = [
    { key: 'ticket', label: 'Ticket' }, { key: 'cliente', label: 'Cliente' },
    { key: 'fecha', label: 'Fecha' }, { key: 'credito', label: 'Total crédito', align: 'right' },
    { key: 'pagado', label: 'Pagado', align: 'right' }, { key: 'saldo', label: 'Saldo', align: 'right' },
    { key: 'estado', label: 'Estado' }, { key: 'acciones', label: 'Acciones', align: 'right' },
];
const columnasAbonos = [
    { key: 'fecha', label: 'Fecha' }, { key: 'cliente', label: 'Cliente' },
    { key: 'metodo', label: 'Método' }, { key: 'referencia', label: 'Referencia' },
    { key: 'monto', label: 'Monto', align: 'right' },
];
</script>

<template>
    <div>
        <PageHeader title="Créditos" subtitle="Cuentas por cobrar y abonos de clientes" :icon="CreditCard" />

        <div class="stats-grid">
            <StatCard label="Total créditos" :value="money(props.totalCreditos)" :icon="CreditCard" tone="brand" />
            <StatCard label="Total pagado" :value="money(props.totalPagado)" :icon="Banknote" tone="success" />
            <StatCard label="Pendiente" :value="money(props.pendiente)" :icon="HandCoins" tone="danger" />
            <StatCard label="Créditos activos" :value="props.activos" hint="Clientes con saldo" :icon="Wallet" />
        </div>

        <FilterBar>
            <AppSelect v-model="filtro" class="filtro-cliente" aria-label="Cliente" @change="filtrar">
                <option :value="0">Todos los clientes</option>
                <option v-for="c in props.clientes" :key="c.id" :value="c.id">{{ c.nombre }}{{ Number(c.saldo_actual) > 0 ? ' — ' + money(c.saldo_actual) : '' }}</option>
            </AppSelect>
            <AppButton @click="filtrar">Filtrar</AppButton>
        </FilterBar>

        <section class="card">
            <AppTable :columns="columnas" :rows="props.deudores" dense empty-title="Sin créditos pendientes">
                <template #cell-ticket="{ row }">{{ row.ultimo_folio || '—' }}</template>
                <template #cell-cliente="{ row }">
                    <b>{{ row.nombre }}</b><br><span class="muted text-xs">Límite {{ money(row.limite_credito) }}</span>
                </template>
                <template #cell-fecha="{ row }">{{ row.ultima_fecha ? new Date(row.ultima_fecha).toLocaleDateString('es-BO') : '—' }}</template>
                <template #cell-credito="{ row }"><span class="num">{{ money(Number(row.saldo_actual) + Number(row.total_pagado || 0)) }}</span></template>
                <template #cell-pagado="{ row }"><span class="num text-success-text">{{ money(row.total_pagado || 0) }}</span></template>
                <template #cell-saldo="{ row }">
                    <b class="num" :class="Number(row.saldo_actual) > 0 ? 'text-danger-text' : 'text-success-text'">{{ money(row.saldo_actual) }}</b>
                </template>
                <template #cell-estado="{ row }">
                    <AppBadge :tone="Number(row.saldo_actual) > 0 ? 'warning' : 'success'">{{ Number(row.saldo_actual) > 0 ? 'Pendiente' : 'Pagado' }}</AppBadge>
                </template>
                <template #cell-acciones="{ row }">
                    <AppButton v-if="Number(row.saldo_actual) > 0" variant="success" size="sm" :icon="HandCoins" @click="abrirAbono(row)">Abonar</AppButton>
                </template>
            </AppTable>
        </section>

        <section v-if="props.abonosRecientes.length" class="card mt-4">
            <h3 class="card-title">Abonos recientes</h3>
            <AppTable :columns="columnasAbonos" :rows="props.abonosRecientes" dense>
                <template #cell-fecha="{ row }">{{ new Date(row.created_at).toLocaleString('es-BO') }}</template>
                <template #cell-cliente="{ row }">{{ row.cliente }}</template>
                <template #cell-metodo="{ row }">{{ row.metodo_pago }}</template>
                <template #cell-referencia="{ row }">{{ row.referencia || '—' }}</template>
                <template #cell-monto="{ row }"><b class="num text-success-text">{{ money(row.monto) }}</b></template>
            </AppTable>
        </section>

        <AppModal v-model="mostrandoAbono" :title="`Registrar abono — ${abonoClienteNombre}`" size="sm">
            <form id="abono-form" @submit.prevent="form.post('/creditos/abonos', { onSuccess: () => { mostrandoAbono = false; } })">
                <AppField label="Monto" :error="form.errors.monto" class="mb-3">
                    <AppInput v-model="form.monto" type="number" step="any" min="0" required>
                        <template #suffix>Bs</template>
                    </AppInput>
                </AppField>
                <AppField label="Método de pago" class="mb-3">
                    <AppSelect v-model="form.metodo_pago">
                        <option value="efectivo">Efectivo</option><option value="tarjeta">Tarjeta</option>
                        <option value="transferencia">Transferencia</option><option value="qr">QR (automatizado)</option>
                    </AppSelect>
                </AppField>
                <p v-if="form.metodo_pago === 'qr'" class="muted text-xs mb-3">QR local simulado: el abono se registra como pagado (sin pasarela bancaria real).</p>
                <AppField label="Referencia (opcional)">
                    <AppInput v-model="form.referencia" type="text" placeholder="Nro de operación…" />
                </AppField>
            </form>
            <template #footer>
                <AppButton variant="ghost" @click="mostrandoAbono = false">Cancelar</AppButton>
                <AppButton type="submit" form="abono-form" variant="success" :loading="form.processing">Registrar abono</AppButton>
            </template>
        </AppModal>
    </div>
</template>

<style scoped>
.stats-grid { display: grid; gap: 14px; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); margin-bottom: 16px; }
.card { background: var(--surface); border: 1px solid var(--line); border-radius: var(--radius-lg); padding: 14px; box-shadow: var(--shadow-sm); }
.card-title { margin: 0 0 10px; font-size: 15px; font-weight: 700; }
.filtro-cliente { width: 340px; }
.muted { color: var(--muted); }
.text-xs { font-size: 12px; }
.num { font-variant-numeric: tabular-nums; }
</style>
