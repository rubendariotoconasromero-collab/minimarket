import { spawn, execFileSync } from 'node:child_process';
import { writeFileSync } from 'node:fs';
import { setTimeout as sleep } from 'node:timers/promises';

const EDGE = 'C:\\Program Files (x86)\\Microsoft\\Edge\\Application\\msedge.exe';
const PORT = 9363;
const BASE = 'http://127.0.0.1:8001';
const OUT = 'C:/laragon/www/minimarket/laravel-app/docs/pruebas/capturas';
const db = (q) => execFileSync('mysql', ['-u', 'root', '-D', 'minimarket_laravel', '-N', '-B', '-e', q], { encoding: 'utf8' }).trim();
const dbOne = (q) => (db(q).split('\n')[0] ?? '').trim();
const parseMoney = (t) => Number(String(t ?? '').replace(/[^\d,-]/g, '').replace(/\./g, '').replace(',', '.'));
const S = {};
const resultados = [];
const edge = spawn(EDGE, ['--headless=new', '--no-sandbox', '--disable-gpu', `--remote-debugging-port=${PORT}`, '--user-data-dir=C:/laragon/www/minimarket/laravel-app/docs/pruebas/perfil-p8', '--window-size=1366,900', 'about:blank'], { stdio: 'ignore' });
const json = async (url, method = 'GET') => (await fetch(url, { method })).json();
let ready = false;
for (let i = 0; i < 50; i++) { try { await json(`http://127.0.0.1:${PORT}/json/version`); ready = true; break; } catch { await sleep(200); } }
const target = await json(`http://127.0.0.1:${PORT}/json/new?about:blank`, 'PUT');
const ws = new WebSocket(target.webSocketDebuggerUrl);
await new Promise((r) => { ws.onopen = r; });
let seq = 0; const pend = new Map();
ws.onmessage = (e) => { const m = JSON.parse(e.data); if (m.id && pend.has(m.id)) { pend.get(m.id)(m); pend.delete(m.id); } };
const send = (method, params = {}) => new Promise((res, rej) => { const id = ++seq; pend.set(id, (m) => (m.error ? rej(m.error) : res(m.result))); ws.send(JSON.stringify({ id, method, params })); });
const ev = async (x) => (await send('Runtime.evaluate', { expression: x, returnByValue: true, awaitPromise: true })).result?.value;
const wait = async (x, t = 15000) => { const fin = Date.now() + t; while (Date.now() < fin) { if (await ev(x)) return true; await sleep(120); } return false; };
const nav = async (p) => { await send('Page.navigate', { url: BASE + p }); await wait(`!!document.querySelector('h1')`); await sleep(400); };
const captura = async (n) => { const r = await send('Page.captureScreenshot', { format: 'png', captureBeyondViewport: false }); writeFileSync(`${OUT}/${n}.png`, Buffer.from(r.data, 'base64')); };
const clickBoton = async (t, scope = 'document') => { const ok = await ev(`(()=>{ const c=${scope === 'document' ? 'document' : `document.querySelector(${JSON.stringify(scope)})`}; const b=[...c.querySelectorAll('button')].find((x)=>x.innerText.trim()===${JSON.stringify(t)} && x.getClientRects().length); if(!b) return false; b.click(); return true; })()`); if (!ok) throw new Error('boton ' + t); await sleep(300); };
const prueba = async (id, desc, fn) => { const f = []; try { await fn(f); } catch (e) { f.push(e.message); } const ok = !f.length; resultados.push({ id, desc, ok, fallos: f }); if (!ok) await captura('FALLA-' + id.replaceAll('.', '-')); console.log((ok ? 'OK ' : 'FALLA ') + id + (ok ? '' : ' :: ' + f.join(' | '))); };

await send('Page.enable'); await send('Runtime.enable');
await send('Emulation.setDeviceMetricsOverride', { width: 1366, height: 900, deviceScaleFactor: 1, mobile: false });
await send('Emulation.setFocusEmulationEnabled', { enabled: true });
await nav('/login');
await ev(`(()=>{ const set=(e,v)=>{ const s=Object.getOwnPropertyDescriptor(window.HTMLInputElement.prototype,'value').set; s.call(e,v); e.dispatchEvent(new InputEvent('input',{bubbles:true,data:v})); }; set(document.getElementById('usuario'),'demo'); set(document.getElementById('contrasena'),'demo'); document.querySelector('form').requestSubmit(); return true; })()`);
await wait(`location.pathname === '/dashboard'`, 20000);
await sleep(500);

