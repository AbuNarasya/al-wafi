#!/usr/bin/env bash
# KIRIM HRD KE DEV — cabang fitur/hrd → instans hrd_dev (hrd.erp.al-wafi.sch.id). Dari PC, folder mana pun
# di repo ini (folder ERP maupun folder HRD):
#
#     bash deploy/ke-hrd.sh
#
# Urutannya: periksa folder kerja HRD bersih → push fitur/hrd (maju lurus, tak pernah dipaksa) →
# cadangkan DB hrd_dev → ke-vps.sh hrd_dev fitur/hrd → periksa /up. Padanannya dari tablet: Actions
# "Kirim ke HRD Dev". Jalur ERP ("Commit"/"Rilis") tak disentuh; ke-vps.sh menolak kode HRD ke instans lain.
set -euo pipefail

CABANG=fitur/hrd
VPS="${VPS:-deploy@31.97.108.145}"
KUNCI="${KUNCI:-$HOME/.ssh/alwafi_ed25519}"

catat() { echo "[$(date '+%H:%M:%S')] $*"; }
gagal() { echo "[$(date '+%H:%M:%S')] GAGAL: $*" >&2; exit 1; }

# Folder kerja yang memegang fitur/hrd (worktree HRD), di mana pun skrip ini dijalankan.
HRD_DIR="$(git worktree list --porcelain | awk -v ref="refs/heads/$CABANG" '
    /^worktree /{d=substr($0,10)} $0=="branch " ref {print d}')"
[ -n "$HRD_DIR" ] || gagal "Tak ada folder kerja yang memegang cabang $CABANG (git worktree list)."
cd "$HRD_DIR"

git cat-file -e HEAD:.cabang-hrd 2>/dev/null || gagal "$CABANG tak bertanda .cabang-hrd — ini bukan kode HRD."
if [ -n "$(git status --porcelain --untracked-files=no)" ]; then
    git status --short --untracked-files=no
    gagal "Ada perubahan di folder HRD yang belum di-commit. Commit dulu, baru kirim."
fi
catat "Mengirim $(git log -1 --format='%h %s' | cut -c1-90)"

git push -q origin "$CABANG" || gagal "Push $CABANG gagal (internet putus? atau GitHub punya commit yang belum ditarik)."
catat "Ter-push: $CABANG"

bash deploy/cadangan-rilis-vps.sh hrd_dev
bash deploy/ke-vps.sh hrd_dev "$CABANG"

# /up lewat server sendiri (pintu basic auth; sandinya dibaca di server, tak pernah tampil).
kode="$(ssh -i "$KUNCI" -o BatchMode=yes "$VPS" \
    'PW=$(sed -n "s/^Sandi   : //p" ~/kredensial-hrd_dev.txt); curl -s -o /dev/null -w "%{http_code}" -u "hrd:$PW" --resolve hrd.erp.al-wafi.sch.id:443:127.0.0.1 https://hrd.erp.al-wafi.sch.id/up' \
    || echo 000)"
[ "$kode" = 200 ] || gagal "hrd_dev /up membalas $kode — periksa /var/www/hrd_dev/storage/logs."
catat "Selesai: hrd_dev menjalankan $(git rev-parse --short HEAD)."
