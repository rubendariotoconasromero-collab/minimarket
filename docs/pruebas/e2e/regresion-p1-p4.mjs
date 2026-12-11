import { spawn, execFileSync } from 'node:child_process';
import { writeFileSync, mkdirSync } from 'node:fs';
import { setTimeout as sleep } from 'node:timers/promises';

const EDGE = 'C:\\Program Files (x86)\\Microsoft\\Edge\\Application\\msedge.exe';
const PORT = 9360;
const BASE = 'http://127.0.0.1:8001';
const OUT = 'C:\\laragon\\www\\minimarket\\laravel-app\\docs\\pruebas\\capturas\\regresion';
mkdirSync(OUT, { recursive: true });

const S = {};
const resultados = [];
const consolaGlobal = [];
const redGlobal = [];

function db(query) {
    return execFileSync('mysql', ['-u', 'root', '-D', 'minimarket_laravel', '-N', '-B', '-e', query], { encoding: 'utf8' }).trim();
}
function dbOne(query) {
    return (db(query).split('\n')[0] ?? '').trim();
}
function parseMoney(texto) {
    return Number(String(texto ?? '').replace(/[^\d,-]/g, '').replace(/\./g, '').replace(',', '.'));
}

const PERFIL = `${OUT}\\..\\perfil-regresion-p1p4-${Date.now()}`;
const edge = spawn(EDGE, [
    '--headless=new', '--no-sandbox', '--disable-gpu', `--remote-debugging-port=${PORT}`,
    `--user-data-dir=${PERFIL}`, '--window-size=1366,900', 'about:blank',
], { stdio: 'ignore' });

async function jsonHttp(url, method = 'GET') {
    const r = await fetch(url, { method });
    return r.json();
}
let version = null;
for (let i = 0; i < 50; i++) {
    try { version = await jsonHttp(`http://127.0.0.1:${PORT}/json/version`); break; } catch { await sleep(200); }
}
if (!version) throw new Error('CDP no disponible');

class Client {
    constructor(wsUrl) {
        this.ws = new WebSocket(wsUrl);
        this.seq = 0;
        this.pend = new Map();
        this.consola = [];
        this.red = [];
        this.enfocado = false;
    }
    async abrir() {
        await new Promise((res, rej) => { this.ws.onopen = res; this.ws.onerror = rej; });
        this.ws.onmessage = (e) => {
            const m = JSON.parse(e.data);
            if (m.id && this.pend.has(m.id)) { this.pend.get(m.id)(m); this.pend.delete(m.id); return; }
            if (m.method === 'Runtime.exceptionThrown') this.consola.push('exception: ' + (m.params?.exceptionDetails?.text ?? ''));
            if (m.method === 'Runtime.consoleAPICalled' && m.params?.type === 'error') {
                this.consola.push('console.error: ' + (m.params.args?.map((a) => a.value ?? a.description).join(' ') ?? ''));
            }
            if (m.method === 'Network.responseReceived' && m.params?.response?.status >= 400) {
                this.red.push(`${m.params.response.status} ${m.params.response.url}`);
            }
            if (m.method === 'Network.loadingFailed') {
                this.red.push(`FAILED ${m.params.errorText} ${m.params.requestId}`);
            }
        };
        return this;
    }
    send(method, params = {}) {
        return new Promise((resolve, reject) => {
            const id = ++this.seq;
            this.pend.set(id, (m) => (m.error ? reject(new Error(JSON.stringify(m.error))) : resolve(m.result)));
            this.ws.send(JSON.stringify({ id, method, params }));
        });
    }
    async eval(expression) {
        const r = await this.send('Runtime.evaluate', { expression, returnByValue: true, awaitPromise: true });
        if (r.exceptionDetails) throw new Error(JSON.stringify(r.exceptionDetails).slice(0, 400));
        return r.result?.value;
    }
    async wait(expr, timeout = 15000) {
        const fin = Date.now() + timeout;
        while (Date.now() < fin) {
            if (await this.eval(expr)) return true;
            await sleep(120);
        }
        return false;
    }
    async nav(path, timeout = 15000) {
        await this.send('Page.navigate', { url: BASE + path });
        await this.wait(`!!document.querySelector('h1')`, timeout);
        await sleep(300);
    }
    async ancho(width, height = 900) {
        await this.send('Emulation.setDeviceMetricsOverride', {
            width, height, deviceScaleFactor: 1, mobile: width < 768,
        });
    }
    async captura(nombre) {
        const r = await this.send('Page.captureScreenshot', { format: 'png', captureBeyondViewport: false });
        writeFileSync(`${OUT}\\${nombre}.png`, Buffer.from(r.data, 'base64'));
    }
    async tecla(key, vk = 0, text = undefined) {
        await this.send('Input.dispatchKeyEvent', {
            type: 'keyDown', key, code: key, windowsVirtualKeyCode: vk, nativeVirtualKeyCode: vk,
            ...(text ? { text } : {}),
        });
        await this.send('Input.dispatchKeyEvent', { type: 'keyUp', key, code: key, windowsVirtualKeyCode: vk, nativeVirtualKeyCode: vk });
        await sleep(150);
    }
    async escribir(texto) {
        await this.send('Input.insertText', { text: texto });
        await sleep(80);
    }
}

