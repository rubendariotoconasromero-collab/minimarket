<script setup>
import QRCode from 'qrcode';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { apiGet, apiPost, money } from '../../lib/api';
import { usePosStore } from '../../stores/pos';

const inputCls = 'w-full rounded-xl border border-slate-600 bg-slate-900 px-3 py-2.5 text-slate-100 outline-none focus:border-blue-500';
const lblCls = 'mb-1 block text-xs font-bold uppercase tracking-wide text-slate-400';
const btnCls = 'rounded-lg bg-blue-600 px-3 py-2 text-sm font-bold text-white hover:bg-blue-500';
const btn2Cls = 'rounded-lg border border-slate-600 bg-slate-900 px-3 py-2 text-sm font-bold hover:bg-slate-700';

const props = defineProps({
    modelValue: { type: Boolean, default: false },
    config: { type: Object, required: true },
    errorMsg: { type: String, default: '' },
    procesando: { type: Boolean, default: false },
});
const emit = defineEmits(['update:modelValue', 'confirmar']);

const pos = usePosStore();
const metodo = ref('efectivo');
const montoRecibido = ref('');
const usarPuntos = ref(false);
const nota = ref('');
const mix = ref({ efectivo: '', qr: '', tarjeta: '', credito: '' });

const qr = ref(null);
const qrImg = ref('');
const qrImgEstatico = ref('');
const tipoQr = ref('dinamico');
const qrEstaticoPagado = ref(false);

watch(() => qr.value?.payload, async (payload) => {
    qrImg.value = payload ? await QRCode.toDataURL(payload, { width: 240, margin: 1 }).catch(() => '') : '';
}, { immediate: true });
watch(() => props.config.qr_estatico_payload, async (payload) => {
    qrImgEstatico.value = payload ? await QRCode.toDataURL(payload, { width: 260, margin: 1 }).catch(() => '') : '';
}, { immediate: true });
const qrEstado = ref('');
let qrTimer = null;

const cliente = computed(() => pos.ticket.cliente);
const totales = computed(() => pos.totales);

const totalConIva = computed(() => {
    let t = totales.value.total;
    if (pos.agregarIva) t += Math.round(t * Number(props.config.iva_porcentaje || 0) / 100 * 100) / 100;
    return t;
});
const descuentoPuntos = computed(() => {
    if (!usarPuntos.value || !cliente.value || !props.config.puntos_habilitado) return 0;
    if (props.config.puntos_tipo === 'porcentaje') {
        return Math.round(totalConIva.value * Math.min(100, cliente.value.puntos || 0) / 100 * 100) / 100;
    }
    return Math.min(totalConIva.value, (cliente.value.puntos || 0) * Number(props.config.puntos_valor || 1));
});
const totalFinal = computed(() => Math.round(Math.max(0, totalConIva.value - descuentoPuntos.value) * 100) / 100);
const cambio = computed(() => Math.max(0, (parseFloat(montoRecibido.value) || 0) - totalFinal.value));
const sumaMixta = computed(() => ['efectivo', 'qr', 'tarjeta', 'credito'].reduce((s, k) => s + (parseFloat(mix.value[k]) || 0), 0));

const puedeConfirmar = computed(() => {
    if (pos.ticket.items.length === 0) return false;
    if (metodo.value === 'efectivo') return (parseFloat(montoRecibido.value) || 0) >= totalFinal.value;
    if (metodo.value === 'qr') {
        return tipoQr.value === 'estatico'
            ? (qrEstaticoPagado.value || !props.config.qr_simulado)
            : !!qr.value?.pagado;
    }
    if (metodo.value === 'mixto') return Math.abs(sumaMixta.value - totalFinal.value) < 0.011;
    if (metodo.value === 'credito') return !!cliente.value;
    return metodo.value === 'tarjeta';
});

watch(() => props.modelValue, (open) => {
    if (open) {
        metodo.value = 'efectivo';
        montoRecibido.value = '';
        usarPuntos.value = false;
        nota.value = '';
        mix.value = { efectivo: '', qr: '', tarjeta: '', credito: '' };
        qr.value = null;
        qrEstado.value = '';
        tipoQr.value = (props.config.qr_tipo === 'estatico' && props.config.qr_estatico_payload) ? 'estatico' : 'dinamico';
        qrEstaticoPagado.value = false;
        pos.setQrPantalla(null);
        clearInterval(qrTimer);
    } else {
        clearInterval(qrTimer);
    }
});

