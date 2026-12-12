import { defineStore } from 'pinia';
import { computed, ref } from 'vue';
import { apiGet, apiPost, buscarProductos } from '../lib/api';
import { LocalDB } from '../lib/db';
import { useUiStore } from './ui';

const STORAGE_KEY = 'mm_pos_tickets_v1';

// VentasService redondea cada línea antes de sumar el ticket.
export function importeItem({ precio, cantidad, descuento = 0 }) {
    const valor = precio * cantidad - (descuento || 0);
    const centavos = Math.abs(valor) * 100;
    return Math.sign(valor) * Math.round(centavos + centavos * Number.EPSILON) / 100;
}

function ticketVacio(seq) {
    return { id: Date.now() + seq, label: 'T' + seq, items: [], cliente: null, descuento: 0, cotizacion_id: null };
}

export const usePosStore = defineStore('pos', () => {
    const config = ref({
        permitir_sin_stock: false, iva_porcentaje: 13,
        puntos_habilitado: true, puntos_valor: 1, puntos_tipo: 'monto',
        qr_simulado: true, qr_voz: true,
        bascula_habilitada: false, bascula_prefijo: '20', bascula_tipo: 'precio',
    });
    const sessionId = ref('sess_cajero_1');
    const tickets = ref([]);
    const activoIdx = ref(0);
    const seq = ref(1);
    const modoMayoreo = ref(false);
    const qrPantalla = ref(null); // {payload, monto, pagado} del cobro en curso
    const pagadoHasta = ref(0); // timestamp hasta el que la pantalla muestra "pagado"
    const agregarIva = ref(false);
    const pendientesCount = ref(0);

    // UI de selección (modales compartidos)
    const productoPendiente = ref(null);
    const precioPendiente = ref(null);
    const nombreExtraPendiente = ref('');
    const mostrarPrecio = ref(false);
    const mostrarCantidad = ref(false);

    const ticket = computed(() => tickets.value[activoIdx.value] ?? ticketVacio(1));

    const totales = computed(() => {
        const t = ticket.value;
        const subtotal = t.items.reduce((s, i) => s + Math.round(importeItem(i) * 100), 0) / 100;
        const descuento = Math.min(t.descuento || 0, Math.max(0, subtotal));
        return { subtotal, descuento, total: Math.max(0, subtotal - descuento), n: t.items.reduce((s, i) => s + Number(i.cantidad || 0), 0) };
    });

    function persistir() {
        try { localStorage.setItem(STORAGE_KEY, JSON.stringify({ tickets: tickets.value, activoIdx: activoIdx.value, seq: seq.value })); } catch (_) {}
    }

    function inicializar(cfg, sesion) {
        if (cfg) config.value = { ...config.value, ...cfg };
        if (sesion) sessionId.value = sesion;
        if (!tickets.value.length) {
            try {
                const raw = localStorage.getItem(STORAGE_KEY);
                if (raw) {
                    const d = JSON.parse(raw);
                    if (Array.isArray(d.tickets) && d.tickets.length) {
                        tickets.value = d.tickets;
                        activoIdx.value = Math.min(d.activoIdx || 0, d.tickets.length - 1);
                        seq.value = d.seq || (d.tickets.length + 1);
                    }
                }
            } catch (_) {}
        }
        if (!tickets.value.length) {
            tickets.value = [ticketVacio(seq.value++)];
            activoIdx.value = 0;
        }
        actualizarPendientes();
    }

    function nuevoTicket() {
        tickets.value.push(ticketVacio(seq.value++));
        activoIdx.value = tickets.value.length - 1;
        persistir();
        syncPantalla();
    }

    function activarTicket(i) {
        activoIdx.value = i;
        persistir();
        syncPantalla();
    }

    function cerrarTicket(i) {
        if (tickets.value.length <= 1) {
            tickets.value[0] = ticketVacio(seq.value++);
            activoIdx.value = 0;
        } else {
            tickets.value.splice(i, 1);
            activoIdx.value = Math.max(0, Math.min(activoIdx.value, tickets.value.length - 1));
        }
        persistir();
        syncPantalla();
    }

    function opcionesPrecio(p) {
        const ops = [{ nombre: 'Precio Normal', precio: Number(p.precio_venta || 0), extra: '', mult: 1 }];
        if (Number(p.precio_mayoreo || 0) > 0) ops.push({ nombre: 'Precio Mayoreo', precio: Number(p.precio_mayoreo), extra: '', mult: 1 });
        (p.precios_adicionales || []).forEach((x) => ops.push({ nombre: `${x.nombre} (x${x.multiplicador})`, precio: Number(x.precio), extra: x.nombre, mult: Number(x.multiplicador || 1) }));
        return ops;
    }

    function validarStock(item, nuevaCant) {
        if (!item.usa_inventario || config.value.permitir_sin_stock) return true;
        if (typeof item.existencia === 'number' && nuevaCant > item.existencia) {
            useUiStore().warning(`No hay stock suficiente de "${item.descripcion}" (disp. ${item.existencia})`);
            return false;
        }
        return true;
    }

    function agregarItem(p, precio, nombreExtra, mult, cantidadBase) {
        const t = ticket.value;
        const ext = nombreExtra || '';
        const cant = Number(cantidadBase || 1) * (Number(mult || 1));
        const existente = t.items.find((i) => i.producto_id === p.id && (i.precio_extra_nombre || '') === ext && i.precio === precio);
        if (existente) {
            const acumulado = Math.round((existente.cantidad + cant) * 1000) / 1000;
            if (!validarStock(existente, acumulado)) return;
            existente.cantidad = acumulado;
        } else {
            const item = {
                producto_id: p.id, descripcion: p.descripcion, codigo_barras: p.codigo_barras || '',
                tipo_venta: p.tipo_venta, usa_inventario: !!p.usa_inventario, imagen: p.imagen || '',
                existencia: typeof p.existencia === 'number' ? p.existencia : undefined,
                existencia_calculada: !!p.existencia_calculada,
                precio: Number(precio), precio_extra_nombre: ext, cantidad: cant, descuento: 0,
            };
            if (!validarStock(item, cant)) return;
            t.items.push(item);
        }
        persistir();
        syncPantalla();
    }

    function elegirPrecio(precio, nombreExtra = '', mult = 1) {
        const p = productoPendiente.value;
        if (!p) return;
        mostrarPrecio.value = false;
        if (p.tipo_venta === 'granel') {
            precioPendiente.value = Number(precio);
            nombreExtraPendiente.value = nombreExtra || '';
            mostrarCantidad.value = true;
            return;
        }
        agregarItem(p, precio, nombreExtra, mult, 1);
        productoPendiente.value = null;
    }

    function aceptarCantidad(cantidad, precio) {
        const p = productoPendiente.value;
        if (!p) return;
        mostrarCantidad.value = false;
        agregarItem(p, precio, nombreExtraPendiente.value, 1, cantidad);
        productoPendiente.value = null;
    }

    function seleccionarProducto(p) {
        if (!p) return;
        productoPendiente.value = p;
        const ops = opcionesPrecio(p);
        if ((p.precios_adicionales || []).length) {
            mostrarPrecio.value = true;
            return;
        }
        let precio = Number(p.precio_venta || 0);
        if (modoMayoreo.value && Number(p.precio_mayoreo || 0) > 0) precio = Number(p.precio_mayoreo);
        elegirPrecio(precio);
    }

    function cambiarCantidad(idx, delta) {
        const t = ticket.value;
        const it = t.items[idx];
        if (!it) return;
        const step = it.tipo_venta === 'granel' ? 0.5 : 1;
        const nueva = Math.max(0, Math.round(((it.cantidad + delta * step) + Number.EPSILON) * 1000) / 1000);
        if (nueva <= 0) { t.items.splice(idx, 1); persistir(); syncPantalla(); return; }
        if (!validarStock(it, nueva)) return;
        it.cantidad = nueva;
        persistir();
        syncPantalla();
    }

    function fijarCantidad(idx, valor) {
        const it = ticket.value.items[idx];
        const v = parseFloat(valor);
        if (!it || !(v > 0)) return;
        if (!validarStock(it, v)) return;
        it.cantidad = v;
        persistir();
        syncPantalla();
    }

    function quitarItem(idx) {
        ticket.value.items.splice(idx, 1);
        persistir();
        syncPantalla();
    }

    function vaciarTicket() {
        ticket.value.items = [];
        persistir();
        syncPantalla();
    }

    function asignarCliente(cliente) {
        ticket.value.cliente = cliente
            ? { id: Number(cliente.id), nombre: cliente.nombre, telefono: cliente.telefono || '', limite_credito: cliente.limite_credito ?? 0, saldo_actual: cliente.saldo_actual ?? 0, puntos: cliente.puntos ?? 0 }
            : null;
        persistir();
        syncPantalla();
    }

    function setDescuentoTicket(valor) {
        ticket.value.descuento = Math.max(0, parseFloat(valor) || 0);
        persistir();
        syncPantalla();
    }

    let syncTimer = null;
    function syncPantalla(inmediato = false) {
        clearTimeout(syncTimer);
        const ejecutar = async () => {
            const pagado = Date.now() < pagadoHasta.value && ticket.value.items.length === 0;
            try {
                await apiPost(`/api/pantalla-cliente/${encodeURIComponent(sessionId.value)}`, {
                    items: ticket.value.items.map((i) => ({
                        descripcion: i.descripcion, cantidad: i.cantidad,
                        precio: i.precio, importe: importeItem(i),
                    })),
                    total: totales.value.total,
                    cliente: ticket.value.cliente?.nombre ?? '',
                    estado: pagado ? 'pagado' : 'carrito',
                    qr: pagado ? null : qrPantalla.value,
                });
            } catch (_) {}
        };
        if (inmediato) ejecutar();
        else syncTimer = setTimeout(ejecutar, 350);
    }

    function setQrPantalla(qr, inmediato = true) {
        qrPantalla.value = qr
            ? { payload: qr.payload ?? '', monto: qr.monto ?? 0, pagado: !!qr.pagado }
            : null;
        syncPantalla(inmediato);
    }

    async function cargarCotizacion(id) {
        const c = await apiGet(`/api/cotizaciones/${id}`);
        const t = ticket.value;
        t.items = (c.items || []).map((i) => ({
            producto_id: i.producto_id, descripcion: i.descripcion, codigo_barras: '',
            tipo_venta: 'unidad', usa_inventario: true, imagen: '',
            precio: Number(i.precio_unitario), precio_extra_nombre: '',
            cantidad: Number(i.cantidad), descuento: Number(i.descuento || 0),
        }));
        t.descuento = Number(c.descuento_global || 0);
        t.cotizacion_id = c.id;
        if (c.cliente_id) {
            try {
                const cli = await apiGet(`/api/clientes/${c.cliente_id}`);
                if (cli?.id) asignarCliente(cli);
            } catch (_) {}
        }
        persistir();
        syncPantalla();
    }

    /**
     * Etiqueta de balanza impresora (EAN-13): [prefijo][PLU 5][valor 5][ctrl].
     * Primero se verifica coincidencia exacta de código (venta normal).
     * Devuelve {handled:true,error?} si el código era de etiqueta, o {handled:false}.
     */
    async function intentarBarcodeBalanza(term) {
        const prefijo = String(config.value.bascula_prefijo ?? '');
        const limpio = String(term || '').trim();
        if (!prefijo || limpio.length !== 13 || !limpio.startsWith(prefijo)) {
            return { handled: false };
        }

        try {
            const exactos = await buscarProductos(limpio, { limit: 5 });
            if (exactos.some((p) => String(p.codigo_barras || '').trim() === limpio)) {
                return { handled: false }; // producto exacto: venta normal
            }

            const prefixLen = prefijo.length;
            const pluRaw = limpio.substring(prefixLen, prefixLen + 5);
            const pluClean = pluRaw.replace(/^0+/, '') || '0';
            const valRaw = parseFloat(limpio.substring(prefixLen + 5, 12));

            const productos = await buscarProductos(pluClean, { limit: 5 });
            const codigo = (p) => String(p.codigo_barras ?? '').trim();
            const product = productos.find((p) => codigo(p) === pluClean || codigo(p) === pluRaw);
            if (!product) {
                return { handled: true, error: `Producto de báscula no registrado (PLU: ${pluClean})` };
            }

            let qty;
            if (config.value.bascula_tipo === 'precio') {
                qty = (valRaw / 100) / parseFloat(product.precio_venta || 0);
            } else {
                qty = valRaw / 1000;
            }
            if (!(qty > 0)) {
                return { handled: true, error: 'Etiqueta de báscula sin valor válido.' };
            }

            agregarItem(product, Number(product.precio_venta || 0), '', 1, Math.round(qty * 1000) / 1000);
            return { handled: true };
        } catch (e) {
            if (e instanceof TypeError) return { handled: false }; // sin red: sigue búsqueda normal/cache
            return { handled: false };
        }
    }

    function abrirPantallaCliente() {
        window.open('/pantalla-cliente/' + encodeURIComponent(sessionId.value), 'pantallaCliente', 'width=1100,height=750');
    }

    async function actualizarPendientes() {
        try { pendientesCount.value = (await LocalDB.pendientes()).length; } catch (_) {}
    }

    async function sincronizarPendientes() {
        let ok = 0;
        const errores = [];
        try {
            const pendientes = await LocalDB.pendientes();
            for (const reg of pendientes) {
                try {
                    await apiPost('/api/ventas', reg.payload);
                    await LocalDB.borrarPendiente(reg.id);
                    ok++;
                } catch (e) {
                    if (e instanceof TypeError) break; // sin red: reintentar después
                    errores.push(e.message); // negocio (p.ej. stock): se conserva en cola
                    try { await LocalDB.marcarError(reg.id, e.message); } catch (_) {}
                }
            }
        } catch (_) {}
        await actualizarPendientes();
        return { ok, errores, total: ok + errores.length };
    }

    async function refrescarCache() {
        const [productos, clis] = await Promise.all([
            fetch('/api/buscar-productos?all=1', { credentials: 'same-origin' }).then((r) => r.json()),
            fetch('/api/buscar-clientes?all=1', { credentials: 'same-origin' }).then((r) => r.json()),
        ]);
        await LocalDB.clearStore('productos');
        await LocalDB.putMany('productos', productos);
        await LocalDB.clearStore('clientes');
        await LocalDB.putMany('clientes', clis);
        return productos.length;
    }

    /**
     * Envía el cobro. Devuelve {venta} | {offline:true} | lanza Error con mensaje de negocio.
     */
    async function cobrar(payloadParcial) {
        const t = ticket.value;
        const payload = {
            items: t.items.map((i) => ({
                producto_id: i.producto_id, cantidad: i.cantidad, precio: i.precio,
                precio_extra_nombre: i.precio_extra_nombre || '', descuento: i.descuento || 0,
            })),
            cliente_id: t.cliente?.id ?? null,
            descuento_global: t.descuento || 0,
            cotizacion_id: t.cotizacion_id || null,
            session_id: sessionId.value,
            client_uuid: (typeof crypto !== 'undefined' && crypto.randomUUID) ? crypto.randomUUID() : null,
            ...payloadParcial,
        };

        try {
            const data = await apiPost('/api/ventas', payload);
            try { localStorage.setItem('mm_ultimo_ticket', String(data.venta_id)); } catch (_) {}
            pagadoHasta.value = Date.now() + 12000;
            t.items = [];
            t.cliente = null;
            t.descuento = 0;
            t.cotizacion_id = null;
            persistir();
            syncPantalla();
            return { venta: data };
        } catch (e) {
            if (e instanceof TypeError) {
                await LocalDB.addVentaOffline(payload);
                await actualizarPendientes();
                t.items = [];
                t.cliente = null;
                t.descuento = 0;
                persistir();
                syncPantalla();
                return { offline: true };
            }
            throw e;
        }
    }

    return {
        config, sessionId, tickets, activoIdx, seq, modoMayoreo, agregarIva, pendientesCount,
        productoPendiente, precioPendiente, mostrarPrecio, mostrarCantidad,
        ticket, totales,
        inicializar, nuevoTicket, activarTicket, cerrarTicket,
        opcionesPrecio, seleccionarProducto, elegirPrecio, aceptarCantidad,
        cambiarCantidad, fijarCantidad, quitarItem, vaciarTicket,
        asignarCliente, setDescuentoTicket, syncPantalla, abrirPantallaCliente, cargarCotizacion,
        qrPantalla, setQrPantalla, intentarBarcodeBalanza,
        actualizarPendientes, sincronizarPendientes, refrescarCache, cobrar,
    };
});
