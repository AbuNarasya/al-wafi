#!/bin/bash
# Pasang kunci baca SALDO DOMPET LEGACY (ISE) ke .env sebuah instans — dijalankan DI SERVER oleh pemilik kunci.
#   bash /var/www/erp_dev/deploy/pasang-kunci-dompet-ise.sh erp_dev
# Nilainya ditempel tersembunyi dan tak pernah dicetak. Kunci ISE lain (baca/ubah) tidak disentuh.
set -euo pipefail
INSTANS="${1:?Pakai: pasang-kunci-dompet-ise.sh <instans>}"
ENV="/var/www/$INSTANS/.env"
[ -f "$ENV" ] || { echo "Tidak ada $ENV"; exit 1; }
read -rsp "Tempel API key dompet Legacy (tidak tampil), lalu Enter: " K; echo
K="$(printf '%s' "$K" | tr -d '[:space:]')"
[[ "$K" =~ ^[A-Za-z0-9_-]{32,128}$ ]] || { echo "Bentuk kunci tidak dikenal (${#K} karakter), dibatalkan."; exit 1; }
umask 077
cp -p "$ENV" "$ENV.sebelum-kunci-dompet-$(date +%Y%m%d-%H%M%S)"
BARU="$(mktemp)"; trap 'rm -f "$BARU"' EXIT
grep -v '^ISE_KUNCI_DOMPET=' "$ENV" > "$BARU"
printf '\nISE_KUNCI_DOMPET=%s\n' "$K" >> "$BARU"
cat "$BARU" > "$ENV"
cd "/var/www/$INSTANS" && php artisan config:cache >/dev/null
echo "Selesai: kunci terpasang di $INSTANS (${#K} karakter)."
