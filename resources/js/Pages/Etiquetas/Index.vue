<script>
import AppLayout from '../../Layouts/AppLayout.vue';
export default { layout: AppLayout };
</script>

<script setup>
import { computed, nextTick, ref } from 'vue';
import JsBarcode from 'jsbarcode';
import { apiGet, buscarProductos, money } from '../../lib/api';

const buscar = ref('');
const resultados = ref([]);
const mostrarResultados = ref(false);
let timer = null;

const producto = ref(null);
const variantes = ref([]); // {valor, etiqueta, precio}
const varianteSel = ref('');
const ancho = ref(40);
const alto = ref(25);
const cantidad = ref(1);
const mostrarPrecio = ref(true);

async function buscarProducto() {
    resultados.value = await buscarProductos(buscar.value, { limit: 15 });
    mostrarResultados.value = true;
}
function onEscribir() { clearTimeout(timer); timer = setTimeout(buscarProducto, 220); }

async function seleccionar(p) {
    producto.value = p;
    mostrarResultados.value = false;
    buscar.value = p.descripcion;
    varianteSel.value = '';
    variantes.value = [{ valor: '', etiqueta: 'Precio normal', precio: Number(p.precio_venta) }];
    if (Number(p.precio_mayoreo) > 0) variantes.value.push({ valor: '__mayoreo', etiqueta: 'Mayoreo', precio: Number(p.precio_mayoreo) });
    try {
        const det = await apiGet(`/api/productos/${p.id}`);
        (det.precios_extra || []).forEach((x, i) => {
            variantes.value.push({ valor: 'x' + i, etiqueta: `${x.nombre} (x${x.multiplicador})`, precio: Number(x.precio) });
        });
    } catch (_) {}
    await nextTick();
    dibujarBarras();
}

const precioActual = computed(() => {
    const v = variantes.value.find((x) => x.valor === varianteSel.value);
    return v ? v.precio : Number(producto.value?.precio_venta || 0);
});

function barrasFake(code) {
    const digits = String(code || '000000').split('');
    let bars = '';
    digits.forEach((d, i) => {
        const w = (parseInt(d, 10) % 4) + 1;
        bars += `<i style="width:${w}px"></i><i style="width:1px;background:transparent"></i>`;
        if (i % 3 === 0) bars += `<i style="width:2px;background:transparent"></i>`;
    });
    return bars;
}

function dibujarBarras() {
    if (!producto.value?.codigo_barras) return;
    document.querySelectorAll('.et-barcode').forEach((svg) => {
        try { JsBarcode(svg, String(producto.value.codigo_barras), { format: 'CODE128', height: 34, displayValue: false, margin: 0 }); } catch (_) {}
    });
}

function cambiarCantidadEtiquetas(delta) {
    cantidad.value = Math.max(1, Math.min(500, (parseInt(cantidad.value) || 1) + delta));
}

function imprimir() {
    window.print();
}
</script>

