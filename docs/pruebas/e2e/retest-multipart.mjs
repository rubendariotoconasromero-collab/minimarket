import { spawn, execFileSync } from 'node:child_process';
import { mkdirSync, renameSync, writeFileSync } from 'node:fs';
import { setTimeout as sleep } from 'node:timers/promises';

const EDGE = 'C:\\Program Files (x86)\\Microsoft\\Edge\\Application\\msedge.exe';
const PORT = 9368;
const BASE = 'http://127.0.0.1:8001';
const OUT = 'C:/laragon/www/minimarket/laravel-app/docs/pruebas/capturas/regresion';
const LOGO = 'C:/laragon/www/minimarket/laravel-app/docs/pruebas/e2e/logo-regresion.png';
const S = {};
const resultados = [];
const consola = [];
const red = [];

mkdirSync(OUT, { recursive: true });
const db = (q) => execFileSync('mysql', ['-u', 'root', '-D', 'minimarket_laravel', '-N', '-B', '-e', q], { encoding: 'utf8' }).trim();
const dbOne = (q) => (db(q).split('\n')[0] ?? '').trim();

const edge = spawn(EDGE, [
    '--headless=new', '--no-sandbox', '--disable-gpu', '--disable-popup-blocking',
    `--remote-debugging-port=${PORT}`, `--user-data-dir=${OUT}/../../perfil-retest-multipart-${Date.now()}`,
    '--window-size=1366,900', 'about:blank',
], { stdio: 'ignore' });

const jsonHttp = async (url, method = 'GET') => (await fetch(url, { method })).json();
let ready = false;
for (let i = 0; i < 50; i++) {
    try { await jsonHttp(`http://127.0.0.1:${PORT}/json/version`); ready = true; break; } catch { await sleep(200); }
}
if (!ready) throw new Error('CDP no disponible');
const target = await jsonHttp(`http://127.0.0.1:${PORT}/json/new?about:blank`, 'PUT');
const ws = new WebSocket(target.webSocketDebuggerUrl);
await new Promise((res, rej) => { ws.onopen = res; ws.onerror = rej; });

let seq = 0;
const pend = new Map();
const send = (method, params = {}) => new Promise((resolve, reject) => {
    const id = ++seq;
    pend.set(id, (m) => (m.error ? reject(new Error(JSON.stringify(m.error))) : resolve(m.result)));
    ws.send(JSON.stringify({ id, method, params }));
});
ws.onmessage = (e) => {
    const m = JSON.parse(e.data);
    if (m.id && pend.has(m.id)) { pend.get(m.id)(m); pend.delete(m.id); return; }
    if (m.method === 'Runtime.exceptionThrown') consola.push('exception: ' + (m.params?.exceptionDetails?.text ?? ''));
    if (m.method === 'Runtime.consoleAPICalled' && m.params?.type === 'error') {
        consola.push('console.error: ' + (m.params.args?.map((a) => a.value ?? a.description).join(' ') ?? ''));
    }
    if (m.method === 'Network.responseReceived' && m.params?.response?.status >= 400) {
        red.push(`${m.params.response.status} ${m.params.response.url}`);
    }
    if (m.method === 'Network.loadingFailed') red.push(`FAILED ${m.params.errorText}`);
};

