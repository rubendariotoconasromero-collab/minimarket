<script setup>
defineProps({
    title: { type: String, required: true },
    subtitle: { type: String, default: '' },
});
</script>

<template>
    <header class="ui-pagehead">
        <div class="min-w-0">
            <h1 class="ui-pagehead__title">{{ title }}</h1>
            <p v-if="subtitle" class="ui-pagehead__sub">{{ subtitle }}</p>
        </div>
        <div v-if="$slots.actions" class="ui-pagehead__actions">
            <slot name="actions" />
        </div>
    </header>
</template>

<style scoped>
.ui-pagehead { display: flex; align-items: flex-start; gap: 16px; flex-wrap: wrap; margin-bottom: 20px; }
.ui-pagehead__title { font-size: 24px; font-weight: 700; letter-spacing: -0.02em; color: var(--text); margin: 0; }
.ui-pagehead__sub { margin: 4px 0 0; font-size: 13.5px; color: var(--muted); }
.ui-pagehead__actions { margin-left: auto; display: flex; gap: 8px; flex-wrap: wrap; align-items: center; }
</style>
