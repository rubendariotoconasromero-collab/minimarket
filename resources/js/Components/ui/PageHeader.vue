<script setup>
defineProps({
    title: { type: String, required: true },
    subtitle: { type: String, default: '' },
    icon: { type: [Object, Function], default: null },
});
</script>

<template>
    <header class="ui-pagehead">
        <div v-if="$slots.breadcrumbs" class="ui-pagehead__crumbs">
            <slot name="breadcrumbs" />
        </div>
        <div class="ui-pagehead__main">
            <span v-if="icon" class="ui-pagehead__icon" aria-hidden="true">
                <component :is="icon" :size="22" />
            </span>
            <div class="min-w-0">
                <h1 class="ui-pagehead__title">{{ title }}</h1>
                <p v-if="subtitle" class="ui-pagehead__sub">{{ subtitle }}</p>
            </div>
        </div>
        <div v-if="$slots.actions" class="ui-pagehead__actions">
            <slot name="actions" />
        </div>
    </header>
</template>

<style scoped>
.ui-pagehead { display: flex; align-items: flex-start; gap: 16px; flex-wrap: wrap; margin-bottom: 20px; }
.ui-pagehead__crumbs { flex-basis: 100%; font-size: 12.5px; color: var(--muted); }
.ui-pagehead__main { display: flex; align-items: center; gap: 12px; min-width: 0; }
.ui-pagehead__icon {
    width: 44px; height: 44px; border-radius: 12px; flex: 0 0 auto;
    background: var(--brand-soft); color: var(--brand-text);
    display: flex; align-items: center; justify-content: center;
}
.ui-pagehead__title { font-size: 24px; font-weight: 700; letter-spacing: -0.02em; color: var(--fg); margin: 0; }
.ui-pagehead__sub { margin: 4px 0 0; font-size: 13.5px; color: var(--muted); }
.ui-pagehead__actions { margin-left: auto; display: flex; gap: 8px; flex-wrap: wrap; align-items: center; }
</style>
