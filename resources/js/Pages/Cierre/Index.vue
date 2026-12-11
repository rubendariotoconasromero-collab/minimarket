<script>
import AppLayout from '../../Layouts/AppLayout.vue';
export default { layout: AppLayout };
</script>

<script setup>
import { Link, router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

const props = defineProps({
    tab: { type: String, default: 'realizar' },
    turno: { type: Object, default: null },
    resumen: { type: Object, default: null },
    fondoConfigurado: { type: Number, default: 250 },
    historial: { type: Array, default: () => [] },
    filtros: { type: Object, required: true },
    usuarios: { type: Array, default: () => [] },
    turnoPrint: { type: Object, default: null },
    resumenPrint: { type: Object, default: null },
    nombreNegocio: { type: String, default: 'Minimarket' },
});

const money = (n) => 'Bs ' + Number(n || 0).toLocaleString('es-BO', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

const fUsuario = ref(props.filtros.usuario_id ?? 0);
const fDesde = ref(props.filtros.desde ?? '');
const fHasta = ref(props.filtros.hasta ?? '');
function filtrarHistorial() {
    router.get('/cierre-caja', { tab: 'historial', usuario_id: fUsuario.value, desde: fDesde.value, hasta: fHasta.value }, { preserveState: true });
}

// Arqueo
const denominaciones = [200, 100, 50, 20, 10, 5, 2, 1];
const cantDen = ref(Object.fromEntries(denominaciones.map((d) => [d, 0])));
const monedas = ref(0);
const efectivoReal = ref('');
const totalDenominaciones = computed(() =>
    denominaciones.reduce((s, d) => s + (Number(cantDen.value[d]) || 0) * d, 0) + (parseFloat(monedas.value) || 0));
const diferencia = computed(() => {
    const real = parseFloat(efectivoReal.value);
    if (isNaN(real) || !props.resumen) return 0;
    return Math.round((real - props.resumen.efectivo_esperado) * 100) / 100;
});

const formAbrir = useForm({ fondo_inicial: props.fondoConfigurado });
const formCerrar = useForm({ efectivo_real: '' });
</script>

<template>
    <div>
        <div v-if="props.turnoPrint && props.resumenPrint" class="mb-4 rounded-2xl border border-slate-700 bg-slate-800 p-4">
            <div class="flex flex-wrap items-center gap-2">
                <h3 class="font-semibold">Resumen del Turno #{{ props.turnoPrint.id }}</h3>
                <span class="flex-1"></span>
                <button type="button" class="rounded-lg bg-emerald-600 px-3 py-1.5 text-xs font-bold text-white" @click="window.print()">🖨 Imprimir Ticket</button>
                <Link href="/cierre-caja?tab=historial" class="rounded-lg border border-slate-600 px-3 py-1.5 text-xs font-bold">← Historial</Link>
            </div>
            <div id="ticketPrint" class="mx-auto mt-4 w-[80mm] bg-white p-3 text-xs text-slate-900 print:block">
                <div class="text-center text-sm font-extrabold">{{ props.nombreNegocio }}</div>
                <div class="text-center">CIERRE DE CAJA #{{ props.turnoPrint.id }}</div>
                <div>Apertura: {{ new Date(props.turnoPrint.fecha_apertura).toLocaleString('es-BO') }}</div>
                <div>Cierre: {{ new Date(props.turnoPrint.fecha_cierre).toLocaleString('es-BO') }}</div>
                <hr class="my-2">
                <div class="flex justify-between"><span>Ventas (nº)</span><span>{{ props.resumenPrint.n_ventas }}</span></div>
                <div class="flex justify-between"><span>Total Ventas</span><span>{{ money(props.resumenPrint.total_ventas_bruto) }}</span></div>
                <div class="flex justify-between"><span>Efectivo</span><span>{{ money(props.resumenPrint.por_metodo?.efectivo) }}</span></div>
                <div class="flex justify-between"><span>QR</span><span>{{ money(props.resumenPrint.por_metodo?.qr) }}</span></div>
                <div class="flex justify-between"><span>Tarjeta</span><span>{{ money(props.resumenPrint.por_metodo?.tarjeta) }}</span></div>
                <div class="flex justify-between"><span>Crédito</span><span>{{ money(props.resumenPrint.por_metodo?.credito) }}</span></div>
                <div class="flex justify-between"><span>Gastos</span><span>- {{ money(props.resumenPrint.gastos) }}</span></div>
                <div class="flex justify-between"><span>Devoluciones</span><span>- {{ money(props.resumenPrint.total_devoluciones) }}</span></div>
                <hr class="my-2">
                <div class="flex justify-between"><span>Fondo inicial</span><span>{{ money(props.turnoPrint.fondo_inicial) }}</span></div>
                <div class="flex justify-between"><span>Esperado (efectivo)</span><span>{{ money(props.turnoPrint.efectivo_esperado) }}</span></div>
                <div class="flex justify-between"><span>Real contado</span><span>{{ money(props.turnoPrint.efectivo_real) }}</span></div>
                <div class="flex justify-between font-extrabold"><span>Diferencia</span><span>{{ money(props.turnoPrint.diferencia) }}</span></div>
            </div>
        </div>

        <div class="mb-5 rounded-2xl bg-gradient-to-r from-blue-800 via-blue-600 to-blue-500 p-5 text-white">
            <h1 class="text-xl font-bold uppercase tracking-wide">Cierre de Caja</h1>
            <p class="text-sm text-blue-100">Arqueo y cierre del turno de caja</p>
        </div>

        <div class="mb-4 flex gap-2">
            <Link href="/cierre-caja?tab=realizar" class="rounded-xl border border-slate-600 px-4 py-2 text-sm font-bold" :class="props.tab === 'realizar' ? 'bg-blue-600 text-white' : 'text-slate-300'">Realizar Cierre</Link>
            <Link href="/cierre-caja?tab=historial" class="rounded-xl border border-slate-600 px-4 py-2 text-sm font-bold" :class="props.tab === 'historial' ? 'bg-blue-600 text-white' : 'text-slate-300'">Historial de Cierres</Link>
        </div>

        <template v-if="props.tab === 'historial'">
            <form class="mb-4 flex flex-wrap items-center gap-2" @submit.prevent="filtrarHistorial">
                <select v-model="fUsuario" class="w-auto rounded-xl border border-slate-600 bg-slate-900 px-3 py-2.5 text-slate-100">
                    <option :value="0">Todos los usuarios</option>
                    <option v-for="u in props.usuarios" :key="u.id" :value="u.id">{{ u.nombre }}</option>
                </select>
                <input v-model="fDesde" type="date" class="w-auto rounded-xl border border-slate-600 bg-slate-900 px-3 py-2.5 text-slate-100">
                <input v-model="fHasta" type="date" class="w-auto rounded-xl border border-slate-600 bg-slate-900 px-3 py-2.5 text-slate-100">
                <button type="submit" class="rounded-xl bg-blue-600 px-4 py-2.5 font-bold text-white">Filtrar</button>
            </form>

            <div class="overflow-x-auto rounded-2xl border border-slate-700 bg-slate-800">
                <table class="w-full text-left text-sm">
                    <thead>
                        <tr class="border-b border-slate-700 text-xs uppercase text-slate-400">
                            <th class="px-3 py-2">Apertura</th><th class="px-3 py-2">Cierre</th><th class="px-3 py-2">Usuario</th>
                            <th class="px-3 py-2">Nº Ventas</th><th class="px-3 py-2">Inicial</th><th class="px-3 py-2">Efectivo</th>
                            <th class="px-3 py-2">QR</th><th class="px-3 py-2">Tarjeta</th><th class="px-3 py-2">Crédito</th>
                            <th class="px-3 py-2">Gastos</th><th class="px-3 py-2">Esperado</th><th class="px-3 py-2">Dinero Real</th>
                            <th class="px-3 py-2">Total Ventas</th><th class="px-3 py-2">Diferencia</th><th class="px-3 py-2">Acción</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="t in props.historial" :key="t.id" class="border-b border-slate-700">
                            <td class="px-3 py-2">{{ new Date(t.fecha_apertura).toLocaleString('es-BO') }}</td>
                            <td class="px-3 py-2">{{ new Date(t.fecha_cierre).toLocaleString('es-BO') }}</td>
                            <td class="px-3 py-2">{{ t.usuario }}</td>
                            <td class="px-3 py-2">{{ t.resumen_calculado?.n_ventas ?? 0 }}</td>
                            <td class="px-3 py-2">{{ money(t.fondo_inicial) }}</td>
                            <td class="px-3 py-2">{{ money(t.resumen_calculado?.por_metodo?.efectivo) }}</td>
                            <td class="px-3 py-2">{{ money(t.resumen_calculado?.por_metodo?.qr) }}</td>
                            <td class="px-3 py-2">{{ money(t.resumen_calculado?.por_metodo?.tarjeta) }}</td>
                            <td class="px-3 py-2">{{ money(t.resumen_calculado?.por_metodo?.credito) }}</td>
                            <td class="px-3 py-2">{{ money(t.resumen_calculado?.gastos) }}</td>
                            <td class="px-3 py-2 font-bold">{{ money(t.efectivo_esperado) }}</td>
                            <td class="px-3 py-2 font-bold">{{ money(t.efectivo_real) }}</td>
                            <td class="px-3 py-2">{{ money(t.total_ventas) }}</td>
                            <td class="px-3 py-2 font-bold" :class="Number(t.diferencia) < 0 ? 'text-red-400' : 'text-emerald-400'">{{ money(t.diferencia) }}</td>
                            <td class="px-3 py-2"><Link :href="`/cierre-caja?cierre=${t.id}`" class="rounded-lg border border-slate-600 px-2 py-1 text-xs font-bold">🖨 Ticket</Link></td>
                        </tr>
                        <tr v-if="!props.historial.length"><td colspan="15" class="px-3 py-8 text-center text-slate-400">No se encontraron cierres de caja en este periodo.<br><span class="text-xs">Tip: por defecto se muestran los últimos 30 días.</span></td></tr>
                    </tbody>
                </table>
            </div>
        </template>

        <template v-else>
            <div v-if="!props.turno" class="rounded-2xl border border-slate-700 bg-slate-800 p-10 text-center">
                <div class="text-5xl">🔒</div>
                <h3 class="mt-3 text-lg font-semibold">No hay caja abierta</h3>
                <p class="mx-auto mt-1 max-w-md text-sm text-slate-400">Abre un turno de caja para registrar ventas. El fondo inicial se toma de la configuración.</p>
                <form class="mt-4 inline-flex flex-wrap items-center justify-center gap-2" @submit.prevent="formAbrir.post('/cierre-caja/abrir', { preserveScroll: true })">
                    <input v-model="formAbrir.fondo_inicial" type="number" step="any" min="0" class="w-36 rounded-xl border border-slate-600 bg-slate-900 px-3 py-2.5 text-slate-100" aria-label="Fondo inicial">
                    <button type="submit" :disabled="formAbrir.processing" class="rounded-xl bg-emerald-600 px-5 py-2.5 font-bold text-white disabled:opacity-60">Abrir Caja</button>
                </form>
            </div>

            <div v-else class="grid gap-4 lg:grid-cols-3">
                <div class="rounded-2xl border border-slate-700 bg-slate-800 p-5">
                    <h3 class="mb-2 font-semibold">Ventas del turno <span class="rounded bg-blue-600 px-2 py-0.5 text-xs font-bold text-white">{{ props.resumen.n_ventas }}</span></h3>
                    <div class="flex justify-between py-0.5"><span class="text-slate-400">Total Ventas</span><b>{{ money(props.resumen.total_ventas_bruto) }}</b></div>
                    <div class="flex justify-between py-0.5"><span class="text-slate-400">Total Devoluciones</span><span class="text-red-400">- {{ money(props.resumen.total_devoluciones) }}</span></div>
                    <div class="flex justify-between py-0.5"><span class="text-slate-400">Total Gastos</span><span class="text-red-400">- {{ money(props.resumen.gastos) }}</span></div>
                    <hr class="my-2 border-slate-700">
                    <h4 class="mb-1 font-semibold">Ventas por Método de Pago</h4>
                    <div class="flex justify-between py-0.5 text-slate-300"><span>Efectivo</span><span>{{ money(props.resumen.por_metodo.efectivo) }}</span></div>
                    <div class="flex justify-between py-0.5 text-slate-300"><span>Tarjeta</span><span>{{ money(props.resumen.por_metodo.tarjeta) }}</span></div>
                    <div class="flex justify-between py-0.5 text-slate-300"><span>QR</span><span>{{ money(props.resumen.por_metodo.qr) }}</span></div>
                    <div class="flex justify-between py-0.5 text-slate-300"><span>Crédito</span><span>{{ money(props.resumen.por_metodo.credito) }}</span></div>
                    <hr class="my-2 border-slate-700">
                    <div class="flex justify-between py-0.5 font-bold"><span>Total Neto:</span><span>{{ money(props.resumen.total_neto) }}</span></div>
                </div>

                <div class="rounded-2xl border border-slate-700 bg-slate-800 p-5">
                    <h3 class="mb-2 font-semibold">Otros Movimientos del Turno</h3>
                    <h4 class="mb-1 text-sm font-semibold text-slate-300">Abonos de Créditos</h4>
                    <div class="flex justify-between py-0.5 text-slate-300"><span>Abonos en Efectivo:</span><span class="text-emerald-400">+ {{ money(props.resumen.abonos_efectivo) }}</span></div>
                    <div class="flex justify-between py-0.5 text-slate-300"><span>Abonos en QR:</span><span>+ {{ money(props.resumen.abonos_qr) }}</span></div>
                    <hr class="my-2 border-slate-700">
                    <h4 class="mb-1 text-sm font-semibold text-slate-300">Devoluciones</h4>
                    <div class="flex justify-between py-0.5 text-slate-300"><span>En Efectivo:</span><span class="text-red-400">- {{ money(props.resumen.devoluciones.efectivo) }}</span></div>
                    <div class="flex justify-between py-0.5 text-slate-300"><span>En QR:</span><span>- {{ money(props.resumen.devoluciones.qr) }}</span></div>
                    <div class="flex justify-between py-0.5 text-slate-300"><span>En Tarjeta:</span><span>- {{ money(props.resumen.devoluciones.tarjeta) }}</span></div>
                </div>

                <div class="rounded-2xl border border-slate-700 bg-slate-800 p-5">
                    <h3 class="mb-2 font-semibold">Realizar Cierre de Caja</h3>
                    <h4 class="mb-1 text-sm font-semibold text-slate-300">Dinero en Caja</h4>
                    <div class="flex justify-between py-0.5 text-slate-300"><span>Fondo Inicial:</span><span>{{ money(props.turno.fondo_inicial) }}</span></div>
                    <div class="flex justify-between py-0.5 text-slate-300"><span>Ventas en efectivo:</span><span>+ {{ money(props.resumen.por_metodo.efectivo) }}</span></div>
                    <div class="flex justify-between py-0.5 text-slate-300"><span>Abonos en efectivo:</span><span>+ {{ money(props.resumen.abonos_efectivo) }}</span></div>
                    <div class="flex justify-between py-0.5 text-slate-300"><span>Gastos del turno:</span><span class="text-red-400">- {{ money(props.resumen.gastos) }}</span></div>
                    <div class="flex justify-between py-0.5 text-slate-300"><span>Devoluciones de efectivo:</span><span class="text-red-400">- {{ money(props.resumen.devoluciones.efectivo) }}</span></div>
                    <div class="flex justify-between border-t border-dashed border-slate-600 py-1 text-base font-bold"><span>Efectivo esperado:</span><span>{{ money(props.resumen.efectivo_esperado) }}</span></div>

                    <form @submit.prevent="formCerrar.post('/cierre-caja/cerrar')" data-confirm="¿Cerrar la caja del turno? Esta acción no se puede deshacer.">
                        <h4 class="mb-2 mt-3 text-sm font-semibold">Arqueo de Caja (Bolivianos)</h4>
                        <div class="grid grid-cols-3 gap-2">
                            <div v-for="d in denominaciones" :key="d">
                                <label class="mb-0.5 block text-xs text-slate-400">Bs {{ d }} ×</label>
                                <input v-model="cantDen[d]" type="number" min="0" class="w-full rounded-lg border border-slate-600 bg-slate-900 px-2 py-1.5 text-slate-100" @input="efectivoReal = totalDenominaciones.toFixed(2)">
                            </div>
                            <div><label class="mb-0.5 block text-xs text-slate-400">Monedas Bs</label><input v-model="monedas" type="number" step="any" min="0" class="w-full rounded-lg border border-slate-600 bg-slate-900 px-2 py-1.5 text-slate-100" @input="efectivoReal = totalDenominaciones.toFixed(2)"></div>
                        </div>
                        <div class="mt-3"><label class="mb-1 block text-xs font-bold uppercase text-slate-400">Efectivo Real (contado)</label>
                            <input v-model="efectivoReal" type="number" step="any" min="0" required class="w-full rounded-xl border border-slate-600 bg-slate-900 px-3 py-2.5 text-slate-100"></div>
                        <div class="mt-2 flex justify-between"><span class="text-slate-400">Diferencia:</span><b :class="diferencia < 0 ? 'text-red-400' : 'text-emerald-400'">{{ money(diferencia) }}</b></div>
                        <button type="submit" :disabled="formCerrar.processing" class="mt-3 w-full rounded-xl bg-red-600 py-3 font-bold text-white disabled:opacity-60">🔒 Cerrar Caja</button>
                    </form>
                </div>
            </div>
        </template>

        <style>
            @media print {
                body * { visibility: hidden; }
                #ticketPrint, #ticketPrint * { visibility: visible; }
                #ticketPrint { position: absolute; left: 0; top: 0; width: 80mm; }
            }
        </style>
    </div>
</template>
