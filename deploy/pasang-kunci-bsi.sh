#!/bin/bash
# Pasang kunci Maja (VA BSI host-to-host) ke .env sebuah instans — dijalankan DI SERVER oleh pemilik kunci.
#   bash /var/www/erp_dev/deploy/pasang-kunci-bsi.sh erp_dev              (sandbox)
#   bash /var/www/erp/deploy/pasang-kunci-bsi.sh erp produksi
# Nilai rahasia diketik/ditempel tersembunyi dan tak pernah dicetak. Baris MAJA_* lama diganti.
set -euo pipefail
INSTANS="${1:?Pakai: pasang-kunci-bsi.sh <instans> [produksi]}"
ENV="/var/www/$INSTANS/.env"
[ -f "$ENV" ] || { echo "Tidak ada $ENV"; exit 1; }
if [ "${2:-}" = "produksi" ]; then
    PROD=true; TOKEN_URL="https://account.makaramas.com/auth/realms/bpi/protocol/openid-connect/token"; URL_BAWAAN=""
else
    PROD=false; TOKEN_URL="https://account.makaramas.com/auth/realms/bpi-dev/protocol/openid-connect/token"; URL_BAWAAN="https://billing-bpi-dev.maja.id"
fi
read -rp "Alamat API billing [${URL_BAWAAN:-wajib, tanyakan ke Maja}]: " URL; URL="${URL:-$URL_BAWAAN}"
read -rp "Cara token: client_credentials atau password [client_credentials]: " GRANT; GRANT="${GRANT:-client_credentials}"
read -rp "Client ID: " CID
read -rsp "Client Secret (tidak tampil): " CS; echo
USR=""; PWD_MAJA=""
if [ "$GRANT" = "password" ]; then
    read -rp "Username: " USR
    read -rsp "Password (tidak tampil): " PWD_MAJA; echo
fi
[[ "$URL" == https://* ]] && [ -n "$CID" ] && [ -n "$CS" ] || { echo "Belum lengkap, dibatalkan."; exit 1; }
[ "$GRANT" = "client_credentials" ] || { [ "$GRANT" = "password" ] && [ -n "$USR" ] && [ -n "$PWD_MAJA" ]; } || { echo "Cara token / username / password belum benar, dibatalkan."; exit 1; }
# Kutip tunggal dotenv: isi apa adanya, jadi tanda kutip tunggal di dalam nilai tak bisa dipakai.
case "$CID$CS$USR$PWD_MAJA" in *"'"*) echo "Nilai mengandung tanda kutip tunggal, pasang manual."; exit 1;; esac
umask 077
cp -p "$ENV" "$ENV.sebelum-bsi-$(date +%Y%m%d-%H%M%S)"
BARU="$(mktemp)"; trap 'rm -f "$BARU"' EXIT
grep -v -E '^MAJA_' "$ENV" > "$BARU"
printf "\nMAJA_CLIENT_ID='%s'\nMAJA_CLIENT_SECRET='%s'\nMAJA_GRANT=%s\nMAJA_USERNAME='%s'\nMAJA_PASSWORD='%s'\nMAJA_URL=%s\nMAJA_TOKEN_URL=%s\nMAJA_PRODUCTION=%s\n" \
    "$CID" "$CS" "$GRANT" "$USR" "$PWD_MAJA" "$URL" "$TOKEN_URL" "$PROD" >> "$BARU"
cat "$BARU" > "$ENV"
# Kembalikan umask: config.php hasil cache harus terbaca php-fpm (www-data). Dengan 077 seluruh situs membalas 500
# (terjadi di ERP produksi 30 Des 2026).
umask 002
cd "/var/www/$INSTANS" && php artisan config:cache >/dev/null && php artisan cache:forget maja:token >/dev/null
echo "Selesai: kunci Maja terpasang di $INSTANS (produksi=$PROD). Panjang Client Secret: ${#CS} karakter."
