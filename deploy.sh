#!/usr/bin/env bash
# Deploy the RetazCTF platform node (web app only) on Ubuntu/Debian. Safe to re-run:
# existing databases, accounts, passwords and installed package versions are left alone.
#
#   sudo ./deploy.sh
#
# Reads the .env at the repository root: apps/web/bootstrap/app.php loads it from there,
# not from apps/web/. It does not install Docker or the orchestrator (that is the lab node),
# never runs db:seed (the seeders create accounts with published passwords), and never runs
# config:cache (application code calls env() directly, which returns null once cached).
#
# Certificates: if /etc/caddy/cloudflare.env holds CLOUDFLARE_API_TOKEN, Caddy uses the DNS-01
# challenge through Cloudflare (token permissions: Zone:Read and DNS:Edit on this zone only).
# Create it before running, never inside the repository:
#   sudo install -m 600 /dev/null /etc/caddy/cloudflare.env && sudoedit /etc/caddy/cloudflare.env
# Without that file Caddy keeps its default HTTP-01/TLS-ALPN-01 challenges.
set -Eeuo pipefail
trap 'echo "GAGAL di baris $LINENO. Perbaiki lalu jalankan ulang." >&2' ERR

ROOT="$(cd "$(dirname "$(readlink -f "${BASH_SOURCE[0]}")")" && pwd)"
APP="$ROOT/apps/web"
ENV_FILE="$ROOT/.env"
WEB_USER=www-data
MARKER="# managed by retazctf deploy.sh"
CF_ENV=/etc/caddy/cloudflare.env
CF_MODULE=dns.providers.cloudflare

say()  { printf '\n==> %s\n' "$*"; }
warn() { printf 'PERINGATAN: %s\n' "$*" >&2; }
die()  { printf 'GALAT: %s\n' "$*" >&2; exit 1; }