const target = await jsonHttp(`http://127.0.0.1:${PORT}/json/new?about:blank`, 'PUT');
const main = await new Client(target.webSocketDebuggerUrl).abrir();
await main.send('Page.enable');
await main.send('Runtime.enable');
await main.send('Network.enable');
await main.send('Emulation.setFocusEmulationEnabled', { enabled: true });
await main.ancho(1366);

async function clickBoton(texto, scope = 'body') {
    const ok = await main.eval(`(()=>{
        const cont = document.querySelector(${JSON.stringify(scope)}) ?? document;
        const b = [...cont.querySelectorAll('button')].find((x) => x.innerText.trim() === ${JSON.stringify(texto)} && x.getClientRects().length);
        if (!b) return false;
        b.click();
        return true;
    })()`);
    if (!ok) throw new Error(`No se encontró el botón: ${texto}`);
    await sleep(250);
}
async function clickBotonContiene(texto, scope = 'body') {
    const ok = await main.eval(`(()=>{
        const cont = document.querySelector(${JSON.stringify(scope)}) ?? document;
        const b = [...cont.querySelectorAll('button')].find((x) => x.innerText.includes(${JSON.stringify(texto)}) && x.getClientRects().length);
        if (!b) return false;
        b.click();
        return true;
    })()`);
    if (!ok) throw new Error(`No se encontró el botón que contiene: ${texto}`);
    await sleep(250);
}
async function campo(label) {
    const id = await main.eval(`(()=>{
        const l = [...document.querySelectorAll('label')].find((x) => x.textContent.trim().toLowerCase().startsWith(${JSON.stringify(label.toLowerCase())}));
        if (!l) return null;
        return l.getAttribute('for');
    })()`);
    if (!id) throw new Error(`No se encontró el campo: ${label}`);
    return `#${id}`;
}
async function setField(label, valor) {
    const sel = await campo(label);
    const ok = await main.eval(`(()=>{
        const el = document.querySelector(${JSON.stringify(sel)});
        if (!el) return false;
        const proto = el.tagName === 'SELECT' ? window.HTMLSelectElement.prototype : window.HTMLInputElement.prototype;
        const s = Object.getOwnPropertyDescriptor(proto, 'value').set;
        s.call(el, ${JSON.stringify(String(valor))});
        el.dispatchEvent(new Event(el.tagName === 'SELECT' ? 'change' : 'input', { bubbles: true }));
        return true;
    })()`);
    if (!ok) throw new Error(`No se pudo escribir en: ${label}`);
    await sleep(120);
}
async function setSelector(selector, valor) {
    const ok = await main.eval(`(()=>{
        const el = document.querySelector(${JSON.stringify(selector)});
        if (!el) return false;
        const s = Object.getOwnPropertyDescriptor(window.HTMLInputElement.prototype, 'value').set;
        s.call(el, ${JSON.stringify(String(valor))});
        el.dispatchEvent(new InputEvent('input', { bubbles: true, data: ${JSON.stringify(String(valor))} }));
        return true;
    })()`);
    if (!ok) throw new Error(`No se encontró el selector: ${selector}`);
    await sleep(120);
}
const listBox = () => main.eval(`!!document.querySelector('[role="listbox"]')`);
const opciones = () => main.eval(`[...document.querySelectorAll('[role="option"]')].map((o) => o.innerText)`);
async function elegirOpcion(i = 0) {
    const ok = await main.eval(`(()=>{ const o=document.querySelectorAll('[role="option"]')[${i}]; if(!o) return false; o.dispatchEvent(new MouseEvent('mousedown',{bubbles:true})); return true; })()`);
    if (!ok) throw new Error(`No existe la opción ${i}`);
    await sleep(250);
}
async function limpiarInput(selector) {
    await main.eval(`(()=>{ const el=document.querySelector(${JSON.stringify(selector)}); if(!el) return; el.focus(); const s=Object.getOwnPropertyDescriptor(window.HTMLInputElement.prototype,'value').set; s.call(el,''); el.dispatchEvent(new InputEvent('input',{bubbles:true,data:''})); })()`);
    await sleep(150);
}
async function vaciarTicket() {
    await clickBoton('Eliminar todo');
    await main.wait(`!!document.querySelector('.ui-modal')`);
    await clickBoton('Sí, vaciar', '.ui-modal');
    await main.wait(`!document.querySelector('.ui-modal')`);
}
async function abrirCaja(fondo = 250) {
    await main.nav('/cierre-caja');
    if (await main.eval(`document.body.innerText.includes('No hay caja abierta')`)) {
        await main.eval(`(()=>{ const el=document.querySelector('input[aria-label="Fondo inicial"]'); const s=Object.getOwnPropertyDescriptor(window.HTMLInputElement.prototype,'value').set; s.call(el,${JSON.stringify(String(fondo))}); el.dispatchEvent(new InputEvent('input',{bubbles:true,data:${JSON.stringify(String(fondo))}})); return true; })()`);
        await clickBoton('Abrir caja');
        await main.wait(`!document.body.innerText.includes('No hay caja abierta')`);
    }
    const id = dbOne(`SELECT ct.id FROM caja_turnos ct JOIN usuarios u ON u.id=ct.usuario_id WHERE u.usuario='demo' AND ct.estado='abierta' ORDER BY ct.id DESC LIMIT 1`);
    if (!id) throw new Error('No hay turno abierto para demo');
    return id;
}
async function login(usuario, contrasena = usuario) {
    await main.nav('/login');
    await main.eval(`(()=>{ function setVal(el,v){ const s=Object.getOwnPropertyDescriptor(window.HTMLInputElement.prototype,'value').set; s.call(el,v); el.dispatchEvent(new InputEvent('input',{bubbles:true,data:v})); } setVal(document.getElementById('usuario'),${JSON.stringify(usuario)}); setVal(document.getElementById('contrasena'),${JSON.stringify(contrasena)}); document.querySelector('form').requestSubmit(); return 'ok'; })()`);
    if (!(await main.wait(`location.pathname === '/dashboard'`, 20000))) throw new Error('Login no redirigió a dashboard');
    await sleep(500);
}
async function stock(codigo, sucursalId = 1) {
    return dbOne(`SELECT ps.stock FROM productos p JOIN producto_sucursal ps ON ps.producto_id=p.id WHERE p.codigo_barras='${codigo}' AND ps.sucursal_id=${sucursalId}`);
}
async function ventaIdPorFolio(folio) {
    return dbOne(`SELECT id FROM ventas WHERE folio='${folio}' ORDER BY id DESC LIMIT 1`);
}

