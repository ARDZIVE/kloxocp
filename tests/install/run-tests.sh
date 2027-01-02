#!/bin/bash
# Ubuntu panel schema + Hiawatha installer invariants. php-cli only. Safe locally.
set -u
HERE="$(cd "$(dirname "$0")" && pwd)"
ROOT="$(cd "$HERE/../.." && pwd)"
INITDB=(php "$ROOT/kloxo/bin/install/init-panel-db")
HIA="$ROOT/kloxo/bin/install/install-hiawatha"
T="$(mktemp -d "${TMPDIR:-/tmp}/kloxo-install.XXXXXX")"
PASS=0; FAIL=0
ok()   { PASS=$((PASS+1)); printf '  ok   %s\n' "$1"; }
bad()  { FAIL=$((FAIL+1)); printf '  FAIL %s\n' "$1"; [ -n "${2:-}" ] && printf '       %s\n' "$2"; }
check(){ local d="$1"; shift; if "$@" >/dev/null 2>&1; then ok "$d"; else bad "$d" "command failed: $*"; fi; }
fails(){ local d="$1"; shift; if "$@" >/dev/null 2>&1; then bad "$d" "expected failure: $*"; else ok "$d"; fi; }
cleanup() { rm -rf "$T"; }
trap cleanup EXIT

echo "== lint and help"
check "php -l init-panel-db" php -l "$ROOT/kloxo/bin/install/init-panel-db"
check "php -l create.php" php -l "$ROOT/kloxo/bin/install/create.php"
check "php -l initlib.php" php -l "$ROOT/kloxo/httpdocs/lib/html/initlib.php"
check "init-panel-db --help" "${INITDB[@]}" --help
check "init-panel-db --version" "${INITDB[@]}" --version
check "php -l kloxo_sqlite.php" php -l "$ROOT/kloxo/httpdocs/lib/php/kloxo_sqlite.php"
helpdb="$("${INITDB[@]}" --help)"
echo "$helpdb" | grep -q 'panel.sqlite' && ok "init-panel-db help names panel.sqlite" || bad "init-panel-db help names panel.sqlite"
echo "$helpdb" | grep -q -- '--sqlite-only' && ok "init-panel-db help names --sqlite-only" || bad "init-panel-db help names --sqlite-only"
check "install-hiawatha --help" bash "$HIA" --help
check "install-hiawatha --dry-run" bash "$HIA" --dry-run --root="$ROOT/kloxo"
fails "init-panel-db root with .. rejected" "${INITDB[@]}" --root="$ROOT/kloxo/../kloxo" --print-schema-stats
fails "init-panel-db short admin password" "${INITDB[@]}" --root="$ROOT/kloxo" --admin-password=short

echo "== schema stats (no MariaDB)"
stats="$("${INITDB[@]}" --print-schema-stats --root="$ROOT/kloxo")"
echo "$stats" | grep -q '"has_client": true' && ok "schema has client" || bad "schema has client" "$stats"
echo "$stats" | grep -q '"has_general": true' && ok "schema has general" || bad "schema has general"
echo "$stats" | grep -q '"has_web": true' && ok "schema has web" || bad "schema has web"
echo "$stats" | grep -q '"has_domain": true' && ok "schema has domain" || bad "schema has domain"
echo "$stats" | grep -q '"has_pserver": true' && ok "schema has pserver" || bad "schema has pserver"
echo "$stats" | grep -q '"missing_required": \[\]' && ok "no missing required tables" || bad "no missing required tables" "$stats"

echo "== source invariants (the live-server failures)"
if grep -E 'mysql .*< .*&' "$ROOT/kloxo/httpdocs/lib/php/lxlib.php"; then
  bad "create_database no longer backgrounds mysql"
else
  ok "create_database no longer backgrounds mysql"
fi
if sed -n '/^function create_database(/,/^function update_database(/p' "$ROOT/kloxo/httpdocs/lib/php/lxlib.php" | grep -q 'slave_get_db_pass('; then
  bad "create_database no longer uses slave_get_db_pass"
else
  ok "create_database no longer uses slave_get_db_pass"
fi
if grep -n 'function create_mysql_db' -A 60 "$ROOT/kloxo/httpdocs/lib/html/initlib.php" | grep -qi 'identified by'; then
  # CREATE USER ... IDENTIFIED BY ? is required; GRANT ... IDENTIFIED BY is not.
  if grep -n 'function create_mysql_db' -A 60 "$ROOT/kloxo/httpdocs/lib/html/initlib.php" | grep -qi 'grant all.*identified by'; then
    bad "create_mysql_db no GRANT IDENTIFIED BY"
  else
    ok "create_mysql_db no GRANT IDENTIFIED BY"
  fi
else
  ok "create_mysql_db no GRANT IDENTIFIED BY"
fi
if grep -E '^[[:space:]]*MinTLSversion[[:space:]]*=' "$ROOT/kloxo/init/hiawatha.conf.base"; then
  bad "hiawatha.conf.base has no MinTLSversion (removed in Hiawatha 11)"
else
  ok "hiawatha.conf.base has no MinTLSversion (removed in Hiawatha 11)"
fi
if grep -q '^CGIhandler' "$ROOT/kloxo/init/hiawatha.conf.base"; then
  bad "hiawatha.conf.base has no CGIhandler (php-cgi missing on Ubuntu)"
else
  ok "hiawatha.conf.base has no CGIhandler (php-cgi missing on Ubuntu)"
fi
if grep -q 'changeport.php' "$ROOT/kloxo/init/kloxo-web.service"; then
  bad "kloxo-web.service does not call changeport.php (needs a live DB)"
else
  ok "kloxo-web.service does not call changeport.php (needs a live DB)"
fi
if grep -q 'HIAWATHA_VERSION="12.4"' "$HIA"; then
  ok "install-hiawatha pins 12.4"
else
  bad "install-hiawatha pins 12.4"
fi
if grep -q 'c80f87b5f9f04520b57af96ac52905198f96de38c3b7d988abc0f758cdd46d2e' "$HIA"; then
  ok "install-hiawatha pins sha256"
else
  bad "install-hiawatha pins sha256"
fi
if grep -q "web'] = \"nginx\"" "$ROOT/kloxo/httpdocs/lib/html/linuxlib.php"; then
  ok "default slave driver web=nginx"
else
  bad "default slave driver web=nginx"
fi
if grep -q '/usr/lib/systemd/system' "$ROOT/kloxo/httpdocs/lib/html/linuxlib.php"; then
  bad "os_create_program_service uses /etc/systemd/system"
else
  ok "os_create_program_service uses /etc/systemd/system"
fi
if grep -q 'init-panel-db' "$ROOT/install.sh"; then
  ok "install.sh calls init-panel-db"
else
  bad "install.sh calls init-panel-db"
fi
# Cache-busted one-liner (GitHub raw CDN); must match across README / get / install.sh.
ONELINER_MARK='Cache-Control: no-cache'
ONELINER_URL='raw.githubusercontent.com/ARDZIVE/kloxocp/main/get'
if grep -Fq "$ONELINER_MARK" "$ROOT/README.md" && grep -Fq "$ONELINER_URL" "$ROOT/README.md" \
  && grep -Fq 'date +%s' "$ROOT/README.md" \
  && grep -Fq "$ONELINER_MARK" "$ROOT/install.sh" && grep -Fq "$ONELINER_URL" "$ROOT/install.sh" \
  && grep -Fq "$ONELINER_MARK" "$ROOT/get" && grep -Fq "$ONELINER_URL" "$ROOT/get" \
  && grep -q 'nocache=' "$ROOT/get"; then
  ok "README, install.sh and get share the cache-busted one-liner"
else
  bad "README, install.sh and get share the cache-busted one-liner"
fi
if [[ -f "$ROOT/get" ]] \
  && grep -q 'KLOXO_GET_URL' "$ROOT/get" \
  && grep -q 'exec bash "$KLOXO_GET_TMP"' "$ROOT/get" \
  && grep -q 'apt-get.*</dev/null' "$ROOT/get" \
  && grep -q 'exec </dev/null' "$ROOT/install.sh" \
  && grep -q 'print_banner' "$ROOT/install.sh" \
  && grep -q 'ensure_usable_hostname' "$ROOT/install.sh" \
  && grep -q 'step "' "$ROOT/install.sh" \
  && ! grep -q 'github.com/ARDZIVE/kloxocp/raw/' "$ROOT/README.md" \
  && ! grep -q 'github.com/ARDZIVE/kloxocp/raw/' "$ROOT/install.sh"; then
  ok "get bootstrap fetches install.sh; install is pipe-safe with progress steps"
else
  bad "get bootstrap fetches install.sh; install is pipe-safe with progress steps"
fi
check "get bash -n" bash -n "$ROOT/get"
check "install.sh bash -n" bash -n "$ROOT/install.sh"
if grep -q 'Dpkg::Progress-Fancy "1"' "$ROOT/install.sh" \
  && grep -q 'progress_begin' "$ROOT/install.sh" \
  && grep -q 'progress_stop' "$ROOT/install.sh"; then
  ok "install.sh draws a bottom progress percentage on a terminal"
else
  bad "install.sh draws a bottom progress percentage on a terminal"
fi
barfn="$(mktemp)"
awk '/^progress_bar\(\) \{/{f=1} f{print} f&&/^\}/{exit}' "$ROOT/install.sh" > "$barfn"
bar3="$(bash -c 'source "$1"; progress_bar 3 80' _ "$barfn")"
bar100="$(bash -c 'source "$1"; progress_bar 100 80' _ "$barfn")"
rm -f "$barfn"
if [[ "$bar3" == 'Progress: [  3%] ['*']' && "$bar3" == *'#'* && "$bar100" == 'Progress: [100%] ['*'#'*']' ]]; then
  ok "install progress bar shows the apt-style percentage and hashes"
else
  bad "install progress bar shows the apt-style percentage and hashes" "$bar3 | $bar100"
fi
if grep -q 'mkdir -p /home/kloxo/httpd/cp /home/kloxo/client/admin/__backup /home/kloxo/php-upload' "$ROOT/install.sh"; then
  ok "install.sh seeds admin Backup File Manager __backup"
