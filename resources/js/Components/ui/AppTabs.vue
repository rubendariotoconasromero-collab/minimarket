<script setup>
import { Link } from '@inertiajs/vue3';
import { nextTick, ref } from 'vue';

const props = defineProps({
    tabs: { type: Array, default: () => [] }, // [{ value, label, href?, disabled? }]
    mode: { type: String, default: 'local' }, // local|url
});
const model = defineModel({ type: String, default: '' });
const botones = ref([]);

function activa(tab) {
    return model.value === tab.value;
}

function enfocar(i) {
    nextTick(() => botones.value[i]?.focus());
}

function onKeydown(e, idx) {
    if (!['ArrowRight', 'ArrowLeft', 'Home', 'End'].includes(e.key)) return;
    const disponibles = props.tabs.map((t, i) => (t.disabled ? -1 : i)).filter((i) => i >= 0);
    if (!disponibles.length) return;
    let destino;
    if (e.key === 'Home') destino = disponibles[0];
    else if (e.key === 'End') destino = disponibles[disponibles.length - 1];
    else {
        const pos = disponibles.indexOf(idx);
        const paso = e.key === 'ArrowRight' ? 1 : -1;
        destino = disponibles[(pos + paso + disponibles.length) % disponibles.length];
    }
    e.preventDefault();
    enfocar(destino);
    if (props.mode === 'local') model.value = props.tabs[destino].value;
}
</script>

<template>
    <div>
        <div class="ui-tabs" role="tablist" :aria-label="$attrs['aria-label'] || 'Pestañas'">
            <template v-for="(tab, i) in tabs" :key="String(tab.value)">
                <Link
                    v-if="mode === 'url' && tab.href"
                    :href="tab.href"
                    role="tab"
                    :aria-selected="activa(tab)"
                    class="ui-tab"
                    :class="{ 'ui-tab--active': activa(tab), 'ui-tab--disabled': tab.disabled }"
                    @keydown="onKeydown($event, i)"
                >{{ tab.label }}</Link>
                <button
                    v-else
                    ref="botones"
                    type="button"
                    role="tab"
                    :aria-selected="activa(tab)"
                    :tabindex="activa(tab) ? 0 : -1"
                    :disabled="tab.disabled"
                    class="ui-tab"
                    :class="{ 'ui-tab--active': activa(tab), 'ui-tab--disabled': tab.disabled }"
                    @click="model = tab.value"
                    @keydown="onKeydown($event, i)"
                >{{ tab.label }}</button>
            </template>
        </div>
        <slot :value="model" />
    </div>
</template>

<style scoped>
.ui-tabs { display: flex; gap: 4px; flex-wrap: wrap; margin-bottom: 16px; border-bottom: 1px solid var(--line); }
.ui-tab {
    appearance: none; border: 0; border-bottom: 2px solid transparent; background: transparent;
    color: var(--fg-2); font: inherit; font-size: 13.5px; font-weight: 650;
    padding: 10px 14px; cursor: pointer; text-decoration: none; min-height: 44px;
    display: inline-flex; align-items: center; border-radius: 10px 10px 0 0;
}
.ui-tab:hover:not(.ui-tab--disabled) { background: var(--surface-2); text-decoration: none; }
.ui-tab:focus-visible { outline: none; box-shadow: inset 0 0 0 3px var(--ring); }
.ui-tab--active { color: var(--brand); border-bottom-color: var(--brand); }
.ui-tab--disabled { opacity: .45; cursor: not-allowed; }
</style>
