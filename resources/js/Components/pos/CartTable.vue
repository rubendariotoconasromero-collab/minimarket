<script setup>
import { Minus, Plus, RefreshCw, ShoppingCart, Tag, Trash2 } from '@lucide/vue';
import { onBeforeUnmount, ref, watch } from 'vue';
import { money } from '../../lib/api';
import { kilos } from '../../lib/etiquetaPesaje';
import { importeItem, usePosStore } from '../../stores/pos';
import AppBadge from '../ui/AppBadge.vue';
import AppButton from '../ui/AppButton.vue';
import EmptyState from '../ui/EmptyState.vue';

const props = defineProps({ compact: { type: Boolean, default: false } });
const pos = usePosStore();

// Resaltado breve de la fila recién agregada (solo presentación)
const resaltado = ref(-1);
let timerResaltado = null;
watch(() => pos.ticket.items.length, (n, previo) => {
    if (n > previo) {
        resaltado.value = n - 1;
        clearTimeout(timerResaltado);
        timerResaltado = setTimeout(() => { resaltado.value = -1; }, 700);
    }
});
onBeforeUnmount(() => clearTimeout(timerResaltado));

function cambiarDescuento(idx, valor) {
    pos.ticket.items[idx].descuento = Math.max(0, parseFloat(valor) || 0);
    pos.setDescuentoTicket(pos.ticket.descuento);
}
</script>

<template>
    <div class="cart-wrap">
        <table class="cart-table" :inert="!!pos.ticket.cobroPendiente" :class="{ 'cart-table--compact': props.compact }">
            <thead v-if="!props.compact">
                <tr>
                    <th>Producto</th>
                    <th class="right">Precio</th>
                    <th class="center">Cantidad</th>
                    <th class="center">Desc. Bs</th>
                    <th class="right">Importe</th>
                    <th class="center"><span class="sr-only">Acciones</span></th>
                </tr>
            </thead>
            <tbody>
                <template v-for="(i, idx) in pos.ticket.items" :key="idx">
                    <tr v-if="i.pesaje_codigo" :class="{ 'row--nueva': resaltado === idx }">
                        <td :colspan="props.compact ? 2 : 1">
                            <div class="prod__info">
                                <span class="prod__nombre">{{ i.descripcion }}</span>
                                <div class="folio"><Tag :size="14" /> Folio {{ i.pesaje_codigo }}</div>
                                <span v-if="i.error_pesaje" class="error-bolsa">{{ i.error_pesaje }}</span>
                                <span v-else-if="props.compact" class="prod__meta num">{{ kilos(i.gramos) }} × {{ money(i.precio) }}/kg</span>
                            </div>
                        </td>
                        <template v-if="!props.compact">
                            <td class="right num">{{ i.error_pesaje ? '—' : money(i.precio) + '/kg' }}</td>
                            <td class="center num">{{ i.error_pesaje ? '—' : kilos(i.gramos) }}</td>
                            <td class="center">—</td>
                        </template>
                        <td class="right num row-total">{{ i.error_pesaje ? '—' : money(importeItem(i)) }}</td>
                        <td class="center">
                            <AppButton variant="danger" icon-only :icon="Trash2" :size="compact ? 'sm' : 'md'"
                                :aria-label="'Quitar folio ' + i.pesaje_codigo" @click="pos.quitarItem(idx)" />
                        </td>
                    </tr>
                    <tr v-else-if="!props.compact" :class="{ 'row--nueva': resaltado === idx }">
                        <td>
                            <div class="prod">
                                <img v-if="i.imagen" :src="i.imagen" class="prod__img" alt="" @error="$event.target.remove()">
                                <div class="prod__info">
                                    <span class="prod__nombre">{{ i.descripcion }}</span>
                                    <span class="prod__meta">
                                        <span v-if="i.codigo_barras">{{ i.codigo_barras }}</span>
                                        <AppBadge v-if="i.precio_extra_nombre" tone="brand">{{ i.precio_extra_nombre }}</AppBadge>
                                        <span v-if="i.usa_inventario">Exist. {{ i.existencia ?? '—' }}{{ i.existencia_calculada ? ' (según componentes)' : '' }}</span>
                                    </span>
                                </div>
                            </div>
                        </td>
                        <td class="right num">{{ money(i.precio) }}<span v-if="i.tipo_venta === 'granel'" class="prod__meta">/kg</span></td>
                        <td>
                            <span class="qtybox">
                                <AppButton variant="secondary" icon-only :icon="Minus" size="md" aria-label="Disminuir cantidad" @click="pos.cambiarCantidad(idx, -1)" />
                                <input
                                    type="number" step="any" min="0" :value="i.cantidad"
                                    class="qtybox__input num" aria-label="Cantidad"
                                    @change="pos.fijarCantidad(idx, $event.target.value)"
                                >
                                <AppButton variant="secondary" icon-only :icon="Plus" size="md" aria-label="Aumentar cantidad" @click="pos.cambiarCantidad(idx, 1)" />
                            </span>
                        </td>
                        <td class="center">
                            <input
                                type="number" step="any" min="0" :value="i.descuento || 0"
                                class="desc-input num" aria-label="Descuento en bolivianos"
                                @change="cambiarDescuento(idx, $event.target.value)"
                            >
                        </td>
                        <td class="right num row-total">{{ money(importeItem(i)) }}</td>
                        <td class="center">
                            <AppButton variant="danger" icon-only :icon="Trash2" size="md" aria-label="Quitar ítem" @click="pos.quitarItem(idx)" />
                        </td>
                    </tr>
                    <tr v-else :class="{ 'row--nueva': resaltado === idx }">
                        <td>
                            <span class="prod__nombre">{{ i.descripcion }}</span>
                            <span class="prod__meta">
                                {{ money(i.precio) }}<template v-if="i.tipo_venta === 'granel'">/kg</template>
                                <AppBadge v-if="i.precio_extra_nombre" tone="brand">{{ i.precio_extra_nombre }}</AppBadge>
                            </span>
                        </td>
                        <td>
                            <span class="qtybox">
                                <AppButton variant="secondary" icon-only :icon="Minus" size="sm" aria-label="Disminuir cantidad" @click="pos.cambiarCantidad(idx, -1)" />
                                <input
                                    type="number" step="any" min="0" :value="i.cantidad"
                                    class="qtybox__input qtybox__input--sm num" aria-label="Cantidad"
                                    @change="pos.fijarCantidad(idx, $event.target.value)"
                                >
                                <AppButton variant="secondary" icon-only :icon="Plus" size="sm" aria-label="Aumentar cantidad" @click="pos.cambiarCantidad(idx, 1)" />
                            </span>
                        </td>
                        <td class="right num row-total">{{ money(importeItem(i)) }}</td>
                        <td class="center">
                            <AppButton variant="danger" icon-only :icon="Trash2" size="sm" aria-label="Quitar ítem" @click="pos.quitarItem(idx)" />
                        </td>
                    </tr>
                </template>
                <tr v-if="!pos.ticket.items.length">
                    <td :colspan="props.compact ? 4 : 6" class="cart-empty">
                        <EmptyState title="Ticket vacío" hint="Busca o escanea un producto para comenzar">
                            <template #icon><ShoppingCart :size="22" /></template>
                        </EmptyState>
                    </td>
                </tr>
            </tbody>
        </table>
        <div v-if="pos.ticket.cobroPendiente" role="status" class="aviso-bolsa">Cobro sin confirmar. Pulsa F12 para recuperarlo sin repetir el pago.</div>
        <div v-if="pos.ticket.avisoPago" role="alert" class="aviso-bolsa">{{ pos.ticket.avisoPago }}</div>
        <div v-if="pos.bloqueoCobro" class="aviso-bolsa" role="status">
            {{ pos.bloqueoCobro }}
            <AppButton v-if="pos.ticket.items.some(i => i.error_pesaje)" variant="secondary" size="sm"
                :icon="RefreshCw" @click="pos.revalidarPesajes()">Reintentar</AppButton>
        </div>
    </div>
