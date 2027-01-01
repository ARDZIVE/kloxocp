#!/bin/bash
# Kloxo CP bootstrap for Ubuntu 24.04 LTS and Ubuntu 26.x.
#
# Easiest install (no questions, full stack = Exim + Dovecot + Rspamd):
#   curl -fsSL -H 'Cache-Control: no-cache' \
#     "https://raw.githubusercontent.com/ARDZIVE/kloxocp/main/get?$(date +%s)" \
#     | sudo bash
#
# With flags (bash -s --):
#   … | sudo bash -s -- --profile=full
#   … | sudo bash -s -- --profile=core
#   … | sudo bash -s -- --fresh --yes
#   … | sudo bash -s -- --slave --slave-password=SECRET
#
# Prefer a cache-busted get URL (see README). Already installed: sudo kloxocp upcp
#
# Panel: https://<ip>:7777/  admin / admin
# First login: Change Password, then Mail Setup (admin email + mail FQDN).
# Update later: sudo kloxocp upcp
# Panel CLI (pdo_sqlite): /opt/kloxo/init/php-cli.sh /opt/kloxo/bin/kloxocp …
# Backups: /home/kloxo/client/<name>/__backup/ (browser Upload up to 64 GB).
#
# Pipe-safe: this script does `exec </dev/null` before apt so package tools never
# consume the pipe. Prefer the `get` bootstrap (downloads this file, then runs it).
# Optional: KLOXO_GIT_TOKEN for a private fork.
#
# Does: pre-flight, clone (if needed), apt packages, /opt/kloxo layout, TLS keys,
# lxphp.exe wrappers, kloxo-php systemd unit, pinned Hiawatha 12.4 build,
# panel SQLite via init-panel-db (also grants kloxo_pma for customer SQL;
# does not create the legacy empty MariaDB kloxo DB; re-run keeps admin password),
# phpMyAdmin under httpdocs/thirdparty,
# site PHP-FPM (install-site-php: distro latest plus extras from packages.sury.org),
# Knot DNS packaged and prepared (disabled; BIND stays default on 53),
# Apache packaged and prepared (disabled; Nginx stays default on 80/443),
# MariaDB enabled as the default SQL (mysqld/mysql aliases not separately enabled),
# imagemagick for File Manager Thumbnail, zip/unzip/php-zip for File Manager Zip,
# Exim + Dovecot + Rspamd on --profile=full
# (SpamAssassin is not installed; Switch Program spam is none/rspamd only;
# Postfix is not co-installed — Switch Program installs Postfix),
# certbot packaged (Let's Encrypt from SSL Certificates; default SAN apex+www+webmail),
# ufw packaged and enabled by default (panel ports allowed first),
# fail2ban packaged and configured by install-fail2ban (nftables bans; jails for SSH,
# panel, mail, FTP, web auth; the installer's SSH client is whitelisted),
# logwatch packaged and prepared by install-logwatch (disabled until Security >
# LogWatch; stock cron.daily muted; reports under /var/log/logwatch/),
# kloxo-stats.timer for Visitor Stats, webcache (8080) and webproxy (30080) as
# nginx frontends (install-webfront), kloxo-backend (lxserver). --slave writes
# slave-db.db, installs site PHP, and skips the panel UI.
# Does not: auto-issue LE certs at install, signed kloxocp apt repo,
# kloxo-mail apply, verified two-host add.
set -euo pipefail
LOG="/dev/null"
KLOXO_INSTALL_T0="$(date +%s)"
KLOXO_STEP=0
KLOXO_STEPS=8

KLOXO_GIT_URL="${KLOXO_GIT_URL:-https://github.com/ARDZIVE/kloxocp.git}"
KLOXO_GIT_BRANCH="${KLOXO_GIT_BRANCH:-main}"
KLOXO_SRC_DEFAULT="/usr/local/src/kloxo-cp"
KLOXO_ROOT_DEFAULT="/opt/kloxo"
KCP_VERSION="10.1-2027010117"

# Default is full (Exim/Dovecot/Rspamd). Use --profile=core for a panel-only host.
PROFILE="full"
FORCE=0
DRY=0
UPDATE=0
FRESH=0
YES=0
WITH_MAIL=1
INSTALL_TYPE="master"
SLAVE_PASSWORD=""
SRC=""
ROOT="$KLOXO_ROOT_DEFAULT"