let erroresAntes = 0;
let redAntes = 0;
async function prueba(id, descripcion, fn) {
    erroresAntes = main.consola.length;
    redAntes = main.red.length;
    const fallos = [];
    try {
        await fn(fallos);
    } catch (e) {
        fallos.push(e.message);
    }
    const consola = main.consola.slice(erroresAntes);
    const red = main.red.slice(redAntes);
    const ok = fallos.length === 0;
    resultados.push({ id, descripcion, ok, fallos, consola, red });
    if (!ok) {
        try { await main.captura(`FALLA-${id.replaceAll('.', '-')}`); } catch {}
    }
    console.log(`${ok ? 'OK ' : 'FALLA'} ${id} ${descripcion}${ok ? '' : ' :: ' + fallos.join(' | ')}`);
    return ok;
}

// P1.1 / P1.2 Login
await main.nav('/login');
await prueba('P1.1', 'Login muestra credenciales demo y no tiene errores de consola', async (fallos) => {
    if (!(await main.wait(`!!document.querySelector('form')`))) throw new Error('No cargó el login');
    if (!(await main.eval(`document.body.innerText.includes('demo/demo')`))) fallos.push('No se ven credenciales demo');
    await main.captura('P1.1-login.png');
});
await prueba('P1.2', 'Login demo/demo entra al Dashboard y muestra Sucursal Centro', async (fallos) => {
    await login('demo', 'demo');
    if (!(await main.eval(`document.body.innerText.includes('Sucursal Centro')`))) fallos.push('No muestra Sucursal Centro');
    await main.captura('P1.2-dashboard.png');
});
await prueba('P1.3', 'Abrir caja con fondo 250', async (fallos) => {
    S.turnoId = await abrirCaja(250);
    const estado = dbOne(`SELECT estado FROM caja_turnos WHERE id=${S.turnoId}`);
    if (estado !== 'abierta') fallos.push(`estado=${estado}`);
    await main.captura('P1.3-caja-abierta.png');
});

