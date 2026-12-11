import { spawn } from 'node:child_process';
import { setTimeout as sleep } from 'node:timers/promises';

const EDGE = 'C:\\Program Files (x86)\\Microsoft\\Edge\\Application\\msedge.exe';
const PORT = 9362;
const BASE = 'http://127.0.0.1:8001';
const edge = spawn(EDGE, ['--headless=new', '--no-sandbox', '--disable-gpu', `--remote-debugging-port=${PORT}`, '--user-data-dir=C:/laragon/www/minimarket/laravel-app/docs/pruebas/perfil-diag', '--window-size=1366,900', 'about:blank'], { stdio: 'ignore' });
const json = async (url, method = 'GET') => (await fetch(url, { method })).json();
let ok = false;
for (let i = 0; i < 50; i++) { try { await json(`http://127.0.0.1:${PORT}/json/version`); ok = true; break; } catch { await sleep(200); } }
const t = await json(`http://127.0.0.1:${PORT}/json/new?about:blank`, 'PUT');
const ws = new WebSocket(t.webSocketDebuggerUrl);
await new Promise((r) => { ws.onopen = r; });
let seq = 0; const pend = new Map();
ws.onmessage = (e) => { const m = JSON.parse(e.data); if (m.id && pend.has(m.id)) { pend.get(m.id)(m); pend.delete(m.id); } };
const send = (method, params = {}) => new Promise((res, rej) => { const id = ++seq; pend.set(id, (m) => (m.error ? rej(m.error) : res(m.result))); ws.send(JSON.stringify({ id, method, params })); });
const ev = async (expression) => (await send('Runtime.evaluate', { expression, returnByValue: true, awaitPromise: true })).result?.value;
const wait = async (expr, timeout = 15000) => { const fin = Date.now() + timeout; while (Date.now() < fin) { if (await ev(expr)) return true; await sleep(120); } return false; };
const nav = async (path) => { await send('Page.navigate', { url: BASE + path }); await wait(`!!document.querySelector('h1')`); await sleep(350); };
const tecla = async (key, vk, text) => { await send('Input.dispatchKeyEvent', { type: 'keyDown', key, code: key, windowsVirtualKeyCode: vk, nativeVirtualKeyCode: vk, ...(text ? { text } : {}) }); await send('Input.dispatchKeyEvent', { type: 'keyUp', key, code: key, windowsVirtualKeyCode: vk, nativeVirtualKeyCode: vk }); await sleep(80); };
const limpiar = async () => ev(`(()=>{ const el=document.getElementById('buscarProducto'); el.focus(); const s=Object.getOwnPropertyDescriptor(window.HTMLInputElement.prototype,'value').set; s.call(el,''); el.dispatchEvent(new InputEvent('input',{bubbles:true,data:''})); return true; })()`);
const estado = async () => ev(`(()=>({ input: document.getElementById('buscarProducto').value, foco: document.activeElement?.id, lista: !!document.querySelector('[role="listbox"]'), cart: [...document.querySelectorAll('.cart-table tbody tr')].map((r)=>r.innerText.replace(/\\s+/g,' ').trim()) }))()`);
async function secuencia(codigos, pausa) {
    const traza = [];
    await limpiar();
    await ev(`document.getElementById('buscarProducto').focus()`);
    for (const c of codigos) {
        await send('Input.insertText', { text: c });
        await sleep(pausa);
        await tecla('Enter', 13, '\r');
        traza.push({ codigo: c, ...(await estado()) });
        await sleep(pausa);
    }
    await sleep(1200);
    traza.push({ final: true, ...(await estado()) });
    return traza;
}

await send('Page.enable'); await send('Runtime.enable');
await send('Emulation.setDeviceMetricsOverride', { width: 1366, height: 900, deviceScaleFactor: 1, mobile: false });
await nav('/login');
await ev(`(()=>{ const set=(e,v)=>{ const s=Object.getOwnPropertyDescriptor(window.HTMLInputElement.prototype,'value').set; s.call(e,v); e.dispatchEvent(new InputEvent('input',{bubbles:true,data:v})); }; set(document.getElementById('usuario'),'demo'); set(document.getElementById('contrasena'),'demo'); document.querySelector('form').requestSubmit(); return true; })()`);
await wait(`location.pathname === '/dashboard'`, 20000);
await sleep(500);
await nav('/ventas');
await sleep(500);

const salida = {};
salida.rapido = await secuencia(['775000000001', '775000000003', '775000000016'], 0);
// vaciar
await ev(`(()=>{ const b=[...document.querySelectorAll('button')].find((x)=>x.innerText.trim()==='Eliminar todo'); b?.click(); return true; })()`);
await wait(`!!document.querySelector('.ui-modal')`);
await ev(`(()=>{ const b=[...document.querySelectorAll('.ui-modal button')].find((x)=>x.innerText.trim()==='Sí, vaciar'); b?.click(); return true; })()`);
await wait(`!document.querySelector('.ui-modal')`);
salida.lento = await secuencia(['775000000001', '775000000003', '775000000016'], 500);
console.log(JSON.stringify(salida, null, 2));
ws.close(); edge.kill();
