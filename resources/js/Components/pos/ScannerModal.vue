<script setup>
import { BrowserMultiFormatReader } from '@zxing/browser';
import { nextTick, onBeforeUnmount, ref, watch } from 'vue';
import AppButton from '../ui/AppButton.vue';
import AppModal from '../ui/AppModal.vue';

const props = defineProps({ modelValue: { type: Boolean, default: false } });
const emit = defineEmits(['update:modelValue', 'codigo']);

const videoEl = ref(null);
const error = ref('');
let controls = null;
let reader = null;

async function detener() {
    try { controls?.stop(); } catch (_) {}
    controls = null;
    reader = null;
}

async function iniciar() {
    error.value = '';
    await nextTick();
    if (!videoEl.value) return;
    try {
        reader = new BrowserMultiFormatReader();
        controls = await reader.decodeFromInputVideoDevice(undefined, videoEl.value, (result) => {
            if (result) {
                const texto = result.getText();
                detener();
                emit('codigo', texto);
                emit('update:modelValue', false);
            }
        });
    } catch (e) {
        error.value = 'No se pudo abrir la cámara (usa el lector USB o escribe el código).';
    }
}

watch(() => props.modelValue, (open) => {
    if (open) iniciar();
    else detener();
});

onBeforeUnmount(detener);

function cerrar() {
    detener();
    emit('update:modelValue', false);
}
</script>

<template>
    <AppModal
        :model-value="props.modelValue"
        title="Escaneando código"
        @update:model-value="(v) => { if (!v) cerrar(); }"
    >
        <p class="desc">Centra el código de barras dentro del recuadro para leerlo automáticamente.</p>
        <video ref="videoEl" class="video" autoplay muted playsinline></video>
        <p v-if="error" class="error">{{ error }}</p>
        <template #footer>
            <AppButton variant="secondary" @click="cerrar">Detener Cámara</AppButton>
        </template>
    </AppModal>
</template>

<style scoped>
.desc { margin: 0 0 12px; font-size: 13.5px; color: var(--muted); }
.video { width: 100%; border-radius: 14px; background: black; border: 1px solid var(--line); }
.error { margin: 10px 0 0; font-size: 13px; font-weight: 700; color: var(--warning-fg); }
</style>