# Value of KEY in a dotenv file (last wins), without surrounding quotes. Never sourced.
env_get() {
  local file="${2:-$ENV_FILE}" v
  [ -f "$file" ] || return 0
  v="$(grep -E "^$1=" "$file" | tail -n1 | cut -d= -f2- || true)"
  v="${v%$'\r'}"
  case "$v" in
    \"*\") v="${v:1:${#v}-2}" ;;
    \'*\') v="${v:1:${#v}-2}" ;;
  esac
  printf '%s' "$v"
}

env_set() {
  local tmp
  tmp="$(mktemp)"
  K="$1" V="$2" awk 'BEGIN { k = ENVIRON["K"]; v = ENVIRON["V"] }
    index($0, k "=") == 1 { if (!done) print k "=" v; done = 1; next }
    { print }
    END { if (!done) print k "=" v }' "$ENV_FILE" > "$tmp"
  cat "$tmp" > "$ENV_FILE"
  rm -f "$tmp"
}

# True when KEY is empty or still the public placeholder from .env.example.
env_unset() {
  local v
  v="$(env_get "$1")"
  [ -z "$v" ] || [ "$v" = "$(env_get "$1" "$ROOT/.env.example")" ]
}

# grep reads all input (no -q), so pipefail never sees a SIGPIPE from caddy.
has_cf_module() { "$1" list-modules 2>/dev/null | grep -x "$CF_MODULE" >/dev/null; }

# Replace the packaged binary with a build that includes the Cloudflare module, keeping the
# package's user and systemd unit. The diversion stops apt from overwriting it.
install_cloudflare_caddy() {
  local arch tmp
  arch="$(dpkg --print-architecture)"
  [[ "$arch" == amd64 || "$arch" == arm64 ]] || die "Arsitektur $arch belum didukung untuk unduhan Caddy."
  tmp="$(mktemp -d)"
  curl -fsSL --proto '=https' --max-time 300 -o "$tmp/caddy" \
    "https://caddyserver.com/api/download?os=linux&arch=$arch&p=github.com%2Fcaddy-dns%2Fcloudflare"
  chmod 755 "$tmp/caddy"
  has_cf_module "$tmp/caddy" || die "Biner Caddy yang diunduh tidak memuat modul $CF_MODULE."
  if [ -z "$(dpkg-divert --list /usr/bin/caddy)" ]; then
    dpkg-divert --divert /usr/bin/caddy.default --rename /usr/bin/caddy >/dev/null
  fi
  install -m 755 "$tmp/caddy" /usr/bin/caddy.custom
  rm -rf "$tmp"
  update-alternatives --install /usr/bin/caddy caddy /usr/bin/caddy.default 10 >/dev/null
  update-alternatives --install /usr/bin/caddy caddy /usr/bin/caddy.custom 50 >/dev/null
}

as_web() { runuser -u "$WEB_USER" -- "$@"; }
artisan() { (cd "$APP" && as_web php artisan "$@"); }

[ "$(id -u)" -eq 0 ] || die "Jalankan dengan sudo."
[ -f "$APP/artisan" ] || die "Letakkan deploy.sh di akar repositori."

say "Berkas .env"
if [ ! -f "$ENV_FILE" ]; then
  [ -f "$APP/.env" ] && [ ! -L "$APP/.env" ] || die "Buat $ENV_FILE lebih dulu (contoh: .env.example)."
  mv "$APP/.env" "$ENV_FILE"
  echo "apps/web/.env dipindahkan ke akar repositori."
fi
if [ -f "$APP/.env" ] && [ ! -L "$APP/.env" ]; then
  # Never guess which of two different files holds the real values.
  cmp -s "$APP/.env" "$ENV_FILE" \
    || die "Ada dua .env yang berbeda. Laravel hanya membaca $ENV_FILE. Gabungkan isinya ke sana, hapus apps/web/.env, lalu jalankan ulang."
  rm "$APP/.env"
fi
ln -sfn ../../.env "$APP/.env"

# Dotenv never overrides a variable that already exists, and runuser passes ours on to artisan.
for key in DB_CONNECTION DB_URL DB_HOST DB_PORT DB_SOCKET DB_DATABASE DB_USERNAME DB_PASSWORD APP_ENV; do
  if [ -n "${!key+x}" ]; then warn "Variabel $key dari shell diabaikan; nilai diambil dari .env."; unset "$key"; fi
done

[ "$(env_get DB_CONNECTION)" = "mysql" ] || die "DB_CONNECTION di $ENV_FILE harus mysql."
DB_NAME="$(env_get DB_DATABASE)"
DB_USER="$(env_get DB_USERNAME)"
DB_PASS="$(env_get DB_PASSWORD)"
APP_URL="$(env_get APP_URL)"
DOMAIN="$(printf '%s' "$APP_URL" | sed -E 's#^[a-z]+://##; s#[:/].*$##')"
[ -n "$DOMAIN" ] || die "APP_URL belum diisi."
[[ "$DOMAIN" =~ ^[A-Za-z0-9.-]+$ ]] || die "Domain pada APP_URL tidak valid."

# Never printed, and kept out of the project .env because www-data can read that one.
CF_TOKEN=""
if [ -e "$CF_ENV" ]; then
  CF_TOKEN="$(env_get CLOUDFLARE_API_TOKEN "$CF_ENV")"
  [[ "$CF_TOKEN" =~ ^[A-Za-z0-9_-]+$ ]] \
    || die "CLOUDFLARE_API_TOKEN di $CF_ENV kosong atau tidak valid. Perbaiki, atau hapus berkasnya untuk memakai HTTP-01."
  chown root:root "$CF_ENV"
  chmod 600 "$CF_ENV"
fi

say "Paket sistem"
for other in apache2 nginx; do
  ! systemctl is-active --quiet "$other" || die "$other sedang aktif dan memakai port web. Matikan dulu."
done
export DEBIAN_FRONTEND=noninteractive
apt-get update -qq
apt-get install -y -qq --no-upgrade php-fpm php-cli php-mysql php-mbstring php-xml php-curl php-zip \
  php-intl php-bcmath composer mariadb-server caddy cron curl git unzip openssl >/dev/null
PHP_VER="$(php -r 'echo PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION;')"
php -r 'exit(PHP_VERSION_ID >= 80200 ? 0 : 1);' || die "Butuh PHP 8.2 atau lebih baru, terpasang $PHP_VER."
php -m | grep -qx pdo_mysql || die "Ekstensi pdo_mysql tidak aktif."
# The web socket belongs to PHP-FPM, whose version can differ from the CLI one.
FPM_VER="$PHP_VER"
if [ ! -x "/usr/sbin/php-fpm$FPM_VER" ]; then
  FPM_VER="$(find /usr/sbin -maxdepth 1 -name 'php-fpm[0-9]*' | sed 's#.*/php-fpm##' | sort -V | tail -n1)"
  [ -n "$FPM_VER" ] || die "PHP-FPM tidak ditemukan."
  warn "PHP CLI $PHP_VER, tetapi PHP-FPM $FPM_VER. Situs web memakai $FPM_VER; periksa ekstensinya."
fi
dpkg --compare-versions "$FPM_VER" ge 8.2 || die "Butuh PHP-FPM 8.2 atau lebih baru, terpasang $FPM_VER."
systemctl enable --now mariadb "php$FPM_VER-fpm" >/dev/null 2>&1

say "Nilai produksi pada .env"
env_set APP_ENV production
env_set APP_DEBUG false
env_set COOKIE_SECURE true
env_set ALLOW_DEV_OAUTH_MOCK false
# Laravel's database driver would collide with the AuthService `sessions` table.
env_set SESSION_DRIVER cookie
if [[ "$APP_URL" == http://* ]]; then
  APP_URL="https://${APP_URL#http://}"
  env_set APP_URL "$APP_URL"
  echo "APP_URL diubah ke https (cookie sesi hanya dikirim lewat HTTPS)."
fi
env_set APP_BASE_URL "$APP_URL"
if env_unset APP_KEY; then env_set APP_KEY "base64:$(openssl rand -base64 32)"; echo "APP_KEY dibuat."; fi
# FLAG_HMAC_SECRET is deliberately absent: it belongs to the lab node only.
for key in SESSION_HMAC_SECRET IP_HASH_SECRET RESEARCH_PSEUDONYM_SECRET MFA_ENCRYPTION_KEY \
  ORCHESTRATOR_API_SECRET AUDIT_HMAC_KEY LAB_PROXY_HMAC_SECRET TELEMETRY_HMAC_SECRET DB_AUDIT_PASSWORD \
  BACKUP_ENCRYPTION_KEY; do
  if env_unset "$key"; then env_set "$key" "$(openssl rand -hex 32)"; echo "$key dibuat."; fi
done
[ -n "$(env_get DB_AUDIT_USERNAME)" ] || env_set DB_AUDIT_USERNAME retazctf_audit
AUDIT_USER="$(env_get DB_AUDIT_USERNAME)"
AUDIT_PASS="$(env_get DB_AUDIT_PASSWORD)"
chown root:"$WEB_USER" "$ENV_FILE"
chmod 640 "$ENV_FILE"

[[ "$(env_get ADMIN_LOGIN_PATH)" =~ ^[A-Za-z0-9_-]{8,64}$ ]] \
  || warn "ADMIN_LOGIN_PATH kosong atau tidak valid: halaman masuk admin tidak akan tersedia."

say "Basis data MariaDB"
for name in "$DB_NAME" "$DB_USER" "$AUDIT_USER"; do
  [[ "$name" =~ ^[A-Za-z0-9_]+$ ]] || die "Nama basis data dan pengguna hanya boleh huruf, angka, dan garis bawah."
done
[ "$DB_USER" != "root" ] || die "Pakai pengguna khusus, bukan root."
[ "$DB_USER" != "$AUDIT_USER" ] || die "Akun audit harus berbeda dari akun aplikasi."
DB_HOST="$(env_get DB_HOST)"
DB_PORT="$(env_get DB_PORT)"
# can_login USER PASSWORD [DATABASE]
can_login() {
  MYSQL_PWD="$2" mariadb -h "${DB_HOST:-127.0.0.1}" -P "${DB_PORT:-3306}" -u "$1" \
    -e 'SELECT 1' "${@:3}" >/dev/null 2>&1
}
for pass in "$DB_PASS" "$AUDIT_PASS"; do
  [ -n "$pass" ] || die "Kata sandi basis data kosong."
  [[ "$pass" != *\'* && "$pass" != *\\* ]] || die "Kata sandi basis data tidak boleh memuat ' atau \\."
done
[ "${#DB_PASS}" -ge 16 ] || warn "DB_PASSWORD terlalu pendek. Ganti dengan 'openssl rand -hex 24' lalu jalankan ulang."
# Never ALTER an existing account: a password that already works must keep working.
# SQL goes through stdin so passwords never appear in the process list.
if can_login "$DB_USER" "$DB_PASS" "$DB_NAME"; then
  echo "Basis data dan akun aplikasi sudah ada, tidak diubah."
else
  mariadb <<SQL
CREATE DATABASE IF NOT EXISTS \`$DB_NAME\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS '$DB_USER'@'localhost' IDENTIFIED BY '$DB_PASS';
GRANT ALL PRIVILEGES ON \`$DB_NAME\`.* TO '$DB_USER'@'localhost';
SQL
  can_login "$DB_USER" "$DB_PASS" "$DB_NAME" \
    || die "Akun $DB_USER tidak bisa masuk dengan DB_PASSWORD di .env. Samakan nilainya; akun tidak diubah."
fi
mariadb <<SQL
CREATE USER IF NOT EXISTS '$AUDIT_USER'@'localhost' IDENTIFIED BY '$AUDIT_PASS';
SQL
can_login "$AUDIT_USER" "$AUDIT_PASS" \
  || die "Akun $AUDIT_USER sudah ada dengan kata sandi lain. Isi DB_AUDIT_PASSWORD di .env dengan yang benar; akun tidak diubah."

say "Pencadangan harian"
BACKUP_DIR=/var/backups/retazctf
BACKUP_BIN=/usr/local/sbin/retazctf-backup
install -d -m 700 "$BACKUP_DIR"
# scripts/backup-db.sh reads only the environment, so a root-only wrapper loads it from .env.
# The crontab therefore holds no secret.
{
  printf '#!/usr/bin/env bash\n%s\nset -euo pipefail\n' "$MARKER"
  printf 'ENV_FILE=%q\nROOT=%q\nexport BACKUP_DIR=%q\n' "$ENV_FILE" "$ROOT" "$BACKUP_DIR"
  declare -f env_get
  cat <<'WRAPPER'
for key in BACKUP_ENCRYPTION_KEY DB_HOST DB_PORT DB_DATABASE DB_USERNAME DB_PASSWORD; do
  export "$key=$(env_get "$key")"
done
exec bash "$ROOT/scripts/backup-db.sh"
WRAPPER
} > "$BACKUP_BIN"
chmod 700 "$BACKUP_BIN"
# One backup now: proves the job works and protects existing data before migrating.
"$BACKUP_BIN"

say "Dependensi PHP"
mkdir -p "$APP"/storage/framework/{cache/data,sessions,views} "$APP/storage/logs" "$APP/bootstrap/cache"
rm -f "$APP"/bootstrap/cache/config.php "$APP"/bootstrap/cache/routes-*.php
COMPOSER_ALLOW_SUPERUSER=1 composer install --working-dir="$APP" --no-dev --optimize-autoloader \
  --no-interaction --no-progress
chown -R "$WEB_USER:$WEB_USER" "$APP/storage" "$APP/bootstrap/cache"
as_web test -r "$APP/public/index.php" && as_web test -r "$ENV_FILE" \
  || die "$WEB_USER tidak bisa membaca proyek. Pindahkan ke /var/www (jangan di /root)."

say "Migrasi"
# Standard Laravel migrator over database/migrations; those files load apps/web/migrations/*.sql.
artisan config:clear
# Ask Laravel what it will really use before touching any database.
ACTIVE="$(artisan config:show database.default)"
[[ "$ACTIVE" =~ [[:space:]]mysql[[:space:]]*$ ]] \
  || die "Laravel tidak memakai mysql: $ACTIVE. Periksa $ENV_FILE dan variabel lingkungan server."
artisan migrate --force
mariadb <<SQL
GRANT SELECT, INSERT ON \`$DB_NAME\`.admin_audit TO '$AUDIT_USER'@'localhost';
SQL
# The audit writer locks the last row; confirm the restricted account is allowed to.
MYSQL_PWD="$AUDIT_PASS" mariadb -u "$AUDIT_USER" "$DB_NAME" \
  -e 'START TRANSACTION; SELECT id FROM admin_audit ORDER BY id DESC LIMIT 1 FOR UPDATE; COMMIT;' >/dev/null \
  || die "Akun audit tidak bisa mengunci baris admin_audit. Laporkan galat di atas."

say "Tantangan dan cache"
artisan kancil:validate-challenges
artisan kancil:sync-challenges
artisan route:cache
artisan view:cache

say "Penjadwal"
cat > /etc/cron.d/retazctf <<CRON
$MARKER
* * * * * $WEB_USER cd "$APP" && php artisan schedule:run >/dev/null 2>&1
0 2 * * * root $BACKUP_BIN >>/var/log/retazctf-backup.log 2>&1
CRON
chmod 644 /etc/cron.d/retazctf
systemctl enable --now cron >/dev/null 2>&1

say "Web server (Caddy)"
TLS_BLOCK=""
if [ -n "$CF_TOKEN" ]; then
  if has_cf_module caddy; then
    echo "Modul $CF_MODULE sudah ada."
  else
    echo "Memasang Caddy dengan modul $CF_MODULE."
    install_cloudflare_caddy
  fi
  install -d -m 755 /etc/systemd/system/caddy.service.d
  printf '%s\n[Service]\nEnvironmentFile=-%s\n' "$MARKER" "$CF_ENV" \
    > /etc/systemd/system/caddy.service.d/retazctf-cloudflare.conf
  systemctl daemon-reload
  TLS_BLOCK=$'\ttls {\n\t\tdns cloudflare {env.CLOUDFLARE_API_TOKEN}\n\t\tresolvers 1.1.1.1\n\t}\n\n'
fi
CADDYFILE=/etc/caddy/Caddyfile
if [ ! -f "$CADDYFILE" ] || grep -qF "$MARKER" "$CADDYFILE" || grep -qF '/usr/share/caddy' "$CADDYFILE"; then
  [ ! -f "$CADDYFILE" ] || grep -qF "$MARKER" "$CADDYFILE" || cp "$CADDYFILE" "$CADDYFILE.bak"
  SITES="$DOMAIN"
  ADMIN="$(env_get ADMIN_DOMAIN)"
  if [[ "$ADMIN" == *".$DOMAIN" && "$ADMIN" =~ ^[A-Za-z0-9.-]+$ ]]; then SITES="$DOMAIN, $ADMIN"; fi
  NEW_CADDYFILE="$(mktemp)"
  # Headers are limited to real files: PHP responses already get them from SecurityHeaders,
  # and setting them twice would send duplicates. Values mirror that middleware.
  cat > "$NEW_CADDYFILE" <<CADDY
$MARKER
$SITES {
${TLS_BLOCK}	root * "$APP/public"
	encode gzip

	@static {
		file
		not path *.php */
	}
	header @static {
		Strict-Transport-Security "max-age=31536000; includeSubDomains"
		X-Content-Type-Options "nosniff"
		X-Frame-Options "DENY"
		Referrer-Policy "strict-origin-when-cross-origin"
		Permissions-Policy "camera=(), microphone=(), geolocation=(), payment=(), usb=()"
	}

	php_fastcgi unix//run/php/php$FPM_VER-fpm.sock
	file_server
}
CADDY
  # The jagain.id WAF is a separate site on the same VPS. Keep its block when it is installed,
  # otherwise rewriting this file would take it offline. Skipped where /var/www/jagain is absent.
  JAGAIN_ROOT="${JAGAIN_ROOT:-/var/www/jagain/public}"
  if [ -d "$JAGAIN_ROOT" ]; then
    cat >> "$NEW_CADDYFILE" <<CADDY

jagain.$DOMAIN {
	root * $JAGAIN_ROOT
	encode zstd gzip
	php_fastcgi unix//run/php/php$FPM_VER-fpm.sock
	header {
		Strict-Transport-Security "max-age=31536000"
		X-Content-Type-Options "nosniff"
		X-Frame-Options "DENY"
		Referrer-Policy "strict-origin-when-cross-origin"
		Permissions-Policy "camera=(), microphone=(), geolocation=(), payment=(), usb=()"
	}
	file_server
}
CADDY
  fi
  # Public front doors of the lab node (Lab Proxy and Kotak Serang proxy). They are reached through
  # the SSH tunnel on 127.0.0.1 and only emitted when the matching domain is set in the platform .env,
  # so a deploy without a lab node leaves the Caddyfile as it was. Each lives on its own origin.
  for pair in "LAB_PROXY_DOMAIN:4200" "KOTAK_PROXY_DOMAIN:4300"; do
    LAB_SITE="$(env_get "${pair%%:*}")"
    if [[ "$LAB_SITE" == *".$DOMAIN" && "$LAB_SITE" =~ ^[A-Za-z0-9.-]+$ ]]; then
      cat >> "$NEW_CADDYFILE" <<CADDY

$LAB_SITE {
	reverse_proxy 127.0.0.1:${pair##*:}
}
CADDY
    fi
  done
  # Validate before replacing, so a bad file never overwrites a working one.
  # The module echoes a malformed token in its error message, so redact before printing.
  if ! VALIDATION="$(CLOUDFLARE_API_TOKEN="$CF_TOKEN" caddy validate --config "$NEW_CADDYFILE" \
    --adapter caddyfile 2>&1)"; then
    [ -z "$CF_TOKEN" ] || VALIDATION="${VALIDATION//"$CF_TOKEN"/[disembunyikan]}"
    printf '%s\n' "$VALIDATION" >&2
    die "Caddyfile baru tidak lolos validasi. $CADDYFILE tidak diubah."
  fi
  install -m 644 "$NEW_CADDYFILE" "$CADDYFILE"
  rm -f "$NEW_CADDYFILE"
else
  warn "$CADDYFILE sudah diubah manual, tidak ditimpa. Header berkas statis belum dipasang."
  if [ -n "$CF_TOKEN" ] && ! grep -qF 'dns cloudflare' "$CADDYFILE"; then
    warn "Blok tls DNS-01 Cloudflare belum ada di $CADDYFILE. Tambahkan sendiri."
  fi
fi
usermod -aG "$WEB_USER" caddy

say "Restart layanan"
systemctl restart "php$FPM_VER-fpm"
systemctl enable caddy >/dev/null 2>&1
systemctl restart caddy

say "Pemeriksaan"
# A first DNS-01 issuance has to wait for DNS propagation, so allow it a few minutes.
TRIES=1
[ -z "$CF_TOKEN" ] || TRIES=18
for ((i = 1; i <= TRIES; i++)); do
  CODE="$(curl -sS -o /dev/null -w '%{http_code}' --max-time 20 --resolve "$DOMAIN:443:127.0.0.1" "https://$DOMAIN/up" || true)"
  if [ "$CODE" = "200" ] || [ "$i" -eq "$TRIES" ]; then break; fi
  sleep 10
done
if [ "$CODE" = "200" ]; then
  # Each header must arrive exactly once, from Caddy for files and from Laravel for pages.
  for path in /brand/favicon-32x32.png /; do
    COUNT="$(curl -sS -D - -o /dev/null --max-time 20 --resolve "$DOMAIN:443:127.0.0.1" "https://$DOMAIN$path" \
      | grep -ci '^x-frame-options:' || true)"
    [ "$COUNT" = 1 ] || warn "$path mengirim X-Frame-Options $COUNT kali, seharusnya 1."
  done
  echo "Selesai. Buka https://$DOMAIN"
else
  warn "https://$DOMAIN/up belum menjawab 200 (hasil: ${CODE:-tidak ada})."
  warn "Pastikan DNS $DOMAIN mengarah ke server ini dan port 80/443 terbuka."
  [ -z "$CF_TOKEN" ] || warn "Untuk DNS-01, periksa juga izin token Cloudflare dan status zona."
  warn "Log: journalctl -u caddy -n 50 ; $APP/storage/logs/laravel.log"
  exit 1
fi