// P2 producto de prueba: ya existe de la corrida anterior, se verifica y reutiliza.
await prueba('P2.1', 'Queso balanza PRUEBA existente y labels asociados', async (fallos) => {
    await main.nav('/productos');
    await clickBoton('Nuevo');
    await main.wait(`!!document.querySelector('.ui-modal')`);
    await sleep(300);

    const asociado = await main.eval(`(()=>{
        const l=[...document.querySelectorAll('.ui-modal label')].find((x)=>x.textContent.trim().startsWith('Descripción'));
        if(!l) return null;
        l.click();
        const a=document.activeElement;
        return { for: l.getAttribute('for'), activo: a?.id ?? null, ok: !!l.getAttribute('for') && a?.id === l.getAttribute('for') };
    })()`);
    if (!asociado?.ok) fallos.push(`Label Descripción no enfoca el campo (${JSON.stringify(asociado)})`);

    const imagen = await main.eval(`(()=>{
        const l=[...document.querySelectorAll('.ui-modal label')].find((x)=>x.textContent.trim().startsWith('Imagen (archivo)'));
        if(!l) return null;
        l.click();
        const a=document.activeElement;
        return { for: l.getAttribute('for'), activo: a?.id ?? null, tag: a?.tagName ?? null };
    })()`);
    if (imagen?.for !== 'producto-imagen-file' || imagen?.activo !== 'producto-imagen-file') {
        fallos.push(`Label Imagen no enfoca el archivo (${JSON.stringify(imagen)})`);
    }
    const previewLabel = await main.eval(`[...document.querySelectorAll('.ui-modal .preview-field__label')].some((x)=>x.textContent.trim()==='Vista previa')`);
    if (!previewLabel) fallos.push('No se encontró el encabezado Vista previa');

    await clickBoton('Cancelar', '.ui-modal');
    await main.wait(`!document.querySelector('.ui-modal')`);

    S.productoId = dbOne(`SELECT id FROM productos WHERE codigo_barras='00099' ORDER BY id DESC LIMIT 1`);
    const p = dbOne(`SELECT CONCAT(codigo_barras,'|',tipo_venta,'|',descripcion) FROM productos WHERE id=${S.productoId}`);
    if (!p.startsWith('00099|granel|Queso balanza PRUEBA')) fallos.push(`producto=${p}`);
    const st = await stock('00099');
    if (Number(st) !== 10) fallos.push(`stock=${st}`);
    await main.captura('P2.1-producto-existente.png');
});