usage() {
  cat <<EOF
Kloxo CP ${KCP_VERSION} — Ubuntu 24.04 or 26.x

  curl -fsSL -H 'Cache-Control: no-cache' "https://raw.githubusercontent.com/ARDZIVE/kloxocp/main/get?\$(date +%s)" | sudo bash

No questions. Full stack by default (Exim + Dovecot + Rspamd; no SpamAssassin).
LogWatch is installed but disabled until enabled under Security > LogWatch.
certbot is packaged (Let's Encrypt from the panel). Visitor Stats timer is on.
Fail2Ban is configured (Whitelist IPs in Security > Fail2Ban).
Panel: https://<server-ip>:7777/  (admin/admin)
First login: Change Password, then Mail Setup (admin email + mail FQDN).
Already installed — update with: sudo kloxocp upcp
Backups: /home/kloxo/client/<name>/__backup/ (browser Upload up to 64 GB).

  sudo bash install.sh [--profile=full|core] [--yes] [--force]
  sudo bash install.sh --slave --slave-password=SECRET

  --profile=full   default: Exim + Dovecot + Rspamd (spam filter; Switch Program
                   can switch SMTP to Postfix; Rspamd on/off only there;
                   LogWatch packaged, off until enabled in the panel)
  --profile=core   panel + sites + DNS + FTP; no MTA / Rspamd packages
  --slave          backend-only host (no UI on 7777)
  --slave-password=SECRET
  --yes            non-interactive (default when stdin is not a TTY)
  --force          allow <2 GB RAM / <10 GB disk
  --fresh          wipe previous panel install first (type YES, or pass --yes)
  --dry-run        print the plan and exit
  --src=DIR --root=DIR --branch=NAME --repo=URL
  --help

Override admin password: KLOXO_ADMIN_PASSWORD (min 8). Re-runs keep the current
password unless that variable is set. Slave: KLOXO_SLAVE_PASSWORD or --slave-password=.
EOF
}

log() { printf '%s\n' "$*" | tee -a "$LOG" ; }
die() { printf 'error: %s\n' "$*" | tee -a "$LOG" >&2 ; exit 1; }

# Bottom progress line, same shape as apt's fancy bar:
#   Progress: [  3%] [####................]
# Shown only on a terminal. Package installs draw apt's own bar; this one
# covers the rest of the install and comes back when apt finishes.
KLOXO_PROGRESS_ON=0
KLOXO_PROGRESS_PCT=0
KLOXO_PROGRESS_PID=""
KLOXO_PROGRESS_ROWS=0
KLOXO_PROGRESS_STATE=""

progress_cols() {
  local c
  c="$(tput cols 2>/dev/null || true)"
  [[ "$c" =~ ^[0-9]+$ && "$c" -ge 40 ]] || c=80
  printf '%s' "$c"
}

progress_rows() {
  local r
  r="$(tput lines 2>/dev/null || true)"
  [[ "$r" =~ ^[0-9]+$ && "$r" -ge 5 ]] || r=24
  printf '%s' "$r"
}

# progress_bar PCT COLS — the bracket bar only, for tests and the live line.
progress_bar() {
  local pct="$1" cols="$2" label size done i bar=""
  [[ "$pct" =~ ^[0-9]+$ ]] || pct=0
  if (( pct > 100 )); then pct=100; fi
  label="$(printf 'Progress: [%3d%%]' "$pct")"
  size=$((cols - 4 - ${#label}))
  if (( size < 8 )); then size=8; fi
  done=$((pct * size / 100))
  for ((i = 0; i < size; i++)); do
    if (( i < done )); then bar+="#"; else bar+="."; fi
  done
  printf '%s [%s]' "$label" "$bar"
}

progress_draw() {
  local rows cols line label
  [[ "$KLOXO_PROGRESS_ON" -eq 1 && -t 1 ]] || return 0
  rows="$(progress_rows)"
  cols="$(progress_cols)"
  line="$(progress_bar "$KLOXO_PROGRESS_PCT" "$cols")"
  label="$(printf 'Progress: [%3d%%]' "$KLOXO_PROGRESS_PCT")"
  # Save cursor, paint the last row, restore. Green label matches apt.
  printf '\0337\033[%d;1H\033[K\033[42m\033[30m%s\033[0m%s\0338' \
    "$rows" "$label" "${line#"$label"}"
}

progress_region() {
  local rows
  [[ -t 1 ]] || return 0
  rows="$(progress_rows)"
  KLOXO_PROGRESS_ROWS="$rows"
  printf '\n\0337\033[0;%dr\0338\033[1A' "$((rows - 1))"
}

progress_apt_busy() {
  pgrep -x apt-get >/dev/null 2>&1 && return 0
  pgrep -x apt >/dev/null 2>&1 && return 0
  pgrep -x dpkg >/dev/null 2>&1 && return 0
  return 1
}

progress_watch() {
  local busy=0 pct
  # Parent writes the percentage to the state file; this subshell cannot see later variable updates.
  while [[ -f "$KLOXO_PROGRESS_STATE" ]]; do
    pct="$(cat "$KLOXO_PROGRESS_STATE" 2>/dev/null || echo 0)"
    [[ "$pct" =~ ^[0-9]+$ ]] || pct=0
    KLOXO_PROGRESS_PCT="$pct"
    if progress_apt_busy; then
      busy=1
    else
      if [[ "$busy" -eq 1 ]]; then
        busy=0
        progress_region
      fi
      progress_draw
    fi
    sleep 1
  done
}

progress_begin() {
  [[ -t 1 && "${TERM:-}" != "dumb" ]] || return 0
  [[ "$KLOXO_PROGRESS_ON" -eq 0 ]] || return 0
  KLOXO_PROGRESS_ON=1
  KLOXO_PROGRESS_PCT=0
  KLOXO_PROGRESS_STATE="$(mktemp /tmp/kloxo-install-progress.XXXXXX)"
  printf '0\n' > "$KLOXO_PROGRESS_STATE"
  progress_region
  progress_draw
  progress_watch &
  KLOXO_PROGRESS_PID=$!
}

progress_set() {
  local pct="$1"
  [[ "$pct" =~ ^[0-9]+$ ]] || return 0
  if (( pct > 100 )); then pct=100; fi
  KLOXO_PROGRESS_PCT="$pct"
  if [[ -n "${KLOXO_PROGRESS_STATE:-}" ]]; then
    printf '%s\n' "$pct" > "$KLOXO_PROGRESS_STATE" || true
  fi
  progress_draw
}

progress_stop() {
  local rows
  [[ "$KLOXO_PROGRESS_ON" -eq 1 ]] || return 0
  KLOXO_PROGRESS_ON=0
  if [[ -n "${KLOXO_PROGRESS_STATE:-}" ]]; then
    rm -f "$KLOXO_PROGRESS_STATE"
    KLOXO_PROGRESS_STATE=""
  fi
  if [[ -n "${KLOXO_PROGRESS_PID:-}" ]]; then
    kill "$KLOXO_PROGRESS_PID" >/dev/null 2>&1 || true
    wait "$KLOXO_PROGRESS_PID" 2>/dev/null || true
    KLOXO_PROGRESS_PID=""
  fi
  [[ -t 1 ]] || return 0
  rows="$(progress_rows)"
  # Full scroll region again, and clear the reserved last line.
  printf '\033[r\033[%d;1H\033[K' "$rows"
}

elapsed_fmt() {
  local s=$(( $(date +%s) - KLOXO_INSTALL_T0 ))
  printf '%dm%02ds' $((s / 60)) $((s % 60))
}

step() {
  KLOXO_STEP=$((KLOXO_STEP + 1))
  printf '\n==> [%d/%d] %s  (%s)\n' "$KLOXO_STEP" "$KLOXO_STEPS" "$*" "$(elapsed_fmt)" | tee -a "$LOG"
  progress_set $(( (KLOXO_STEP - 1) * 100 / KLOXO_STEPS ))
}

print_banner() {
  local bar
  bar="$(printf '%0.s=' $(seq 1 62))"
  echo
  echo "$bar"
  echo "  Kloxo CP ${KCP_VERSION}"
  echo "  One command. No questions. Full hosting stack."
  echo "  Profile: ${PROFILE}   Type: ${INSTALL_TYPE}"
  echo "  Log: ${LOG}"
  echo "$bar"
  echo
}

ensure_usable_hostname() {
  # Never fail the install for a missing FQDN (Hestia and cPanel often do).
  # If the host is blank/localhost, set a stable local name from the primary IP
  # so TLS key generation and logs have something readable.
  local h ip want
  h="$(hostname -f 2>/dev/null || hostname 2>/dev/null || true)"
  h="${h%%$'\n'*}"
  case "$h" in
    ''|localhost|localhost.localdomain)
      ip="$(hostname -I 2>/dev/null | awk '{print $1}')"
      if [[ -n "$ip" ]]; then
        want="kloxo-$(printf '%s' "$ip" | tr '.:' '--').local"
        if command -v hostnamectl >/dev/null 2>&1; then
          hostnamectl set-hostname "$want" 2>/dev/null || hostname "$want" 2>/dev/null || true
        else
          hostname "$want" 2>/dev/null || true
        fi
        if ! grep -qE "^[[:space:]]*127\.0\.1\.1[[:space:]].*\b${want}\b" /etc/hosts 2>/dev/null; then
          printf '127.0.1.1\t%s\n' "$want" >> /etc/hosts || true
        fi
        log "hostname was '${h:-empty}'; set to ${want}"
      else
        log "warn: hostname is '${h:-empty}' and no IP was found; continuing with IP login"
      fi
      ;;
    *.*)
      : # already an FQDN-ish name
      ;;
    *)
      log "hostname '${h}' has no domain part; panel login still works by IP"
      ;;
  esac
}

warn_busy_panel_ports() {
  local p busy=""
  for p in 7777 7778; do
    if ss -lnt 2>/dev/null | awk '{print $4}' | grep -qE "[:.]${p}\$"; then
      busy="${busy}${busy:+, }${p}"
    fi
  done
  if [[ -n "$busy" ]]; then
    log "warn: panel port(s) ${busy} already listening; install will restart kloxo-web"
  fi
}

wait_unit() {
  local unit="$1" i
  for i in 1 2 3 4 5 6 7 8 9 10; do
    if systemctl is-active --quiet "$unit"; then
      return 0
    fi
    sleep 1
  done
  return 1
}

force_fcgi_tcp() {
  if [[ -f "$ROOT/init/kloxo-php-fpm.conf" ]]; then
    sed -i -E 's|^listen[[:space:]]*=.*|listen = 127.0.0.1:39000|' "$ROOT/init/kloxo-php-fpm.conf"
  fi
  if [[ -f "$ROOT/init/hiawatha.conf" ]]; then
    sed -i -E 's|^[[:space:]]*ConnectTo[[:space:]]*=.*|	ConnectTo = 127.0.0.1:39000|' "$ROOT/init/hiawatha.conf"
    sed -i 's/__fpmdisabled__//g' "$ROOT/init/hiawatha.conf"
  fi
}

print_slave_box() {
  local host="$1" ip="$2" pass="$3"
  local w=70 bar
  bar="+$(printf '%0.s-' $(seq 1 $((w + 2))))+"
  box() { printf '| %-*s |\n' "$w" "$1"; }
  echo
  echo "$bar"
  box "Kloxo CP ${KCP_VERSION} slave is installed."
  box ""
  box "On the master panel: Servers -> Add, then:"
  box "  IP or hostname : ${ip:-$host}"
  box "  Password       : ${pass}"
  box ""
  box "Allow TCP 7779 from the master (TLS 1.2+). Port 7776 stays localhost."
  box "This host has no panel UI on 7777."
  echo "$bar"
  echo
}

print_access_box() {
  local url="$1" alt="$2" user="$3" pass="$4" rec="${5:-}"
  local w=70 bar
  bar="+$(printf '%0.s-' $(seq 1 $((w + 2))))+"
  box() { printf '| %-*s |\n' "$w" "$1"; }
  echo
  echo "$bar"
  box "Kloxo CP ${KCP_VERSION} is installed."
  box ""
  box "Open this address in your browser:"
  box "  ${url}"
  if [[ -n "$alt" && "$alt" != "$url" ]]; then
    box "  ${alt}"
  fi
  box ""
  box "Log in with:"
  box "  Username : ${user}"
  box "  Password : ${pass}"
  box ""
  box "Accept the self-signed certificate warning."
  box "First login requires Change Password, then Mail Setup"
  box "(admin email + dotted mail-server hostname)."
  box ""
  box "If the page does not load, allow TCP 7777 in the firewall."
  box "Password file: /root/kloxo-admin-password (0600)."
  if [[ -n "$rec" ]]; then
    box ""
    box "Recovery console (works with MariaDB/Nginx down):"
    box "  ${url}recovery/"
    box "  Password : ${rec}"
    box "Saved in /root/kloxo-recovery-password (0600)."
  fi
  box ""
  box "Next: change the admin password, then add a client and a domain."
  box "Doctor:  php /opt/kloxo/bin/kloxocp doctor"
  box "Log:     /var/log/kloxo-install.log"
  box "Elapsed: $(elapsed_fmt)"
  echo "$bar"
  echo
}

fresh_wipe() {
  local u unit root_real src_real here_real
  log "fresh: removing the previous Kloxo CP install"

  for unit in kloxo-watchdog kloxo-backend kloxo-web kloxo-php kloxo-wrap kloxo-webcache kloxo-webproxy hiawatha; do
    systemctl disable --now "$unit" >/dev/null 2>&1 || true
  done
  rm -f /etc/systemd/system/kloxo-*.service /etc/systemd/system/multi-user.target.wants/kloxo-*.service \
    /etc/systemd/system/mariadb.service.d/kloxo-restart.conf || true
  systemctl daemon-reload >/dev/null 2>&1 || true
  systemctl reset-failed >/dev/null 2>&1 || true

  if command -v mysql >/dev/null 2>&1 && systemctl is-active --quiet mariadb 2>/dev/null; then
    if mysql --protocol=socket -uroot -e "DROP DATABASE IF EXISTS \`kloxo\`;
        DROP USER IF EXISTS 'kloxo'@'localhost', 'kloxo'@'127.0.0.1', 'kloxo_pma'@'localhost', 'kloxo_pma'@'127.0.0.1';
        FLUSH PRIVILEGES;" >>"$LOG" 2>&1; then
      log "fresh: panel database and accounts dropped"
    else
      log "warn: could not drop the panel database (an old admin password may survive)"
    fi
  else
    log "warn: MariaDB not running or not installed; no panel database dropped"
  fi

  rm -f /etc/fail2ban/jail.d/kloxo-cp.local /etc/fail2ban/filter.d/kloxo-panel.conf \
    /etc/fail2ban/filter.d/kloxo-recovery.conf /etc/logrotate.d/kloxo-auth \
    /etc/logrotate.d/kloxo-domains /etc/cron.d/kloxo-storage /etc/cron.d/kloxo-backup-queue \
    /etc/cron.d/kloxo-app-updates || true
  rm -f /var/lib/kloxo/panel.sqlite /var/lib/kloxo/stats.sqlite \
    /var/lib/kloxo/panel.sqlite-wal /var/lib/kloxo/panel.sqlite-shm \
    /var/lib/kloxo/stats.sqlite-wal /var/lib/kloxo/stats.sqlite-shm || true
  rm -rf /var/lib/kloxo/backup || true
  systemctl reload fail2ban >/dev/null 2>&1 || true

  rm -f /script /usr/bin/lxphp.exe /usr/bin/lphp.exe /usr/local/sbin/kloxocp \
    /usr/local/sbin/kloxo-mail \
    /root/kloxo-admin-password /root/kloxo-recovery-password || true
  # Host-built Hiawatha lives outside the clone (install-hiawatha).
  rm -f /usr/local/lib/kloxo/kloxo-hiawatha /usr/local/lib/kloxo/kloxo-hiawatha.new \
    /usr/local/lib/kloxo/.kloxo-hiawatha-patch || true
  rmdir /usr/local/lib/kloxo 2>/dev/null || true

  if [[ -L "$ROOT" ]]; then
    rm -f "$ROOT"
  elif [[ -d "$ROOT" && -f "$ROOT/bin/kloxocp" && -d "$ROOT/httpdocs" && "$ROOT" =~ ^/[^/]+/[^/]+ ]]; then
    rm -rf "$ROOT"
  elif [[ -e "$ROOT" ]]; then
    die "fresh: $ROOT is not a Kloxo program root; not removing it"
  fi

  # The clone: removed when it is the default one; kept (cleaned) when this script runs from inside it.
  if [[ -d "$SRC/.git" && -f "$SRC/kloxo/bin/kloxocp" ]]; then
    src_real="$(cd "$SRC" && pwd -P)"
    here_real=""
    [[ -n "$HERE" ]] && here_real="$(cd "$HERE" 2>/dev/null && pwd -P || true)"
    if [[ "$src_real" == "$here_real" ]]; then
      git -C "$SRC" clean -fdxq || true
    elif [[ "$src_real" =~ ^/[^/]+/[^/]+ ]]; then
      rm -rf "$src_real"
    fi
  fi
  log "fresh: previous install removed"
}

for a in "$@"; do
  case "$a" in
    --help|-h) usage; exit 0 ;;
    --yes|-y) YES=1 ;;
    --fresh) FRESH=1 ;;
    --force) FORCE=1 ;;
    --dry-run) DRY=1 ;;
    --update) UPDATE=1 ;;
    --with-mail|--profile=full) PROFILE="full"; WITH_MAIL=1 ;;
    --profile=core) PROFILE="core"; WITH_MAIL=0 ;;
    --profile=*) die "unknown profile (use core or full)" ;;
    --slave) INSTALL_TYPE="slave" ;;
    --slave-password=*) INSTALL_TYPE="slave"; SLAVE_PASSWORD="${a#--slave-password=}" ;;
    --src=*) SRC="${a#--src=}" ;;
    --root=*) ROOT="${a#--root=}" ;;
    --branch=*) KLOXO_GIT_BRANCH="${a#--branch=}" ;;
    --repo=*) KLOXO_GIT_URL="${a#--repo=}" ;;
    *) die "unknown option: $a (try --help)" ;;
  esac
