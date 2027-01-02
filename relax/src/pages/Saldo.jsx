import { useCallback, useEffect, useState } from 'react';
import { api, apiBlob, rupiah } from '../api.js';

const KELAS_STATUS = { diajukan: 'pill-warn', selesai: 'pill-ok', ditolak: 'pill-bad', dibatalkan: 'pill-muted' };

export default function Saldo({ notify }) {
    const [data, setData] = useState(null);
    const [memuat, setMemuat] = useState(true);
    const [galat, setGalat] = useState('');
    const [nominal, setNominal] = useState('');
    const [catatan, setCatatan] = useState('');
    const [sibuk, setSibuk] = useState(false);

    const muat = useCallback(async () => {
        try {
            setData(await api('/saldo'));
            setGalat('');
        } catch (e) {
            setGalat(e.message);
        } finally {
            setMemuat(false);
        }
    }, []);

    useEffect(() => { muat(); }, [muat]);

    const bisaDitarik = Number(data?.saldo?.bisa_ditarik ?? 0);

    async function ajukan(e) {
        e.preventDefault();
        const n = Number(nominal);
        if (!Number.isFinite(n) || n <= 0) return setGalat('Nominal penarikan harus lebih dari nol.');
        setSibuk(true);
        setGalat('');
        try {
            const d = await api('/saldo/tarik', { method: 'POST', body: { nominal: n, catatan: catatan.trim() || undefined } });
            notify(`Penarikan ${d.penarikan.nomor} diajukan — petugas Wafi Mart akan mentransfer ke rekening Anda.`);
            setNominal('');
            setCatatan('');
            await muat();
        } catch (err) {
            setGalat(err.message);
        } finally {
            setSibuk(false);
        }
    }

    async function batalkan(p) {
        if (!window.confirm(`Batalkan pengajuan penarikan ${p.nomor} (${rupiah(p.nominal)})?`)) return;
        try {
            await api(`/saldo/tarik/${p.id}/batal`, { method: 'POST' });
            notify('Pengajuan penarikan dibatalkan.');
            await muat();
        } catch (e) {
            notify(e.message, 'bad');
        }
    }

    async function lihatBukti(p) {
        try {
            const blob = await apiBlob(`/saldo/tarik/${p.id}/bukti`);
            const url = URL.createObjectURL(blob);
            window.open(url, '_blank', 'noopener');
            setTimeout(() => URL.revokeObjectURL(url), 60000);
        } catch (e) {
            notify(e.message, 'bad');
        }
    }

    if (memuat) {
        return <div className="center-load"><span className="spinner dark" /> Memuat saldo…</div>;
    }

    return (
        <>
            {galat && <div className="alert alert-error" role="alert">{galat}</div>}

            {data?.kabar?.map((k, i) => (
                <div className="alert alert-info" key={i}>
                    <b>{k.judul}</b> — {k.pesan}
                </div>
            ))}

            {data && (
                <>
                    <div className="grid-3">
                        <div className="stat highlight">
                            <div className="label">Saldo bisa ditarik</div>
                            <div className="value">{rupiah(data.saldo.bisa_ditarik)}</div>
                        </div>
                        <div className="stat">
                            <div className="label">Penjualan hari ini (tertahan)</div>
                            <div className="value">{rupiah(data.saldo.tertahan)}</div>
                            <div className="small muted">Bisa ditarik mulai besok</div>
                        </div>
                        <div className="stat">
                            <div className="label">Sedang diajukan</div>
                            <div className="value">{rupiah(data.saldo.diajukan)}</div>
                        </div>
                    </div>

                    <div className="grid-2">
                        <div className="card">
                            <h2>Ajukan penarikan</h2>
                            <p className="sub">
                                Tujuan: <b>{data.rekening.bank_nama || '—'}</b> {data.rekening.bank_rekening || '(rekening belum diisi)'} a.n. {data.rekening.bank_atas_nama || '—'}.
                                Biaya transfer dipotong dari nominal. Hanya satu pengajuan menunggu dalam satu waktu.
                            </p>
                            <form className="stack" onSubmit={ajukan}>
                                <div className="field">
                                    <label htmlFor="rl-nominal">Nominal penarikan</label>
                                    <div className="input-rupiah">
                                        <span>Rp</span>
                                        <input id="rl-nominal" className="input input-lg mono" inputMode="numeric" value={nominal}
                                            onChange={(e) => setNominal(e.target.value.replace(/[^\d]/g, ''))}
                                            placeholder="0" disabled={bisaDitarik <= 0} />
                                    </div>
                                </div>
                                <div className="field">
                                    <label htmlFor="rl-catatan">Catatan (tidak wajib)</label>
                                    <input id="rl-catatan" className="input" value={catatan} onChange={(e) => setCatatan(e.target.value)} maxLength={255} />
                                </div>
                                <div className="row">
                                    <button className="btn btn-primary grow" type="submit" disabled={sibuk || bisaDitarik <= 0 || !nominal}>
                                        {sibuk ? <><span className="spinner" /> Mengajukan…</> : 'Ajukan penarikan'}
                                    </button>
                                    <button className="btn" type="button" disabled={bisaDitarik <= 0} onClick={() => setNominal(String(Math.floor(bisaDitarik)))}>
                                        Tarik semua
                                    </button>
                                </div>
                                {bisaDitarik <= 0 && <div className="small muted">Belum ada saldo yang bisa ditarik. Penjualan hari ini baru bisa ditarik besok sesudah pencocokan malam.</div>}
                            </form>
                        </div>

                        <div className="card">
                            <h2>Ringkasan</h2>
                            <div className="stack">
                                <div className="row between"><span className="muted">Total penjualan</span><b className="mono">{rupiah(data.saldo.penjualan)}</b></div>
                                <div className="row between"><span className="muted">Total ditarik</span><b className="mono">{rupiah(data.saldo.ditarik)}</b></div>
                                <div className="row between"><span className="muted">Sedang diajukan</span><b className="mono">{rupiah(data.saldo.diajukan)}</b></div>
                                <div className="row between"><span className="muted">Tertahan (hari ini)</span><b className="mono">{rupiah(data.saldo.tertahan)}</b></div>
                            </div>
                        </div>
                    </div>

                    <div className="card">
                        <h2>Riwayat penarikan</h2>
                        {data.penarikan.length === 0 ? (
                            <div className="empty">Belum ada penarikan.</div>
                        ) : (
                            <div>
                                {data.penarikan.map((p) => (
                                    <div className="list-item" key={p.id}>
                                        <div className="row between">
                                            <b className="mono">{rupiah(p.nominal)}</b>
                                            <span className={`pill ${KELAS_STATUS[p.status] || 'pill-muted'}`}>{p.label}</span>
                                        </div>
                                        <div className="small muted">{p.nomor} · {p.dibuat || '—'}</div>
                                        {p.status === 'selesai' && (
                                            <div className="small">
                                                Ditransfer {p.tanggal_transfer || '—'} · diterima <b>{rupiah(p.diterima)}</b> (biaya transfer {rupiah(p.biaya_transfer)})
                                            </div>
                                        )}
                                        {p.status === 'ditolak' && <div className="small" style={{ color: 'var(--rose)' }}>Alasan: {p.alasan_tolak}</div>}
                                        <div className="row">
                                            {p.status === 'selesai' && p.ada_bukti && (
                                                <button className="btn btn-sm" type="button" onClick={() => lihatBukti(p)}>Lihat bukti transfer</button>
                                            )}
                                            {p.status === 'diajukan' && (
                                                <button className="btn btn-sm btn-danger" type="button" onClick={() => batalkan(p)}>Batalkan pengajuan</button>
                                            )}
                                        </div>
                                    </div>
                                ))}
                            </div>
                        )}
                    </div>
                </>
            )}
        </>
    );
}