onBeforeUnmount(() => clearInterval(qrTimer));

function beep(freq = 880, dur = 0.07) {
    try {
        const ctx = window._audioCtx || (window._audioCtx = new (window.AudioContext || window.webkitAudioContext)());
        const o = ctx.createOscillator(); const g = ctx.createGain();
        o.type = 'sine'; o.frequency.value = freq; g.gain.value = 0.06;
        o.connect(g); g.connect(ctx.destination); o.start(); o.stop(ctx.currentTime + dur);
    } catch (_) {}
}
function anunciar(texto) {
    if (!props.config.qr_voz) return;
    try {
        const u = new SpeechSynthesisUtterance(texto);
        u.lang = 'es-ES';
        speechSynthesis.cancel(); speechSynthesis.speak(u);
    } catch (_) {}
}

async function generarQr() {
    try {
        const d = await apiPost('/api/qr/generar', { monto: totalFinal.value, tipo: 'dinamico' });
        qr.value = { ...d, pagado: false };
        pos.setQrPantalla(qr.value);
        qrEstado.value = 'Esperando confirmación…';
        beep(660, 0.08);
        clearInterval(qrTimer);
        qrTimer = setInterval(verificarQr, 2000);
        verificarQr();
    } catch (e) {
        qrEstado.value = e.message;
    }
}

async function verificarQr() {
    if (!qr.value) return;
    try {
        const d = await apiGet('/api/qr/' + encodeURIComponent(qr.value.qr_id));
        if (d.pagado) {
            qr.value.pagado = true;
            pos.setQrPantalla(qr.value);
            clearInterval(qrTimer);
            qrEstado.value = '¡Pago Autorizado!';
            anunciar('Pago recibido de ' + money(qr.value.monto));
            beep(1175, 0.15);
        } else if (d.estado === 'expirado') {
            clearInterval(qrTimer);
            qrEstado.value = 'QR expirado. Genera uno nuevo.';
            qr.value = null;
        }
    } catch (_) {}
}

async function simularQr() {
    if (!qr.value) return;
    try {
        await apiPost('/api/qr/simular', { qr_id: qr.value.qr_id });
        await verificarQr();
    } catch (e) {
        qrEstado.value = e.message;
    }
}

async function simularEstatico() {
    try {
        await apiPost('/api/qr/simular', { qr_id: props.config.qr_estatico_id });
        qrEstaticoPagado.value = true;
        pos.setQrPantalla({ payload: props.config.qr_estatico_payload, monto: totalFinal.value, pagado: true });
        qrEstado.value = '¡Pago Autorizado!';
        anunciar('Pago recibido de ' + money(totalFinal.value));
        beep(1175, 0.15);
    } catch (e) {
        qrEstado.value = e.message;
    }
}

function confirmar() {
    if (!puedeConfirmar.value || props.procesando) return;
    emit('confirmar', {
        metodo_pago: metodo.value,
        pago_recibido: metodo.value === 'efectivo' ? (parseFloat(montoRecibido.value) || 0) : totalFinal.value,
        pagos: metodo.value === 'mixto'
            ? {
                efectivo: parseFloat(mix.value.efectivo) || 0,
                qr: parseFloat(mix.value.qr) || 0,
                tarjeta: parseFloat(mix.value.tarjeta) || 0,
                credito: parseFloat(mix.value.credito) || 0,
            }
            : {},
        usar_puntos: usarPuntos.value,
        agregar_iva: pos.agregarIva,
        qr_id: tipoQr.value === 'estatico' ? (props.config.qr_estatico_id ?? '') : (qr.value?.qr_id ?? ''),
        nota: nota.value,
    });
}

