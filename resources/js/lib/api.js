import { LocalDB } from './db';

function xsrfToken() {
    const m = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]*)/);
    return m ? decodeURIComponent(m[1]) : '';
}

export async function apiGet(url, { signal } = {}) {
    const res = await fetch(url, { credentials: 'same-origin', signal, headers: { Accept: 'application/json' } });
    const data = await res.json().catch(() => ({}));
    if (!res.ok) {
        throw Object.assign(new Error(data.error || data.message || `Error HTTP ${res.status}`), { status: res.status, data });
    }
    return data;
}

export async function apiPost(url, body, { signal } = {}) {
    const res = await fetch(url, {
        signal,
        method: 'POST',
        credentials: 'same-origin',
        headers: {
            'Content-Type': 'application/json',
            Accept: 'application/json',
            'X-XSRF-TOKEN': xsrfToken(),
            'X-Requested-With': 'XMLHttpRequest',
        },
        body: JSON.stringify(body ?? {}),
    });
    const data = await res.json().catch(() => ({}));
    if (!res.ok) {
        throw Object.assign(new Error(data.error || data.message || `Error HTTP ${res.status}`), { status: res.status, data });
    }
    return data;
}

export async function buscarProductos(q, params = {}) {
    try {
        const qs = new URLSearchParams({ q: q || '', ...params });
        return await apiGet('/api/buscar-productos?' + qs.toString());
    } catch (e) {
        if (e instanceof TypeError) return LocalDB.buscarProductos(q);
        throw e;
    }
}

export async function buscarClientes(q, params = {}) {
    try {
        const qs = new URLSearchParams({ q: q || '', ...params });
        return await apiGet('/api/buscar-clientes?' + qs.toString());
    } catch (e) {
        if (e instanceof TypeError) return LocalDB.buscarClientes(q);
        throw e;
    }
}

export const money = (n) => 'Bs ' + Number(n || 0).toLocaleString('es-BO', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