done

if [[ "$ROOT" == *..* ]]; then
  die "invalid --root"
fi
if [[ -n "$SRC" && "$SRC" == *..* ]]; then
  die "invalid --src"
fi

HERE=""
if [[ -n "${BASH_SOURCE[0]:-}" && -f "${BASH_SOURCE[0]}" ]]; then
  HERE="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
fi
if [[ -z "$SRC" ]]; then
  if [[ -n "$HERE" && -f "$HERE/kloxo/bin/kloxocp" ]]; then
    SRC="$HERE"
  else
    SRC="$KLOXO_SRC_DEFAULT"
  fi
fi

if [[ "$(id -u)" -eq 0 ]]; then
  mkdir -p /var/log
  LOG="/var/log/kloxo-install.log"
  touch "$LOG"
  chmod 600 "$LOG"
fi

if [[ "$DRY" -eq 1 ]]; then
  cat <<EOF
plan: Kloxo CP ${KCP_VERSION}
  repo    $KLOXO_GIT_URL (branch $KLOXO_GIT_BRANCH)
  src     $SRC
  root    $ROOT
  profile $PROFILE
  type    $INSTALL_TYPE
  fresh   $([ "$FRESH" -eq 1 ] && echo 'yes: previous install is removed first' || echo no)
  sitephp distro latest plus extras from packages.sury.org (install-site-php)
  dns     bind9 enabled (default); knot prepared and disabled
  web     nginx enabled (default); apache2 prepared and disabled
  cache   kloxo-webcache :8080 and kloxo-webproxy :30080 (nginx; no varnish/squid)
  smtp    exim4 default (full); postfix via Switch Program (cannot co-install)
  ftp     pure-ftpd (enabled)
  redis   redis-server (enabled; Rspamd Bayes backend)
  f2b     fail2ban (enabled; jails for SSH, panel, mail, FTP, web auth; nftables bans)
  logwatch packaged; disabled until Security > LogWatch (reports in /var/log/logwatch)
  skip    no SpamAssassin/bogofilter/sqlite apt packages (spam is Rspamd)
  token   $([ -n "${KLOXO_GIT_TOKEN:-}" ] && echo set || echo unset)
EOF
  exit 0
fi

[[ "$(id -u)" -eq 0 ]] || die "run as root (sudo bash install.sh)"

# Non-interactive when there is no TTY (curl|bash, CI, cloud-init).
if [[ ! -t 0 && "$YES" -eq 0 ]]; then
  YES=1
fi

print_banner
ensure_usable_hostname
warn_busy_panel_ports

if [[ "$FRESH" -eq 1 ]]; then
  if [[ "$YES" -ne 1 ]]; then
    [[ -t 0 ]] || die "--fresh deletes the existing panel; run it from a terminal or add --yes"
    printf 'This deletes the existing Kloxo CP install (%s), its panel database and saved passwords.\n' "$ROOT"
    printf 'Customer sites, mail and customer databases are kept. Type YES to continue: '
    read -r answer
    [[ "$answer" == "YES" ]] || die "cancelled"
  fi
  fresh_wipe
fi

export DEBIAN_FRONTEND=noninteractive
# Piped invocation must not let apt/debconf consume the script.
exec </dev/null

os_id=""; os_ver=""; os_pretty=""
if [[ -r /etc/os-release ]]; then
  # shellcheck disable=SC1091
  . /etc/os-release
  os_id="${ID:-}"
  os_ver="${VERSION_ID:-}"
  os_pretty="${PRETTY_NAME:-}"
fi
kloxo_ubuntu_ok() {
  # 24.04 LTS (PHP 8.3) and 26.x (26.04 LTS / 26.10; PHP 8.5).
  [[ "${1:-}" == "ubuntu" ]] || return 1
  case "${2:-}" in
    24.04*|26.*) return 0 ;;
    *) return 1 ;;
  esac
}
kloxo_ubuntu_ok "$os_id" "$os_ver" || die "Ubuntu 24.04 or 26.x required (found ${os_pretty:-unknown})"

for p in /usr/local/cpanel /usr/local/psa /usr/local/ispconfig; do
  [[ -d "$p" ]] && die "another control panel is present at $p"
done

mem_kb=$(awk '/MemTotal:/ {print $2}' /proc/meminfo 2>/dev/null || echo 0)
disk_kb=$(df -Pk / | awk 'NR==2 {print $4}')
if [[ "$mem_kb" -lt 1800000 || "$disk_kb" -lt 10485760 ]]; then
  msg="need ~2 GB RAM and 10 GB free disk (ram_kb=$mem_kb disk_kb=$disk_kb)"
  if [[ "$FORCE" -eq 1 ]]; then
    log "warn: $msg (continuing with --force)"
  else
    die "$msg (pass --force to override)"
  fi
fi

trap 'progress_stop' EXIT
progress_begin
step "Pre-flight checks"
log "Kloxo CP ${KCP_VERSION} install starting $(date -u +%Y-%m-%dT%H:%M:%SZ)"
log "host=$(hostname -f 2>/dev/null || hostname) os=${os_pretty} profile=${PROFILE}"

