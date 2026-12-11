<script setup>
import { BrowserMultiFormatReader } from '@zxing/browser';
import { nextTick, onBeforeUnmount, ref, watch } from 'vue';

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
    <div v-if="props.modelValue" class="fixed inset-0 z-50 flex items-start justify-center bg-slate-950/70 p-4" @click.self="cerrar">
        <div class="my-10 w-full max-w-md rounded-2xl border border-slate-700 bg-slate-800 p-6 text-slate-100">
            <h3 class="mb-2 text-lg font-semibold">📷 Escaneando código</h3>
            <p class="mb-3 text-sm text-slate-400">Centra el código de barras dentro del recuadro para leerlo automáticamente.</p>
            <video ref="videoEl" class="w-full rounded-xl bg-black" autoplay muted playsinline></video>
            <p v-if="error" class="mt-2 text-sm font-bold text-amber-400">{{ error }}</p>
            <div class="mt-4 flex justify-end">
                <button type="button" class="rounded-lg border border-slate-600 px-4 py-2 text-sm font-bold" @click="cerrar">Detener Cámara</button>
            </div>
        </div>
    </div>
</template>
