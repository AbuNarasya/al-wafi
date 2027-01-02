import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { api, kunciBaru, mmss, rupiah } from '../api.js';
import Modal from '../components/Modal.jsx';

export default function Kasir({ notify }) {
    const [layanan, setLayanan] = useState([]);
    const [kursi, setKursi] = useState([]);
    const [sesi, setSesi] = useState([]);
    const [memuat, setMemuat] = useState(true);
    const [galat, setGalat] = useState('');

    const [idLayanan, setIdLayanan] = useState(null);
    const [idKursi, setIdKursi] = useState(null);
    const [uid, setUid] = useState('');
    const [pin, setPin] = useState('');
    const [kartu, setKartu] = useState(null);
    const [perluPin, setPerluPin] = useState(false);
    const [kunci, setKunci] = useState(kunciBaru());
    const [sibuk, setSibuk] = useState(false);

    const [perluCek, setPerluCek] = useState([]);
    const [batal, setBatal] = useState(null);
    const [alasan, setAlasan] = useState('');
    const [sibukBatal, setSibukBatal] = useState(false);

    const [now, setNow] = useState(Date.now());
    const uidRef = useRef(null);
    const pinRef = useRef(null);

    const muat = useCallback(async (diam = false) => {
        try {
            const [l, k, s] = await Promise.all([api('/layanan'), api('/kursi'), api('/sesi')]);
            setLayanan(l.layanan);
            setKursi(k.kursi);
            setSesi(s.sesi.map((x) => ({ ...x, _t: Date.now() })));
            setIdLayanan((prev) => prev ?? l.layanan[0]?.id ?? null);
            setIdKursi((prev) => prev ?? k.kursi[0]?.id ?? null);
            if (!diam) setGalat('');
        } catch (e) {
            if (!diam) setGalat(e.message);
        } finally {
            if (!diam) setMemuat(false);
        }
    }, []);

    useEffect(() => {
        muat();
        const t = setInterval(() => muat(true), 15000);
        return () => clearInterval(t);
    }, [muat]);

    useEffect(() => {
        const t = setInterval(() => setNow(Date.now()), 1000);
        return () => clearInterval(t);
    }, []);

    const layananTerpilih = useMemo(() => layanan.find((l) => l.id === idLayanan) || null, [layanan, idLayanan]);
    const sisaDetik = useCallback((s) => Math.max(0, Math.round(s.sisa_detik - (now - s._t) / 1000)), [now]);
    const berjalan = useMemo(() => sesi.filter((s) => sisaDetik(s) > 0), [sesi, sisaDetik]);
    const kursiTerpakai = useMemo(() => {
        const map = {};
        berjalan.forEach((s) => { map[s.id_kursi] = s; });
        return map;
    }, [berjalan]);

    function pilihLayanan(id) {
        if (id === idLayanan) return;
        setIdLayanan(id);
        setKartu(null);
        setPerluPin(false);
        setPin('');
        setGalat('');
        setKunci(kunciBaru());
    }

    function pilihKursi(id) {
        if (id === idKursi) return;
        setIdKursi(id);
        setGalat('');
        setKunci(kunciBaru());
    }

    async function cekKartu() {
        if (!idLayanan) return setGalat('Pilih layanan dulu.');
        if (!idKursi) return setGalat('Pilih kursi dulu.');
        if (!uid.trim()) return setGalat('Tempelkan kartu santri dulu.');
        setSibuk(true);
        setGalat('');
        try {
            const d = await api('/kartu', { method: 'POST', body: { uid: uid.trim(), total: layananTerpilih.harga } });
            setKartu(d);
            // RELAX: PIN belanja wajib di SETIAP transaksi — tanpa kecuali.
            setPerluPin(true);
            setTimeout(() => pinRef.current?.focus(), 30);
        } catch (e) {
            setKartu(null);
            setGalat(e.message);
        } finally {
            setSibuk(false);
        }
    }

    async function bayar() {
        if (!kartu) return;
        if (kartu.punya_pin === false) {
            setGalat('PIN belanja belum dipasang wali — transaksi Relax tidak bisa dilakukan tanpa PIN.');
            return;
        }
        if (!pin.trim()) {
            setGalat('PIN belanja wajib diisi untuk setiap transaksi Relax.');
            setTimeout(() => pinRef.current?.focus(), 30);
            return;
        }
        setSibuk(true);
        setGalat('');
        try {
            const d = await api('/sesi', {
                method: 'POST',
                body: {
                    id_layanan: idLayanan,
                    id_kursi: idKursi,
                    uid: uid.trim(),
                    pin,
                    kunci,
                },
            });
            const s = d.sesi;
            if (s.status === 'berhasil') {
                notify(`Sesi ${s.nama_layanan} di ${s.kursi} dimulai untuk ${s.nama_santri}.`);
            } else {
                setPerluCek((p) => [s, ...p.filter((x) => x.id !== s.id)]);
                notify(s.pesan || 'Status pembayaran belum pasti — tekan Cek lagi.', 'bad');
            }
            setUid('');
            setPin('');
            setKartu(null);
            setPerluPin(false);
            setKunci(kunciBaru());
            await muat(true);
            setTimeout(() => uidRef.current?.focus(), 30);
        } catch (e) {
            if (/pin/i.test(e.message)) {
                setPerluPin(true);
                setTimeout(() => pinRef.current?.focus(), 30);
            }
            setGalat(e.message);
        } finally {
            setSibuk(false);
        }
    }

    function onSubmit(e) {
        e.preventDefault();
        if (sibuk) return;
        if (kartu) bayar();
        else cekKartu();
    }

    async function cekLagi(s) {
        try {
            const d = await api(`/sesi/${s.id}/cek`, { method: 'POST' });
            const r = d.sesi;
            if (r.status === 'berhasil') {
                notify(`Pembayaran ${r.nama_santri || ''} berhasil — sesi ${r.nama_layanan} dimulai.`);
                setPerluCek((p) => p.filter((x) => x.id !== r.id));
                await muat(true);
            } else if (r.status === 'gagal') {
                setPerluCek((p) => p.filter((x) => x.id !== r.id));
                notify('Pembayaran tidak terjadi — aman: ulangi bayar kartu.', 'bad');
            } else {
                setPerluCek((p) => p.map((x) => (x.id === r.id ? r : x)));
                notify(r.pesan || 'Masih belum pasti — coba lagi sebentar lagi.', 'bad');
            }
        } catch (e) {
            notify(e.message, 'bad');
        }
    }

    async function hentikan(s) {
        if (!window.confirm(`Hentikan sesi ${s.nama_layanan} di ${s.kursi} sekarang?\nUang tidak dikembalikan.`)) return;
        try {
            await api(`/sesi/${s.id}/hentikan`, { method: 'POST' });
            notify(`Sesi di ${s.kursi} dihentikan — kursi bebas dipakai.`);
            await muat(true);
        } catch (e) {
            notify(e.message, 'bad');
        }
    }

    async function kirimBatal(e) {
        e.preventDefault();
        if (!alasan.trim()) return;
        setSibukBatal(true);
        try {
            await api(`/sesi/${batal.id}/batal`, { method: 'POST', body: { alasan: alasan.trim() } });
            notify('Sesi dibatalkan & saldo kembali ke dompet santri.');
            setBatal(null);
            setAlasan('');
            await muat(true);
        } catch (err) {
            notify(err.message, 'bad');
        } finally {
            setSibukBatal(false);
        }
    }

    if (memuat) {
        return <div className="center-load"><span className="spinner dark" /> Memuat kasir…</div>;
    }

    const habisMaster = layanan.length === 0 || kursi.length === 0;

    return (
        <>
            {galat && <div className="alert alert-error" role="alert">{galat}</div>}

            {habisMaster && (
                <div className="alert alert-warn">
                    Master Relax belum lengkap — minta petugas Wafi Mart mengisi paket layanan &amp; kursi di layar Mitra Kantin (tandai mitra sebagai penyedia jasa Relax).
                </div>
            )}

            <div className="grid-2">
                <div className="stack">
                    <div className="card">
                        <h2>1 · Pilih layanan</h2>
                        <p className="sub">Paket pijat yang akan dipakai santri.</p>
                        <div className="service-list">
                            {layanan.map((l) => (
                                <button key={l.id} type="button" className={`service-card ${idLayanan === l.id ? 'selected' : ''}`} onClick={() => pilihLayanan(l.id)}>
                                    <span className="nama">{l.nama}</span>
                                    <span className="durasi">{l.durasi_menit} menit</span>
                                    <span className="harga mono">{rupiah(l.harga)}</span>
                                </button>
                            ))}
                            {layanan.length === 0 && <div className="empty">Belum ada layanan aktif.</div>}
                        </div>
                    </div>

                    <div className="card">
                        <h2>2 · Pilih kursi</h2>
                        <p className="sub">Kursi yang sedang dipakai tidak bisa dipilih.</p>
                        <div className="chair-list">
                            {kursi.map((k) => {
                                const pakai = kursiTerpakai[k.id];
                                return (
                                    <button key={k.id} type="button" className={`chair-chip ${idKursi === k.id ? 'selected' : ''}`} disabled={Boolean(pakai)} onClick={() => pilihKursi(k.id)}>
                                        <span className={`dot ${pakai ? 'busy' : ''}`} />
                                        {k.nama}
                                        {pakai && <span className="small muted">· {mmss(sisaDetik(pakai))}</span>}
                                    </button>
                                );
                            })}
                            {kursi.length === 0 && <div className="empty">Belum ada kursi aktif.</div>}
                        </div>
                    </div>
                </div>

                <div className="stack">
                    <div className="card">
                        <h2>3 · Scan kartu santri</h2>
                        <p className="sub">Tempelkan kartu ke pembaca (atau ketik UID lalu Enter).</p>

                        <form className={`scan-box ${kartu ? 'ready' : ''}`} onSubmit={onSubmit}>
                            <div className="field">
                                <label htmlFor="rl-uid">UID kartu</label>
                                <input
                                    id="rl-uid"
                                    ref={uidRef}
                                    className="input input-lg mono"
                                    value={uid}
                                    onChange={(e) => { setUid(e.target.value); if (kartu) { setKartu(null); setPerluPin(false); } }}
                                    placeholder="Tempelkan kartu…"
                                    autoComplete="off"
                                    autoFocus
                                    disabled={sibuk || !idLayanan || !idKursi}
                                />
                            </div>

                            {kartu && (
                                <div className="alert alert-ok">
                                    <b>{kartu.nama}</b> · NIS {kartu.nis || '—'}
                                    <div className="small">Sisa batas harian {rupiah(kartu.sisa_batas)}</div>
                                    {kartu.punya_pin === false
                                        ? <div className="small"><b>PIN belanja belum dipasang wali — minta wali memasang PIN di portal wali. Transaksi Relax tidak bisa dilakukan tanpa PIN.</b></div>
                                        : <div className="small"><b>Wajib memakai PIN belanja untuk setiap transaksi Relax.</b></div>}
                                </div>
                            )}

                            {kartu && perluPin && (
                                <div className="field">
                                    <label htmlFor="rl-pin">PIN belanja santri (wajib)</label>
                                    <input
                                        id="rl-pin"
                                        ref={pinRef}
                                        className="input input-lg mono"
                                        type="password"
                                        inputMode="numeric"
                                        value={pin}
                                        onChange={(e) => setPin(e.target.value)}
                                        autoComplete="off"
                                        maxLength={12}
                                        required
                                    />
                                </div>
                            )}

                            {!kartu ? (
                                <button className="btn btn-dark btn-lg btn-block" type="submit" disabled={sibuk || !uid.trim()}>
                                    {sibuk ? <><span className="spinner" /> Memeriksa kartu…</> : 'Cek kartu'}
                                </button>
                            ) : (
                                <div className="stack">
                                    <button className="btn btn-primary btn-lg btn-block" type="submit" disabled={sibuk || !pin.trim() || kartu.punya_pin === false}>
                                        {sibuk ? <><span className="spinner" /> Memproses…</> : `Bayar ${rupiah(layananTerpilih?.harga)} & Mulai`}
                                    </button>
                                    <button className="btn btn-ghost btn-sm" type="button" disabled={sibuk} onClick={() => { setKartu(null); setPerluPin(false); setPin(''); uidRef.current?.focus(); }}>
                                        Ganti kartu
                                    </button>
                                </div>
                            )}
                        </form>
                    </div>

                    {perluCek.length > 0 && (
                        <div className="card card-soft">
                            <h3>Perlu dipastikan</h3>
                            {perluCek.map((s) => (
                                <div className="list-item" key={s.id}>
                                    <div className="row between">
                                        <b>{s.nama_layanan} · {s.kursi}</b>
                                        <span className="pill pill-warn">Belum pasti</span>
                                    </div>
                                    <div className="small muted">{s.nomor} · {rupiah(s.harga)}</div>
                                    {s.pesan && <div className="small">{s.pesan}</div>}
                                    <button className="btn btn-sm" type="button" onClick={() => cekLagi(s)}>Cek lagi</button>
                                </div>
                            ))}
                        </div>
                    )}
                </div>
            </div>

            <div className="stack">
                <div className="row between">
                    <div className="section-title">Sesi berjalan ({berjalan.length})</div>
                    <button className="btn btn-sm btn-ghost" type="button" onClick={() => muat()}>Muat ulang</button>
                </div>
                {berjalan.length === 0 ? (
                    <div className="card empty">Belum ada sesi yang sedang berjalan.</div>
                ) : (
                    <div className="grid-3">
                        {berjalan.map((s) => {
                            const sisa = sisaDetik(s);
                            const totalDetik = Math.max(1, s.durasi_menit * 60);
                            const persen = Math.min(100, Math.max(0, ((totalDetik - sisa) / totalDetik) * 100));
                            const hampir = sisa <= 60;
                            return (
                                <div className="session-card" key={s.id}>
                                    <div className="session-top">
                                        <div>
                                            <div className="kursi">{s.kursi}</div>
                                            <div className="small muted">{s.nama_layanan} · {s.durasi_menit} menit</div>
                                        </div>
                                        <div className={`countdown ${hampir ? 'hampir' : ''}`}>{mmss(sisa)}</div>
                                    </div>
                                    <div className={`progress ${hampir ? 'hampir' : ''}`}><div style={{ width: `${persen}%` }} /></div>
                                    <div className="small muted">{s.nama_santri || 'Santri'} · {s.nomor} · {rupiah(s.harga)}</div>
                                    <div className="row">
                                        <button className="btn btn-sm grow" type="button" onClick={() => hentikan(s)}>Hentikan</button>
                                        <button className="btn btn-sm btn-danger grow" type="button" onClick={() => { setBatal(s); setAlasan(''); }}>
                                            Batalkan
                                        </button>
                                    </div>
                                </div>
                            );
                        })}
                    </div>
                )}
            </div>

            {batal && (
                <Modal judul={`Batalkan sesi ${batal.kursi}`} onTutup={() => setBatal(null)}>
                    <p className="sub" style={{ margin: 0 }}>
                        Pembatalan mengembalikan {rupiah(batal.harga)} ke dompet santri. Hanya bisa di hari yang sama.
                    </p>
                    <form className="stack" onSubmit={kirimBatal}>
                        <div className="field">
                            <label htmlFor="rl-alasan">Alasan pembatalan</label>
                            <input id="rl-alasan" className="input" value={alasan} onChange={(e) => setAlasan(e.target.value)} maxLength={255} autoFocus required />
                        </div>
                        <div className="row">
                            <button className="btn grow" type="button" onClick={() => setBatal(null)}>Tidak</button>
                            <button className="btn btn-danger grow" type="submit" disabled={sibukBatal || !alasan.trim()}>
                                {sibukBatal ? 'Memproses…' : 'Batalkan & kembalikan'}
                            </button>
                        </div>
                    </form>
                </Modal>
            )}
        </>
    );
}
