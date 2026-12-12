import { defineStore } from 'pinia';
import { computed, ref } from 'vue';
import { apiGet, apiPost, buscarProductos } from '../lib/api';
import { LocalDB } from '../lib/db';
import { crearColaSecuencial } from '../lib/colaSecuencial';
import { consultarBolsa, esCodigoPesaje } from '../lib/pesajeCaja';
import { resolverEnter } from '../lib/resolverEnter';
import { uuid } from '../lib/uuid';
import { useUiStore } from './ui';

const STORAGE_KEY = 'mm_pos_tickets_v1';

// VentasService redondea cada línea antes de sumar el ticket.
export function importeItem({ precio, cantidad, descuento = 0, pesaje_codigo, importe_pesaje, error_pesaje }) {
    if (pesaje_codigo) return error_pesaje ? 0 : importe_pesaje;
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
    const encolar = crearColaSecuencial();
    const lecturas = ref(0);
    const conPesajes = computed(() => ticket.value.items.some(i => i.pesaje_codigo));
    const cobrando = ref(false);
    const bloqueoCobro = computed(() => {
        if (lecturas.value) return 'Procesando código…';
        if (ticket.value.items.some(i => i.error_pesaje)) return 'Hay etiquetas sin validar. Reintenta o quítalas del ticket.';
        if (ticket.value.cobroPendiente && (ticket.value.cobroPendiente.cajero !== config.value.cajero_id
            || ticket.value.cobroPendiente.payload.sucursal_id !== config.value.sucursal_id)) {
            return 'Recupera este cobro con el cajero y la sucursal originales.';
        }
        return '';
    });

    const totales = computed(() => {
        const t = ticket.value;
        const subtotal = t.items.reduce((s, i) => s + Math.round(importeItem(i) * 100), 0) / 100;
        const descuento = Math.min(t.descuento || 0, Math.max(0, subtotal));
        const n = t.items.reduce((s, i) => s + (i.pesaje_codigo ? 1 : Number(i.cantidad || 0)), 0);
        return { subtotal, descuento, total: Math.max(0, subtotal - descuento), n };
    });

    function persistir() {
        try { localStorage.setItem(STORAGE_KEY, JSON.stringify({ tickets: tickets.value, activoIdx: activoIdx.value, seq: seq.value })); } catch (_) { return false; }
        return true;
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
        return revalidarPesajes();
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
        if (tickets.value[i]?.cobroPendiente) return;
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
        if (ticket.value.cobroPendiente) return;
        const t = ticket.value;
        const ext = nombreExtra || '';
        const cant = Number(cantidadBase || 1) * (Number(mult || 1));
        const existente = t.items.find((i) => !i.pesaje_codigo && i.producto_id === p.id && (i.precio_extra_nombre || '') === ext && i.precio === precio);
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
        if (ticket.value.cobroPendiente) return;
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
        if (ticket.value.cobroPendiente) return;
        const t = ticket.value;
        const it = t.items[idx];
        if (!it || it.pesaje_codigo) return;
        const step = it.tipo_venta === 'granel' ? 0.5 : 1;
        const nueva = Math.max(0, Math.round(((it.cantidad + delta * step) + Number.EPSILON) * 1000) / 1000);
        if (nueva <= 0) { t.items.splice(idx, 1); persistir(); syncPantalla(); return; }
        if (!validarStock(it, nueva)) return;
        it.cantidad = nueva;
        persistir();
        syncPantalla();
    }

    function fijarCantidad(idx, valor) {
        if (ticket.value.cobroPendiente) return;
        const it = ticket.value.items[idx];
        const v = parseFloat(valor);
        if (!it || it.pesaje_codigo || !(v > 0)) return;
        if (!validarStock(it, v)) return;
        it.cantidad = v;
        persistir();
        syncPantalla();
    }

    function quitarItem(idx) {
        if (ticket.value.cobroPendiente) return;
        ticket.value.items.splice(idx, 1);
        persistir();
        syncPantalla();
    }

    function vaciarTicket() {
        if (ticket.value.cobroPendiente) return;
        delete ticket.value.avisoPago;
        ticket.value.items = [];
        persistir();
        syncPantalla();
    }

    function asignarCliente(cliente) {
        if (ticket.value.cobroPendiente) return;
        ticket.value.cliente = cliente
            ? { id: Number(cliente.id), nombre: cliente.nombre, telefono: cliente.telefono || '', limite_credito: cliente.limite_credito ?? 0, saldo_actual: cliente.saldo_actual ?? 0, puntos: cliente.puntos ?? 0 }
            : null;
        persistir();
        syncPantalla();
    }

    function setDescuentoTicket(valor) {
        if (ticket.value.cobroPendiente) return;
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
                    items: ticket.value.items.filter(i => !i.error_pesaje).map((i) => ({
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

    function avisarPagoQr(qr) {
        if (!conPesajes.value) return;
        ticket.value.avisoPago = 'QR autorizado ' + qr.qr_id + '. Confirma la venta o concilia el pago antes de volver a cobrar.';
        persistir();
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
        if (t.cobroPendiente) return;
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

    // La referencia local identifica la bolsa. Tras restaurar, solo el servidor fija sus valores.
    let revision = 0;
    async function revalidarPesajes() {
        const actual = ++revision;
        const vistos = new Set();
        const tareas = [];
        for (const t of tickets.value) {
            for (const item of t.items) {
                const codigo = item.pesaje_codigo;
                if (!codigo) continue;
                if (vistos.has(codigo)) {
                    item.error_pesaje = 'Folio duplicado. Quita esta línea.';
                    continue;
                }
                vistos.add(codigo);
                if (t.cobroPendiente) continue;
                item.error_pesaje = 'Verificando etiqueta…';
                tareas.push(consultarBolsa(codigo, config.value.sucursal_id).then(bolsa => {
                    if (actual !== revision || !t.items.includes(item)) return;
                    if (!bolsa) throw new Error('Este código ya no identifica una bolsa.');
                    t.items.splice(t.items.indexOf(item), 1, bolsa);
                }).catch(e => {
                    if (actual === revision) item.error_pesaje = e.message;
                }));
            }
        }
        if (!tareas.length) return;
        await Promise.all(tareas);
        if (actual !== revision) return;
        persistir();
        syncPantalla();
    }

    // Una misma cola para lector USB, Enter y cámara, incluso con lecturas consecutivas.
    function leerCodigo(texto, mostrarLista) {
        const codigo = String(texto ?? '').trim();
        if (!codigo) return;
        const original = ticket.value;
        const items = original.items;
        const sucursal = config.value.sucursal_id;
        function comprobarTicket() {
            if (original.cobroPendiente) throw new Error('Recupera el cobro antes de editar el ticket.');
            if (ticket.value !== original || original.items !== items || sucursal !== config.value.sucursal_id) {
                throw new Error('Cambió el ticket o la sucursal. Vuelve a escanear ' + codigo + '.');
            }
        }
        lecturas.value++;
        return encolar(async () => {
            try {
                comprobarTicket();
                const interno = esCodigoPesaje(codigo);
                if (interno) {
                    const bolsa = await consultarBolsa(codigo, sucursal);
                    comprobarTicket();
                    if (bolsa) {
                        const previo = tickets.value.find(t => t.items.some(i => i.pesaje_codigo === codigo));
                        if (previo) {
                            const donde = previo === original ? 'este ticket' : 'el ticket ' + previo.label;
                            throw new Error('La etiqueta ' + codigo + ' ya está en ' + donde + '.');
                        }
                        items.push(bolsa);
                        persistir();
                        syncPantalla();
                        return;
                    }
                } else {
                    const balanza = await intentarBarcodeBalanza(codigo, comprobarTicket);
                    if (balanza.handled) {
                        if (balanza.error) useUiStore().warning(balanza.error);
                        return;
                    }
                }
                const filas = await buscarProductos(codigo, interno ? { exacto: 1, limit: 1 } : { limit: 15 });
                comprobarTicket();
                const resultado = resolverEnter(codigo, filas);
                if (resultado.tipo === 'producto') seleccionarProducto(resultado.producto);
                else if (resultado.tipo === 'lista' && mostrarLista) mostrarLista(codigo, filas);
                else useUiStore().warning('No se encontró: ' + codigo);
            } catch (e) {
                useUiStore().warning(e.message || 'No se pudo leer el código.');
            } finally {
                lecturas.value--;
            }
        });
    }

    /**
     * Etiqueta de balanza impresora (EAN-13): [prefijo][PLU 5][valor 5][ctrl].
     * Primero se verifica coincidencia exacta de código (venta normal).
     * Devuelve {handled:true,error?} si el código era de etiqueta, o {handled:false}.
     */
    async function intentarBarcodeBalanza(term, comprobarTicket = () => {}) {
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

            comprobarTicket();
            agregarItem(product, Number(product.precio_venta || 0), '', 1, Math.round(qty * 1000) / 1000);
            return { handled: true };
        } catch {
            comprobarTicket();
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

    function detalleCobro() {
        return {
            ...(conPesajes.value ? { sucursal_id: config.value.sucursal_id } : {}),
            items: ticket.value.items.map(i => ({
                producto_id: i.producto_id, cantidad: i.cantidad, precio: i.precio,
                precio_extra_nombre: i.precio_extra_nombre || '', descuento: i.descuento || 0,
                ...(i.pesaje_codigo ? { pesaje_codigo: i.pesaje_codigo, gramos: i.gramos, importe: i.importe_pesaje } : {}),
            })),
        };
    }

    async function validarCobro() {
        if (!conPesajes.value || ticket.value.cobroPendiente) return;
        if (bloqueoCobro.value) throw new Error(bloqueoCobro.value);
        const datos = await apiPost('/api/ventas/validar-pesajes', detalleCobro(), { signal: AbortSignal.timeout?.(10000) });
        if (!datos.ok || datos.subtotal !== totales.value.subtotal) throw new Error('Revisa el subtotal de las etiquetas.');
    }

    async function cobrar(payloadParcial) {
        if (bloqueoCobro.value) throw new Error(bloqueoCobro.value);
        if (cobrando.value) throw new Error('Ya se está procesando el cobro.');
        const t = ticket.value;
        const etiquetado = conPesajes.value || !!t.cobroPendiente;
        const payload = t.cobroPendiente?.payload ?? {
            ...detalleCobro(),
            cliente_id: t.cliente?.id ?? null,
            descuento_global: t.descuento || 0,
            cotizacion_id: t.cotizacion_id || null,
            session_id: sessionId.value,
            client_uuid: uuid(),
            ...payloadParcial,
        };

        if (etiquetado && !t.cobroPendiente) {
            t.cobroPendiente = { payload, cajero: config.value.cajero_id };
            if (!persistir()) {
                delete t.cobroPendiente;
                throw new Error('No se pudo guardar el intento en esta caja. Revisa el almacenamiento antes de cobrar.');
            }
        }
        cobrando.value = true;
        try {
            const data = await apiPost('/api/ventas', payload, etiquetado ? { signal: AbortSignal.timeout?.(15000) } : {});
            if (!data.ok || !data.venta_id) throw new Error('Falta la confirmación de venta.');
            delete t.cobroPendiente;
            delete t.avisoPago;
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
            if (etiquetado) {
                if (e.status !== 422) throw new Error('Sin confirmación. Recupera este cobro al reconectar. No vuelvas a pedir el pago.');
                delete t.cobroPendiente;
                const qr = payload.qr_id;
                if (qr || payload.metodo_pago === 'tarjeta' || payload.pagos?.tarjeta > 0) {
                    t.avisoPago = 'Venta rechazada. Si se autorizó el pago, concilia ' + (qr || 'la tarjeta') + ' antes de continuar. No vuelvas a cobrar.';
                }
                persistir();
                throw e;
            }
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
        } finally {
            cobrando.value = false;
        }
    }

    return {
        conPesajes, validarCobro, config, sessionId, tickets, activoIdx, seq, modoMayoreo, agregarIva, pendientesCount,
        productoPendiente, precioPendiente, mostrarPrecio, mostrarCantidad,
        ticket, totales, leerCodigo, revalidarPesajes, bloqueoCobro,
        inicializar, nuevoTicket, activarTicket, cerrarTicket,
        opcionesPrecio, seleccionarProducto, elegirPrecio, aceptarCantidad,
        cambiarCantidad, fijarCantidad, quitarItem, vaciarTicket,
        asignarCliente, setDescuentoTicket, syncPantalla, abrirPantallaCliente, cargarCotizacion,
        qrPantalla, setQrPantalla, avisarPagoQr, intentarBarcodeBalanza,
        actualizarPendientes, sincronizarPendientes, refrescarCache, cobrar,
    };
});