const ev = async (script) => {
    const r = await send('Runtime.evaluate', { expression: script, returnByValue: true, awaitPromise: true });
    if (r.exceptionDetails) throw new Error(JSON.stringify(r.exceptionDetails).slice(0, 400));
    return r.result?.value;
};
const wait = async (expr, timeout = 15000) => {
    const end = Date.now() + timeout;
    while (Date.now() < end) {
        if (await ev(expr)) return true;
        await sleep(120);
    }
    return false;
};
const nav = async (path) => {
    await send('Page.navigate', { url: BASE + path });
    await wait(`!!document.querySelector('h1')`);
    await sleep(400);
};
const captura = async (name) => {
    const r = await send('Page.captureScreenshot', { format: 'png', captureBeyondViewport: false });
    writeFileSync(`${OUT}/${name}.png`, Buffer.from(r.data, 'base64'));
};
const clickBoton = async (texto, scope = 'body') => {
    const ok = await ev(`(()=>{ const c=document.querySelector(${JSON.stringify(scope)}) ?? document; const b=[...c.querySelectorAll('button')].find((x)=>x.innerText.trim()===${JSON.stringify(texto)} && x.getClientRects().length); if(!b) return false; b.click(); return true; })()`);
    if (!ok) throw new Error(`No se encontró botón: ${texto}`);
    await sleep(300);
};
const setValue = async (selector, valor) => {
    const ok = await ev(`(()=>{ const el=document.querySelector(${JSON.stringify(selector)}); if(!el) return false; el.focus(); const proto=el.tagName==='SELECT'?window.HTMLSelectElement.prototype:window.HTMLInputElement.prototype; const s=Object.getOwnPropertyDescriptor(proto,'value').set; s.call(el,${JSON.stringify(String(valor))}); el.dispatchEvent(new Event(el.tagName==='SELECT'?'change':'input',{bubbles:true})); return true; })()`);
    if (!ok) throw new Error(`No existe ${selector}`);
    await sleep(120);
};
const campo = async (label) => {
    const id = await ev(`(()=>{ const l=[...document.querySelectorAll('label')].find((x)=>x.textContent.trim().toLowerCase().startsWith(${JSON.stringify(label.toLowerCase())})); return l?.getAttribute('for') ?? null; })()`);
    if (!id) throw new Error(`No se encontró campo: ${label}`);
    return `#${id}`;
};
const setField = async (label, valor) => setValue(await campo(label), valor);
const logout = async () => {
    await ev(`(()=>{ const t=document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]*)/)?.[1] ?? ''; return fetch('/logout',{method:'POST',headers:{'X-XSRF-TOKEN':decodeURIComponent(t),'X-Requested-With':'XMLHttpRequest','Accept':'application/json'}}).then((r)=>r.status); })()`);
    await sleep(500);
};
const login = async () => {
    await nav('/login');
    await ev(`(()=>{ const set=(e,v)=>{ const s=Object.getOwnPropertyDescriptor(window.HTMLInputElement.prototype,'value').set; s.call(e,v); e.dispatchEvent(new InputEvent('input',{bubbles:true,data:v})); }; set(document.getElementById('usuario'),'demo'); set(document.getElementById('contrasena'),'demo'); document.querySelector('form').requestSubmit(); return true; })()`);
    if (!(await wait(`location.pathname === '/dashboard'`, 20000))) throw new Error('Login falló');
    await sleep(600);
};
const subirArchivo = async (selector, ruta) => {
    const doc = await send('DOM.getDocument', { depth: -1 });
    const q = await send('DOM.querySelector', { nodeId: doc.root.nodeId, selector });
    if (!q.nodeId) throw new Error(`Sin input de archivo: ${selector}`);
    await send('DOM.setFileInputFiles', { files: [ruta.replaceAll('/', '\\')], nodeId: q.nodeId });
    await ev(`document.querySelector(${JSON.stringify(selector)}).dispatchEvent(new Event('change',{bubbles:true}))`);
    await sleep(400);
};
async function probar(id, descripcion, fn) {
    const c0 = consola.length;
    const r0 = red.length;
    const fallos = [];
    try { await fn(fallos); } catch (e) { fallos.push(e.message); }
    resultados.push({ id, descripcion, ok: !fallos.length, fallos, consola: consola.slice(c0), red: red.slice(r0) });
    if (fallos.length) { try { await captura(`FALLA-${id}`); } catch {} }
    console.log(`${fallos.length ? 'FALLA' : 'OK '} ${id}${fallos.length ? ' :: ' + fallos.join(' | ') : ''}`);
}

await send('Page.enable');
await send('Runtime.enable');
await send('Network.enable');
await send('DOM.enable');
await send('Network.setCacheDisabled', { cacheDisabled: true });
await send('Emulation.setFocusEmulationEnabled', { enabled: true });
await send('Emulation.setDeviceMetricsOverride', { width: 1366, height: 900, deviceScaleFactor: 1, mobile: false });
await login();

const nombreOriginal = dbOne(`SELECT valor FROM configuraciones WHERE sucursal_id=1 AND clave='nombre_negocio'`);
S.nombreOriginal = nombreOriginal;

