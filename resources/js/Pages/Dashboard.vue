<script>
import AppLayout from '../Layouts/AppLayout.vue';
export default { layout: AppLayout };
</script>

<script setup>
import { Link, usePage } from '@inertiajs/vue3';
import { BarChart3, Bell, CheckCircle2, LayoutDashboard, Lock, MonitorSmartphone, Package, Scale, Settings, ShoppingCart, TrendingUp, Users } from '@lucide/vue';
import { computed } from 'vue';
import AppBadge from '../Components/ui/AppBadge.vue';
import AppButton from '../Components/ui/AppButton.vue';
import AppTable from '../Components/ui/AppTable.vue';
import PageHeader from '../Components/ui/PageHeader.vue';
import StatCard from '../Components/ui/StatCard.vue';
import { money } from '../lib/api';

const props = defineProps({
    kpis: { type: Object, default: () => ({}) },
    stockBajoLista: { type: Array, default: () => [] },
    porVencerLista: { type: Array, default: () => [] },
});

const page = usePage();
const user = computed(() => page.props.auth?.user);
const permisos = computed(() => page.props.auth?.permisos ?? []);
const sucursal = computed(() => page.props.sucursal);
const alertas = computed(() => page.props.alertas ?? { stock_bajo: 0, por_vencer: 0, total: 0 });

const fmtFecha = (f) => (f ? new Date(f + 'T00:00:00').toLocaleDateString('es-BO') : '—');

const accesos = computed(() => [
    { label: 'Ventas', desc: 'Ticketera de caja', icon: ShoppingCart, href: '/ventas', perm: 'ventas' },
    { label: 'POS Visual', desc: 'Grilla táctil', icon: MonitorSmartphone, href: '/pos', perm: 'pos' },
    { label: 'Carnicería', desc: 'Pesaje y etiquetas', icon: Scale, href: '/pesaje', perm: 'pesaje' },
    { label: 'Productos', desc: 'Catálogo y precios', icon: Package, href: '/productos', perm: 'productos' },
    { label: 'Reportes', desc: 'Ventas y ganancias', icon: BarChart3, href: '/reportes', perm: 'reportes' },
    { label: 'Configuración', desc: 'Negocio y usuarios', icon: Settings, href: '/configuracion', perm: 'configuracion' },
].filter((a) => permisos.value.includes(a.perm)));

const columnasStock = [
    { key: 'producto', label: 'Producto' }, { key: 'stock', label: 'Stock', align: 'right' },
    { key: 'minimo', label: 'Mínimo', align: 'right' },
];
const columnasVencer = [
    { key: 'producto', label: 'Producto' }, { key: 'vence', label: 'Vence' },
    { key: 'stock', label: 'Stock', align: 'right' },
];
</script>

