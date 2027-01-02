import { useState } from 'react';
import { api } from '../api.js';

export default function Login({ onMasuk }) {
    const [username, setUsername] = useState('');
    const [password, setPassword] = useState('');
    const [sibuk, setSibuk] = useState(false);
    const [galat, setGalat] = useState('');

    async function kirim(e) {
        e.preventDefault();
        setGalat('');
        setSibuk(true);
        try {
            const d = await api('/masuk', {
                method: 'POST',
                token: '',
                body: { username: username.trim(), password, perangkat: 'Relax Web' },
            });
            onMasuk(d);
        } catch (err) {
            setGalat(err.message);
        } finally {
            setSibuk(false);
        }
    }

    return (
        <div className="login-wrap">
            <div className="login-card">
                <div className="login-art">
                    <div>
                        <div className="tag">POS Kursi Pijat</div>
                        <h1 className="wordmark">Relax</h1>
                        <p>Layanan pijat untuk santri, dibayar langsung dari dompet kartu. Tenangkan badan, cukup satu tempelan kartu.</p>
                    </div>
                    <div className="small" style={{ opacity: .7 }}>Khusus mitra penyedia jasa Relax · Wafi Mart</div>
                </div>

                <form className="login-form" onSubmit={kirim}>
                    <div>
                        <h2 style={{ margin: '0 0 4px', fontSize: 22 }}>Masuk mitra</h2>
                        <p className="sub" style={{ margin: 0 }}>Gunakan akun mitra yang sudah ditandai penyedia jasa Relax.</p>
                    </div>

                    {galat && <div className="alert alert-error" role="alert">{galat}</div>}

                    <div className="field">
                        <label htmlFor="rl-user">Username</label>
                        <input id="rl-user" className="input input-lg" value={username} onChange={(e) => setUsername(e.target.value)}
                            autoComplete="username" autoFocus required />
                    </div>
                    <div className="field">
                        <label htmlFor="rl-pass">Kata sandi</label>
                        <input id="rl-pass" className="input input-lg" type="password" value={password}
                            onChange={(e) => setPassword(e.target.value)} autoComplete="current-password" required />
                    </div>

                    <button className="btn btn-primary btn-lg btn-block" type="submit" disabled={sibuk}>
                        {sibuk ? <><span className="spinner" /> Memeriksa…</> : 'Masuk'}
                    </button>

                    <div className="small muted" style={{ textAlign: 'center' }}>
                        Perangkat kiosk? <a href="#/kiosk" style={{ color: 'var(--teal-700)', fontWeight: 600 }}>Buka layar kiosk</a>
                    </div>
                </form>
            </div>
        </div>
    );
}
