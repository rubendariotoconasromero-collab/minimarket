<script setup>
import { computed } from 'vue';
import { money } from '../../lib/api';
import { usePosStore } from '../../stores/pos';
import AppButton from '../ui/AppButton.vue';
import AppModal from '../ui/AppModal.vue';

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
    <AppModal
        :model-value="props.modelValue"
        title="Seleccionar precio / paquete"
        size="sm"
        @update:model-value="(v) => emit('update:modelValue', v)"
    >
        <p class="desc">{{ pos.productoPendiente?.descripcion }}</p>
        <div class="opciones">
            <AppButton
                v-for="(op, i) in opciones" :key="i"
                variant="secondary"
                block
                class="opcion"
                @click="elegir(op)"
            >
                <span class="opcion__nombre">{{ op.nombre }}</span>
                <b class="num">{{ money(op.precio) }}</b>
            </AppButton>
        </div>
        <template #footer>
            <AppButton variant="ghost" @click="emit('update:modelValue', false)">Cancelar</AppButton>
        </template>
    </AppModal>
</template>

<style scoped>
.desc { margin: 0 0 12px; font-size: 13.5px; color: var(--muted); }
.opciones { display: flex; flex-direction: column; gap: 8px; }
.opcion { justify-content: space-between; min-height: 48px; }
.opcion__nombre { overflow: hidden; text-overflow: ellipsis; }
.num { font-variant-numeric: tabular-nums; }
</style>
