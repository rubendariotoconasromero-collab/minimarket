// Caché IndexedDB + cola de ventas offline (store del POS).
const DB_NAME = 'minimarket_pos_offline_db';
let dbPromise = null;

function openDb() {
    if (dbPromise) return dbPromise;
    dbPromise = new Promise((resolve, reject) => {
        const req = indexedDB.open(DB_NAME, 1);
        req.onupgradeneeded = () => {
            const db = req.result;
            if (!db.objectStoreNames.contains('productos')) {
                const s = db.createObjectStore('productos', { keyPath: 'id' });
                s.createIndex('codigo_barras', 'codigo_barras', { unique: false });
                s.createIndex('descripcion', 'descripcion', { unique: false });
            }
            if (!db.objectStoreNames.contains('clientes')) {
                const s = db.createObjectStore('clientes', { keyPath: 'id' });
                s.createIndex('nombre', 'nombre', { unique: false });
            }
            if (!db.objectStoreNames.contains('ventas_offline')) {
                db.createObjectStore('ventas_offline', { keyPath: 'id', autoIncrement: true });
            }
        };
        req.onsuccess = () => resolve(req.result);
        req.onerror = () => reject(req.error);
    });
    return dbPromise;
}

async function store(name, mode) {
    const db = await openDb();
    return db.transaction(name, mode).objectStore(name);
}

async function clearStore(name) {
    const s = await store(name, 'readwrite');
    return new Promise((res, rej) => { const r = s.clear(); r.onsuccess = () => res(); r.onerror = () => rej(r.error); });
}

async function putMany(name, rows) {
    const s = await store(name, 'readwrite');
    return new Promise((res, rej) => {
        const tx = s.transaction;
        rows.forEach((r) => s.put(r));
        tx.oncomplete = () => res(rows.length);
        tx.onerror = () => rej(tx.error);
    });
}

async function getAll(name) {
    const s = await store(name, 'readonly');
    return new Promise((res, rej) => { const r = s.getAll(); r.onsuccess = () => res(r.result || []); r.onerror = () => rej(r.error); });
}

async function addVentaOffline(payload) {
    const s = await store('ventas_offline', 'readwrite');
    return new Promise((res, rej) => { const r = s.add({ payload, creado: new Date().toISOString() }); r.onsuccess = () => res(r.result); r.onerror = () => rej(r.error); });
}

async function borrarPendiente(id) {
    const s = await store('ventas_offline', 'readwrite');
    return new Promise((res, rej) => { const r = s.delete(id); r.onsuccess = () => res(); r.onerror = () => rej(r.error); });
}

async function buscarLocal(storeName, q, campos) {
    const all = await getAll(storeName);
    const needle = String(q || '').toLowerCase();
    if (!needle) return all;
    return all.filter((row) => campos.some((c) => String(row[c] || '').toLowerCase().includes(needle)));
}

async function marcarError(id, mensaje) {
    const s = await store('ventas_offline', 'readwrite');
    return new Promise((res, rej) => {
        const get = s.get(id);
        get.onsuccess = () => {
            if (!get.result) return res();
            get.result.error = mensaje;
            const put = s.put(get.result);
            put.onsuccess = () => res();
            put.onerror = () => rej(put.error);
        };
        get.onerror = () => rej(get.error);
    });
}

export const LocalDB = {
    clearStore,
    putMany,
    getAll,
    addVentaOffline,
    pendientes: () => getAll('ventas_offline'),
    borrarPendiente,
    marcarError,
    buscarProductos: (q) => buscarLocal('productos', q, ['descripcion', 'codigo_barras']),
    buscarClientes: (q) => buscarLocal('clientes', q, ['nombre', 'telefono']),
};
