import { useCallback, useEffect, useState } from 'react';
import { api, rupiah } from '../api.js';

const KOSONG = { id: null, nama: '', durasi_menit: 30, harga: '', aktif: true };

export default function Layanan({ notify }) {
    const [rows, setRows] = useState([]);
    const [memuat, setMemuat] = useState(true);
    const [galat, setGalat] = useState('');
    const [form, setForm] = useState(KOSONG);
    const [sibuk, setSibuk] = useState(false);
    const [sibukId, setSibukId] = useState(null);

    const muat = useCallback(async () => {
        try {
            const d = await api('/kelola/layanan');
            setRows(d.layanan);
        } catch (e) {
            setGalat(e.message);
        } finally {
            setMemuat(false);
        }
    }, []);

    useEffect(() => { muat(); }, [muat]);

    function ubah(l) {
        setForm({ id: l.id, nama: l.nama, durasi_menit: l.durasi_menit, harga: String(Math.round(Number(l.harga))), aktif: l.aktif });
        setGalat('');
        window.scrollTo({ top: 0, behavior: 'smooth' });
    }

    function batal() {
        setForm(KOSONG);
        setGalat('');
    }

    async function simpan(e) {
        e.preventDefault();
        const harga = Number(form.harga);
        const durasi = Number(form.durasi_menit);
        if (!form.nama.trim()) return setGalat('Nama layanan wajib diisi.');
        if (!Number.isFinite(durasi) || durasi < 1 || durasi > 600) return setGalat('Durasi layanan 1–600 menit.');
        if (!Number.isFinite(harga) || harga <= 0) return setGalat('Harga layanan harus lebih dari nol.');
        setSibuk(true);
        setGalat('');
        try {
            const body = { nama: form.nama.trim(), durasi_menit: durasi, harga, aktif: form.aktif };
            if (form.id) {
                await api(`/kelola/layanan/${form.id}`, { method: 'PUT', body });
                notify(`Layanan ${form.nama.trim()} diperbarui.`);
            } else {
                await api('/kelola/layanan', { method: 'POST', body });
                notify(`Layanan ${form.nama.trim()} ditambahkan.`);
            }
            setForm(KOSONG);
            await muat();
        } catch (err) {
            setGalat(err.message);
        } finally {
            setSibuk(false);
        }
    }

    async function toggleAktif(l) {
        setSibukId(l.id);
        setGalat('');
        try {
            await api(`/kelola/layanan/${l.id}`, {
                method: 'PUT',
                body: { nama: l.nama, durasi_menit: l.durasi_menit, harga: Number(l.harga), aktif: !l.aktif },
            });
            notify(l.aktif ? `Layanan ${l.nama} dinonaktifkan.` : `Layanan ${l.nama} diaktifkan.`);
            await muat();
        } catch (err) {
            setGalat(err.message);
        } finally {
            setSibukId(null);
        }
    }

    return (
        <>
            {galat && <div className="alert alert-error" role="alert">{galat}</div>}

            <div className="grid-2">
                <form className="card stack" onSubmit={simpan}>
                    <div>
                        <h2>{form.id ? 'Ubah layanan' : 'Tambah layanan baru'}</h2>
                        <p className="sub" style={{ margin: 0 }}>
                            Atur nama paket, durasi, dan harga layanan Relax Anda. Perubahan harga berlaku untuk sesi berikutnya —
                            riwayat &amp; sesi lama tidak berubah.
                        </p>
                    </div>

                    <div className="field">
                        <label htmlFor="rl-nama-layanan">Nama layanan</label>
                        <input id="rl-nama-layanan" className="input" value={form.nama} maxLength={100} required
                            onChange={(e) => setForm({ ...form, nama: e.target.value })} placeholder="mis. Pijat 45 menit" />
                    </div>

                    <div className="row" style={{ alignItems: 'flex-start' }}>
                        <div className="field grow">
                            <label htmlFor="rl-durasi">Durasi (menit)</label>
                            <input id="rl-durasi" className="input mono" type="number" min="1" max="600" step="1" required
                                value={form.durasi_menit} onChange={(e) => setForm({ ...form, durasi_menit: e.target.value })} />
                        </div>
                        <div className="field grow">
                            <label htmlFor="rl-harga-layanan">Harga</label>
                            <div className="input-rupiah">
                                <span>Rp</span>
                                <input id="rl-harga-layanan" className="input mono" inputMode="numeric" required placeholder="0"
                                    value={form.harga} onChange={(e) => setForm({ ...form, harga: e.target.value.replace(/[^\d]/g, '') })} />
                            </div>
                        </div>
                    </div>

                    <label className="row" style={{ gap: 8, fontSize: 14 }}>
                        <input type="checkbox" checked={form.aktif} onChange={(e) => setForm({ ...form, aktif: e.target.checked })} />
                        Aktif — tampil di kasir &amp; kiosk
                    </label>

                    <div className="row">
                        {form.id && (
                            <button className="btn" type="button" onClick={batal} disabled={sibuk}>Batal</button>
                        )}
                        <button className="btn btn-primary grow" type="submit" disabled={sibuk}>
                            {sibuk ? <><span className="spinner" /> Menyimpan…</> : (form.id ? 'Simpan perubahan' : 'Tambah layanan')}
                        </button>
                    </div>
                </form>

                <div className="card">
                    <h2>Daftar layanan &amp; harga</h2>
                    <p className="sub">Tekan <b>Ubah</b> untuk mengganti nama, durasi, atau harga. Layanan nonaktif tidak muncul di kasir/kiosk.</p>
                    {memuat ? (
                        <div className="empty"><span className="spinner dark" /> Memuat layanan…</div>
                    ) : rows.length === 0 ? (
                        <div className="empty">Belum ada layanan. Tambahkan paket pertama di formulir sebelah.</div>
                    ) : (
                        <div>
                            {rows.map((l) => (
                                <div className="list-item" key={l.id}>
                                    <div className="row between">
                                        <b className={l.aktif ? '' : 'muted'} style={{ textDecoration: l.aktif ? 'none' : 'line-through' }}>{l.nama}</b>
                                        <span className={`pill ${l.aktif ? 'pill-ok' : 'pill-muted'}`}>{l.aktif ? 'Aktif' : 'Nonaktif'}</span>
                                    </div>
                                    <div className="row between">
                                        <span className="small muted">{l.durasi_menit} menit</span>
                                        <b className="mono">{rupiah(l.harga)}</b>
                                    </div>
                                    <div className="row">
                                        <button className="btn btn-sm" type="button" onClick={() => ubah(l)}>Ubah</button>
                                        <button className={`btn btn-sm ${l.aktif ? 'btn-danger' : ''}`} type="button" disabled={sibukId === l.id} onClick={() => toggleAktif(l)}>
                                            {sibukId === l.id ? 'Menyimpan…' : (l.aktif ? 'Nonaktifkan' : 'Aktifkan')}
                                        </button>
                                    </div>
                                </div>
                            ))}
                        </div>
                    )}
                </div>
            </div>
        </>
    );
}
