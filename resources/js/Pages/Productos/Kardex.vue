<script>
import AppLayout from '../../Layouts/AppLayout.vue';
export default { layout: AppLayout };
</script>

<script setup>
import { Link } from '@inertiajs/vue3';

const props = defineProps({
    producto: { type: Object, required: true },
    movimientos: { type: Object, required: true },
});
</script>

<template>
    <div>
        <div class="mb-5 rounded-2xl bg-gradient-to-r from-blue-800 via-blue-600 to-blue-500 p-5 text-white">
            <h1 class="text-xl font-bold uppercase tracking-wide">Kardex de Movimientos</h1>
            <p class="text-sm text-blue-100">{{ props.producto.descripcion }} · {{ props.producto.codigo_barras || 'sin código' }}</p>
        </div>

        <div class="mb-4"><Link href="/productos" class="rounded-lg border border-slate-600 px-3 py-1.5 text-sm font-bold text-slate-100">← Volver a productos</Link></div>

        <div class="overflow-x-auto rounded-2xl border border-slate-700 bg-white/15">
            <table class="w-full text-left text-sm">
                <thead>
                    <tr class="border-b border-slate-700 text-xs uppercase text-slate-400">
                        <th class="px-3 py-2">Fecha</th><th class="px-3 py-2">Tipo</th><th class="px-3 py-2">Cantidad</th>
                        <th class="px-3 py-2">Anterior</th><th class="px-3 py-2">Nuevo</th><th class="px-3 py-2">Motivo</th>
                        <th class="px-3 py-2">Ref.</th><th class="px-3 py-2">Vence</th><th class="px-3 py-2">Usuario</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="m in props.movimientos.data" :key="m.id" class="border-b border-slate-700">
                        <td class="px-3 py-2">{{ new Date(m.created_at).toLocaleString('es-BO') }}</td>
                        <td class="px-3 py-2"><span class="rounded bg-blue-600 px-2 py-0.5 text-xs font-bold text-white">{{ m.tipo }}</span></td>
                        <td class="px-3 py-2 font-bold" :class="Number(m.cantidad) < 0 ? 'text-red-400' : 'text-emerald-400'">{{ m.cantidad }}</td>
                        <td class="px-3 py-2">{{ m.stock_anterior }}</td>
                        <td class="px-3 py-2 font-semibold">{{ m.stock_nuevo }}</td>
                        <td class="px-3 py-2">{{ m.motivo }}</td>
                        <td class="px-3 py-2 text-slate-400">{{ m.referencia }}</td>
                        <td class="px-3 py-2">{{ m.fecha_vencimiento ?? '—' }}</td>
                        <td class="px-3 py-2">{{ m.usuario ?? '' }}</td>
                    </tr>
                    <tr v-if="!props.movimientos.data?.length"><td colspan="9" class="px-3 py-8 text-center text-slate-400">Sin movimientos</td></tr>
                </tbody>
            </table>
        </div>
    </div>
</template>
