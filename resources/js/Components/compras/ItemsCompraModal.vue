<script setup>
import { router } from '@inertiajs/vue3';
import { Search, Trash2 } from 'lucide-vue-next';
import { ref, watch } from 'vue';
import { buscarProductos, money } from '../../lib/api';
import { crearColaSecuencial } from '../../lib/colaSecuencial';
import { resolverEnter } from '../../lib/resolverEnter';
import { useUiStore } from '../../stores/ui';
import AppButton from '../ui/AppButton.vue';
import AppCombobox from '../ui/AppCombobox.vue';
import AppField from '../ui/AppField.vue';
import AppInput from '../ui/AppInput.vue';
import AppModal from '../ui/AppModal.vue';
import AppSelect from '../ui/AppSelect.vue';
import EmptyState from '../ui/EmptyState.vue';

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

const ui = useUiStore();
const proveedorId = ref('');
const notas = ref('');
const items = ref([]);
const comboBuscar = ref(null);
const encolarEnter = crearColaSecuencial();

watch(() => props.modelValue, (open) => {
    if (open) {
        proveedorId.value = '';
        notas.value = '';
        items.value = [];
    }
});

function buscarProductosEnVivo(texto) {
    return buscarProductos(texto, { limit: 15 });
}

function agregar(p) {
    const ex = items.value.find((i) => i.producto_id === p.id);
    if (ex) ex.cantidad += 1;
    else items.value.push({
        producto_id: p.id, descripcion: p.descripcion, codigo_barras: p.codigo_barras,
        cantidad: 1, costo: Number(p.precio_costo || 0), fecha_vencimiento: '',
    });
}

function onEnterBuscar(texto) {
    const valor = String(texto ?? '').trim();
    if (!valor) return;
    encolarEnter(() => procesarEnter(valor));
}

async function procesarEnter(texto) {
    const rows = await buscarProductos(texto, { limit: 15 });
    const resultado = resolverEnter(texto, rows);
    if (resultado.tipo === 'producto') agregar(resultado.producto);
    else if (resultado.tipo === 'lista') comboBuscar.value?.mostrarResultados(texto, rows);
    else ui.warning(`No se encontró: ${texto}`);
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
    <AppModal
        :model-value="props.modelValue"
        :title="props.titulo"
        size="xl"
        @update:model-value="(v) => emit('update:modelValue', v)"
    >
        <form id="items-compra-form" @submit.prevent="enviar">
            <div class="grid gap-3 sm:grid-cols-2">
                <AppField :label="`Proveedor ${props.proveedorRequerido ? '*' : ''}`">
                    <AppSelect v-model="proveedorId" :required="props.proveedorRequerido">
                        <option value="">{{ props.proveedorRequerido ? '-- Elige proveedor --' : '— Sin proveedor —' }}</option>
                        <option v-for="p in props.proveedores" :key="p.id" :value="p.id">{{ p.nombre }}</option>
                    </AppSelect>
                </AppField>
                <AppField label="Buscar producto">
                    <AppCombobox
                        ref="comboBuscar"
                        :search="buscarProductosEnVivo"
                        clear-on-submit
                        placeholder="Buscar / escanear…"
                        @select="agregar"
                        @submit-query="onEnterBuscar"
                    >
                        <template #prefix><Search :size="16" /></template>
                        <template #option="{ option: p }">
                            <span class="resultado__info">
                                <b>{{ p.descripcion }}</b>
                                <span class="muted text-xs">{{ p.codigo_barras || '' }} · Costo {{ money(p.precio_costo) }}</span>
                            </span>
                        </template>
                    </AppCombobox>
                </AppField>
            </div>

            <div class="overflow-x-auto mt-3">
                <table class="items-table">
                    <thead>
                        <tr>
                            <th>Producto</th><th>Cantidad</th><th>Costo</th>
                            <th v-if="props.conVencimiento">Vence (lote)</th>
                            <th class="right">Subtotal</th><th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="(it, i) in items" :key="i">
                            <td>
                                <b>{{ it.descripcion }}</b><br>
                                <span class="muted text-xs">{{ it.codigo_barras || '' }}</span>
                            </td>
                            <td><AppInput v-model="it.cantidad" type="number" step="any" min="0" class="w-24" aria-label="Cantidad" /></td>
                            <td><AppInput v-model="it.costo" type="number" step="any" min="0" class="w-24" aria-label="Costo" /></td>
                            <td v-if="props.conVencimiento"><AppInput v-model="it.fecha_vencimiento" type="date" aria-label="Vencimiento" /></td>
                            <td class="right num bold">{{ money(it.cantidad * it.costo) }}</td>
                            <td><AppButton variant="danger" size="sm" icon-only :icon="Trash2" aria-label="Quitar ítem" @click="items.splice(i, 1)" /></td>
                        </tr>
                        <tr v-if="!items.length">
                            <td :colspan="props.conVencimiento ? 6 : 5" class="empty-cell">
                                <EmptyState title="Agrega productos" hint="Busca por nombre o escanea un código" />
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <AppField v-if="props.mostrarNotas" label="Notas" class="mt-3">
                <AppInput v-model="notas" type="text" placeholder="Notas de la compra" />
            </AppField>

            <p class="total">Total: <b class="num">{{ money(total()) }}</b></p>
        </form>
        <template #footer>
            <AppButton variant="ghost" @click="cerrar">Cancelar</AppButton>
            <AppButton type="submit" form="items-compra-form" :disabled="!items.length">Confirmar</AppButton>
        </template>
    </AppModal>
</template>

<style scoped>
.resultado__info { display: flex; flex-direction: column; gap: 2px; min-width: 0; }
.items-table { width: 100%; border-collapse: collapse; font-size: 13px; }
.items-table th { text-align: left; padding: 7px 8px; font-size: 11px; text-transform: uppercase; color: var(--muted); border-bottom: 1px solid var(--line); background: var(--surface-2); }
.items-table td { padding: 6px 8px; border-bottom: 1px solid var(--line); }
.right { text-align: right; }
.num { font-variant-numeric: tabular-nums; }
.bold { font-weight: 700; }
.muted { color: var(--muted); }
.text-xs { font-size: 12px; }
.empty-cell { padding: 0 !important; }
.total { margin: 12px 0 0; font-size: 16px; font-weight: 700; color: var(--fg); }
</style>
