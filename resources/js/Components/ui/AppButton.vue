<script setup>
import { Link } from '@inertiajs/vue3';
import { computed, useAttrs } from 'vue';

const props = defineProps({
    variant: { type: String, default: 'primary' }, // primary|secondary|ghost|danger|success|outline|soft
    size: { type: String, default: 'md' }, // sm|md|lg|xl
    type: { type: String, default: 'button' },
    disabled: { type: Boolean, default: false },
    loading: { type: Boolean, default: false },
    block: { type: Boolean, default: false },
    icon: { type: [Object, Function], default: null },
    iconOnly: { type: Boolean, default: false },
    ariaLabel: { type: String, default: '' },
    as: { type: String, default: 'button' }, // button|link|a
    href: { type: String, default: '' },
});
const attrs = useAttrs();

if (props.iconOnly && !props.ariaLabel) {
    console.warn('[AppButton] iconOnly requiere ariaLabel.');
}

const componente = computed(() => (props.as === 'link' ? Link : props.as === 'a' ? 'a' : 'button'));
const clases = computed(() => [
    'ui-btn',
    `ui-btn--${props.variant}`,
    `ui-btn--${props.size}`,
    { 'ui-btn--block': props.block, 'ui-btn--icononly': props.iconOnly },
]);
const iconoSize = computed(() => ({ sm: 14, md: 16, lg: 18, xl: 20 }[props.size] ?? 16));
</script>

<template>
    <component
        :is="componente"
        :type="componente === 'button' ? type : undefined"
        :href="componente !== 'button' ? href : undefined"
        :disabled="componente === 'button' ? (disabled || loading) : undefined"
        :aria-label="iconOnly ? ariaLabel : undefined"
        :class="clases"
        v-bind="attrs"
    >
        <span v-if="loading" class="ui-btn__spinner" aria-hidden="true"></span>
        <component :is="icon" v-else-if="icon" :size="iconoSize" class="ui-btn__icon" aria-hidden="true" />
        <slot v-if="!iconOnly" />
    </component>
</template>

<style scoped>
.ui-btn {
    display: inline-flex; align-items: center; justify-content: center; gap: 8px;
    font-weight: 600; border-radius: var(--radius-control); border: 1px solid transparent;
    cursor: pointer; transition: background .15s, border-color .15s, color .15s, box-shadow .15s;
    white-space: nowrap; color: var(--fg); font-family: inherit; text-decoration: none;
}
.ui-btn:focus-visible { outline: none; box-shadow: 0 0 0 3px var(--ring); }
.ui-btn:disabled { opacity: .55; cursor: not-allowed; }
.ui-btn--block { width: 100%; }
.ui-btn--sm { padding: 6px 12px; font-size: 12px; border-radius: 10px; min-height: 32px; }
.ui-btn--md { padding: 9px 16px; font-size: 13px; min-height: 40px; }
.ui-btn--lg { padding: 12px 20px; font-size: 14px; min-height: 48px; border-radius: 14px; }
.ui-btn--xl { padding: 14px 24px; font-size: 15px; min-height: 56px; border-radius: 14px; }
.ui-btn--icononly { padding: 0; }
.ui-btn--icononly.ui-btn--sm { width: 32px; }
.ui-btn--icononly.ui-btn--md { width: 40px; }
.ui-btn--icononly.ui-btn--lg { width: 48px; }
.ui-btn--icononly.ui-btn--xl { width: 56px; }
.ui-btn__icon { flex: 0 0 auto; }

.ui-btn--primary { background: var(--brand-solid); border-color: var(--brand-solid); color: var(--brand-fg); box-shadow: var(--shadow-sm); }
.ui-btn--primary:hover:not(:disabled) { background: var(--brand-hover); border-color: var(--brand-hover); }
.ui-btn--secondary { background: var(--surface); border-color: var(--line-strong); color: var(--fg); box-shadow: var(--shadow-sm); }
.ui-btn--secondary:hover:not(:disabled) { background: var(--surface-2); }
.ui-btn--outline { background: transparent; border-color: var(--line-strong); color: var(--fg); }
.ui-btn--outline:hover:not(:disabled) { background: var(--surface-2); }
.ui-btn--soft { background: var(--brand-soft); border-color: transparent; color: var(--brand-text); }
.ui-btn--soft:hover:not(:disabled) { filter: brightness(1.06); }
.ui-btn--ghost { background: transparent; border-color: transparent; color: var(--fg-2); }
.ui-btn--ghost:hover:not(:disabled) { background: var(--surface-2); color: var(--fg); }
.ui-btn--danger { background: var(--danger-solid); border-color: var(--danger-solid); color: var(--danger-fg); }
.ui-btn--danger:hover:not(:disabled) { filter: brightness(1.08); }
.ui-btn--success { background: var(--success-solid); border-color: var(--success-solid); color: var(--success-fg); }
.ui-btn--success:hover:not(:disabled) { filter: brightness(1.08); }

.ui-btn__spinner {
    width: 15px; height: 15px; border-radius: 50%; flex: 0 0 auto;
    border: 2px solid color-mix(in srgb, currentColor 35%, transparent); border-top-color: currentColor;
    animation: ui-spin .7s linear infinite;
}
@keyframes ui-spin { to { transform: rotate(360deg); } }
@media (prefers-reduced-motion: reduce) { .ui-btn__spinner { animation: none; } }
</style>
