import { useCallback, useEffect, useState } from 'react';
import { api, hariIni, rupiah, statusInfo, tanggalInput, waktuLabel } from '../api.js';
import Modal from '../components/Modal.jsx';

export default function Riwayat({ notify }) {
    const awalBulan = new Date();
    awalBulan.setDate(1);
    const [dari, setDari] = useState(tanggalInput(awalBulan));
    const [sampai, setSampai] = useState(tanggalInput());
    const [rows, setRows] = useState([]);
    const [memuat, setMemuat] = useState(true);
    const [galat, setGalat] = useState('');
    const [batal, setBatal] = useState(null);
    const [alasan, setAlasan] = useState('');
    const [sibuk, setSibuk] = useState(false);

    const muat = useCallback(async () => {
        setMemuat(true);
        try {
            const d = await api(`/riwayat?dari=${encodeURIComponent(dari)}&sampai=${encodeURIComponent(sampai)}`);
            setRows(d.sesi);
            setGalat('');
        } catch (e) {
            setGalat(e.message);
        } finally {
            setMemuat(false);
        }
    }, [dari, sampai]);

    useEffect(() => { muat(); }, [muat]);

    async function cekLagi(s) {
        try {
            const d = await api(`/sesi/${s.id}/cek`, { method: 'POST' });
            notify(d.sesi.status === 'berhasil' ? 'Pembayaran berhasil — sesi tercatat.' : (d.sesi.pesan || `Status: ${d.sesi.status}`), d.sesi.status === 'berhasil' ? 'ok' : 'bad');
            await muat();
        } catch (e) {
            notify(e.message, 'bad');
        }
    }

    async function kirimBatal(e) {
        e.preventDefault();
        if (!alasan.trim()) return;
        setSibuk(true);
        try {
            await api(`/sesi/${batal.id}/batal`, { method: 'POST', body: { alasan: alasan.trim() } });
            notify('Sesi dibatalkan & saldo kembali ke dompet santri.');
            setBatal(null);
            setAlasan('');
            await muat();
        } catch (err) {
            notify(err.message, 'bad');
        } finally {
            setSibuk(false);
        }
    }

    return (
        <>
            <div className="card">
                <div className="row between">
                    <div>
                        <h2>Riwayat sesi</h2>
                        <p className="sub" style={{ margin: 0 }}>Semua sesi Relax di rentang tanggal ini.</p>
                    </div>
                    <div className="row">
                        <div className="field">
                            <label htmlFor="rl-dari">Dari</label>
                            <input id="rl-dari" type="date" className="input" value={dari} onChange={(e) => setDari(e.target.value)} />
                        </div>
                        <div className="field">
                            <label htmlFor="rl-sampai">Sampai</label>
                            <input id="rl-sampai" type="date" className="input" value={sampai} onChange={(e) => setSampai(e.target.value)} />
                        </div>
                    </div>
                </div>
            </div>

            {galat && <div className="alert alert-error" role="alert">{galat}</div>}

            <div className="card">
                {memuat ? (
                    <div className="empty"><span className="spinner dark" /> Memuat riwayat…</div>
                ) : rows.length === 0 ? (
                    <div className="empty">Belum ada sesi di rentang ini.</div>
                ) : (
                    <div className="table-wrap">
                        <table className="table">
                            <thead>
                                <tr>
                                    <th>Waktu</th>
                                    <th>Layanan</th>
                                    <th>Kursi</th>
                                    <th>Santri</th>
                                    <th className="num">Harga</th>
                                    <th>Status</th>
                                    <th>Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                {rows.map((s) => {
                                    const st = statusInfo(s.status);
                                    return (
                                        <tr key={s.id}>
                                            <td>
                                                <div className="small">{waktuLabel(s.waktu)}</div>
                                                <div className="small muted mono">{s.nomor}</div>
                                            </td>
                                            <td>{s.nama_layanan}<div className="small muted">{s.durasi_menit} menit</div></td>
                                            <td>{s.kursi || '—'}</td>
                                            <td>{s.nama_santri || '—'}</td>
                                            <td className="num">{rupiah(s.harga)}</td>
                                            <td>
                                                <span className={`pill ${st.kelas}`}>{st.label}</span>
                                                {s.alasan_batal && <div className="small muted">{s.alasan_batal}</div>}
                                            </td>
                                            <td>
                                                {['belum_pasti', 'menunggu'].includes(s.status) && (
                                                    <button className="btn btn-sm" type="button" onClick={() => cekLagi(s)}>Cek lagi</button>
                                                )}
                                                {s.status === 'berhasil' && hariIni(s.waktu) && (
                                                    <button className="btn btn-sm btn-danger" type="button" onClick={() => { setBatal(s); setAlasan(''); }}>
                                                        Batalkan
                                                    </button>
                                                )}
                                                {s.status === 'berhasil' && !hariIni(s.waktu) && <span className="small muted">—</span>}
                                            </td>
                                        </tr>
                                    );
                                })}
                            </tbody>
                        </table>
                    </div>
                )}
            </div>

            {batal && (
                <Modal judul={`Batalkan ${batal.nama_layanan}`} onTutup={() => setBatal(null)}>
                    <p className="sub" style={{ margin: 0 }}>
                        {rupiah(batal.harga)} kembali ke dompet santri. Pembatalan hanya bisa di hari yang sama.
                    </p>
                    <form className="stack" onSubmit={kirimBatal}>
                        <div className="field">
                            <label htmlFor="rl-alasan-riwayat">Alasan pembatalan</label>
                            <input id="rl-alasan-riwayat" className="input" value={alasan} onChange={(e) => setAlasan(e.target.value)} maxLength={255} required autoFocus />
                        </div>
                        <div className="row">
                            <button className="btn grow" type="button" onClick={() => setBatal(null)}>Tidak</button>
                            <button className="btn btn-danger grow" type="submit" disabled={sibuk || !alasan.trim()}>{sibuk ? 'Memproses…' : 'Batalkan & kembalikan'}</button>
                        </div>
                    </form>
                </Modal>
            )}
        </>
    );
}
