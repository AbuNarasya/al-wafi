#!/usr/bin/env bash
# Cadangkan database SATU instans di VPS sesaat SEBELUM rilis (dari laptop atau GitHub Actions).
#   bash deploy/cadangan-rilis-vps.sh erp          # sebelum `bash deploy/ke-vps.sh erp main`
#   bash deploy/cadangan-rilis-vps.sh erp_dev      # uji coba alurnya
#
# Dump dibuat oleh user `deploy` memakai akun database instans itu sendiri (dibaca dari
# /var/www/<instans>/.env), jadi tak butuh sudo. Hasil: ~deploy/cadangan-rilis/<instans>-YYYYmmdd-HHMMSS.dump
# (format custom, dipulihkan dengan `pg_restore -d <db> --clean <berkas>`), diuji baca dengan
# pg_restore --list sebelum dianggap jadi; 20 terakhir per instans disimpan. Cadangan harian cron
# (cadangan-db-vps.sh, /var/backups/alwafi) tetap jalan terpisah.
set -euo pipefail

NAMA="${1:?Pakai: bash deploy/cadangan-rilis-vps.sh <instans>}"
VPS="${VPS:-deploy@31.97.108.145}"
KUNCI="${KUNCI:-$HOME/.ssh/alwafi_ed25519}"

echo "[$(date +%H:%M:%S)] Mencadangkan database instans $NAMA di $VPS"
ssh -i "$KUNCI" -o BatchMode=yes "$VPS" "NAMA='$NAMA' bash -s" <<'EOF'
set -euo pipefail
umask 077
ENV="/var/www/$NAMA/.env"
[ -r "$ENV" ] || { echo "Tak bisa membaca $ENV" >&2; exit 1; }
# Nilai terakhir KUNCI=… di .env, tanpa kutip pembungkus; kunci yang tak ada → kosong (bukan galat set -e).
baca() { { grep -E "^$1=" "$ENV" || true; } | tail -n 1 | cut -d= -f2- | sed -e 's/^"\(.*\)"$/\1/' -e "s/^'\(.*\)'$/\1/"; }
DB="$(baca DB_DATABASE)"
PENGGUNA="$(baca DB_USERNAME)"
HOST="$(baca DB_HOST)"
PORT="$(baca DB_PORT)"
export PGPASSWORD="$(baca DB_PASSWORD)"
[ -n "$DB" ] && [ -n "$PENGGUNA" ] || { echo "DB_DATABASE/DB_USERNAME kosong di $ENV" >&2; exit 1; }

DIR="$HOME/cadangan-rilis"
mkdir -p "$DIR"
BERKAS="$DIR/$NAMA-$(date +%Y%m%d-%H%M%S).dump"
trap 'rm -f "$BERKAS.tmp"' EXIT
pg_dump -Fc -h "${HOST:-127.0.0.1}" -p "${PORT:-5432}" -U "$PENGGUNA" "$DB" > "$BERKAS.tmp"
# Uji baca: dump yang tak bisa didaftar isinya tak dianggap cadangan.
pg_restore --list "$BERKAS.tmp" > /dev/null
mv "$BERKAS.tmp" "$BERKAS"
ls -1t "$DIR/$NAMA-"*.dump | tail -n +21 | xargs -r rm --
echo "Cadangan: $BERKAS ($(du -h "$BERKAS" | cut -f1))"
EOF
echo "[$(date +%H:%M:%S)] Cadangan selesai."
