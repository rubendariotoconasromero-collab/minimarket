<script setup>
import QRCode from 'qrcode';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { apiGet, apiPost, money } from '../../lib/api';
import { usePosStore } from '../../stores/pos';
import AppBadge from '../ui/AppBadge.vue';
import AppButton from '../ui/AppButton.vue';
import AppCheckbox from '../ui/AppCheckbox.vue';
import AppField from '../ui/AppField.vue';
import AppInput from '../ui/AppInput.vue';
import AppModal from '../ui/AppModal.vue';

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

const pendiente = computed(() => pos.ticket.cobroPendiente);
const validando = ref(false);
const fallo = ref('');
const generando = ref(false);
const montoQr = computed(() => metodo.value === 'mixto' ? Number(mix.value.qr) : totalFinal.value);
const fijo = computed(() => pos.conPesajes && (!!qr.value || generando.value));
const mixtoCompleto = computed(() => Math.round(sumaMixta.value * 100) === Math.round(totalFinal.value * 100)
    && Object.values(mix.value).every(v => Number(v) >= 0 && Math.abs(Math.round(v * 100) - v * 100) < 0.000001)
    && (!Number(mix.value.credito) || !!cliente.value));
let revision = 0;

async function validar() {
    const actual = ++revision;
    fallo.value = '';
    validando.value = pos.conPesajes && !pendiente.value;
    if (!validando.value) return true;
    try {
        await pos.validarCobro();
        return actual === revision && props.modelValue;
    } catch (e) {
        if (actual === revision) fallo.value = e.status === 422 ? e.message : 'No se pudieron verificar las etiquetas. Revisa la conexión y la sesión.';
        return false;
    } finally {
        if (actual === revision) validando.value = false;
    }
}