else
  bad "install.sh seeds admin Backup File Manager __backup"
fi
if grep -q 'bin/mail/kloxo-mail' "$ROOT/install.sh" \
  && grep -q '/usr/local/sbin/kloxo-mail' "$ROOT/install.sh" \
  && grep -q 'bin/mail/kloxo-mail' "$ROOT/kloxo/bin/kloxocp"; then
  ok "install/upcp put kloxo-mail on PATH via /usr/local/sbin"
else
  bad "install/upcp put kloxo-mail on PATH via /usr/local/sbin"
fi
if grep -q 'repair_apt_cache' "$ROOT/install.sh" \
  && grep -q 'apt_update' "$ROOT/install.sh" \
  && grep -q 'srcpkgcache.bin' "$ROOT/install.sh" \
  && grep -q 'package cache file is corrupted' "$ROOT/install.sh" \
  && grep -q 'srcpkgcache.bin' "$ROOT/get"; then
  ok "install.sh/get repair a corrupted apt package cache"
else
  bad "install.sh/get repair a corrupted apt package cache"
fi
if grep -q 'pause_background_apt' "$ROOT/install.sh" \
  && grep -q 'resume_background_apt' "$ROOT/install.sh" \
  && grep -q 'unattended-upgrades' "$ROOT/install.sh" \
  && grep -q 'NEEDRESTART_SUSPEND' "$ROOT/install.sh" \
  && grep -q 'apt_lock_holder' "$ROOT/install.sh" \
  && grep -q 'mask --runtime unattended-upgrades.service' "$ROOT/install.sh"; then
  ok "install.sh pauses unattended-upgrades and suppresses needrestart during apt"
else
  bad "install.sh pauses unattended-upgrades and suppresses needrestart during apt"
fi
if grep -q 'etc/slavedb' "$ROOT/install.sh" \
  && grep -q 'chown -R lxlabs:lxlabs "$ROOT/etc/slavedb"' "$ROOT/install.sh"; then
  ok "install.sh makes etc/slavedb writable by panel FPM (lxlabs)"
else
  bad "install.sh makes etc/slavedb writable by panel FPM (lxlabs)"
fi
if grep -q 'pure-ftpd redis-server iproute2 ufw imagemagick' "$ROOT/install.sh" \
  && grep -q 'fail2ban python3-systemd nftables logwatch certbot' "$ROOT/install.sh" \
  && grep -q 'PROFILE="full"' "$ROOT/install.sh" \
  && grep -q 'WITH_MAIL=1' "$ROOT/install.sh" \
  && grep -q 'ensure_ubuntu_universe' "$ROOT/install.sh" \
  && grep -q 'enable --now redis-server' "$ROOT/install.sh" \
  && grep -q 'enable --now pure-ftpd' "$ROOT/install.sh" \
  && grep -q 'enable --now nginx mariadb' "$ROOT/install.sh" \
  && grep -q 'Default SQL is MariaDB' "$ROOT/install.sh" \
  && ! grep -E 'apt-get install -y.*(bogofilter|spamassassin)' "$ROOT/install.sh" \
  && ! grep -E '(^|[[:space:]])sqlite3([[:space:]]|$)' "$ROOT/install.sh"; then
  ok "install.sh defaults to full; packages pure-ftpd/redis/imagemagick/certbot; MariaDB default SQL"
else
  bad "install.sh defaults to full; packages pure-ftpd/redis/imagemagick/certbot; MariaDB default SQL"
fi
if grep -q 'function hasImageMagick' "$ROOT/kloxo/httpdocs/driver/pserver/ffile__commonlib.php" \
  && ! grep -q 'rpm.*-q.*ImageMagick\|"rpm", "-q", "ImageMagick"' "$ROOT/kloxo/httpdocs/driver/pserver/ffile__commonlib.php" \
  && grep -q 'apt install imagemagick' "$ROOT/kloxo/httpdocs/lang/en-us/messagelib.php"; then
  ok "File Manager ImageMagick check is Ubuntu-safe (not rpm -q)"
else
  bad "File Manager ImageMagick check is Ubuntu-safe (not rpm -q)"
fi
if grep -q 'print_access_box' "$ROOT/install.sh" && grep -q 'Username' "$ROOT/install.sh"   && grep -qi 'first login' "$ROOT/install.sh" && grep -q 'Mail Setup' "$ROOT/install.sh"; then
  ok "installer prints a login access box"
else
  bad "installer prints a login access box"
fi
if grep -q 'install-hiawatha' "$ROOT/install.sh"; then
  ok "install.sh calls install-hiawatha"
else
  bad "install.sh calls install-hiawatha"
fi
hia_line="$(grep -n 'install-hiawatha' "$ROOT/install.sh" | head -n1 | cut -d: -f1)"
db_line="$(grep -n 'init-panel-db' "$ROOT/install.sh" | grep -v 'chmod' | tail -n1 | cut -d: -f1)"
if [[ -n "$hia_line" && -n "$db_line" && "$hia_line" -lt "$db_line" ]]; then
  ok "install.sh builds Hiawatha before the panel schema"
else
  bad "install.sh builds Hiawatha before the panel schema"
fi
if grep -q 'USE_STATIC_MBEDTLS_LIBRARY=on' "$ROOT/kloxo/bin/install/install-hiawatha"; then
  ok "Hiawatha links bundled mbed TLS statically"
else
  bad "Hiawatha links bundled mbed TLS statically"
fi
if grep -q 'WORK_DIR=' "$ROOT/kloxo/bin/install/install-hiawatha" && grep -q '/usr/local/var/lib/hiawatha/upload' "$ROOT/kloxo/bin/install/install-hiawatha"; then
  ok "Hiawatha upload work directory is created"
else
  bad "Hiawatha upload work directory is created"
fi
if grep -q 'Type=simple' "$ROOT/kloxo/init/kloxo-web.service" && grep -q 'kloxo-hiawatha -d' "$ROOT/kloxo/init/kloxo-web.service"; then
  ok "kloxo-web runs Hiawatha in the foreground"
else
  bad "kloxo-web runs Hiawatha in the foreground"
fi
PMA="$ROOT/kloxo/bin/install/install-phpmyadmin"
check "install-phpmyadmin --help" bash "$PMA" --help
check "install-phpmyadmin --dry-run" bash "$PMA" --dry-run --root="$ROOT/kloxo"
fails "install-phpmyadmin root with .. rejected" bash "$PMA" --root="$ROOT/kloxo/../kloxo"
if grep -q 'install-phpmyadmin' "$ROOT/install.sh"; then
  ok "install.sh calls install-phpmyadmin"
else
  bad "install.sh calls install-phpmyadmin"
fi
SITEPHP="$ROOT/kloxo/bin/install/install-site-php"
check "install-site-php --help" bash "$SITEPHP" --help
check "install-site-php --dry-run" bash "$SITEPHP" --dry-run --root="$ROOT/kloxo"
fails "install-site-php root with .. rejected" bash "$SITEPHP" --root="$ROOT/kloxo/../kloxo"
if grep -q 'install-site-php' "$ROOT/install.sh" \
  && ! grep -q 'WANTED_EXTRA=' "$SITEPHP" \
  && grep -q 'packages.sury.org/php' "$SITEPHP" \
  && grep -q 'Signed-By' "$SITEPHP" \
  && ! grep -q 'add-apt-repository -y' "$SITEPHP" \
  && grep -q 'kloxo-php is not changed' "$SITEPHP" \
  && grep -q 'enable_sury_repo' "$SITEPHP" \
  && grep -q 'installing another series does not remove versions already present' "$SITEPHP"; then
  ok "install.sh installs latest site PHP; extras come later from packages.sury.org"
else
  bad "install.sh installs latest site PHP; extras come later from packages.sury.org"
fi
php -r 'require "'"$ROOT"'/kloxo/httpdocs/lib/php/kloxo_phpver.php"; echo implode(" ", KloxoPhpver::installableSeries());' \
  | grep -q '5.6' \
  && php -r 'require "'"$ROOT"'/kloxo/httpdocs/lib/php/kloxo_phpver.php"; echo implode(" ", KloxoPhpver::installableSeries());' | grep -q '7.0' \
  && php -r 'require "'"$ROOT"'/kloxo/httpdocs/lib/php/kloxo_phpver.php"; echo implode(" ", KloxoPhpver::installableSeries());' | grep -q '8.0' \
  && php -r 'require "'"$ROOT"'/kloxo/httpdocs/lib/php/kloxo_phpver.php"; echo implode(" ", KloxoPhpver::installableSeries());' | grep -q '8.6' \
  && grep -q 'ALLOW_VERS=(8.6 8.5 8.4 8.3 8.2 8.1 8.0 7.4 7.3 7.2 7.1 7.0 5.6)' "$SITEPHP" \
  && ok "install-site-php ALLOW_VERS matches KloxoPhpver registry" \
  || bad "install-site-php ALLOW_VERS matches KloxoPhpver registry"
if bash "$SITEPHP" --dry-run --root="$ROOT/kloxo" | grep -q 'latest stable phpX.Y-fpm' \
  && bash "$SITEPHP" --dry-run --root="$ROOT/kloxo" --versions=7.4 | grep -q 'Extra installs leave PHP Used unchanged'; then
  ok "fresh install dry-run is latest only; extra install keeps the default"
else
  bad "fresh install dry-run is latest only; extra install keeps the default"
fi
if grep -q 'function setActiveId' "$ROOT/kloxo/httpdocs/lib/php/kloxo_phpver.php" \
  && grep -q 'KloxoPhpver::setActiveId' "$ROOT/kloxo/httpdocs/driver/web/serverweb__lib.php" \
  && grep -q 'KloxoPhpver::phpUsedChoices' "$ROOT/kloxo/httpdocs/driver/web/serverweblib.php" \
  && grep -q 'KloxoPhpver::availableToInstall' "$ROOT/kloxo/httpdocs/driver/web/serverweblib.php" \
  && grep -q -- '--versions=' "$ROOT/kloxo/bin/install/install-site-php" \
  && ! grep -q 'getCleanRpmBranchListOnList' "$ROOT/kloxo/httpdocs/driver/web/serverweblib.php" \
  && ! grep -q 'php_switch_not_supported_on_ubuntu' "$ROOT/kloxo/httpdocs/driver/web/serverweb__lib.php"; then
  ok "Webserver Configure php_used selects distro PHP; Ubuntu no longer refuses install"
