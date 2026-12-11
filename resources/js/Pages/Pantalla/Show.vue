<script setup>
import { CheckCircle2 } from 'lucide-vue-next';
import QRCode from 'qrcode';
import { onBeforeUnmount, onMounted, ref, watch } from 'vue';

const props = defineProps({
    sessionId: { type: String, required: true },
    negocio: { type: String, default: 'Minimarket' },
    media: { type: String, default: '' },
});

// Pantalla de cara al cliente: siempre oscura para maximizar contraste,
// sin tocar el tema guardado (la clase vive solo en este documento).
document.documentElement.classList.remove('light');

const amount = (n) => Number(n || 0).toLocaleString('es-BO', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const money = (n) => 'Bs ' + amount(n);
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
    <div class="screen">
        <header class="screen__head">
            <div class="brand">{{ props.negocio }}</div>
            <h1 v-if="estado === 'pagado'" class="headline headline--success">¡Pago exitoso!</h1>
            <h1 v-else class="headline">Pantalla de atención al cliente</h1>
        </header>

        <img v-if="props.media" :src="props.media" class="media" alt="">

        <main class="layout">
            <section class="panel panel--items" aria-label="Detalle de su compra">
                <h2 class="panel__title">Detalle de su compra</h2>
                <div class="table-wrap">
                    <table class="items">
                        <thead>
                            <tr>
                                <th scope="col">Producto</th>
                                <th scope="col" class="num">Cant.</th>
                                <th scope="col" class="num">Precio</th>
                                <th scope="col" class="num">Importe</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="(i, idx) in items" :key="idx">
                                <td>{{ i.descripcion }}</td>
                                <td class="num">{{ i.cantidad }}</td>
                                <td class="num">{{ money(i.precio) }}</td>
                                <td class="num amount">{{ money(i.importe) }}</td>
                            </tr>
                        </tbody>
                    </table>
                    <p v-if="!items.length" class="empty">Esperando productos…</p>
                </div>
                <p v-if="cliente" class="client">Cliente: <b>{{ cliente }}</b></p>
            </section>

            <aside class="panel panel--total" :class="{ 'panel--paid': estado === 'pagado' }">
                <div class="total-label">Total a pagar</div>
                <div class="total" aria-live="polite">
                    <span class="total__currency">Bs</span>
                    <span class="total__amount">{{ amount(total) }}</span>
                </div>

                <template v-if="estado === 'pagado'">
                    <CheckCircle2 class="paid-icon" :size="68" aria-hidden="true" />
                    <p class="paid-text">Gracias por su preferencia</p>
                </template>
                <template v-else-if="qrImg">
                    <img :src="qrImg" class="qr" width="220" alt="QR de pago">
                    <p class="hint">Escanee el QR con su aplicación bancaria para pagar</p>
                </template>
                <p v-else class="hint">Escanee el QR de pago en el POS cuando el cajero lo genere.</p>
            </aside>
        </main>

        <footer class="screen__foot">¡Gracias por su preferencia!</footer>
    </div>
</template>

<style scoped>
.screen {
    min-height: 100vh;
    display: flex;
    flex-direction: column;
    gap: clamp(10px, 1.5vh, 20px);
    padding: clamp(16px, 2.4vw, 32px);
    background: var(--bg);
    color: var(--fg);
    color-scheme: dark;
    box-sizing: border-box;
}
.screen__head { text-align: center; }
.brand {
    font-size: clamp(12px, 1.05vw, 16px);
    font-weight: 800;
    letter-spacing: 0.22em;
    text-transform: uppercase;
    color: var(--brand-text);
}
.headline { margin: 6px 0 0; font-size: clamp(22px, 2.6vw, 38px); font-weight: 800; letter-spacing: -0.01em; }
.headline--success { color: var(--success-text); }
.media {
    display: block;
    margin: 0 auto;
    max-height: 20vh;
    max-width: min(100%, 720px);
    object-fit: contain;
    border-radius: var(--radius-lg);
}
.layout {
    flex: 1;
    min-height: 0;
    display: grid;
    gap: clamp(12px, 1.5vw, 22px);
    grid-template-columns: 1.6fr 1fr;
}
.panel {
    min-width: 0;
    min-height: 0;
    background: var(--surface);
    border: 1px solid var(--line);
    border-radius: var(--radius-lg);
    box-shadow: var(--shadow-md);
    padding: clamp(14px, 1.5vw, 24px);
}
.panel--items { display: flex; flex-direction: column; }
.panel__title { margin: 0 0 10px; font-size: clamp(15px, 1.3vw, 20px); font-weight: 700; color: var(--fg-2); }
.table-wrap { flex: 1; min-height: 0; overflow: auto; }
.items { width: 100%; border-collapse: collapse; font-size: clamp(14px, 1.35vw, 20px); }
.items th {
    position: sticky;
    top: 0;
    padding: 8px;
    background: var(--surface);
    border-bottom: 2px solid var(--line-strong);
    font-size: clamp(10px, 0.85vw, 13px);
    font-weight: 700;
    letter-spacing: 0.08em;
    text-transform: uppercase;
    color: var(--muted);
    text-align: left;
}
.items td { padding: 10px 8px; border-bottom: 1px solid var(--line); }
.items tbody tr:last-child td { border-bottom: 0; }
.num { text-align: right; white-space: nowrap; font-variant-numeric: tabular-nums; }
.amount { font-weight: 700; }
.empty { margin: 24px 0; text-align: center; font-size: clamp(15px, 1.3vw, 20px); color: var(--muted); }
.client { margin: 12px 0 0; font-size: clamp(13px, 1.1vw, 17px); color: var(--fg-2); }
.panel--total {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    text-align: center;
    gap: 10px;
    border-color: var(--line-strong);
}
.panel--paid { border-color: var(--success); background: color-mix(in srgb, var(--surface) 82%, var(--success)); }
.total-label { font-size: clamp(11px, 0.95vw, 14px); font-weight: 800; letter-spacing: 0.18em; text-transform: uppercase; color: var(--muted); }
.total {
    display: flex;
    flex-direction: column;
    align-items: center;
    line-height: 1;
    color: var(--success-text);
    font-variant-numeric: tabular-nums;
}
.total__currency { font-size: clamp(20px, 1.8vw, 26px); font-weight: 800; letter-spacing: 0.14em; opacity: 0.85; }
.total__amount { font-size: clamp(64px, 6.5vw, 92px); font-weight: 800; letter-spacing: -0.03em; white-space: nowrap; }
.paid-icon { color: var(--success-text); }
.paid-text { margin: 0; font-size: clamp(20px, 2vw, 30px); font-weight: 800; color: var(--success-text); }
.hint { margin: 0; max-width: 34ch; font-size: clamp(13px, 1.1vw, 17px); color: var(--fg-2); }
.qr { border-radius: var(--radius); background: white; padding: 8px; width: min(220px, 60%); height: auto; }
.screen__foot { text-align: center; font-size: clamp(11px, 0.9vw, 13px); color: var(--muted); }

@media (max-width: 900px) {
    .layout { grid-template-columns: 1fr; grid-template-rows: minmax(0, 1.4fr) auto; }
    .total__amount { font-size: clamp(48px, 13vw, 64px); }
}
@media (max-width: 900px) and (min-height: 600px) {
    .screen { height: 100vh; }
}
</style>
