import { spawn, execFileSync } from 'node:child_process';
import { writeFileSync } from 'node:fs';
import { setTimeout as sleep } from 'node:timers/promises';

const EDGE = 'C:\\Program Files (x86)\\Microsoft\\Edge\\Application\\msedge.exe';
const PORT = 9365;
const BASE = 'http://127.0.0.1:8001';
const OUT = 'C:/laragon/www/minimarket/laravel-app/docs/pruebas/capturas';
const db = (q) => execFileSync('mysql', ['-u', 'root', '-D', 'minimarket_laravel', '-N', '-B', '-e', q], { encoding: 'utf8' }).trim();
const resultados = [];
const edge = spawn(EDGE, ['--headless=new', '--no-sandbox', '--disable-gpu', `--remote-debugging-port=${PORT}`, '--user-data-dir=C:/laragon/www/minimarket/laravel-app/docs/pruebas/perfil-retest912', '--window-size=1366,900', 'about:blank'], { stdio: 'ignore' });
const json = async (url, method = 'GET') => (await fetch(url, { method })).json();
let ready = false;
for (let i = 0; i < 50; i++) { try { await json(`http://127.0.0.1:${PORT}/json/version`); ready = true; break; } catch { await sleep(200); } }
const target = await json(`http://127.0.0.1:${PORT}/json/new?about:blank`, 'PUT');
const ws = new WebSocket(target.webSocketDebuggerUrl);
await new Promise((r) => { ws.onopen = r; });
let seq = 0; const pend = new Map(); const consola = []; const red = [];
ws.onmessage = (e) => { const m = JSON.parse(e.data); if (m.id && pend.has(m.id)) { pend.get(m.id)(m); pend.delete(m.id); return; } if (m.method === 'Runtime.exceptionThrown') consola.push('exception'); if (m.method === 'Runtime.consoleAPICalled' && m.params?.type === 'error') consola.push('console.error'); if (m.method === 'Network.responseReceived' && m.params?.response?.status >= 400) red.push(`${m.params.response.status} ${m.params.response.url}`); };
const send = (method, params = {}) => new Promise((res, rej) => { const id = ++seq; pend.set(id, (m) => (m.error ? rej(new Error(JSON.stringify(m.error))) : res(m.result))); ws.send(JSON.stringify({ id, method, params })); });
const ev = async (x) => { const r = await send('Runtime.evaluate', { expression: x, returnByValue: true, awaitPromise: true }); if (r.exceptionDetails) throw new Error(JSON.stringify(r.exceptionDetails).slice(0, 300)); return r.result?.value; };
const wait = async (x, t = 15000) => { const fin = Date.now() + t; while (Date.now() < fin) { if (await ev(x)) return true; await sleep(120); } return false; };
const nav = async (p) => { await send('Page.navigate', { url: BASE + p }); await wait(`!!document.querySelector('h1')`); await sleep(400); };
const captura = async (n) => { const r = await send('Page.captureScreenshot', { format: 'png', captureBeyondViewport: false }); writeFileSync(`${OUT}/${n}.png`, Buffer.from(r.data, 'base64')); };
const listBox = () => ev(`!!document.querySelector('[role="listbox"]')`);
async function prueba(id, desc, fn) { const f = []; try { await fn(f); } catch (e) { f.push(e.message); } const ok = !f.length; resultados.push({ id, desc, ok, fallos: f }); if (!ok) await captura('FALLA-' + id.replaceAll('.', '-')); console.log((ok ? 'OK ' : 'FALLA ') + id + (ok ? '' : ' :: ' + f.join(' | '))); }

await send('Page.enable'); await send('Runtime.enable'); await send('Network.enable');
await send('Emulation.setFocusEmulationEnabled', { enabled: true });
await send('Emulation.setDeviceMetricsOverride', { width: 1366, height: 900, deviceScaleFactor: 1, mobile: false });
await nav('/login');
await ev(`(()=>{ const set=(e,v)=>{ const s=Object.getOwnPropertyDescriptor(window.HTMLInputElement.prototype,'value').set; s.call(e,v); e.dispatchEvent(new InputEvent('input',{bubbles:true,data:v})); }; set(document.getElementById('usuario'),'demo'); set(document.getElementById('contrasena'),'demo'); document.querySelector('form').requestSubmit(); return true; })()`);
await wait(`location.pathname === '/dashboard'`, 20000);
await sleep(500);

