<script setup>
import { money } from '../../lib/api';
import { usePosStore } from '../../stores/pos';

const props = defineProps({ compact: { type: Boolean, default: false } });
const pos = usePosStore();
</script>

<template>
    <div class="overflow-x-auto">
        <table class="w-full text-left text-sm">
            <thead v-if="!props.compact">
                <tr class="border-b border-slate-700 text-xs uppercase text-slate-400">
                    <th class="px-2 py-2">Producto</th><th class="px-2 py-2">Precio</th><th class="px-2 py-2">Cantidad</th>
                    <th class="px-2 py-2">Desc. Bs</th><th class="px-2 py-2 text-right">Importe</th><th class="px-2 py-2"></th>
                </tr>
            </thead>
            <tbody>
                <template v-for="(i, idx) in pos.ticket.items" :key="idx">
                    <tr v-if="!props.compact" class="border-b border-slate-700/60">
                        <td class="px-2 py-2">
                            <div class="flex items-center gap-2">
                                <img v-if="i.imagen" :src="i.imagen" class="h-9 w-9 rounded object-cover" alt="" @error="$event.target.remove()">
                                <div>
                                    <b>{{ i.descripcion }}</b>
                                    <span v-if="i.codigo_barras" class="block text-xs text-slate-400">{{ i.codigo_barras }}</span>
                                    <span v-if="i.precio_extra_nombre" class="rounded bg-blue-600 px-1 text-[10px] font-bold text-white">{{ i.precio_extra_nombre }}</span>
                                    <span v-if="i.usa_inventario" class="block text-xs text-slate-400">Exist. {{ i.existencia ?? '—' }}</span>
                                </div>
                            </div>
                        </td>
                        <td class="px-2 py-2 whitespace-nowrap">{{ money(i.precio) }}{{ i.tipo_venta === 'granel' ? '/kg' : '' }}</td>
                        <td class="px-2 py-2">
                            <span class="inline-flex items-center gap-1">
                                <button type="button" class="h-8 w-8 rounded-lg border border-slate-600 bg-slate-900 font-bold" aria-label="Disminuir cantidad" @click="pos.cambiarCantidad(idx, -1)">−</button>
                                <input type="number" step="any" min="0" :value="i.cantidad" class="w-16 rounded-lg border border-slate-600 bg-slate-900 px-2 py-1.5 text-center" aria-label="Cantidad" @change="pos.fijarCantidad(idx, $event.target.value)">
                                <button type="button" class="h-8 w-8 rounded-lg border border-slate-600 bg-slate-900 font-bold" aria-label="Aumentar cantidad" @click="pos.cambiarCantidad(idx, 1)">+</button>
                            </span>
                        </td>
                        <td class="px-2 py-2"><input type="number" step="any" min="0" :value="i.descuento || 0" class="w-20 rounded-lg border border-slate-600 bg-slate-900 px-2 py-1.5" title="Descuento Bs" @change="pos.ticket.items[idx].descuento = Math.max(0, parseFloat($event.target.value) || 0); pos.setDescuentoTicket(pos.ticket.descuento);"></td>
                        <td class="px-2 py-2 text-right font-bold whitespace-nowrap">{{ money(i.cantidad * i.precio - (i.descuento || 0)) }}</td>
                        <td class="px-2 py-2"><button type="button" class="rounded-lg bg-red-600 px-2 py-1 text-xs font-bold text-white" aria-label="Quitar ítem" @click="pos.quitarItem(idx)">✕</button></td>
                    </tr>
                    <tr v-else class="border-b border-slate-700/60">
                        <td class="px-2 py-2">
                            <b>{{ i.descripcion }}</b>
                            <span class="block text-xs text-slate-400">{{ money(i.precio) }}{{ i.tipo_venta === 'granel' ? '/kg' : '' }} <span v-if="i.precio_extra_nombre" class="rounded bg-blue-600 px-1 text-[10px] font-bold text-white">{{ i.precio_extra_nombre }}</span></span>
                        </td>
                        <td class="px-2 py-2">
                            <span class="inline-flex items-center gap-1">
                                <button type="button" class="h-8 w-8 rounded-lg border border-slate-600 bg-slate-900 font-bold" aria-label="Disminuir cantidad" @click="pos.cambiarCantidad(idx, -1)">−</button>
                                <input type="number" step="any" min="0" :value="i.cantidad" class="w-14 rounded-lg border border-slate-600 bg-slate-900 px-1 py-1.5 text-center" aria-label="Cantidad" @change="pos.fijarCantidad(idx, $event.target.value)">
                                <button type="button" class="h-8 w-8 rounded-lg border border-slate-600 bg-slate-900 font-bold" aria-label="Aumentar cantidad" @click="pos.cambiarCantidad(idx, 1)">+</button>
                            </span>
                        </td>
                        <td class="px-2 py-2 text-right font-bold whitespace-nowrap">{{ money(i.cantidad * i.precio - (i.descuento || 0)) }}</td>
                        <td class="px-2 py-2"><button type="button" class="rounded-lg bg-red-600 px-2 py-1 text-xs font-bold text-white" aria-label="Quitar ítem" @click="pos.quitarItem(idx)">✕</button></td>
                    </tr>
                </template>
                <tr v-if="!pos.ticket.items.length">
                    <td :colspan="props.compact ? 4 : 6" class="px-2 py-8 text-center text-slate-400">🛒 Ticket vacío</td>
                </tr>
            </tbody>
        </table>
    </div>
</template>
