export default function Modal({ judul, children, onTutup }) {
    return (
        <div className="modal-backdrop" role="dialog" aria-modal="true" onClick={(e) => { if (e.target === e.currentTarget) onTutup?.(); }}>
            <div className="modal">
                <div className="row between">
                    <h3 style={{ margin: 0 }}>{judul}</h3>
                    <button type="button" className="btn btn-sm btn-ghost" onClick={onTutup} aria-label="Tutup">✕</button>
                </div>
                {children}
            </div>
        </div>
    );
}
