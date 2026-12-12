<script setup>
import { Minus, Plus, Scale } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import { money } from '../../lib/api';
import { escucharPeso, IP_BALANZA } from '../../lib/balanza';
import { importeItem, usePosStore } from '../../stores/pos';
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
const automatico = ref(false);
const lectura = ref({});
const importeMedido = computed(() => importeItem({
    cantidad: lectura.value.kg, precio: precioUnitario.value,
}));

watch([() => props.modelValue, () => pos.productoPendiente, () => pos.precioPendiente], ([open]) => {
    automatico.value = open && pos.config.bascula_habilitada;
    cantidad.value = automatico.value ? '' : 1;
    precioUnitario.value = Number(pos.precioPendiente || 0);
    importe.value = automatico.value ? '' : precioUnitario.value;
    error.value = '';
}, { immediate: true });

watch([automatico, () => pos.productoPendiente, () => pos.config.bascula_ip], ([activo, producto, ip], _, limpiar) => {
    lectura.value = {};
    if (!activo || !producto) return;
    limpiar(escucharPeso(ip || IP_BALANZA, (dato) => { lectura.value = dato; }));
}, { immediate: true });

function cambiarModo() {
    error.value = '';
    precioUnitario.value = Number(pos.precioPendiente || 0);
    cantidad.value = '';
    importe.value = '';
    automatico.value = !automatico.value;
}

function alCambiarCantidad() {
    importe.value = importeItem({ cantidad: parseFloat(cantidad.value) || 0, precio: precioUnitario.value });
}
function alCambiarImporte() {
    const c = parseFloat(cantidad.value) || 0;
    const imp = parseFloat(importe.value) || 0;
    if (c > 0) precioUnitario.value = imp / c;
}
function aceptar() {
    if (automatico.value && !(lectura.value.vence > Date.now())) return;
    const c = automatico.value ? lectura.value.kg : parseFloat(cantidad.value);
    if (!(c > 0)) { error.value = 'Ingresa una cantidad válida.'; return; }
    pos.aceptarCantidad(c, precioUnitario.value);
    emit('update:modelValue', false);
}
</script>

<template>
    <AppModal
        :model-value="props.modelValue"
        title="Venta por kilo"
        size="sm"
        @update:model-value="(v) => emit('update:modelValue', v)"
    >
        <p class="desc">
            {{ pos.productoPendiente?.descripcion }} ·
            <b class="num precio">{{ money(precioUnitario) }}/kg</b>
        </p>
        <div v-if="automatico" class="balanza" :class="{ estable: lectura.vence }">
            <div class="estado" role="status"><Scale :size="18" /> {{ lectura.estado }}</div>
            <div class="medidas num">
                <div>
                    <span>Peso</span>
                    <strong>{{ lectura.kg == null ? '—' : lectura.kg.toFixed(3).replace('.', ',') }} kg</strong>
                </div>
                <div>
                    <span>Importe</span>
                    <strong>{{ lectura.kg == null ? '—' : money(importeMedido) }}</strong>
                </div>
            </div>
        </div>
        <template v-else>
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
        </template>
        <AppButton v-if="pos.config.bascula_habilitada" class="mt-3" variant="secondary" size="sm" @click="cambiarModo">
            {{ automatico ? 'Ingresar peso manualmente' : 'Usar balanza' }}
        </AppButton>
        <p v-if="error" class="error">{{ error }}</p>
        <template #footer>
            <AppButton variant="ghost" @click="emit('update:modelValue', false)">Cancelar</AppButton>
            <AppButton variant="success" :disabled="automatico && !lectura.vence" @click="aceptar">
                {{ automatico ? 'Agregar al ticket' : 'Aceptar' }}
            </AppButton>
        </template>
    </AppModal>
</template>

<style scoped>
.desc { margin: 0 0 12px; font-size: 13.5px; color: var(--muted); }
.precio { color: var(--success-text); }
.num { font-variant-numeric: tabular-nums; }
.balanza { background: var(--surface-sunken); padding: 16px; border-radius: var(--radius-control); }
.estado { display: flex; align-items: center; gap: 7px; color: var(--warning-fg); font-size: 14px; font-weight: 600; }
.medidas { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 12px; margin-top: 14px; }
.medidas span { display: block; font-size: 13px; color: var(--muted); }
.medidas strong { font-size: 24px; }
.estable .estado, .estable .medidas div:last-child strong { color: var(--success-text); }
.qty-row { display: flex; align-items: center; gap: 8px; }
.qty-input { width: 140px; text-align: center; }
.error { margin: 6px 0 0; font-size: 12.5px; font-weight: 700; color: var(--danger-text); }
</style>
