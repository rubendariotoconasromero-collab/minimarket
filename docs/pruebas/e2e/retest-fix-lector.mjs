import { spawn, execFileSync } from 'node:child_process';
import { writeFileSync } from 'node:fs';
import { setTimeout as sleep } from 'node:timers/promises';

const EDGE = 'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe';
const PORT = 9370;
const BASE = 'http://127.0.0.1:8001';
const OUT = 'C:/laragon/www/minimarket/laravel-app/docs/pruebas/capturas';
const db = (q) => execFileSync('mysql', ['-u', 'root', '-D', 'minimarket_laravel', '-N', '-B', '-e', q], { encoding: 'utf8' }).trim();
const dbOne = (q) => (db(q).split('\n')[0] ?? '').trim();
const S = {};
const resultados = [];
const consola = [];
const red = [];

const edge = spawn(EDGE, ['--headless=new', '--no-sandbox', '--disable-gpu', '--no-first-run', `--remote-debugging-port=${PORT}`, '--user-data-dir=C:/laragon/www/minimarket/laravel-app/docs/pruebas/perfil-fix-lector-chrome', '--window-size=1366,900', 'about:blank'], { stdio: 'ignore' });
const json = async (url, method = 'GET') => (await fetch(url, { method })).json();
let ready = false;
for (let i = 0; i < 50; i++) { try { await json(`http://127.0.0.1:${PORT}/json/version`); ready = true; break; } catch { await sleep(200); } }
if (!ready) throw new Error('CDP no disponible');
const target = await json(`http://127.0.0.1:${PORT}/json/new?about:blank`, 'PUT');
const ws = new WebSocket(target.webSocketDebuggerUrl);
await new Promise((r) => { ws.onopen = r; });
let seq = 0; const pend = new Map();
ws.onmessage = (e) => {
    const m = JSON.parse(e.data);
    if (m.id && pend.has(m.id)) { pend.get(m.id)(m); pend.delete(m.id); return; }
    if (m.method === 'Page.javascriptDialogOpening') {
        progreso('dialogo JS: ' + m.params?.message);
        send('Page.handleJavaScriptDialog', { accept: true }).catch(() => {});
        return;
    }
    if (m.method === 'Runtime.exceptionThrown') consola.push('exception: ' + (m.params?.exceptionDetails?.text ?? ''));
    if (m.method === 'Runtime.consoleAPICalled' && m.params?.type === 'error') consola.push('console.error: ' + (m.params.args?.map((a) => a.value ?? a.description).join(' ') ?? ''));
    if (m.method === 'Network.responseReceived' && m.params?.response?.status >= 400) red.push(`${m.params.response.status} ${m.params.response.url}`);
};
const send = (method, params = {}) => new Promise((res, rej) => { const id = ++seq; pend.set(id, (m) => (m.error ? rej(new Error(JSON.stringify(m.error))) : res(m.result))); ws.send(JSON.stringify({ id, method, params })); });
const ev = async (x) => { const r = await send('Runtime.evaluate', { expression: x, returnByValue: true, awaitPromise: true }); if (r.exceptionDetails) throw new Error(JSON.stringify(r.exceptionDetails).slice(0, 400)); return r.result?.value; };
const wait = async (x, t = 15000) => { const fin = Date.now() + t; while (Date.now() < fin) { if (await ev(x)) return true; await sleep(120); } return false; };
const nav = async (p) => { await send('Page.navigate', { url: BASE + p }); await wait(`!!document.querySelector('h1')`); await sleep(400); };
const captura = async (n) => { const r = await send('Page.captureScreenshot', { format: 'png', captureBeyondViewport: false }); writeFileSync(`${OUT}/${n}.png`, Buffer.from(r.data, 'base64')); };
const tecla = async (key) => {
    await ev(`(()=>{
        const el = document.activeElement ?? document.body;
        const evento = new KeyboardEvent('keydown', { key: ${JSON.stringify(key)}, bubbles: true, cancelable: true });
        (el === document.body ? document : el).dispatchEvent(evento);
        return true;
    })()`);
    await sleep(100);
};
const listBox = () => ev(`!!document.querySelector('[role="listbox"]')`);
const valorBuscar = () => ev(`document.getElementById('buscarProducto')?.value ?? null`);
async function limpiarBuscar() { await ev(`(()=>{ const el=document.getElementById('buscarProducto'); el.focus(); const s=Object.getOwnPropertyDescriptor(window.HTMLInputElement.prototype,'value').set; s.call(el,''); el.dispatchEvent(new InputEvent('input',{bubbles:true,data:''})); return true; })()`); await sleep(150); }
async function escribirBuscar(c) { await ev(`(()=>{ const el=document.getElementById('buscarProducto'); el.focus(); const s=Object.getOwnPropertyDescriptor(window.HTMLInputElement.prototype,'value').set; s.call(el,${JSON.stringify(c)}); el.dispatchEvent(new InputEvent('input',{bubbles:true,data:${JSON.stringify(c)}})); return true; })()`); await sleep(60); }
async function scan(codigos) { for (const c of codigos) { await escribirBuscar(c); await tecla('Enter', 13, '\r'); } await sleep(2500); }
async function clickBoton(texto, scope = 'body') { const ok = await ev(`(()=>{ const c=document.querySelector(${JSON.stringify(scope)}) ?? document; const b=[...c.querySelectorAll('button')].find((x)=>x.innerText.trim()===${JSON.stringify(texto)} && x.getClientRects().length); if(!b) return false; b.click(); return true; })()`); if (!ok) throw new Error('boton ' + texto); await sleep(300); }
async function vaciar() { await clickBoton('Eliminar todo'); await wait(`!!document.querySelector('.ui-modal')`); await clickBoton('Sí, vaciar', '.ui-modal'); await wait(`!document.querySelector('.ui-modal')`); }
const cart = () => ev(`[...document.querySelectorAll('.cart-table tbody tr')].map((r)=>({ texto:r.innerText.replace(/\\s+/g,' ').trim(), qty:r.querySelector('.qtybox__input')?.value ?? null }))`);
const PROGRESO = 'C:/laragon/www/minimarket/laravel-app/docs/pruebas/e2e/retest-fix-lector-progress.log';
writeFileSync(PROGRESO, '');
function progreso(linea) { writeFileSync(PROGRESO, new Date().toISOString() + ' ' + linea + '\n', { flag: 'a' }); }
async function cerrarDialogosEdge() {
    for (const t of await json(`http://127.0.0.1:${PORT}/json/list`)) {
        if (t.url.startsWith('edge://')) await fetch(`http://127.0.0.1:${PORT}/json/close/${t.id}`).catch(() => {});
    }
}