else
  bad "Webserver Configure php_used selects distro PHP; Ubuntu no longer refuses install"
fi
if [[ -f "$ROOT/kloxo/httpdocs/thirdparty/phpMyAdmin/index.php" ]]; then
  bad "phpMyAdmin is not vendored in the tree"
else
  ok "phpMyAdmin is not vendored in the tree"
fi
if grep -q 'KLOXO_BLOWFISH_SECRET' "$ROOT/kloxo/file/phpmyadmin/config.inc.php"; then
  ok "phpMyAdmin config template has no committed blowfish secret"
else
  bad "phpMyAdmin config template has no committed blowfish secret"
fi
if grep -q "PmaAbsoluteUri" "$ROOT/kloxo/file/phpmyadmin/config.inc.php"; then
  ok "phpMyAdmin config sets PmaAbsoluteUri for the panel path"
else
  bad "phpMyAdmin config sets PmaAbsoluteUri for the panel path"
fi
if grep -q 'vendor_js_ok' "$PMA" \
  && grep -q 'all-languages.tar.xz' "$PMA" \
  && grep -q 'cp -aL' "$PMA"; then
  ok "install-phpmyadmin requires real vendor JS (not Debian symlinks)"
else
  bad "install-phpmyadmin requires real vendor JS (not Debian symlinks)"
fi
if grep -E -n 'pma_password|pma_username|auth_pwd=' \
  "$ROOT/kloxo/httpdocs/lib/client/clientlib.php" \
  "$ROOT/kloxo/httpdocs/driver/pserver/pserverlib.php" \
  "$ROOT/kloxo/httpdocs/driver/pserver/ddatabaselib.php"; then
  bad "phpMyAdmin link does not put the DB password in the URL"
else
  ok "phpMyAdmin link does not put the DB password in the URL"
fi
if grep -q "auth_type'] = 'signon'" "$ROOT/kloxo/file/phpmyadmin/config.inc.php" \
  && grep -q 'kloxo-signon.php' "$ROOT/kloxo/file/phpmyadmin/config.inc.php" \
  && ! grep -q 'SignonScript' "$ROOT/kloxo/file/phpmyadmin/config.inc.php" \
  && grep -q '127.0.0.1' "$ROOT/kloxo/file/phpmyadmin/config.inc.php" \
  && grep -q "AllowRoot'] = true" "$ROOT/kloxo/file/phpmyadmin/config.inc.php" \
  && grep -q "DisableIS'] = true" "$ROOT/kloxo/file/phpmyadmin/config.inc.php" \
  && grep -q "ShowStats'] = false" "$ROOT/kloxo/file/phpmyadmin/config.inc.php" \
  && grep -q "SkipLockedTables'] = true" "$ROOT/kloxo/file/phpmyadmin/config.inc.php"; then
  ok "phpMyAdmin config uses sign-on as root"
else
  bad "phpMyAdmin config uses sign-on as root"
fi
if grep -q 'kloxo-signon.php' "$ROOT/kloxo/bin/install/install-phpmyadmin" \
  && grep -q 'kloxo-signon-script.php' "$ROOT/kloxo/bin/install/install-phpmyadmin" \
  && [ -f "$ROOT/kloxo/file/phpmyadmin/kloxo-signon.php" ] \
  && [ -f "$ROOT/kloxo/file/phpmyadmin/kloxo-signon-script.php" ]; then
  ok "install-phpmyadmin copies kloxo-signon.php"
else
  bad "install-phpmyadmin copies kloxo-signon.php"
fi
if grep -q "root'@'127.0.0.1'" "$ROOT/kloxo/bin/install/init-panel-db" \
  && grep -F -q "GRANT ALL PRIVILEGES ON *.* TO 'root'@'127.0.0.1' WITH GRANT OPTION" "$ROOT/kloxo/bin/install/init-panel-db" \
  && grep -q 'pma.pass' "$ROOT/kloxo/bin/install/init-panel-db"; then
  ok "init-panel-db grants phpMyAdmin root@127.0.0.1 WITH GRANT OPTION"
else
  bad "init-panel-db grants phpMyAdmin root@127.0.0.1 WITH GRANT OPTION"
fi
check "php -l kloxo_pma.php" php -l "$ROOT/kloxo/httpdocs/lib/php/kloxo_pma.php"
check "php -l kloxo_mariadb.php" php -l "$ROOT/kloxo/httpdocs/lib/php/kloxo_mariadb.php"
check "php -l kloxo-signon.php" php -l "$ROOT/kloxo/file/phpmyadmin/kloxo-signon.php"
check "php -l kloxo-signon-script.php" php -l "$ROOT/kloxo/file/phpmyadmin/kloxo-signon-script.php"
if grep -q 'getPrimaryDb' "$ROOT/kloxo/httpdocs/lib/client/clientlib.php"; then
  if sed -n '/function getMysqlDbAdmin/,/^	}/p' "$ROOT/kloxo/httpdocs/lib/client/clientlib.php" | grep -q 'getPrimaryDb'; then
    bad "admin SQL Manager does not require a primary customer DB"
  else
    ok "admin SQL Manager does not require a primary customer DB"
  fi
else
  ok "admin SQL Manager does not require a primary customer DB"
fi
check "php-cli pma sign-on helper" php "$HERE/test-pma-signon.php"
check "install-webcache front/none, rollback and validation (fake nginx/systemctl)" php "$HERE/test-webcache.php"
check "php -l install-webcache" php -l "$ROOT/kloxo/bin/install/install-webcache"
check "install-webcache --help" php "$ROOT/kloxo/bin/install/install-webcache" --help
if grep -q '/kloxo/etc/conf/pma.pass' "$ROOT/.gitignore"; then
  ok "pma.pass is gitignored"
else
  bad "pma.pass is gitignored"
fi
if sed -n '/^function setInitialPhpMyAdmin(/,/^}/p' "$ROOT/kloxo/httpdocs/lib/html/lib.php" | grep -q 'lxfile_cp.*phpMyAdmin/config'; then
  bad "setInitialPhpMyAdmin does not create an empty phpMyAdmin dir"
else
  ok "setInitialPhpMyAdmin does not create an empty phpMyAdmin dir"
fi
dry="$(bash "$HIA" --dry-run --root="$ROOT/kloxo")"
echo "$dry" | grep -q '12.4' && ok "dry-run names 12.4" || bad "dry-run names 12.4" "$dry"
echo "$dry" | grep -q 'kloxo-hiawatha' && ok "dry-run names kloxo-hiawatha" || bad "dry-run names kloxo-hiawatha"
# the binary lives outside the git clone (see KloxoHiawatha): /opt/kloxo -> clone, untracked files there get cleaned
dry_opt="$(bash "$HIA" --dry-run --root=/opt/kloxo 2>/dev/null || true)"
echo "$dry_opt" | grep -q 'binary   /usr/local/lib/kloxo/kloxo-hiawatha' && ok "dry-run: /opt/kloxo installs the binary to /usr/local/lib/kloxo" || bad "dry-run: /opt/kloxo binary location" "$dry_opt"
echo "$dry" | grep -q "binary   $ROOT/kloxo/init/kloxo-hiawatha" && ok "dry-run: other roots keep the binary in <root>/init" || bad "dry-run: other root binary location" "$dry"
KLOXO_HIAWATHA_LIB_DIR=/tmp/hia-lib bash "$HIA" --dry-run --root="$ROOT/kloxo" | grep -q 'binary   /tmp/hia-lib/kloxo-hiawatha' && ok "dry-run honours KLOXO_HIAWATHA_LIB_DIR" || bad "dry-run honours KLOXO_HIAWATHA_LIB_DIR"
grep -q 'ExecStart=/usr/local/lib/kloxo/kloxo-hiawatha -d' "$ROOT/kloxo/init/kloxo-web.service" && ok "kloxo-web.service runs the binary from /usr/local/lib/kloxo" || bad "kloxo-web.service binary path"
grep -qE '^\s*ln\s+-sf\s+/usr/sbin/hiawatha' "$ROOT/kloxo/pscript/restart" && bad "pscript/restart must not re-point kloxo-hiawatha at /usr/sbin/hiawatha" || ok "pscript/restart no longer re-points kloxo-hiawatha"

echo "== Ubuntu 24.04 and 26.x"
eval "$(sed -n '/^kloxo_ubuntu_ok()/,/^}/p' "$ROOT/install.sh")"
if kloxo_ubuntu_ok ubuntu 24.04; then ok "installer accepts 24.04"; else bad "installer accepts 24.04"; fi
if kloxo_ubuntu_ok ubuntu 26.04; then ok "installer accepts 26.04"; else bad "installer accepts 26.04"; fi
if kloxo_ubuntu_ok ubuntu 26.10; then ok "installer accepts 26.10"; else bad "installer accepts 26.10"; fi
if kloxo_ubuntu_ok ubuntu 22.04; then bad "installer rejects 22.04"; else ok "installer rejects 22.04"; fi
if kloxo_ubuntu_ok ubuntu 25.04; then bad "installer rejects 25.04"; else ok "installer rejects 25.04"; fi
if kloxo_ubuntu_ok debian 26.04; then bad "installer rejects debian"; else ok "installer rejects debian"; fi
helpout="$(bash "$ROOT/install.sh" --help)"
echo "$helpout" | grep -q '26' && ok "install.sh help names 26" || bad "install.sh help names 26"
if grep -q 'php-fpm8.5' "$ROOT/kloxo/init/kloxo-php-fpm.sh" && grep -q 'php-fpm8.3' "$ROOT/kloxo/init/kloxo-php-fpm.sh"; then
  ok "php-fpm wrapper tries 8.5 then 8.3"
else
  bad "php-fpm wrapper tries 8.5 then 8.3"
fi
if grep -q 'php-fpm8.3' "$ROOT/kloxo/init/kloxo-php.service"; then
  bad "kloxo-php.service uses kloxo-php-fpm.sh (not php-fpm8.3)"
