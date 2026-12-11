<script setup>
import { ref, watch } from 'vue';
import { money } from '../../lib/api';
import { usePosStore } from '../../stores/pos';

const props = defineProps({ modelValue: { type: Boolean, default: false } });
const emit = defineEmits(['update:modelValue']);

const pos = usePosStore();
const cantidad = ref(1);
const importe = ref(0);
const precioUnitario = ref(0);
const inputCls = 'w-full rounded-xl border border-slate-600 bg-slate-900 px-3 py-2.5 text-slate-100 outline-none focus:border-blue-500';
const lblCls = 'mb-1 block text-xs font-bold uppercase tracking-wide text-slate-400';

watch(() => props.modelValue, (open) => {
    if (open) {
        cantidad.value = 1;
        precioUnitario.value = Number(pos.precioPendiente || 0);
        importe.value = precioUnitario.value;
    }
});

function alCambiarCantidad() {
    importe.value = Number(((parseFloat(cantidad.value) || 0) * precioUnitario.value).toFixed(2));
}
function alCambiarImporte() {
    const c = parseFloat(cantidad.value) || 0;
    const imp = parseFloat(importe.value) || 0;
    if (c > 0) precioUnitario.value = imp / c;
}
function aceptar() {
    const c = parseFloat(cantidad.value) || 0;
    if (c <= 0) { alert('Ingresa una cantidad válida'); return; }
    pos.aceptarCantidad(c, precioUnitario.value);
    emit('update:modelValue', false);
}
</script>

<template>
    <div v-if="props.modelValue" class="fixed inset-0 z-50 flex items-start justify-center bg-slate-950/70 p-4" @click.self="emit('update:modelValue', false)">
        <div class="my-10 w-full max-w-md rounded-2xl border border-slate-700 bg-slate-800 p-6 text-slate-100">
            <h3 class="mb-1 text-lg font-semibold">¿Cantidad del producto?</h3>
            <p class="mb-3 text-sm text-slate-400">
                {{ pos.productoPendiente?.descripcion }} · Precio unitario:
                <b class="text-emerald-400">{{ money(precioUnitario) }}</b>
            </p>
            <label class="mb-3 block">
                <span :class="lblCls">Cantidad (kg)</span>
                <span class="flex items-center gap-2">
                    <button type="button" class="rounded-lg border border-slate-600 bg-slate-900 px-3 py-2 font-bold" @click="cantidad = Math.max(0, Number(cantidad) - 0.5); alCambiarCantidad();">−</button>
                    <input v-model="cantidad" type="number" step="any" :class="inputCls + ' text-center'" style="width:130px" @input="alCambiarCantidad">
                    <button type="button" class="rounded-lg border border-slate-600 bg-slate-900 px-3 py-2 font-bold" @click="cantidad = Number(cantidad) + 0.5; alCambiarCantidad();">+</button>
                </span>
            </label>
            <label class="block">
                <span :class="lblCls">Importe actual (Bs) — opcional, ajusta el precio</span>
                <input v-model="importe" type="number" step="any" :class="inputCls" @input="alCambiarImporte">
                <span class="mt-1 block text-xs text-slate-400">Al escribir el importe se recalcula el precio por kilo.</span>
            </label>
            <div class="mt-4 flex justify-end gap-2">
                <button type="button" class="rounded-lg border border-slate-600 px-4 py-2 text-sm font-bold" @click="emit('update:modelValue', false)">Cancelar</button>
                <button type="button" class="rounded-lg bg-emerald-600 px-4 py-2 text-sm font-bold text-white hover:bg-emerald-500" @click="aceptar">✓ Aceptar</button>
            </div>
        </div>
    </div>
</template>