</template>

<style scoped>
.cart-wrap { overflow-x: auto; }
.folio { display: flex; align-items: center; gap: 5px; color: var(--brand-text); font-size: 12px; font-weight: 650; }
.error-bolsa { font-size: 12px; color: var(--danger-text); }
.aviso-bolsa { display: flex; gap: 8px; flex-wrap: wrap; align-items: center; margin-top: 10px; padding: 10px 12px; font-size: 13px; font-weight: 600; border-radius: var(--radius); color: var(--warning-fg); background: var(--warning-soft); }
.cart-table { width: 100%; border-collapse: collapse; font-size: 13.5px; color: var(--fg); }
.cart-table th {
    padding: 8px 10px; border-bottom: 1px solid var(--line);
    font-size: 11px; font-weight: 700; letter-spacing: .05em; text-transform: uppercase;
    color: var(--muted); white-space: nowrap; background: var(--surface-2);
}
.cart-table td { padding: 8px 10px; border-bottom: 1px solid var(--line); vertical-align: middle; }
.cart-table tbody tr:last-child td { border-bottom: 0; }
.cart-table tbody tr:hover { background: var(--surface-2); }
.cart-table--compact td { padding: 6px 8px; }
.right { text-align: right; }
.center { text-align: center; }
.num { font-variant-numeric: tabular-nums; }
.row-total { font-weight: 700; white-space: nowrap; }
.sr-only {
    position: absolute; width: 1px; height: 1px; padding: 0; margin: -1px;
    overflow: hidden; clip: rect(0, 0, 0, 0); white-space: nowrap; border: 0;
}

.prod { display: flex; align-items: center; gap: 10px; min-width: 180px; }
.prod__img { width: 40px; height: 40px; border-radius: 10px; object-fit: cover; background: var(--surface-2); flex: 0 0 auto; }
.prod__info { display: flex; flex-direction: column; gap: 2px; min-width: 0; }
.prod__nombre { font-weight: 650; color: var(--fg); }
.prod__meta { display: flex; align-items: center; gap: 6px; flex-wrap: wrap; font-size: 11.5px; color: var(--muted); }

.qtybox { display: inline-flex; align-items: center; gap: 4px; }
.qtybox__input {
    width: 64px; min-height: 40px; text-align: center;
    background: var(--surface-sunken); color: var(--fg);
    border: 1px solid var(--line-strong); border-radius: 10px;
    font: inherit; font-size: 13.5px; padding: 6px;
}
.qtybox__input--sm { width: 56px; min-height: 32px; font-size: 12.5px; }
.qtybox__input:focus { outline: none; border-color: var(--brand); box-shadow: 0 0 0 3px var(--ring); }
.desc-input {
    width: 80px; min-height: 40px; text-align: center;
    background: var(--surface-sunken); color: var(--fg);
    border: 1px solid var(--line-strong); border-radius: 10px;
    font: inherit; font-size: 13px; padding: 6px;
}
.desc-input:focus { outline: none; border-color: var(--brand); box-shadow: 0 0 0 3px var(--ring); }

.cart-empty { padding: 0 !important; }
.row--nueva { animation: row-nueva .7s ease; }
@keyframes row-nueva {
    0% { background: var(--brand-soft); }
    100% { background: transparent; }
}
@media (prefers-reduced-motion: reduce) { .row--nueva { animation: none; } }
</style>