# A fresh Ubuntu server usually runs unattended-upgrades (or cloud-init apt) for
# the first minutes and holds the dpkg lock. Pause those units for this install
# (restored on EXIT), wait for any in-flight dpkg to finish, and suppress
# needrestart's long "outdated binaries" session scan (not an install hang).
# apt also gets DPkg::Lock::Timeout for every apt/dpkg call.
KLOXO_APT_CONF=/etc/apt/apt.conf.d/99kloxo-install
KLOXO_APT_WAIT="${KLOXO_APT_WAIT:-900}"
KLOXO_PAUSED_APT=0
# Skip needrestart prompts / session scans during every apt-get in this script.
export NEEDRESTART_SUSPEND="${NEEDRESTART_SUSPEND:-1}"
export NEEDRESTART_MODE="${NEEDRESTART_MODE:-a}"
write_apt_conf() {
  printf '%s\n' \
    "// Temporary Kloxo CP install settings (removed when install.sh exits)" \
    "DPkg::Lock::Timeout \"${KLOXO_APT_WAIT}\";" \
    "Acquire::Retries \"3\";" \
    "// Avoid interactive needrestart / kernel hints during install" \
    "DPkg::Options:: \"--force-confdef\";" \
    "DPkg::Options:: \"--force-confold\";" > "$KLOXO_APT_CONF" || true
  # apt-get leaves the fancy bar off; apt turns it on. Fresh install uses apt-get,
  # so ask for the same bottom percentage bar when the output is a terminal.
  if [[ -t 1 && "${TERM:-}" != "dumb" ]]; then
    printf '%s\n' 'Dpkg::Progress-Fancy "1";' >> "$KLOXO_APT_CONF" || true
  fi
  # needrestart reads this when present (Ubuntu cloud images often ship it).
  if [[ -d /etc/needrestart/conf.d ]]; then
    printf '%s\n' \
      "# Temporary Kloxo CP install (removed on EXIT)" \
      "\$nrconf{restart} = 'a';" \
      "\$nrconf{kernelhints} = 0;" \
      "\$nrconf{ucodehints} = 0;" \
      > /etc/needrestart/conf.d/99kloxo-install.conf || true
  fi
}
# Who holds an apt/dpkg lock (for progress logs). Empty if none / unknown.
apt_lock_holder() {
  local f locks pid comm
  locks=(/var/lib/dpkg/lock-frontend /var/lib/dpkg/lock /var/lib/apt/lists/lock /var/cache/apt/archives/lock)
  command -v fuser >/dev/null 2>&1 || { printf ''; return 0; }
  for f in "${locks[@]}"; do
    [[ -e "$f" ]] || continue
    for pid in $(fuser "$f" 2>/dev/null | tr -s '[:space:]' ' '); do
      [[ "$pid" =~ ^[0-9]+$ ]] || continue
      comm="$(ps -o comm= -p "$pid" 2>/dev/null | tr -d '[:space:]' || true)"
      if [[ -n "$comm" ]]; then
        printf '%s (%s)' "$comm" "$pid"
      else
        printf 'pid %s' "$pid"
      fi
      return 0
    done
  done
  printf ''
}
pause_background_apt() {
  [[ "${KLOXO_PAUSED_APT:-0}" -eq 1 ]] && return 0
  log "pausing background apt (unattended-upgrades / apt-daily) so install is not stuck on the dpkg lock"
  # Stop timers first so a new unattended-upgrade cannot start while we wait.
  systemctl stop apt-daily.timer apt-daily-upgrade.timer \
    apt-daily.service apt-daily-upgrade.service >/dev/null 2>&1 || true
  systemctl mask --runtime apt-daily.timer apt-daily-upgrade.timer \
    apt-daily.service apt-daily-upgrade.service >/dev/null 2>&1 || true
  # Stop unattended-upgrades so it releases the lock. Do not kill -9: a mid-
  # flight dpkg would leave a broken package state. systemctl stop waits.
  if systemctl is-active --quiet unattended-upgrades.service 2>/dev/null \
    || pgrep -x unattended-upgr >/dev/null 2>&1; then
    log "stopping unattended-upgrades (finishes the current package job if one is running)"
    systemctl stop unattended-upgrades.service >/dev/null 2>&1 || true
  fi
  systemctl mask --runtime unattended-upgrades.service >/dev/null 2>&1 || true
  KLOXO_PAUSED_APT=1
}
resume_background_apt() {
  [[ "${KLOXO_PAUSED_APT:-0}" -eq 1 ]] || return 0
  systemctl unmask --runtime unattended-upgrades.service \
    apt-daily.service apt-daily-upgrade.service \
    apt-daily.timer apt-daily-upgrade.timer >/dev/null 2>&1 || true
  systemctl start apt-daily.timer apt-daily-upgrade.timer >/dev/null 2>&1 || true
  # Leave unattended-upgrades.service stopped; the timer starts it on schedule.
  rm -f /etc/needrestart/conf.d/99kloxo-install.conf 2>/dev/null || true
  KLOXO_PAUSED_APT=0
}
wait_for_apt_locks() {
  local waited=0 locks held holder
  locks=(/var/lib/dpkg/lock-frontend /var/lib/dpkg/lock /var/lib/apt/lists/lock /var/cache/apt/archives/lock)
  command -v fuser >/dev/null 2>&1 || return 0
  while :; do
    held=0
    for f in "${locks[@]}"; do
      if [[ -e "$f" ]] && fuser "$f" >/dev/null 2>&1; then
        held=1
        break
      fi
    done
    [[ "$held" -eq 0 ]] && return 0
    if [[ "$waited" -ge "$KLOXO_APT_WAIT" ]]; then
      holder="$(apt_lock_holder)"
      die "apt/dpkg is still locked after ${KLOXO_APT_WAIT}s${holder:+ by ${holder}}; try again later"
    fi
    if [[ $((waited % 15)) -eq 0 ]]; then
      holder="$(apt_lock_holder)"
      if [[ -n "$holder" ]]; then
        log "waiting for apt/dpkg lock held by ${holder} ... ${waited}s / ${KLOXO_APT_WAIT}s (normal on a fresh Ubuntu image)"
      else
        log "waiting for apt/dpkg lock ... ${waited}s / ${KLOXO_APT_WAIT}s"
      fi
    fi
    sleep 5
    waited=$((waited + 5))
  done
}
# needrestart / unattended-upgrades can leave a half-written
# /var/cache/apt/srcpkgcache.bin (rename ENOENT / "package cache file is
# corrupted"). Drop the binary caches so the next apt-get update rebuilds them.
repair_apt_cache() {
  local why="${1:-apt cache}"
  log "repairing apt package cache (${why})"
  mkdir -p /var/cache/apt /var/cache/apt/archives/partial /var/lib/apt/lists/partial
  rm -f /var/cache/apt/pkgcache.bin /var/cache/apt/srcpkgcache.bin \
    /var/cache/apt/pkgcache.bin.* /var/cache/apt/srcpkgcache.bin.* \
    /var/cache/apt/*.bin 2>/dev/null || true
  # Stale list metadata often rides with a broken cache after a killed update.
  find /var/lib/apt/lists -mindepth 1 -maxdepth 1 ! -name 'partial' -exec rm -rf {} + 2>/dev/null || true
  apt-get clean >/dev/null 2>&1 || true
}
apt_update() {
  local out rc=0
  wait_for_apt_locks
  repair_apt_cache "pre-update"
  out="$(apt-get update -y 2>&1)" && rc=0 || rc=$?
  printf '%s\n' "$out"
  if [[ "$rc" -eq 0 ]]; then
    return 0
  fi
  if printf '%s\n' "$out" | grep -Eqi 'package cache file is corrupted|Problem renaming the file /var/cache/apt/.*(pkgcache|srcpkgcache)|Unable to parse package file'; then
    log "apt-get update hit a corrupted cache; repairing and retrying"
    wait_for_apt_locks
    repair_apt_cache "update retry"
    if apt-get update -y; then
      return 0
    fi
  fi
  log "warn: apt-get update reported errors; continuing"
  return 0
}
write_apt_conf
pause_background_apt
wait_for_apt_locks

# apt postinst starts packaged daemons. knot would start on 127.0.0.1:53 and
# clash with BIND (which owns port 53) and apache2 would race Nginx on 80/443. policy-rc.d 101
# skips those starts without failing the package; a runtime mask covers
# postinst that calls systemctl directly. BIND, Nginx, and Exim still start.
# Postfix is not installed with Exim (mail-transport-agent conflict).
KLOXO_POLICY_RC=/usr/sbin/policy-rc.d
KLOXO_POLICY_PREV=/usr/sbin/policy-rc.d.kloxo-prev
KLOXO_POLICY_OWNED=0
# Standby servers: knot and apache2 stay off until Switch Program selects them. A
# re-run must not stop one the admin already selected (enabled), so only the
# units that are not enabled now are held, masked and disabled.
KLOXO_STANDBY_UNITS=()
standby_off() {
  local u
  for u in "$@"; do
    if [[ " ${KLOXO_STANDBY_UNITS[*]:-} " == *" $u "* ]]; then
      systemctl disable --now "$u" >/dev/null 2>&1 || true
    fi
  done
}
hold_standby_units() {
  local u
  KLOXO_STANDBY_UNITS=()
  for u in knot apache2; do
    if systemctl is-enabled --quiet "$u" 2>/dev/null; then
      log "$u is enabled (selected in Switch Program): leaving it running"
    else
      KLOXO_STANDBY_UNITS+=("$u")
    fi
  done
  log "holding knot and apache2 until Switch Program selects them"
  if [[ -e "$KLOXO_POLICY_RC" ]] && ! grep -q 'Temporary Kloxo CP policy' "$KLOXO_POLICY_RC" 2>/dev/null; then
    if [[ ! -e "$KLOXO_POLICY_PREV" ]]; then
      mv "$KLOXO_POLICY_RC" "$KLOXO_POLICY_PREV"
    fi
  fi
  cat > "$KLOXO_POLICY_RC" <<'EOF'
#!/bin/sh
# Temporary Kloxo CP policy during install. BIND, Nginx, and Exim stay the listeners.
case "${1:-}" in
  knot|knot.service|knot-resolver|apache2|apache2.service)
    exit 101
    ;;
esac
if [ -x /usr/sbin/policy-rc.d.kloxo-prev ]; then
  exec /usr/sbin/policy-rc.d.kloxo-prev "$@"
fi
exit 0
EOF
  chmod 0755 "$KLOXO_POLICY_RC"
  KLOXO_POLICY_OWNED=1
  for u in "${KLOXO_STANDBY_UNITS[@]:-}"; do
    [[ -n "$u" ]] || continue
    systemctl mask --runtime "$u.service" >/dev/null 2>&1 \
      || systemctl mask "$u.service" >/dev/null 2>&1 \
      || true
  done
}
release_standby_units() {
  progress_stop
  rm -f "$KLOXO_APT_CONF"
  resume_background_apt
  local u
  for u in "${KLOXO_STANDBY_UNITS[@]:-}"; do
    [[ -n "$u" ]] || continue
    systemctl unmask --runtime "$u.service" >/dev/null 2>&1 || true
    systemctl unmask "$u.service" >/dev/null 2>&1 || true
    systemctl reset-failed "$u" >/dev/null 2>&1 || true
  done
  standby_off knot apache2
  if [[ "${KLOXO_POLICY_OWNED:-0}" -eq 1 ]]; then
    rm -f "$KLOXO_POLICY_RC"
    if [[ -e "$KLOXO_POLICY_PREV" ]]; then
      mv "$KLOXO_POLICY_PREV" "$KLOXO_POLICY_RC"
    fi
    KLOXO_POLICY_OWNED=0
  fi
}
trap release_standby_units EXIT
hold_standby_units
progress_begin

# pure-ftpd / rspamd live in universe on Ubuntu cloud images.
ensure_ubuntu_universe() {
  local f changed=0
  for f in /etc/apt/sources.list.d/ubuntu.sources /etc/apt/sources.list; do
    [[ -f "$f" ]] || continue
    if grep -qE '^\s*Components:.*\buniverse\b' "$f" 2>/dev/null \
      || grep -qE '^deb .* universe' "$f" 2>/dev/null; then
      continue
    fi
    if grep -qE '^\s*Components:' "$f" 2>/dev/null; then
      sed -i -E 's/^(Components:.*\bmain\b)(.*)$/\1 universe\2/' "$f" || true
      changed=1
    elif grep -qE '^deb ' "$f" 2>/dev/null; then
      sed -i -E 's/^(deb .* main)( restricted)?(.*)$/\1\2 universe\3/' "$f" || true
      changed=1
    fi
  done
  if [[ "$changed" -eq 1 ]]; then
    log "enabled Ubuntu universe component for pure-ftpd / rspamd"
  fi
}
ensure_ubuntu_universe

drop_dead_ondrej_ppa() {
  # ppa:ondrej/php answers 404 for an Ubuntu release it has no packages for yet; a
  # leftover source file then makes every `apt-get update` exit with an error.
  local f c
  c="${VERSION_CODENAME:-}"
  [[ -n "$c" ]] || return 0
  for f in /etc/apt/sources.list.d/ondrej-*php*.sources /etc/apt/sources.list.d/ondrej-*php*.list; do
    [[ -e "$f" ]] || continue
    if command -v curl >/dev/null 2>&1 \
      && ! curl -fsI --max-time 20 "https://ppa.launchpadcontent.net/ondrej/php/ubuntu/dists/${c}/Release" >/dev/null 2>&1; then
      log "removing $f: ppa:ondrej/php has no packages for Ubuntu ${c}"
      rm -f -- "$f"
    fi
  done
}

step "Installing packages (this takes a few minutes)"
drop_dead_ondrej_ppa
apt_update
# Core: panel + sites + DNS + FTP + Redis (Rspamd Bayes backend). Mail spam is
# Rspamd (full profile), not bogofilter/spamassassin. Panel DB is MariaDB (the
# Sqlite class is mysqli); slave-db.db is PHP serialize — do not apt-install sqlite.
wait_for_apt_locks
apt-get install -y ca-certificates git curl openssl rsync \
  php-cli php-fpm php-mysql php-sqlite3 php-xml php-mbstring php-curl php-zip \
  mariadb-server nginx apache2 bind9 knot knot-dnsutils knot-dnssecutils \
  pure-ftpd redis-server iproute2 traceroute iputils-tracepath ufw imagemagick \
  zip unzip \
  fail2ban python3-systemd nftables logwatch certbot \
  fcgiwrap perl python3 \
  build-essential cmake make gcc pkg-config libssl-dev zlib1g-dev

if [[ "$WITH_MAIL" -eq 1 ]]; then
  # Exim and Postfix both Provide/Conflict mail-transport-agent — never
  # apt-install them in one transaction. Default MTA is Exim; Switch Program
  # smtp=postfix removes Exim and installs Postfix.
  wait_for_apt_locks
  echo "exim4-config exim4/dc_eximconfigconfigtype select none" | debconf-set-selections
  echo "exim4-config exim4/dc_use_split_config boolean false" | debconf-set-selections
  # Stop a leftover postfix unit before Exim lands (apt may remove the package).
  systemctl disable --now postfix 2>/dev/null || true
  apt-get install -y exim4-daemon-heavy \
    dovecot-core dovecot-imapd dovecot-pop3d dovecot-lmtpd \
    dovecot-mysql dovecot-sieve dovecot-managesieved \
    rspamd
  # Dovecot is the default POP3/IMAP program (pg_pop3=dovecot).
  # Rspamd is the default spam filter (pg_spam=rspamd); enable only via Switch Program later.
  systemctl enable dovecot 2>/dev/null || true
  systemctl enable --now rspamd 2>/dev/null || true
  systemctl disable --now spamd 2>/dev/null || true
  systemctl disable --now spamassassin 2>/dev/null || true
  systemctl disable --now postfix 2>/dev/null || true
fi

step "Fetching Kloxo CP source"
log "Hiawatha is not an Ubuntu package; will build pinned 12.4 from source"

clone_url="$KLOXO_GIT_URL"
if [[ -n "${KLOXO_GIT_TOKEN:-}" ]]; then
  case "$KLOXO_GIT_URL" in
    https://github.com/*)
      clone_url="https://x-access-token:${KLOXO_GIT_TOKEN}@${KLOXO_GIT_URL#https://}"
      ;;
  esac
fi

if [[ ! -f "$SRC/kloxo/bin/kloxocp" ]]; then
  if [[ -d "$SRC/.git" ]]; then
    log "updating clone in $SRC"
    git -C "$SRC" fetch --depth 1 origin "$KLOXO_GIT_BRANCH"
    git -C "$SRC" checkout -f -B "$KLOXO_GIT_BRANCH" FETCH_HEAD
    git -C "$SRC" reset --hard FETCH_HEAD
  else
    mkdir -p "$(dirname "$SRC")"
    if [[ -d "$SRC" && -n "$(ls -A "$SRC" 2>/dev/null)" ]]; then
      die "$SRC exists but is not a Kloxo CP tree"
    fi
    log "cloning $KLOXO_GIT_URL ($KLOXO_GIT_BRANCH) -> $SRC"
    if ! git clone --depth 1 --branch "$KLOXO_GIT_BRANCH" "$clone_url" "$SRC"; then
      die "git clone failed from $KLOXO_GIT_URL (check network, or set KLOXO_GIT_TOKEN)"
    fi
  fi
elif [[ -d "$SRC/.git" ]]; then
  log "updating clone in $SRC"
  git -C "$SRC" fetch --depth 1 origin "$KLOXO_GIT_BRANCH"
  git -C "$SRC" checkout -f -B "$KLOXO_GIT_BRANCH" FETCH_HEAD
  git -C "$SRC" reset --hard FETCH_HEAD
fi

if [[ -d "$SRC/.git" ]]; then
  git -C "$SRC" remote set-url origin "$KLOXO_GIT_URL" || true
fi

[[ -f "$SRC/kloxo/bin/kloxocp" ]] || die "clone is missing kloxo/bin/kloxocp"

step "Program layout, TLS keys and system accounts"
mkdir -p /home/kloxo/httpd/cp /home/kloxo/client/admin/__backup /home/kloxo/php-upload \
  /home/kloxo/ssl /home/kloxomail/mail
chmod 1770 /home/kloxo/php-upload || true
if [[ -L "$ROOT" || ! -e "$ROOT" ]]; then
  ln -sfn "$SRC/kloxo" "$ROOT"
elif [[ -d "$ROOT/httpdocs" && -d "$ROOT/bin" ]]; then
  log "using existing program root $ROOT"
  src_kloxo="$(cd "$SRC/kloxo" && pwd)"
  root_real="$(cd "$ROOT" && pwd)"
  if [[ "$root_real" != "$src_kloxo" ]]; then
    log "syncing program files from $SRC/kloxo to $ROOT"
    rsync -a --delete \
      --exclude 'thirdparty/phpMyAdmin/' \
      --exclude 'login/images/user-logo.png' \
      "$SRC/kloxo/httpdocs/" "$ROOT/httpdocs/"
    rsync -a "$SRC/kloxo/bin/" "$ROOT/bin/"
    rsync -a --exclude 'kloxo-phpcgi.pid' --exclude 'kloxo-phpcgi.sock' \
      --exclude 'hiawatha.conf' \
      "$SRC/kloxo/init/" "$ROOT/init/"
  fi
else
  die "$ROOT exists and is not a Kloxo program root"
fi
mkdir -p "$ROOT/etc/conf" "$ROOT/etc/flag" "$ROOT/pid" "$ROOT/log"
install -d -m 0700 /var/lib/kloxo /var/lib/kloxo/backup
install -d -m 0750 /var/log/kloxo /var/log/kloxo/domains /var/run/kloxo
if id -u lxlabs >/dev/null 2>&1; then
  chown lxlabs:lxlabs /var/lib/kloxo /var/lib/kloxo/backup /var/run/kloxo /var/log/kloxo /var/log/kloxo/domains || true
fi
export KLOXO_VAR_LIB=/var/lib/kloxo
if [[ -f "$ROOT/file/logrotate/kloxo-domains" && -d /etc/logrotate.d ]]; then
  install -m 0644 "$ROOT/file/logrotate/kloxo-domains" /etc/logrotate.d/kloxo-domains
fi
if [[ -f "$ROOT/file/cron/kloxo-storage" && -d /etc/cron.d ]]; then
  install -m 0644 "$ROOT/file/cron/kloxo-storage" /etc/cron.d/kloxo-storage
fi
if [[ -f "$ROOT/file/cron/kloxo-backup-queue" && -d /etc/cron.d ]]; then
  install -m 0644 "$ROOT/file/cron/kloxo-backup-queue" /etc/cron.d/kloxo-backup-queue
fi
if [[ -f "$ROOT/file/cron/kloxo-app-updates" && -d /etc/cron.d ]]; then
  install -m 0644 "$ROOT/file/cron/kloxo-app-updates" /etc/cron.d/kloxo-app-updates
fi

if ! id -u lxlabs >/dev/null 2>&1; then
  useradd --system --home /home/kloxo --shell /usr/sbin/nologin --user-group lxlabs
fi
chown -R lxlabs:lxlabs /home/kloxo /home/kloxomail || true
ln -sfn "$ROOT/pscript" /script
ln -sfn "$ROOT/init/php-cli.sh" /usr/bin/lxphp.exe
ln -sfn "$ROOT/init/php-cli.sh" /usr/bin/lphp.exe
ln -sfn "$ROOT/bin/kloxocp" /usr/local/sbin/kloxocp
ln -sfn "$ROOT/bin/mail/kloxo-mail" /usr/local/sbin/kloxo-mail
chmod +x "$ROOT/init/php-cli.sh" "$ROOT/bin/kloxocp" \
  "$ROOT/bin/mail/kloxo-mail" \
  "$ROOT/init/kloxo-backend.sh" \
  "$ROOT/bin/install/generate-tls-keys" \
  "$ROOT/bin/install/init-panel-db" \
  "$ROOT/bin/install/init-slave" \
  "$ROOT/bin/install/install-hiawatha" \
  "$ROOT/bin/install/install-phpmyadmin" \
  "$ROOT/bin/install/install-site-php" \
  "$ROOT/bin/install/run-site-php-job" \
  "$ROOT/bin/storage/kloxo-migrate" \
  "$ROOT/bin/storage/kloxo-regen" \
  "$ROOT/bin/storage/kloxo-stats" \
  "$ROOT/bin/storage/kloxo-logclean" \
  "$ROOT/bin/storage/kloxo-backup-sqlite" || true

php_ext_loaded() {
  local bin="${1:-php}" ext="${2:-pdo_sqlite}"
  command -v "$bin" >/dev/null 2>&1 || return 1
  "$bin" -r "exit(extension_loaded('$ext') ? 0 : 1);" >/dev/null 2>&1
}

# Panel SQLite (init-panel-db / kloxo-backend) needs pdo_sqlite.
# PHP Used may point /usr/bin/php at a Sury series without pdo_sqlite; pin a
# working binary under $ROOT/etc/path/php so backend/CLI stay on panel PHP.
pin_panel_php() {
  local bin="${1:-}"
  [[ -n "$bin" && -x "$bin" ]] || return 1
  mkdir -p "$ROOT/etc/path"
  printf '%s\n' "$bin" > "$ROOT/etc/path/php"
  log "pinned panel PHP: $bin"
}

ensure_installer_php() {
  local ver p pkgs=()
  # Install phpX.Y-sqlite3 for every installed CLI series (PHP Used may leave
  # /usr/bin/php on 8.6 without the driver while 8.5 still has it).
  for p in /usr/bin/php8.3 /usr/bin/php8.5 /usr/bin/php8.4 /usr/bin/php8.6 /usr/bin/php; do
    [[ -x "$p" ]] || continue
    ver="$("$p" -r 'echo PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION;' 2>/dev/null || true)"
    [[ "$ver" =~ ^[0-9]+\.[0-9]+$ ]] || continue
    if ! php_ext_loaded "$p" pdo_sqlite; then
      pkgs+=("php${ver}-sqlite3" "php${ver}-mysql")
    fi
  done
  if ((${#pkgs[@]} > 0)); then
    wait_for_apt_locks
    # shellcheck disable=SC2068
    apt-get install -y ${pkgs[@]} \
      || log "warn: could not apt-get install ${pkgs[*]}"
  fi
  # Prefer distro panel PHP with sqlite; pin it for php-cli / backend / FPM.
  for p in /usr/bin/php8.3 /usr/bin/php8.5 /usr/bin/php8.4 /usr/bin/php8.6 /usr/bin/php; do
    if [[ -x "$p" ]] && php_ext_loaded "$p" pdo_sqlite; then
      pin_panel_php "$p"
      return 0
    fi
  done
  die "PHP PDO sqlite driver missing (apt-get install php8.3-sqlite3 php8.5-sqlite3). PHP Used may have switched /usr/bin/php to a version without sqlite3."
}

# Always run panel tools with a PHP that has pdo_sqlite (not bare `php` after
# PHP Used / Sury). Prefer the wrapper once the tree is laid out.
run_panel_php() {
  if [[ -x "${ROOT:-/opt/kloxo}/init/php-cli.sh" ]]; then
    "${ROOT:-/opt/kloxo}/init/php-cli.sh" "$@"
  elif [[ -x /usr/bin/lxphp.exe ]]; then
    /usr/bin/lxphp.exe "$@"
  else
    command php "$@"
  fi
}

if [[ ! -f "$ROOT/init/backend.key" ]]; then
  run_panel_php "$ROOT/bin/install/generate-tls-keys" --root="$ROOT" --hostname="$(hostname -f 2>/dev/null || hostname)"
fi
if [[ -f "$ROOT/file/ssl/default.pem" && ! -f "$ROOT/etc/program.pem" ]]; then
  install -m 0600 "$ROOT/file/ssl/default.pem" "$ROOT/etc/program.pem"
fi
if [[ -f "$ROOT/etc/program.pem" ]]; then
  chown lxlabs:lxlabs "$ROOT/etc/program.pem" || true
  chmod 0600 "$ROOT/etc/program.pem"
fi

install -d -m 0755 "$ROOT/init" "$ROOT/log" "$ROOT/session" "$ROOT/pid" "$ROOT/etc/slavedb"
if id -u lxlabs >/dev/null 2>&1; then
  chown lxlabs:lxlabs "$ROOT/log" "$ROOT/session" "$ROOT/pid" || true
  # Panel FPM (lxlabs) writes etc/slavedb/contactemail on Mail Setup / profile save.
  chown -R lxlabs:lxlabs "$ROOT/etc/slavedb" || true
  chmod 0750 "$ROOT/etc/slavedb" || true
fi

wait_mariadb() {
  local i
  for i in $(seq 1 20); do
    if mariadb --protocol=socket -u root -e 'SELECT 1' >/dev/null 2>&1 \
      || mysql --protocol=socket -u root -e 'SELECT 1' >/dev/null 2>&1; then
      return 0
    fi
    sleep 1
  done
  return 1
}

enable_ufw() {
  # Host firewall on by default: UFW over nftables/iptables-nft. Allow the
  # public panel port 7777 first. 7778 stays listening for the local watchdog
  # and is allowed only from localhost.
  if ! command -v ufw >/dev/null 2>&1; then
    log "warn: ufw not installed; skip enable"
    return 0
  fi
  local ufw_php="${ROOT}/httpdocs/lib/php/kloxo_ufw.php"
  if [[ -f "$ufw_php" ]] && command -v php >/dev/null 2>&1; then
    if php -r 'require $argv[1]; $r = KloxoUfw::enable(); fwrite(STDOUT, (string)($r["out"] ?? "")); exit(!empty($r["ok"]) ? 0 : 1);' \
      "$ufw_php"; then
      log "UFW enabled (7777 public, 7778 localhost only)"
      return 0
    fi
    log "warn: KloxoUfw::enable failed; trying ufw CLI"
  fi
  local p n i
  for p in 21 22 25 80 110 143 443 465 587 993 995 7777 8080 30080; do
    ufw allow "${p}/tcp" >/dev/null 2>&1 || true
  done
  ufw allow 53/tcp >/dev/null 2>&1 || true
  ufw allow 53/udp >/dev/null 2>&1 || true
  ufw allow from 127.0.0.1 to any port 7778 proto tcp comment 'Kloxo CP panel HTTP, localhost only' >/dev/null 2>&1 || true
  ufw allow from ::1 to any port 7778 proto tcp comment 'Kloxo CP panel HTTP, localhost only' >/dev/null 2>&1 || true
  for i in 1 2 3 4 5 6 7 8; do
    n="$(ufw status numbered 2>/dev/null | sed -n 's/^\[\{0,1\}[[:space:]]*\([0-9][0-9]*\)\].*7778\/tcp.*ALLOW IN.*Anywhere.*/\1/p' | head -1)"
    if [[ -z "$n" ]]; then
      break
    fi
    ufw --force delete "$n" >/dev/null 2>&1 || break
  done
  if ufw --force enable >/dev/null 2>&1; then
    log "UFW enabled via CLI (7777 public, 7778 localhost only)"
  else
    log "warn: ufw --force enable failed"
  fi
}