const puedeConfirmar = computed(() => {
    if (pendiente.value) return !pos.bloqueoCobro;
    if (validando.value || fallo.value || generando.value) return false;
    if (pos.conPesajes && metodo.value === 'mixto' && montoQr.value > 0 && !qr.value?.pagado) return false;
    if (pos.ticket.items.length === 0 || pos.bloqueoCobro) return false;
    if (metodo.value === 'efectivo') return (parseFloat(montoRecibido.value) || 0) >= totalFinal.value;
    if (metodo.value === 'qr') {
        return tipoQr.value === 'estatico'
            ? (qrEstaticoPagado.value || !props.config.qr_simulado)
            : !!qr.value?.pagado;
    }
    if (metodo.value === 'mixto') return mixtoCompleto.value;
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
        tipoQr.value = (!pos.conPesajes && props.config.qr_tipo === 'estatico' && props.config.qr_estatico_payload) ? 'estatico' : 'dinamico';
        qrEstaticoPagado.value = false;
        pos.setQrPantalla(null);
        clearInterval(qrTimer);
        validar();
    } else {
        revision++;
        pos.setQrPantalla(null);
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
    if (generando.value || fijo.value) return;
    generando.value = true;
    try {
        if (!await validar()) return;
        const d = await apiPost('/api/qr/generar', { monto: montoQr.value, tipo: 'dinamico' }, { signal: AbortSignal.timeout?.(15000) });
        qr.value = { ...d, pagado: false };
        pos.setQrPantalla(qr.value);
        qrEstado.value = 'Esperando confirmación…';
        beep(660, 0.08);
        clearInterval(qrTimer);
        qrTimer = setInterval(verificarQr, 2000);
        verificarQr();
    } catch (e) {
        qrEstado.value = e.message;
    } finally {
        generando.value = false;
    }
}

async function verificarQr() {
    if (!qr.value) return;
    try {
        const actual = qr.value;
        const d = await apiGet('/api/qr/' + encodeURIComponent(actual.qr_id));
        if (actual !== qr.value || !props.modelValue) return;
        if (d.pagado) {
            if (actual.pagado) return;
            qr.value.pagado = true;
            pos.avisarPagoQr(actual);
            pos.setQrPantalla(qr.value);
            clearInterval(qrTimer);
            qrEstado.value = '¡Pago Autorizado!';
            anunciar('Pago recibido de ' + money(qr.value.monto));
            beep(1175, 0.15);
        } else if (d.estado === 'expirado') {
            clearInterval(qrTimer);
            qrEstado.value = 'QR expirado. Genera uno nuevo.';
            qr.value = null;
            pos.setQrPantalla(null);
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
    if (pendiente.value) return emit('confirmar', {});
    emit('confirmar', {
        metodo_pago: metodo.value,
        pago_recibido: metodo.value === 'efectivo' ? (parseFloat(montoRecibido.value) || 0)
            : metodo.value === 'mixto' ? Number(mix.value.efectivo) : totalFinal.value,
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
        qr_id: metodo.value !== 'qr' && !(metodo.value === 'mixto' && montoQr.value > 0) ? ''
            : tipoQr.value === 'estatico' ? (props.config.qr_estatico_id ?? '') : (qr.value?.qr_id ?? ''),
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
    <AppModal
        :model-value="props.modelValue"
        title="Cobrar venta"
        size="lg"
        :closable="false"
        @update:model-value="(v) => emit('update:modelValue', v)"
    >
        <p v-if="pos.ticket.avisoPago" role="alert" class="nota nota--peligro">{{ pos.ticket.avisoPago }}</p>
        <div v-if="pendiente" class="resumen">
            <b>Verificar cobro en {{ pendiente.payload.metodo_pago }} {{ pendiente.payload.qr_id }}</b>
            <p>Se enviará el mismo intento para recuperar o completar la venta. No vuelvas a pedir el pago.</p>
        </div>
        <template v-else>
            <div class="resumen">
                <div class="resumen__row"><span>Subtotal</span><span class="num">{{ money(totales.subtotal) }}</span></div>
                <div class="resumen__row"><span>Descuento</span><span class="num">- {{ money(totales.descuento) }}</span></div>
                <div v-if="pos.agregarIva" class="resumen__row"><span>IVA ({{ props.config.iva_porcentaje }}%)</span><span class="num">{{ money(totalConIva - totales.total) }}</span></div>
                <div v-if="descuentoPuntos > 0" class="resumen__row"><span>Puntos</span><span class="num">- {{ money(descuentoPuntos) }}</span></div>
                <div class="resumen__total"><span>Total a cobrar</span><span class="num">{{ money(totalFinal) }}</span></div>
            </div>

            <p v-if="validando" role="status">Verificando etiquetas y stock…</p>
            <div v-else-if="fallo" role="alert" class="nota nota--peligro">
                {{ fallo }} <AppButton variant="secondary" @click="validar">Reintentar</AppButton>
            </div>
            <template v-else>
                <div class="checks">
                    <AppCheckbox :disabled="fijo" v-model="pos.agregarIva" :label="`Agregar IVA del ${props.config.iva_porcentaje}% configurado al total`" />
                    <AppCheckbox
                        v-if="cliente && props.config.puntos_habilitado"
                        :disabled="fijo" v-model="usarPuntos"
                        :label="`Usar puntos del cliente (${cliente.puntos || 0} pts)`"
                    />
                </div>

                <div class="metodos">
                    <button
                        v-for="m in metodos" :key="m.k" type="button"
                        class="metodo" :class="{ 'metodo--activo': metodo === m.k }"
                        :disabled="fijo" @click="metodo = m.k; validar()"
                    >{{ m.label }}</button>
                </div>

                <div v-if="metodo === 'efectivo'">
                    <AppField label="Monto recibido (Bs)">
                        <AppInput v-model="montoRecibido" type="number" step="any" min="0" inputmode="decimal" placeholder="0.00" />
                    </AppField>
                    <div class="cambio-row">
                        <span>Cambio a entregar</span>
                        <b class="num cambio-valor">{{ money(cambio) }}</b>
                    </div>
                </div>

                <div v-else-if="metodo === 'mixto'">
                    <div class="grid grid-cols-2 gap-3">
                        <AppField label="Efectivo"><AppInput :disabled="fijo" v-model="mix.efectivo" type="number" step="any" min="0" placeholder="0.00" /></AppField>
                        <AppField label="QR"><AppInput :disabled="fijo" v-model="mix.qr" type="number" step="any" min="0" placeholder="0.00" /></AppField>
                        <AppField label="Tarjeta"><AppInput :disabled="fijo" v-model="mix.tarjeta" type="number" step="any" min="0" placeholder="0.00" /></AppField>
                        <AppField label="Crédito"><AppInput :disabled="fijo" v-model="mix.credito" type="number" step="any" min="0" placeholder="0.00" /></AppField>
                    </div>
                    <div class="cambio-row"><span>Suma</span><b class="num">{{ money(sumaMixta) }}</b></div>
                </div>

                <div v-if="metodo === 'qr' || (pos.conPesajes && metodo === 'mixto' && montoQr > 0)">
                    <div v-if="!pos.conPesajes && props.config.qr_estatico_payload" class="qr-toggle">
                        <AppButton size="sm" :variant="tipoQr === 'dinamico' ? 'primary' : 'secondary'" @click="tipoQr = 'dinamico'">QR Dinámico</AppButton>
                        <AppButton size="sm" :variant="tipoQr === 'estatico' ? 'primary' : 'secondary'" @click="tipoQr = 'estatico'">QR Estático</AppButton>
                    </div>

                    <div v-if="tipoQr === 'estatico'" class="qr-box">
                        <div class="qr-titulo">Escanea para pagar (monto libre)</div>
                        <img v-if="qrImgEstatico" :src="qrImgEstatico" class="qr-img" width="220" alt="QR estático">
                        <div class="qr-monto num">{{ money(totalFinal) }}</div>
                        <p class="qr-hint">QR fijo de sucursal · el cliente ingresa el monto al pagar</p>
                        <AppButton v-if="props.config.qr_simulado && !qrEstaticoPagado" variant="danger" size="sm" class="mt-3" @click="simularEstatico">Simular pago (demo local)</AppButton>
                        <p v-else-if="qrEstaticoPagado" class="qr-ok">¡Pago Autorizado!</p>
                        <p v-else class="qr-hint">Verifica la acreditación en tu banco y confirma el cobro.</p>
                    </div>

                    <div v-else class="qr-box">
                        <template v-if="qr">
                            <div class="qr-titulo">Escanea para pagar</div>
                            <img v-if="qrImg" :src="qrImg" class="qr-img" width="220" alt="QR de pago">
                            <div class="qr-payload">{{ qr.payload }}</div>
                            <div class="qr-monto num">{{ money(qr.monto) }}</div>
                            <AppBadge v-if="qr.simulado" tone="warning" class="mt-2">MODO SIMULADO LOCAL</AppBadge>
                        </template>
                        <p v-else class="qr-hint">Genera un QR dinámico por el monto exacto de la venta.</p>
                    </div>

                    <div v-if="tipoQr === 'dinamico'" class="qr-acciones">
                        <AppButton size="sm" :disabled="fijo || generando || (metodo === 'mixto' && !mixtoCompleto)" @click="generarQr">Generar QR</AppButton>
                        <AppButton size="sm" variant="secondary" @click="verificarQr">Re-verificar pago</AppButton>
                        <AppButton v-if="qr?.simulado" size="sm" variant="danger" @click="simularQr">Simular pago (demo local)</AppButton>
                    </div>
                    <p v-if="tipoQr === 'dinamico'" class="qr-estado" :class="{ 'qr-estado--ok': qr?.pagado }">{{ qrEstado }}</p>
                </div>

                <div v-else-if="metodo === 'tarjeta'" class="nota">
                    Procese el cobro en la terminal de tarjeta (POS del banco) y luego confirma.
                </div>

                <div v-else-if="metodo === 'credito'">
                    <p v-if="cliente" class="text-sm"><b>{{ cliente.nombre }}</b> — Límite: {{ money(cliente.limite_credito) }} | Saldo: {{ money(cliente.saldo_actual) }}</p>
                    <p v-else class="text-sm nota nota--peligro">Sin cliente asignado: asigna un cliente antes de cobrar a crédito.</p>
                </div>

                <AppField label="Nota de venta (opcional)" class="mt-3">
                    <AppInput v-model="nota" type="text" placeholder="Referencia, nota…" />
                </AppField>
            </template>
        </template>
        <p v-if="props.errorMsg" class="nota nota--peligro mt-2">{{ props.errorMsg }}</p>

        <template #footer>
            <AppButton variant="ghost" :disabled="props.procesando || generando" @click="emit('update:modelValue', false)">{{ pendiente ? 'Cerrar' : 'Cancelar' }}</AppButton>
            <AppButton variant="success" size="lg" :disabled="!puedeConfirmar" :loading="props.procesando" @click="confirmar">{{ pendiente ? 'Recuperar cobro' : 'Confirmar cobro' }}</AppButton>
        </template>
    </AppModal>
</template>

<style scoped>
.resumen { border-bottom: 1px dashed var(--line); padding-bottom: 10px; margin-bottom: 12px; }
.resumen__row { display: flex; justify-content: space-between; padding: 3px 0; color: var(--muted); font-size: 13.5px; }
.resumen__total { display: flex; justify-content: space-between; align-items: baseline; padding: 8px 0 2px; font-size: 22px; font-weight: 800; color: var(--fg); }
.num { font-variant-numeric: tabular-nums; }
.checks { display: flex; flex-direction: column; gap: 2px; margin-bottom: 8px; }
.metodos { display: grid; grid-template-columns: repeat(3, 1fr); gap: 8px; margin: 14px 0; }
@media (min-width: 640px) { .metodos { grid-template-columns: repeat(5, 1fr); } }
.metodo {
    min-height: 48px; border-radius: 12px; border: 2px solid var(--line-strong);
    background: var(--surface); color: var(--fg); font: inherit; font-weight: 700; font-size: 13px;
    cursor: pointer; transition: border-color .15s, background .15s;
}
.metodo:hover { border-color: var(--muted); }
.metodo:focus-visible { outline: none; box-shadow: 0 0 0 3px var(--ring); }
.metodo--activo { border-color: var(--success); background: var(--success-soft); color: var(--success-text); }

.cambio-row { display: flex; justify-content: space-between; align-items: baseline; padding-top: 6px; font-size: 14px; color: var(--muted); }
.cambio-valor { font-size: 18px; color: var(--success-text); }

.qr-toggle { display: flex; justify-content: center; gap: 8px; margin-bottom: 12px; }
.qr-box { border: 1px solid var(--line); background: var(--surface-sunken); border-radius: 16px; padding: 18px; text-align: center; margin-bottom: 12px; }
.qr-titulo { font-weight: 700; color: var(--fg); }
.qr-img { margin: 10px auto; border-radius: 10px; background: white; padding: 6px; }
.qr-payload { margin: 8px 0; word-break: break-all; font-size: 11px; color: var(--muted); }
.qr-monto { font-size: 26px; font-weight: 800; color: var(--fg); }
.qr-hint { font-size: 12.5px; color: var(--muted); margin-top: 4px; }
.qr-ok { margin-top: 8px; font-weight: 700; color: var(--success-text); }
.qr-acciones { display: flex; flex-wrap: wrap; justify-content: center; gap: 8px; margin-top: 12px; }
.qr-estado { margin-top: 8px; text-align: center; font-size: 13.5px; font-weight: 700; color: var(--muted); }
.qr-estado--ok { color: var(--success-text); }

.nota { font-size: 13.5px; color: var(--muted); }
.nota--peligro { font-weight: 700; color: var(--danger-text); }
</style>
