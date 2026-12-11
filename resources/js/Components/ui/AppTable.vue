<script setup>
import { computed } from 'vue';
import AppSkeleton from './AppSkeleton.vue';
import EmptyState from './EmptyState.vue';

const props = defineProps({
    columns: { type: Array, default: () => [] }, // [{ key, label, align?, width?, class? }]
    rows: { type: Array, default: () => [] },
    rowKey: { type: String, default: 'id' },
    loading: { type: Boolean, default: false },
    emptyTitle: { type: String, default: 'Sin datos' },
    emptyHint: { type: String, default: '' },
    dense: { type: Boolean, default: false },
    stickyHeader: { type: Boolean, default: false },
    clickable: { type: Boolean, default: false },
});
const emit = defineEmits(['row-click']);

const claseAlineacion = (col) => (col.align === 'right' ? 'text-right' : col.align === 'center' ? 'text-center' : '');
const claveFila = (row, i) => row?.[props.rowKey] ?? i;
const esVacio = computed(() => !props.loading && props.rows.length === 0);
</script>

<template>
    <div class="ui-table-wrap" :class="{ 'ui-table-wrap--sticky': stickyHeader }">
        <table class="ui-table" :class="{ 'ui-table--dense': dense }">
            <thead v-if="columns.length">
                <tr>
                    <th
                        v-for="col in columns" :key="col.key"
                        :style="col.width ? { width: col.width } : undefined"
                        :class="[claseAlineacion(col), col.class]"
                    >{{ col.label }}</th>
                </tr>
            </thead>
            <tbody>
                <template v-if="loading">
                    <tr v-for="i in 3" :key="`sk-${i}`">
                        <td :colspan="Math.max(columns.length, 1)"><AppSkeleton :lines="1" /></td>
                    </tr>
                </template>
                <template v-else-if="!esVacio">
                    <tr
                        v-for="(row, i) in rows" :key="claveFila(row, i)"
                        :class="{ 'ui-table__row--clickable': clickable }"
                        @click="clickable && emit('row-click', row, i)"
                    >
                        <td v-for="col in columns" :key="col.key" :class="[claseAlineacion(col), col.class]">
                            <slot :name="`cell-${col.key}`" :row="row" :value="row?.[col.key]" :index="i">
                                {{ row?.[col.key] ?? '—' }}
                            </slot>
                        </td>
                    </tr>
                </template>
                <tr v-else>
                    <td :colspan="Math.max(columns.length, 1)" class="ui-table__empty">
                        <slot name="empty">
                            <EmptyState :title="emptyTitle" :hint="emptyHint" />
                        </slot>
                    </td>
                </tr>
            </tbody>
        </table>
    </div>
</template>

<style scoped>
.ui-table-wrap { overflow-x: auto; }
.ui-table-wrap--sticky { max-height: 60vh; overflow-y: auto; }
.ui-table { width: 100%; border-collapse: collapse; font-size: 13px; color: var(--fg); }
.ui-table th {
    background: var(--surface-2); color: var(--muted);
    text-transform: uppercase; font-size: 11px; letter-spacing: .05em; text-align: left;
    padding: 10px 12px; border-bottom: 1px solid var(--line); white-space: nowrap;
}
.ui-table-wrap--sticky th { position: sticky; top: 0; z-index: 1; }
.ui-table td { padding: 10px 12px; border-bottom: 1px solid color-mix(in srgb, var(--line) 60%, transparent); vertical-align: middle; }
.ui-table--dense td { padding: 6px 12px; }
.ui-table tbody tr:hover { background: var(--surface-2); }
.ui-table__row--clickable { cursor: pointer; }
.ui-table__empty { padding: 0 !important; }
.text-right { text-align: right; }
.text-center { text-align: center; }
.num { font-variant-numeric: tabular-nums; }
</style>