await prueba('P9.1-retest', 'POS cliente cierra clic afuera con body', async (f) => {
    await nav('/pos');
    const ph = 'Buscar cliente…';
    const set = (v) => ev(`(()=>{ const el=[...document.querySelectorAll('input')].find((i)=>i.placeholder===${JSON.stringify(ph)} && i.getClientRects().length); const s=Object.getOwnPropertyDescriptor(window.HTMLInputElement.prototype,'value').set; s.call(el,${JSON.stringify(v)}); el.dispatchEvent(new InputEvent('input',{bubbles:true,data:${JSON.stringify(v)}})); return true; })()`);
    await set('Maria');
    await wait(`document.querySelectorAll('[role="option"]').length > 0`);
    await ev(`document.body.dispatchEvent(new PointerEvent('pointerdown',{bubbles:true}))`);
    await sleep(250);
    if (await listBox()) f.push('clic afuera no cerró con body');
    await set('Maria');
    await wait(`document.querySelectorAll('[role="option"]').length > 0`);
    await ev(`document.querySelector('[role="option"]').dispatchEvent(new MouseEvent('mousedown',{bubbles:true}))`);
    await sleep(400);
    const cliente = await ev(`document.querySelector('.pos-cliente-actual__nombre')?.innerText ?? ''`);
    if (!cliente.includes('Maria Lopez')) f.push(`cliente=${cliente}`);
    await captura('P9.1-pos-cliente-retest.png');
});

await prueba('P12.1-retest', 'Pantalla cliente: URL del botón y pantalla renderizada', async (f) => {
    await nav('/pos');
    // Registrar la llamada real del botón sin abrir ventana (headless la bloquea).
    await ev(`(()=>{ window.__opened = null; window.open = (url, name) => { window.__opened = { url, name }; return null; }; return true; })()`);
    await ev(`(()=>{ const b=[...document.querySelectorAll('button')].find((x)=>x.innerText.trim()==='Pantalla cliente' && x.getClientRects().length); b?.click(); return true; })()`);
    await sleep(500);
    const opened = await ev(`window.__opened`);
    if (!opened?.url?.includes('/pantalla-cliente/')) f.push(`window.open=${JSON.stringify(opened)}`);

    // Abrir la misma URL en una pestaña nueva del navegador automatizado.
    const url = BASE + (opened?.url ?? '/pantalla-cliente/sess_cajero_2');
    const nt = await json(`http://127.0.0.1:${PORT}/json/new?${encodeURIComponent(url)}`, 'PUT');
    await sleep(800);
    const sws = new WebSocket(nt.webSocketDebuggerUrl);
    await new Promise((r) => { sws.onopen = r; });
    let sseq = 0; const sp = new Map();
    sws.onmessage = (e) => { const m = JSON.parse(e.data); if (m.id && sp.has(m.id)) { sp.get(m.id)(m); sp.delete(m.id); } };
    const ssend = (method, params = {}) => new Promise((res, rej) => { const id = ++sseq; sp.set(id, (m) => (m.error ? rej(new Error(JSON.stringify(m.error))) : res(m.result))); sws.send(JSON.stringify({ id, method, params })); });
    const sev = async (x) => (await ssend('Runtime.evaluate', { expression: x, returnByValue: true, awaitPromise: true })).result?.value;
    await ssend('Page.enable'); await ssend('Runtime.enable');
    await ssend('Emulation.setDeviceMetricsOverride', { width: 1366, height: 768, deviceScaleFactor: 1, mobile: false });
    await ssend('Page.reload');
    await sleep(1200);

    // agregar producto en POS principal
    await ev(`(()=>{ const el=[...document.querySelectorAll('input')].find((i)=>i.placeholder?.includes('Buscar producto por nombre o código')); const s=Object.getOwnPropertyDescriptor(window.HTMLInputElement.prototype,'value').set; s.call(el,'Arroz'); el.dispatchEvent(new InputEvent('input',{bubbles:true,data:'Arroz'})); return true; })()`);
    await wait(`[...document.querySelectorAll('.prod-card')].some((b)=>b.innerText.includes('Arroz'))`);
    await ev(`(()=>{ const b=[...document.querySelectorAll('.prod-card')].find((x)=>x.innerText.includes('Arroz')); b?.click(); return true; })()`);
    await sleep(2500);
    const info = await sev(`(()=>({ text: document.body.innerText, controles: document.querySelectorAll('button,a,input,select,textarea').length, totalSize: parseFloat(getComputedStyle(document.querySelector('.total__amount')).fontSize), bg: getComputedStyle(document.body).backgroundColor }))()`);
    if (!info.text.includes('Detalle de su compra')) f.push('sin pantalla');
    if (!info.text.includes('Arroz 1 kg')) f.push('sin producto');
    if (info.controles !== 0) f.push(`controles=${info.controles}`);
    if (info.totalSize < 64) f.push(`totalSize=${info.totalSize}`);
    const shot = await ssend('Page.captureScreenshot', { format: 'png', captureBeyondViewport: false });
    writeFileSync(`${OUT}/P12.1-pantalla-cliente.png`, Buffer.from(shot.data, 'base64'));
    sws.close();
    await fetch(`http://127.0.0.1:${PORT}/json/close/${nt.id}`);
});

writeFileSync('C:/laragon/www/minimarket/laravel-app/docs/pruebas/e2e/ultima-ejecucion-p9p12.json', JSON.stringify({ resultados, consola, red }, null, 2));
console.log(JSON.stringify({ resultados, consola, red }, null, 2));
ws.close(); edge.kill();
