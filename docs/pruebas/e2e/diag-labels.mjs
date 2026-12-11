import { spawn } from 'node:child_process';
import { setTimeout as sleep } from 'node:timers/promises';

const EDGE = 'C:\\Program Files (x86)\\Microsoft\\Edge\\Application\\msedge.exe';
const PORT = 9367;
const BASE = 'http://127.0.0.1:8001';
const edge = spawn(EDGE, ['--headless=new', '--no-sandbox', '--disable-gpu', `--remote-debugging-port=${PORT}`, '--user-data-dir=C:/laragon/www/minimarket/laravel-app/docs/pruebas/perfil-labels', '--window-size=1366,900', 'about:blank'], { stdio: 'ignore' });
const json = async (url, method = 'GET') => (await fetch(url, { method })).json();
for (let i = 0; i < 50; i++) { try { await json(`http://127.0.0.1:${PORT}/json/version`); break; } catch { await sleep(200); } }
const target = await json(`http://127.0.0.1:${PORT}/json/new?about:blank`, 'PUT');
const ws = new WebSocket(target.webSocketDebuggerUrl);
await new Promise((r) => { ws.onopen = r; });
let seq = 0; const pend = new Map();
ws.onmessage = (e) => { const m = JSON.parse(e.data); if (m.id && pend.has(m.id)) { pend.get(m.id)(m); pend.delete(m.id); } };
const send = (method, params = {}) => new Promise((res, rej) => { const id = ++seq; pend.set(id, (m) => (m.error ? rej(m.error) : res(m.result))); ws.send(JSON.stringify({ id, method, params })); });
const ev = async (x) => (await send('Runtime.evaluate', { expression: x, returnByValue: true, awaitPromise: true })).result?.value;
const wait = async (x, t = 15000) => { const fin = Date.now() + t; while (Date.now() < fin) { if (await ev(x)) return true; await sleep(120); } return false; };
const nav = async (p) => { await send('Page.navigate', { url: BASE + p }); await wait(`!!document.querySelector('h1')`); await sleep(400); };

await send('Page.enable'); await send('Runtime.enable');
await send('Emulation.setDeviceMetricsOverride', { width: 1366, height: 900, deviceScaleFactor: 1, mobile: false });
await nav('/login');
await ev(`(()=>{ const set=(e,v)=>{ const s=Object.getOwnPropertyDescriptor(window.HTMLInputElement.prototype,'value').set; s.call(e,v); e.dispatchEvent(new InputEvent('input',{bubbles:true,data:v})); }; set(document.getElementById('usuario'),'demo'); set(document.getElementById('contrasena'),'demo'); document.querySelector('form').requestSubmit(); return true; })()`);
await wait(`location.pathname === '/dashboard'`, 20000);
await sleep(500);
await nav('/productos');
await ev(`(()=>{ const b=[...document.querySelectorAll('button')].find((x)=>x.getAttribute('aria-label')==='Editar Queso balanza PRUEBA'); b?.click(); return !!b; })()`);
await wait(`!!document.querySelector('.ui-modal')`);
await sleep(500);
const out = await ev(`(()=>{
    const modal=document.querySelector('.ui-modal');
    const labels=[...modal.querySelectorAll('label')];
    const resultados=[];
    for (const l of labels) {
        const texto=l.textContent.trim();
        const id=l.getAttribute('for');
        l.click();
        const activo=document.activeElement;
        const wrapped=l.querySelector('input,select,textarea');
        resultados.push({ texto, for: id, activo: activo?.id ?? null, tagActivo: activo?.tagName ?? null, okFor: id ? activo?.id === id : null, okWrapped: wrapped ? activo === wrapped : null });
    }
    return resultados;
})()`);
console.log(JSON.stringify(out, null, 2));
await ev(`(()=>{ const b=[...document.querySelectorAll('.ui-modal button')].find((x)=>x.innerText.trim()==='Cancelar'); b?.click(); return true; })()`);
ws.close(); edge.kill();
