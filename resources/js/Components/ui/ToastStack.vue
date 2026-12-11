<script setup>
import { AlertCircle, AlertTriangle, CheckCircle2, Info, X } from 'lucide-vue-next';
import { useUiStore } from '../../stores/ui';

const ui = useUiStore();
const iconos = { success: CheckCircle2, error: AlertCircle, warning: AlertTriangle, info: Info };
</script>

<template>
    <div class="toast-stack">
        <div
            v-for="t in ui.toasts" :key="t.id"
            class="toast" :class="`toast--${t.tipo}`"
            :role="t.tipo === 'error' ? 'alert' : 'status'"
        >
            <component :is="iconos[t.tipo] ?? Info" :size="18" class="toast__icon" aria-hidden="true" />
            <span class="toast__msg">{{ t.mensaje }}</span>
            <button type="button" class="toast__close" :aria-label="`Cerrar mensaje: ${t.mensaje}`" @click="ui.cerrar(t.id)">
                <X :size="15" />
            </button>
        </div>
    </div>
</template>

<style scoped>
.toast-stack {
    position: fixed; top: 16px; right: 16px; z-index: 90;
    display: flex; flex-direction: column; gap: 8px;
    pointer-events: none; max-width: min(420px, 90vw);
}
.toast {
    pointer-events: auto;
    display: flex; align-items: flex-start; gap: 10px;
    background: var(--surface); color: var(--fg);
    border: 1px solid var(--line-strong); border-left: 4px solid var(--brand);
    border-radius: 14px; padding: 12px 14px;
    font-size: 13px; font-weight: 600; box-shadow: var(--shadow-lg);
    animation: ui-toast-in .22s ease;
}
.toast--success { border-left-color: var(--success); }
.toast--success .toast__icon { color: var(--success-text); }
.toast--error { border-left-color: var(--danger); }
.toast--error .toast__icon { color: var(--danger-text); }
.toast--warning { border-left-color: var(--warning); }
.toast--warning .toast__icon { color: var(--warning-fg); }
.toast--info .toast__icon { color: var(--info); }
.toast__icon { flex: 0 0 auto; margin-top: 1px; }
.toast__msg { flex: 1; }
.toast__close {
    flex: 0 0 auto; display: inline-flex; padding: 2px; border-radius: 6px;
    border: 0; background: transparent; color: var(--muted); cursor: pointer;
}
.toast__close:hover { color: var(--fg); background: var(--surface-2); }
.toast__close:focus-visible { outline: none; box-shadow: 0 0 0 3px var(--ring); }
@keyframes ui-toast-in { from { opacity: 0; transform: translateY(-8px); } to { opacity: 1; transform: none; } }
@media (prefers-reduced-motion: reduce) { .toast { animation: none; } }
</style>