else
  ok "kloxo-php.service uses kloxo-php-fpm.sh (not php-fpm8.3)"
fi
if grep -qE 'magic_quotes_gpc|allow_url_include|mysql\.allow_persistent|enable_dl' "$ROOT/kloxo/init/kloxo-php-fpm.conf"; then
  bad "kloxo-php-fpm.conf has no removed PHP 8 INI flags"
else
  ok "kloxo-php-fpm.conf has no removed PHP 8 INI flags"
fi
if grep -q '^user = lxlabs' "$ROOT/kloxo/init/kloxo-php-fpm.conf" && ! grep -q '^user = root' "$ROOT/kloxo/init/kloxo-php-fpm.conf"; then
  ok "FPM pool runs as lxlabs (PHP 8.5 refuses root)"
else
  bad "FPM pool runs as lxlabs (PHP 8.5 refuses root)"
fi
if grep -q "chown(\$passFile, 'lxlabs')" "$ROOT/kloxo/bin/install/init-panel-db" \
  && grep -q 'chmod(\$passFile, 0640)' "$ROOT/kloxo/bin/install/init-panel-db"; then
  ok "init-panel-db writes kloxo.pass readable by lxlabs"
else
  bad "init-panel-db writes kloxo.pass readable by lxlabs"
fi
if grep -q 'etc/conf/kloxo.pass' "$ROOT/install.sh" && grep -q 'chmod 0640' "$ROOT/install.sh"; then
  ok "install.sh chowns kloxo.pass to lxlabs after schema"
else
  bad "install.sh chowns kloxo.pass to lxlabs after schema"
fi
if grep -q 'etc/conf/pma.pass' "$ROOT/install.sh"; then
  ok "install.sh chmod pma.pass after schema"
else
  bad "install.sh chmod pma.pass after schema"
fi
if grep -q 'Type=simple' "$ROOT/kloxo/init/kloxo-php.service"; then
  ok "kloxo-php.service is Type=simple"
else
  bad "kloxo-php.service is Type=simple"
fi
if grep -q 'kloxo-php-fpm.conf" -t' "$ROOT/install.sh" && grep -q '"$ROOT/session"' "$ROOT/install.sh"; then
  ok "install.sh tests the FPM pool and creates session dir"
else
  bad "install.sh tests the FPM pool and creates session dir"
fi
if grep -q 'syncing program files' "$ROOT/install.sh" \
  && grep -q 'rsync -a --delete' "$ROOT/install.sh" \
  && grep -q 'updating clone in $SRC' "$ROOT/install.sh" \
  && grep -q 'reset --hard FETCH_HEAD' "$ROOT/install.sh"; then
  ok "install.sh pulls git and syncs httpdocs on re-run"
else
  bad "install.sh pulls git and syncs httpdocs on re-run"
fi
if grep -q 'opcache.validate_timestamps' "$ROOT/kloxo/init/kloxo-php-fpm.conf" \
  && grep -q 'opcache.revalidate_freq' "$ROOT/kloxo/init/kloxo-php-fpm.conf"; then
  ok "panel FPM re-reads updated PHP files"
else
  bad "panel FPM re-reads updated PHP files"
fi
# Domain Home hang used to OOM the host: unlimited memory_limit, 12000s
# terminate, 600s socket timeout, 6 uncapped workers, zlib+flush spin.
if grep -q 'php_value\[memory_limit\] = 256M' "$ROOT/kloxo/init/kloxo-php-fpm.conf" \
  && ! grep -q 'php_admin_value\[memory_limit\]' "$ROOT/kloxo/init/kloxo-php-fpm.conf" \
  && ! grep -q 'memory_limit] = -1' "$ROOT/kloxo/init/kloxo-php-fpm.conf" \
  && grep -q 'request_terminate_timeout = 14400s' "$ROOT/kloxo/init/kloxo-php-fpm.conf" \
  && ! grep -q 'request_terminate_timeout = 600s' "$ROOT/kloxo/init/kloxo-php-fpm.conf" \
  && ! grep -q 'request_terminate_timeout = 12000s' "$ROOT/kloxo/init/kloxo-php-fpm.conf" \
  && grep -q 'default_socket_timeout] = 15' "$ROOT/kloxo/init/kloxo-php-fpm.conf" \
  && grep -q 'pm.max_children = 4' "$ROOT/kloxo/init/kloxo-php-fpm.conf" \
  && grep -q 'php_value\[max_execution_time\] = 90' "$ROOT/kloxo/init/kloxo-php-fpm.conf" \
  && ! grep -q 'php_admin_value\[max_execution_time\]' "$ROOT/kloxo/init/kloxo-php-fpm.conf" \
  && grep -q 'zlib.output_compression] = off' "$ROOT/kloxo/init/kloxo-php-fpm.conf"; then
  ok "panel FPM caps memory/timeouts so Domain Home cannot OOM the host"
else
  bad "panel FPM caps memory/timeouts so Domain Home cannot OOM the host"
fi
if grep -q 'listen = 127.0.0.1:39000' "$ROOT/kloxo/init/kloxo-php-fpm.conf" \
  && grep -q 'ConnectTo = 127.0.0.1:39000' "$ROOT/kloxo/init/hiawatha.conf.base" \
  && grep -q 'systemctl restart kloxo-web' "$ROOT/install.sh"; then
  ok "Hiawatha FastCGI uses 127.0.0.1:39000 and restarts after FPM"
else
  bad "Hiawatha FastCGI uses 127.0.0.1:39000 and restarts after FPM"
fi
if grep -q '^BanOnMaxReqSize = 0' "$ROOT/kloxo/init/hiawatha.conf.base" \
  && grep -q 'MaxUploadSize = 65536' "$ROOT/kloxo/init/hiawatha.conf.base" \
  && grep -q 'TimeForRequest = 14400' "$ROOT/kloxo/init/hiawatha.conf.base" \
  && grep -q 'upload_max_filesize] = 65536M' "$ROOT/kloxo/init/kloxo-php-fpm.conf" \
  && grep -q 'post_max_size] = 65536M' "$ROOT/kloxo/init/kloxo-php-fpm.conf" \
  && grep -q 'max_input_time] = 14400' "$ROOT/kloxo/init/kloxo-php-fpm.conf"; then
  ok "Hiawatha/PHP panel upload limit is 64 GiB"
else
  bad "Hiawatha/PHP panel upload limit is 64 GiB"
fi
if grep -q 'HIAWATHA_PATCH_ID="12.4-large-upload-v4"' "$HIA" \
  && grep -q "12.4-large-upload-v4" "$ROOT/kloxo/bin/kloxocp" \
  && [[ -f "$ROOT/kloxo/file/hiawatha/patches/12.4-large-upload.patch" ]] \
  && grep -q 'strtoll' "$ROOT/kloxo/file/hiawatha/patches/12.4-large-upload.patch" \
  && grep -q 'request_method == POST' "$ROOT/kloxo/file/hiawatha/patches/12.4-large-upload.patch" \
  && grep -q 'KLOXO_POST_SPILL_SIZE' "$ROOT/kloxo/file/hiawatha/patches/12.4-large-upload.patch" \
  && grep -q 'uploaded_file != NULL' "$ROOT/kloxo/file/hiawatha/patches/12.4-large-upload.patch" \
  && grep -q 'cl_bad' "$ROOT/kloxo/file/hiawatha/patches/12.4-large-upload.patch" \
  && grep -q 'MAX_UPLOAD_SIZE       65536' "$ROOT/kloxo/file/hiawatha/patches/12.4-large-upload.patch"; then
  ok "install-hiawatha applies 12.4-large-upload patch for 64 GiB POSTs"
else
  bad "install-hiawatha applies 12.4-large-upload patch for 64 GiB POSTs"
fi
if grep -q '/usr/bin/php8.5' "$ROOT/kloxo/init/php-cli.sh" && grep -q '/usr/bin/php8.3' "$ROOT/kloxo/httpdocs/lib/sgbl.php"; then
  ok "php-cli and sgbl look for php8.5 and php8.3"
else
  bad "php-cli and sgbl look for php8.5 and php8.3"
fi
if grep -q 'ipdb_ensure_pdo_sqlite' "$ROOT/kloxo/bin/install/init-panel-db" \
  && grep -q 'KLOXO_IPDB_REEXEC' "$ROOT/kloxo/bin/install/init-panel-db" \
  && grep -q 'init/php-cli.sh' "$ROOT/kloxo/bin/install/init-panel-db"; then
  ok "init-panel-db re-execs under a PHP with pdo_sqlite"
else
  bad "init-panel-db re-execs under a PHP with pdo_sqlite"
fi
# Prefer distro 8.3 before Sury 8.6 so bare php-cli picks sqlite first.
if grep -q 'php_has_sqlite' "$ROOT/kloxo/init/php-cli.sh" \
  && grep -q 'php_has_sqlite' "$ROOT/kloxo/init/kloxo-backend.sh" \
  && awk '/etc\/path\/php/,/exec/ { if (/php_has_sqlite/) found=1 } END { exit found?0:1 }' \
       "$ROOT/kloxo/init/php-cli.sh"; then
  ok "php-cli and backend ignore a stale pin without pdo_sqlite"
else
  bad "php-cli and backend ignore a stale pin without pdo_sqlite"
fi
if grep -n 'php8\.3' "$ROOT/kloxo/init/php-cli.sh" | head -1 | grep -q 'php8.3' \
  && grep -F "foreach (array('/usr/bin/php8.3'" "$ROOT/kloxo/httpdocs/lib/sgbl.php" | grep -q .; then
  ok "php-cli and sgbl prefer php8.3 before php8.6 for pdo_sqlite"
else
  bad "php-cli and sgbl prefer php8.3 before php8.6 for pdo_sqlite"
fi
if grep -q "str_starts_with(\$version, '26.')" "$ROOT/kloxo/bin/kloxocp"; then
  ok "kloxocp doctor accepts Ubuntu 26.x"
else
  bad "kloxocp doctor accepts Ubuntu 26.x"