# Metadata lock waits default to a day. phpMyAdmin SHOW TABLE STATUS then
# pins a panel PHP-FPM worker and every :7777 page stops answering.
install_mariadb_lockwait() {
  local dest=/etc/mysql/mariadb.conf.d/99-kloxo-lockwait.cnf
  local tmp
  tmp="$(mktemp)"
  cat > "$tmp" <<'CNF'
# Kloxo CP: fail a metadata lock wait instead of hanging phpMyAdmin.
[mysqld]
lock_wait_timeout = 15
CNF
  if [[ -f "$dest" ]] && cmp -s "$tmp" "$dest"; then
    rm -f "$tmp"
    return 0
  fi
  install -d -m 0755 /etc/mysql/mariadb.conf.d
  install -m 0644 "$tmp" "$dest"
  rm -f "$tmp"
  if systemctl is-active --quiet mariadb 2>/dev/null; then
    systemctl restart mariadb 2>/dev/null || true
  fi
}

# MariaDB holds the panel data: bring it back by itself after a crash.
# (The recovery console at /recovery/ covers the case where it stays down.)
install_restart_dropins() {
  install -d -m 0755 /etc/systemd/system/mariadb.service.d
  cat > /etc/systemd/system/mariadb.service.d/kloxo-restart.conf <<'DROPIN'
[Service]
Restart=on-failure
RestartSec=5s
DROPIN
  chmod 0644 /etc/systemd/system/mariadb.service.d/kloxo-restart.conf
  systemctl daemon-reload 2>/dev/null || true
}

