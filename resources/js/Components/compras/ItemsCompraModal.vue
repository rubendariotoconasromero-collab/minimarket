<script setup>
import { router } from '@inertiajs/vue3';
import { ref, watch } from 'vue';
import { buscarProductos, money } from '../../lib/api';

const props = defineProps({
    modelValue: { type: Boolean, default: false },
    titulo: { type: String, required: true },
    url: { type: String, required: true },
    proveedores: { type: Array, default: () => [] },
    conVencimiento: { type: Boolean, default: false },
    mostrarNotas: { type: Boolean, default: false },
    proveedorRequerido: { type: Boolean, default: false },
});
const emit = defineEmits(['update:modelValue']);

const proveedorId = ref('');
const notas = ref('');
const buscar = ref('');
const resultados = ref([]);
const mostrarResultados = ref(false);
const items = ref([]);
let timer = null;

watch(() => props.modelValue, (open) => {
    if (open) {
        proveedorId.value = '';
        notas.value = '';
        buscar.value = '';
        items.value = [];
        resultados.value = [];
    }
});

async function buscarProducto() {
    resultados.value = await buscarProductos(buscar.value, { limit: 15 });
    mostrarResultados.value = true;
}
function onEscribir() { clearTimeout(timer); timer = setTimeout(buscarProducto, 220); }

function agregar(p) {
    const ex = items.value.find((i) => i.producto_id === p.id);
    if (ex) ex.cantidad += 1;
    else items.value.push({
        producto_id: p.id, descripcion: p.descripcion, codigo_barras: p.codigo_barras,
        cantidad: 1, costo: Number(p.precio_costo || 0), fecha_vencimiento: '',
    });
    mostrarResultados.value = false;
    buscar.value = '';
}

function total() {
    return items.value.reduce((s, i) => s + Number(i.cantidad || 0) * Number(i.costo || 0), 0);
}

function enviar() {
    router.post(props.url, {
        proveedor_id: proveedorId.value || null,
        notas: notas.value,
        items_json: JSON.stringify(items.value.map((i) => ({
            producto_id: i.producto_id, cantidad: i.cantidad, costo: i.costo,
            fecha_vencimiento: i.fecha_vencimiento || null,
        }))),
    }, {
        preserveScroll: true,
        onSuccess: () => emit('update:modelValue', false),
    });
}
function cerrar() { emit('update:modelValue', false); }
</script>

<template>
    <div v-if="props.modelValue" class="fixed inset-0 z-50 flex items-start justify-center overflow-auto bg-slate-950/70 p-4" @click.self="cerrar">
        <div class="my-6 w-full max-w-3xl rounded-2xl border border-slate-700 bg-slate-800 p-6 text-slate-100">
            <h3 class="mb-3 text-lg font-semibold">{{ props.titulo }}</h3>
            <form @submit.prevent="enviar">
                <div class="mb-3 grid gap-3 sm:grid-cols-2">
                    <div>
                        <label class="mb-1 block text-xs font-bold uppercase tracking-wide text-slate-400">Proveedor {{ props.proveedorRequerido ? '*' : '' }}</label>
                        <select v-model="proveedorId" :required="props.proveedorRequerido" class="w-full rounded-xl border border-slate-600 bg-slate-900 px-3 py-2.5">
                            <option value="">{{ props.proveedorRequerido ? '-- Elige proveedor --' : '— Sin proveedor —' }}</option>
                            <option v-for="p in props.proveedores" :key="p.id" :value="p.id">{{ p.nombre }}</option>
                        </select>
                    </div>
                    <div class="relative">
                        <label class="mb-1 block text-xs font-bold uppercase tracking-wide text-slate-400">Buscar producto</label>
                        <input v-model="buscar" type="text" placeholder="Buscar / escanear…" class="w-full rounded-xl border border-slate-600 bg-slate-900 px-3 py-2.5" autocomplete="off" @input="onEscribir" @keydown.enter.prevent="async () => { await buscarProducto(); if (resultados[0]) agregar(resultados[0]); }">
                        <div v-if="mostrarResultados" class="absolute left-0 right-0 top-full z-30 mt-1 max-h-64 overflow-auto rounded-xl border border-slate-600 bg-slate-900 shadow-2xl">
                            <div v-for="p in resultados" :key="p.id" class="cursor-pointer border-b border-slate-700 px-3 py-2 hover:bg-blue-500/10" @click="agregar(p)">
                                <b>{{ p.descripcion }}</b> <span class="text-xs text-slate-400">{{ p.codigo_barras || '' }} · Costo {{ money(p.precio_costo) }}</span>
                            </div>
                            <div v-if="!resultados.length" class="px-3 py-3 text-slate-400">Sin resultados</div>
                        </div>
                    </div>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead>
                            <tr class="border-b border-slate-700 text-xs uppercase text-slate-400">
                                <th class="px-2 py-2">Producto</th><th class="px-2 py-2">Cantidad</th><th class="px-2 py-2">Costo</th>
                                <th v-if="props.conVencimiento" class="px-2 py-2">Vence (lote)</th>
                                <th class="px-2 py-2">Subtotal</th><th class="px-2 py-2"></th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="(it, i) in items" :key="i" class="border-b border-slate-700">
                                <td class="px-2 py-2"><b>{{ it.descripcion }}</b><br><span class="text-xs text-slate-400">{{ it.codigo_barras || '' }}</span></td>
                                <td class="px-2 py-2"><input v-model="it.cantidad" type="number" step="any" min="0" class="w-24 rounded-lg border border-slate-600 bg-slate-900 px-2 py-1.5"></td>
                                <td class="px-2 py-2"><input v-model="it.costo" type="number" step="any" min="0" class="w-24 rounded-lg border border-slate-600 bg-slate-900 px-2 py-1.5"></td>
                                <td v-if="props.conVencimiento" class="px-2 py-2"><input v-model="it.fecha_vencimiento" type="date" class="rounded-lg border border-slate-600 bg-slate-900 px-2 py-1.5"></td>
                                <td class="px-2 py-2 font-bold">{{ money(it.cantidad * it.costo) }}</td>
                                <td class="px-2 py-2"><button type="button" class="rounded-lg bg-red-600 px-2 py-1 text-xs font-bold text-white" @click="items.splice(i, 1)">✕</button></td>
                            </tr>
                            <tr v-if="!items.length"><td :colspan="props.conVencimiento ? 6 : 5" class="px-2 py-6 text-center text-slate-400">Agrega productos</td></tr>
                        </tbody>
                    </table>
                </div>

                <div v-if="props.mostrarNotas" class="mt-3">
                    <label class="mb-1 block text-xs font-bold uppercase tracking-wide text-slate-400">Notas</label>
                    <input v-model="notas" type="text" placeholder="Notas de la compra" class="w-full rounded-xl border border-slate-600 bg-slate-900 px-3 py-2.5">
                </div>

                <p class="mt-3 font-bold">Total: {{ money(total()) }}</p>
                <div class="mt-4 flex justify-end gap-2">
                    <button type="button" class="rounded-lg border border-slate-600 px-4 py-2 text-sm font-bold" @click="cerrar">Cancelar</button>
                    <button type="submit" :disabled="!items.length" class="rounded-lg bg-blue-600 px-4 py-2 text-sm font-bold text-white disabled:opacity-50">✓ Confirmar</button>
                </div>
            </form>
        </div>
    </div>
</template>
