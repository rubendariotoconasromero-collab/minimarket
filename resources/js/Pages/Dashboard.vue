<script>
import AppLayout from '../Layouts/AppLayout.vue';
export default { layout: AppLayout };
</script>

<script setup>
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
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
</script>

<template>
    <div>
        <div class="page-head">
            <div>
                <h1>Bienvenido a Minimarket POS</h1>
                <div class="sub">Resumen general de su sistema de ventas y gestión · {{ sucursal?.nombre ?? '' }}</div>
            </div>
            <div style="margin-left:auto;display:flex;gap:8px;align-items:center">
                <span class="muted small">{{ user?.nombre }} · {{ new Date().toLocaleDateString('es-BO', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' }) }}</span>
                <Link href="/cierre-caja" class="btn gray">🔒 Cerrar Caja</Link>
            </div>
        </div>

        <div class="grid-stats">
            <div class="stat"><div class="label">Ventas Hoy</div><div class="value">{{ money(props.kpis.ventas_hoy_total) }}</div><div class="hint">{{ props.kpis.ventas_hoy_n ?? 0 }} tickets completados</div></div>
            <div class="stat"><div class="label">Productos</div><div class="value">{{ props.kpis.productos ?? 0 }}</div><div class="hint">En el catálogo general</div></div>
            <div class="stat"><div class="label">Clientes</div><div class="value">{{ props.kpis.clientes ?? 0 }}</div><div class="hint">Registrados en la plataforma</div></div>
            <div class="stat"><div class="label">Notificaciones</div><div class="value">{{ alertas.total }}</div><div class="hint">Alertas de inventario</div></div>
        </div>

        <div class="dash-grid">
            <div class="card">
                <h3 style="margin-bottom:10px">Accesos Rápidos</h3>
                <div style="display:flex;flex-direction:column;gap:8px">
                    <Link v-if="permisos.includes('ventas')" href="/ventas" class="btn primary btn-block" style="justify-content:flex-start">🛒 Ir a Ventas</Link>
                    <Link v-if="permisos.includes('pos')" href="/pos" class="btn gray btn-block" style="justify-content:flex-start">🧾 POS Visual</Link>
                    <Link v-if="permisos.includes('productos')" href="/productos" class="btn gray btn-block" style="justify-content:flex-start">📦 Admin Productos</Link>
                    <Link v-if="permisos.includes('reportes')" href="/reportes" class="btn gray btn-block" style="justify-content:flex-start">📊 Ver Reportes</Link>
                    <Link v-if="permisos.includes('configuracion')" href="/configuracion" class="btn gray btn-block" style="justify-content:flex-start">⚙️ Ajustes</Link>
                </div>
            </div>

            <div class="card">
                <h3 style="margin-bottom:10px">⚠️ Stock Bajo <span class="badge red">{{ alertas.stock_bajo }}</span></h3>
                <template v-if="props.stockBajoLista.length">
                    <div class="table-wrap">
                        <table>
                            <thead><tr><th>Producto</th><th>Stock</th><th>Mínimo</th></tr></thead>
                            <tbody>
                                <tr v-for="p in props.stockBajoLista" :key="p.descripcion"><td>{{ p.descripcion }}</td><td class="money-red bold">{{ p.stock }}</td><td>{{ p.minimo }}</td></tr>
                            </tbody>
                        </table>
                    </div>
                    <p class="small" style="margin-top:8px"><Link href="/inventario?filter=low_stock">Ver detalle completo en Inventario →</Link></p>
                </template>
                <p v-else class="empty">Sin productos bajo el mínimo ✔</p>
            </div>

            <div class="card">
                <h3 style="margin-bottom:10px">📅 Próximos a Vencer <span class="badge amber">{{ alertas.por_vencer }}</span></h3>
                <template v-if="props.porVencerLista.length">
                    <div class="table-wrap">
                        <table>
                            <thead><tr><th>Producto</th><th>Vence</th><th>Stock</th></tr></thead>
                            <tbody>
                                <tr v-for="p in props.porVencerLista" :key="p.descripcion"><td>{{ p.descripcion }}</td><td>{{ fmtFecha(p.fecha_vencimiento) }}</td><td>{{ p.cantidad }}</td></tr>
                            </tbody>
                        </table>
                    </div>
                    <p class="small" style="margin-top:8px"><Link href="/inventario?filter=expiring">Ver en Inventario →</Link></p>
                </template>
                <p v-else class="empty">Ningún lote próximo a vencer ✔</p>
            </div>
        </div>
    </div>
</template>

<style scoped>
.page-head { background: linear-gradient(135deg, #1e40af, #3b82f6 55%, #2563eb); color: #fff; border-radius: 16px; padding: 18px 20px; display: flex; align-items: center; gap: 14px; flex-wrap: wrap; margin-bottom: 16px; }
.page-head h1 { color: #fff; font-size: 20px; text-transform: uppercase; letter-spacing: .03em; margin: 0; }
.page-head .sub { opacity: .85; font-size: 13px; }
.page-head .muted { color: #bfdbfe; }
.grid-stats { display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: 14px; margin-bottom: 16px; }
.stat { background: #1e293b; border: 1px solid #334155; border-radius: 16px; padding: 16px; }
.stat .label { color: #94a3b8; font-size: 11px; font-weight: 800; text-transform: uppercase; letter-spacing: .06em; }
.stat .value { font-size: 26px; font-weight: 800; margin-top: 4px; }
.stat .hint { color: #94a3b8; font-size: 12px; margin-top: 2px; }
.dash-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 14px; }
.card { background: #1e293b; border: 1px solid #334155; border-radius: 16px; padding: 16px; }
.card h3 { margin: 0; font-size: 16px; }
.btn { display: inline-flex; align-items: center; justify-content: center; gap: 7px; border: 1px solid transparent; border-radius: 11px; padding: 9px 15px; font-weight: 700; font-size: 13px; cursor: pointer; background: #1e293b; color: #f8fafc; border-color: #334155; font-family: inherit; }
.btn:hover { filter: brightness(1.12); text-decoration: none; }
.btn.primary { background: #3b82f6; border-color: #3b82f6; color: #fff; }
.btn.gray { background: #1e293b; border-color: #334155; }
.btn-block { width: 100%; }
.badge { display: inline-flex; align-items: center; padding: 2px 9px; border-radius: 999px; font-size: 11px; font-weight: 700; color: #fff; vertical-align: middle; }
.badge.red { background: #ef4444; } .badge.amber { background: #f59e0b; color: #111; }
.table-wrap { overflow-x: auto; }
table { width: 100%; border-collapse: collapse; font-size: 13px; }
th { color: #94a3b8; text-transform: uppercase; font-size: 11px; text-align: left; padding: 10px; border-bottom: 1px solid #334155; }
td { padding: 10px; border-bottom: 1px solid rgba(51,65,85,.55); }
.money-red { color: #ef4444; } .bold { font-weight: 700; }
.empty { text-align: center; color: #94a3b8; padding: 26px 10px; margin: 0; }
.small { font-size: 12px; } .muted { color: #94a3b8; }
a { color: #3b82f6; text-decoration: none; } a:hover { text-decoration: underline; }
</style>
