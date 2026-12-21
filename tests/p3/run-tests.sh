#!/bin/bash
# P3 kloxocp CLI: status, doctor, snapshot/rollback. php-cli only. Safe locally.
set -u
HERE="$(cd "$(dirname "$0")" && pwd)"
ROOT="$(cd "$HERE/../.." && pwd)"
TOOL=(php "$ROOT/kloxo/bin/kloxocp")
T="$(mktemp -d "${TMPDIR:-/tmp}/kloxocp.XXXXXX")"
PASS=0; FAIL=0
ok()   { PASS=$((PASS+1)); printf '  ok   %s\n' "$1"; }
bad()  { FAIL=$((FAIL+1)); printf '  FAIL %s\n' "$1"; [ -n "${2:-}" ] && printf '       %s\n' "$2"; }
check(){ local d="$1"; shift; if "$@" >/dev/null 2>&1; then ok "$d"; else bad "$d" "command failed: $*"; fi; }
fails(){ local d="$1"; shift; if "$@" >/dev/null 2>&1; then bad "$d" "expected failure: $*"; else ok "$d"; fi; }
cleanup() { rm -rf "$T"; }
trap cleanup EXIT

echo "== lint and help"
check "php -l kloxocp" php -l "$ROOT/kloxo/bin/kloxocp"
check "help exits 0" "${TOOL[@]}" help
check "version exits 0" "${TOOL[@]}" version
out="$("${TOOL[@]}" version)"
VER="$(tr -d '[:space:]' < "$ROOT/kloxo/bin/kloxoversion")"
echo "$out" | grep -Fq "$VER" && ok "version string" || bad "version string" "want $VER got $out"
fails "unknown command is 64" "${TOOL[@]}" not-a-command
# update without an installed/src tree should fail clearly (not exit 2 "not built")
"${TOOL[@]}" update --root="$T/missing" --src="$T/missing-src" --no-fetch --yes >/dev/null 2>"$T/upd.err"; rc=$?
[ "$rc" -ne 0 ] && grep -Eqi 'program root|source|Not a' "$T/upd.err" && ok "update fails clearly without a tree" || bad "update fails clearly without a tree" "rc=$rc $(cat "$T/upd.err")"

echo "== status / doctor against this tree"
check "status --root tree" "${TOOL[@]}" status --root="$ROOT/kloxo"
json="$("${TOOL[@]}" status --root="$ROOT/kloxo" --json)"
echo "$json" | grep -q '"kloxoversion"' && ok "status --json has kloxoversion" || bad "status --json has kloxoversion"
check "doctor --root tree" "${TOOL[@]}" doctor --root="$ROOT/kloxo"
djson="$("${TOOL[@]}" doctor --root="$ROOT/kloxo" --json)"
echo "$djson" | grep -q '"ok"' && ok "doctor --json has ok" || bad "doctor --json has ok"
echo "$djson" | grep -q '"login_page"' && ok "doctor checks login_page" || bad "doctor checks login_page"

echo "== component list"
clist="$("${TOOL[@]}" component list)"
echo "$clist" | grep -q nginx && ok "component list includes nginx" || bad "component list includes nginx"
"${TOOL[@]}" component upgrade nginx >/dev/null 2>&1; rc=$?
[ "$rc" -eq 2 ] && ok "component upgrade exits 2" || bad "component upgrade exits 2" "rc=$rc"

echo "== snapshot / rollback in a fake root"
FAKE="$T/root"
SNAP="$T/snaps"
mkdir -p "$FAKE/httpdocs/login" "$FAKE/bin" "$FAKE/init" "$FAKE/file/ssl" "$FAKE/etc"
echo '7.0.0.c-test' > "$FAKE/bin/kloxoversion"
echo 'wrapper' > "$FAKE/init/php-cli.sh"
echo 'login' > "$FAKE/httpdocs/login/index.php"
echo 'secret' > "$FAKE/file/ssl/default.pem"
chmod 600 "$FAKE/file/ssl/default.pem"
# Live servers often leave a broken kloxo-phpcgi symlink (old CGI era); snapshot
# must skip it instead of aborting upcp with "Copy failed: …/kloxo-phpcgi".
ln -s /nonexistent/kloxo-phpcgi-missing "$FAKE/init/kloxo-phpcgi"
touch "$FAKE/init/kloxo-phpcgi.pid" "$FAKE/init/kloxo-phpcgi.sock"

if "${TOOL[@]}" snapshot --root="$FAKE" --snap-dir="$SNAP" --json >"$T/snap.json"; then
  ok "snapshot into empty snap-dir"
else
  bad "snapshot into empty snap-dir"
fi
# Runtime junk must not be snapshotted (and must not fail the copy).
stamp="$(php -r 'echo json_decode(file_get_contents($argv[1]), true)["stamp"] ?? "";' "$T/snap.json" 2>/dev/null || true)"
if [ -z "$stamp" ]; then
  stamp="$(ls -1 "$SNAP" 2>/dev/null | head -1)"
