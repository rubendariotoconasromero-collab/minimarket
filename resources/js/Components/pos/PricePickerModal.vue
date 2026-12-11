<script setup>
import { computed } from 'vue';
import { money } from '../../lib/api';
import { usePosStore } from '../../stores/pos';

const props = defineProps({ modelValue: { type: Boolean, default: false } });
const emit = defineEmits(['update:modelValue']);

const pos = usePosStore();
const opciones = computed(() => pos.productoPendiente ? pos.opcionesPrecio(pos.productoPendiente) : []);

function elegir(op) {
    pos.elegirPrecio(op.precio, op.extra, op.mult);
    emit('update:modelValue', false);
}
</script>

<template>
    <div v-if="props.modelValue" class="fixed inset-0 z-50 flex items-start justify-center bg-slate-950/70 p-4" @click.self="emit('update:modelValue', false)">
        <div class="my-10 w-full max-w-md rounded-2xl border border-slate-700 bg-slate-800 p-6 text-slate-100">
            <h3 class="mb-1 text-lg font-semibold">Seleccionar precio / paquete</h3>
            <p class="mb-3 text-sm text-slate-400">{{ pos.productoPendiente?.descripcion }}</p>
            <div class="flex flex-col gap-2">
                <button
                    v-for="(op, i) in opciones" :key="i" type="button"
                    class="flex items-center justify-between rounded-xl border border-slate-600 bg-slate-900 px-4 py-3 font-bold hover:border-blue-500"
                    @click="elegir(op)"
                >
                    <span>{{ op.nombre }}</span><span>{{ money(op.precio) }}</span>
                </button>
            </div>
            <div class="mt-4 flex justify-end">
                <button type="button" class="rounded-lg border border-slate-600 px-4 py-2 text-sm font-bold" @click="emit('update:modelValue', false)">Cancelar</button>
            </div>
        </div>
    </div>
</template>