fi
if grep -q '/run/mariadb/mysqld.sock' "$ROOT/kloxo/bin/install/init-panel-db"; then
  ok "init-panel-db tries MariaDB 11 socket paths"
else
  bad "init-panel-db tries MariaDB 11 socket paths"
fi
if grep -n 'function connectRoot' -A 40 "$ROOT/kloxo/bin/install/init-panel-db" | grep -q 'is_file(\$sock)'; then
  bad "connectRoot does not use is_file on sockets"
else
  ok "connectRoot does not use is_file on sockets"
fi
if grep -q 'function socketExists' "$ROOT/kloxo/bin/install/init-panel-db" && grep -q 'file_exists' "$ROOT/kloxo/bin/install/init-panel-db"; then
  ok "socketExists uses file_exists"
else
  bad "socketExists uses file_exists"
fi
if grep -q 'ensureProgramDbUser' "$ROOT/kloxo/bin/install/init-panel-db" \
  && grep -q 'cliGrantProgramUser' "$ROOT/kloxo/bin/install/init-panel-db" \
  && ! grep -q 'CREATE DATABASE IF NOT EXISTS' "$ROOT/kloxo/bin/install/init-panel-db"; then
  ok "init-panel-db grants program user without creating legacy kloxo DB"
else
  bad "init-panel-db grants program user without creating legacy kloxo DB"
fi
if grep -q 'PDO as' "$ROOT/kloxo/bin/install/init-panel-db"; then
  bad "init-panel-db does not print PDO-as-root warnings"
else
  ok "init-panel-db does not print PDO-as-root warnings"
fi
if grep -q 'could not find driver' "$ROOT/kloxo/bin/install/init-panel-db" \
  && grep -q 'php{$ver}-sqlite3' "$ROOT/kloxo/bin/install/init-panel-db"; then
  ok "init-panel-db names phpX.Y-sqlite3 when PDO sqlite is missing"
else
  bad "init-panel-db names phpX.Y-sqlite3 when PDO sqlite is missing"
fi
if grep -q 'wait_mariadb' "$ROOT/install.sh"; then
  ok "install.sh waits for MariaDB"
else
  bad "install.sh waits for MariaDB"
fi
if grep -q 'install_mariadb_lockwait' "$ROOT/install.sh" \
  && grep -q 'lock_wait_timeout = 15' "$ROOT/install.sh" \
  && grep -q '99-kloxo-lockwait.cnf' "$ROOT/install.sh"; then
  ok "install.sh caps MariaDB metadata lock waits"
else
  bad "install.sh caps MariaDB metadata lock waits"
fi
helpdb="$("${INITDB[@]}" --help)"
echo "$helpdb" | grep -q 'admin/admin' && ok "init-panel-db help names admin/admin" || bad "init-panel-db help names admin/admin"
echo "$helpout" | grep -q 'admin/admin' && ok "install.sh help names admin/admin" || bad "install.sh help names admin/admin"
if grep -q 'admin_env="${KLOXO_ADMIN_PASSWORD:-admin}"' "$ROOT/install.sh"; then
  ok "install.sh defaults UI password to admin"
else
  bad "install.sh defaults UI password to admin"
fi
if grep -q 'must change after first login' "$ROOT/kloxo/bin/install/create.php"; then
  ok "create.php defaults UI password to admin"
else
  bad "create.php defaults UI password to admin"
fi
if grep -q "check_raw_password('client', 'admin', 'admin')" "$ROOT/kloxo/httpdocs/theme/coredisplaylib.php"; then
  ok "password_contact_check forces change while password is admin"
else
  bad "password_contact_check forces change while password is admin"
fi
if grep -q 'cannot_use_default_password' "$ROOT/kloxo/httpdocs/lib/client/lxclient.php"; then
  ok "updatePassword rejects reuse of admin"
else
  bad "updatePassword rejects reuse of admin"
fi
if grep -q "syncserver = IF" "$ROOT/kloxo/bin/install/init-panel-db" && grep -q "'localhost')" "$ROOT/kloxo/bin/install/init-panel-db"; then
  ok "init-panel-db seeds admin syncserver=localhost"
else
  bad "init-panel-db seeds admin syncserver=localhost"
fi
if grep -q 'function seedPserver' "$ROOT/kloxo/bin/install/init-panel-db" && grep -q 'function seedPhpini' "$ROOT/kloxo/bin/install/init-panel-db" && grep -q 'php-fpm_event' "$ROOT/kloxo/bin/install/init-panel-db" && grep -q 'function seedServerftp' "$ROOT/kloxo/bin/install/init-panel-db"; then
  ok "init-panel-db seeds pserver phpini serverweb"
else
  bad "init-panel-db seeds pserver phpini serverweb"
fi
if grep -q 'function seedAdminPriv' "$ROOT/kloxo/bin/install/init-panel-db" && grep -q "WHERE nname = 'admin'" "$ROOT/kloxo/bin/install/init-panel-db"; then
  ok "init-panel-db seeds admin unlimited priv"
else
  bad "init-panel-db seeds admin unlimited priv"
fi
if grep -q 'function seedResourceplan' "$ROOT/kloxo/bin/install/init-panel-db" \
  && grep -q 'default_plan___client-admin' "$ROOT/kloxo/bin/install/init-panel-db" \
  && grep -q 'function resourceplanPrivBlob' "$ROOT/kloxo/bin/install/init-panel-db" \
  && grep -q 'function resourceplanListprivBlob' "$ROOT/kloxo/bin/install/init-panel-db"; then
  ok "init-panel-db seeds default_plan resource plan"
else
  bad "init-panel-db seeds default_plan resource plan"
fi
if grep -q 'function seedSpecialplay' "$ROOT/kloxo/bin/install/init-panel-db" && grep -q "'simplicity'" "$ROOT/kloxo/bin/install/init-panel-db"; then
  ok "init-panel-db seeds admin specialplay simplicity skin"
else
  bad "init-panel-db seeds admin specialplay simplicity skin"
fi
if grep -q 'function seedDriver' "$ROOT/kloxo/bin/install/init-panel-db" && grep -q "'pg_pserver'" "$ROOT/kloxo/bin/install/init-panel-db" && grep -q "'pg_web'" "$ROOT/kloxo/bin/install/init-panel-db"; then
  ok "init-panel-db seeds localhost driver row"
else
  bad "init-panel-db seeds localhost driver row"
fi
if grep -q 'function generalmiscBlob' "$ROOT/kloxo/bin/install/init-panel-db" && grep -q 'ser_generalmisc_b' "$ROOT/kloxo/bin/install/init-panel-db"; then
  ok "init-panel-db seeds generalmisc_b"
else
  bad "init-panel-db seeds generalmisc_b"
fi
if grep -q 'function defaultLoginMessage' "$ROOT/kloxo/bin/install/init-panel-db" \
  && grep -Fq 'Welcome to Vahanak' "$ROOT/kloxo/bin/install/init-panel-db" \
  && grep -q 'login_pre' "$ROOT/kloxo/bin/install/init-panel-db" \
  && grep -q 'migrateCronForAllToPlans' "$ROOT/kloxo/bin/install/init-panel-db" \
  && ! grep -q 'seedEnableCronForAllFlag' "$ROOT/kloxo/bin/install/init-panel-db"; then
  ok "init-panel-db seeds login_pre and migrates the cron flag to plans"
else
  bad "init-panel-db seeds login_pre and migrates the cron flag to plans"
fi
if grep -q 'function seedHelpdesk' "$ROOT/kloxo/bin/install/init-panel-db" \
  && grep -q 'Welcome to Kloxo' "$ROOT/kloxo/bin/install/init-panel-db" \
  && grep -q 'pserver-Kloxo' "$ROOT/kloxo/bin/install/init-panel-db" \
  && grep -q 'helpdeskcategory_a' "$ROOT/kloxo/bin/install/init-panel-db"; then
  ok "init-panel-db seeds Welcome HelpDesk ticket and category"
else
  bad "init-panel-db seeds Welcome HelpDesk ticket and category"
fi
if grep -q 'function seedNotification' "$ROOT/kloxo/bin/install/init-panel-db" \
  && grep -q "Username: %name%" "$ROOT/kloxo/bin/install/init-panel-db" \
  && grep -q "Password: %password%" "$ROOT/kloxo/bin/install/init-panel-db" \
  && grep -q "Username: %name%" "$ROOT/kloxo/file/welcome.txt" \
  && grep -q "Password: %password%" "$ROOT/kloxo/file/welcome.txt"; then
  ok "init-panel-db seeds Notification welcome message with %name%/%password%"
else
  bad "init-panel-db seeds Notification welcome message with %name%/%password%"
fi
if grep -q 'function seedWatchdog' "$ROOT/kloxo/bin/install/init-panel-db" \
  && grep -q 'function watchdogDefaults' "$ROOT/kloxo/bin/install/init-panel-db" \
  && grep -q "'php-fpm'" "$ROOT/kloxo/bin/install/init-panel-db" \
  && grep -q "'__driver_mail'" "$ROOT/kloxo/bin/install/init-panel-db" \
  && grep -q "'__driver_webcache'" "$ROOT/kloxo/bin/install/init-panel-db" \
  && grep -q "'__driver_webproxy'" "$ROOT/kloxo/bin/install/init-panel-db"; then
  ok "init-panel-db seeds Watchdog defaults for localhost"
else
  bad "init-panel-db seeds Watchdog defaults for localhost"
fi
if grep -q 'function seedAdminHome' "$ROOT/kloxo/bin/install/init-panel-db" \
  && grep -q "/home/admin" "$ROOT/kloxo/bin/install/init-panel-db"; then
  ok "init-panel-db seeds /home/admin for File Manager"
else
  bad "init-panel-db seeds /home/admin for File Manager"
fi
if ! grep -q 'kloxoscript' "$ROOT/kloxo/bin/install/init-panel-db" \
  && ! grep -q '__processed_stats' "$ROOT/kloxo/bin/install/init-panel-db"; then
  ok "init-panel-db does not create kloxoscript or __processed_stats"
else
  bad "init-panel-db does not create kloxoscript or __processed_stats"