<template>
    <div>
        <div class="mb-5 rounded-2xl bg-gradient-to-r from-blue-800 via-blue-600 to-blue-500 p-5 text-white">
            <h1 class="text-xl font-bold uppercase tracking-wide">Impresión de Código</h1>
            <p class="text-sm text-blue-100">Generar etiquetas para impresora térmica</p>
        </div>

        <div class="grid gap-4 lg:grid-cols-2">
            <div class="rounded-2xl border border-slate-700 bg-white/15 p-5">
                <div class="relative mb-3">
                    <label class="mb-1 block text-xs font-bold uppercase tracking-wide text-blue-100">Buscar Producto</label>
                    <input v-model="buscar" type="text" placeholder="Buscar producto…" class="w-full rounded-xl border border-slate-600 bg-slate-900 px-3 py-2.5 text-slate-100" autocomplete="off" @input="onEscribir">
                    <div v-if="mostrarResultados" class="absolute left-0 right-0 top-full z-30 mt-1 max-h-64 overflow-auto rounded-xl border border-slate-600 bg-slate-900 shadow-2xl">
                        <div v-for="p in resultados" :key="p.id" class="cursor-pointer border-b border-slate-700 px-3 py-2 hover:bg-blue-500/10" @click="seleccionar(p)">
                            <b>{{ p.descripcion }}</b> <span class="text-xs text-slate-400">{{ p.codigo_barras || '' }}</span>
                            <span class="float-right font-bold text-emerald-400">{{ money(p.precio_venta) }}</span>
                        </div>
                        <div v-if="!resultados.length" class="px-3 py-3 text-slate-400">Sin resultados</div>
                    </div>
                </div>

                <div class="mb-3">
                    <label class="mb-1 block text-xs font-bold uppercase tracking-wide text-slate-400">Seleccionar Talla / Color (precio especial)</label>
                    <select v-model="varianteSel" class="w-full rounded-xl border border-slate-600 bg-slate-900 px-3 py-2.5 text-slate-100" @change="dibujarBarras">
                        <option v-for="v in variantes" :key="v.valor" :value="v.valor">{{ v.etiqueta }} · {{ money(v.precio) }}</option>
                    </select>
                </div>

                <h3 class="mb-2 font-semibold">Configuración de Etiqueta</h3>
                <div class="grid gap-3 sm:grid-cols-2">
                    <div><label class="mb-1 block text-xs font-bold uppercase text-slate-400">Ancho (mm)</label><input v-model="ancho" type="number" min="15" max="100" class="w-full rounded-xl border border-slate-600 bg-slate-900 px-3 py-2.5 text-slate-100"></div>
                    <div><label class="mb-1 block text-xs font-bold uppercase text-slate-400">Alto (mm)</label><input v-model="alto" type="number" min="10" max="80" class="w-full rounded-xl border border-slate-600 bg-slate-900 px-3 py-2.5 text-slate-100"></div>
                </div>
                <div class="mt-3">
                    <label class="mb-1 block text-xs font-bold uppercase text-slate-400">Cantidad de etiquetas</label>
                    <span class="inline-flex items-center gap-1">
                        <button type="button" class="rounded-lg border border-slate-600 px-3 py-2 font-bold" @click="cambiarCantidadEtiquetas(-1)">−</button>
                        <input v-model="cantidad" type="number" min="1" max="500" class="w-24 rounded-lg border border-slate-600 bg-slate-900 px-2 py-2 text-center text-slate-100">
                        <button type="button" class="rounded-lg border border-slate-600 px-3 py-2 font-bold" @click="cambiarCantidadEtiquetas(1)">+</button>
                    </span>
                </div>
                <label class="mt-3 flex items-center gap-2 text-sm"><input v-model="mostrarPrecio" type="checkbox" class="h-4 w-4 accent-blue-500"> Mostrar precio en etiqueta</label>

                <button type="button" :disabled="!producto" class="mt-4 w-full rounded-xl bg-blue-600 py-3 font-bold text-white disabled:opacity-50" @click="imprimir">
                    🖨 GENERAR PDF E IMPRIMIR
                </button>
            </div>

            <div class="rounded-2xl border border-slate-700 bg-slate-800 p-5">
                <h3 class="mb-3 font-semibold">Vista Previa de Etiqueta</h3>
                <div id="etPreview" class="flex justify-center">
                    <div v-if="!producto" class="py-10 text-center text-slate-400">Seleccione un producto para ver la vista previa</div>
                    <div v-else class="sku-label" :style="{ width: Math.round(ancho * 3.78) + 'px' }">
                        <div class="truncate text-[11px] font-bold">{{ producto.descripcion }}</div>
                        <svg v-if="producto.codigo_barras" class="et-barcode mx-auto"></svg>
                        <div v-else class="bars" v-html="barrasFake(producto.id)"></div>
                        <div class="text-[9px] tracking-widest">{{ producto.codigo_barras || '' }}</div>
                        <div v-if="mostrarPrecio" class="text-xs font-extrabold">{{ money(precioActual) }}</div>
                    </div>
                </div>
                <div class="mt-4 overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead><tr class="border-b border-slate-700 text-xs uppercase text-slate-400"><th class="px-2 py-2">Tamaño</th><th class="px-2 py-2">Cantidad</th><th class="px-2 py-2">Precio</th></tr></thead>
                        <tbody><tr><td class="px-2 py-2">{{ ancho }}×{{ alto }} mm</td><td class="px-2 py-2">{{ cantidad }}</td><td class="px-2 py-2">{{ producto ? money(precioActual) : '—' }}</td></tr></tbody>
                    </table>
                </div>
            </div>
        </div>

        <div id="labelSheet" class="mt-5 flex flex-wrap gap-3">
            <template v-if="producto">
                <div v-for="n in Math.min(500, Math.max(1, parseInt(cantidad) || 1))" :key="n" class="sku-label" :style="{ width: Math.round(ancho * 3.78) + 'px' }">
                    <div class="truncate text-[11px] font-bold">{{ producto.descripcion }}</div>
                    <div class="bars" v-html="barrasFake(producto.codigo_barras || producto.id)"></div>
                    <div class="text-[9px] tracking-widest">{{ producto.codigo_barras || '' }}</div>
                    <div v-if="mostrarPrecio" class="text-xs font-extrabold">{{ money(precioActual) }}</div>
                </div>
            </template>
        </div>

        <style>
            .sku-label { border: 1px dashed #64748b; border-radius: 8px; background: #fff; color: #111; padding: 8px; text-align: center; }
            .sku-label .bars { display: flex; justify-content: center; gap: 1px; height: 44px; align-items: stretch; margin: 6px 0; }
            .sku-label .bars i { background: #111; display: block; }
            @media print {
                body * { visibility: hidden; }
                #labelSheet, #labelSheet * { visibility: visible; }
                #labelSheet { position: absolute; left: 0; top: 0; }
            }
        </style>
    </div>
</template>
