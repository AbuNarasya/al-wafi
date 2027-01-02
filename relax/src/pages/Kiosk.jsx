import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import {
    api, getKioskToken, setKioskToken, getPerangkatName, setPerangkatName, kunciBaru, mmss, rupiah,
} from '../api.js';

export default function Kiosk() {
    const [token, setToken] = useState(getKioskToken());
    const [pesan, setPesan] = useState('');

    if (!token) {
        return <KioskPairing pesanAwal={pesan} onPasang={(t) => { setPesan(''); setToken(t); }} />;
    }
    return <KioskLayar token={token} onKeluar={(msg) => { setKioskToken(''); setPesan(msg || ''); setToken(''); }} />;
}

function KioskPairing({ onPasang, pesanAwal }) {
    const [kode, setKode] = useState('');
    const [nama, setNama] = useState(getPerangkatName());
    const [sibuk, setSibuk] = useState(false);
    const [galat, setGalat] = useState(pesanAwal || '');

    async function kirim(e) {
        e.preventDefault();
        setSibuk(true);
        setGalat('');
        try {
            const d = await api('/kiosk/pasang', {
                method: 'POST',
                token: '',
                body: { kode: kode.trim().toUpperCase(), nama: nama.trim() || undefined },
            });
            setKioskToken(d.token);
            if (d.perangkat?.nama) setPerangkatName(d.perangkat.nama);
            onPasang(d.token);
        } catch (err) {
            setGalat(err.message);
        } finally {
            setSibuk(false);
        }
    }

    return (
        <div className="kiosk-shell">
            <header className="kiosk-head">
                <div className="brand">
                    <div className="brand-mark" aria-hidden="true">✦</div>
                    <div>
                        <div className="brand-name wordmark">Relax</div>
                        <div className="brand-sub">Layar kiosk · kursi pijat</div>
                    </div>
                </div>
            </header>
            <div className="kiosk-body" style={{ maxWidth: 520, alignItems: 'center' }}>
                <form className="card stack" onSubmit={kirim} style={{ width: '100%' }}>
                    <div>
                        <h2>Pasangkan perangkat kiosk</h2>
                        <p className="sub" style={{ margin: 0 }}>
                            Minta kode pasang 6 karakter dari akun mitra (menu <b>Kiosk</b> di FE Relax), lalu masukkan di sini.
                        </p>
                    </div>
                    {galat && <div className="alert alert-error" role="alert">{galat}</div>}
                    <div className="field">
                        <label htmlFor="rl-kode">Kode pasang</label>
                        <input id="rl-kode" className="input input-lg mono" value={kode}
                            onChange={(e) => setKode(e.target.value.toUpperCase().replace(/[^A-Z0-9]/g, '').slice(0, 6))}
                            placeholder="mis. K7M2QX" autoComplete="off" autoFocus required minLength={6} maxLength={6}
                            style={{ textAlign: 'center', letterSpacing: '.3em', fontSize: 24 }} />
                    </div>
                    <div className="field">
                        <label htmlFor="rl-nama-kiosk">Nama perangkat (tidak wajib)</label>
                        <input id="rl-nama-kiosk" className="input" value={nama} onChange={(e) => setNama(e.target.value)} maxLength={100} placeholder="mis. Tablet Kiosk 1" />
                    </div>
                    <button className="btn btn-primary btn-lg btn-block" type="submit" disabled={sibuk || kode.length < 6}>
                        {sibuk ? <><span className="spinner" /> Memasangkan…</> : 'Pasangkan kiosk'}
                    </button>
                    <div className="small muted" style={{ textAlign: 'center' }}>
                        Bukan perangkat kiosk? <a href="#/kasir" style={{ color: 'var(--teal-700)', fontWeight: 600 }}>Masuk sebagai mitra</a>
                    </div>
                </form>
            </div>
        </div>
    );
}