await probar('R5', 'Configuración general: error visible y nombre persiste', async (fallos) => {
    await nav('/configuracion?tab=general');
    await setField('Símbolo', '');
    await clickBoton('Guardar configuración');
    await wait(`document.querySelectorAll('.ui-field__error').length > 0`, 8000);
    const erroresInline = await ev(`[...document.querySelectorAll('.ui-field__error')].map((x)=>x.innerText)`);
    const aviso = await ev(`[...document.querySelectorAll('.toast--error .toast__msg')].map((x)=>x.innerText).join(' | ')`);
    if (!erroresInline.length) fallos.push('sin error inline para Símbolo');
    if (!aviso) fallos.push('sin aviso general de error');
    await captura('Retest-R5-error-visible.png');

    await setField('Símbolo', 'Bs');
    await setField('Nombre del negocio', 'Minimarket Regresión');
    await clickBoton('Guardar configuración');
    await sleep(1200);
    const guardado = dbOne(`SELECT COUNT(*) FROM configuraciones WHERE sucursal_id=1 AND clave='nombre_negocio' AND valor LIKE 'Minimarket Regresi%'`);
    if (guardado !== '1') fallos.push(`BD no guardó el nombre`);
    await nav('/dashboard');
    const brand = await ev(`document.querySelector('.brand-name')?.innerText ?? ''`);
    if (brand !== 'Minimarket Regresión') fallos.push(`menú=${brand}`);
    if (!(await ev(`document.title.includes('Minimarket Regresión')`))) fallos.push(`title=${await ev('document.title')}`);
    await captura('Retest-R5-menu.png');

    await logout();
    await nav('/login');
    const loginName = await ev(`document.querySelector('.login-brand__title')?.innerText ?? ''`);
    if (loginName !== 'Minimarket Regresión') fallos.push(`login=${loginName}`);
    await captura('Retest-R5-login.png');
    await login();

    await nav('/configuracion?tab=general');
    await setField('Nombre del negocio', nombreOriginal);
    await clickBoton('Guardar configuración');
    await sleep(1000);
    if (dbOne(`SELECT valor FROM configuraciones WHERE sucursal_id=1 AND clave='nombre_negocio'`) !== nombreOriginal) {
        fallos.push('no se pudo restaurar el nombre');
    }
});

await probar('R7', 'Logo desde Configuración, menú/login y respaldo con archivo roto', async (fallos) => {
    await nav('/configuracion?tab=impresora');
    await subirArchivo('input[type=file]', LOGO);
    await clickBoton('Guardar');
    await sleep(1400);
    const logo = dbOne(`SELECT valor FROM configuraciones WHERE sucursal_id=1 AND clave='ticket_logo'`);
    S.logo = logo;
    if (!logo) fallos.push('logo no persistió');
    await nav('/dashboard');
    const menuLogo = await ev(`(()=>{ const i=document.querySelector('.brand-logo'); return i ? { src:i.getAttribute('src'), ok:i.naturalWidth>0 } : null; })()`);
    if (!menuLogo?.ok) fallos.push(`menú=${JSON.stringify(menuLogo)}`);
    await captura('Retest-R7-menu-logo.png');

    await logout();
    await nav('/login');
    const loginLogo = await ev(`(()=>{ const i=document.querySelector('.login-brand__logo'); return i ? { src:i.getAttribute('src'), ok:i.naturalWidth>0 } : null; })()`);
    if (!loginLogo?.ok) fallos.push(`login=${JSON.stringify(loginLogo)}`);
    await captura('Retest-R7-login-logo.png');
    await login();

    if (logo.startsWith('/storage/')) {
        const archivo = 'C:/laragon/www/minimarket/laravel-app/storage/app/public/' + logo.slice('/storage/'.length);
        renameSync(archivo, archivo + '.roto');
        await nav('/dashboard');
        const menuRoto = await ev(`({ logo: !!document.querySelector('.brand-logo'), icono: !!document.querySelector('.brand-icon svg') })`);
        if (menuRoto.logo || !menuRoto.icono) fallos.push(`respaldo menú=${JSON.stringify(menuRoto)}`);
        await captura('Retest-R7-menu-roto.png');

        await logout();
        await nav('/login');
        const loginRoto = await ev(`({ logo: !!document.querySelector('.login-brand__logo'), icono: !!document.querySelector('.login-brand__icon svg') })`);
        if (loginRoto.logo || !loginRoto.icono) fallos.push(`respaldo login=${JSON.stringify(loginRoto)}`);
        await captura('Retest-R7-login-roto.png');
        await login();
        renameSync(archivo + '.roto', archivo);
    }
});

