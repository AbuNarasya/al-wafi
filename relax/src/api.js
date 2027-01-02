// Klien API Relax — semua permintaan ke backend Laravel di /api/relax/*.
const BASE = (import.meta.env.VITE_API_BASE || '').replace(/\/$/, '');
const TOKEN_KEY = 'relax_token';
const KIOSK_KEY = 'relax_kiosk_token';
const PERANGKAT_KEY = 'relax_perangkat';

export const getToken = () => localStorage.getItem(TOKEN_KEY) || '';
export const setToken = (t) => (t ? localStorage.setItem(TOKEN_KEY, t) : localStorage.removeItem(TOKEN_KEY));
export const getKioskToken = () => localStorage.getItem(KIOSK_KEY) || '';
export const setKioskToken = (t) => (t ? localStorage.setItem(KIOSK_KEY, t) : localStorage.removeItem(KIOSK_KEY));
export const getPerangkatName = () => localStorage.getItem(PERANGKAT_KEY) || '';
export const setPerangkatName = (n) => (n ? localStorage.setItem(PERANGKAT_KEY, n) : localStorage.removeItem(PERANGKAT_KEY));

export async function api(path, { method = 'GET', body, token, kiosk } = {}) {
    const headers = { Accept: 'application/json' };
    if (body !== undefined) headers['Content-Type'] = 'application/json';
    const t = token !== undefined ? token : getToken();
    if (t && !kiosk) headers.Authorization = `Bearer ${t}`;
    if (kiosk) headers['X-Kiosk-Token'] = kiosk;

    let res;
    try {
        res = await fetch(`${BASE}/api/relax${path}`, {
            method,
            headers,
            body: body !== undefined ? JSON.stringify(body) : undefined,
        });
    } catch {
        const e = new Error('Tidak bisa terhubung ke server. Periksa jaringan lalu coba lagi.');
        e.status = 0;
        throw e;
    }

    const ct = res.headers.get('content-type') || '';
    const data = ct.includes('json') ? await res.json().catch(() => null) : await res.text();

    if (!res.ok) {
        let pesan = data && typeof data === 'object' && data.message
            ? data.message
            : (typeof data === 'string' && data ? data : `Permintaan gagal (${res.status}).`);
        if (data && typeof data === 'object' && data.errors) {
            const pertama = Object.values(data.errors)[0];
            if (Array.isArray(pertama) && pertama[0]) pesan = pertama[0];
        }
        if (res.status === 401 && !kiosk && t) {
            window.dispatchEvent(new Event('relax:unauthorized'));
        }
        const e = new Error(pesan);
        e.status = res.status;
        e.data = data;
        throw e;
    }
    return data;
}

export async function apiBlob(path) {
    const res = await fetch(`${BASE}/api/relax${path}`, { headers: { Authorization: `Bearer ${getToken()}` } });
    if (!res.ok) throw new Error('Berkas tidak ditemukan.');
    return res.blob();
}

const numberFmt = new Intl.NumberFormat('id-ID');
export function rupiah(v) {
    const n = Number(v ?? 0);
    return 'Rp ' + numberFmt.format(Number.isFinite(n) ? Math.round(n) : 0);
}

export function waktuLabel(iso) {
    if (!iso) return '—';
    const d = new Date(iso);
    if (Number.isNaN(d.getTime())) return iso;
    return d.toLocaleString('id-ID', { day: '2-digit', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' });
}

export function tanggalInput(d = new Date()) {
    const y = d.getFullYear();
    const m = String(d.getMonth() + 1).padStart(2, '0');
    const day = String(d.getDate()).padStart(2, '0');
    return `${y}-${m}-${day}`;
}

export function tanggalLabel(iso) {
    if (!iso) return '—';
    const d = new Date(iso.length <= 10 ? `${iso}T00:00:00` : iso);
    if (Number.isNaN(d.getTime())) return iso;
    return d.toLocaleDateString('id-ID', { day: '2-digit', month: 'short', year: 'numeric' });
}

export function mmss(detik) {
    const s = Math.max(0, Math.floor(detik));
    const m = Math.floor(s / 60);
    const r = s % 60;
    return `${String(m).padStart(2, '0')}:${String(r).padStart(2, '0')}`;
}

export function kunciBaru() {
    const acak = typeof crypto !== 'undefined' && crypto.randomUUID
        ? crypto.randomUUID()
        : `${Date.now()}-${Math.random().toString(36).slice(2)}`;
    return (`rx-${acak}`).replace(/[^a-zA-Z0-9-]/g, '').slice(0, 64);
}

export const STATUS = {
    berhasil: { label: 'Berhasil', kelas: 'pill-ok' },
    batal: { label: 'Dibatalkan', kelas: 'pill-muted' },
    gagal: { label: 'Gagal', kelas: 'pill-bad' },
    belum_pasti: { label: 'Belum pasti', kelas: 'pill-warn' },
    menunggu: { label: 'Menunggu', kelas: 'pill-warn' },
};

export function statusInfo(status) {
    return STATUS[status] || { label: status || '—', kelas: 'pill-muted' };
}

export function hariIni(iso) {
    if (!iso) return false;
    const d = new Date(iso);
    const n = new Date();
    return d.toDateString() === n.toDateString();
}