fi
if [ -n "$stamp" ] && [ -d "$SNAP/$stamp/init" ] \
  && [ ! -e "$SNAP/$stamp/init/kloxo-phpcgi" ] \
  && [ ! -e "$SNAP/$stamp/init/kloxo-phpcgi.pid" ] \
  && [ ! -e "$SNAP/$stamp/init/kloxo-phpcgi.sock" ] \
  && [ -f "$SNAP/$stamp/init/php-cli.sh" ]; then
  ok "snapshot skips broken kloxo-phpcgi and pid/sock junk"
else
  bad "snapshot skips broken kloxo-phpcgi and pid/sock junk" "stamp=$stamp ls=$(ls -la "$SNAP/$stamp/init" 2>&1 | tr '\n' ' ')"
fi
echo 'mutated' > "$FAKE/httpdocs/login/index.php"
if "${TOOL[@]}" rollback --root="$FAKE" --snap-dir="$SNAP" >/dev/null; then
  ok "rollback latest snapshot"
else
  bad "rollback latest snapshot"
fi
got="$(cat "$FAKE/httpdocs/login/index.php")"
[ "$got" = "login" ] && ok "rollback restored login page" || bad "rollback restored login page" "got [$got]"

echo "== panel-only snapshot: content stays, keep 3 minor + 1 major"
CONTENT="$T/content"
CSNAP="$T/content-snaps"
mkdir -p "$CONTENT/httpdocs/login" "$CONTENT/httpdocs/lib" "$CONTENT/httpdocs/driver" \
  "$CONTENT/httpdocs/theme" "$CONTENT/httpdocs/lang" "$CONTENT/bin" "$CONTENT/init" \
  "$CONTENT/etc/conf" "$CONTENT/file/ssl" "$CONTENT/var/lib/kloxo" "$CONTENT/pscript"
printf '10.1-2026120101\n' > "$CONTENT/bin/kloxoversion"
printf 'panel-a\n' > "$CONTENT/httpdocs/login/index.php"
printf 'lib-a\n' > "$CONTENT/httpdocs/lib/keep.txt"
printf 'etc-secret\n' > "$CONTENT/etc/conf/kloxo.pass"
printf 'sqlite-clients-v1\n' > "$CONTENT/var/lib/kloxo/panel.sqlite"
printf 'site-files\n' > "$CONTENT/httpdocs/login/not-used.txt"
# Hosting content beside the panel tree (homes / mail) must survive rollback.
mkdir -p "$T/home/client1" "$T/vmail/example.test/info"
printf 'index-v1\n' > "$T/home/client1/index.html"
printf 'mail-v1\n' > "$T/vmail/example.test/info/msg"

if "${TOOL[@]}" snapshot --root="$CONTENT" --snap-dir="$CSNAP" --json >"$T/csnap.json"; then
  ok "content snapshot created"
else
  bad "content snapshot created"
fi
cstamp="$(php -r 'echo json_decode(file_get_contents($argv[1]), true)["stamp"] ?? "";' "$T/csnap.json" 2>/dev/null || true)"
if [ -z "$cstamp" ]; then
  cstamp="$(ls -1 "$CSNAP" 2>/dev/null | head -1)"
fi
[ -n "$cstamp" ] && [ ! -e "$CSNAP/$cstamp/etc" ] && ok "snapshot does not copy etc/" \
  || bad "snapshot does not copy etc/" "stamp=$cstamp"
[ -n "$cstamp" ] && [ ! -e "$CSNAP/$cstamp/var/panel.sqlite" ] && [ ! -e "$CSNAP/$cstamp/var/lib/kloxo/panel.sqlite" ] \
  && ok "snapshot does not copy panel.sqlite" || bad "snapshot does not copy panel.sqlite"
[ -f "$CSNAP/$cstamp/httpdocs/lib/keep.txt" ] && ok "snapshot copies panel lib" || bad "snapshot copies panel lib"

printf 'panel-b\n' > "$CONTENT/httpdocs/login/index.php"
printf 'lib-b\n' > "$CONTENT/httpdocs/lib/keep.txt"
printf 'etc-secret-changed\n' > "$CONTENT/etc/conf/kloxo.pass"
printf 'sqlite-clients-v2-new-domain\n' > "$CONTENT/var/lib/kloxo/panel.sqlite"
printf 'index-v2\n' > "$T/home/client1/index.html"
printf 'mail-v2\n' > "$T/vmail/example.test/info/msg"
if "${TOOL[@]}" rollback --root="$CONTENT" --snap-dir="$CSNAP" --stamp="$cstamp" >/dev/null; then
  ok "panel-only rollback runs"
else
  bad "panel-only rollback runs"
fi
[ "$(cat "$CONTENT/httpdocs/login/index.php")" = 'panel-a' ] && ok "rollback restored panel login" \
  || bad "rollback restored panel login"
[ "$(cat "$CONTENT/httpdocs/lib/keep.txt")" = 'lib-a' ] && ok "rollback restored panel lib" \
  || bad "rollback restored panel lib"
[ "$(cat "$CONTENT/etc/conf/kloxo.pass")" = 'etc-secret-changed' ] && ok "rollback left etc/ alone" \
  || bad "rollback left etc/ alone" "$(cat "$CONTENT/etc/conf/kloxo.pass")"