enable_default_stack() {
  install_restart_dropins
  # Default SQL is MariaDB only. Do not enable mysql/mysqld by name (aliases of
  # mariadb on Ubuntu; a separate mysql-server package stays stopped until the
  # admin starts it from Services).
  systemctl enable --now nginx mariadb named 2>/dev/null \
    || systemctl enable --now nginx mariadb bind9 2>/dev/null || true
  systemctl enable --now redis-server 2>/dev/null \
    || systemctl enable --now redis 2>/dev/null || true
  systemctl enable --now pure-ftpd 2>/dev/null || true
  systemctl reset-failed knot apache2 postfix 2>/dev/null || true
  standby_off knot apache2
  # Default MTA is Exim (full profile). Never leave a preinstalled Postfix
  # unit enabled alongside Exim (mail-transport-agent conflict / dual listeners).
  systemctl disable --now postfix 2>/dev/null || true
  # If Oracle/community mysql.service is a distinct unit (not mariadb), leave it stopped.
  if systemctl cat mysql >/dev/null 2>&1; then
    frag_mysql="$(systemctl show -p FragmentPath --value mysql 2>/dev/null || true)"
    frag_maria="$(systemctl show -p FragmentPath --value mariadb 2>/dev/null || true)"
    if [[ -n "$frag_mysql" && -n "$frag_maria" && "$frag_mysql" != "$frag_maria" ]]; then
      systemctl disable --now mysql 2>/dev/null || true
    fi
  fi
  enable_ufw
}

prepare_apache() {
  chmod 0755 "$ROOT/bin/install/install-apache" || true
  run_panel_php "$ROOT/bin/install/install-apache" --root="$ROOT" \
    || log "warn: install-apache failed; Switch Program can retry"
  standby_off apache2
  systemctl enable --now nginx 2>/dev/null || true
}

# Ubuntu nginx starts on the distro default site (/var/www/html). Load the
# Kloxo include and rebuild domain vhosts so Host headers reach the sites.
prepare_nginx_sites() {
  local phpbin="$ROOT/init/php-cli.sh"
  if [[ ! -x "$phpbin" ]]; then
    phpbin="$(command -v php || true)"
  fi
  if [[ -z "$phpbin" ]]; then
    log "warn: no PHP to prepare nginx site configs"
    return 0
  fi
  "$phpbin" -r 'require $argv[1]; kloxo_nginx_ubuntu_prepare($argv[2]);' \
    "$ROOT/httpdocs/lib/php/kloxo_web.php" "$ROOT" \
    || log "warn: nginx include prepare failed"
  if [[ -f "$ROOT/pscript/fixweb" ]]; then
    sh "$ROOT/pscript/fixweb" --target=all --nolog \
      || log "warn: fixweb failed; domain vhosts may be missing"
  fi
  if command -v nginx >/dev/null 2>&1; then
    if nginx -t >/dev/null 2>&1; then
      systemctl reload nginx 2>/dev/null || systemctl restart nginx 2>/dev/null || true
    else
      log "warn: nginx -t failed after site config rebuild"
      nginx -t || true
    fi
  fi
}