const metodos = [
    { k: 'efectivo', label: 'Efectivo' },
    { k: 'qr', label: 'QR' },
    { k: 'mixto', label: 'Mixto' },
    { k: 'tarjeta', label: 'Tarjeta' },
    { k: 'credito', label: 'Crédito' },
];
</script>
<template>
    <div v-if="props.modelValue" class="fixed inset-0 z-50 flex items-start justify-center overflow-auto bg-slate-950/70 p-4" @click.self="emit('update:modelValue', false)">
        <div class="my-6 w-full max-w-lg rounded-2xl border border-slate-700 bg-slate-800 p-6 text-slate-100">
            <h3 class="mb-3 text-lg font-semibold">Cobrar venta</h3>

            <div class="mb-3 border-b border-dashed border-slate-600 pb-3">
                <div class="flex justify-between py-0.5 text-sm text-slate-400"><span>Subtotal</span><span>{{ money(totales.subtotal) }}</span></div>
                <div class="flex justify-between py-0.5 text-sm text-slate-400"><span>Descuento</span><span>- {{ money(totales.descuento) }}</span></div>
                <div v-if="pos.agregarIva" class="flex justify-between py-0.5 text-sm text-slate-400"><span>IVA ({{ props.config.iva_porcentaje }}%)</span><span>{{ money(totalConIva - totales.total) }}</span></div>
                <div v-if="descuentoPuntos > 0" class="flex justify-between py-0.5 text-sm text-slate-400"><span>Puntos</span><span>- {{ money(descuentoPuntos) }}</span></div>
                <div class="flex justify-between py-1 text-lg font-extrabold"><span>Total a cobrar</span><span>{{ money(totalFinal) }}</span></div>
            </div>

            <label class="flex items-center gap-2 py-1 text-sm">
                <input v-model="pos.agregarIva" type="checkbox" class="h-4 w-4 accent-blue-500">
                Agregar IVA del {{ props.config.iva_porcentaje }}% configurado al total
            </label>
            <label v-if="cliente && props.config.puntos_habilitado" class="flex items-center gap-2 py-1 text-sm">
                <input v-model="usarPuntos" type="checkbox" class="h-4 w-4 accent-blue-500">
                Usar puntos del cliente ({{ cliente.puntos || 0 }} pts)
            </label>

            <div class="my-3 grid grid-cols-3 gap-2 sm:grid-cols-5">
                <button
                    v-for="m in metodos" :key="m.k" type="button"
                    class="rounded-xl border-2 px-2 py-2.5 text-sm font-bold"
                    :class="metodo === m.k ? 'border-emerald-500 bg-emerald-600/20' : 'border-slate-600 bg-slate-900 hover:border-slate-400'"
                    @click="metodo = m.k"
                >{{ m.label }}</button>
            </div>

            <div v-if="metodo === 'efectivo'">
                <label class="block">
                    <span :class="lblCls">Monto recibido (Bs)</span>
                    <input v-model="montoRecibido" type="number" placeholder="0.00" :class="inputCls">
                </label>
                <div class="mt-1 flex justify-between text-sm text-slate-400"><span>Cambio a entregar</span><b class="text-emerald-400">{{ money(cambio) }}</b></div>
            </div>

            <div v-else-if="metodo === 'qr'">
                <div v-if="props.config.qr_estatico_payload" class="mb-3 flex justify-center gap-2">
                    <button type="button" :class="tipoQr === 'dinamico' ? btnCls : btn2Cls" @click="tipoQr = 'dinamico'">QR Dinámico</button>
                    <button type="button" :class="tipoQr === 'estatico' ? btnCls : btn2Cls" @click="tipoQr = 'estatico'">QR Estático</button>
                </div>

                <div v-if="tipoQr === 'estatico'" class="mb-3 rounded-xl border border-slate-700 bg-slate-900 p-4 text-center">
                    <div class="font-bold">Escanea para pagar (monto libre)</div>
                    <img v-if="qrImgEstatico" :src="qrImgEstatico" class="mx-auto my-2 rounded-lg bg-white p-1.5" width="220" alt="QR estático">
                    <div class="text-2xl font-extrabold">{{ money(totalFinal) }}</div>
                    <p class="mt-1 text-xs text-slate-400">QR fijo de sucursal · el cliente ingresa el monto al pagar</p>
                    <button v-if="props.config.qr_simulado && !qrEstaticoPagado" type="button" class="mt-3 rounded-lg bg-red-600 px-3 py-2 text-sm font-bold text-white hover:bg-red-500" @click="simularEstatico">Simular pago (demo local)</button>
                    <p v-else-if="qrEstaticoPagado" class="mt-2 font-bold text-emerald-400">¡Pago Autorizado!</p>
                    <p v-else class="mt-2 text-xs text-slate-400">Verifica la acreditación en tu banco y confirma el cobro.</p>
                </div>

                <div v-else class="mb-3 rounded-xl border border-slate-700 bg-slate-900 p-4 text-center">
                    <template v-if="qr">
                        <div class="font-bold">Escanea para pagar</div>
                        <img v-if="qrImg" :src="qrImg" class="mx-auto my-2 rounded-lg bg-white p-1.5" width="220" alt="QR de pago">
                        <div class="break-all text-[11px] text-slate-400">{{ qr.payload }}</div>
                        <div class="text-2xl font-extrabold">{{ money(qr.monto) }}</div>
                        <span v-if="qr.simulado" class="mt-2 inline-block rounded-full bg-amber-500 px-2 py-0.5 text-xs font-bold text-slate-900">MODO SIMULADO LOCAL</span>
                    </template>
                    <p v-else class="text-slate-400">Genera un QR dinámico por el monto exacto de la venta.</p>
                </div>

                <div v-if="tipoQr === 'dinamico'" class="flex flex-wrap justify-center gap-2">
                    <button type="button" :class="btnCls" @click="generarQr">Generar QR</button>
                    <button type="button" :class="btn2Cls" @click="verificarQr">Re-verificar pago</button>
                    <button v-if="qr?.simulado" type="button" class="rounded-lg bg-red-600 px-3 py-2 text-sm font-bold text-white hover:bg-red-500" @click="simularQr">Simular pago (demo local)</button>
                </div>
                <p v-if="tipoQr === 'dinamico'" class="mt-2 text-center text-sm font-semibold" :class="qr?.pagado ? 'text-emerald-400' : 'text-slate-400'">{{ qrEstado }}</p>
            </div>

            <div v-else-if="metodo === 'mixto'">
                <div class="grid grid-cols-2 gap-3">
                    <label class="block"><span :class="lblCls">Efectivo</span><input v-model="mix.efectivo" type="number" placeholder="0.00" :class="inputCls"></label>
                    <label class="block"><span :class="lblCls">QR</span><input v-model="mix.qr" type="number" placeholder="0.00" :class="inputCls"></label>
                    <label class="block"><span :class="lblCls">Tarjeta</span><input v-model="mix.tarjeta" type="number" placeholder="0.00" :class="inputCls"></label>
                    <label class="block"><span :class="lblCls">Crédito</span><input v-model="mix.credito" type="number" placeholder="0.00" :class="inputCls"></label>
                </div>
                <div class="mt-1 flex justify-between text-sm text-slate-400"><span>Suma</span><b class="text-slate-100">{{ money(sumaMixta) }}</b></div>
            </div>

            <div v-else-if="metodo === 'tarjeta'" class="text-sm text-slate-400">
                Procese el cobro en la terminal de tarjeta (POS del banco) y luego confirma.
            </div>

            <div v-else-if="metodo === 'credito'">
                <p v-if="cliente" class="text-sm"><b>{{ cliente.nombre }}</b> — Límite: {{ money(cliente.limite_credito) }} | Saldo: {{ money(cliente.saldo_actual) }}</p>
                <p v-else class="text-sm font-bold text-red-400">Sin cliente asignado: asigna un cliente antes de cobrar a crédito.</p>
            </div>

            <label class="mt-3 block">
                <span :class="lblCls">Nota de venta (opcional)</span>
                <input v-model="nota" type="text" placeholder="Referencia, nota…" :class="inputCls">
            </label>
            <p v-if="props.errorMsg" class="mt-2 text-sm font-bold text-red-400">{{ props.errorMsg }}</p>

            <div class="mt-4 flex justify-end gap-2">
                <button type="button" class="rounded-lg border border-slate-600 px-4 py-2 text-sm font-bold" @click="emit('update:modelValue', false)">Cancelar</button>
                <button type="button" class="rounded-lg bg-emerald-600 px-4 py-2 text-sm font-bold text-white hover:bg-emerald-500 disabled:opacity-50" :disabled="!puedeConfirmar || props.procesando" @click="confirmar">{{ props.procesando ? 'Procesando…' : 'Confirmar cobro' }}</button>
            </div>
        </div>
    </div>
</template>
