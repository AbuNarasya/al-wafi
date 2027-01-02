import { useCallback, useEffect, useState } from 'react';
import { api, mmss, waktuLabel } from '../api.js';

export default function Perangkat({ notify }) {
    const [rows, setRows] = useState([]);
    const [memuat, setMemuat] = useState(true);
    const [nama, setNama] = useState('');
    const [kode, setKode] = useState(null);
    const [sibuk, setSibuk] = useState(false);
    const [galat, setGalat] = useState('');
    const [detik, setDetik] = useState(0);

    const muat = useCallback(async () => {
        try {
            const d = await api('/kiosk');
            setRows(d.perangkat);
            setGalat('');
        } catch (e) {
            setGalat(e.message);
        } finally {
            setMemuat(false);
        }
    }, []);

    useEffect(() => { muat(); }, [muat]);

    useEffect(() => {
        if (!kode) return undefined;
        const batas = new Date(kode.kedaluwarsa).getTime();
        const hitung = () => setDetik(Math.max(0, Math.round((batas - Date.now()) / 1000)));
        hitung();
        const t = setInterval(hitung, 1000);
        return () => clearInterval(t);
    }, [kode]);

    async function buatKode(e) {
        e.preventDefault();
        setSibuk(true);
        setGalat('');
        try {
            const d = await api('/kiosk/kode', { method: 'POST', body: { nama: nama.trim() || undefined } });
            setKode(d);
            setNama('');
            await muat();
        } catch (err) {
            setGalat(err.message);
        } finally {
            setSibuk(false);
        }
    }

    async function cabut(p) {
        if (!window.confirm(`Cabut perangkat "${p.nama}"?\nLayar kiosk di perangkat itu harus dipasangkan ulang dengan kode baru.`)) return;
        try {
            await api(`/kiosk/${p.id}`, { method: 'DELETE' });
            notify(`Perangkat ${p.nama} dicabut.`);
            await muat();
        } catch (e) {
            notify(e.message, 'bad');
        }
    }

    return (
        <>
            {galat && <div className="alert alert-error" role="alert">{galat}</div>}

            <div className="grid-2">
                <div className="card">
                    <h2>Pasang layar kiosk</h2>
                    <p className="sub">
                        Buat kode pasang, lalu di tablet kiosk buka <b>FE Relax</b> di alamat <code>#/kiosk</code> dan masukkan kodenya.
                        Kode berlaku 15 menit dan hanya bisa dipakai sekali.
                    </p>

                    <form className="stack" onSubmit={buatKode}>
                        <div className="field">
                            <label htmlFor="rl-nama-perangkat">Nama perangkat</label>
                            <input id="rl-nama-perangkat" className="input" value={nama} onChange={(e) => setNama(e.target.value)}
                                placeholder="mis. Tablet Kiosk 1" maxLength={100} />
                        </div>
                        <button className="btn btn-primary" type="submit" disabled={sibuk}>
                            {sibuk ? <><span className="spinner" /> Membuat kode…</> : 'Buat kode pasang'}
                        </button>
                    </form>

                    {kode && (
                        <div className="stack" style={{ marginTop: 16 }}>
                            <div className="kode-big">{kode.kode}</div>
                            <div className="row between small muted">
                                <span>Untuk {kode.perangkat.nama}</span>
                                <span className="mono">{detik > 0 ? `Berlaku ${mmss(detik)}` : 'Kode kedaluwarsa — buat baru'}</span>
                            </div>
                            <a className="btn btn-sm" href="#/kiosk" target="_blank" rel="noreferrer">Buka layar kiosk di perangkat ini ↗</a>
                        </div>
                    )}
                </div>

                <div className="card">
                    <h2>Perangkat terdaftar</h2>
                    <p className="sub">Kiosk hanya bisa cek kartu &amp; memulai sesi — tidak bisa menarik saldo.</p>
                    {memuat ? (
                        <div className="empty"><span className="spinner dark" /> Memuat…</div>
                    ) : rows.length === 0 ? (
                        <div className="empty">Belum ada perangkat kiosk.</div>
                    ) : (
                        <div>
                            {rows.map((p) => (
                                <div className="list-item" key={p.id}>
                                    <div className="row between">
                                        <b>{p.nama}</b>
                                        <span className={`pill ${p.terpasang ? 'pill-ok' : 'pill-muted'}`}>{p.terpasang ? 'Terpasang' : 'Belum terpasang'}</span>
                                    </div>
                                    <div className="small muted">
                                        Terakhir dipakai: {p.terakhir_dipakai ? waktuLabel(p.terakhir_dipakai) : '—'}
                                    </div>
                                    {p.terpasang && (
                                        <div>
                                            <button className="btn btn-sm btn-danger" type="button" onClick={() => cabut(p)}>Cabut perangkat</button>
                                        </div>
                                    )}
                                </div>
                            ))}
                        </div>
                    )}
                </div>
            </div>
        </>
    );
}