prepare_webfront() {
  chmod 0755 "$ROOT/bin/install/install-webfront" "$ROOT/bin/install/install-webcache" \
    "$ROOT/pscript/restart-webcache" "$ROOT/pscript/restart-webproxy" || true
  run_panel_php "$ROOT/bin/install/install-webfront" --root="$ROOT" \
    || log "warn: install-webfront failed; webcache/webproxy stay down"
}

prepare_knot() {
  chmod 0755 "$ROOT/bin/install/install-knot" || true
  # Ubuntu 24.04+ ships kzonecheck in knot-dnssecutils, not knot-dnsutils.
  if [[ ! -x /usr/sbin/knotc && ! -x /usr/bin/knotc ]] \
    || [[ ! -x /usr/sbin/kzonecheck && ! -x /usr/bin/kzonecheck ]]; then
    wait_for_apt_locks
    apt-get install -y knot knot-dnsutils knot-dnssecutils \
      || log "warn: could not apt-get install knot knot-dnsutils knot-dnssecutils"
  fi
  run_panel_php "$ROOT/bin/install/install-knot" --root="$ROOT" \
    || log "warn: install-knot failed; Switch Program can retry"
  standby_off knot
}

install_backend() {
  chmod 0755 "$ROOT/init/kloxo-backend.sh" || true
  install -m 0644 "$ROOT/init/kloxo-backend.service" /etc/systemd/system/kloxo-backend.service
  systemctl daemon-reload
  systemctl enable kloxo-backend >/dev/null 2>&1 || true
  systemctl restart kloxo-backend || systemctl start kloxo-backend || true
  wait_unit kloxo-backend || log "warn: kloxo-backend is not active"
}

# Address of the person running this installer (SSH session), so Fail2Ban
# never bans the installer's own connection.
installer_client_ip() {
  local ip=""
  if [[ -n "${SSH_CLIENT:-}" ]]; then
    ip="${SSH_CLIENT%% *}"
  elif [[ -n "${SSH_CONNECTION:-}" ]]; then
    ip="${SSH_CONNECTION%% *}"
  else
    ip="$(who -m 2>/dev/null | sed -n 's/.*(\([0-9a-fA-F:.]*\)).*/\1/p' | head -n 1)"
  fi
  if [[ "$ip" =~ ^[0-9a-fA-F:.]+$ ]]; then
    printf '%s' "$ip"
  fi
}

# Fail2Ban: bans addresses that keep failing logins (SSH, panel, mail, FTP, web
# auth). Jails come from etc/conf/fail2ban.json and are managed in the panel
# under Security > Fail2Ban. Bans use nftables, not the UFW rule list.
prepare_fail2ban() {
  chmod 0755 "$ROOT/bin/install/install-fail2ban" || true
  if ! command -v fail2ban-client >/dev/null 2>&1; then
    log "warn: fail2ban is not installed; skipping"
    return 0
  fi
  local cip args=()
  cip="$(installer_client_ip)"
  [[ -n "$cip" ]] && args+=("--ignore-ip=$cip")
  touch "$ROOT/log/auth-failures.log" 2>/dev/null || true
  chmod 0664 "$ROOT/log/auth-failures.log" 2>/dev/null || true
  chown lxlabs:lxlabs "$ROOT/log/auth-failures.log" 2>/dev/null || true
  run_panel_php "$ROOT/bin/install/install-fail2ban" --root="$ROOT" "${args[@]}" \
    || log "warn: install-fail2ban failed; Security > Fail2Ban can retry (Reload)"
}

# LogWatch: package installed by default; schedule stays off until the admin
# enables it under Security > LogWatch. Settings in etc/conf/logwatch.json;
# saved reports under /var/log/logwatch/ (Log Manager → LogWatch).
# FileGator serves the panel File Manager on loopback. The panel signs the
# current user in; the FileGator login form is not used.
prepare_filegator() {
  chmod 0755 "$ROOT/bin/install/install-filegator" || true
  run_panel_php "$ROOT/bin/install/install-filegator" --root="$ROOT" \
    || log "warn: install-filegator failed; File Manager keeps the previous list until it is installed"
}

prepare_logwatch() {
  chmod 0755 "$ROOT/bin/install/install-logwatch" "$ROOT/bin/logwatch/kloxo-logwatch" || true
  if ! command -v logwatch >/dev/null 2>&1; then
    log "warn: logwatch is not installed; skipping"
    return 0
  fi
  run_panel_php "$ROOT/bin/install/install-logwatch" --root="$ROOT" \
    || log "warn: install-logwatch failed; Security > LogWatch can retry (Update)"
}

# Restarts crashed or unresponsive server applications (nginx, mariadb, bind9,
# exim4, dovecot, php-fpm, ...). Its own systemd service: it needs neither the
# panel nor MariaDB. Units stopped from the panel are left alone.
install_watchdog() {
  chmod 0755 "$ROOT/bin/kloxo-watchdog" || true
  install -d -m 0755 "$ROOT/var/watchdog" "$ROOT/log"
  install -m 0644 "$ROOT/init/kloxo-watchdog.service" /etc/systemd/system/kloxo-watchdog.service
  systemctl daemon-reload
  systemctl enable kloxo-watchdog >/dev/null 2>&1 || true
  systemctl restart kloxo-watchdog || systemctl start kloxo-watchdog || true
  wait_unit kloxo-watchdog || log "warn: kloxo-watchdog is not active"
}

# Visitor stats: aggregate domain access logs into stats.sqlite every 5 minutes.
install_stats_timer() {
  chmod 0755 "$ROOT/bin/storage/kloxo-stats" || true
  install -d -m 0750 -o www-data -g www-data /var/log/kloxo/domains 2>/dev/null \
    || mkdir -p /var/log/kloxo/domains
  install -d -m 0750 /var/lib/kloxo
  if [[ -f "$ROOT/file/logrotate/kloxo-domains" ]]; then
    install -m 0644 "$ROOT/file/logrotate/kloxo-domains" /etc/logrotate.d/kloxo-domains
  fi
  install -m 0644 "$ROOT/init/kloxo-stats.service" /etc/systemd/system/kloxo-stats.service
  install -m 0644 "$ROOT/init/kloxo-stats.timer" /etc/systemd/system/kloxo-stats.timer
  systemctl daemon-reload
  systemctl enable --now kloxo-stats.timer >/dev/null 2>&1 || true
  # Seed schema / first pass (safe if no domains yet).
  run_panel_php "$ROOT/bin/storage/kloxo-stats" >/dev/null 2>&1 \
    || php "$ROOT/bin/storage/kloxo-stats" >/dev/null 2>&1 \
    || log "warn: initial kloxo-stats run deferred"
}

# Update check: every night look at the repository; a newer MINOR version (same release, e.g.
# 10.1-...) is installed with `kloxocp upcp` in the background, a major one waits for the admin
# (switch: Update > Automatic Updates).
install_selfupdate_timer() {
  chmod 0755 "$ROOT/bin/kloxo-selfupdate" || true
  install -d -m 0755 "$ROOT/var/update"
  install -m 0644 "$ROOT/init/kloxo-selfupdate.service" /etc/systemd/system/kloxo-selfupdate.service
  install -m 0644 "$ROOT/init/kloxo-selfupdate.timer" /etc/systemd/system/kloxo-selfupdate.timer
  systemctl daemon-reload
  systemctl enable --now kloxo-selfupdate.timer >/dev/null 2>&1 \
    || log "warn: kloxo-selfupdate.timer not enabled"
}

