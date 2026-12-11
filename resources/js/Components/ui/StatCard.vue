<script setup>
defineProps({
    label: { type: String, required: true },
    value: { type: [String, Number], required: true },
    hint: { type: String, default: '' },
    icon: { type: [Object, Function], default: null },
    tone: { type: String, default: 'default' }, // default|brand|success|danger|warning
});
</script>

<template>
    <section class="stat-card" :class="`stat-card--${tone}`">
        <span v-if="icon || $slots.icon" class="stat-card__icon" aria-hidden="true">
            <slot name="icon"><component :is="icon" :size="20" /></slot>
        </span>
        <div class="min-w-0">
            <div class="stat-card__label">{{ label }}</div>
            <div class="stat-card__value num">{{ value }}</div>
            <div v-if="hint || $slots.default" class="stat-card__hint">
                <slot>{{ hint }}</slot>
            </div>
        </div>
    </section>
</template>

<style scoped>
.stat-card {
    display: flex; align-items: flex-start; gap: 14px;
    background: var(--surface); border: 1px solid var(--line);
    border-radius: var(--radius-lg); padding: 18px 20px; box-shadow: var(--shadow-sm);
}
.stat-card__icon {
    width: 42px; height: 42px; border-radius: 12px; flex: 0 0 auto;
    background: var(--surface-2); color: var(--fg-2);
    display: flex; align-items: center; justify-content: center;
}
.stat-card--brand .stat-card__icon { background: var(--brand-soft); color: var(--brand-text); }
.stat-card--success .stat-card__icon { background: var(--success-soft); color: var(--success-text); }
.stat-card--danger .stat-card__icon { background: var(--danger-soft); color: var(--danger-text); }
.stat-card--warning .stat-card__icon { background: var(--warning-soft); color: var(--warning-fg); }
.stat-card__label { font-size: 11px; font-weight: 700; letter-spacing: .06em; text-transform: uppercase; color: var(--muted); }
.stat-card__value { font-size: 26px; font-weight: 750; letter-spacing: -0.02em; margin-top: 4px; color: var(--fg); }
.stat-card__hint { font-size: 12.5px; color: var(--muted); margin-top: 2px; }
</style>