async function prueba(id, desc, fn) {
    progreso('INICIO ' + id);
    await cerrarDialogosEdge();
    const f = []; try { await fn(f); } catch (e) { f.push(e.message); }
    const ok = !f.length;
    resultados.push({ id, desc, ok, fallos: f });
    if (!ok) await captura('RETEST-FALLA-' + id.replaceAll('.', '-'));
    progreso('FIN ' + id + ' ' + (ok ? 'OK' : 'FALLA ' + f.join(' | ')));
    console.log((ok ? 'OK ' : 'FALLA ') + id + (ok ? '' : ' :: ' + f.join(' | ')));
}

await send('Page.enable'); await send('Runtime.enable'); await send('Network.enable');
await send('Storage.clearDataForOrigin', { origin: 'http://127.0.0.1:8001', storageTypes: 'all' }).catch(() => {});
await send('Network.clearBrowserCookies').catch(() => {});
await send('Emulation.setFocusEmulationEnabled', { enabled: true });
await send('Emulation.setDeviceMetricsOverride', { width: 1366, height: 900, deviceScaleFactor: 1, mobile: false });
await nav('/login');
progreso('login url=' + await ev('location.href'));
if (!(await wait(`!!document.getElementById('usuario')`, 8000))) {
    progreso('login sin #usuario: ' + (await ev('document.body.innerText.slice(0,300)')));
    throw new Error('Login no cargó el formulario');
}
for (const t of await json(`http://127.0.0.1:${PORT}/json/list`)) {
    if (t.url.startsWith('edge://')) await fetch(`http://127.0.0.1:${PORT}/json/close/${t.id}`).catch(() => {});
}
await ev(`(()=>{ const set=(e,v)=>{ const s=Object.getOwnPropertyDescriptor(window.HTMLInputElement.prototype,'value').set; s.call(e,v); e.dispatchEvent(new InputEvent('input',{bubbles:true,data:v})); }; set(document.getElementById('usuario'),'demo'); set(document.getElementById('contrasena'),'demo'); document.querySelector('form').requestSubmit(); return true; })()`);
await wait(`location.pathname === '/dashboard'`, 20000);
await sleep(600);
await cerrarDialogosEdge();
S.turno = dbOne(`SELECT ct.id FROM caja_turnos ct JOIN usuarios u ON u.id=ct.usuario_id WHERE u.usuario='demo' AND ct.estado='abierta' ORDER BY ct.id DESC LIMIT 1`);
if (!S.turno) throw new Error('No hay turno abierto demo');

