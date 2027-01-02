import { useCallback, useEffect, useState } from 'react';
import { api, rupiah, tanggalInput, tanggalLabel } from '../api.js';

export default function Laporan({ notify }) {
    const awalBulan = new Date();
    awalBulan.setDate(1);
    const [dari, setDari] = useState(tanggalInput(awalBulan));
    const [sampai, setSampai] = useState(tanggalInput());
    const [lap, setLap] = useState(null);
    const [memuat, setMemuat] = useState(true);
    const [galat, setGalat] = useState('');

    const muat = useCallback(async () => {
        setMemuat(true);
        try {
            setLap(await api(`/laporan?dari=${encodeURIComponent(dari)}&sampai=${encodeURIComponent(sampai)}`));
            setGalat('');
        } catch (e) {
            setGalat(e.message);
            if (e.status === 401) notify(e.message, 'bad');
        } finally {
            setMemuat(false);
        }
    }, [dari, sampai, notify]);

    useEffect(() => { muat(); }, [muat]);

    return (
        <>
            <div className="card">
                <div className="row between">
                    <div>
                        <h2>Laporan penjualan</h2>
                        <p className="sub" style={{ margin: 0 }}>Hanya sesi yang pembayarannya berhasil dihitung.</p>
                    </div>
                    <div className="row">
                        <div className="field">
                            <label htmlFor="rl-lap-dari">Dari</label>
                            <input id="rl-lap-dari" type="date" className="input" value={dari} onChange={(e) => setDari(e.target.value)} />
                        </div>
                        <div className="field">
                            <label htmlFor="rl-lap-sampai">Sampai</label>
                            <input id="rl-lap-sampai" type="date" className="input" value={sampai} onChange={(e) => setSampai(e.target.value)} />
                        </div>
                    </div>
                </div>
            </div>

            {galat && <div className="alert alert-error" role="alert">{galat}</div>}

            {memuat && !lap ? (
                <div className="card empty"><span className="spinner dark" /> Menyusun laporan…</div>
            ) : lap && (
                <>
                    <div className="grid-3">
                        <div className="stat highlight">
                            <div className="label">Total penjualan</div>
                            <div className="value">{rupiah(lap.total)}</div>
                        </div>
                        <div className="stat">
                            <div className="label">Sesi berhasil</div>
                            <div className="value">{lap.jumlah}</div>
                        </div>
                        <div className="stat">
                            <div className="label">Dibatalkan</div>
                            <div className="value">{lap.batal} <span className="small muted">· {rupiah(lap.nilai_batal)}</span></div>
                        </div>
                    </div>

                    <div className="grid-2">
                        <div className="card">
                            <h3>Per hari</h3>
                            {lap.per_hari.length === 0 ? <div className="empty">Belum ada penjualan.</div> : (
                                <div className="table-wrap">
                                    <table className="table">
                                        <thead><tr><th>Tanggal</th><th className="num">Sesi</th><th className="num">Total</th></tr></thead>
                                        <tbody>
                                            {lap.per_hari.map((h) => (
                                                <tr key={h.tanggal}>
                                                    <td>{tanggalLabel(h.tanggal)}</td>
                                                    <td className="num">{h.jumlah}</td>
                                                    <td className="num">{rupiah(h.total)}</td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                            )}
                        </div>

                        <div className="card">
                            <h3>Per layanan</h3>
                            {lap.per_layanan.length === 0 ? <div className="empty">Belum ada penjualan.</div> : (
                                <div className="table-wrap">
                                    <table className="table">
                                        <thead><tr><th>Layanan</th><th className="num">Sesi</th><th className="num">Nilai</th></tr></thead>
                                        <tbody>
                                            {lap.per_layanan.map((l) => (
                                                <tr key={l.nama}>
                                                    <td>{l.nama}</td>
                                                    <td className="num">{l.jumlah}</td>
                                                    <td className="num">{rupiah(l.nilai)}</td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                            )}
                        </div>
                    </div>
                </>
            )}
        </>
    );
}