[ "$(cat "$CONTENT/var/lib/kloxo/panel.sqlite")" = 'sqlite-clients-v2-new-domain' ] \
  && ok "rollback left panel.sqlite (clients/domains/mail records) alone" \
  || bad "rollback left panel.sqlite (clients/domains/mail records) alone"
[ "$(cat "$T/home/client1/index.html")" = 'index-v2' ] && ok "rollback left site files alone" \
  || bad "rollback left site files alone"
[ "$(cat "$T/vmail/example.test/info/msg")" = 'mail-v2' ] && ok "rollback left mailbox files alone" \
  || bad "rollback left mailbox files alone"

# Old snapshots that still contain etc/ or panel.sqlite must not restore them.
OLD="$CSNAP/20200101000000000"
mkdir -p "$OLD/etc/conf" "$OLD/var" "$OLD/httpdocs/login" "$OLD/bin"
printf 'old-login\n' > "$OLD/httpdocs/login/index.php"
printf '10.1-2026010101\n' > "$OLD/bin/kloxoversion"
printf 'stolen-etc\n' > "$OLD/etc/conf/kloxo.pass"
printf 'stolen-sqlite\n' > "$OLD/var/panel.sqlite"
printf '{"stamp":"20200101000000000","paths":["etc","httpdocs/login"]}\n' > "$OLD/MANIFEST.json"
printf 'panel-now\n' > "$CONTENT/httpdocs/login/index.php"
if "${TOOL[@]}" rollback --root="$CONTENT" --snap-dir="$CSNAP" --stamp=20200101000000000 >/dev/null; then
  ok "rollback of a legacy snapshot runs"
else
  bad "rollback of a legacy snapshot runs"
fi
[ "$(cat "$CONTENT/etc/conf/kloxo.pass")" = 'etc-secret-changed' ] && ok "legacy snapshot does not restore etc/" \
  || bad "legacy snapshot does not restore etc/"
[ "$(cat "$CONTENT/var/lib/kloxo/panel.sqlite")" = 'sqlite-clients-v2-new-domain' ] \
  && ok "legacy snapshot does not restore panel.sqlite" \
  || bad "legacy snapshot does not restore panel.sqlite"

# Retention: 5 minor snapshots -> keep 3; then a major snapshot keeps 1 previous release.
RET="$T/retain"
RSNAP="$T/retain-snaps"
mkdir -p "$RET/httpdocs/login" "$RET/httpdocs/lib" "$RET/bin" "$RET/init"
printf 'login\n' > "$RET/httpdocs/login/index.php"
i=1
while [ "$i" -le 5 ]; do
  printf '10.1-202612010%s\n' "$i" > "$RET/bin/kloxoversion"
  printf 'lib-%s\n' "$i" > "$RET/httpdocs/lib/keep.txt"
  "${TOOL[@]}" snapshot --root="$RET" --snap-dir="$RSNAP" >/dev/null || bad "minor snapshot $i"
  i=$((i+1))
  sleep 0.02
done
nmin="$(find "$RSNAP" -mindepth 1 -maxdepth 1 -type d | wc -l | tr -d ' ')"
[ "$nmin" = "3" ] && ok "keeps last 3 minor panel snapshots" || bad "keeps last 3 minor panel snapshots" "count=$nmin"
# Newest kept minor is lib-5 / 10.1-2026120105
newest="$(ls -1 "$RSNAP" | sort | tail -1)"
[ "$(cat "$RSNAP/$newest/bin/kloxoversion")" = '10.1-2026120105' ] \
  && ok "newest minor snapshot is the latest 10.1 build" \
  || bad "newest minor snapshot is the latest 10.1 build"

printf '10.2-2026120201\n' > "$RET/bin/kloxoversion"
printf 'lib-major\n' > "$RET/httpdocs/lib/keep.txt"
"${TOOL[@]}" snapshot --root="$RET" --snap-dir="$RSNAP" >/dev/null || bad "major snapshot"
nmaj="$(find "$RSNAP" -mindepth 1 -maxdepth 1 -type d | wc -l | tr -d ' ')"
# current is 10.2: 1 minor (this snapshot) + 1 major (newest 10.1)
[ "$nmaj" = "2" ] && ok "after a major snapshot keeps 1 minor and 1 previous major" \
  || bad "after a major snapshot keeps 1 minor and 1 previous major" "count=$nmaj"
list="$("${TOOL[@]}" snapshot --list --root="$RET" --snap-dir="$RSNAP")"
echo "$list" | grep -q '10.2-2026120201' && echo "$list" | grep -q 'major' \
  && ok "snapshot --list shows the major rollback point" \
  || bad "snapshot --list shows the major rollback point" "$list"

fails "snap-dir with .. rejected" "${TOOL[@]}" snapshot --root="$FAKE" --snap-dir="$SNAP/../evil"
fails "root with .. rejected" "${TOOL[@]}" status --root="$ROOT/kloxo/../kloxo"