if [[ "$INSTALL_TYPE" == "slave" ]]; then
  slave_pw="${SLAVE_PASSWORD:-${KLOXO_SLAVE_PASSWORD:-}}"
  if [[ -z "$slave_pw" ]]; then
    die "slave install needs --slave-password= or KLOXO_SLAVE_PASSWORD"
  fi
  if [[ ${#slave_pw} -lt 8 ]]; then
    die "slave password must be at least 8 characters"
  fi
  KLOXO_SLAVE_PASSWORD="$slave_pw" php "$ROOT/bin/install/init-slave" \
    --root="$ROOT" --password-env=KLOXO_SLAVE_PASSWORD
  enable_default_stack
  prepare_apache
  prepare_webfront
  prepare_knot
  log "installing site PHP (distro latest plus extras from packages.sury.org) on this slave"
  if ! bash "$ROOT/bin/install/install-site-php" --root="$ROOT"; then
    log "warn: extra site PHP versions failed; Webserver Configure can retry"
  fi
  install_backend
  install_watchdog
  install_stats_timer
  install_selfupdate_timer
  prepare_fail2ban
  prepare_logwatch
  prepare_filegator
  prepare_nginx_sites
  host="$(hostname -f 2>/dev/null || hostname)"
  ip="$(hostname -I 2>/dev/null | awk '{print $1}')"
  print_slave_box "$host" "$ip" "$slave_pw" | tee -a "$LOG"
  exit 0
fi

php_fpm=""
# Prefer FPM that matches a CLI with pdo_sqlite (same order as php-cli.sh).
for ver in 8.3 8.5 8.4 8.6; do
  if [[ -x "/usr/bin/php${ver}" ]] && php_ext_loaded "/usr/bin/php${ver}" pdo_sqlite \
    && [[ -x "/usr/sbin/php-fpm${ver}" ]]; then
    php_fpm="/usr/sbin/php-fpm${ver}"
    pin_panel_php "/usr/bin/php${ver}"
    break
  fi
done
if [[ -z "$php_fpm" ]]; then
  for p in /usr/sbin/php-fpm8.5 /usr/sbin/php-fpm8.4 /usr/sbin/php-fpm8.3 /usr/sbin/php-fpm8.6 /usr/sbin/php-fpm; do
    if [[ -x "$p" ]]; then
      php_fpm="$p"
      break
    fi
  done
fi
chmod +x "$ROOT/init/kloxo-php-fpm.sh" || true
if [[ -z "$php_fpm" ]]; then
  die "no php-fpm binary (install php-fpm)"
fi
force_fcgi_tcp
if ! "$php_fpm" -y "$ROOT/init/kloxo-php-fpm.conf" --fpm-config "$ROOT/init/kloxo-php-fpm.conf" -t; then
  die "php-fpm rejected $ROOT/init/kloxo-php-fpm.conf ($php_fpm -t)"
fi
rm -f "$ROOT/init/kloxo-phpcgi.pid" "$ROOT/init/kloxo-phpcgi.sock"
cp -a "$ROOT/init/kloxo-php.service" /etc/systemd/system/kloxo-php.service
systemctl daemon-reload
systemctl enable kloxo-php >/dev/null
if ! systemctl start kloxo-php || ! wait_unit kloxo-php; then
  log "kloxo-php notify start failed; retrying as Type=simple"
  sed -i 's/^Type=notify/Type=simple/' /etc/systemd/system/kloxo-php.service
  systemctl daemon-reload
  systemctl reset-failed kloxo-php 2>/dev/null || true
  systemctl start kloxo-php || true
  wait_unit kloxo-php || log "warn: kloxo-php still not active (will retry after Hiawatha)"
fi

step "Building panel web server (Hiawatha 12.4)"
log "building Hiawatha 12.4 from source (not in Ubuntu apt)"
bash "$ROOT/bin/install/install-hiawatha" --root="$ROOT"

step "Starting Nginx, MariaDB, DNS, FTP, Redis and UFW"
enable_default_stack
prepare_apache
prepare_webfront

if ! wait_mariadb; then
  die "MariaDB is not accepting unix_socket logins as root"
fi
install_mariadb_lockwait
prepare_knot
ensure_installer_php

step "Creating panel database and admin login"
# Re-running the installer on an existing panel must not reset the admin UI
# password. The login hash lives in panel.sqlite (not MariaDB kloxo.client).
# Keep it unless KLOXO_ADMIN_PASSWORD is given.
keep_admin=0
if [[ -z "${KLOXO_ADMIN_PASSWORD:-}" ]] \
  && [[ -s /var/lib/kloxo/panel.sqlite || -s "$ROOT/var/lib/kloxo/panel.sqlite" ]]; then
  keep_admin=1
fi
admin_env="${KLOXO_ADMIN_PASSWORD:-admin}"
if [[ "$admin_env" != "admin" && ${#admin_env} -lt 8 ]]; then
  die "admin password must be at least 8 characters (or the default admin)"
fi
if [[ "$keep_admin" -eq 1 ]]; then
  log "existing install: keeping the current admin password (set KLOXO_ADMIN_PASSWORD to change it)"
  run_panel_php "$ROOT/bin/install/init-panel-db" \
      --root="$ROOT" --keep-admin-password --db-rootuser=root
else
  install -d -m 0700 /root
  printf '%s\n' "$admin_env" > /root/kloxo-admin-password
  chmod 600 /root/kloxo-admin-password
  KLOXO_ADMIN_PASSWORD="$admin_env" run_panel_php "$ROOT/bin/install/init-panel-db" \
      --root="$ROOT" --admin-password-env=KLOXO_ADMIN_PASSWORD --db-rootuser=root
fi
if id -u lxlabs >/dev/null 2>&1; then
  chown -R lxlabs:lxlabs "$ROOT/etc/conf" || true
  chmod 0750 "$ROOT/etc/conf" || true
  if [[ -f "$ROOT/etc/conf/kloxo.pass" ]]; then
    chmod 0640 "$ROOT/etc/conf/kloxo.pass"
  fi
  if [[ -f "$ROOT/etc/conf/pma.pass" ]]; then
    chmod 0640 "$ROOT/etc/conf/pma.pass"
  fi
  chown -R lxlabs:lxlabs /var/lib/kloxo || true
  chmod 0750 /var/lib/kloxo || true
  [[ -f /var/lib/kloxo/panel.sqlite ]] && chmod 0600 /var/lib/kloxo/panel.sqlite
  [[ -f /var/lib/kloxo/stats.sqlite ]] && chmod 0600 /var/lib/kloxo/stats.sqlite
fi
run_panel_php "$ROOT/bin/storage/kloxo-migrate" >/dev/null 2>&1 || true
log "panel schema ready"

# Recovery console login (a file, not the database): created on first install,
# kept on re-runs. The password is shown once in the final box.
recovery_pw=""
if id -u lxlabs >/dev/null 2>&1; then
  install -d -m 0700 -o lxlabs -g lxlabs "$ROOT/var/recovery"
else
  install -d -m 0700 "$ROOT/var/recovery"
fi
if [[ ! -s "$ROOT/etc/conf/recovery.json" ]]; then
  if recovery_pw="$(run_panel_php "$ROOT/bin/kloxocp" recovery-password --generate --raw --root="$ROOT")" && [[ -n "$recovery_pw" ]]; then
    install -d -m 0700 /root
    printf '%s\n' "$recovery_pw" > /root/kloxo-recovery-password
    chmod 600 /root/kloxo-recovery-password
    log "recovery console password created (/root/kloxo-recovery-password)"
  else
    recovery_pw=""
    log "warn: could not create the recovery console password; run: /opt/kloxo/init/php-cli.sh $ROOT/bin/kloxocp recovery-password --generate"
  fi
else
  log "recovery console password kept (unchanged)"
fi

bash "$ROOT/bin/install/install-phpmyadmin" --root="$ROOT"
log "installing site PHP (distro latest plus extras from packages.sury.org); panel kloxo-php is unchanged"
if ! bash "$ROOT/bin/install/install-site-php" --root="$ROOT"; then
  log "warn: extra site PHP versions failed; Webserver Configure can retry"
fi
# Site PHP / PHP Used may switch /usr/bin/php to a series without sqlite —
# re-pin panel PHP and restart FPM/backend so login and password change work.
ensure_installer_php
force_fcgi_tcp
systemctl reset-failed kloxo-php kloxo-backend 2>/dev/null || true
rm -f "$ROOT/init/kloxo-phpcgi.pid" "$ROOT/init/kloxo-phpcgi.sock"
systemctl restart kloxo-php || true
systemctl try-restart kloxo-backend 2>/dev/null || systemctl restart kloxo-backend 2>/dev/null || true
if ! wait_unit kloxo-php; then
  sed -i 's/^Type=notify/Type=simple/' /etc/systemd/system/kloxo-php.service
  systemctl daemon-reload
  systemctl reset-failed kloxo-php 2>/dev/null || true
  systemctl restart kloxo-php || true
fi
if ! wait_unit kloxo-php; then
  journalctl -u kloxo-php -n 40 --no-pager || true
  "$php_fpm" --fpm-config "$ROOT/init/kloxo-php-fpm.conf" -t || true
  die "kloxo-php is not active"
fi
fpm_ready=0
for i in 1 2 3 4 5 6 7 8 9 10; do
  if ss -lnt 2>/dev/null | grep -q ':39000' || netstat -lnt 2>/dev/null | grep -q ':39000'; then
    fpm_ready=1
    break
  fi
  sleep 1
done
if [[ "$fpm_ready" -ne 1 ]]; then
  journalctl -u kloxo-php -n 40 --no-pager || true
  die "kloxo-php is active but not listening on 127.0.0.1:39000"
fi
mkdir -p "$ROOT/var/hiawatha/upload" /usr/local/var/lib/hiawatha/upload
if id -u lxlabs >/dev/null 2>&1; then
  chown lxlabs:lxlabs "$ROOT/var/hiawatha" "$ROOT/var/hiawatha/upload" \
    /usr/local/var/lib/hiawatha /usr/local/var/lib/hiawatha/upload || true
fi
# Hiawatha caches a dead FastCGI backend; always bounce it after FPM is listening.
systemctl reset-failed kloxo-web 2>/dev/null || true
systemctl restart kloxo-web || systemctl start kloxo-web || true
if ! wait_unit kloxo-web; then
  journalctl -u kloxo-web -n 40 --no-pager || true
  die "kloxo-web is not active"
fi
ping=""
if command -v curl >/dev/null 2>&1; then
  ping="$(curl -sS --max-time 8 http://127.0.0.1:7778/fcgi-ping.php 2>/dev/null || true)"
fi
if [[ "$ping" != *ok* ]]; then
  log "warn: FastCGI ping did not return ok (kloxo-php/kloxo-web logs follow)"
  journalctl -u kloxo-php -n 20 --no-pager || true
  journalctl -u kloxo-web -n 20 --no-pager || true
  ss -lnt 2>/dev/null | grep 39000 || true
fi

step "Health check and finishing"
export KLOXO_ROOT="$ROOT"
export KLOXO_PHP="${KLOXO_PHP:-/usr/bin/php}"
if [[ -f "$SRC/tests/p2/test_boot.php" ]]; then
  php "$SRC/tests/p2/test_boot.php" >/dev/null || log "warn: boot smoke did not pass"
fi

run_panel_php "$ROOT/bin/kloxocp" doctor --root="$ROOT" >/dev/null || true

install_backend
install_watchdog
install_stats_timer
install_selfupdate_timer
prepare_fail2ban
prepare_logwatch
prepare_filegator
prepare_nginx_sites

host="$(hostname -f 2>/dev/null || hostname)"
ip="$(hostname -I 2>/dev/null | awk '{print $1}')"
url="https://${ip:-$host}:7777/"
alt=""
if [[ -n "$ip" && -n "$host" ]]; then
  alt="https://${host}:7777/"
fi
if [[ "$keep_admin" -eq 1 ]]; then
  progress_set 100
  progress_stop
  print_access_box "$url" "$alt" "admin" "(unchanged: your current admin password)" "$recovery_pw" | tee -a "$LOG"
else
  progress_set 100
  progress_stop
  print_access_box "$url" "$alt" "admin" "$admin_env" "$recovery_pw" | tee -a "$LOG"
fi
exit 0
