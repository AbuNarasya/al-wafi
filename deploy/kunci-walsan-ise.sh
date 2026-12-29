#!/bin/bash
# Kunci API data wali santri untuk ISE (docs/integrasi-ise-walsan.md) — dijalankan DI SERVER.
#   bash /var/www/erp/deploy/kunci-walsan-ise.sh erp buat 203.0.113.10    (boleh beberapa IP, dipisah koma)
#   bash /var/www/erp/deploy/kunci-walsan-ise.sh erp cabut
# Kunci dibuat acak di server ini dan dicetak SEKALI. "buat" lagi = kunci lama langsung tak berlaku.
set -euo pipefail
PAKAI="Pakai: kunci-walsan-ise.sh <instans> buat [IP,IP] | cabut"
INSTANS="${1:?$PAKAI}"; AKSI="${2:?$PAKAI}"; IP="${3:-}"
DIR="${DIR_WWW:-/var/www}/$INSTANS"; ENV="$DIR/.env"
[ -f "$ENV" ] || { echo "Tidak ada $ENV"; exit 1; }
case "$AKSI" in buat|cabut) ;; *) echo "$PAKAI"; exit 1;; esac
[[ "$IP" =~ ^[0-9a-fA-F.:,]*$ ]] || { echo "Alamat IP tidak sah (tanpa spasi, pisahkan dengan koma)."; exit 1; }
KUNCI=""
[ "$AKSI" = cabut ] || KUNCI="$(php -r 'echo bin2hex(random_bytes(32));')"

umask 077
cp -p "$ENV" "$ENV.sebelum-walsan-$(date +%Y%m%d-%H%M%S)"
BARU="$(mktemp)"; trap 'rm -f "$BARU"' EXIT
grep -v -E '^ISE_(KUNCI|IP)_WALSAN=' "$ENV" > "$BARU"
[ "$AKSI" = cabut ] || printf '\nISE_KUNCI_WALSAN=%s\nISE_IP_WALSAN=%s\n' "$KUNCI" "$IP" >> "$BARU"
cat "$BARU" > "$ENV"
umask 002
cd "$DIR" && php artisan config:cache > /dev/null

if [ "$AKSI" = cabut ]; then
    echo "Selesai: API walsan di $INSTANS dimatikan."
else
    echo "Kunci walsan $INSTANS (tampil sekali, salin sekarang):"
    echo "$KUNCI"
    [ -n "$IP" ] && echo "Hanya diterima dari: $IP" \
        || echo "PERHATIAN: tanpa batas IP — siapa pun yang memegang kunci bisa membaca. Ulangi dengan IP server ISE bila sudah tahu."
fi
