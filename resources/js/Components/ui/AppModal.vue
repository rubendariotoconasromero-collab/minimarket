<script setup>
import { nextTick, onBeforeUnmount, ref, watch } from 'vue';

const props = defineProps({
    modelValue: { type: Boolean, default: false },
    title: { type: String, default: '' },
    wide: { type: Boolean, default: false },
});
const emit = defineEmits(['update:modelValue']);

const panelRef = ref(null);

function cerrar() { emit('update:modelValue', false); }

function onKeydown(e) {
    if (e.key === 'Escape' && props.modelValue) cerrar();
}

watch(() => props.modelValue, async (open) => {
    if (open) {
        document.addEventListener('keydown', onKeydown);
        await nextTick();
        panelRef.value?.querySelector('input:not([type=hidden]), select, textarea')?.focus();
    } else {
        document.removeEventListener('keydown', onKeydown);
    }
});

onBeforeUnmount(() => document.removeEventListener('keydown', onKeydown));
</script>

<template>
    <div v-if="modelValue" class="ui-modal-backdrop" @click.self="cerrar">
        <div ref="panelRef" class="ui-modal" :class="{ 'ui-modal--wide': wide }" role="dialog" aria-modal="true" :aria-label="title">
            <div v-if="title || $slots.header" class="ui-modal__head">
                <slot name="header"><h3 class="ui-modal__title">{{ title }}</h3></slot>
                <button type="button" class="ui-modal__close" aria-label="Cerrar" @click="cerrar">✕</button>
            </div>
            <div class="ui-modal__body">
                <slot />
            </div>
            <div v-if="$slots.footer" class="ui-modal__foot">
                <slot name="footer" />
            </div>
        </div>
    </div>
</template>

<style scoped>
.ui-modal-backdrop {
    position: fixed; inset: 0; z-index: 50;
    background: rgba(2, 6, 23, .55); backdrop-filter: blur(4px);
    display: flex; align-items: flex-start; justify-content: center;
    padding: 24px 12px; overflow-y: auto;
}
.ui-modal {
    width: 100%; max-width: 560px; margin-top: 4vh;
    background: var(--surface); color: var(--text);
    border: 1px solid var(--border); border-radius: 20px;
    box-shadow: var(--shadow-lg);
    animation: ui-modal-in .2s ease;
}
.ui-modal--wide { max-width: 880px; }
@keyframes ui-modal-in { from { opacity: 0; transform: translateY(-8px); } to { opacity: 1; transform: none; } }
@media (prefers-reduced-motion: reduce) { .ui-modal { animation: none; } }
.ui-modal__head { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 18px 20px 0; }
.ui-modal__title { font-size: 17px; font-weight: 700; margin: 0; }
.ui-modal__close { border: 0; background: transparent; color: var(--muted); font-size: 16px; cursor: pointer; padding: 6px; border-radius: 8px; }
.ui-modal__close:hover { color: var(--text); background: var(--surface-2); }
.ui-modal__body { padding: 16px 20px 20px; }
.ui-modal__foot { display: flex; justify-content: flex-end; gap: 8px; flex-wrap: wrap; padding: 0 20px 20px; }
</style>