await prueba('P8.1', 'Cierre muestra tarjetas de resumen', async (f) => {
    await nav('/cierre-caja');
    const etiquetas = await ev(`[...document.querySelectorAll('.stat-card__label')].map((e)=>e.textContent.trim())`);
    if (!etiquetas.includes('Efectivo esperado') || !etiquetas.includes('Contado') || !etiquetas.includes('Diferencia')) f.push(`etiquetas=${JSON.stringify(etiquetas)}`);
    await captura('P8.1-cierre-resumen.png');
});
await prueba('P8.2', 'Arqueo esperado-5 y diferencia -5', async (f) => {
    const esperadoTxt = await ev(`(()=>{ const c=[...document.querySelectorAll('.stat-card')].find((x)=>x.querySelector('.stat-card__label')?.textContent.trim()==='Efectivo esperado'); return c?.querySelector('.stat-card__value')?.textContent.trim() ?? null; })()`);
    S.esperado = parseMoney(esperadoTxt);
    if (S.esperado <= 0) throw new Error('esperado=' + esperadoTxt);
    let falta = Math.round((S.esperado - 5) * 100) / 100;
    const bill = [200, 100, 50, 20, 10, 5, 2, 1].find((d) => d <= falta) ?? 1;
    await ev(`(()=>{ const el=document.getElementById('den-${bill}'); const s=Object.getOwnPropertyDescriptor(window.HTMLInputElement.prototype,'value').set; s.call(el,'1'); el.dispatchEvent(new InputEvent('input',{bubbles:true,data:'1'})); return true; })()`);
    falta = Math.round((falta - bill) * 100) / 100;
    if (falta > 0) await ev(`(()=>{ const el=document.getElementById('den-monedas'); const s=Object.getOwnPropertyDescriptor(window.HTMLInputElement.prototype,'value').set; s.call(el,${JSON.stringify(falta.toFixed(2))}); el.dispatchEvent(new InputEvent('input',{bubbles:true,data:${JSON.stringify(falta.toFixed(2))}})); return true; })()`);
    await sleep(400);
    const valores = await ev(`(()=>{ const o={}; for (const x of document.querySelectorAll('.stat-card')) { o[x.querySelector('.stat-card__label')?.textContent.trim()] = { value: x.querySelector('.stat-card__value')?.textContent.trim(), clase: x.className }; } return o; })()`);
    S.contadoTxt = valores['Contado']?.value;
    S.diff = valores['Diferencia'];
    if (parseMoney(S.contadoTxt) !== Math.round((S.esperado - 5) * 100) / 100) f.push(`contado=${S.contadoTxt}`);
    if (parseMoney(S.diff?.value) !== -5) f.push(`diferencia=${S.diff?.value}`);
    if (!S.diff?.clase.includes('danger')) f.push(`clase=${S.diff?.clase}`);
    await captura('P8.2-arqueo.png');
});
await prueba('P8.3', 'Cerrar caja y verificar BD', async (f) => {
    const ok = await ev(`(()=>{ const bs=[...document.querySelectorAll('button')].filter((b)=>b.innerText.trim()==='Cerrar caja' && b.getClientRects().length); const b=bs[bs.length-1]; if(!b) return false; b.click(); return true; })()`);
    if (!ok) throw new Error('No se encontró el botón de cierre del formulario');
    await wait(`!!document.querySelector('.ui-modal')`);
    await sleep(300);
    await clickBoton('Sí, cerrar caja', '.ui-modal');
    await wait(`location.search.includes('cierre=')`, 20000);
    await sleep(600);
    S.turno = dbOne(`SELECT id FROM caja_turnos ORDER BY id DESC LIMIT 1`);
    const t = dbOne(`SELECT CONCAT(estado,'|',efectivo_esperado,'|',efectivo_real,'|',diferencia) FROM caja_turnos WHERE id=${S.turno}`);
    const [estado, esperado, real, dif] = t.split('|');
    if (estado !== 'cerrada') f.push(`turno=${t}`);
    if (Number(real) !== Math.round((S.esperado - 5) * 100) / 100) f.push(`real=${real}`);
    if (Number(dif) !== -5) f.push(`diferencia=${dif}`);
    await captura('P8.3-cierre.png');
});
await prueba('P8.4', 'Reabrir caja con fondo 250', async (f) => {
    await nav('/cierre-caja?tab=realizar');
    if (!(await ev(`document.body.innerText.includes('No hay caja abierta')`))) f.push('No se mostró el formulario de apertura');
    const ok = await ev(`(()=>{ const el=document.querySelector('input[aria-label="Fondo inicial"]'); const s=Object.getOwnPropertyDescriptor(window.HTMLInputElement.prototype,'value').set; s.call(el,'250'); el.dispatchEvent(new InputEvent('input',{bubbles:true,data:'250'})); return true; })()`);
    if (!ok) throw new Error('No se encontró fondo inicial');
    await clickBoton('Abrir caja');
    await wait(`!document.body.innerText.includes('No hay caja abierta')`);
    S.turnoNuevo = dbOne(`SELECT ct.id FROM caja_turnos ct JOIN usuarios u ON u.id=ct.usuario_id WHERE u.usuario='demo' AND ct.estado='abierta' ORDER BY ct.id DESC LIMIT 1`);
    if (!S.turnoNuevo || S.turnoNuevo === S.turno) f.push(`nuevo turno=${S.turnoNuevo}`);
    await captura('P8.4-caja-reabierta.png');
});

writeFileSync('C:/laragon/www/minimarket/laravel-app/docs/pruebas/e2e/ultima-ejecucion-p8.json', JSON.stringify({ resultados, datos: S }, null, 2));
console.log(JSON.stringify({ resultados, datos: S }, null, 2));
ws.close(); edge.kill();
