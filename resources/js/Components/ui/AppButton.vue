<script setup>
import { computed } from 'vue';

const props = defineProps({
    variant: { type: String, default: 'primary' }, // primary|secondary|ghost|danger|success
    size: { type: String, default: 'md' }, // sm|md|lg
    type: { type: String, default: 'button' },
    disabled: { type: Boolean, default: false },
    loading: { type: Boolean, default: false },
    block: { type: Boolean, default: false },
});

const clases = computed(() => [
    'ui-btn',
    `ui-btn--${props.variant}`,
    `ui-btn--${props.size}`,
    { 'ui-btn--block': props.block },
]);
</script>

<template>
    <button :type="type" :disabled="disabled || loading" :class="clases">
        <span v-if="loading" class="ui-btn__spinner" aria-hidden="true"></span>
        <slot />
    </button>
</template>

<style scoped>
.ui-btn {
    display: inline-flex; align-items: center; justify-content: center; gap: 8px;
    font-weight: 600; border-radius: 12px; border: 1px solid transparent;
    cursor: pointer; transition: background .15s, border-color .15s, color .15s, box-shadow .15s;
    white-space: nowrap; color: var(--text);
}
.ui-btn:focus-visible { outline: none; box-shadow: 0 0 0 3px var(--ring); }
.ui-btn:disabled { opacity: .55; cursor: not-allowed; }
.ui-btn--block { width: 100%; }
.ui-btn--sm { padding: 6px 12px; font-size: 12px; border-radius: 10px; min-height: 32px; }
.ui-btn--md { padding: 9px 16px; font-size: 13px; min-height: 40px; }
.ui-btn--lg { padding: 12px 20px; font-size: 14px; min-height: 48px; border-radius: 14px; }

.ui-btn--primary { background: var(--brand); border-color: var(--brand); color: #fff; box-shadow: var(--shadow-sm); }
.ui-btn--primary:hover:not(:disabled) { background: var(--brand-hover); border-color: var(--brand-hover); }
.ui-btn--secondary { background: var(--surface); border-color: var(--border-strong); color: var(--text); box-shadow: var(--shadow-sm); }
.ui-btn--secondary:hover:not(:disabled) { background: var(--surface-2); }
.ui-btn--ghost { background: transparent; border-color: transparent; color: var(--text-2); }
.ui-btn--ghost:hover:not(:disabled) { background: var(--surface-2); color: var(--text); }
.ui-btn--danger { background: var(--danger); border-color: var(--danger); color: #fff; }
.ui-btn--danger:hover:not(:disabled) { filter: brightness(1.08); }
.ui-btn--success { background: var(--success); border-color: var(--success); color: #fff; }
.ui-btn--success:hover:not(:disabled) { filter: brightness(1.08); }

.ui-btn__spinner {
    width: 15px; height: 15px; border-radius: 50%;
    border: 2px solid rgba(255, 255, 255, .35); border-top-color: #fff;
    animation: ui-spin .7s linear infinite; flex: 0 0 auto;
}
@keyframes ui-spin { to { transform: rotate(360deg); } }
@media (prefers-reduced-motion: reduce) { .ui-btn__spinner { animation: none; } }
</style>
