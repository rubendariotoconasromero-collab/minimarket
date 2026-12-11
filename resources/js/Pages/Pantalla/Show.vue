<script setup>
import QRCode from 'qrcode';
import { onBeforeUnmount, onMounted, ref, watch } from 'vue';

const props = defineProps({
    sessionId: { type: String, required: true },
    negocio: { type: String, default: 'Minimarket' },
    media: { type: String, default: '' },
});

const money = (n) => 'Bs ' + Number(n || 0).toLocaleString('es-BO', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const items = ref([]);
const total = ref(0);
const cliente = ref('');
const estado = ref('esperando');
const qrImg = ref('');
const qrPayload = ref('');

watch(qrPayload, async (payload) => {
    qrImg.value = payload ? await QRCode.toDataURL(payload, { width: 300, margin: 1 }).catch(() => '') : '';
});
let timer = null;

async function poll() {
    try {
        const r = await fetch('/api/pantalla-cliente/' + encodeURIComponent(props.sessionId), { credentials: 'same-origin' });
        if (!r.ok) return;
        const d = await r.json();
        items.value = Array.isArray(d.items) ? d.items : [];
        total.value = Number(d.total || 0);
        cliente.value = d.cliente || '';
        estado.value = d.estado || 'carrito';
        qrPayload.value = d.qr?.payload || '';
    } catch (_) {}
}

onMounted(() => { poll(); timer = setInterval(poll, 1500); });
onBeforeUnmount(() => clearInterval(timer));
</script>

<template>
    <div class="flex min-h-screen flex-col bg-slate-950 p-6 text-slate-100">
        <div class="mb-5 text-center">
            <div class="text-sm font-extrabold uppercase tracking-[0.2em] text-blue-400">{{ props.negocio }}</div>
            <h1 v-if="estado === 'pagado'" class="mt-1 text-3xl font-extrabold text-emerald-400">¡Pago Exitoso! Gracias por su preferencia</h1>
            <h1 v-else class="mt-1 text-3xl font-extrabold">Pantalla de Atención al Cliente</h1>
        </div>

        <img v-if="props.media" :src="props.media" class="mx-auto mb-4 max-h-44 rounded-2xl" alt="">

        <div class="grid flex-1 gap-5 lg:grid-cols-[1.6fr_1fr]">
            <div class="rounded-2xl border border-slate-700 bg-slate-900 p-5">
                <h3 class="mb-3 font-semibold">Detalle de su compra</h3>
                <table class="w-full text-left text-sm">
                    <thead><tr class="border-b border-slate-700 text-xs uppercase text-slate-400"><th class="py-2">Producto</th><th class="py-2">Cant.</th><th class="py-2">Precio</th><th class="py-2">Importe</th></tr></thead>
                    <tbody>
                        <tr v-for="(i, idx) in items" :key="idx" class="border-b border-slate-800">
                            <td class="py-2">{{ i.descripcion }}</td><td class="py-2">{{ i.cantidad }}</td>
                            <td class="py-2">{{ money(i.precio) }}</td><td class="py-2 font-bold">{{ money(i.importe) }}</td>
                        </tr>
                        <tr v-if="!items.length"><td colspan="4" class="py-8 text-center text-slate-400">Esperando productos…</td></tr>
                    </tbody>
                </table>
                <p v-if="cliente" class="mt-3 text-sm text-slate-400">Cliente: {{ cliente }}</p>
            </div>

            <div class="flex flex-col items-center justify-center rounded-2xl border border-slate-700 bg-slate-900 p-6 text-center">
                <div class="text-xs font-bold uppercase tracking-widest text-slate-400">Total a Pagar</div>
                <div class="my-2 text-5xl font-extrabold text-emerald-400">{{ money(total) }}</div>
                <template v-if="estado === 'pagado'">
                    <div class="mt-2 text-6xl">✅</div>
                    <p class="mt-2 text-lg font-bold text-emerald-400">¡Pago Exitoso!</p>
                    <p class="text-sm text-slate-400">Gracias por su preferencia</p>
                </template>
                <template v-else-if="qrImg">
                    <img :src="qrImg" class="mt-2 rounded-xl bg-white p-2" width="220" alt="QR de pago">
                    <p class="mt-2 text-sm text-slate-400">Escanee el QR con su aplicación bancaria para pagar</p>
                </template>
                <p v-else class="mt-3 text-sm text-slate-400">Escanee el QR de pago en el POS cuando el cajero lo genere.</p>
            </div>
        </div>

        <p class="mt-4 text-center text-xs text-slate-400">¡Gracias por su preferencia!</p>
    </div>
</template>