fi
if grep -q 'max_execution_time_flag' "$ROOT/kloxo/bin/install/init-panel-db" && grep -q 'function phpiniFlagDefaults' "$ROOT/kloxo/bin/install/init-panel-db"; then
  ok "init-panel-db seeds full phpini defaults"
else
  bad "init-panel-db seeds full phpini defaults"
fi
if grep -q "nname = 'localhost'" "$ROOT/kloxo/bin/install/init-panel-db" && grep -q "coma_psrole_a" "$ROOT/kloxo/bin/install/init-panel-db" && grep -q "osversion" "$ROOT/kloxo/bin/install/init-panel-db"; then
  ok "init-panel-db seeds localhost pserver display fields"
else
  bad "init-panel-db seeds localhost pserver display fields"
fi
if grep -q 'function ensureLocalhostServer' "$ROOT/kloxo/httpdocs/driver/pserver/pservercorelib.php"; then
  ok "pserver list ensures localhost"
else
  bad "pserver list ensures localhost"
fi
if grep -q 'isClient() && $obj->isAdmin()' "$ROOT/kloxo/httpdocs/theme/htmllib.php"; then
  ok "list skip is admin-client only"
else
  bad "list skip is admin-client only"
fi
if grep -n 'db_get_value("serverweb"' -A0 "$ROOT/kloxo/httpdocs/driver/pserver/phpini__synclib.php" | grep -q 'php-type'; then
  bad "phpini sync uses php_type column (not php-type)"
else
  ok "phpini sync uses php_type column (not php-type)"
fi
if [[ ! -f "$ROOT/kloxo/httpdocs/driver/pserver/ipaddress__redhatlib.php" ]]; then
  ok "CentOS redhat ip driver removed (Ubuntu uses debian)"
else
  bad "CentOS redhat ip driver removed (Ubuntu uses debian)"
fi
if grep -q 'KloxoIpaddr::currentIpv4' "$ROOT/kloxo/httpdocs/driver/pserver/ipaddress__debianlib.php" \
  && grep -q 'ipaddress::fixstatus' "$ROOT/kloxo/httpdocs/driver/pserver/ipaddress__debianlib.php" \
  && ! grep -q 'ipaddress::listSystemIps' "$ROOT/kloxo/httpdocs/driver/pserver/ipaddress__debianlib.php"; then
  ok "debian ip driver falls back to ip(8) and reread uses fixstatus"
else
  bad "debian ip driver falls back to ip(8) and reread uses fixstatus"
fi
if grep -q "syncserver ?: 'localhost'" "$ROOT/kloxo/httpdocs/lib/client/clientbaselib.php"; then
  ok "phpini alert uses localhost when syncserver is empty"
else
  bad "phpini alert uses localhost when syncserver is empty"
fi
check "php -l kloxo_ipaddr.php" php -l "$ROOT/kloxo/httpdocs/lib/php/kloxo_ipaddr.php"
check "KloxoIpaddr parse fixture" php "$HERE/test_ipaddr.php"
if grep -q 'KloxoPhpver::installedIds' "$ROOT/kloxo/httpdocs/lib/html/lib.php" && grep -q 'KloxoPhpver::installedIds' "$ROOT/kloxo/httpdocs/driver/web/serverweblib.php"; then
  ok "PHP lists use distro php-fpm discovery"
else
  bad "PHP lists use distro php-fpm discovery"
fi
check "php -l kloxo_phpver.php" php -l "$ROOT/kloxo/httpdocs/lib/php/kloxo_phpver.php"
check "php -l kloxo_phpfpm.php" php -l "$ROOT/kloxo/httpdocs/lib/php/kloxo_phpfpm.php"
check "KloxoPhpver ids" php "$HERE/test_phpver.php"
if grep -q 'KloxoPhpver::distroModuleRows' "$ROOT/kloxo/httpdocs/driver/pserver/phpmodule__linuxlib.php"; then
  ok "PHP Module Status scans Ubuntu mods-available"
else
  bad "PHP Module Status scans Ubuntu mods-available"
fi
check "php -l phpmodule__linuxlib.php" php -l "$ROOT/kloxo/httpdocs/driver/pserver/phpmodule__linuxlib.php"
check "phpmodule list rows" php "$HERE/test_phpmodule.php"
if grep -q 'KloxoTraceroute::run' "$ROOT/kloxo/httpdocs/lib/html/traceroute.php" \
  && grep -q 'createListAddForm' "$ROOT/kloxo/httpdocs/lib/html/traceroute.php" \
  && grep -q '__kloxo_traceroute_host' "$ROOT/kloxo/httpdocs/lib/html/traceroute.php"; then
  ok "traceroute has Trace form and session host"
else
  bad "traceroute has Trace form and session host"
fi
if grep -q 'setDefaultValue("realhostname"' "$ROOT/kloxo/httpdocs/driver/pserver/pservercorelib.php" && grep -q 'realhostname = ' "$ROOT/kloxo/httpdocs/driver/pserver/pservercorelib.php"; then
  ok "server information prefills description and FQDN"
else
  bad "server information prefills description and FQDN"
fi
check "php -l kloxo_traceroute.php" php -l "$ROOT/kloxo/httpdocs/lib/php/kloxo_traceroute.php"
check "traceroute host validation" php "$HERE/test_traceroute.php"
if grep -q 'apt-get install -y hiawatha' "$ROOT/install.sh"; then
  bad "install.sh does not apt-get hiawatha (source build only)"
else
  ok "install.sh does not apt-get hiawatha (source build only)"
fi
if grep -q 'function innodbSafe' "$ROOT/kloxo/bin/install/init-panel-db" && grep -q 'ROW_FORMAT=DYNAMIC' "$ROOT/kloxo/bin/install/init-panel-db"; then
  ok "init-panel-db rewrites wide tables for MariaDB 11"
else
  bad "init-panel-db rewrites wide tables for MariaDB 11"
fi
check "init-panel-db --self-test" "${INITDB[@]}" --self-test
if echo "$helpout" | grep -q -- '--slave' && grep -q 'init-slave' "$ROOT/install.sh" \
  && grep -q 'kloxo-backend.service' "$ROOT/install.sh"; then
  ok "install.sh --slave writes slave-db and starts kloxo-backend"
else
  bad "install.sh --slave writes slave-db and starts kloxo-backend"
fi
if awk '/INSTALL_TYPE" == "slave"/{s=1} s && /install-site-php/{ok=1} s && /print_slave_box/{exit !ok}' "$ROOT/install.sh"; then
  ok "install.sh --slave also installs site PHP"
else
  bad "install.sh --slave also installs site PHP"
fi
check "php -l init-slave" php -l "$ROOT/kloxo/bin/install/init-slave"
check "init-slave --self-test" php "$ROOT/kloxo/bin/install/init-slave" --self-test
if grep -q 'kloxo-backend.sh' "$ROOT/kloxo/init/kloxo-backend.service" \
  && grep -q 'slave-db.db' "$ROOT/kloxo/init/kloxo-backend.sh" \
  && grep -q 'etc/path/php' "$ROOT/kloxo/init/kloxo-backend.sh" \
  && grep -q 'pdo_sqlite' "$ROOT/kloxo/init/kloxo-backend.sh"; then
  ok "kloxo-backend unit detects slave-db"
else
  bad "kloxo-backend unit detects slave-db"
fi
inst_dry="$(bash "$ROOT/install.sh" --dry-run)"
if echo "$inst_dry" | grep -q 'type    master'; then
  ok "install.sh dry-run names install type"
else
  bad "install.sh dry-run names install type"
fi

echo "== Knot DNS packaged, BIND remains default"
KNOT="$ROOT/kloxo/bin/install/install-knot"
check "php -l install-knot" php -l "$KNOT"
check "install-knot --help" php "$KNOT" --help
check "install-knot --dry-run" php "$KNOT" --dry-run --root="$ROOT/kloxo"
fails "install-knot root with .. rejected" php "$KNOT" --root="$ROOT/kloxo/../kloxo"
fails "install-knot --base must be absolute" php "$KNOT" --base=relative --root="$ROOT/kloxo"
if grep -q 'bind9 knot knot-dnsutils knot-dnssecutils' "$ROOT/install.sh" \
  && grep -q 'install-knot' "$ROOT/install.sh" \
  && grep -q 'standby_off knot' "$ROOT/install.sh" \
  && grep -q 'ensure_installer_php' "$ROOT/install.sh" \
  && grep -q 'pin_panel_php' "$ROOT/install.sh" \
  && grep -q 'run_panel_php' "$ROOT/install.sh" \
  && grep -q 'chmod 0750 /var/lib/kloxo' "$ROOT/install.sh" \
  && grep -q 'etc/path/php' "$ROOT/install.sh"; then
  ok "install.sh packages knot and leaves it disabled"
else
  bad "install.sh packages knot and leaves it disabled"
fi
if grep -q 'run_panel_php()' "$ROOT/install.sh" \
  && grep -A20 'install-site-php' "$ROOT/install.sh" | grep -q 'ensure_installer_php' \
  && grep -q 'run_panel_php.*init-panel-db' "$ROOT/install.sh"; then
  ok "install.sh re-pins panel PHP after site PHP and uses php-cli for init-panel-db"
else
  bad "install.sh re-pins panel PHP after site PHP and uses php-cli for init-panel-db"
fi
if grep -q 'Temporary Kloxo CP policy' "$ROOT/install.sh" \
  && grep -q 'exit 101' "$ROOT/install.sh" \
  && grep -q 'knot|knot.service' "$ROOT/install.sh" \
  && grep -q 'mask --runtime "$u.service"' "$ROOT/install.sh" \
  && grep -q 'reset-failed "$u"' "$ROOT/install.sh"; then
  ok "install.sh blocks apt from starting knot and apache2"
else
  bad "install.sh blocks apt from starting knot and apache2"
fi
if grep -E 'enable --now knot' "$ROOT/install.sh"; then
  bad "install.sh does not enable knot at boot"
else
  ok "install.sh does not enable knot at boot"