function KioskLayar({ token, onKeluar }) {
    const [info, setInfo] = useState(null);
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
    const [hasil, setHasil] = useState(null);
    const [perluCek, setPerluCek] = useState([]);
    const [now, setNow] = useState(Date.now());
    const uidRef = useRef(null);
    const pinRef = useRef(null);

    const muat = useCallback(async (diam = false) => {
        try {
            const d = await api('/kiosk/info', { kiosk: token });
            setInfo({ ...d, sesi: d.sesi.map((s) => ({ ...s, _t: Date.now() })) });
            setIdLayanan((prev) => (prev && d.layanan.some((l) => l.id === prev) ? prev : d.layanan[0]?.id ?? null));
            setIdKursi((prev) => (prev && d.kursi.some((k) => k.id === prev) ? prev : d.kursi[0]?.id ?? null));
            if (!diam) setGalat('');
        } catch (e) {
            if (e.status === 401 || e.status === 403) {
                onKeluar(e.message);
            } else if (!diam) {
                setGalat(e.message);
            }
        } finally {
            if (!diam) setMemuat(false);
        }
    }, [token, onKeluar]);

    useEffect(() => {
        muat();
        const t = setInterval(() => muat(true), 15000);
        return () => clearInterval(t);
    }, [muat]);

    useEffect(() => {
        const t = setInterval(() => setNow(Date.now()), 1000);
        return () => clearInterval(t);
    }, []);

    const layananTerpilih = useMemo(() => info?.layanan?.find((l) => l.id === idLayanan) || null, [info, idLayanan]);
    const sisaDetik = useCallback((s) => Math.max(0, Math.round(s.sisa_detik - (now - s._t) / 1000)), [now]);
    const berjalan = useMemo(() => (info?.sesi || []).filter((s) => sisaDetik(s) > 0), [info, sisaDetik]);
    const kursiTerpakai = useMemo(() => {
        const map = {};
        berjalan.forEach((s) => { map[s.id_kursi] = s; });
        return map;
    }, [berjalan]);

    function resetPembayaran() {
        setUid('');
        setPin('');
        setKartu(null);
        setPerluPin(false);
        setKunci(kunciBaru());
        setGalat('');
    }

    function pilihLayanan(id) {
        if (id === idLayanan) return;
        setIdLayanan(id);
        resetPembayaran();
    }

    function pilihKursi(id) {
        if (id === idKursi) return;
        setIdKursi(id);
        setGalat('');
        setKunci(kunciBaru());
    }

    async function cekKartu() {
        if (!idLayanan || !idKursi) return setGalat('Pilih paket dan kursi dulu.');
        if (!uid.trim()) return setGalat('Tempelkan kartu santri dulu.');
        setSibuk(true);
        setGalat('');
        try {
            const d = await api('/kiosk/kartu', { kiosk: token, method: 'POST', body: { uid: uid.trim(), total: layananTerpilih.harga } });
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
            const d = await api('/kiosk/sesi', {
                kiosk: token,
                method: 'POST',
                body: { id_layanan: idLayanan, id_kursi: idKursi, uid: uid.trim(), pin, kunci },
            });
            const s = d.sesi;
            if (s.status === 'berhasil') {
                setHasil({ ...s, _t: Date.now() });
                resetPembayaran();
                await muat(true);
            } else {
                setPerluCek((p) => [s, ...p.filter((x) => x.id !== s.id)]);
                setGalat(s.pesan || 'Status pembayaran belum pasti.');
            }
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
            const d = await api(`/kiosk/sesi/${s.id}/cek`, { kiosk: token, method: 'POST' });
            const r = d.sesi;
            if (r.status === 'berhasil') {
                setHasil({ ...r, _t: Date.now() });
                setPerluCek((p) => p.filter((x) => x.id !== r.id));
                resetPembayaran();
                await muat(true);
            } else if (r.status === 'gagal') {
                setPerluCek((p) => p.filter((x) => x.id !== r.id));
                setGalat('Pembayaran tidak terjadi — silakan ulangi bayar kartu.');
            } else {
                setPerluCek((p) => p.map((x) => (x.id === r.id ? r : x)));
                setGalat(r.pesan || 'Masih belum pasti — coba lagi sebentar lagi.');
            }
        } catch (e) {
            setGalat(e.message);
        }
    }

    function tutupKiosk() {
        if (!window.confirm('Tutup layar kiosk di perangkat ini?\nUntuk membukanya lagi perlu kode pasang baru dari akun mitra.')) return;
        onKeluar('Layar kiosk ditutup.');
    }

    if (memuat && !info) {
        return <div className="center-load"><span className="spinner dark" /> Menyiapkan kiosk…</div>;
    }

    if (!info) {
        return (
            <div className="kiosk-shell">
                <div className="kiosk-body" style={{ maxWidth: 520, paddingTop: 40 }}>
                    <div className="card stack">
                        <h2>Tidak bisa memuat kiosk</h2>
                        <div className="alert alert-error">{galat || 'Terjadi kesalahan.'}</div>
                        <button className="btn btn-primary" type="button" onClick={() => { setMemuat(true); muat(); }}>Coba lagi</button>
                        <button className="btn btn-ghost" type="button" onClick={tutupKiosk}>Tutup layar kiosk</button>
                    </div>
                </div>
            </div>
        );
    }

    const hasilSisa = hasil ? Math.max(0, Math.round(hasil.sisa_detik - (now - hasil._t) / 1000)) : 0;
    const hasilTotal = hasil ? Math.max(1, hasil.durasi_menit * 60) : 1;
    const hasilPersen = hasil ? Math.min(100, Math.max(0, ((hasilTotal - hasilSisa) / hasilTotal) * 100)) : 0;
    const habisMaster = info.layanan.length === 0 || info.kursi.length === 0;

    return (
        <div className="kiosk-shell">
            <header className="kiosk-head">
                <div className="brand">
                    <div className="brand-mark" aria-hidden="true">✦</div>
                    <div>
                        <div className="brand-name wordmark">Relax</div>
                        <div className="brand-sub">{info.mitra.nama} · {info.perangkat.nama}</div>
                    </div>
                </div>
                <button className="btn btn-sm btn-ghost" type="button" onClick={tutupKiosk}>Tutup layar kiosk</button>
            </header>

            <div className="kiosk-body">
                {galat && <div className="alert alert-error" role="alert">{galat}</div>}
                {habisMaster && <div className="alert alert-warn">Belum ada paket layanan atau kursi aktif — hubungi petugas Wafi Mart.</div>}

                {hasil ? (
                    <div className="kiosk-pay kiosk-success">
                        <div className="pill pill-ok">Pembayaran berhasil</div>
                        <h2 style={{ margin: 0 }}>Selamat menikmati, {hasil.nama_santri || 'Santri'} ✦</h2>
                        <div className="small muted">{hasil.nama_layanan} · {hasil.kursi} · {hasil.durasi_menit} menit</div>
                        <div className="big-time">{mmss(hasilSisa)}</div>
                        <div className="progress" style={{ width: '100%' }}><div style={{ width: `${hasilPersen}%` }} /></div>
                        {hasil.sisa_saldo !== null && hasil.sisa_saldo !== undefined && (
                            <div className="small muted">Sisa saldo dompet: <b>{rupiah(hasil.sisa_saldo)}</b></div>
                        )}
                        <button className="btn btn-primary btn-lg" type="button" onClick={() => { setHasil(null); setGalat(''); setTimeout(() => uidRef.current?.focus(), 40); }}>
                            Sesi baru
                        </button>
                    </div>
                ) : (
                    <>
                        <div className="kiosk-step">
                            <div className="step-label">1 · Pilih paket pijat</div>
                            <div className="kiosk-services">
                                {info.layanan.map((l) => (
                                    <button key={l.id} type="button" className={`kiosk-service ${idLayanan === l.id ? 'selected' : ''}`} onClick={() => pilihLayanan(l.id)}>
                                        <span className="nama">{l.nama}</span>
                                        <span className="durasi">{l.durasi_menit} menit</span>
                                        <span className="harga mono">{rupiah(l.harga)}</span>
                                    </button>
                                ))}
                            </div>
                        </div>

                        <div className="kiosk-step kiosk-chairs">
                            <div className="step-label">2 · Pilih kursi</div>
                            <div className="chair-list">
                                {info.kursi.map((k) => {
                                    const pakai = kursiTerpakai[k.id];
                                    return (
                                        <button key={k.id} type="button" className={`chair-chip ${idKursi === k.id ? 'selected' : ''}`} disabled={Boolean(pakai)} onClick={() => pilihKursi(k.id)}>
                                            <span className={`dot ${pakai ? 'busy' : ''}`} />
                                            {k.nama}
                                            {pakai && <span className="small muted">· {mmss(sisaDetik(pakai))}</span>}
                                        </button>
                                    );
                                })}
                            </div>
                        </div>

                        <div className="kiosk-step">
                            <div className="step-label">3 · Tempelkan kartu santri</div>
                            <div className="kiosk-pay">
                                {layananTerpilih && (
                                    <div className="row between">
                                        <div>
                                            <b>{layananTerpilih.nama}</b>
                                            <div className="small muted">{layananTerpilih.durasi_menit} menit · {info.kursi.find((k) => k.id === idKursi)?.nama || 'pilih kursi'}</div>
                                        </div>
                                        <div className="mono" style={{ fontWeight: 800, fontSize: 20, color: 'var(--teal-900)' }}>{rupiah(layananTerpilih.harga)}</div>
                                    </div>
                                )}

                                <form className={`scan-box ${kartu ? 'ready' : ''}`} onSubmit={onSubmit}>
                                    <div className="field">
                                        <label htmlFor="rl-kiosk-uid">Tempelkan kartu ke pembaca</label>
                                        <input
                                            id="rl-kiosk-uid"
                                            ref={uidRef}
                                            className="input input-lg mono"
                                            style={{ fontSize: 22, textAlign: 'center' }}
                                            value={uid}
                                            onChange={(e) => { setUid(e.target.value); if (kartu) { setKartu(null); setPerluPin(false); } }}
                                            placeholder="⌁ scan kartu…"
                                            autoComplete="off"
                                            autoFocus
                                            disabled={sibuk || !idLayanan || !idKursi}
                                        />
                                    </div>

                                    {kartu && (
                                        <div className="alert alert-ok" style={{ textAlign: 'center' }}>
                                            <b>{kartu.nama}</b>
                                            <div className="small">Sisa batas harian {rupiah(kartu.sisa_batas)}</div>
                                            {kartu.punya_pin === false
                                                ? <div className="small"><b>PIN belanja belum dipasang wali — transaksi Relax tidak bisa dilakukan tanpa PIN.</b></div>
                                                : <div className="small"><b>Setiap transaksi Relax wajib memakai PIN belanja.</b></div>}
                                        </div>
                                    )}

                                    {kartu && perluPin && (
                                        <div className="field">
                                            <label htmlFor="rl-kiosk-pin">PIN belanja (wajib)</label>
                                            <input
                                                id="rl-kiosk-pin"
                                                ref={pinRef}
                                                className="input input-lg mono"
                                                style={{ fontSize: 22, textAlign: 'center', letterSpacing: '.2em' }}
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
                                        <div className="row">
                                            <button className="btn btn-ghost" type="button" disabled={sibuk} onClick={() => { resetPembayaran(); setTimeout(() => uidRef.current?.focus(), 30); }}>
                                                Ganti kartu
                                            </button>
                                            <button className="btn btn-primary btn-lg grow" type="submit" disabled={sibuk || !pin.trim() || kartu.punya_pin === false}>
                                                {sibuk ? <><span className="spinner" /> Memproses…</> : `Bayar ${rupiah(layananTerpilih?.harga)} & Mulai`}
                                            </button>
                                        </div>
                                    )}
                                </form>
                            </div>
                        </div>

                        {perluCek.length > 0 && (
                            <div className="card card-soft">
                                <h3>Pembayaran belum pasti</h3>
                                <p className="sub">Jangan mulai pijat dulu — pastikan pembayarannya lewat tombol Cek lagi.</p>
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
                    </>
                )}

                {berjalan.length > 0 && (
                    <div className="kiosk-step">
                        <div className="step-label">Sedang berjalan ({berjalan.length})</div>
                        <div className="kiosk-running">
                            {berjalan.map((s) => (
                                <div className="run-card" key={s.id}>
                                    <div>
                                        <b>{s.kursi}</b>
                                        <div className="small muted">{s.nama_layanan}</div>
                                    </div>
                                    <div className="run-time">{mmss(sisaDetik(s))}</div>
                                </div>
                            ))}
                        </div>
                    </div>
                )}
            </div>

            <footer className="kiosk-footer">
                <span>Relax · POS kursi pijat</span>
                <span>Pembayaran dari dompet kartu santri</span>
            </footer>
        </div>
    );
}
