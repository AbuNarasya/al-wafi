#!/usr/bin/env bash
# Kirim kode terbaru ke satu instans di VPS (dijalankan dari laptop, SESUDAH deploy/ke-dev.sh mem-push cabangnya).
#   bash deploy/ke-vps.sh wafimart            # cabang bawaan: dev-coba
#   bash deploy/ke-vps.sh wafimart dev-coba
#   bash deploy/ke-vps.sh hrd_dev fitur/hrd   # HRD uji online — instans lain menolak kode HRD (.cabang-hrd)
#
# Di server: samakan kode ke origin/<cabang>, composer, bangun aset (Node ada di VPS — tak perlu kirim
# public/build seperti ke hosting lama), migrate, cache. Instans dipasang sekali lewat pasang-instans-vps.sh.
set -euo pipefail

NAMA="${1:?Pakai: bash deploy/ke-vps.sh <instans> [cabang]}"
CABANG="${2:-dev-coba}"
VPS="${VPS:-deploy@31.97.108.145}"
KUNCI="${KUNCI:-$HOME/.ssh/alwafi_ed25519}"

echo "[$(date +%H:%M:%S)] Mengirim $CABANG ke instans $NAMA di $VPS"
# Heredoc berkutip: isinya dijalankan apa adanya di server; nama & cabang lewat variabel lingkungan.
ssh -i "$KUNCI" -o BatchMode=yes "$VPS" "NAMA='$NAMA' CABANG='$CABANG' bash -s" <<'EOF'
set -euo pipefail
umask 002
cd "/var/www/$NAMA"
SEBELUM=$(git rev-parse --short HEAD)
git fetch --quiet origin
# PENGAMAN HRD (14 Des 2026): modul HRD dikembangkan di cabang fitur/hrd yang membawa berkas penanda
# `.cabang-hrd` (dihapus saat HRD final digabung ke ERP). Kode bertanda itu HANYA boleh ke hrd_dev, dan
# hrd_dev HANYA menerima kode bertanda — supaya HRD setengah jadi tak pernah masuk dev-coba / produksi.
if git cat-file -e "origin/$CABANG:.cabang-hrd" 2>/dev/null; then
  [ "$NAMA" = hrd_dev ] || { echo "DITOLAK: $CABANG membawa kode HRD yang belum final (.cabang-hrd) — hanya boleh ke hrd_dev." >&2; exit 1; }
else
  [ "$NAMA" != hrd_dev ] || { echo "DITOLAK: hrd_dev hanya menerima cabang HRD (bertanda .cabang-hrd), bukan $CABANG." >&2; exit 1; }
fi
git reset --quiet --hard "origin/$CABANG"
# MODE PEMELIHARAAN selama rilis (12 Nov 2026): tanpa ini, permintaan yang datang saat tampilan & aset sedang
# dibangun ulang mendapat layar 500. Diturunkan SESUDAH kode baru masuk (halaman errors::503 ada di kode baru),
# dan SELALU dinaikkan lagi — juga bila langkah mana pun gagal — lewat trap, supaya aplikasi tak terkunci.
php artisan down --refresh=15 --retry=15 --render="errors::503" >/dev/null 2>&1 || true
trap 'php artisan up >/dev/null 2>&1 || true' EXIT
composer install --no-dev --optimize-autoloader --no-interaction --quiet
npm ci --no-audit --no-fund --loglevel=error >/dev/null
npm run build --silent >/dev/null 2>&1
php artisan migrate --force --no-interaction | grep -E "DONE|Nothing to migrate" || true
# Asisten Bantuan membaca artikel dari DATABASE — samakan dengan docs/bantuan-* tiap kirim (aturan 16 Des 2026).
# Gagal tak menghentikan rilis, hanya diberi peringatan.
php artisan bantuan:sinkron --no-interaction >/dev/null 2>&1 && echo "Asisten Bantuan: artikel disamakan." \
    || echo "PERINGATAN: sinkron artikel Asisten Bantuan gagal — periksa: php artisan bantuan:sinkron --uji"
php artisan optimize --no-interaction >/dev/null
php artisan up >/dev/null
echo "Server: $SEBELUM -> $(git log -1 --format='%h %s' | cut -c1-90)"
EOF
echo "[$(date +%H:%M:%S)] Selesai."