fi
# standby_off only stops units that were not enabled before the run (an admin-selected Knot/Apache survives a re-run)
SB_DIR="$(mktemp -d)"
printf '#!/bin/sh\necho "$*" >> %s/calls\n[ "$1" = is-enabled ] && [ "$3" = "${FAKE_ENABLED:-none}" ] && exit 0\nexit 1\n' "$SB_DIR" > "$SB_DIR/systemctl"
chmod +x "$SB_DIR/systemctl"
awk '/^KLOXO_STANDBY_UNITS=\(\)/{f=1} f{print} /^hold_standby_units\(\)/{exit}' "$ROOT/install.sh" | sed '$d' > "$SB_DIR/fn.sh"
if (cd "$SB_DIR" && PATH="$SB_DIR:$PATH" bash -c 'log(){ :; }; . ./fn.sh; KLOXO_STANDBY_UNITS=(apache2); standby_off knot apache2' ) \
  && grep -qx 'disable --now apache2' "$SB_DIR/calls" && ! grep -q 'disable --now knot' "$SB_DIR/calls"; then
  ok "standby_off stops only held units"
else
  bad "standby_off stops only held units" "$(cat "$SB_DIR/calls" 2>/dev/null)"
fi
rm -rf "$SB_DIR"
if grep -q "'pg_dns' => 'bind'" "$ROOT/kloxo/bin/install/init-panel-db"; then
  ok "init-panel-db seeds pg_dns=bind"
else
  bad "init-panel-db seeds pg_dns=bind"
fi
if echo "$inst_dry" | grep -q 'bind9 enabled' && echo "$inst_dry" | grep -q 'knot prepared'; then
  ok "install.sh dry-run names BIND default and knot prepared"
else
  bad "install.sh dry-run names BIND default and knot prepared"
fi

echo "== Apache packaged, Nginx remains default"
APACHE="$ROOT/kloxo/bin/install/install-apache"
check "php -l install-apache" php -l "$APACHE"
check "install-apache --help" php "$APACHE" --help
check "install-apache --dry-run" php "$APACHE" --dry-run --root="$ROOT/kloxo"
fails "install-apache root with .. rejected" php "$APACHE" --root="$ROOT/kloxo/../kloxo"
if grep -q 'apache2' "$ROOT/install.sh" \
  && grep -q 'standby_off apache2' "$ROOT/install.sh" \
  && grep -q 'install-apache' "$ROOT/install.sh"; then
  ok "install.sh packages apache2 and leaves it disabled"
else
  bad "install.sh packages apache2 and leaves it disabled"
fi
if grep -E 'enable --now apache2' "$ROOT/install.sh"; then
  bad "install.sh does not enable apache2 at boot"
else
  ok "install.sh does not enable apache2 at boot"
fi
WEBFRONT="$ROOT/kloxo/bin/install/install-webfront"
check "php -l install-webfront" php -l "$WEBFRONT"
check "install-webfront --help" php "$WEBFRONT" --help
check "install-webfront --dry-run" php "$WEBFRONT" --dry-run --root="$ROOT/kloxo"
fails "install-webfront root with .. rejected" php "$WEBFRONT" --root="$ROOT/kloxo/../kloxo"
if grep -q 'install-webfront' "$ROOT/install.sh" \
  && grep -q 'kloxo-webcache :8080' "$ROOT/install.sh" \
  && grep -q 'listen 8080' "$ROOT/kloxo/file/webfront/webcache.conf" \
  && grep -q 'listen 30080' "$ROOT/kloxo/file/webfront/webproxy.conf" \
  && grep -q 'Description=Kloxo CP webcache' "$ROOT/kloxo/init/kloxo-webcache.service" \
  && grep -q 'Description=Kloxo CP webproxy' "$ROOT/kloxo/init/kloxo-webproxy.service" \
  && grep -q 'systemctl restart kloxo-webcache' "$ROOT/kloxo/pscript/restart-webcache" \
  && grep -q 'systemctl restart kloxo-webproxy' "$ROOT/kloxo/pscript/restart-webproxy" \
  && ! grep -E 'varnish|squid|trafficserver' "$ROOT/kloxo/file/webfront/webcache.conf" \
  && ! grep -E 'varnish|squid|trafficserver' "$ROOT/kloxo/file/webfront/webproxy.conf"; then
  ok "install.sh starts nginx webcache:8080 and webproxy:30080"
else
  bad "install.sh starts nginx webcache:8080 and webproxy:30080"
fi
if grep -q "'pg_web' => 'nginx'" "$ROOT/kloxo/bin/install/init-panel-db"; then
  ok "init-panel-db seeds pg_web=nginx"
else
  bad "init-panel-db seeds pg_web=nginx"
fi
if grep -q "'pg_smtp' => 'exim'" "$ROOT/kloxo/bin/install/init-panel-db"; then
  ok "init-panel-db seeds pg_smtp=exim"
else
  bad "init-panel-db seeds pg_smtp=exim"
fi
if grep -q "'pg_pop3' => 'dovecot'" "$ROOT/kloxo/bin/install/init-panel-db" \
  && grep -q "'pop3' => 'dovecot'" "$ROOT/kloxo/bin/install/init-slave" \
  && grep -q 'driver\[.pop3.\] = array("none", "dovecot")' "$ROOT/kloxo/file/driver/debian.inc" \
  && grep -q "'systemctl', 'enable', 'dovecot'" "$ROOT/kloxo/httpdocs/driver/mmail/pop3__dovecotlib.php" \
  && ! grep -q 'qmail' "$ROOT/kloxo/httpdocs/driver/mmail/pop3__dovecotlib.php" \
  && php -l "$ROOT/kloxo/httpdocs/driver/mmail/pop3__dovecotlib.php" >/dev/null 2>&1; then
  ok "POP3/IMAP default is Dovecot (db seed, slave seed, driver list, systemd driver)"
else
  bad "POP3/IMAP default is Dovecot (db seed, slave seed, driver list, systemd driver)"
fi
if grep -q 'iproute2 ufw' "$ROOT/install.sh" \
  && grep -q 'enable_ufw' "$ROOT/install.sh" \
  && grep -q 'KloxoUfw::enable' "$ROOT/install.sh" \
  && grep -q 'ufw --force enable' "$ROOT/install.sh"; then
  ok "install.sh packages ufw and enables it by default"
else
  bad "install.sh packages ufw and enables it by default"
fi
if grep -q 'apt-get install -y exim4-daemon-heavy' "$ROOT/install.sh" \
  && ! grep -E 'apt-get install -y.*\bpostfix\b' "$ROOT/install.sh" \
  && grep -q 'mail-transport-agent' "$ROOT/install.sh"; then
  ok "install.sh installs Exim only (no Postfix co-install)"
else
  bad "install.sh installs Exim only (no Postfix co-install)"
fi
if grep -E 'enable --now postfix' "$ROOT/install.sh"; then
  bad "install.sh does not enable postfix at boot"
else
  ok "install.sh does not enable postfix at boot"
fi
if grep -q 'disable --now postfix' "$ROOT/install.sh"; then
  ok "install.sh disables leftover postfix so Exim stays default"
else
  bad "install.sh disables leftover postfix so Exim stays default"
fi
if grep -q "KloxoApt::installOrThrow(array('postfix'))" "$ROOT/kloxo/httpdocs/driver/mmail/smtp__postfixlib.php" \
  && grep -q "KloxoApt::remove(array('postfix'))" "$ROOT/kloxo/httpdocs/driver/mmail/smtp__eximlib.php"; then
  ok "Switch Program smtp swaps Exim/Postfix packages"
else
  bad "Switch Program smtp swaps Exim/Postfix packages"
fi
if echo "$inst_dry" | grep -q 'nginx enabled'; then
  ok "install.sh dry-run names Nginx default and apache2 prepared"
else
  bad "install.sh dry-run names Nginx default and apache2 prepared"
fi

if grep -q 'seedDbadmin(\$pdo)' "$ROOT/kloxo/bin/install/init-panel-db" \
  && grep -q "'mysql___localhost'" "$ROOT/kloxo/bin/install/init-panel-db" \
  && grep -q "'kloxo_pma'" "$ROOT/kloxo/bin/install/init-panel-db"; then
  ok "init-panel-db seeds the local MariaDB dbadmin row (kloxo_pma)"
else
  bad "init-panel-db seeds the local MariaDB dbadmin row (kloxo_pma)"
fi

if grep -q -- '--keep-admin-password' "$ROOT/install.sh" \
  && grep -q "keep-admin-password" "$ROOT/kloxo/bin/install/init-panel-db" \
  && grep -q 'panel.sqlite' "$ROOT/install.sh" \
  && ! grep -q 'FROM kloxo.client WHERE nname' "$ROOT/install.sh" \
  && grep -q 'function wantKeepAdminPassword' "$ROOT/kloxo/bin/install/init-panel-db"; then
  ok "install.sh re-run keeps an existing admin password (--keep-admin-password)"
else
  bad "install.sh re-run keeps an existing admin password (--keep-admin-password)"
fi
check "install.sh bash -n" bash -n "$ROOT/install.sh"
if grep -q "session/" "$ROOT/kloxo/httpdocs/lib/php/kloxo_pma.php" \
  && grep -q 'function kloxo_pma_session_row' "$ROOT/kloxo/httpdocs/lib/php/kloxo_pma.php"; then
  ok "phpMyAdmin sign-on reads the panel session file"
else
  bad "phpMyAdmin sign-on reads the panel session file"
fi

echo "== install.sh --fresh (function run in a sandbox, absolute paths remapped, fake systemctl/mysql)"
FR="$T/fresh"; mkdir -p "$FR/bin"
printf '#!/bin/sh\necho "systemctl $*" >> "%s/calls"\nexit 0\n' "$FR" > "$FR/bin/systemctl"
printf '#!/bin/sh\necho "mysql $*" >> "%s/calls"\ncat >/dev/null 2>&1 < /dev/null\nexit 0\n' "$FR" > "$FR/bin/mysql"
printf '#!/bin/sh\nexit 0\n' > "$FR/bin/git"
chmod +x "$FR/bin/"*
awk '/^fresh_wipe\(\) \{/{f=1} f{print} f&&/^\}/{exit}' "$ROOT/install.sh" \
  | sed -e "s# /etc/# $FR/etc/#g" -e "s# /usr/# $FR/usr/#g" -e "s# /root/# $FR/root/#g" -e "s# /script# $FR/script#g" \
        -e "s# /var/lib/kloxo/# $FR/var/lib/kloxo/#g" \
        -e "s#^  rm -f /etc/#  rm -f $FR/etc/#" -e "s#\"/etc/#\"$FR/etc/#g" > "$FR/fn.sh"
