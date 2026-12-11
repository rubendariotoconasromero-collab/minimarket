<script>
import AppLayout from '../../Layouts/AppLayout.vue';
export default { layout: AppLayout };
</script>

<script setup>
import { Link, router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';

const props = defineProps({
    clientes: { type: Object, required: true },
    filtros: { type: Object, required: true },
    total: { type: Number, default: 0 },
});

const inputCls = 'w-full rounded-xl border border-slate-600 bg-slate-900 px-3 py-2.5 text-slate-100 outline-none focus:border-blue-500';
const lblCls = 'mb-1 block text-xs font-bold uppercase tracking-wide text-slate-400';
const money = (n) => 'Bs ' + Number(n || 0).toLocaleString('es-BO', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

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
</script>

<template>
    <div>
        <div class="mb-5 flex flex-wrap items-center gap-3 rounded-2xl bg-gradient-to-r from-blue-800 via-blue-600 to-blue-500 p-5 text-white">
            <div>
                <h1 class="text-xl font-bold uppercase tracking-wide">Clientes</h1>
                <p class="text-sm text-blue-100">{{ props.total }} clientes registrados</p>
            </div>
            <div class="ml-auto flex gap-2">
                <button type="button" class="rounded-lg bg-emerald-600 px-4 py-2 text-sm font-bold hover:brightness-110" @click="abrirNuevo">+ Nuevo Cliente</button>
                <Link href="/creditos" class="rounded-lg bg-white/15 border border-slate-700 px-3 py-2 text-sm font-bold hover:bg-white/25">📒 Reporte de Saldos</Link>
            </div>
        </div>

        <form class="mb-4 flex flex-wrap items-center gap-2" @submit.prevent="filtrar">
            <input v-model="q" type="text" placeholder="Buscar por nombre o celular…" class="min-w-[220px] flex-1 rounded-xl border border-slate-600 bg-slate-900 px-3 py-2.5 text-slate-100 outline-none focus:border-blue-500">
            <select v-model="limit" :class="inputCls" style="width:auto" @change="filtrar">
                <option :value="10">10</option><option :value="25">25</option><option :value="50">50</option><option :value="100">100</option>
            </select>
            <button type="submit" class="rounded-xl bg-blue-600 px-4 py-2.5 font-bold text-white">Buscar</button>
            <Link v-if="props.filtros.q" href="/clientes" class="rounded-xl border border-slate-600 px-3 py-2.5 text-sm font-bold">Limpiar</Link>
        </form>

        <div class="overflow-x-auto rounded-2xl border border-slate-700 bg-white/15">
            <table class="w-full text-left text-sm">
                <thead>
                    <tr class="border-b border-slate-700 text-xs uppercase text-slate-400">
                        <th class="px-3 py-2">Nombre</th><th class="px-3 py-2">Celular</th><th class="px-3 py-2">Email</th>
                        <th class="px-3 py-2">NIT/CI</th><th class="px-3 py-2">Límite Crédito</th><th class="px-3 py-2">Saldo Actual</th>
                        <th class="px-3 py-2">Puntos</th><th class="px-3 py-2">Estado</th><th class="px-3 py-2">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="c in props.clientes.data" :key="c.id" class="border-b border-slate-700 hover:bg-blue-500/5">
                        <td class="px-3 py-2 font-semibold">{{ c.nombre }}</td>
                        <td class="px-3 py-2">{{ c.telefono || '—' }}</td>
                        <td class="px-3 py-2">{{ c.email || '—' }}</td>
                        <td class="px-3 py-2">{{ c.rfc || '—' }}</td>
                        <td class="px-3 py-2">{{ money(c.limite_credito) }}</td>
                        <td class="px-3 py-2 font-bold" :class="Number(c.saldo_actual) > 0 ? 'text-red-400' : 'text-emerald-400'">{{ money(c.saldo_actual) }}</td>
                        <td class="px-3 py-2">{{ c.puntos }} pts</td>
                        <td class="px-3 py-2"><span class="rounded-full px-2 py-0.5 text-xs font-bold text-white" :class="c.activo ? 'bg-emerald-600' : 'bg-slate-500'">{{ c.activo ? 'Activo' : 'Inactivo' }}</span></td>
                        <td class="whitespace-nowrap px-3 py-2">
                            <button type="button" class="rounded-lg border border-slate-600 px-2 py-1 text-xs font-bold" @click="abrirEdicion(c)">✏️ Editar</button>
                            <Link v-if="c.activo" :href="`/clientes/${c.id}`" method="delete" as="button" class="ml-1 rounded-lg bg-red-600 px-2 py-1 text-xs font-bold text-white" @click="confirm('¿Desactivar este cliente?') || $event.preventDefault()">✕</Link>
                        </td>
                    </tr>
                    <tr v-if="!props.clientes.data?.length"><td colspan="9" class="px-3 py-8 text-center text-slate-400">No se encontraron clientes</td></tr>
                </tbody>
            </table>
            <div class="flex items-center justify-end gap-2 px-4 py-3 text-sm text-slate-400">
                <span>Total {{ props.clientes.total }} · Página {{ props.clientes.current_page }} de {{ props.clientes.last_page }}</span>
                <Link v-if="props.clientes.prev_page_url" :href="pageUrl(props.clientes.current_page - 1)" class="rounded-lg border border-slate-600 px-3 py-1.5 font-bold">← Anterior</Link>
                <Link v-if="props.clientes.next_page_url" :href="pageUrl(props.clientes.current_page + 1)" class="rounded-lg border border-slate-600 px-3 py-1.5 font-bold">Siguiente →</Link>
            </div>
        </div>

        <div v-if="mostrandoModal" class="fixed inset-0 z-50 flex items-start justify-center bg-slate-950/70 p-4" @click.self="mostrandoModal = false">
            <div class="mt-14 w-full max-w-lg rounded-2xl border border-slate-700 bg-slate-800 p-6 text-slate-100">
                <h3 class="mb-3 text-lg font-semibold">{{ form.id ? 'Editar Cliente' : 'Nuevo Cliente' }}</h3>
                <form @submit.prevent="guardar">
                    <div class="grid gap-3 sm:grid-cols-2">
                        <div><label :class="lblCls">Nombre *</label><input v-model="form.nombre" type="text" required :class="inputCls"><p v-if="form.errors.nombre" class="mt-1 text-sm text-red-400">{{ form.errors.nombre }}</p></div>
                        <div><label :class="lblCls">NIT/CI</label><input v-model="form.rfc" type="text" :class="inputCls"></div>
                        <div><label :class="lblCls">Celular</label><input v-model="form.telefono" type="text" :class="inputCls"></div>
                        <div><label :class="lblCls">Email</label><input v-model="form.email" type="email" :class="inputCls"></div>
                        <div><label :class="lblCls">Límite de Crédito</label><input v-model="form.limite_credito" type="number" step="any" min="0" :class="inputCls"></div>
                        <div><label :class="lblCls">Puntos</label><input v-model="form.puntos" type="number" min="0" :class="inputCls"></div>
                        <div class="sm:col-span-2"><label :class="lblCls">Dirección</label><input v-model="form.direccion" type="text" :class="inputCls"></div>
                    </div>
                    <div class="mt-4 flex justify-end gap-2">
                        <button type="button" class="rounded-lg border border-slate-600 px-4 py-2 text-sm font-bold" @click="mostrandoModal = false">Cancelar</button>
                        <button type="submit" :disabled="form.processing" class="rounded-lg bg-blue-600 px-4 py-2 text-sm font-bold text-white disabled:opacity-60">Guardar</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</template>