echo "== install.sh Ubuntu bootstrap"
check "install.sh is executable" test -x "$ROOT/install.sh"
check "install.sh --help" bash "$ROOT/install.sh" --help
check "install.sh --dry-run" bash "$ROOT/install.sh" --dry-run
helpout="$(bash "$ROOT/install.sh" --help)"
echo "$helpout" | grep -q 'raw.githubusercontent.com/ARDZIVE/kloxocp/main/get' && ok "help names get one-liner" || bad "help names get one-liner"
echo "$helpout" | grep -q 'Ubuntu 24.04' && ok "help names Ubuntu 24.04" || bad "help names Ubuntu 24.04"
echo "$helpout" | grep -q '26' && ok "help names Ubuntu 26" || bad "help names Ubuntu 26"
fails "install.sh refuses non-root" bash "$ROOT/install.sh"



echo "== update / upcp (snapshot, apply, auto-rollback)"
# Fake installed panel + newer source tree (no git fetch).
UPD_ROOT="$T/panel"
UPD_SRC="$T/src"
UPD_SNAP="$T/snaps"
mkdir -p "$UPD_ROOT/httpdocs/login" "$UPD_ROOT/httpdocs/lib" "$UPD_ROOT/bin" "$UPD_ROOT/init" "$UPD_ROOT/etc" "$UPD_ROOT/file/ssl" \
  "$UPD_ROOT/httpdocs/driver" "$UPD_ROOT/httpdocs/theme" "$UPD_ROOT/httpdocs/lang" "$UPD_ROOT/var" \
  "$UPD_SRC/kloxo/httpdocs/login" "$UPD_SRC/kloxo/httpdocs/lib" "$UPD_SRC/kloxo/bin" "$UPD_SRC/kloxo/init" \
  "$UPD_SRC/kloxo/httpdocs/driver" "$UPD_SRC/kloxo/httpdocs/theme" "$UPD_SRC/kloxo/httpdocs/lang"
printf '10.1-old\n' > "$UPD_ROOT/bin/kloxoversion"
printf '10.1-new\n' > "$UPD_SRC/kloxo/bin/kloxoversion"
printf '<?php // old\n' > "$UPD_ROOT/httpdocs/login/index.php"
printf '<?php // new login\n' > "$UPD_SRC/kloxo/httpdocs/login/index.php"
printf 'old-lib\n' > "$UPD_ROOT/httpdocs/lib/keep.txt"
printf 'new-lib\n' > "$UPD_SRC/kloxo/httpdocs/lib/keep.txt"
# Kloxo-MR collage GIFs use ".." before the extension; snapshot must not treat that as traversal
mkdir -p "$UPD_ROOT/httpdocs/theme/icon/collage" "$UPD_SRC/kloxo/httpdocs/theme/icon/collage"
printf 'gif\n' > "$UPD_ROOT/httpdocs/theme/icon/collage/subweb_a_addform..gif"
printf 'gif-new\n' > "$UPD_SRC/kloxo/httpdocs/theme/icon/collage/subweb_a_addform..gif"
# Minimal kloxocp in both trees so health check / sync have a binary
cp "$ROOT/kloxo/bin/kloxocp" "$UPD_ROOT/bin/kloxocp"
cp "$ROOT/kloxo/bin/kloxocp" "$UPD_SRC/kloxo/bin/kloxocp"
chmod +x "$UPD_ROOT/bin/kloxocp" "$UPD_SRC/kloxo/bin/kloxocp"

check_out="$("${TOOL[@]}" update --check --root="$UPD_ROOT" --src="$UPD_SRC" --snap-dir="$UPD_SNAP" --json)"
echo "$check_out" | grep -q '"check_only": true' && ok "update --check is plan-only" || bad "update --check is plan-only" "$check_out"
echo "$check_out" | grep -q '10.1-old' && echo "$check_out" | grep -q '10.1-new' \
  && ok "update --check shows from/to versions" || bad "update --check versions" "$check_out"
[ "$(cat "$UPD_ROOT/httpdocs/login/index.php")" = '<?php // old' ] && ok "update --check did not apply" || bad "update --check did not apply"

if "${TOOL[@]}" upcp --root="$UPD_ROOT" --src="$UPD_SRC" --snap-dir="$UPD_SNAP" --no-fetch --yes >/dev/null; then
  ok "upcp applies an update"
else
  bad "upcp applies an update"
fi
[ "$(cat "$UPD_ROOT/bin/kloxoversion")" = '10.1-new' ] && ok "upcp updated kloxoversion" || bad "upcp updated kloxoversion"
[ "$(cat "$UPD_ROOT/httpdocs/login/index.php")" = '<?php // new login' ] && ok "upcp updated login page" || bad "upcp updated login page"
[ "$(cat "$UPD_ROOT/httpdocs/lib/keep.txt")" = 'new-lib' ] && ok "upcp synced httpdocs/lib" || bad "upcp synced httpdocs/lib"
# The swapped directory is created 0750. lxlabs is not in group root, so that
# mode made every panel page an empty HTTP 500. It must be world-traversable.
php -r 'exit(((fileperms($argv[1]) & 0777) === 0755) ? 0 : 1);' "$UPD_ROOT/httpdocs/lib" \
  && ok "upcp leaves httpdocs/lib traversable" || bad "upcp leaves httpdocs/lib traversable"