await prueba('Retest-P3.7', '↓↓ Enter elige el segundo resultado', async (f) => {
    progreso('P3.7 nav');
    await nav('/ventas');
    progreso('P3.7 limpia');
    await limpiarBuscar();
    progreso('P3.7 escribe');
    await escribirBuscar('ar');
    progreso('P3.7 espera opciones');
    await wait(`document.querySelectorAll('[role="option"]').length > 0`);
    progreso('P3.7 opciones');
    const opts = await ev(`[...document.querySelectorAll('[role="option"]')].map((o)=>o.innerText)`);
    progreso('P3.7 opts=' + JSON.stringify(opts));
    await tecla('ArrowDown', 40);
    progreso('P3.7 down1');
    await tecla('ArrowDown', 40);
    progreso('P3.7 down2');
    await tecla('Enter', 13, '\r');
    progreso('P3.7 enter');
    await sleep(600);
    if (await ev(`!!document.querySelector('.ui-modal')`)) {
        await tecla('Escape');
        await sleep(200);
        if (await ev(`!!document.querySelector('.ui-modal')`)) await tecla('Escape');
    }
    const filas = await cart();
    progreso('P3.7 cart');
    const esperado = opts[1]?.split('\n')[0];
    if (!filas.some((x) => esperado && x.texto.includes(esperado))) f.push(`esperado=${esperado}; ticket=${JSON.stringify(filas)}`);
    await captura('Retest-P3.7-segundo.png');
    await vaciar();
});

await prueba('Retest-P3.8', 'Lector rápido: 3 códigos seguidos', async (f) => {
    await nav('/ventas');
    await limpiarBuscar();
    await scan(['775000000001', '775000000003', '775000000016']);
    const filas = await cart();
    const nombres = filas.map((x) => x.texto);
    for (const n of ['Arroz 1 kg', 'Gaseosa 2 L', 'Fideo 500 g']) if (!nombres.some((x) => x.includes(n))) f.push(`falta ${n}`);
    if (filas.length !== 3) f.push(`filas=${filas.length}`);
    if (await valorBuscar() !== '') f.push(`input=${await valorBuscar()}`);
    if (await listBox()) f.push('lista abierta');
    await captura('Retest-P3.8-lector.png');
});

await prueba('Retest-P4', 'Cobro efectivo del ticket de P3.8', async (f) => {
    await tecla('F12', 123);
    await wait(`!!document.querySelector('.ui-modal')`);
    const txt = await ev(`document.querySelector('.ui-modal')?.innerText ?? ''`);
    if (!txt.includes('22,50')) f.push('total no 22,50');
    const sel = await ev(`(()=>{ const l=[...document.querySelectorAll('.ui-modal label')].find((x)=>x.textContent.trim().startsWith('Monto recibido')); return l?.getAttribute('for') ?? null; })()`);
    if (!sel) throw new Error('sin monto recibido');
    await ev(`(()=>{ const el=document.getElementById(${JSON.stringify(sel)}); const s=Object.getOwnPropertyDescriptor(window.HTMLInputElement.prototype,'value').set; s.call(el,'100'); el.dispatchEvent(new InputEvent('input',{bubbles:true,data:'100'})); return true; })()`);
    await sleep(250);
    if (!(await ev(`document.querySelector('.ui-modal')?.innerText.includes('77,50')`))) f.push('cambio no 77,50');
    await captura('Retest-P4-cambio.png');
    await clickBoton('Confirmar cobro', '.ui-modal');
    await wait(`!document.querySelector('.ui-modal')`, 20000);
    await sleep(800);
    S.venta = dbOne(`SELECT id FROM ventas ORDER BY id DESC LIMIT 1`);
    const v = dbOne(`SELECT CONCAT(total,'|',pago_recibido,'|',cambio,'|',estado) FROM ventas WHERE id=${S.venta}`);
    if (!v.startsWith('22.50|100.00|77.50|completada')) f.push(`venta=${v}`);
    const items = dbOne(`SELECT COUNT(*) FROM venta_items WHERE venta_id=${S.venta}`);
    if (Number(items) !== 3) f.push(`items=${items}`);
    await captura('Retest-P4-venta.png');
});

