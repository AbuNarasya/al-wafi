import { useCallback, useEffect, useState } from 'react';
import { api, getToken, setToken } from './api.js';
import Login from './pages/Login.jsx';
import Kasir from './pages/Kasir.jsx';
import Layanan from './pages/Layanan.jsx';
import Perangkat from './pages/Perangkat.jsx';
import Riwayat from './pages/Riwayat.jsx';
import Laporan from './pages/Laporan.jsx';
import Saldo from './pages/Saldo.jsx';
import Kiosk from './pages/Kiosk.jsx';

const TABS = [
    ['kasir', 'Kasir', Kasir],
    ['layanan', 'Layanan', Layanan],
    ['perangkat', 'Kiosk', Perangkat],
    ['riwayat', 'Riwayat', Riwayat],
    ['laporan', 'Laporan', Laporan],
    ['saldo', 'Saldo', Saldo],
];

function useHash() {
    const [hash, setHash] = useState(window.location.hash || '#/kasir');
    useEffect(() => {
        const ubah = () => setHash(window.location.hash || '#/kasir');
        window.addEventListener('hashchange', ubah);
        return () => window.removeEventListener('hashchange', ubah);
    }, []);
    return hash;
}

export default function App() {
    const hash = useHash();
    // Mode kiosk berdiri sendiri: layar paired tanpa login mitra.
    if (hash.startsWith('#/kiosk')) return <Kiosk />;
    return <MitraApp hash={hash} />;
}

function MitraApp({ hash }) {
    const [saya, setSaya] = useState(null);
    const [memuat, setMemuat] = useState(Boolean(getToken()));
    const [toast, setToast] = useState(null);

    const notify = useCallback((pesan, jenis = 'ok') => {
        setToast({ pesan, jenis });
        window.clearTimeout(window.__relaxToast);
        window.__relaxToast = window.setTimeout(() => setToast(null), 4500);
    }, []);

    const muatSaya = useCallback(async () => {
        if (!getToken()) {
            setSaya(null);
            setMemuat(false);
            return;
        }
        try {
            setSaya(await api('/saya'));
        } catch (e) {
            if (e.status === 401 || e.status === 403) {
                setToken('');
                setSaya(null);
            } else {
                notify(e.message, 'bad');
            }
        } finally {
            setMemuat(false);
        }
    }, [notify]);

    useEffect(() => {
        muatSaya();
    }, [muatSaya]);

    useEffect(() => {
        const keluarPaksa = () => {
            setToken('');
            setSaya(null);
        };
        window.addEventListener('relax:unauthorized', keluarPaksa);
        return () => window.removeEventListener('relax:unauthorized', keluarPaksa);
    }, []);

    const onMasuk = (d) => {
        setToken(d.token);
        setMemuat(true);
        muatSaya();
        if (!window.location.hash) window.location.hash = '#/kasir';
    };

    const keluar = async () => {
        try {
            await api('/keluar', { method: 'POST' });
        } catch {
            /* token mungkin sudah kedaluwarsa — tetap keluar */
        }
        setToken('');
        setSaya(null);
        window.location.hash = '#/kasir';
    };

    if (memuat) {
        return (
            <div className="center-load">
                <span className="spinner dark" />
                Memuat Relax…
            </div>
        );
    }

    if (!saya) {
        return (
            <>
                <Login onMasuk={onMasuk} />
                {toast && <div className={`toast ${toast.jenis === 'bad' ? 'bad' : ''}`}>{toast.pesan}</div>}
            </>
        );
    }

    const namaTab = hash.replace('#/', '') || 'kasir';
    const aktif = TABS.find(([id]) => id === namaTab) || TABS[0];
    const Halaman = aktif[2];

    return (
        <div className="shell">
            <header className="topbar">
                <div className="brand">
                    <div className="brand-mark" aria-hidden="true">✦</div>
                    <div>
                        <div className="brand-name wordmark">Relax</div>
                        <div className="brand-sub">{saya.mitra.nama} · {saya.pengguna.username}</div>
                    </div>
                </div>
                <div className="row">
                    <a className="btn btn-sm" href="#/kiosk">Layar kiosk ↗</a>
                    <button className="btn btn-sm btn-ghost" type="button" onClick={keluar}>Keluar</button>
                </div>
            </header>

            <nav className="nav-tabs" aria-label="Menu Relax">
                {TABS.map(([id, label]) => (
                    <button
                        key={id}
                        type="button"
                        className={`tab-btn ${aktif[0] === id ? 'active' : ''}`}
                        onClick={() => { window.location.hash = `#/${id}`; }}
                    >
                        {label}
                    </button>
                ))}
            </nav>

            <main className="main">
                <Halaman notify={notify} />
            </main>

            {toast && <div className={`toast ${toast.jenis === 'bad' ? 'bad' : ''}`}>{toast.pesan}</div>}
        </div>
    );
}