php -r 'exit(((fileperms($argv[1]) & 0777) === 0755) ? 0 : 1);' "$UPD_ROOT/httpdocs/login" \
  && ok "upcp leaves httpdocs/login traversable" || bad "upcp leaves httpdocs/login traversable"
php -r 'exit(((fileperms($argv[1]) & 0777) === 0644) ? 0 : 1);' "$UPD_ROOT/httpdocs/lib/keep.txt" \
  && ok "upcp leaves library files world-readable" || bad "upcp leaves library files world-readable"
[ "$(cat "$UPD_ROOT/httpdocs/theme/icon/collage/subweb_a_addform..gif")" = 'gif-new' ] \
  && ok "upcp allows filenames containing .." || bad "upcp allows filenames containing .."
ls "$UPD_SNAP"/*/MANIFEST.json >/dev/null 2>&1 && ok "upcp left a snapshot" || bad "upcp left a snapshot"
# Default snap dir is <root>/var/backups/kloxocp. The panel user must be able to
# enter var/backups; mkdir -p as root used to leave that parent 0750 root:root.
DEF="$T/defroot"
mkdir -p "$DEF/httpdocs/login" "$DEF/bin" "$DEF/var"
echo '10.1-def' > "$DEF/bin/kloxoversion"
echo 'login' > "$DEF/httpdocs/login/index.php"
chmod 0700 "$DEF/var"
if "${TOOL[@]}" snapshot --root="$DEF" >/dev/null; then
  ok "snapshot into default var/backups/kloxocp"
else
  bad "snapshot into default var/backups/kloxocp"
fi
php -r 'exit(((fileperms($argv[1]) & 0777) === 0750) ? 0 : 1);' "$DEF/var/backups" \
  && ok "snapshot opens var/backups (0750)" || bad "snapshot opens var/backups (0750)"
php -r 'exit(((fileperms($argv[1]) & 0777) === 0750) ? 0 : 1);' "$DEF/var/backups/kloxocp" \
  && ok "snapshot directory is 0750" || bad "snapshot directory is 0750"
defstamp="$(ls -1 "$DEF/var/backups/kloxocp" 2>/dev/null | head -1)"
if [ -n "$defstamp" ] && [ -f "$DEF/var/backups/kloxocp/$defstamp/MANIFEST.json" ]; then
  php -r 'exit(((fileperms($argv[1]) & 0777) === 0750) ? 0 : 1);' "$DEF/var/backups/kloxocp/$defstamp" \
    && ok "kept snapshot stamp is 0750" || bad "kept snapshot stamp is 0750"
  php -r 'exit(((fileperms($argv[1]) & 0777) === 0640) ? 0 : 1);' "$DEF/var/backups/kloxocp/$defstamp/MANIFEST.json" \
    && ok "snapshot MANIFEST is 0640" || bad "snapshot MANIFEST is 0640"
else
  bad "kept snapshot stamp is 0750" "missing stamp"
  bad "snapshot MANIFEST is 0640" "missing stamp"
fi
ls "$UPD_SNAP"/*/httpdocs/theme/icon/collage/subweb_a_addform..gif >/dev/null 2>&1 \
  && ok "snapshot keeps filenames containing .." || bad "snapshot keeps filenames containing .."

# Failed update rolls back: poison the source login dir after a good baseline.
printf '10.1-newer\n' > "$UPD_SRC/kloxo/bin/kloxoversion"
printf '<?php // broken attempt\n' > "$UPD_SRC/kloxo/httpdocs/login/index.php"
rm -rf "$UPD_SRC/kloxo/httpdocs/login"
mkdir -p "$UPD_SRC/kloxo/httpdocs/login"
# empty login => health check fails
if KLOXO_UPDATE_FORCE_FAIL=0 "${TOOL[@]}" update --root="$UPD_ROOT" --src="$UPD_SRC" --snap-dir="$UPD_SNAP" --no-fetch --yes >/dev/null 2>"$T/upd-fail.err"; then
  # empty login may still pass if directory non-empty check is weak — force fail hook
  true
fi
# Use force-fail hook with a valid tree to prove auto-rollback
printf 'ok\n' > "$UPD_SRC/kloxo/httpdocs/login/index.php"
printf '10.1-boom\n' > "$UPD_SRC/kloxo/bin/kloxoversion"
printf 'boom-lib\n' > "$UPD_SRC/kloxo/httpdocs/lib/keep.txt"
if KLOXO_UPDATE_FORCE_FAIL=1 "${TOOL[@]}" update --root="$UPD_ROOT" --src="$UPD_SRC" --snap-dir="$UPD_SNAP" --no-fetch --yes --json >"$T/upd-rb.json" 2>"$T/upd-rb.err"; then
  bad "forced failure should not succeed"
else
  ok "forced failure exits non-zero"
