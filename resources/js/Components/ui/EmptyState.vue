<script setup>
import { Inbox } from 'lucide-vue-next';

defineProps({
    title: { type: String, required: true },
    hint: { type: String, default: '' },
});
</script>

<template>
    <div class="ui-empty" role="status">
        <span class="ui-empty__icon" aria-hidden="true">
            <slot name="icon"><Inbox :size="22" /></slot>
        </span>
        <p class="ui-empty__title">{{ title }}</p>
        <p v-if="hint" class="ui-empty__hint">{{ hint }}</p>
        <slot />
    </div>
</template>

<style scoped>
.ui-empty {
    display: flex; flex-direction: column; align-items: center; gap: 4px;
    padding: 28px 16px; text-align: center;
}
.ui-empty__icon {
    width: 44px; height: 44px; border-radius: 14px; margin-bottom: 6px;
    background: var(--surface-2); border: 1px solid var(--border);
    color: var(--muted);
    display: flex; align-items: center; justify-content: center;
}
.ui-empty__title { margin: 0; font-size: 14px; font-weight: 650; color: var(--text-2); }
.ui-empty__hint { margin: 0; font-size: 12.5px; color: var(--muted); }
</style>
