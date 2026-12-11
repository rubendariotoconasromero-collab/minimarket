<script setup>
import { Minus, Plus } from 'lucide-vue-next';
import { ref, watch } from 'vue';
import { money } from '../../lib/api';
import { usePosStore } from '../../stores/pos';
import AppButton from '../ui/AppButton.vue';
import AppField from '../ui/AppField.vue';
import AppInput from '../ui/AppInput.vue';
import AppModal from '../ui/AppModal.vue';

const props = defineProps({ modelValue: { type: Boolean, default: false } });
const emit = defineEmits(['update:modelValue']);

const pos = usePosStore();
const cantidad = ref(1);
const importe = ref(0);
const precioUnitario = ref(0);
const error = ref('');

watch(() => props.modelValue, (open) => {
    if (open) {
        cantidad.value = 1;
        precioUnitario.value = Number(pos.precioPendiente || 0);
        importe.value = precioUnitario.value;
        error.value = '';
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
    if (c <= 0) { error.value = 'Ingresa una cantidad válida.'; return; }
    pos.aceptarCantidad(c, precioUnitario.value);
    emit('update:modelValue', false);
}
</script>

<template>
    <AppModal
        :model-value="props.modelValue"
        title="¿Cantidad del producto?"
        size="sm"
        @update:model-value="(v) => emit('update:modelValue', v)"
    >
        <p class="desc">
            {{ pos.productoPendiente?.descripcion }} · Precio unitario:
            <b class="num precio">{{ money(precioUnitario) }}</b>
        </p>
        <AppField label="Cantidad (kg)" class="mb-3">
            <div class="qty-row">
                <AppButton variant="secondary" icon-only :icon="Minus" aria-label="Disminuir cantidad" @click="cantidad = Math.max(0, Number(cantidad) - 0.5); alCambiarCantidad();" />
                <AppInput v-model="cantidad" type="number" step="any" min="0" class="qty-input" inputmode="decimal" @input="alCambiarCantidad" />
                <AppButton variant="secondary" icon-only :icon="Plus" aria-label="Aumentar cantidad" @click="cantidad = Number(cantidad) + 0.5; alCambiarCantidad();" />
            </div>
        </AppField>
        <AppField label="Importe actual (Bs) — opcional, ajusta el precio" hint="Al escribir el importe se recalcula el precio por kilo.">
            <AppInput v-model="importe" type="number" step="any" min="0" inputmode="decimal" @input="alCambiarImporte" />
        </AppField>
        <p v-if="error" class="error">{{ error }}</p>
        <template #footer>
            <AppButton variant="ghost" @click="emit('update:modelValue', false)">Cancelar</AppButton>
            <AppButton variant="success" @click="aceptar">Aceptar</AppButton>
        </template>
    </AppModal>
</template>

<style scoped>
.desc { margin: 0 0 12px; font-size: 13.5px; color: var(--muted); }
.precio { color: var(--success-text); }
.num { font-variant-numeric: tabular-nums; }
.qty-row { display: flex; align-items: center; gap: 8px; }
.qty-input { width: 140px; text-align: center; }
.error { margin: 6px 0 0; font-size: 12.5px; font-weight: 700; color: var(--danger-text); }
</style>