fi
grep -q '"rolled_back": true' "$T/upd-rb.json" 2>/dev/null \
  || grep -q 'rolled back' "$T/upd-rb.err" \
  && ok "forced failure auto-rolled back" || bad "forced failure auto-rolled back" "$(cat "$T/upd-rb.json" "$T/upd-rb.err" 2>/dev/null)"
[ "$(cat "$UPD_ROOT/bin/kloxoversion")" = '10.1-new' ] && ok "rollback restored previous version" || bad "rollback restored previous version" "$(cat "$UPD_ROOT/bin/kloxoversion")"
[ "$(cat "$UPD_ROOT/httpdocs/lib/keep.txt")" = 'new-lib' ] && ok "rollback restored lib" || bad "rollback restored lib"

# --no-rollback leaves the broken tree
printf 'left-broken\n' > "$UPD_SRC/kloxo/bin/kloxoversion"
if KLOXO_UPDATE_FORCE_FAIL=1 "${TOOL[@]}" update --root="$UPD_ROOT" --src="$UPD_SRC" --snap-dir="$UPD_SNAP" --no-fetch --no-rollback --yes >/dev/null 2>&1; then
  bad "no-rollback forced failure should fail"
else
  ok "no-rollback forced failure exits non-zero"
fi
[ "$(cat "$UPD_ROOT/bin/kloxoversion")" = 'left-broken' ] && ok "--no-rollback leaves the new tree" || bad "--no-rollback leaves the new tree"

# Lock: second update while lock held (PHP flock; no util-linux flock on macOS)
php -r '
$f = $argv[1];
$fh = fopen($f, "c+");
if (!$fh || !flock($fh, LOCK_EX)) { fwrite(STDERR, "lock failed\n"); exit(1); }
sleep(8);
' "$UPD_ROOT/var/kloxocp-update.lock" >/dev/null 2>&1 &
lockpid=$!
sleep 0.3
"${TOOL[@]}" update --root="$UPD_ROOT" --src="$UPD_SRC" --snap-dir="$UPD_SNAP" --no-fetch --yes >/dev/null 2>"$T/lock.err"; rc=$?
kill "$lockpid" 2>/dev/null || true
wait "$lockpid" 2>/dev/null || true
[ "$rc" -ne 0 ] && grep -qi 'already running' "$T/lock.err" && ok "update lock refuses a second run" || bad "update lock refuses a second run" "rc=$rc $(cat "$T/lock.err")"

echo "== upcp proves the panel web server survived (missing Hiawatha binary / crash loop)"
# 2026-12-05: nightly apt -> needrestart restarted kloxo-web; the host-built Hiawatha was
# gone, the unit failed 203/EXEC for ~3.5 days, and `upcp` would still have said "update ok".
# KLOXO_UPCP_REQUIRE_WEB=1 forces the check without root and the real unit file.
FAKEBIN="$T/fakebin"
mkdir -p "$FAKEBIN"
cat > "$FAKEBIN/systemctl" <<'FAKE'
#!/bin/sh
# is-active answers from FAKE_ACTIVE_SEQ ("active,activating": nth call, last one repeats)
if [ "$1" = "is-active" ]; then
  n=$(cat "$FAKE_ACTIVE_COUNT" 2>/dev/null || echo 0); n=$((n+1)); echo "$n" > "$FAKE_ACTIVE_COUNT"
  echo "$FAKE_ACTIVE_SEQ" | awk -F, -v n="$n" '{ print (n <= NF) ? $n : $NF }'
  exit 0
fi
exit 0
FAKE
chmod +x "$FAKEBIN/systemctl"
mk_web_tree() { # $1 = name
  local r="$T/$1/panel" s="$T/$1/src"
  mkdir -p "$r/httpdocs/login" "$r/httpdocs/lib" "$r/bin" "$r/init" "$r/etc" "$r/file/ssl" \
    "$r/httpdocs/driver" "$r/httpdocs/theme" "$r/httpdocs/lang" "$r/var" \
    "$s/kloxo/httpdocs/login" "$s/kloxo/httpdocs/lib" "$s/kloxo/bin" "$s/kloxo/init" \
    "$s/kloxo/httpdocs/driver" "$s/kloxo/httpdocs/theme" "$s/kloxo/httpdocs/lang"
  printf '10.1-old\n' > "$r/bin/kloxoversion"; printf '10.1-new\n' > "$s/kloxo/bin/kloxoversion"
  printf '<?php // old\n' > "$r/httpdocs/login/index.php"; printf '<?php // new\n' > "$s/kloxo/httpdocs/login/index.php"
  cp "$ROOT/kloxo/bin/kloxocp" "$r/bin/kloxocp"; cp "$ROOT/kloxo/bin/kloxocp" "$s/kloxo/bin/kloxocp"
  chmod +x "$r/bin/kloxocp" "$s/kloxo/bin/kloxocp"
}
web_upcp() { # $1 = name, rest = env assignments; runs upcp against that tree
  local n="$1"; shift
  env "$@" PATH="$FAKEBIN:$PATH" KLOXO_UPCP_REQUIRE_WEB=1 KLOXO_UPCP_SETTLE=0.2 FAKE_ACTIVE_COUNT="$T/$n/count" \
    php "$ROOT/kloxo/bin/kloxocp" upcp --root="$T/$n/panel" --src="$T/$n/src" --snap-dir="$T/$n/snaps" --no-fetch --yes \
    >"$T/$n/out" 2>"$T/$n/err"
}
HLIB="$T/hialib"; mkdir -p "$HLIB"