// P3 Ventas
await prueba('P3.1', 'Ventas al entrar sin lista y con foco en buscarProducto', async (fallos) => {
    await main.nav('/ventas');
    await sleep(600);
    if (await listBox()) fallos.push('La lista está abierta al entrar');
    const activo = await main.eval(`document.activeElement?.id ?? null`);
    if (activo !== 'buscarProducto') fallos.push(`foco=${activo}`);
    await main.captura('P3.1-ventas-al-entrar.png');
});
await prueba('P3.2', 'Escribir a abre lista y Escape la cierra conservando texto', async (fallos) => {
    await setSelector('#buscarProducto', 'a');
    if (!(await main.wait(`!!document.querySelector('[role="listbox"]')`))) throw new Error('No abrió la lista');
    await main.captura('P3.2-lista-abierta.png');
    await main.tecla('Escape', 27);
    if (await listBox()) fallos.push('Escape no cerró la lista');
    if ((await main.eval(`document.getElementById('buscarProducto').value`)) !== 'a') fallos.push('El texto no se conservó');
});
await prueba('P3.3', 'Clic en Ticket actual cierra la lista', async (fallos) => {
    await limpiarInput('#buscarProducto');
    await setSelector('#buscarProducto', 'a');
    await main.wait(`!!document.querySelector('[role="listbox"]')`);
    await main.eval(`(()=>{ const c=[...document.querySelectorAll('.card')].find((x)=>x.innerText.includes('Ticket actual')); c?.dispatchEvent(new PointerEvent('pointerdown',{bubbles:true})); return true; })()`);
    await sleep(250);
    if (await listBox()) fallos.push('El clic no cerró la lista');
});
await prueba('P3.4', 'Tab cierra la lista', async (fallos) => {
    await limpiarInput('#buscarProducto');
    await setSelector('#buscarProducto', 'a');
    await main.wait(`!!document.querySelector('[role="listbox"]')`);
    await main.tecla('Tab', 9);
    await sleep(250);
    if (await listBox()) fallos.push('Tab no cerró la lista');
});
await prueba('P3.5', 'Backspace hasta vaciar cierra lista y no muestra Sin resultados', async (fallos) => {
    await main.eval(`document.getElementById('buscarProducto').focus()`);
    await main.tecla('Backspace', 8);
    await sleep(200);
    const valor = await main.eval(`document.getElementById('buscarProducto').value`);
    if (valor !== '') fallos.push(`input=${valor}`);
    if (await listBox()) fallos.push('La lista sigue abierta');
});
await prueba('P3.6', 'Clic en campo vacío no abre lista', async (fallos) => {
    await main.eval(`document.getElementById('buscarProducto').focus()`);
    await sleep(350);
    if (await listBox()) fallos.push('La lista se abrió al enfocar');
});
await prueba('P3.7', 'escribir ar, ↓, ↓, Enter agrega el segundo resultado', async (fallos) => {
    await limpiarInput('#buscarProducto');
    await setSelector('#buscarProducto', 'ar');
    await main.wait(`document.querySelectorAll('[role="option"]').length > 0`);
    const opts = await opciones();
    await main.tecla('ArrowDown', 40);
    await main.tecla('ArrowDown', 40);
    await main.tecla('Enter', 13, '\r');
    await sleep(500);
    const cart = await main.eval(`[...document.querySelectorAll('.cart-table .prod__nombre')].map((e)=>e.innerText)`);
    const esperado = opts[1]?.split('\n')[0];
    if (!cart.some((x) => esperado && x.includes(esperado))) fallos.push(`Se esperaba ${esperado}; ticket=${JSON.stringify(cart)}; opciones=${JSON.stringify(opts)}`);
    if (await listBox()) fallos.push('La lista quedó abierta');
    await main.captura('P3.7-seleccion-teclado.png');
    await vaciarTicket();
});
await prueba('P3.8', 'Lector simulado: 3 códigos seguidos sin lista abierta', async (fallos) => {
    await main.eval(`document.getElementById('buscarProducto').focus()`);
    for (const codigo of ['775000000001', '775000000003', '775000000016']) {
        await main.escribir(codigo);
        await main.tecla('Enter', 13, '\r');
    }
    await sleep(2000);
    const cart = await main.eval(`[...document.querySelectorAll('.cart-table .prod__nombre')].map((e)=>e.innerText)`);
    const esperados = ['Arroz 1 kg', 'Gaseosa 2 L', 'Fideo 500 g'];
    if (cart.length !== 3 || !esperados.every((e) => cart.includes(e))) fallos.push(`ticket=${JSON.stringify(cart)}`);
    if (await listBox()) fallos.push('La lista quedó abierta');
    await main.captura('P3.8-lector-3-codigos.png');
});