if [ -s "$FR/fn.sh" ] && ! grep -Eq '(^| )/(etc|usr|root|script)' "$FR/fn.sh" \
  && ! grep -qE '[[:space:]]/var/lib/kloxo' "$FR/fn.sh"; then
  ok "fresh_wipe extracted with every absolute path remapped"
else
  bad "fresh_wipe extraction" "$(grep -En '(^| )/(etc|usr|root|script)' "$FR/fn.sh" | head -5)"
fi
run_fresh() { # root src here
  ( PATH="$FR/bin:$PATH"; LOG=/dev/null; ROOT="$1"; SRC="$2"; HERE="$3"
    log() { :; }; die() { echo "die: $*" >&2; exit 1; }
    . "$FR/fn.sh"; fresh_wipe ) 2>"$FR/err"
}
mk_install() { # dir
  mkdir -p "$1/src/.git" "$1/src/kloxo/bin" "$1/src/kloxo/httpdocs" "$FR/etc/systemd/system" "$FR/etc/fail2ban/jail.d" "$FR/etc/fail2ban/filter.d" "$FR/root"
  echo x > "$1/src/kloxo/bin/kloxocp"; ln -s "$1/src/kloxo" "$1/opt-kloxo"
  echo x > "$FR/etc/systemd/system/kloxo-backend.service"; echo x > "$FR/etc/fail2ban/jail.d/kloxo-cp.local"
  echo x > "$FR/etc/fail2ban/filter.d/kloxo-panel.conf"; echo x > "$FR/root/kloxo-admin-password"; echo x > "$FR/root/kloxo-recovery-password"
}
mkdir -p "$FR/elsewhere"
mk_install "$FR/a"
: > "$FR/calls"
if run_fresh "$FR/a/opt-kloxo" "$FR/a/src" "$FR/elsewhere" \
  && [ ! -e "$FR/a/opt-kloxo" ] && [ ! -e "$FR/a/src" ] \
  && [ ! -e "$FR/root/kloxo-admin-password" ] && [ ! -e "$FR/root/kloxo-recovery-password" ] \
  && [ ! -e "$FR/etc/systemd/system/kloxo-backend.service" ] && [ ! -e "$FR/etc/fail2ban/jail.d/kloxo-cp.local" ] \
  && [ ! -e "$FR/etc/fail2ban/filter.d/kloxo-panel.conf" ]; then
  ok "fresh: removes the program root link, the clone, saved passwords, units and the Fail2Ban panel jails"
else
  bad "fresh: removal" "$(cat "$FR/err")"
fi
grep -q 'systemctl disable --now kloxo-backend' "$FR/calls" && grep -q 'systemctl disable --now kloxo-watchdog' "$FR/calls" \
  && ok "fresh: stops and disables the Kloxo units" || bad "fresh: stops units" "$(cat "$FR/calls")"
mk_install "$FR/b"; mkdir -p "$FR/b/home/kloxo/httpd" "$FR/b/var/vmail"
if run_fresh "$FR/b/opt-kloxo" "$FR/b/src" "$FR/b/src" && [ -d "$FR/b/src" ] && [ -f "$FR/b/src/kloxo/bin/kloxocp" ] \
  && [ ! -e "$FR/b/opt-kloxo" ] && [ -d "$FR/b/home/kloxo/httpd" ] && [ -d "$FR/b/var/vmail" ]; then
  ok "fresh: a clone the script runs from is kept (cleaned, not deleted); customer data is untouched"
else
  bad "fresh: running from the clone" "$(cat "$FR/err")"
fi
mkdir -p "$FR/c/usr-opt/kloxo/etc"; echo keep > "$FR/c/usr-opt/kloxo/etc/file"
if ! run_fresh "$FR/c/usr-opt/kloxo" "$FR/c/none" "$FR/elsewhere" && [ -f "$FR/c/usr-opt/kloxo/etc/file" ]; then
  ok "fresh: refuses to delete a directory that is not a Kloxo program root"
else
  bad "fresh: guard on a foreign directory"
fi
grep -q 'DROP DATABASE' "$ROOT/install.sh" && grep -q "kloxo_pma" "$ROOT/install.sh" \
  && ok "fresh: drops the panel database and its accounts (kloxo, kloxo_pma)" || bad "fresh: DB drop"
fails "install.sh --fresh without a terminal and without --yes is refused" bash -c "bash '$ROOT/install.sh' --fresh </dev/null"
check "install.sh --fresh --dry-run" bash "$ROOT/install.sh" --fresh --dry-run
grep -q 'type YES' "$ROOT/install.sh" && ok "fresh: asks for YES on a terminal" || bad "fresh: confirmation"

echo "== install-site-php: Sury repo (functions run with fake curl/apt, sandboxed paths)"
SP="$T/sitephp"; mkdir -p "$SP/bin" "$SP/sources" "$SP/keyrings" "$SP/osrel"
printf 'VERSION_CODENAME=resolute\n' > "$SP/osrel/os-release"
cat > "$SP/bin/apt-cache" <<'EOS'
#!/bin/sh
# only php8.5-fpm is known
[ "$1" = "show" ] && [ "$2" = "php8.5-fpm" ] && exit 0
exit 100
EOS
cat > "$SP/bin/apt-get" <<EOS
#!/bin/sh
echo "apt-get \$*" >> "$SP/calls"
exit 0
EOS
cat > "$SP/bin/gpg" <<'EOS'
#!/bin/sh
cat >/dev/null
exit 0
EOS
cat > "$SP/bin/curl" <<EOS
#!/bin/sh
[ -f "$SP/sury-ok" ] || exit 22
out=""
prev=""
for a in "\$@"; do
  [ "\$prev" = "-o" ] && out="\$a"
  prev="\$a"
done
[ -n "\$out" ] && printf 'dummy-key' > "\$out"
exit 0
EOS
chmod +x "$SP/bin/"*
awk '/^codename\(\) \{/{f=1} /^pkgs_for\(\) \{/{f=0} f{print}' "$ROOT/kloxo/bin/install/install-site-php" \
  | sed -e "s#/etc/os-release#$SP/osrel/os-release#g" \
        -e "s#/etc/apt/sources.list.d/#$SP/sources/#g" \
        -e "s#/etc/apt/keyrings/#$SP/keyrings/#g" > "$SP/fn.sh"
{ echo 'ONLY_VERS=()'; echo 'log() { echo "$*" >> "'"$SP"'/log"; }'; echo 'apt_has() { apt-cache show "$1" >/dev/null 2>&1; }'; cat "$SP/fn.sh"; } > "$SP/fn2.sh"
if [ -s "$SP/fn.sh" ] && ! grep -Eq '(^| )/etc/(apt|os-release)' "$SP/fn.sh"; then ok "site-php functions extracted with paths remapped"; else bad "site-php extraction"; fi
run_sp() { ( PATH="$SP/bin:$PATH"; . "$SP/fn2.sh"; "$@" ) >/dev/null 2>&1; }
: > "$SP/calls"; : > "$SP/log"; touch "$SP/sources/ondrej-ubuntu-php-resolute.sources" "$SP/sources/ubuntu.sources" "$SP/sources/sury-php.sources"
if ! run_sp ensure_sury 8.4 && [ ! -e "$SP/sources/ondrej-ubuntu-php-resolute.sources" ] && [ ! -e "$SP/sources/sury-php.sources" ] \
  && [ -e "$SP/sources/ubuntu.sources" ] && ! grep -q add-apt-repository "$SP/calls" && grep -q 'apt-get update' "$SP/calls" \
  && grep -q 'packages.sury.org/php has no Release for Ubuntu resolute' "$SP/log"; then
  ok "Sury 404 for the release: leftover ondrej and Sury sources removed, apt left healthy, ensure_sury reports failure"
else
  bad "Sury 404 handling" "$(cat "$SP/calls" "$SP/log")"
fi
: > "$SP/calls"
if run_sp ensure_sury 8.5 && [ ! -s "$SP/calls" ]; then
  ok "a series the distro already ships needs no Sury"
else
  bad "distro series needs no Sury" "$(cat "$SP/calls")"
fi
: > "$SP/calls"; : > "$SP/log"; touch "$SP/sury-ok"
if run_sp ensure_sury 8.4 && grep -q 'packages.sury.org/php' "$SP/sources/sury-php.sources" \
  && grep -q 'Suites: resolute' "$SP/sources/sury-php.sources" \
  && grep -q 'Architectures: amd64 arm64' "$SP/sources/sury-php.sources" \
  && grep -q 'Signed-By:' "$SP/sources/sury-php.sources" \
  && [ -s "$SP/keyrings/sury-php.gpg" ] \
  && ! grep -q add-apt-repository "$SP/calls"; then
  ok "Sury published for the release: deb822 source and keyring are installed"
else
  bad "Sury published" "$(cat "$SP/calls" "$SP/log"; ls -la "$SP/sources" "$SP/keyrings" 2>/dev/null || true)"
fi
grep -q 'install-site-php.status' "$ROOT/kloxo/bin/install/install-site-php" && grep -q 'trap finish_status EXIT' "$ROOT/kloxo/bin/install/install-site-php" \
  && ok "install-site-php writes its result to log/install-site-php.status" || bad "install-site-php status file"
grep -q 'drop_dead_ondrej_ppa' "$ROOT/install.sh" && grep -q 'apt_update' "$ROOT/install.sh" \
  && grep -q 'warn: apt-get update reported errors; continuing' "$ROOT/install.sh" \
  && ok "install.sh heals a dead ondrej source before apt-get update and tolerates update errors" || bad "install.sh dead PPA heal"

check "pg_servermail migration (test_migrate_servermail.php)" php "$HERE/test_migrate_servermail.php"

echo
echo "$PASS passed, $FAIL failed"
[ "$FAIL" -eq 0 ]