await prueba('Retest-P6.2', 'Balanza rápida: 3 etiquetas', async (f) => {
    await nav('/ventas');
    await limpiarBuscar();
    await scan(['2000099010000', '2000099020000', '2000099005000']);
    const filas = await cart();
    const total = await ev(`document.querySelector('.cart-table')?.innerText ?? ''`);
    const queso = filas.filter((x) => x.texto.includes('Queso'));
    if (!total.includes('35,00')) f.push(`total no 35: ${JSON.stringify(total.slice(0, 400))}`);
    if (!queso.length) f.push('sin queso');
    await captura('Retest-P6.2-balanza.png');
    await vaciar();
});

await prueba('Retest-Compras', 'Compras: dos códigos seguidos', async (f) => {
    await nav('/compras?tab=ordenes');
    await clickBoton('Nueva orden de compra');
    await wait(`!!document.querySelector('.ui-modal')`);
    const input = `.ui-modal input[placeholder="Buscar / escanear…"]`;
    await ev(`document.querySelector('.ui-modal input[placeholder="Buscar / escanear…"]').focus()`);
    const escribir = (c) => ev(`(()=>{ const el=document.querySelector(${JSON.stringify(input)}); const s=Object.getOwnPropertyDescriptor(window.HTMLInputElement.prototype,'value').set; s.call(el,${JSON.stringify(c)}); el.dispatchEvent(new InputEvent('input',{bubbles:true,data:${JSON.stringify(c)}})); return true; })()`);
    await escribir('775000000001'); await tecla('Enter', 13, '\r');
    await escribir('775000000003'); await tecla('Enter', 13, '\r');
    await sleep(2500);
    const text = await ev(`document.querySelector('.ui-modal')?.innerText ?? ''`);
    if (!text.includes('Arroz 1 kg') || !text.includes('Gaseosa 2 L')) f.push('faltan productos');
    const val = await ev(`document.querySelector(${JSON.stringify(input)})?.value ?? null`);
    if (val !== '') f.push(`input=${val}`);
    await captura('Retest-Compras-2-codigos.png');
    await tecla('Escape', 27); await sleep(250);
    if (await ev(`!!document.querySelector('.ui-modal')`)) { await tecla('Escape', 27); await sleep(250); }
});

await prueba('Retest-Ajustes', 'Ajustes: dos códigos seguidos', async (f) => {
    await nav('/ajustes-inventario');
    const input = 'input[placeholder="Buscar producto o escanear código…"]';
    await ev(`document.querySelector(${JSON.stringify(input)}).focus()`);
    const escribir = (c) => ev(`(()=>{ const el=document.querySelector(${JSON.stringify(input)}); const s=Object.getOwnPropertyDescriptor(window.HTMLInputElement.prototype,'value').set; s.call(el,${JSON.stringify(c)}); el.dispatchEvent(new InputEvent('input',{bubbles:true,data:${JSON.stringify(c)}})); return true; })()`);
    await escribir('775000000001'); await tecla('Enter', 13, '\r');
    await escribir('775000000003'); await tecla('Enter', 13, '\r');
    await sleep(2500);
    const text = await ev(`document.body.innerText`);
    if (!text.includes('Arroz 1 kg') || !text.includes('Gaseosa 2 L')) f.push('faltan productos');
    const val = await ev(`document.querySelector(${JSON.stringify(input)})?.value ?? null`);
    if (val !== '') f.push(`input=${val}`);
    await captura('Retest-Ajustes-2-codigos.png');
});

writeFileSync('C:/laragon/www/minimarket/laravel-app/docs/pruebas/e2e/retest-fix-lector.json', JSON.stringify({ resultados, datos: S, consola, red }, null, 2));
console.log(JSON.stringify({ resultados, datos: S, consola, red }, null, 2));
ws.close(); edge.kill();