// P4 venta efectivo
S.stockAntesP4 = {
    arroz: Number(await stock('775000000001')),
    gaseosa: Number(await stock('775000000003')),
    fideo: Number(await stock('775000000016')),
};
await prueba('P4.1', 'F12 abre Cobrar con total 22,50', async (fallos) => {
    await main.tecla('F12', 123);
    if (!(await main.wait(`!!document.querySelector('.ui-modal')`))) {
        fallos.push('F12 no abrió el modal');
        await clickBotonContiene('Cobrar');
        await main.wait(`!!document.querySelector('.ui-modal')`);
    }
    const modal = await main.eval(`document.querySelector('.ui-modal')?.innerText ?? ''`);
    if (!modal.includes('22,50')) fallos.push(`total no visible: ${modal.slice(0, 300)}`);
    await main.captura('P4.1-cobrar.png');
});
await prueba('P4.2', 'Efectivo 100 muestra cambio 77,50', async (fallos) => {
    const sel = await campo('Monto recibido (Bs)');
    await main.eval(`(()=>{ const el=document.querySelector(${JSON.stringify(sel)}); const s=Object.getOwnPropertyDescriptor(window.HTMLInputElement.prototype,'value').set; s.call(el,'100'); el.dispatchEvent(new InputEvent('input',{bubbles:true,data:'100'})); return true; })()`);
    await sleep(300);
    const modal = await main.eval(`document.querySelector('.ui-modal')?.innerText ?? ''`);
    if (!modal.includes('77,50')) fallos.push(`cambio no visible: ${modal.slice(0, 500)}`);
    await main.captura('P4.2-cambio.png');
});
await prueba('P4.3', 'Confirmar cobro registra venta y descuenta stock', async (fallos) => {
    await clickBoton('Confirmar cobro', '.ui-modal');
    await main.wait(`!document.querySelector('.ui-modal')`, 20000);
    await sleep(800);
    S.ventaEfectivoId = dbOne(`SELECT id FROM ventas ORDER BY id DESC LIMIT 1`);
    const v = dbOne(`SELECT CONCAT(total,'|',pago_recibido,'|',cambio,'|',estado,'|',caja_turno_id) FROM ventas WHERE id=${S.ventaEfectivoId}`);
    if (!v.startsWith('22.50|100.00|77.50|completada|')) fallos.push(`venta=${v}`);
    const items = db(`SELECT producto_id,cantidad,precio_unitario,importe FROM venta_items WHERE venta_id=${S.ventaEfectivoId} ORDER BY producto_id`);
    if (items.split('\n').length !== 3) fallos.push(`items=${items}`);
    for (const [codigo, antes] of [
        ['775000000001', S.stockAntesP4.arroz],
        ['775000000003', S.stockAntesP4.gaseosa],
        ['775000000016', S.stockAntesP4.fideo],
    ]) {
        const s = await stock(codigo);
        if (Number(s) !== Number(antes) - 1) fallos.push(`stock ${codigo}=${s} (antes ${antes})`);
    }
    await main.captura('P4.3-venta-efectivo.png');
});

console.log('\n--- RESULTADOS PARCIALES P1-P4 ---');
console.log(JSON.stringify({ resultados, datos: S }, null, 2));

writeFileSync('C:\\laragon\\www\\minimarket\\laravel-app\\docs\\pruebas\\e2e\\regresion-p1-p4.json', JSON.stringify({ resultados, datos: S, consola: main.consola, red: main.red }, null, 2));
main.ws.close();
edge.kill();
