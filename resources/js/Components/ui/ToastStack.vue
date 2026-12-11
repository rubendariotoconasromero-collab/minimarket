<script setup>
import { useUiStore } from '../../stores/ui';

const ui = useUiStore();
</script>

<template>
    <div class="toast-stack" aria-live="polite">
        <div
            v-for="t in ui.toasts" :key="t.id"
            class="toast" :class="`toast--${t.tipo}`"
            @click="ui.cerrar(t.id)"
        >{{ t.mensaje }}</div>
    </div>
</template>

<style scoped>
.toast-stack {
    position: fixed; top: 16px; right: 16px; z-index: 90;
    display: flex; flex-direction: column; gap: 8px;
    pointer-events: none; max-width: min(420px, 90vw);
}
.toast {
    pointer-events: auto; cursor: pointer;
    background: var(--surface); color: var(--text);
    border: 1px solid var(--border-strong); border-left: 4px solid var(--brand);
    border-radius: 14px; padding: 12px 16px;
    font-size: 13px; font-weight: 600; box-shadow: var(--shadow-lg);
    animation: ui-toast-in .22s ease;
}
.toast--success { border-left-color: var(--success); }
.toast--error { border-left-color: var(--danger); }
.toast--warning { border-left-color: var(--warning); }
@keyframes ui-toast-in { from { opacity: 0; transform: translateY(-8px); } to { opacity: 1; transform: none; } }
@media (prefers-reduced-motion: reduce) { .toast { animation: none; } }
</style>
