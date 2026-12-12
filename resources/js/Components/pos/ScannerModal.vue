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
let sesion = 0;

function detener() {
    sesion++;
    try { controls?.stop(); } catch (_) {}
    controls = null;
}

async function iniciar() {
    const actual = ++sesion;
    error.value = '';
    await nextTick();
    if (!videoEl.value || actual !== sesion) return;
    try {
        const reader = new BrowserMultiFormatReader();
        const captura = await reader.decodeFromVideoDevice(undefined, videoEl.value, (result) => {
            if (!result || actual !== sesion) return;
            detener();
            emit('codigo', result.getText());
            emit('update:modelValue', false);
        });
        // El primer fotograma puede leerse antes de recibir los controles de la cámara.
        if (actual === sesion) controls = captura;
        else captura.stop();
    } catch (e) {
        if (actual === sesion) error.value = 'No se pudo abrir la cámara (usa el lector USB o escribe el código).';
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