<template>
    <div>
        <PageHeader
            :title="`Bienvenido, ${user?.nombre ?? ''}`"
            :subtitle="`Resumen de ${sucursal?.nombre ?? ''} · ${new Date().toLocaleDateString('es-BO', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' })}`"
            :icon="LayoutDashboard"
        >
            <template #actions>
                <AppButton as="link" href="/cierre-caja" variant="secondary" :icon="Lock">Cerrar caja</AppButton>
            </template>
        </PageHeader>

        <div class="kpi-grid">
            <StatCard label="Ventas hoy" :value="money(props.kpis.ventas_hoy_total)" :hint="`${props.kpis.ventas_hoy_n ?? 0} tickets completados`" :icon="TrendingUp" tone="brand" />
            <StatCard label="Productos" :value="props.kpis.productos ?? 0" hint="En el catálogo general" :icon="Package" />
            <StatCard label="Clientes" :value="props.kpis.clientes ?? 0" hint="Registrados en la plataforma" :icon="Users" />
            <StatCard label="Alertas de inventario" :value="alertas.total" hint="Stock bajo y vencimientos" :icon="Bell" :tone="alertas.total > 0 ? 'warning' : 'success'" />
        </div>

        <section class="card mb-4">
            <h3 class="card-title">Accesos rápidos</h3>
            <div class="accesos">
                <Link v-for="a in accesos" :key="a.label" :href="a.href" class="acceso">
                    <span class="acceso__icon"><component :is="a.icon" :size="20" /></span>
                    <span>
                        <span class="acceso__label">{{ a.label }}</span>
                        <span class="acceso__desc">{{ a.desc }}</span>
                    </span>
                </Link>
                <p v-if="!accesos.length" class="muted text-sm">Sin accesos disponibles para tu rol.</p>
            </div>
        </section>

        <div class="grid gap-4 lg:grid-cols-2">
            <section class="card">
                <div class="card-head">
                    <h3 class="card-title">Stock bajo</h3>
                    <AppBadge tone="danger">{{ alertas.stock_bajo }}</AppBadge>
                </div>
                <AppTable :columns="columnasStock" :rows="props.stockBajoLista" dense>
                    <template #cell-producto="{ row }">{{ row.descripcion }}</template>
                    <template #cell-stock="{ row }"><b class="num text-danger-text">{{ row.stock }}</b></template>
                    <template #cell-minimo="{ row }"><span class="num">{{ row.minimo }}</span></template>
                    <template #empty>
                        <div class="empty-ok"><CheckCircle2 :size="22" /> Sin productos bajo el mínimo</div>
                    </template>
                </AppTable>
                <Link href="/inventario?filter=low_stock" class="link-detalle">Ver detalle en inventario →</Link>
            </section>

            <section class="card">
                <div class="card-head">
                    <h3 class="card-title">Próximos a vencer</h3>
                    <AppBadge tone="warning">{{ alertas.por_vencer }}</AppBadge>
                </div>
                <AppTable :columns="columnasVencer" :rows="props.porVencerLista" dense>
                    <template #cell-producto="{ row }">{{ row.descripcion }}</template>
                    <template #cell-vence="{ row }">{{ fmtFecha(row.fecha_vencimiento) }}</template>
                    <template #cell-stock="{ row }"><span class="num">{{ row.cantidad }}</span></template>
                    <template #empty>
                        <div class="empty-ok"><CheckCircle2 :size="22" /> Ningún lote próximo a vencer</div>
                    </template>
                </AppTable>
                <Link href="/inventario?filter=expiring" class="link-detalle">Ver en inventario →</Link>
            </section>
        </div>
    </div>
</template>

<style scoped>
.kpi-grid { display: grid; gap: 14px; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); margin-bottom: 16px; }
.card { background: var(--surface); border: 1px solid var(--line); border-radius: var(--radius-lg); padding: 16px; box-shadow: var(--shadow-sm); min-width: 0; }
.card-title { margin: 0 0 12px; font-size: 15px; font-weight: 700; }
.card-head { display: flex; align-items: center; justify-content: space-between; gap: 10px; margin-bottom: 6px; }
.card-head .card-title { margin: 0; }
.accesos { display: grid; gap: 10px; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); }
.acceso {
    display: flex; align-items: center; gap: 12px; padding: 12px;
    border: 1px solid var(--line); border-radius: 12px; background: var(--surface);
    color: var(--fg); text-decoration: none; transition: border-color .15s, background .15s;
}
.acceso:hover { border-color: var(--brand); background: var(--surface-2); text-decoration: none; }
.acceso__icon { width: 42px; height: 42px; border-radius: 12px; flex: 0 0 auto; background: var(--brand-soft); color: var(--brand-text); display: flex; align-items: center; justify-content: center; }
.acceso__label { display: block; font-size: 13.5px; font-weight: 700; }
.acceso__desc { display: block; font-size: 12px; color: var(--muted); }
.empty-ok { display: flex; align-items: center; justify-content: center; gap: 8px; padding: 22px 10px; color: var(--success-text); font-size: 13.5px; font-weight: 600; }
.link-detalle { display: inline-block; margin-top: 10px; font-size: 13px; font-weight: 700; color: var(--brand-text); text-decoration: none; }
.link-detalle:hover { text-decoration: underline; }
.muted { color: var(--muted); }
.text-sm { font-size: 13px; }
.num { font-variant-numeric: tabular-nums; }
</style>