await probar('R9', 'Editar Arroz: precio 7,80 persiste y luego vuelve a 7,50', async (fallos) => {
    await nav('/productos');
    const ok = await ev(`(()=>{ const b=[...document.querySelectorAll('button[aria-label]')].find((x)=>x.getAttribute('aria-label').startsWith('Editar Arroz')); if(!b) return false; b.click(); return true; })()`);
    if (!ok) throw new Error('No se encontró editar Arroz');
    await wait(`!!document.querySelector('.ui-modal')`);
    await setField('Precio venta (Bs)', '7.8');
    await clickBoton('Guardar producto', '.ui-modal');
    await wait(`!document.querySelector('.ui-modal')`, 15000);
    await sleep(700);
    const precio = dbOne(`SELECT precio_venta FROM productos WHERE codigo_barras='775000000001'`);
    if (Number(precio) !== 7.8) fallos.push(`BD precio=${precio}`);
    if (!(await ev(`document.body.innerText.includes('7,80')`))) fallos.push('lista no muestra 7,80');
    await captura('Retest-R9-precio-780.png');

    const ok2 = await ev(`(()=>{ const b=[...document.querySelectorAll('button[aria-label]')].find((x)=>x.getAttribute('aria-label').startsWith('Editar Arroz')); if(!b) return false; b.click(); return true; })()`);
    if (!ok2) throw new Error('No se pudo reabrir Arroz');
    await wait(`!!document.querySelector('.ui-modal')`);
    await setField('Precio venta (Bs)', '7.5');
    await clickBoton('Guardar producto', '.ui-modal');
    await wait(`!document.querySelector('.ui-modal')`, 15000);
    await sleep(700);
    const precioFinal = dbOne(`SELECT precio_venta FROM productos WHERE codigo_barras='775000000001'`);
    if (Number(precioFinal) !== 7.5) fallos.push(`BD precio final=${precioFinal}`);
});

await probar('R10', 'Editar producto con imagen: se guarda y se ve', async (fallos) => {
    await nav('/productos');
    const ok = await ev(`(()=>{ const b=[...document.querySelectorAll('button[aria-label]')].find((x)=>x.getAttribute('aria-label').startsWith('Editar Arroz')); if(!b) return false; b.click(); return true; })()`);
    if (!ok) throw new Error('No se encontró editar Arroz');
    await wait(`!!document.querySelector('.ui-modal')`);
    await subirArchivo('.ui-modal input[type=file]', LOGO);
    await clickBoton('Guardar producto', '.ui-modal');
    await wait(`!document.querySelector('.ui-modal')`, 15000);
    await sleep(700);
    const imagen = dbOne(`SELECT imagen FROM productos WHERE codigo_barras='775000000001'`);
    S.imagenArroz = imagen;
    if (!imagen) fallos.push('imagen no guardada en BD');
    await nav('/productos');
    const visible = await ev(`(()=>{ const tr=[...document.querySelectorAll('tbody tr')].find((r)=>r.innerText.includes('Arroz 1 kg')); const img=tr?.querySelector('img'); return img ? { src:img.getAttribute('src'), ok:img.naturalWidth>0 } : null; })()`);
    if (!visible?.ok) fallos.push(`imagen en lista=${JSON.stringify(visible)}`);
    await captura('Retest-R10-imagen.png');
});

console.log('\n--- RESULTADOS RETEST MULTIPART ---');
console.log(JSON.stringify({ resultados, datos: S }, null, 2));
writeFileSync('C:/laragon/www/minimarket/laravel-app/docs/pruebas/e2e/retest-multipart.json', JSON.stringify({ resultados, datos: S, consola, red }, null, 2));
ws.close();
edge.kill();