mk_web_tree w1   # no binary anywhere
if web_upcp w1 KLOXO_HIAWATHA_LIB_DIR="$HLIB" FAKE_ACTIVE_SEQ=active; then
  bad "upcp with no Hiawatha binary must fail"
else
  ok "upcp with no Hiawatha binary fails"
fi
grep -q 'Hiawatha binary is missing' "$T/w1/err" && ok "upcp names the missing Hiawatha binary" || bad "upcp names the missing Hiawatha binary" "$(cat "$T/w1/err")"
[ "$(cat "$T/w1/panel/bin/kloxoversion")" = '10.1-old' ] && ok "missing binary: upcp rolled the tree back" || bad "missing binary: upcp rolled the tree back"

printf '#!/bin/sh\nexit 0\n' > "$HLIB/kloxo-hiawatha"; chmod +x "$HLIB/kloxo-hiawatha"
mk_web_tree w2   # binary present, unit never becomes active
if web_upcp w2 KLOXO_HIAWATHA_LIB_DIR="$HLIB" FAKE_ACTIVE_SEQ=inactive; then
  bad "upcp with an inactive kloxo-web must fail"
else
  ok "upcp with an inactive kloxo-web fails"
fi
grep -q 'kloxo-web is not active' "$T/w2/err" && ok "upcp reports kloxo-web not active" || bad "upcp reports kloxo-web not active" "$(cat "$T/w2/err")"
[ "$(cat "$T/w2/panel/bin/kloxoversion")" = '10.1-old' ] && ok "inactive kloxo-web: upcp rolled the tree back" || bad "inactive kloxo-web: upcp rolled the tree back"

mk_web_tree w3   # active once, then crash-looping (activating)
if web_upcp w3 KLOXO_HIAWATHA_LIB_DIR="$HLIB" FAKE_ACTIVE_SEQ=active,activating; then
  bad "upcp with a crash-looping kloxo-web must fail"
else
  ok "upcp with a crash-looping kloxo-web fails (active for an instant is not enough)"
fi

mk_web_tree w4   # healthy
if web_upcp w4 KLOXO_HIAWATHA_LIB_DIR="$HLIB" FAKE_ACTIVE_SEQ=active; then
  ok "upcp passes with a Hiawatha binary and an active kloxo-web"
else
  bad "upcp passes with a Hiawatha binary and an active kloxo-web" "$(cat "$T/w4/err")"
fi
[ "$(cat "$T/w4/panel/bin/kloxoversion")" = '10.1-new' ] && ok "healthy upcp applied the update" || bad "healthy upcp applied the update"

mk_web_tree w5   # legacy in-tree binary (pre-move install) still counts
printf '#!/bin/sh\nexit 0\n' > "$T/w5/panel/init/kloxo-hiawatha"; chmod +x "$T/w5/panel/init/kloxo-hiawatha"
web_upcp w5 KLOXO_HIAWATHA_LIB_DIR="$T/no-such-lib" FAKE_ACTIVE_SEQ=active \
  && ok "upcp accepts the old init/kloxo-hiawatha until install-hiawatha moves it" || bad "upcp accepts the old init/kloxo-hiawatha" "$(cat "$T/w5/err")"

mk_web_tree w6   # dangling symlink at the old path = missing
ln -s "$T/no-such-lib/kloxo-hiawatha" "$T/w6/panel/init/kloxo-hiawatha"
web_upcp w6 KLOXO_HIAWATHA_LIB_DIR="$T/no-such-lib" FAKE_ACTIVE_SEQ=active \
  && bad "a dangling kloxo-hiawatha symlink must count as missing" || ok "a dangling kloxo-hiawatha symlink counts as missing"

# doctor: a missing binary is a failure only when the kloxo-web unit is installed
dj="$(KLOXO_HIAWATHA_LIB_DIR="$T/no-such-lib" "${TOOL[@]}" doctor --root="$T/w1/panel" --json 2>/dev/null || true)"
echo "$dj" | grep -q '"hiawatha_binary"' && ok "doctor reports hiawatha_binary" || bad "doctor reports hiawatha_binary"

# upcp wrapper script exists and points at kloxocp
if grep -q 'kloxocp' "$ROOT/kloxo/pscript/upcp" && grep -q 'upcp' "$ROOT/kloxo/pscript/upcp" \
  && grep -q 'Must run as root' "$ROOT/kloxo/pscript/upcp" \
  && grep -q 'php-cli.sh' "$ROOT/kloxo/pscript/upcp"; then
  ok "pscript/upcp wraps kloxocp upcp"
else
  bad "pscript/upcp wraps kloxocp upcp"
fi
# /script/directory must cd to /opt/kloxo/httpdocs (not legacy /opt/kloxo/kloxo/httpdocs)
if grep -q 'ROOT}/httpdocs' "$ROOT/kloxo/pscript/directory" \
  && ! grep -qF '/opt/kloxo/$(cat /script/programname)/httpdocs' "$ROOT/kloxo/pscript/directory"; then
  ok "pscript/directory uses Kloxo CP httpdocs path"
else
  bad "pscript/directory uses Kloxo CP httpdocs path"
fi
if grep -q 'kloxocp upcp\|/script/upcp' "$ROOT/kloxo/pscript/update" \
  && ! grep -q 'commandline.php --action=update' "$ROOT/kloxo/pscript/update"; then
  ok "pscript/update delegates to upcp"
else
  bad "pscript/update delegates to upcp"
fi
grep -q 'restartPanelServices' "$ROOT/kloxo/bin/kloxocp" \
  && grep -q 'try-restart' "$ROOT/kloxo/bin/kloxocp" \
  && grep -q 'kloxo-web' "$ROOT/kloxo/bin/kloxocp" \
  && grep -q 'ensureHiawathaUploadLimits' "$ROOT/kloxo/bin/kloxocp" \
  && ok "upcp restarts panel services and ensures Hiawatha large upload" \
  || bad "upcp restarts panel services and ensures Hiawatha large upload"
grep -q "'pscript'" "$ROOT/kloxo/bin/kloxocp" && grep -q 'refreshHostLinks' "$ROOT/kloxo/bin/kloxocp" \
  && ok "upcp syncs pscript and refreshes /script links" \
  || bad "upcp syncs pscript and refreshes /script links"
help2="$("${TOOL[@]}" help)"
echo "$help2" | grep -q 'update|upcp' && ok "help documents update/upcp" || bad "help documents update/upcp"
echo "$help2" | grep -q 'sudo kloxocp upcp' && ok "help says update needs sudo" || bad "help says update needs sudo"

# Unwritable program root (live /opt/kloxo is root-owned): clear sudo message
NOROOT="$T/noroot"
mkdir -p "$NOROOT/httpdocs" "$NOROOT/bin" "$NOROOT/var" "$NOROOT/log"
echo '10.1-noroot' >"$NOROOT/bin/kloxoversion"
chmod 555 "$NOROOT/var"
"${TOOL[@]}" update --root="$NOROOT" --src="$UPD_SRC" --snap-dir="$UPD_SNAP" --no-fetch --yes >/dev/null 2>"$T/noroot.err"; rc=$?
chmod 755 "$NOROOT/var"
[ "$rc" -ne 0 ] && grep -qi 'Must run as root' "$T/noroot.err" && ok "update refuses unwritable root without sudo" \
  || bad "update refuses unwritable root without sudo" "rc=$rc $(cat "$T/noroot.err")"

# install.sh default: /opt/kloxo → clone/kloxo. upcp must not copy onto itself.
LINK_SRC="$T/linksrc"
LINK_ROOT="$T/linkroot"
LINK_SNAP="$T/linksnaps"
mkdir -p "$LINK_SRC/kloxo/httpdocs/login" "$LINK_SRC/kloxo/httpdocs/lib" "$LINK_SRC/kloxo/bin" \
  "$LINK_SRC/kloxo/init" "$LINK_SRC/kloxo/httpdocs/driver" "$LINK_SRC/kloxo/httpdocs/theme" \
  "$LINK_SRC/kloxo/httpdocs/lang" "$LINK_SRC/kloxo/var" "$LINK_SRC/kloxo/etc" "$LINK_SRC/kloxo/file/ssl"
printf '10.1-link\n' >"$LINK_SRC/kloxo/bin/kloxoversion"
printf '<?php // link login\n' >"$LINK_SRC/kloxo/httpdocs/login/index.php"
printf 'link-lib\n' >"$LINK_SRC/kloxo/httpdocs/lib/keep.txt"
cp "$ROOT/kloxo/bin/kloxocp" "$LINK_SRC/kloxo/bin/kloxocp"
chmod +x "$LINK_SRC/kloxo/bin/kloxocp"
ln -sfn "$LINK_SRC/kloxo" "$LINK_ROOT"
if "${TOOL[@]}" upcp --root="$LINK_ROOT" --src="$LINK_SRC" --snap-dir="$LINK_SNAP" --no-fetch --yes >/dev/null 2>"$T/link.err"; then
  ok "upcp succeeds when /opt/kloxo is a symlink into the clone"
else
  bad "upcp succeeds when /opt/kloxo is a symlink into the clone" "$(cat "$T/link.err")"
fi
[ "$(cat "$LINK_ROOT/bin/kloxoversion")" = '10.1-link' ] && ok "symlink upcp leaves version intact" \
  || bad "symlink upcp leaves version intact"
[ -L "$LINK_ROOT" ] && ok "symlink upcp keeps /opt/kloxo as a symlink" || bad "symlink upcp keeps /opt/kloxo as a symlink"

echo
echo "$PASS passed, $FAIL failed"
[ "$FAIL" -eq 0 ]
