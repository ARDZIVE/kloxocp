# Kloxo CP: Handoff Briefing (for the next developer / AI agent)

Read this first. It tells you what the project is, what has been decided, what exists, what is
verified, what is broken or missing, and what to do next. Facts below come from the work done in
the previous session; anything not verified is marked **UNVERIFIED**.

---

## 1. Mission and constraints

Build **Kloxo CP**, a modern, stable, easy-to-install and easy-to-update web hosting control panel,
by forking **Kloxo-MR** (abandoned since July 2019) and modernising it.

Owner's requirements (non-negotiable unless the owner changes them):

| Topic | Decision |
|---|---|
| Name | **Kloxo CP** (display), `kloxo` for identifiers/paths/services |
| Base | https://github.com/mustafaramadhan/kloxo, branch `dev`, commit `e0dfc28a15663fc3c682ee55c35d41f4032633f4` (version 7.0.0.c-2019072201) |
| License | **GNU AGPL v3**, must stay AGPL; keep all upstream copyright/authorship notices |
| Target OS | **Ubuntu 24.04 LTS and Ubuntu 26.x**. AlmaLinux/Rocky 9 later, through an OS abstraction layer |
| Customer websites | **Nginx + PHP-FPM default** (multiple PHP versions side by side). Apache 2.4 + PHP-FPM is packaged and selectable. Remove Lighttpd/Varnish/Squid/ATS |
| The panel's own web server | **Hiawatha is kept** (as in Kloxo-MR), used only for the panel UI |
| Billing | **None for now.** Owner will add it later; leave a clean extension point, do not integrate |
| UI | **Keep the existing UI** |
| Install | One command (cache-busted `curl …/get?$(date +%s) | sudo bash`), under ~10 minutes, no questions |
| Updates | One command or button for the panel and every managed component (SQL, FTP, BIND, PHP versions, web, mail), with snapshot, validation, health check and **automatic rollback** |
| Quality bar | "Most stable and viable": earned through tests, small scope, CI and release discipline (see `INSTALL_AND_UPDATE_DESIGN.md`) |
| Mail | Exim + Dovecot + Rspamd + MariaDB (implemented, see section 5; re-run mail tests on Ubuntu) |

**Naming caveat for the owner:** "Kloxo" is the upstream project's name. `NOTICE` and `README.md` say this
fork is independent. The owner should check trademark/confusion risk and secure a domain and GitHub
name before public release. Not legal advice.

---

## 2. Repository map

```
kloxo-cp/
  README.md, NOTICE, LICENSE.txt, AGENTS.md
  .cursor/rules/kloxo-cp.mdc     standing rules for Cursor
  kloxo/                         panel source; installs to /opt/kloxo (was upstream "kloxo/")
    httpdocs/                    web UI, libs (lib/, driver/, theme/, lang/)
    bin/ sbin/ pscript/          backend and maintenance scripts (PHP and shell)
    bin/kloxocp                  NEW operator CLI (PHP 8.3: status, doctor, upcp/update with auto-rollback, snapshot, rollback)
    bin/mail/kloxo-mail          NEW mail tool (PHP 8.3, standalone)
    bin/install/generate-tls-keys  NEW: unique TLS keys per install (PHP 8.3)
    bin/install/init-panel-db      NEW: Ubuntu MariaDB panel schema (PHP 8.3)
    bin/install/install-hiawatha   NEW: pinned Hiawatha 12.4 source build
    bin/install/install-knot       NEW: Knot DNS base knot.conf + zone dir; unit stays disabled
    bin/install/install-apache     NEW: Apache 2.4 PHP-FPM vhosts; unit stays disabled
    cexe/                        C sources: backend daemon (kloxo.c) only; no setuid helpers
    init/                        panel service units, Hiawatha base config, php-fpm templates
    file/                        service config templates (nginx, apache, bind, NEW file/mail/; Lighttpd/cache/unused-DNS trees removed)
    (CentOS install/ removed; use repo-root get + install.sh)
  docs/
    HANDOFF_BRIEFING.md          this file
    AUDIT_REPORT.md              security + PHP 8 audit and roadmap
    INSTALL_AND_UPDATE_DESIGN.md install/update/stability design (CLI skeleton exists; apt not built)
    MAIL_DESIGN.md               mail stack design, tests, gaps
    REBRAND_CHANGELOG.md         exactly what the rebrand changed / did not change
    legacy/                      obsolete RHEL install notes
  tests/mail/                    run-tests.sh (73 checks), e2e.py (25 live checks), README.md
  tests/tls/                     generate-tls-keys checks (php-cli + openssl)
  tests/remote/                  C1 auth-before-unserialize checks (php-cli only)
  tests/security/                P0.4/P0.5 source invariants (php-cli only)
  tests/p1/                      P1 stack-shrink source invariants (php-cli only)
  tests/p2/                      P2 first-party PHP 8 parse + autoload characterization (php-cli only)
  tests/p3/                      P3 kloxocp CLI + snapshot/rollback (php-cli only)
  get, install.sh                Ubuntu 24.04 / 26.x one-liner bootstrap (cache-busted curl …/get)
  tests/install/                 init-panel-db + install-hiawatha + install-knot + install-apache source invariants (php-cli)
  tools/rebrand_to_kloxocp.py    script of the second rebrand step
```

Size: about 555 PHP files after P1 deletions (was ~597). Roughly 165k lines remain in the rest of the tree (about 45k are the bundled PEAR/WebDAV in `httpdocs/webdisk`).
Core: `httpdocs/lib` about 51k lines, `driver` about 30k, `theme` about 16k, `bin` about 7k.

---

## 3. What has been done

1. **Rebrand** Kloxo-MR to Kloxo CP (scripted, reproducible; see `REBRAND_CHANGELOG.md`).
   * Paths: program root `/opt/kloxo` (was `/usr/local/lxlabs/kloxo`), data `/home/kloxo`, mail home `/home/kloxomail`.
   * Display text "Kloxo CP"; Hiawatha ServerString `Hiawatha_for_KloxoCP`.
   * Dead upstream URLs (`download.lxcenter.org`, lxcenter.org, mratwork.com) replaced by `kloxocp.invalid` so the panel cannot call hosts the project does not control.
   * Path-layout fixes in `httpdocs/lib/sgbl.php` (CentOS `install/` deleted).
   * SQL/schema files only received same-length edits (PHP-serialized strings inside).
2. **Removed from the tree:** prebuilt ELF binaries `cexe/closeinput`, `closeallinput`, `lxmisc`; `pscript/setup-tht` (billing); upstream logo.
3. **Security and PHP 8 audit** (static only): `docs/AUDIT_REPORT.md`.
4. **Design docs** for install/update/stability and for mail.
5. **Mail stack implemented and tested** (section 5).
6. **P0.1 (C3) closed:** committed private keys and matching certs deleted (`init/backend.*`,
   `file/ssl/default.*`, `file/ssl/rootCA.*`, unused `theme/filecore/p.c`/`p.k`, weak
   `dhparam_512`/`1024`). `kloxo/bin/install/generate-tls-keys` writes unique self-signed
   RSA-2048 material at install (`--root`, `--force`). `.gitignore` covers those paths.
   Treat every copy of the old keys as compromised.
7. **P0.2 (C4) closed:** deleted `cexe/closeinput.c`, `closeallinput.c`, `lxmisc.c`; Makefile
   and the legacy installer no longer `chmod ug+s`; `exec_with_all_closed*` no longer calls a
   helper. The qmail `vchkpw` 4755 script is gone with the qmail removal.
8. **P0.3 (C1) closed** for `process_server_input()`: auth envelope required before unserialize;
   `do_remote_exec` always sends it (including localhost). `reload_slave_password()` no longer
   writes through a null `$login` (C daemon / `process_single.php`). Tests: `tests/remote/`.
   JSON replacement is planned, not built. Other unserialize-on-untrusted-input sites remain.
9. **P0.4 closed:** web-console stub (no unserialize); Easy Installer disabled (no HTTP
   download/unpack); `set-kloxo-php` no longer writes NOPASSWD sudoers. Tests: `tests/security/`.
10. **P0.5 closed for defaults; multi-server bind is now explicit.** Daemon and PHP SSL
    listener bind localhost on a master; TLS 1.2+; 1 MiB input cap; missing keys fail closed
    (`generate-tls-keys`). A **slave** TLS listener on 7779 binds all interfaces; plaintext
    7776 stays loopback. C1 envelope still required. Long-term allow-listed agent is not built.
11. **P1 (web/DNS shrink) closed:** customer web is Nginx (default), Apache, or none; webcache is none; DNS is
    none/BIND/Knot DNS. BIND is the **default** (`pg_dns=bind`, bind9 enabled). **PowerDNS was
    removed and replaced by Knot DNS** (user decision): `knot knot-dnsutils knot-dnssecutils` are apt-installed and
    prepared (`install-knot`: validated `/etc/knot/knot.conf`, zone dir `/var/lib/knot/zones`) with the
    `knot` unit **disabled** until Switch Program selects it (stops bind9, starts knot;
    only one listener on port 53). Zones are generated by `KloxoKnot` (`lib/php/kloxo_knot.php`,
    `driver/dns/dns__knotlib.php`): `kzonecheck` per zone, `knotc conf-check` for the conf, atomic install,
    `knotc reload`, rollback. `install.sh` uses a temporary `policy-rc.d` (exit 101) plus a
    runtime systemd mask (only for units not already enabled) so apt postinst cannot start `knot`
    (it would take 127.0.0.1:53; BIND owns 53),
    `apache2` (Nginx owns 80/443), or `postfix` (Exim owns 25). Nginx is the **default** web (`pg_web=nginx`, nginx enabled).
    Apache 2.4 is apt-installed and prepared (`install-apache`: PHP-FPM via `proxy_fcgi`,
    `/etc/apache2/conf-available/zz-kloxo.conf`) with the `apache2` unit **disabled** until
    Switch Program selects it (stops nginx, starts apache2; only one listener on 80/443).
    Lighttpd, Varnish, Squid, ATS, Hiawatha-as-site-server, Monkey,
    OpenLiteSpeed, and unused DNS (djbdns/nsd/mydns/yadifa/maradns) drivers and `file/` templates
    deleted. Panel Hiawatha stays under `init/hiawatha.conf.base`.
    qmail/courier/ezmlm code is deleted (user decision: Exim or Postfix only); SpamAssassin is removed — Switch Program Spam is none/rspamd only (disable Rspamd only when POP3+SMTP are both none). Tests: `tests/p1/`.
    Live knot/apache2 start on Ubuntu is **UNVERIFIED**; the real `kzonecheck`/`knotc` have never seen the generated files (fakes only).
12. **P2 first slice:** first-party `php -l` is clean (499 files; PEAR/WebDAV, formmail and
    urlrewrite examples still fail). `__autoload` replaced by `spl_autoload_register`
    (`kloxo_autoload`). Boot-path `ereg*` in `includecore.php` replaced. `csb()` no longer
    throws `ArgumentCountError`. Core `Sqlite` class already used mysqli/PDO (upstream).
    Tests: `tests/p2/`. `getAdminDbPass` throws `lxException`; callers wrap a
    missing `kloxo.pass`.
13. **P2 boot slice:** `include.php` loads on PHP 8 without throwing (`tests/p2/test_boot.php`).
    Program root is derived from the tree / `KLOXO_ROOT` (not a missing `/opt/kloxo`).
    PHP binary is distro `php` (`kloxo_php_binary()`, `init/php-cli.sh`, pin
    `etc/path/php`). Prefer `/opt/kloxo/init/php-cli.sh` over bare `php` after
    PHP Used (Sury 8.6 may lack `pdo_sqlite`). A stale pin at 8.6 without
    sqlite is ignored (php-cli / backend / FPM re-pick 8.3/8.5 with sqlite and
    rewrite the pin). `init-panel-db` re-execs under a PHP that has sqlite when
    the current one does not. Login page files
    are shipped under `httpdocs/login/`. Hiawatha 12 drops TLS 1.0/1.1 (no
    `MinTLSversion` directive). PHP-FPM unit runs `init/kloxo-php-fpm.sh`
    (php-fpm8.3 on 24.04, php-fpm8.5 on 26.04). Browser login
    against MariaDB is **UNVERIFIED**.
14. **P3 CLI skeleton:** `kloxo/bin/kloxocp` (`help`, `version`, `status`, `doctor`,
    `snapshot`, `rollback`, `component list`). `update` / `component upgrade` /
    `install` after a clean doctor still exits **2**. `install.sh` bootstraps
    Ubuntu 24.04 from `https://github.com/ARDZIVE/kloxocp.git` (public; apt packages,
    `/opt/kloxo` symlink, TLS keys, `kloxo-php` unit, pinned Hiawatha 12.4 build,
    `init-panel-db`).     Default panel login is **admin / admin**;
    `password_contact_check()` blocks the UI until that password is changed
    (`check_raw_password('client', 'admin', 'admin')`). First-login / Change
    Password writes SQLite (`metadbaction=writeonly`), updates `kloxo.pass`
    only (no MariaDB from FPM), then `kloxo_finish_local_redirect()` which
    always exits. `lx_frm_inc` also hard-exits when `kloxo_skip_was` is set,
    and `Lxclass::was()` refuses backend sync under that flag.     Modify POSTs that always redirect (update / add / confirmed delete)
    defer page chrome (`__kloxo_defer_chrome`) so `Location` can fire;
    unconfirmed delete still prints the confirm UI (deferring it made the
    empty-redirect fallback send users to Home with no delete). Delete
    return URL falls back to the class list when the session value is
    missing. Printing Home first left the busy "Please wait..." stuck on
    the Change Password form.
    The login page soft-fails a
    missing/unreadable `panel.sqlite` (or missing `pdo_sqlite`) so the form
    still prints instead of logos-only with `display_errors=0`; it shows a
    short DB-repair hint. A sign-in form left open keeps its PHP session
    (`kloxo_login_session.php`, `login/keep.php`, FPM `session.gc_maxlifetime`
    43200). A stale login token returns the card with “This sign-in page was
    open too long. Please sign in again.” Live Ubuntu UNVERIFIED. `/var/lib/kloxo` is `0750` lxlabs (was `0700`,
    which blanked login when chown failed). Installer pins panel PHP with
    `pdo_sqlite` (`run_panel_php` / `php-cli.sh`) and re-pins after
    `install-site-php`. Apt repo, Debian packages, and package-level
    update/rollback are **not built**. Tests: `tests/p3/`, `tests/install/`,
    `tests/p2/test_login_session.php`, `tests/p2/test_mariadb.php` (php-cli;
    do not run the Ubuntu installer or a Hiawatha compile). Live first-login
    password redirect after deploy is **UNVERIFIED**.
15. **Ubuntu panel schema + Hiawatha:** `kloxo/bin/install/init-panel-db` writes
    `/var/lib/kloxo/panel.sqlite` from `file/sql/db-structure-base.sql` plus
    `file/storage/migrations` (`KloxoStore` / `KloxoSqlite`; `--sqlite-only`
    skips MariaDB; `--data-dir` / `KLOXO_VAR_LIB` for tests). Stats are
    `/var/lib/kloxo/stats.sqlite` (migration **002_visitor_details**: top pages,
    referrers, status codes, UA families, hashed visitors; panel UI at
    Domain Home `n=web&a=show&sa=stats`, Domains list icon `o=web&a=show&sa=stats`
    (the list adds the domain row after `n=`, which used to open web then domain
    and print “Trying to init a non described list domain in Web”);
    `kloxo-stats.timer` every 5 minutes; Nginx dual-logs
    to `/var/log/kloxo/domains/<domain>/access.log`). MariaDB is still created when it is up
    (customer databases, phpMyAdmin, mail; 10.11 `CREATE USER` + `GRANT`).
    The panel UI does not need MariaDB. `kloxo/bin/install/install-hiawatha` pins
    Hiawatha 12.4. `create.php` calls `init-panel-db` and skips CentOS
    `tmpupdatecleanup`. Default admin UI password is `admin` (override with
    `KLOXO_ADMIN_PASSWORD`, min 8). Admin `syncserver` is seeded as `localhost`
    (empty value made PHP-settings alerts look up `pserver-`). IP list on
    Ubuntu is read from `ip -4 addr` (`lib/php/kloxo_ipaddr.php`); the panel
    does not write ifcfg or `/etc/network/interfaces`. `phpini` sync queries
    `php_type` (not `php-type`).     PHP Used lists apt php-fpm (`kloxo_phpver.php`,
    every branch from 5.6 through the latest, each with its latest patch;
    default is the newest installed). A fresh `install-site-php` installs only
    that latest stable series; extra branches are added later and do not
    remove versions already present. Packages come from distro apt then
    Ondřej Surý's APT repo
    (`https://packages.sury.org/php/`, deb822 Signed-By, suite = Ubuntu
    VERSION_CODENAME; not `ppa:ondrej/php`). Per-domain PHP-FPM pools live in
    `/etc/php/X.Y/fpm/pool.d/kloxo-<domain>.conf` with socket
    `/run/php/<domain>-phpX.Y.sock` (`KloxoPhpfpm`).     Domain Web Features PHP Selected sends `KloxoPhpfpm::applyDomain` to
    kloxo-backend via `rl_exec_get` (the panel user cannot write `/etc/php`).
    Web Features no longer has a Pagespeed switch. Ubuntu Nginx is not
    built with Pagespeed, and the installer does not add the module. The
    per-domain disable only mattered when a custom
    `/etc/nginx/conf.d/pagespeed.conf` already existed
    (`tests/p2/test_webfeatures_no_pagespeed.php`). The leftover
    `disable_pagespeed` column stays. Checked in the sandbox panel
    (aklor.com and example.test Web Features: no Pagespeed switch;
    Update saved on both). Live Ubuntu **UNVERIFIED**.
    Update does not run `/script/fixweb` in the HTTP request (that printed
    into the page and blocked until php-fpm/nginx finished, leaving only the
    simplicity background). A failed pool write is an `lxException` with the
    real reason. Domain add runs `KloxoPhpfpm::checkWeb` (`nginx -t` /
    apache configtest) as root via kloxo-backend — as lxlabs it warns on
    the `user` directive then emergs on `/var/log/nginx` and aborts Add
    Domain. `validateWeb` tests only the active web driver.     Webserver Configure
    Multiple PHP Install has **Check for new PHP versions**: a modal lists
    only php.net stable `phpX.Y` series that are not already Available; selected
    extras are saved in `etc/conf/sitephp-offer.json` and appear in
    Available so they can be installed later (the check does not install
    them). Multiple PHP Install submits selected `phpX.Y` ids (dual-listbox
    Available and/or Selected) and sends `KloxoPhpver::queueInstall` to
    kloxo-backend (`rl_exec_get`; the panel user cannot systemd-run or apt)
    which queues `install-site-php --versions=` under `$ROOT/log/`. If 7776
    does not answer, the panel drops `log/sitephp.request` for the backend
    30s loop and kloxo-watchdog;
    Multiple PHP Remove sends `KloxoPhpver::queueRemove` the same way
    (no in-process fallback as lxlabs). The Remove list is installed
    extra `phpX.Y` (cli or fpm binary) except PHP Used. Purge is the
    whole series (`phpX.Y`, fpm/cli/common/extensions, `--auto-remove`)
    after `systemctl stop phpX.Y-fpm`; ok only when the binaries are gone.
    Update on either form stays on Webserver Configure and shows a
    progress bar per phpX.Y (`kloxo-sitephp.js`, admin-only
    `theme/lbin/sitephp-progress.php`, `log/sitephp.jobs`; the progress
    box is 600px centered like the other updateform blocks; bars keep a
    stripe/shine animation while the job is running). When a job
    finishes the version moves between the Install and Remove lists
    (installed = phpX.Y cli or fpm binary; a leftover `/etc/php/X.Y`
    dir after purge does not keep it on Remove) and the progress box is
    hidden at once. A leftover
    `queued`/`running` jobs row after the lock is gone is completed to
    100% (`completeIdleJobs`; the bar no longer stays at
    “Waiting to start removal”). The old scanner only
    saw `/opt/*m`. phpMyAdmin is not in the tree; `install-phpmyadmin`
    installs a self-contained 5.2.3 tarball under
    `httpdocs/thirdparty/phpMyAdmin` (Hiawatha 405 otherwise).     Admin SQL
    Manager opens `kloxo-signon.php` in a new tab (`kloxo_pma_href`,
    `target="_blank"`; never mywebsql). A live panel-admin session is
    signed in as MariaDB `kloxo_pma`@`127.0.0.1` (not `root`: root@localhost is unix_socket, error 1698 over TCP) (`pma.pass`, WITH GRANT OPTION,
    no password in the URL; `AllowRoot` is on) and redirected into
    phpMyAdmin in that tab. Cross-site GET does not auto-SSO. Other users
    still get the MySQL logon form (signed CSRF; admin may leave the
    password blank). `KloxoPmaSignon` cookie path `/` so phpMyAdmin index
    can read it. There is no SignonScript; PMA uses SignonURL.
    OS `root`@`localhost` stays unix_socket. The SQL Manager **tile** (phpMyAdmin,
    new tab) is **admin-only**: pserver Basic (`webmailanddb`), not home Domain.
    A client (or admin) click on a specific database opens
    `kloxo-signon.php?db=<nname>` as that mysqldb's MariaDB user with
    phpMyAdmin `only_db` (never `kloxo_pma`).
    Live phpMyAdmin login
    after this change is unverified; re-run `install.sh` after pull.
    Add Database creates a real MariaDB database (`KloxoMariadb`: CREATE
    DATABASE utf8mb4, CREATE USER + ALTER USER + GRANT for localhost /
    127.0.0.1 / `%`). IDENTIFIED BY quotes the password (native `?` is a
    1064 on MariaDB). The driver no longer `exit`s on the missing PHP
    `mysql` extension and no longer uses `GRANT ... IDENTIFIED BY` (removed
    in MariaDB 10.4+). Live Add Database on Ubuntu is **UNVERIFIED**.
    Component Info uses Ubuntu package names (`kloxo_component.php`) instead
    of CentOS `set.*.lst` RPM names; Hiawatha is the panel binary. Live
    Component Info list is **UNVERIFIED**.
    The admin Servers list always has a `localhost` pserver (`init-panel-db`
    seed + `pserver::ensureLocalhostServer()`); empty `ostype` no longer blanks
    the hostname cell.     The Update screen (`lxupdate`) shows **10.1-2027010203**
    (Detected / Installed RPM / Latest RPM) and note **Kloxo fork by Hampik TALATINIAN**;
    it omits the left Find box; it reads the local `kloxoversion` (no `yum`). `exec_class_method` no longer TypeErrors on a
    missing `initThisObject`. The Update Now path does not run
    `bin/update.php` (`kloxocp update` is still not built). Autoload loads
    `*_none` drivers (`dns__none`, `web__none`); Switch Program no longer
    TypeErrors on those classes. Client mail counts read
    `/var/log/mail.log` (Ubuntu) or `/var/log/maillog` and do not call
    `feof(false)` when the file is missing.     PHP Configure (`phpini` show)
    and Advanced PHP Configure (`sa=extraedit`) always share exactly two
    beige-header tabs labelled **PHP Configure** and **Advanced PHP Configure**
    (`a=show` / `a=updateform&sa=extraedit`); no parent Home/Domain tabs on
    either page (`kloxo_print_object_property_tabs` forces `phpiniPropertyTabs`
    / `phpiniPropertyTabsForParent`; parent fallback skipped for phpini URLs).
    `kloxo_menu_title` must not assign `$ghtml->frm_o_o` (that shadowed
    `__http_vars` and made the first tab read **Home** with a bare `a=show`).
    On Mail Server Settings, SMTP Protection and Whitelist IPs, menu titles
    stay the item names; the mail tab helper only renames a URL that is
    itself a mail page, or a bare Home URL (`tests/p2/test_menu_title.php`).
    extraedit no longer dies in
    `getSelfList`, a missing parent, or a missing panel DB password; nested
    `phpini_flag_b-*` field descriptions no longer TypeError; heading uses the
    phpini nname (`client-admin`); Output Compression is a text value (`off`),
    not a checkbox; defaults match Kloxo-MR screenshots (execution 600, input
    180, post/upload 1024M, allow_url_include on, PHP-fpm Type static,
    extensions `.php .php3 .php4 .php5`); a client session path is
    `/home/kloxo/client/{user}/session`. A client Advanced PHP Configure save
    used to write the client row and then reload with the localhost values,
    because `setUpInitialValues()` copied every non-empty server field over
    the saved client field. The reload now keeps a saved client or domain
    value and uses the server value only when that field is empty
    (`phpiniSavedOrInherited`, `tests/p2/test_phpini_save.php`). Checked in
    the local sandbox: client Memory Limit 384M survived Save and a later
    localhost change to 320M; localhost saved 320M and execution time 120.
    Live PHP Configure after deploy is **UNVERIFIED**. The panel top-right logo is the Kloxo CP wordmark
    (`login/images/kloxo.png`), not Kloxo-MR. Live logo after deploy is
    **UNVERIFIED**. Watchdog list matches Kloxo-MR (Switch To Another,
    add form, eight default services); mail action is `__driver_mail`
    (Exim) not qmail. webcache (`8080`, `__driver_webcache`) and webproxy
    (`30080`, `__driver_webproxy`) are nginx frontends to `127.0.0.1:80`
    (`install-webfront`; no Varnish/Squid/ATS) and seed as on.
    Live Watchdog after deploy is **UNVERIFIED**.
    PHP config forms apply the
    usual defaults (600s / 128M / 1024M / disable_functions) when the
    stored `phpini` blob only has a session path. Admin Resource Plan
    add form uses unlimited quotas and flags on (Easy Installer stays
    off). PHP Module Status lists Ubuntu
    `/etc/php/<ver>/mods-available` (plus leftover `/opt/*m` and
    `/etc/php.d`); enable/disable uses `phpenmod`/`phpdismod` on those
    paths, not `.nonini` renames.     Traceroute works for admin and client: Host/IP Trace form on the list
    (session host, no SQLite child, quota bypass, `__ac_desc_add` intercept);
    Task menu link for every login plus admin Server and client Home tile;
    backend then local `KloxoTraceroute`; packages `traceroute` /
    `iputils-tracepath`; parses both formats (tracepath `no reply`,
    `0.456ms`); times to 3 decimals; `*` for unreachable; one-row note when
    the binary is missing or no hops. Live after deploy is UNVERIFIED.
    Services list collapses httpd/apache2 and named/bind9 to one preferred
    row; start/stop/restart/boot use absolute `systemctl --no-block` with pipe
    timeouts via `Service::runServiceControl` on the icon click (so list
    children are not skipped by `login->was()`). Column headers are Start /
    Stop / Restart. Stop/disable/restart of kloxo-php / kloxo-web /
    kloxo-backend / hiawatha is refused on click while those icons stay visible;
    Sb/State toggles are view-only for them. MariaDB is not protected (the panel
    database is SQLite; customer DBs / phpMyAdmin / mail still use MariaDB).
    `Service__Linux` is always loaded with
    the Service class so protection cannot be skipped. Live Services actions
    UNVERIFIED.
    File Manager Thumbnail/resize checks `/usr/bin/convert` (or `magick`),
    not CentOS `rpm -q ImageMagick`; `install.sh` packages `imagemagick`.
    Default SQL is MariaDB (`enable --now mariadb`); mysqld/mysql alias rows
    of the same unit are not listed; a distinct MySQL package stays stopped
    until started from Services.
    Localhost File Manager / Switch Program / Traceroute / Cron Tasks
    no longer die with `No socket connect to server localhost`. Panel
    FPM is `lxlabs`; `remote_exec` sends privileged work to
    `kloxo-backend` on loopback 7776 (root) and falls back to
    `do_local_action` if that socket is down. File Manager listing
    skips unreadable entries, treats `/` as a directory, and the list
    toolbar keeps the Kloxo-MR search box (the left Find column stays
    hidden).     When FileGator is running on loopback, the File Manager list
    opens FileGator in the panel, including localhost whose root is `/`.
    The localhost File Manager tile used to open with an empty folder name,
    and the FileGator opener answered `forbidden`. That link now uses `/`,
    and an empty File Manager name is treated as the root.
    That list no longer shows the File Manager / Permissions / Ownership /
    Disk Usage / Upload / Thumbnail strip.
    The panel session is the only File Manager sign-in. The FileGator
    login card is removed, and FileGator password login is refused.
    If the FileGator cookie is missing or stale, the proxy opens a new
    FileGator session from the panel session. A lost panel session is
    handled by the panel login.
    Stock FileGator 8.2.0
    refuses child paths when storage is `/`, so install builds that
    release with the root-path check fixed and sets storage to `/`.
    The published FileGator password is replaced at install and again
    on update if it is still the published one.
    The panel user can read the FileGator config and write the scope
    file; the user database stays root-only. If that config is not
    readable, the File Manager list stays on the Atlas page.
    If FileGator is not answering, the Atlas list stays.
    The File Manager page hides the legacy list until the new UI mounts.
    If that script never runs, the list is shown again after 2.5 seconds
    so an update cannot leave a blank page under the Atlas header.
    The File Manager frame runs FileGator 8.2.0's own page. The proxy
    adds only `theme/css/filegator-embed.css`, which hides the FileGator
    logo and account menu, drops the path breadcrumb, and lets the listing
    use the full frame. The folder tree is the first toolbar icon and
    Refresh is the last; the name appears on hover. Refresh uses the
    supplied circular arrow. Download sits
    immediately to the right of Upload.
    New folder uses the panel folder icon in the folder orange #f69e00, and
    File Manager folders use that same color. New file uses the panel file
    icon. Copy, Cut and Paste use the supplied toolbar icons. Copy keeps
    the selection on the clipboard, and Paste puts those items in the open
    folder. Cut keeps the selection, and Paste then moves those items. The same toolbar
    always lists every action icon: the folder tree, Upload, Download,
    New folder, New file, Edit, View, Copy, Cut, Paste, Move, Rename, Zip,
    Unzip, Permissions, Ownership, Calculate size, Delete, Trash and Refresh. Share stays
    on the row menu. Edit is active for a file with no extension, such as
    README, and opens an editor that can save that file. View is active for ico, gif, png, jpg, jpeg, webp and
    svg, and opens a viewer that previews those types. Ownership opens a
    modal with the current user and group; an administrator can change
    them there. A command that cannot run stays visible and disabled.
    Selecting a row does not hide Upload, New folder, New file, the folder
    tree or Refresh. Selected items use those toolbar commands;
    the FileGator selection action bar stays hidden. A double-click on a
    name does not rename on the line; Rename stays on the toolbar and the
    right-click list. A click on a row
    selects that row. Dragging the pointer from one row to another selects
    every row it passes. A double-click on a folder row opens that folder. Every delete opens a Trash
    confirm: the files are listed, Confirm moves them to the trash, and Skip
    the trash permanently deletes them. Cancel leaves them in place. Delete
    on the toolbar is a red can. A green can on the toolbar opens the trash so
    the items can be restored or deleted permanently. Restore and Confirm on
    permanent delete close that modal. The Items chip and the Selected
    count skip the hidden `.trash` folder, so Home matches the visible
    listing. The folder tree also hides `.trash`. Opening `/.trash` or
    `/.trash/items` returns to Home and opens the Trash viewer, which
    lists the original names from the trash index. Checked on the sandbox localhost File Manager
    (Confirm to trash, Cancel, Skip the trash, row-menu Delete, toolbar
    Trash, Restore, permanent delete, phone 390 px) and the Atlas fallback
    Trash viewer on aklorcom. Atlas delete confirm was not run because
    that listing is empty. Live Ubuntu UNVERIFIED. Move opens FileGator's folder picker; a folder
    click only selects the destination, and Confirm runs the move. Close
    leaves the items where they are. Search sits on
    the right of that same toolbar row and uses the panel search bar:
    32px tall, 11px corners, surface fill, the panel magnifying glass,
    and the same hover and focus ring. The listing has no checkbox
    column and no actions column; a row click still selects, and a
    right-click still opens the actions list. Search results open in a modal
    that keeps the search field, so the query can be changed while the
    results stay on screen. Choosing a result closes the
    modal and opens that folder, or the folder that holds that file, in
    the listing; a chosen file is selected. Close, the backdrop and Esc
    dismiss the modal and leave the listing where it is. File Manager
    modals stay compact: FileGator dialogs use 12px padding and shorter
    fields, the Move tree is at most 280px tall, and the Upload, Trash,
    Ownership, View and Edit cards are narrower with tighter padding.
    Every File Manager modal uses the same dark top bar as Upload,
    including Rename, Mode, Move, New folder, New file and Search.
    The Trash Confirm button uses the same primary style as Rename
    and the other File Manager modal actions.
    Checked on the sandbox localhost File Manager (Rename, Mode, Move,
    Upload, Trash, Ownership, View, Edit and Search on desktop; Rename
    and Upload at 390 px). Live Ubuntu UNVERIFIED. Search itself was
    checked on the
    sandbox localhost File Manager (desktop light, phone 390 px, no
    checkbox column, magnifying-glass icon, search field inside the
    results modal, query change, file click, folder click, Enter, Close,
    backdrop, Esc). A search from `/` on this Mac still times out, so the
    result rows were fed through the FileGator search API in the iframe.
    The Atlas fallback search on aklorcom uses the same magnifying glass;
    that listing is empty. Live Ubuntu UNVERIFIED.
    The listing has a Perms column
    with each item's octal mode. The Perms title uses the same header type as
    the other columns. Modified dates read as
    `2026-12-25, 18:27`. The Modified title and dates are aligned left.
    Desktop listing rows are 28px tall. Those buttons,
    the folder tree, file rows and row menus use the panel Font Awesome
    solid icons. The row action menu draws Edit, Download, Copy, Move,
    Rename, Zip, Mode and Delete with those same icons. The Move toolbar
    icon is the curved arrow beside two squares, the Rename toolbar icon is
    the supplied mark with an A and a text cursor, Zip uses an archive box, the Unzip toolbar icon is
    the open box with an arrow rising out of it, and Calculate size uses
    a hard drive. While that list
    is open, a click anywhere on the screen hides it. Folder nodes and file rows use the panel colours. FileGator
    scripts are streamed unchanged. The old overlay
    (`theme/js/filegator-panel.js`, `theme/css/filegator-panel.css`) is
    gone: it watched every listing change, paged rows, measured folder
    sizes and rewrote FileGator's scripts, and that work made folder
    open wait. The frame fills the page container down to the dock, so
    the folders sidebar is as tall as that container and scrolls when the
    tree is longer. The sidebar has no Folders title. The top of the
    sidebar has a Home button, a folder path field, Go, and Collapse All.
    FileGator leaves that tree closed until `filegator.tree` is `open`.
    The embed opens it on a first visit, and a closed tree hides the
    sidebar instead of leaving an empty column.
    Checked on the sandbox localhost File Manager (Go to `tmp/pear`, Home,
    Collapse All, phone drawer) and the Atlas fallback bar on aklorcom.
    Atlas Go and Collapse All with real folders were not run because that
    listing is empty. Live Ubuntu UNVERIFIED.
    FileGator's dialog rule that caps `.tree-body` at
    `60dvh` is lifted for the sidebar and kept for the Move folder picker.
    The panel does not measure the listing to size the iframe.
    The folders sidebar width can be dragged from its right edge,
    and that width is kept in `localStorage` (`kloxo-fm-tree-w`).
    The phone folder drawer keeps FileGator's own width.
    Checked on the sandbox localhost File Manager (sidebar matches
    the listing height, expanded tree scrolls, 1440×900, phone
    drawer) and the Atlas fallback on aklorcom (sidebar matches
    the listing; that home has no folders to scroll). Live Ubuntu
    UNVERIFIED.
    The FileGator list does not start a folder size walk. A usage walk
    of `/` is refused, and any other walk stops after two seconds, so
    the panel request is not held by a disk scan. The Atlas fallback
    list still shows folder size for a home that is not `/`.
    Upload on the FileGator listing uses FileGator's own upload for
    files. The upload progress panel sits at the top of the listing.
    A drop clears the dashed drag outline. The Upload button opens a modal
    to choose a file or an entire folder. A dropped folder, and a folder
    chosen from that modal, keep the folder, its subfolders and the files
    in each. There is no separate Upload folder button. The panel Upload
    tab keeps its file field and can take a folder the same way. The proxy still rebuilds a
    multipart body when PHP leaves `php://input` empty, and it still
    sends FileGator's HTTP status before the response body.
    A download of several selected items is a zip of every selected item.
    The panel proxy keeps each repeated path in that download request.
    Panel login sessions stay in `kloxo/session/` and are not committed.
    Live Ubuntu after this change is UNVERIFIED.
    Live Ubuntu is UNVERIFIED. The Atlas list has a folder tree on the left
    (`theme/lbin/file-tree.php`), rendered with the bundled Headless Tree
    1.8.1 (`theme/js/headless-tree/`, MIT). Domain File Manager URLs omit the
    name of the single `web` object; the tree opens that object and
    lists its folders. The sidebar is a traditional tree: a closed folder
    when the branch is shut, an open folder when it is expanded, a
    chevron that points right when the branch is shut and down when it
    is open, and dotted indent guides. Opening a folder keeps that tree on screen and
    only replaces the file list. Opening a folder, the parent row, a path crumb, the
    tree, Refresh, Hidden, and the pager fetches that listing and
    rebuilds the File Manager in place; the address bar follows with
    `history.pushState`, and Back restores the previous folder or page
    without a full panel reload. Checked on the sandbox localhost File
    Manager (list, tree, crumb, parent row, Home, Refresh, Hidden,
    page 2, 20 items per page, and Back) and a sandbox domain File
    Manager whose home is missing (Refresh only; no folders to open).
    The kept tree was checked on the sandbox localhost File Manager
    (open hampik, collapse Users, Home, Refresh; the same tree node
    stayed, with no Loading folders text) in light, dark, and 390px.
    The open and closed folder icons were checked on that same sandbox
    tree (Users expanded shows the open folder, Applications shows the
    closed folder, collapsing Users switches it back) in light and dark.
    The disclosure chevron was checked on that tree: a shut node points
    right, Users expanded points down, and collapsing Users points right
    again, in light and dark. The chevron button has no border.
    List rows are 28px tall and alternate the surface and surface-2
    backgrounds. Live Ubuntu is UNVERIFIED. Content tabs and toolbar commands use human labels
    (File Manager, Permissions, Ownership, Disk Usage, Upload,
    Thumbnail; T Hidden, New dir, New file, Copy, Cut, Paste, Trash,
    Remove, Zip, Refresh, Show All), not `Update_perm`. The command row
    is icon-only: each action is a 30px button with a 16px stroke icon, and
    hovering or focusing it shows the Atlas name popover. Panel controls
    carry that label as `title` or `aria-label`; both are shown in the
    same Apple liquid-glass Atlas tooltip, and the open tip is fully opaque.
    The top-bar notification bell uses that tooltip: Notifications, or
    Notifications (N unread) when the inbox has unread items.
    The breadcrumb strip and the page tabs skip that tooltip, so hovering
    Domains does not show a Domain chip over the crumb. The Vahanak
    logo also skips it, so hovering the lockup does not show a
    Vahanak home chip. The command search also skips it, so hovering
    the search bar does not repeat Search or run a command. Generic list
    cards (Mail Accounts, Services and the other lists) also skip it:
    Delete, Refresh, Search, Show All, table column headers and row
    icons do not show a hover message. File Manager keeps the toolbar names.
    The tooltip and the dock hover name use that glass: a white tint
    at 50% in light and 8% in dark, `blur(6px) saturate(180%)`, a
    specular shine, a gradient rim, and inset edge light. The bottom dock,
    the phone bottom bar, and the section flyout keep the frosted glass
    fill. File Manager toolbar icons use that
    one tip only. The tip sits on the visible icon: a hidden FileGator
    svg with no size is skipped, so Refresh, Upload and the folder tree
    keep the name above the button. File Manager list items and folder
    tree nodes skip that tooltip: hovering a name, time, perms cell, row
    or tree folder does not show Edit, View, Download, the folder path
    or the other row labels. The File Manager frame itself has no
    hover message, so a File Manager chip does not appear while the
    page is loading. A click on the row selects it and
    leaves the command row in place.
    Upload and Refresh on the FileGator toolbar are inline icons
    (`paintGatorBrowseIcons`): Upload is a stroke arrow over a tray,
    Refresh is the supplied circular arrow, and both carry the Atlas
    name. The dark-mode Light / dark button is a sun with longer rays
    so the mark stays readable at 18px. The phone Theme icon uses the
    same stroke. Checked on the sandbox localhost File Manager in
    light and dark; live Ubuntu and Safari are UNVERIFIED.
    Copy, Cut and Paste use the legacy toolbar links, whose
    href is `javascript:storevalue` and whose action is on the form.
    Copy, Cut, Trash, Delete, Zip, Download, View, Rename, Permissions
    and Edit stay off until the selection allows them.
    The listing shows the open folder on the folder card again: the
    folder name, the path (`Home / …`), and the Items count sit on one
    compact line. The FileGator frame uses that same card above the list.
    The upload panel keeps the summary, the file name, the size and the
    status on compact rows.
    Name/Size/Modified sort with folders
    first, a right-click for View, Rename, Download and
    Permissions, and a footer `Selected: n of m`. The command row
    stays in place. A row click selects the item. Owner and
    Perms stay on the list. Live Ubuntu is UNVERIFIED.
    Paste stays off
    until something has been copied or cut. Zip writes
    `<name>-YYYY-mm-dd-HHMMSS.zip` into `__zip/` in the current folder
    (not inside the selected subfolder) and opens that folder; Atlas
    labels it **Zipped files** (`file_zipped` toast). On show the first
    tab is **File Manager** (selected, not Home) with the file list.
    Clicking **Permissions** keeps the ffile path and shows Change
    Permissions (User/Group/Others, Totals, Target, recursive, Change).
    Clicking **Ownership** keeps the path and shows Change Ownership
    (Current, User/Group, recursive, Change; `www-data` on Ubuntu).
    Clicking **Disk Usage** uses `a=show&sa=diskspace` (tab selected)
    and shows the file list with Size and **% Of Tot** (`16,384.00 (13%) / 0`;
    the column is enabled from the request subaction, not only a one-shot
    session `duflag`). Clicking **Upload**
    keeps the path and shows local/http/ftp upload forms. Clicking
    **Thumbnail** uses `a=updateform&sa=thumbnail` (selected; not
    mixed-case `updateForm`) with Width/Height default 20 and Update.
    Atlas size chips (20/50/100/150 Tiny–Large) sit in a centred row
    above the fields.
    Subdomain File Manager opens the folder that already sits inside the
    parent domain document root when the stored docroot is the default
    subdomain name (`Web::getFullDocRoot`). Client File Manager lists that
    related folder and opens it (`Web::rewriteClientFilePath`), including
    when the sibling directory beside the account home is missing. The main
    domain File Manager still lists those folders. A custom stored docroot
    stays in use. `tests/p2/test_subdomain_docroot.php`. Live Ubuntu UNVERIFIED.
    Admin
    `getTrueParentO` / `getParentO` treat `client-admin` as root
    (`isRootClient`: cttype admin, `isAdmin()`, or client nname
    `admin`) and never print `no parent_clname`. Client PHPinfo is
    in-panel `n=web&a=show&sa=phpinfo` (native phpinfo look: PHP 8
    `.e`/`.v`/`.h` tables and stylesheet; `php-cgi -i` when present,
    else `php -i` rendered the same way; Domain Home tile **PHPinfo**,
    `__acdesc_show_phpinfo`); old `a=update&sa=phpinfo`
    redirects there. Live PHPinfo after deploy is **UNVERIFIED**.
    `init-panel-db` seeds `/home/admin`. New admin, reseller and client
    homes are created without `kloxoscript` and `__processed_stats`
    (`seedAdminHome`, `Web::createPhpInfo`; traffic collection does not
    mkdir `__processed_stats`). Existing folders are left in place.
    `tests/p2/test_account_home_dirs.php`. Live Ubuntu UNVERIFIED. Mail To on Cron
    Tasks does not sync the client/pserver through that socket; crontab
    rewrite uses argument-array `/usr/bin/crontab -u` and skips a
    missing job list. `slave_get_driver` is null-safe
    when `slavedb/driver` is missing. Re-check those pages after
    deploy. Server Information prefills description and FQDN
    (`localhost` / hostname). `init-panel-db` rewrites the 2014 dump
    for MariaDB 10.6+/11.8 (error 1118 row size > 8126 on
    `client`/`domain`/`web`): quota columns `varchar(32)`, other
    nullable `varchar(255)` become TEXT, `ROW_FORMAT=DYNAMIC`. Hiawatha
    is not in Ubuntu apt; `install.sh` builds pinned 12.4 **before**
    the schema (so a MariaDB error cannot skip the panel server) with
    static bundled mbed TLS, then starts `kloxo-web` on 7777/7778.
    `kloxo-php` uses a PHP 8-safe FPM pool (no removed
    `allow_url_include` / `magic_quotes_gpc` / `mysql.allow_persistent`),
    with **hard caps** so a hung Domain Home cannot OOM the host:
    `memory_limit=256M` (was `-1`), `request_terminate_timeout=600s`
    (was `12000s`), `default_socket_timeout=15` (was `600`),
    `pm.max_children=4`, `max_execution_time=90`, zlib compression **off**.
    Show/list also set `set_time_limit(45)` and `__var_no_sync`.
    **Never** auto-reload left/top frames after Add Domain (that stacked
    FPM workers on a hung Domain Home and OOMed the box). `kloxocp upcp`
    runs `ensureFpmOomGuards` to rewrite leftover unlimited pools.
    Crash-guard test: `php tests/p2/test_crash_guards.php`. Live OOM
    after Domain Home on Ubuntu 26.04 reproduced (kernel killed processes
    including systemd); fix tested as source/install invariants — live
    UNVERIFIED until fresh install or upcp. Also `Type=notify` (falls
    back to `Type=simple`), and `php-fpm -t` before enable. A successful install prints a boxed login message
    (URL, admin/admin, change password, firewall 7777). On a terminal the installer
    keeps `Progress: [ NN%]` on the bottom line; package installs use apt's fancy
    bar (`Dpkg::Progress-Fancy`). Live Ubuntu fresh install UNVERIFIED. The README
    one-liner downloads `install.sh` from
    `raw.githubusercontent.com/ARDZIVE/kloxocp/main/install.sh` (default
    profile **full**: Exim + Dovecot + Rspamd (Dovecot is the default POP3/IMAP program:
    `pg_pop3=dovecot`, Switch Program offers none/dovecot, `pop3__dovecot` drives apt + systemctl; live switch UNVERIFIED);
    Postfix not co-installed (apt-swap on Switch);
    `pure-ftpd` and `redis-server` enabled; Ubuntu universe enabled when
    needed; no SpamAssassin/sqlite (bogofilter is not offered at all) — panel DB is MariaDB), then
    that script clones if `/usr/local/src/kloxo-cp` is missing, or fetches
    `origin/main` and `reset --hard` when that clone already exists.
    Hiawatha 12.4 needs a writable work dir (`/opt/kloxo/var/hiawatha`
    for new builds; also `/usr/local/var/lib/hiawatha/upload` for the
    current binary) or `kloxo-web` exits 1. Panel PHP is FastCGI on
    `127.0.0.1:39000` (a unix socket plus restarting FPM without
    bouncing Hiawatha produced HTTP 503). `kloxo-php` is Type=simple
    (notify + the wrapper left FPM dead). The FPM pool user is
    `lxlabs` (PHP 8.5 exits 78 if the pool is `root`). `kloxo.pass` is
    `0640` `lxlabs` so FPM can read the DB password (0600 root produced
    `Access denied for user 'kloxo'@'localhost' (using password: NO)`).
    Empty `allowedip`/`blockedip` lists are arrays (PHP 8 `count(null)`
    after login). `createQueryStringAdd()` closes the column list
    (` ) values(`) so login `utmp` inserts parse on MariaDB 11; mysqli
    syntax errors are caught instead of a white-screen
    `mysqli_sql_exception`. Empty SQL results are arrays (`kcount()`);
    admin appearance is seeded as `simplicity/default` (a missing
    `sp_specialplay` row used skin `default`, which has no CSS).
    `db_get_value()` returns empty on a missing row; `strftime()` is
    wrapped (`kloxo_strftime`) for PHP 8.5; dashboard HTML uses
    `kloxo_html()` so `htmlspecialchars(null)` does not spray warnings.
    Panel FPM `display_errors` is off; PHP errors go to `log/php.err`
    (writable by `lxlabs`). Hostname/arch use `kloxo_hostname()` /
    `kloxo_machine()` (PHP 8.5 deprecated backticks). First-party
    `curl_close()` is wrapped (`kloxo_curl_close`); yum/up2date
    package drivers no longer use backticks; panel FPM keeps
    `register_argc_argv` off so PHP 8.5 does not derive argv from
    the query string. First-login password form no longer `exit`s
    before the home action buttons; `createShowAlist` /
    `createShowRlist` use `checkButton()` so a missing `priv` object
    does not blank the dashboard. First-party `ereg*` / `dl()` /
    `htmlspecialchars(null)` leftovers and PHPMailer
    `(boolean)`/`(integer)`, `openssl_pkey_free()`, and
    `get_magic_quotes_runtime()` are PHP 8.5-safe. First-party
    `ereg*` / `split()` (search-engine submit) are
    preg/explode; `kloxo_strftime` no longer calls `strftime`;
    `E_STRICT` is unused. Live theme JS no longer calls `escape` /
    `unescape` / `document.all` / `with`. Bundled PEAR/WebDAV and
    formmail still contain removed PHP APIs and are not on the
    panel path. Feather/xpmenu still uses parse-time
    `document.write`. The simplicity
    main column (`.div_content` / `#mmm`) no longer uses
    `overflow:hidden` plus `height:100%`, which clipped the middle
    of every page.     The leftover splash `flush()` + `ob_start()`
    that dropped the body on FastCGI is gone; `display_exec`
    catches PHP 8 `Error` so a later TypeError cannot blank the
    middle column. Dashboard tile sections use `overflow:visible`
    and stay open unless explicitly collapsed. `getActionDetails`
    / `getTitleOnly` / `get_classvar_description` no longer
    TypeError on a missing `$desc[2]`, which cut the simplicity
    top bar after Server (Security, Basic, Task, Help, Logout)
    and left the home tiles empty. Status, Show/Hide and the clock sit on the
    top-right of the simplicity bar (flex, white-on-blue; the
    clock has a PHP time fallback). A missing `priv` object
    no longer aborts the Resource table before the tiles.
    Live HTTPS login as admin/admin on 37.59.173.71:7777 succeeded.
    Every page died in the Server menu at SSH Client because
    `sshclient::initThisObjectRule` was not compatible with
    `Lxclass` (PHP 8 fatal on autoload). Menu titles now go through
    `kloxo_menu_title`; Status/Show-Hide/time print before the left
    menu; `install.sh` fetches origin and rsyncs a non-symlink
    `/opt/kloxo`. Home is a two-column `table-layout:fixed` table
    (Find/Information/Resource left, tiles right) even when a
    `__v_message` banner is present.     Help/Logout print inside the green `#menu_div` (not a second
    green island) at the right of that strip, immediately left of
    Status. Status, Show/Hide and the clock sit in one horizontal
    row on the red bar. The green bar fills the middle of the red
    top (`flex: 1 1 auto`) so Home…Task and Help/Logout join as one
    strip. Content tabs use `.div_tab_block` folder tabs on the
    beige `{Admin Home}` header; `#mmm` is transparent, `.div_content`
    fills to the bottom of the viewport (`min-height: calc(100vh - 80px)`), and the
    Kloxo logo sits on the right of the screen (`position: fixed; right: 10px`).
    getLastLogin always writes Last Login IP, Current Login IP, and
    Last Login Time (`buildLoginInfoRows`; previous utmp row when
    present, otherwise `—`; `tests/p2/test_login_info.php`). Live
    Information box after deploy is UNVERIFIED. The Kloxo logo is
    inside `#mmm` (not `z-index:-9999`). The first-login password
    gate is a required `#kloxo-password-force` modal that contains
    the warning and the change-password form. Esc and Close do not
    dismiss it; the form is inside the dialog so an Error Box cannot
    cover the fields. The dashboard still renders behind a backdrop.
    Alert popups (`kloxo-error-box`) no longer share `id="showimage"`
    with Generate Password, so Esc and Close hide the visible box.
    Simplicity Status toast (`#div_cfstatus`) sits outside `.div_fixed_right`
    so a long restore/backup message is not jammed into Status / Show /
    Clock; it peeks `frm_emessage` / `frm_smessage` without consuming them
    and auto-opens for 15s. Toast copy is `kloxo_toast_plain` (short plain
    text, HTML/links stripped; full message, no ellipsis). Update/delete use language keys
    `updated_successfully` / `deleted_successfully` / `update_failed`.
    Restore failure throws key `restore_failed`. All panel toasts (Status,
    `print_inline_alert`, login, form-load failures, password-force warning)
    use `.kloxo-toast`: fixed top-centre, white background, light shadow,
    icon coloured for info (blue), success (green), warning (amber),
    error (red). Simplicity content does
    not print a second copy of the Status message. Unread tickets no
    longer set `you_have_unread_ticket`; a red dot on the top-left Ticket
    pill (`#div_ticket`) marks them instead (`checkTicketUnread`). Live toast
    and unread-dot after deploy are **UNVERIFIED**.
    `convert_message` does not index a missing `frm_o_o[0]`.
    Theme CSS links include a filemtime query so a browser
    cannot keep the old simplicity sheet after deploy.
    Log Manager, Driver Configuration, PHP Configuration,
    Backup/Restore, Webserver Configure, SSH Configure,
    SSH Terminal, File Manager, HelpDesk ticket show, Notification,
    Message show, Auxiliary Login show, Update, client Manage DNS, and client PHPinfo no longer show
    the left-column Find box (Message and Auxiliary lists keep the search toolbar).
    Log Manager (`llog`) uses a flex toolbar on one page: **Application** then
    **Log file** (`frm_llog_app` / `frm_llog_file`; `Llog::logApps` with globs
    so rotated files such as `error.log.1` appear) plus **Refresh**. Choosing
    an application auto-opens the newest matching file (`Llog::effectiveLogKey`);
    file options show size and age (`fileOptionLabel`). Content under the
    toolbar (`kloxo_print_llog_content`) has a header with path, size/age badges,
    dark monospace viewer scrolled to the end (the whole file, vertical scroll
    inside the black area), Copy, Download (`theme/lbin/llog-download.php`), and
    Refresh (`kloxo_llog_show_url`; full file via kloxo-backend). Path comes
    from `__http_vars['frm_o_o']` (`kloxo_llog_cgi_path`). Switch To Another
    lists sibling pservers (`getSelfList`). Apps include Syslog, Auth, dpkg,
    Exim, Mail, Dovecot, Rspamd, Nginx, Apache, panel Hiawatha, MariaDB,
    Pure-FTPd, BIND, Knot, Fail2Ban, Redis, Let's Encrypt, Panel PHP/Watchdog,
    Web Cache/Proxy, PHP-FPM, and **LogWatch** (`/var/log/logwatch/logwatch-*`,
    with an on-page hint). CSS `.kloxo-llog-*` in `theme/css/common.css`.
    `tests/p2/test_llog.php`. Live Log Manager after deploy is **UNVERIFIED**.
    **LogWatch** (Security > LogWatch, class `logwatch`): backend
    `lib/php/kloxo_logwatch.php`, page `driver/pserver/logwatchlib.php`,
    CLI `bin/logwatch/kloxo-logwatch`, installer `bin/install/install-logwatch`
    (`install.sh` packages `logwatch` and runs `prepare_logwatch`). The package
    is installed by default but **disabled** until the admin enables it
    (`enabled: false` in `etc/conf/logwatch.json`). Stock
    `/etc/cron.daily/00logwatch` stays muted so it does not run on its own;
    only `/etc/cron.d/kloxo-logwatch` runs when enabled. Enable LogWatch starts
    that schedule (no separate Run Now). Settings: mailto/mailfrom, detail,
    range, format, archives, frequency, hour/minute, save/mail reports,
    keep_days. **Email last report** force-mails the newest file under
    `/var/log/logwatch/` even when Mail Reports is off (`mailLastReport`).
    Reports also appear in Log Manager → LogWatch. Update / Email last report
    call `KloxoLogwatch` via kloxo-backend (`rl_exec_get`); the class is loaded
    from `include.php` and `$gl_class_array['kloxologwatch']` (without that,
    the UI showed `class "KloxoLogwatch" not found`). Restart `kloxo-backend`
    after deploying the fix. `tests/p2/test_logwatch.php`. Live LogWatch after
    deploy is **UNVERIFIED**.
    SSH Configure has one beige tab labelled **SSH Configure** (not Home).
    Manage DNS tabs are labelled **Manage DNS**, **Rebuild**, **NS**, **A**,
    **AAAA**, **CNAME**, **FCNAME**, **MX**, **TXT**, **CAA**, **SRV**,
    **General Settings**. Manage DNS show fills missing `parent_clname` in
    memory only (no `write()` / `setUpdateSubaction`), so `login->was()`
    does not sync the zone after a GET. Record lists skip non-objects;
    `do_list_class` on show is try/caught. Live Manage DNS after deploy is **UNVERIFIED**.
    Client PHPinfo (`n=web&a=show&sa=phpinfo`) prints site PHP as HTML
    in the beige PHPinfo tab (Domain Home **web** tile is labelled
    **PHPinfo**); `Web::createExtraVariables` is null-safe
    when the true parent is the admin client. Live PHPinfo after deploy is **UNVERIFIED**.
    Change Owner (`a=updateform&sa=changeowner`) lists candidate clients
    without calling methods on a null parent; `getList` failures fall
    back to the current parent / login; `Lxclient::updateform` no longer
    loads `general` before the switch (that `getObject` TypeError hid
    the form); `convert_message` returns `''` (not null) so
    `print_information` does not `explode()` a null help string. The
    Change Owner tile is not shown on a **subdomain** (it stays on the
    parent domain / client; a typed-in URL is refused). Live
    Change Owner after deploy is **UNVERIFIED**. SSL Certificates under a web/domain lists
    beige tabs **SSL Certificates**, **Add SSL File**, **Add SSL Text**,
    **Add Let's Encrypt**, **Add SSL Link**; Switch To Another uses sibling
    domains (`web::getSelfList` / `domainWebSwitchList`); columns are User Name,
    Certificate Name, Add Type, Parent Domain, Syncserver. Addform / parse /
    parent-username no longer TypeError on PHP 8. Domain SSL install and
    Let's Encrypt / self-signed issue run as root through kloxo-backend
    (`KloxoSsl` in `lib/php/kloxo_ssl.php`: write `/home/kloxo/ssl`,
    `certbot` or `/root/.acme.sh/acme.sh`, then `/script/fixweb`); the
    obsolete `letsencrypt-auto` path is gone (`file/letsencrypt/tpl` prefers
    certbot; `install.sh` packages `certbot`; missing certbot is
    apt-installed on issue via `KloxoSsl::ensureCertbot` / `kloxocp upcp`,
    and `kloxocp doctor` warns when neither certbot nor acme.sh is present.
    Default Let's Encrypt SAN is apex + www + webmail (not mail/cp/stats).
    ACME HTTP-01 uses the **domain document root** as certbot webroot
    (`/home/httpd/<domain>/httpdocs` or `getFullDocRoot`), not
    `/var/run/letsencrypt` (that mismatch caused live 404s). Nginx
    `^~ /.well-known/acme-challenge/` inherits the vhost `root` /
    try_files; Force-HTTPS / www / remote-webmail redirects skip that
    path; `issueLetsEncrypt` refreshes the snippet, runs fixweb, then
    loopback-preflights the token before calling certbot).
    On failure the addform stays
    open (`$gbl->__kloxo_redirect_back` / `rememberSslRedirects` /
    `resolveRedirectBackUrl` — no bounce to admin Home); on success the
    SSL Certificates list for that domain is shown. Tested:
    `tests/p2/test_ssl.php` (fake openssl/certbot). Live Add SSL File /
    Text / Let's Encrypt on Ubuntu is **UNVERIFIED**. HelpDesk ticket show puts Switch To Another
    at the top (sibling ticket ids) and keeps Ticket / Add Reply /
    Escalate plus the inline Add Reply form (State, Text Reason) and
    Replies list (Changed By, Text Reason, Date, State). The replies
    toolbar search stays. Escalate is a confirmation page (Switch To
    Another, Escalate for N, Update; no extra fields) and no longer
    TypeErrors through Lxclient::updateform. Live HelpDesk ticket
    show/escalate after deploy is **UNVERIFIED**. LxGuard, Host Deny, and the
    LxGuard lists are **removed** (old log paths, `/etc/hosts.deny` writes, TCP
    wrappers unused on this Ubuntu stack). Fail2Ban and UFW do that job.
    Leftover `lxguard*` / `hostdeny` tables stay for schema compatibility.
    A typed-in LxGuard or Host Deny URL answers "This page has been removed."
    (`kloxo_refuse_removed_page`). `tests/p2/test_no_lxguard.php`.
    Live Security menu after deploy is **UNVERIFIED**.
    **Sendmail Ban** is **removed**: the list lived only in the panel database,
    and the Exim driver had no control file to write, so a ban never reached mail.
    A typed-in Sendmail Ban URL answers "This page has been removed."
    Leftover `sendmailban` table in `db-structure-update.sql` stays.
    `tests/p2/test_no_sendmailban.php`. Live client Home after deploy is **UNVERIFIED**.
    **Domain Defaults** (`domaindefault`, labelled Client Processing Logs) is
    **removed**: the only field was Remove Processed Logs from the old AWStats
    run, and Visitor Stats does not use it. Client **Default Domain** stays.
    A typed-in Domain Defaults URL answers "This page has been removed."
    Leftover `domaindefault` table stays for schema compatibility.
    `tests/p2/test_no_domaindefault.php`. Live Home / Other menu after deploy
    is **UNVERIFIED**.
    **Stats Page Protection** and **stats.&lt;domain&gt;** are **removed**:
    in-panel Visitor Stats replaced AWStats. The old stats vhost pointed at
    AWStats and the old fcgiwrap stats socket, and the
    password form wrote an htpasswd file for that page. Domain Home still
    opens Visitor Stats. A typed-in Stats Page Protection URL answers
    "This page has been removed." `tests/p2/test_no_stats_awstats.php`.
    Live nginx vhosts after deploy are **UNVERIFIED**.
    Security has a **UFW Firewall** tile (`a=show&o=ufwfirewall`).
    `install.sh` **enables UFW by default** (`enable_ufw` /
    `KloxoUfw::enable`, panel ports first). When inactive, show offers an
    **Enable UFW** button (`sa=ufwenable` → `KloxoUfw::enable`); no Disable/
    defaults controls and no Managed/Backend line. Show is **list-only**;
    Add Rule / Edit Rule open in an Atlas modal on the list (`atlas-ufw.js`;
  `addrule` / `editrule` forms still post the same update handlers) with
    TCP/UDP/ICMP and optional Comment. Toolbar:
    Refresh, Add Rule, Delete (multi-select). **Port Rules Under host**,
    pink `#fee` toolbar, Advanced Search. Columns # / Action / Protocol /
    Port / From / Comment / Actions (no Family — dual-stack pairs
    collapsed). Actions: edit / suspend|unsuspend / delete; suspended
    rows show a red ● beside Action. `KloxoUfw::collapseDualStack` /
    `suspendRule` / `editRule`. Panel-port deny/delete of last allow
    refused. No left Find box. Live UFW after deploy is **UNVERIFIED**. SSH Terminal is admin-only (pserver
    child, not client home) and shows a WebConsole-like black terminal
    (`Switch To Another`, `root@host #` prompt, command form). Panel FPM
    sends commands to `kloxo-backend` (root on loopback 7776) then
    `proc_open` `bash -lc`; `sudo` works because the shell is already
    root. No Java applet, no `web-console.php` unserialize, no NOPASSWD
    sudoers. Live SSH Terminal
    after deploy is **UNVERIFIED**. Adding a client no longer TypeErrors
    on `implode()` with a string (`contactemail`, `coma_*_list`,
    `kloxo_implode` / `kloxo_list_from`), on a missing plan `priv`/`listpriv`,
    on a null parent quota `used`/`priv`, or on `clone(null)` in
    `lxclientpostAdd`. Continue-without-plan fills `localhost` server
    lists when admin `listpriv` is empty. Ubuntu `createUser` chowns
    `/home/<client>` to `www-data` (not `apache`). Adding a client no longer
    TypeErrors in `notifyObjects` when admin notification has no `notflag_b`
    (install seed omits `ser_notflag_b`). Live client-create after
    deploy is **UNVERIFIED**. Fresh install seeds Resource Plan
    `default_plan` (`nname` `default_plan___client-admin`, description Default,
    Unlimited quotas, localhost web/mail/dns/mysql pools) so Add Client
    Choose Plan is not empty; a re-run leaves an existing row (`seedResourceplan`).
    Adding a Resource Plan does not throw
    `no_dns_template`, creates `listpriv` when missing, sanitizes the
    display name before `validate_plan_name`, and does not consume
    parent quota like a client. Live plan-create after deploy is
    **UNVERIFIED**. Disable Policy disables an account when usage
    reaches the percentage: General Disable Percentage (`dpercentage`,
    default 110) unless the account or plan sets Disable When Usage
    Reaches (`disable_per`, including `off`). Notify Policy
    (`npercentage`, default 90) is the warning. Admin Home → Disable
    Policy is that panel-wide percentage plus Disable notify (admin is
    never auto-disabled); the page has exactly one beige tab
    **Disable Policy** (`Lxclient::disablePolicyPropertyTabs`); a customer opening Disable Policy on
    themselves still gets `can_not_set_own_limit`. `collectquota` uses
    `kloxo_quota_policy_check` (PHP 8-safe string quotas). Tested:
    `tests/p2/test_disable_policy.php`. Live collectquota / admin
    Disable Policy form after deploy is **UNVERIFIED**. Command Center / Timezone / Switch
    Program / Cron Tasks / File Manager / HelpDesk forms no longer
    TypeError on empty lists. HelpDesk ticket show skips Find, lists
    Switch To Another, and Add Reply no longer TypeErrors on a missing
    parent state or notify failure. `init-panel-db` seeds HelpDesk
    category Welcome and ticket 1 (Created By Kloxo, Subject
    Welcome to Kloxo, date = install time). SSH Authorized Keys under localhost
    reads and writes `/root/.ssh/authorized_keys` (a client uses that Unix
    user's `~/.ssh/authorized_keys`) via kloxo-backend; the Full Key box is
    prefilled with this server's public key (`~/.ssh/id_ed25519.pub`, else
    `id_ecdsa`/`id_rsa`, else the SSH host key on Linux; root may generate
    `id_ed25519` if none exist). Add appends that line; the private key is
    never shown; `~/.ssh/config` is not written.
    `homeDir()` / `unixUser()` accept only `root` or
    `^[A-Za-z_][A-Za-z0-9_-]{0,31}$` (no `/`, `..`, or NUL).
    Tested: `tests/p2/test_sshauthorizedkey.php`. Live add/list after deploy
    is **UNVERIFIED**.     Ubuntu Services uses
    `Service__Debian::getServiceDetails` and `systemctl` for
    start/stop/restart; a missing `knot___localhost` row no longer
    blanks the page (`Service::canGetSingle` + `initThisObject`).
    The Services list keeps the catalog (installed or dull), matching recovery,
    with a **Status** column of systemd `ActiveState` only (for example
    `active` / `inactive` / `not installed`, no SubState in parentheses). Debian will not co-install Postfix with Exim;
    that row stays dull until Switch Program SMTP=postfix. Ubuntu
    `postfix.service` is often an alias of `postfix@-.service`; `hiawatha`
    resolves to `kloxo-web`. `systemctl --system` is used. Running/boot state
    come from systemd `ActiveState` / `UnitFileState` (bind9→named,
    mariadb→mariadbd, php-fpm→phpX.Y-fpm). Catalog includes
    fail2ban and ufw (UFW Firewall). Live Services
    after deploy is **UNVERIFIED**.
    Component Info has a
    dpkg driver; Mail Queue reads Exim `exim -bp` when
    present.     Switch Program loads debian.inc on Ubuntu and does
    not index an empty yum version.     SMTP choices are `none`, `exim` (default, `pg_smtp=exim`) and
    `postfix` (the old qmail-toaster label is gone). `smtp__exim` apt-installs
    `exim4-daemon-heavy` and removes Postfix; `smtp__postfix` apt-installs
    Postfix and removes Exim (mail-transport-agent conflict). Hosted mail
    is the Exim + Dovecot + Rspamd stack in `kloxo-mail`.     List and show pages share
    `kloxo_rl_driver` / `setListFromArray` array guards and
    `initThisList` / `initThisObject` Throwable catches so a
    missing Ubuntu driver no longer TypeErrors the whole page.
    Debian package driver is `aptget` (`package__aptget`).
    Re Read IPaddress on Ubuntu uses `ipaddress::fixstatus` and
    `KloxoIpaddr::currentIpv4()`; it no longer calls the missing
    `ipaddress::listSystemIps`. `updateReadIpAddress` returns a non-empty
    `$param` and always redirects to that pserver’s IP Addresses list with
    `updated_successfully` (Resource menu must not use the HTTP referer).
    Directory Index list does not `count()` a missing `dirindexlist_a`.
    Cron Tasks Mail To no longer throws `No socket connect to server
    [localhost]`.
    Home dashboard tiles match Kloxo-MR (90×90 cell, 32px icon
    in a 40px slot, 50px 9pt caption, 3px tile margin).
    Client and admin Domains (`a=list&c=domain`) keep the Kloxo-MR
    columns (S, T, icon shortcuts, Domain Name, Date, Document Root,
    Traffic) when `priv` or `general` is missing; a cell error no
    longer drops the rest of the row. Icon stubs immediately before
    Domain Name (`pvview_f`, `check_dns_f`, `dnvview_f`, `webmail_f`,
    `awstats_f`) keep blank headers: `get_classvar_description` no
    longer fills an empty type-b label with the class name `domain`.
    **DNSless Preview** (`dnvview_f` → `/sitepreview/<domain>/`, Hiawatha
    404 → `theme/lbin/sitepreview.php`) was rewritten as `KloxoSitepreview`:
    requires panel login + owning client (or admin), fetches `127.0.0.1`
    with `Host: domain` (no `/etc/hosts`), prefers Switch Program web/webcache
    ports (skips leftover Apache default page when web is nginx; webcache front
    tries 8081 first), rewrites HTML under `/sitepreview/`. No `hn_urlrewrite`.
    Preview shows whatever nginx returns for that Host. Ubuntu nginx starts on
    `sites-enabled/default` (`/var/www/html`, often the leftover Apache2 default
    page) until `conf.d/zz-kloxo.conf` is present. Domain vhost writes, install,
    `kloxocp upcp`, the watchdog, and kloxo-backend call `kloxo_nginx_ubuntu_heal`
    when that include is missing, port 80 still answers
    `/index.nginx-debian.html`, port 80 does not answer, a panel domain has
    no nginx server block, or a named Host still returns the Kloxo catch-all
    `Default site.` page. The domain template used to stop when
    `posix_getpwnam` missed the site user and wrote a comment-only conf;
    nginx accepted it and every Host stayed on `/home/kloxo/httpd/default`.
    The template now keeps the server blocks, and a domain conf without
    `server_name` is not installed. Domain vhosts include generated copies
    (`listen_nonssl.conf`, `switch_standard.conf`); the heal
    creates any missing copy, and if a panel domain still has no server block
    it writes a direct vhost for that domain. The Apache domain template is
    rendered by the same parser and must not use `include_once` or
    `preg_replace`. `$phpselected` is kept only when it is `php` or
    `phpX.Y` before it is written into the FPM socket path. The nginx
    templates are rendered by `getParseInlinePhp`; they must not use
    `exec` or `preg_replace`, and the parser keeps array input such as
    `certnamelist`. A refused template left nginx running with port 80
    closed. If the rebuilt vhosts do not bring port 80 back, the heal
    restores the Ubuntu default site. The update that first installs this heal is
    run by the previous `kloxocp`, and that updater does not restart nginx;
    the backend restart at the end of upcp loads the new code and starts the
    heal. Live preview after this heal is **UNVERIFIED**.
    `tests/p2/test_sitepreview.php` (fake HTTP). Live preview on Ubuntu after
    deploy is **UNVERIFIED**.
    Live client Domains after deploy is **UNVERIFIED**.
    SQL Manager tile is admin-only (pserver Basic; not home Domain or domain
    show). Clients open SQL Manager from a database row as that
    database's own MariaDB user (`only_db`), not `kloxo_pma`. Live SQL Manager
    after deploy is **UNVERIFIED**.
    Client Administration has no Login As tile (`sa=dologin`). Live client
    home after deploy is **UNVERIFIED**.
    **Hostname** is on the server show page and Server menu (next to Timezone;
    `a=updateform&sa=hostname` on `pserver`, not Administration). Page text
    explains dotted FQDN use; Update validates (`KloxoHostname` /
    `updateHostname`), saves `realhostname`, and as root via kloxo-backend runs
    `hostnamectl` (or `hostname`), writes `/etc/hostname` and `/etc/mailname`,
    and updates the `127.0.1.1` line in `/etc/hosts`. `tests/p2/test_hostname.php`.
    Live Hostname after deploy is **UNVERIFIED**.
    Admin Domains (`a=list&c=domain`) shows the Kloxo-MR add form
    (name, owner confirm, `/home/admin/` docroot, SSL/stats/
    Easy Installer/CGI/PHP, Add) even with no DNS template;
    postAdd synthesizes ns1/ns2 A/MX records from the server IP.
    Mails Per Client (`clientmail` under pserver) shows Switch To
    Another for sibling servers; the list reads that server's logs
    (`/var/log/exim4/mainlog`, then `mail.log` / `maillog`). Counts Exim
    SMTP-auth (`A=dovecot_plain:user@domain`) and local form/panel injects
    (`P=local` with `U=www-data` or `U=lxlabs`) plus Postfix `from=<>` in
    the last two days, not inbound, bounces, or system cron/`U=root`
    (LogWatch, watchdog). Only real `user@domain.tld` rows (not
    `lxlabs@srv` / `root@srv` / `logwatch@…`). Live check on mesrob.com
    dropped admin@/logwatch@ system rows; remaining mailbox counts are
    **UNVERIFIED** against a full send audit.
    Auxiliary Login (`auxiliary`, always `name.aux`; a customer's staff
    is `client_staff.aux`) signs in as the parent client with
    `$login->__auxiliary_object` set. Action log and the session store
    `auxiliary_id`. Disable Admin Login still requires at least one
    auxiliary (`kcount` so a missing list is not a PHP 8 TypeError) and
    `check_disable_admin` only blocks the name `admin` (staff `.aux`
    still works). Privileges are enforced: `delete_flag` on delete
    (list buttons stripped; `__ac_desc_delete` throws; not `Lxclass::delete()`,
    which logout uses to drop the session);
    `pserver_flag` via `canSeePserver` (Server menu, admin Servers
    tile, `pserver` list). New auxiliaries hash with Argon2id
    (`kloxo_password_hash`); `getClassFromName` uses a `.aux` suffix
    so `user.auxmail` is not treated as auxiliary. Disabled auxiliary
    `cpstatus` is honoured even when the parent is admin.
    `tests/p2/test_auxiliary.php`. Live auxiliary login after deploy is
    **UNVERIFIED**.
    DNS Template menu and dashboard tiles list `dnstemplate` (not
    `lxbackup`); opening the list no longer throws `no_ip_address`
    when the IP table is empty. The list tab keeps the add form;
    there is no separate Add this template tab. The add form leaves DNS
    Template Name, Primary DNS and Secondary DNS empty (typed IP fields
    when the IP table is empty; no blocking `no_ip_address` banner).
    Adding a template uses live Ubuntu IPs (or a typed IP when that list
    is empty), does not run `fixIpAddress.php`, strips a duplicate `.dnst`
    suffix, qualifies a blank/short nameserver to `ns1.<template>.dnst`,
    validates primary and secondary NS separately, and writes default
    NS/A/MX records to `dns_record_a`.     Opening a template always shows the
    add-record beige tabs (NS/A/AAAA/…/General Settings; no Rebuild) even
    when `parent_clname` is empty or mismatched (`createShowPropertyList`
    + forced `dnstemplate` tabs in `kloxo_print_object_property_tabs`);
    Find is omitted on the show page. Add (`postAdd`) and delete
    (`deleteSpecific`) write the SQLite row via `writeLocalAndSkipWas`, then
    `__ac_desc_add` / `__ac_desc_delete` call `kloxo_finish_local_redirect()`
    (session write + Location/meta, exit) so the browser is not held on
    `login->was()` / the 20s kloxo-backend timeout (templates are panel-DB
    only; the hang was the success redirect, not the create/delete). Skip
    flag is `$GLOBALS['kloxo_skip_was']` plus `$gbl->__kloxo_skip_was`
    (`kloxo_should_skip_was`). Live template add/delete redirect after deploy
    is **UNVERIFIED**.
    FTP Configure (`serverftp`) beige tab is labelled **FTP Configure**
    (`serverftp::ftpPropertyTabs`). Live FTP Configure after deploy is
    **UNVERIFIED**. FTP Configure (`serverftp`) is seeded as `pserver-localhost` and
    does not sync through the C daemon on first show.
    Re-check the live dashboard after pushing this tree and
    re-running install. The live host still served the previous
    CSS (`position:fixed` Message/Ticket overlaying Home, logo
    `z-index:-9999`) until that deploy.

- **Recovery console** (requirement: the panel must stay able to manage server
  applications when Nginx/Apache or MariaDB are down). Added
  `httpdocs/recovery/index.php` + `lib/php/kloxo_recovery.php` (credential, throttle,
  unit policy, root-side `serverControl`/`serverJournal`) + `lib/php/kloxo_recovery_page.php`
  (request handler). Separate recovery password (hash in `etc/conf/recovery.json`, created by
  `install.sh`, saved to `/root/kloxo-recovery-password`, reset with
  `kloxocp recovery-password`). HTTPS only, CSRF, 5 failures/15 min per address. Root work goes
  through `rl_exec_get` to kloxo-backend. `kloxo-backend` (master) now starts without the
  database (`db_degraded`) and loads it when it returns; `lx_exception_handler` answers a
  DB-down mysqli error (2002/2003/2006/2013) with a 503 linking `/recovery/`; `kloxo-web` and
  MariaDB restart on failure.   `KloxoRecovery::states()` uses `systemctl --system show`, keys blocks by
  `Names`/`Id` (never argument index), asks for the real units `named` /
  `postfix@-`, retries any catalog name that still looks missing, and treats a
  unit file or cgroup as installed when systemd says not-found. The overview
  prints exact status `ActiveState (SubState)`. Start/stop/journal use the
  canonical unit. An **Enable at boot**
  button (`systemctl enable`) is shown on a row whose UnitFileState is not already
  enabled/static. The catalog includes **postfix**. Starting, restarting or
  enabling nginx/apache2, bind9/knot or exim4/postfix stops and disables the
  other of the pair (held so the watchdog does not bring it back). Tests: `tests/p2/test_recovery.php`
  (76 checks, fake systemctl/journalctl, including the bind9→named alias);
  a real backend was also run in a temp tree with the DB unreachable and a non-root client
  call round-tripped through it. The login, overview and journal pages use the panel
  red/beige/green (inline CSS; CSP still `style-src 'unsafe-inline'`). The System
  block (disk, memory, load) is at the top of the overview, above Server applications.
  Overview columns are Application, State, Actions, At boot, Watchdog, Log so Start/Stop stay on screen;
  State is `ActiveState (SubState)`; installed rows come first. Checked against HTML dumps
  in a local browser. **UNVERIFIED:** real systemd as root, Hiawatha/FPM serving
  the page, a reboot with MariaDB failing, `/recovery` without trailing slash, live bind9
  row on Ubuntu.
  Known limit: it needs kloxo-backend to be running and MariaDB-independent; if
  `kloxo-backend` itself is dead the page says so and gives the `systemctl` command.

- **Watchdog** (standalone, cPanel chkservd model). `kloxo-watchdog` systemd service
  (`bin/kloxo-watchdog` + `lib/php/kloxo_watchdog.php`, installed by `install.sh`
  `install_watchdog`, runs on slaves too). Restarts only the failing unit (reset-failed +
  restart, waits until it answers), respects boot grace, enabled-only, panel Watchdog screen
  off switches, `etc/conf/watchdog.json`, holds for units stopped on purpose
  (`KloxoRecovery::serverControl`, `Service__Linux::systemctlRunDetail`), max 3 restarts per
  30 min then gives up with one mail (address from `etc/slavedb/contactemail`, falling back to `client.contactemail` in panel.sqlite; the panel writes that file under the program root when the admin saves the profile (`Lxclient::postUpdate` -> `save_admin_contactemail`), `init-panel-db` copies an existing address; `kloxo-watchdog --test-mail`; recovery console warns only when both are empty). The old
  `watchdog__sync::watchRun` (RHEL `/script/restart-*`, DB-driven notification) is a no-op so
  nothing restarts twice. Recovery console shows a Watchdog column. Tests:
  `tests/p2/test_watchdog.php` (fake collaborators), `test_recovery.php` hold/release, the old
  `test_server_pages.php` Watchdog check updated. **UNVERIFIED:** real systemd as root, real
  sockets/sendmail, live crash recovery, installer enabling the unit.

- **Fail2Ban** (Security > Fail2Ban page, class `fail2ban`, a child of `pserver` like `ufwfirewall`).
  Backend `lib/php/kloxo_fail2ban.php` (`KloxoFail2ban`; run as root via kloxo-backend `rl_exec_get`),
  page `driver/pserver/fail2banlib.php`, installer `bin/install/install-fail2ban` (called by
  `install.sh` `prepare_fail2ban` on master and slave; packages `fail2ban python3-systemd nftables`;
  whitelists the installer's SSH client address). Sixteen jails in `catalog()` (sshd, recidive,
  kloxo-panel, kloxo-recovery, exim, dovecot, postfix, nginx-http-auth, nginx-botsearch, four apache
  jails, apache-overflows, pure-ftpd, mysqld-auth); settings in `etc/conf/fail2ban.json`; the jail file
  `/etc/fail2ban/jail.d/kloxo-cp.local` is generated (never edit by hand): render, `fail2ban-client -t`,
  atomic install, reload, restore the old file (and the saved settings in `setJail`/`setDefaults`) on
  failure. Bans use `banaction = nftables` (not `ufw`) so they stay out of the UFW rule list. A jail only
  runs when its program unit, filter file, journal support (python3-systemd) or log file exists; the page
  shows why it cannot run. Panel and recovery login failures are written by `KloxoAuthLog` to
  `log/auth-failures.log` (user name sanitised so it cannot inject a second address; filters
  `file/fail2ban/filter.d/kloxo-panel.conf` and `kloxo-recovery.conf`; logrotate `kloxo-auth`). Ban refuses
  loopback, whitelisted addresses and the admin's own address; loopback is always kept in the whitelist;
  `/0` whitelist entries are refused. Block IP (per-site web deny) stays. LxGuard is gone. The watchdog keeps
  the `fail2ban` unit running.   Jail availability treats SysV `/etc/init.d/<unit>`, known binaries (e.g. `/usr/sbin/pure-ftpd`),
  and (on the live host) `systemctl show LoadState` as installed — Ubuntu Pure-FTPd often has no
  native `.service` file, so Fail2Ban used to show "Not available / pure-ftpd is not installed"
  while Services showed it active (`tests/p2/test_fail2ban.php` SysV + binary cases). The
  `pure-ftpd` jail watches `/var/log/auth.log` (PAM failures; Debian stock), not the journal or
  the CLF transfer log — after fixing availability, Reload applies the jail (UI shows
  "On, not running" until then).   **Self-lockout / panel ports default:** render never emits
  `nftables[type=allports]`; `ports=all` (Recidive) expands to
  `allPortsExceptPanel()` (SSH/FTP/mail/web only). Only `kloxo-panel` /
  `kloxo-recovery` ban 7777/7778. Panel/recovery maxretry 10. `ignoreip` is still
  only loopback + optional install SSH client — whitelist the admin egress after
  install. A prior true-allports ban needs console `fail2ban-client unban --all`
  then Fail2Ban Reload after upcp.
  Fail2Ban page loads and Reload use a 90s local kloxo-backend read window
  (`kloxo_is_fail2ban_request`): overview runs `fail2ban-client` once per jail
  and apply may `systemctl restart fail2ban` (up to 40s). The ordinary 5s
  window reported "No socket connect to server" while the backend was still
  working, then the page also claimed Fail2Ban was not running and listed no
  jails. A backend miss now says the jail state is unknown. Localhost connect
  retries once, and again after `load-wrapper`. While a restore/backup job is
  running, ordinary local RPC uses 10s connect / 30s read.
  Tests: `tests/p2/test_fail2ban.php` (84 checks: fake `fail2ban-client` and
  systemctl in a temp tree via `KloxoFail2ban::$fsPrefix`, validation, render, apply/rollback, ban rules,
  log parsing, auth-log format, filter regexes translated to PHP, installer `--dry-run`, tabbed UI chrome,
  backend-miss UI, 90s Fail2Ban window),
  `test_server_pages.php` (page, tabs, forms, wiring, a fake-machine render per section). Beige tabs split
  the old single page: **Fail2Ban** (jails), **Banned IPs**, **Whitelist**, **Recent Activity**, plus
  **Ban IP** / **Settings** forms (`sa=whitelist` Add form appears only while open → `updateWhitelist` →
  `KloxoFail2ban::whitelistAdd`). Each list tab has its own toolbar and page-title band
  (`kloxo-f2b-*` in `common.css`). Whitelist trash → `updateUnwhitelist` / `whitelistRemove`; loopback
  rows are required and cannot be removed. **HTTP 400 on every panel
  form POST** (including Whitelist IP) was caused by Hiawatha patch `12.4-large-upload-v1`: after
  `strtoll` it restored `\r` then treated `*endptr != '\0'` as invalid. Fixed in **v2** (validate
  while NUL-terminated; hunk line count must be `+238,23` or `patch` aborts); `upcp` /
  `install-hiawatha` rebuilds when the stamp is not v2.
  **v3 spilled every POST to disk.** On the live 10.1-2027010203 panel, GET and
  `POST` with `Content-Length: 0` still worked, and every `POST` with a body
  (login, Backup Delete, even `/favicon.svg`) returned Hiawatha's 500 card.
  **v4** keeps a POST of 32 MiB or less in memory, spills only a larger POST,
  and parses only the headers when the body is on disk. Backup Delete retries
  with an empty POST and `X-Kloxo-Token` if the body POST returns HTTP 500.
  Local v4 build: small POST and 33 MiB POST both reached a php-cgi echo
  (`GOT` matched `CONTENT_LENGTH`). Live Delete after deploy is UNVERIFIED.
  **Regression (fixed):** security `kloxo_b64_unserialize` used strict `base64_decode` on backend
  replies that still carried the `___...___` exit marker, so every `rl_exec_get` (Fail2Ban, UFW,
  Services) became "Could not connect to server". Fix: strip non-base64 from the blob and strip
  the exit char in `send_to_some_stream_server` (`tests/remote/test_auth_gate.php`). Live Fail2Ban
  after deploy still **UNVERIFIED**.
  **Security T–W (closed through W8):** Argon2id hashing + login rehash; htpasswd bcrypt;
  webcommand API key for mutate; slave TLS peer_name from realhostname; PHPMailer stub;
  unserialize fail-closed; prior V/U/T waves. Checklist tracks W1–W8. New X-wave awaits
  approval after rescan.
  **UNVERIFIED:** a real Fail2Ban (`-t`, reload, `datepattern`, the nftables action, journal matches),
  live bans, `python3-systemd` availability on 24.04/26.04, the installer on a real server, the page
  in a browser, live Whitelist IP after the Hiawatha rebuild.

- **Apps on Domain Home.** The install tile is no longer in the web section.
  Domain and subdomain Home now have an **Apps** section after Mail, with one
  panel-style tile per catalog app. Each tile shows that application's logo
  (`theme/img/apps/<id>/logo.svg`) and its description, and opens the install page
  (`n=web&a=show&sa=clickinstall&app=<id>`). The form is not printed under the dashboard.
  An old Domain Home link with `app=` redirects to that page.
  The last Apps tile is **Apps** and opens the catalog page. Applications is a
  storefront: WordPress is a wide featured card with its screenshot, and the
  other apps are poster cards with a screenshot, logo, description and Install.
  Category chips, a search box, and a `<` button on the left of the Apps title
  return to Domain Home. **Installed** is a tab on the same page. **This domain**
  lists the apps on the open domain. **Whole account** shows a domain list on
  the left and the apps of the chosen domain, including a domain with none yet.
  Each installed app keeps Site, Admin, Clone, Upgrade, Backup, Restore and
  Uninstall. Opening an install form hides the catalog chrome. Uninstall
  shows the deletion steps, then asks for a confirmation click, and removes the
  app files plus the database and database user created at install.
  Checked in the sandbox panel on `aklor.com` with a temporary second domain
  (`shop.aklor.test`): the featured WordPress card and poster cards rendered,
  Wiki and a search for Grav filtered the catalog, the Grav form opened and
  showed the backend-unavailable preflight message, Whole account listed both
  installs, a domain card showed only that domain, This domain hid the other
  domain and the domain list, and the catalog and Installed views fitted 390px
  and the dark theme. Live Ubuntu uninstall and the account Apps view are
  **UNVERIFIED**. A real install, backup or uninstall against kloxo-backend
  was not run in that check.
  Logo credits are in `theme/img/apps/SOURCES.txt` and `NOTICE`.
  Checked in the sandbox panel on `aklor.com` (Apps section, descriptions, tile opens
  the install page, Back returns to Domain Home, old `app=` link redirects). Live Ubuntu **UNVERIFIED**.
  The catalog also has **PrestaShop 9.2.2** and **Moodle 5.3.2**. Moodle is installed
  at the main address only; the form hides the folder field. After install the site
  document root becomes `<docroot>/public` so `config.php` stays outside the web root.
  Moodle needs PHP 8.3 or 8.4. Checked in the sandbox panel on `aklor.com`
  (tiles, cards, forms, screenshot dialogs). Live Ubuntu installs of both apps
  are **UNVERIFIED**.
  WordPress is the first Apps tile. The catalog also includes **Grav 2.2.48**
  (flat-file, no database). Local setup wrote the admin account; the home page
  answered and the admin sign-in opened the dashboard. A live Ubuntu Grav install
  is **UNVERIFIED**.
  Domain Home section headers use their own marks, and each Domain Home tool has
  its own icon. The Custom Button picker lists Font Awesome Free solid, regular
  and brands, Lucide, Tabler outline and filled, and Bootstrap Icons.
  Home Custom Button icons use the same line color as the other section tools.
  A category view uses that category color, the same as the other tiles.
  Checked on the local Home page; live Ubuntu is UNVERIFIED.

- **Atlas look and feel (simplicity skin, CSS-first re-skin).** Design from
  `kloxo-atlas-standalone_v2.html` applied to every panel page, the forced password/Mail Setup
  modals, the busy overlay, toasts, the sign-in page and the recovery console.
  Files: `theme/css/atlas.css` (tokens light/dark/auto via `prefers-color-scheme` and
  `:root[data-theme]`; every rule scoped to `body.atlas`, legacy inline colours/widths beaten
  with `!important` + value-substring attribute selectors), `theme/js/atlas.js`
  (`window.AtlasChrome`: parses the legacy `.div_menu` DOM, builds the glass header extras,
  floating dock + popover flyout, phone bottom nav, command palette (Ctrl/Cmd K or `/`),
  help and logout dialogs, table scroll wrappers; every action `.click()`s the original
  anchor; if the header cannot be built, the page reloads once and the legacy menu stays hidden; `T` toggles the
  theme, saved in `localStorage['kloxo-theme']`), `theme/css/atlas-login.css` (+ `login/index.php`:
  one centred card, same markup/forms). If the admin email is empty or not a real inbox,
  the admin dashboard shows a notice that password reset needs that address. Login and
  Forgot Password do not show that notice; Forgot Password labels the field Email. And the inline CSS of
  `lib/php/kloxo_recovery_page.php` (still no script, CSP unchanged; dark by media query only).
  Wiring: `htmllib::atlasEnabled()` (on whenever a login object exists), `print_include_jscript` links the
  assets, `print_real_beginning` emits `<body class="atlas">` and calls `AtlasChrome.boot()`
  right after the header; `coredisplaylib.php` adds DOCTYPE + viewport; `menu.php` carries
  `data-at` on the 8 top-level groups. `kloxo-toast.js`: success 6 s, info 9 s, warning/error
  15 s, hover pauses, click dismisses. The old feather skin, ExtJS/YUI bundle, XP left-frame
  menu, frameset pages (`index`/`lbin`/`frame_*`), theme backgrounds, webdisk, formmail,
  sesubmit, leftover PHPMailer POP/OAuth files, the VNC Java applet path and the root
  `execzsh.sh` jailshell helper are removed. Atlas is the only panel look; `getSkinDir()`
  always returns `simplicity/default` because Atlas still reads that DOM. Text is Inter and
  code is JetBrains Mono, bundled locally under `theme/fonts/` (no font host). No frameworks.
  Tested: `tests/p2/test_atlas.php` (18 source checks incl. "every atlas.css selector is scoped",
  `node --check`), existing P2/P1/security suites give the same results as `HEAD`
  (the failures that remain fail on `HEAD` too on macOS), 28+ pages screenshotted in headless
  Chrome at 1440 px and 390 px (overflow checked), dark mode on 4 pages, dock/flyout/palette/help/
  forced-modal/toast on desktop and phone, toast timings (success gone at 7 s, error still shown,
  click dismisses), login and recovery page at both widths.
  **Home dashboard (second pass, follows the template's main page):** `theme/js/atlas-home.js`
  (`window.AtlasHome`), `theme/js/atlas-icons.js` (duotone tool icons keyed by menu label) and
  `theme/css/atlas-dash.css`. The legacy Home table is kept in the DOM but hidden (`html.at-home-on`);
  the legacy left column is gone from view and its **Information** and **Resource** tables are parsed
  (`tr[id*=information]`, `tr[id*=resource_usage]`) into the right-hand **Resource usage** panel (gauge
  button in the header; off Home it fetches the Home page, cached 60 s; In use / All switch, grouped
  cards, over-limit/near-limit marks). Home shows: an admin-only overview (CPU / memory / disk rings, network sparkline, uptime, last backup), a **Pinned** chip row, and **Tools** (filter, wrapping category chips, toned category cards). Those admin gauges, pins and the tool filter stay on the admin's own Home. **Switch To Another** on a domain or subdomain submits a GET whose `frm_o_o` brackets are encoded (`%5B`), and the domain Home keeps the domain layout after that switch. Checked in the sandbox panel on `aklor.com`: an encoded domain URL, an encoded subdomain URL, and Switch To Another to a temporary domain and back. The domain layout stayed, and the admin Home still showed the gauges. Live Ubuntu UNVERIFIED. The Atlas top bar is 40px on every page. Page content stays in one centred shell (`--at-shell`: max 1120px on desktop). The bar glass still spans the viewport. Logo, search, clock and tools sit in that same shell, so the top bar items line up with the page content. The health chip keeps its coloured dot; the status words are the chip title. The top-left mark is the Vahanak lockup (`theme/img/vahanak-logo.png`: black VAHANAK wordmark over “Secure Hosting Panel”), 34px tall on a standard screen and scaled down with the same aspect ratio on medium and small screens. Dark theme inverts that black lockup to white. The tab icon and the recovery console mark use the V from the wordmark on a light tile. Checked in the sandbox panel (header at 1440, 900 and 390 px, light, dark and auto dark; sign-in card at desktop and 390 px; recovery mark in light and dark). Live Ubuntu, Safari/Firefox and the browser tab icon itself are UNVERIFIED. The search bar stays horizontally centred on those widths. The search width is fitted again when the health chip appears, so the chip stays clear of the search bar. The admin Home overview is one bar of gauges on a wide screen and stacked cards on a phone. There is no salutation. System state is already on the top bar. On a phone the top-bar chip is hidden, so the same pill sits above the graphs. Pinned is a single chip row with a gold star on each item. Dashboard tiles and Pinned chips keep their rest look on hover: no lift, no tint, and no name tooltip. The Clients board has two views, kept in `localStorage`. Normal View is one wide row of client and hosted site, email, plan, date with time, domains, traffic, switches and actions, plus Parent on All Clients. Quota View is one wide row of client and the usage amounts (Clients when a reseller is on the page, Domains, Traffic, Disk, Inodes, MySQL, Mailboxes, Mail MB). The filter chips, sort, search and Filters share one compact row. Selecting a client covers that row with the selection bar, so the list does not jump down. The Clients toolbar has Message, Delete, Quota View, Normal View and Refresh; Message and Delete use the legacy buttons. All Clients shows the two views and Refresh. Checked in the sandbox panel on Clients and All Clients (light and dark at 1440px, phone at 390px). Message with a selected client opened the send form; Delete reached the confirmation page and Cancel kept the client. Live Ubuntu UNVERIFIED. The real name is under the client, and a reseller is named there. Disabled, Login blocked, Near limit and Over limit are written on that line; a green rail means the account is on and the panel login is allowed. A limited size reads as 18 / 20 GB. From the first paint the legacy table stays hidden and the page shows Loading clients until the board is ready. An unlimited quota shows the used amount and no bar, and a limit is shown as used / limit. Checked in the sandbox panel (reseller and login-blocked fixtures, domain and parent search, dark and 390 px); a delayed board build showed the loading text and kept the legacy rows at height 0. The labeled row measured 79 to 82px on All Clients and Clients at 1440px, with shop showing Login blocked, Near limit, parent north and disk 18 / 20 GB. Sorting All Clients by Clients, Plan, Domains, Traffic or Parent used to empty the list (SQLite has no such columns; the count stayed positive; the board did not mount). `kloxo_sqlite_order_expr` maps those sort keys to real columns. Checked in the sandbox: after that Clients sort, All Clients listed the reseller and the customer again (`tests/p2/test_client_list_sort.php`). Live Ubuntu UNVERIFIED. Mail Accounts Mail Disk Usage now measures each Dovecot Maildir (`/var/vmail/<domain>/<user>`, `KloxoMailUsage`) instead of always printing `0.00`: the old list called a missing `Mailaccdisk_usage` and there is no `pg_mailaccount` driver. The list overlays the live size (kloxo-backend when the panel user cannot read `/var/vmail`). `tests/p2/test_mail_disk_usage.php`. Live Ubuntu UNVERIFIED. Left and right arrows appear on that row only when the chips overflow the visible width. Checked in the sandbox panel with a simulated `/proc` (rings, sparkline, uptime; desktop 1280 one bar, phone 390 stacked, light and dark; Pinned chip opens Services, unpin/pin). Live Ubuntu `/proc` UNVERIFIED. A sticky Tools bar keeps the category chips and filter on one row (no Tools heading or count line) so the filter stays reachable while scrolling. Selecting a category chip (Administration, Resource, Domain, Server, Security, Basic, Advanced) replaces the compact grouped tiles with one card: a tinted header (icon, title, “N tools”, subtitle, “A red icon means: use with care.”) and a 3-column grid of tiles with icon, title, description and a pin star. Reboot, Poweroff and Force Delete Server use a red icon and label. All tools stays the compact grouped view, and those tiles also carry a pin star so a tool can be pinned from the Home page as well as from the menu. Every Home tile can be pinned, including tiles whose label is not in the menu; those pins keep the tile path or form name so the chip still opens after reload, and a tile that opens in a new tab keeps `target=_blank`. Home chips and All tools groups list Administration, Resource, Domain, Server, Security, Basic, Advanced, for admin, reseller and client Home. The dock and the flyout keep Home first, then Administration, Resource, Task, Server, Security, Basic, Advanced. The bottom dock active button uses the same accent wash as the selected page section tab (`--accent-soft` / `--accent`). On a phone the chips stay on one scrolling row. The Pinned header shows the title and the pin count. Checked in the sandbox panel at 1440×900 (top bar 40px on Home and UFW Firewall, first tool at y=358, search opens) and at phone width (top bar 40px, first tool at y=651, one chip row, two-column tools); light and dark. Live Ubuntu UNVERIFIED. Pins: star beside each flyout item,
  dock star ("Pinned", key `9`), `P` on a highlighted item; stored in `localStorage['kloxo-atlas-pins']`
  as `section|group|label`; defaults Webserver Configure, Services, UFW Firewall, Fail2Ban, Mail Server
  Settings. Header: brand, server crumb, command bar, health chip, clock, Message/Ticket icons with counts,
  notification bell, Resource gauge, help, theme, Logout (legacy chips stay in the DOM, hidden under `html.at-js`).
  The four Notification Configure events (ticket added, ticket changed, client added, client deleted) still email
  when the matching checkbox is on, and they also land in `kloxo_notify` (`KloxoNotifyInbox`) even with no contact
  email. Ticket and Message stay on their own lists. The bell shows a red unread dot and opens a dropdown;
  See all opens the Notifications page inside the panel. That page follows the Messages
  and HelpDesk board: content card, breadcrumb, hero chips, All / Unread / Tickets /
  Accounts segments, search, date-grouped cards and a dashed empty state
  (`atlas-notify.css`, `atlas-notify.js`). Opening an item marks it
  read and jumps to the ticket or client (`theme/lbin/notify-inbox.php`, `tests/p2/test_notifyinbox.php`).
  Tickets, messages and notifications stay on the signed-in account. A typed ticket, message or reply URL
  is refused unless that account opened or received it. Client Notification Configure shows only the two
  ticket flags. Reseller All Clients lists that reseller's descendants. Login As keeps `frm_consumedlogin`
  on the bell and inbox links. A ticket reply takes the next free history id. A new client copies the parent
  notification flags. `tests/p2/test_ticket_isolation.php`. Live Ubuntu UNVERIFIED.
  Logout in the top bar is the Font Awesome Free power-off icon in red, with no red background and no
  label (`theme/fontawesome/svgs/solid/power-off.svg`). The phone flyout footer uses the same red icon
  and keeps the Logout word. On a phone the top bar hides the theme, Message and Ticket icons and keeps
  the notification bell and the logout icon; Theme stays on the bottom bar and in the flyout. Clicking Logout opens a
  confirm card titled Leaving already?, with the signed-in name, Stay signed in, and a red Log out
  button. Checked in the sandbox panel (desktop light and dark, 390 px, Stay signed in, Esc, Help
  after logout, command palette Logout, Log out lands on `/login/`). Live Ubuntu and Safari/Firefox
  are UNVERIFIED.
  Admin pages are more compact: content starts 8px under the 40px top bar, breadcrumbs use 8px 16px
  padding, list rows 4px 8px, form fields 32px on desktop, and tighter help / UFW / PHP Configure /
  Backup / Limits / File Manager spacing. Phone fields stay 42px. Checked in the sandbox panel at
  1440×900 (Services first row y=255 vs 287, all 20 rows visible; Action Logs first row y=280 vs 327;
  Timezone field 32px and the select works; Advanced PHP Configure hero 130px vs 170, first group
  y=301 vs 387, page 1508 vs 1810, search filters; File Manager and Permissions; Clients; Backup
  Settings tab; Resource Plan Limit Limited toggle then Discard; UFW chrome only, backend unavailable
  on macOS) and at 390px (Services list, Timezone 42px fields); light and dark. Live Ubuntu,
  Safari/Firefox UNVERIFIED.
  Metrics: `theme/lbin/atlas-metrics.php` (admin only, 403 otherwise, `no-store`) returns raw `/proc`
  counters via `lib/php/kloxo_metrics.php` (no process calls); the browser polls every 3 s while the tab is
  visible, computes CPU % and network rates from deltas, keeps ~48 samples in `sessionStorage`, stops after
  3 failures. Known limits, on purpose: the health chip uses disk/memory/load thresholds, not systemd service
  state; the disk card shows used/free only (no Sites/Mail/DB split: nothing measures it); graphs start empty
  each session; "Last backup" is the newest file in the admin `__backup/` folder (a scheduled backup that
  writes elsewhere will not show); a client (non-admin) Home gets no live cards or backup/uptime cells.
  Tested: `tests/p2/test_metrics.php` (14), `tests/p2/test_atlas.php` (33), screenshots of Home at
  1440/768/390 px in light and dark, flyout + pin toggle (persisted), palette, Resource usage panel (desktop
  right drawer, phone bottom sheet), Domains page crumb/dock, against the sandbox panel with a simulated
  `/proc` (`KLOXO_PROC_ROOT`); the P2 suite fails exactly where `HEAD` fails.
  **No flash of the left column:** `.div_home_left` is `display:none` under `html.at-js` from first paint (CSS,
  not script); the rest of the legacy Home is `visibility:hidden` until `atlas-home.js` adds `html.at-home-done`
  (a 2.5 s CSS animation reveals it if the script never runs). Checked with `atlas-home.js` blocked: left column
  never displayed, legacy tiles shown after 2.5 s.
  **Forms and buttons (third pass):** fields and buttons use their own muted indigo set, not the bright
  dashboard accent: tokens `--btn-primary` `#5B5F97` (hover `#4A4D7D`, active `#3E4169`), `--btn-border`
  `#CBD5E1`, `--btn-text` `#334155`, `--btn-danger` `#B04A4A`, focus ring `0 0 0 3px rgb(91 95 151 / .28)`
  (dark variants defined next to the dark tokens in `atlas.css`). Submit buttons are primary, other buttons
  are outlined secondary, Logout/danger is outlined red; radius 6 px, fields 34 px high, form rows 9 px
  padding, form cards 720 px wide with 10 px radius. List footers ("Show N / Page N") are two compact pills
  (`tr:has(> td > form[name^="perpage"] select)`; no nested `:has()`, it invalidates the whole rule; the select test matters: the top "Page / Show N"
  chip row also has `perpage_N` forms and must not get the footer styling), sticky to the visible width
  on phones. Data tables are one rounded card (`.at-scroll:has(td.collist)`), rows 6 px padding / 13 px
  text, uppercase 11 px headers, zebra on `tablerow1`, indigo hover, toolbar buttons inline (icon left of
  label), Show All inline, pager chips with the selected one in `--btn-primary`; rows do not wrap on phones
  (the card scrolls sideways). Dark mode: a scan of every menu page found only the list footer (broken by nested `:has()`), the Traceroute "Show [N] Go" strip (`td background:#eee`) and `.if12` icons unthemed; all fixed. Form controls are homogeneous across the panel, Home filter, left Find box, list footer, sign-in page (`atlas-login.css`) and recovery console (`kloxo_recovery_page.php`, same `--btn*` values): fields 34 px (login/recovery 40 px) / radius 6 px / 13.5 px regular weight, buttons 34 px / radius 6 px, primary `--btn-primary` for submit, outlined secondary otherwise. Checked by a script over all menu pages (only fields 34 px/6 px, buttons 34 px/6 px, Home tool cards and pills differ, by design). A page still streaming 600 ms after it starts (typed URL, reload, back/forward; no click) also shows the busy modal as "Loading page..." until DOMContentLoaded (`LOAD_DELAY` in `kloxo-busy.js`). The "Switch To Another [select]" bar (`.div_select_switch`) is moved by `atlas.js` `moveSwitch()` into the title band between the title and the login hint (compact, no full-width bar; stacked under the title on phones; stays in place with `.at-switch-keep` if the band is missing). The busy modal is ONE design for every page and skin: pure CSS injected by `kloxo-busy.js` (the GIF `kloxo-spinner.gif` and the per-skin CSS were removed; `atlas.css` only sets `--kb-a/--kb-b/--kb-card`) (frosted blur backdrop,
  card with a canvas block animation (`canvas.kb-blocks`, 30×48.5) and the wait label (`.kb-label`), fade/pop-in, reduced-motion safe; the animation itself has no live text; tested on an
  Atlas page, the sign-in page and a bare page with no skin CSS). The dashboard accent
  (`--accent`, links, tabs, Home) is unchanged on purpose.
  **UNVERIFIED:** a live Ubuntu panel behind Hiawatha, the real `/proc` on Linux, a client (non-admin)
  Home, browsers other than Chrome (Safari/Firefox:
  `:has()`, `color-mix()`, `backdrop-filter` are used), tablet width 768 px, dark mode on all pages,
  the busy overlay in the real flow, a screen reader pass. Known rough edges: Messages multi-select
  "Selected" list overflows slightly on phones; the command palette (z 1100) sits under legacy
  modals; the no-JS fallback still uses the legacy `menu.css`.

Mail Account Auto Responders is one reply desk: Mail Account stays the way back, and Add, Set and Enable live on that screen (one on/off sending switch, reply in use, saved replies, composer). The chosen reply keeps the stored name, including capitals. Old Add / Set / Enable URLs redirect there (`Autoresponder::printStudio`, `theme/css/atlas-autores.css`, `tests/p2/test_autoresponder_studio.php`). Live Ubuntu is **UNVERIFIED**.

### Deliberately NOT changed (do not "fix" these blindly)

* Internal `lx*` identifiers (`lxclass`, `lxlib`, `lxshell_*`, leftover DB tables `lxguard*` / `hostdeny` / `sendmailban` / `domaindefault`, column `ser_lxadminconfig_b`, program name `lxlabsclient`). The DB stores PHP-serialized data; renames need tests first. The LxGuard, Sendmail Ban and Domain Defaults UIs are gone; do not drop those tables without a migration.
* The service account **`lxlabs`** (system user/group) and DB replication user `lxlabsslave`. Some code uses the literal as a user name; a blind rename broke things in an early attempt. Plan: introduce one constant for the service account, then rename.
* CentOS installer (`kloxo/install/`), yum/rpm drivers and CentOS-only pscripts removed; Ubuntu apt/systemd only.
* Copyright/authorship lines (AGPL requirement).

---

## 4. Audit summary (details and file locations in `AUDIT_REPORT.md`)

**The code is NOT safe to run as-is and does NOT run on PHP 8.3.**

Critical (fix first):

* **C1** **CLOSED** for `process_server_input()`: the unauthenticated `unserialize(base64_decode($total))` path is gone. Credentials are required in the `_._` envelope **before** the payload is unserialized (`remote_auth_gate.php`). Localhost uses the same envelope. Other unserialize-on-untrusted-input sites (~31, plus `process_in_master` / `remote_main`) remain until the JSON replacement.
* **C2** **CLOSED for P0.5 defaults; slave TLS 7779 is the multi-server exception.** Daemon binds `INADDR_LOOPBACK` except TLS 7779 on a slave (`INADDR_ANY`). `TLS_server_method` with TLS 1.2 minimum, 1 MiB message cap, no payload logging. PHP `kloxo_ssl_listen_address()` is `127.0.0.1` on a master and `0.0.0.0` on a slave. Plaintext 7776 stays loopback. Remaining: it still runs PHP on received data (replace with an allow-listed agent, P0.5 long-term); `verify_client` is still off (self-signed per-install keys).
* **C3** **CLOSED.** Committed private keys and matching certs deleted. Unique keys are generated at install by `kloxo/bin/install/generate-tls-keys`. Old keys remain compromised anywhere they were copied.
* **C4** **CLOSED.** Setuid helpers and sources deleted; Makefile and installer no longer set the setuid bit on `cexe/`. Qmail `vchkpw` setuid in `pscript/fixmail-all` remains until qmail is removed.
* **C5** **CLOSED.** Easy Installer will not download or unpack software. `download_file()` refuses `http://`. Version and wordlist HTTP fetches are disabled.

High: 787 shell-execution call sites (+379 `lxshell_*`), 55 `eval()`, 25 `extract()`, MD5/crypt password hashing (admin password via MD5-crypt), TLS verification disabled in 12 places, outdated bundles (PHPMailer 5.2.19, PEAR/WebDAV, ExtJS 2.x, formmail.php 2001-2004). **H3** (web-console) and **H6** (sudoers NOPASSWD) are closed.

PHP 8.3: `php -l` fails on 50 of 621 files: 42 third-party/example code, and these first-party/bundled: `lib/php/lxclass.php:2425`, `lib/php/common.inc:8` (`__autoload`), `lib/html/ippoollib.php:116`, `api/api.php:36`, `lib/demologins.php:38`, `bin/common/iptraffic.php:74`, `driver/web/easyinstaller__linuxlib.php:82`, `lib/extra/PHPMailerAutoload.php:45`. Runtime breakage is far larger: `mysql_*` (59 uses), `split` (59), `ereg*` (29), `each` (27), `create_function` (6), magic-quotes (about 80), `$HTTP_*_VARS`, `/e` regexes, ioncube references. There are **no tests** for the legacy code.

---

## 5. Mail stack (done, tested, not yet connected to the legacy UI)

Full detail: `docs/MAIL_DESIGN.md`. Essentials:

* **Components:** Exim 4.97 (`exim4-daemon-heavy`), Dovecot 2.3.21, Rspamd 3.8.1 (+Redis), MariaDB 10.11 (Ubuntu 24.04 packages). Maildir under `/var/vmail/<domain>/<user>/Maildir`, one system user `vmail` (uid/gid 5000).
* **Data:** dedicated DB (default `kloxo_mail`): `domains`, `mailboxes` (Argon2id `{ARGON2ID}` hashes), `aliases` + `alias_targets` (forwarders, catch-all `@domain`). Schema: `kloxo/file/mail/schema.sql`.
* **Tool:** `kloxo/bin/mail/kloxo-mail` (commands: `init`, `domain:*`, `mailbox:*`, `alias:*`, `dkim:*`, `dns:records`, `render`, `apply`, `check`). Config in `/etc/kloxo/mail.ini` (0600; override with `KLOXO_MAIL_CONF`). Templates located via `KLOXO_MAIL_TEMPLATES` or `kloxo/file/mail`.
* **Templates:** `kloxo/file/mail/{exim,dovecot,rspamd,sieve,fail2ban}`. Placeholders `@@NAME@@`. Generated files must not be edited by hand; user customisations go in `/etc/kloxo/mail.d/{exim4.conf,dovecot.conf}` (Exim snippet is inserted into the main section).
* **`apply`:** render to temp, back up (`/var/backups/kloxo-mail/<stamp>`), install, validate with `exim -C /etc/exim4/exim4.conf -bV`, `doveconf -n`, `rspamadm configtest`, `sievec`, and a mail-database probe, reload via `systemctl reload-or-restart`, **roll back** on any failure. A missing Exim/Dovecot/Rspamd binary fails validation (no silent skip). `--root=DIR` installs below a fake root (tests); `--no-reload` for containers.
* **Design rules that must not regress:** TLS required for logins; Argon2id; submission requires SASL and sender must match the authenticated login; unknown recipients rejected at SMTP time; quota check (`quota-status`) placed **before** the local-network permit; catch-all router runs after mailbox so it cannot swallow a real account; Rspamd failure tempfails (no `defer_ok`); DKIM driven by generated maps (`/etc/rspamd/kloxo/dkim_{selectors,paths}.map`, this Rspamd version signs nothing without them); Dovecot auth cache flushed by the tool on every password/quota/enable change; `listen = *` when the kernel has no IPv6.

### Verified (in a scratch container, localhost only, no systemd, no IPv6, no internet)

* The original Postfix-era `tests/mail/run-tests.sh` / `e2e.py` runs passed. After the Exim swap those suites were rewritten and have **not** been re-run on Ubuntu (no MariaDB/Exim in this session). Do not treat Exim as live-verified until that re-run.
* Deliberately broken template: `apply` rejected it and restored the live file byte-for-byte (Postfix-era).

### NOT verified / not built

Real server with systemd; real DNS/PTR/certificate; outbound delivery and deliverability to Gmail/Outlook; greylisting; ClamAV; fail2ban in action; load/performance; backups. Not built: Roundcube, per-domain TLS (SNI), Exim delivery of autoresponders (the panel Auto Responders screen is in place; Sieve vacation is available), mailing lists (ezmlm replacement), qmail data import, DNS auto-publishing, MTA-STS/TLS-RPT/DANE, AlmaLinux support. Visitor Stats (in-panel, `KloxoStats` / `kloxo-stats.timer`) is implemented against fakes; live Ubuntu traffic is **UNVERIFIED**. Mail Queue UI has `mailqueue__exim`.

---

## 6. Environment and how to run things

* Development target: Ubuntu 24.04, PHP 8.3 (`php-cli php-mysql`), MariaDB with root via unix socket (Ubuntu default), `exim4-daemon-heavy`, Dovecot (`-imapd -pop3d -lmtpd -mysql -sieve -managesieved`), Rspamd, Redis.
* Tests: see `tests/mail/README.md`. **Run only on a disposable machine/container**: tests create the `vmail` user and the live test rewrites `/etc/exim4`, `/etc/dovecot`, `/etc/rspamd/local.d`.
* The static tests use their own DB (`kloxo_mail_test`) and accounts (`kloxo_mail_test_{rw,ro}`); DB account names follow the DB name so instances never share accounts.
* Lint the legacy tree with `php -l` per file (a loop; parallel xargs output interleaves). Current baseline: 50 failures (section 4). First-party files are clean (`tests/p2/`).
* Operator CLI: `php kloxo/bin/kloxocp help`. Checks: `bash tests/p3/run-tests.sh` (php-cli only; uses a temp `--root`).

### Environment lessons from the previous session (avoid repeating)

* Exim `disable_ipv6` and Dovecot `listen = *` are set when `/proc/net/if_inet6` is missing.
* Dovecot treats connections from the machine itself as "secure", so plaintext-login refusal cannot be tested locally; it is verified through `doveconf` (`ssl=required`, `disable_plaintext_auth=yes`).
* `pkill -f '<pattern>'` can kill the shell that contains the pattern; use `pgrep -o -x rspamd` style exact matching. Daemons started in a tool/CI shell need `setsid ... </dev/null >log 2>&1` or the step hangs.
* Rspamd file maps are watched; no reload is needed after DKIM map changes.

---

## 7. Prioritised work plan for the next agent

Work in this order. Keep every change small, tested and committed separately. Do not start the PHP port before the security items marked **P0** are done.

### P0: security clean-up (phase 1a), no PHP port needed
1. **DONE.** Committed private keys/certs deleted; `generate-tls-keys` writes unique material. *Accept:* no PEM private-key blocks in the tree; remaining "PRIVATE KEY" strings are UI labels (`desclib.php`) and tests/docs.
2. **DONE.** Setuid helper sources, Makefile `chmod ug+s`, installer `chmod -R ug+s` on `cexe/`, and callers removed. *Accept:* no `chmod ug+s` commands in the tree (qmail `vchkpw` 4755 remains until qmail is removed).
3. **DONE.** `process_server_input()` requires the credential envelope and verifies the password before `unserialize`. JSON replacement is documented in `remote_auth_gate.php` and `AUDIT_REPORT.md` (not built). *Accept:* gadget payloads without a valid envelope do not run `__wakeup`.
4. **DONE.** web-console removed; Easy Installer disabled; sudoers NOPASSWD removed. *Accept:* no in-browser shell, no HTTP app fetch, no `NOPASSWD:/opt/kloxo`.
5. **DONE for defaults; slave TLS 7779 bind is in.** Bind localhost on a master, TLS 1.2+, 1 MiB cap, missing keys fail closed. Slave `install.sh --slave` writes `slave-db.db` and starts `kloxo-backend` with TLS 7779 on all interfaces. Long term: replace with an allow-listed privileged agent (Unix socket, JSON, audit log).

### P1: shrink the tree (phase 1b)
1. **DONE for web/DNS.** Lighttpd, Varnish, Squid, ATS, Hiawatha-as-site-server, Monkey, OpenLiteSpeed drivers/templates removed. Selectable web: `none`, `nginx`, `apache` (Nginx default; Apache 2.4 + PHP-FPM packaged, disabled). Webcache: `none`. DNS: `none`, `bind`, `knot` (BIND default; Knot DNS packaged, disabled). Panel Hiawatha kept in `init/`. **Rails Apps** UI/drivers removed (Kloxo-MR stub with empty `ror.conf` and no Nginx/Apache wiring; Domain Home tile, resource-plan rails quotas, `rubyrails` class map gone; DB quota columns left for schema compatibility). Tests: `tests/p1/`, `tests/p2/test_domain_home.php`.
2. **PARTLY DONE.** qmail/courier/ezmlm/bogofilter/SpamAssassin drivers deleted; Switch Program Spam is none/rspamd only. LxGuard / Host Deny (vpopmail log regex, `/etc/hosts.deny`) removed. Sendmail Ban removed (panel-only list; Exim had no control file). Domain Defaults removed (AWStats processed-log flag; Visitor Stats does not use it). Left on purpose: mailing-list UI without a backend, `mailtrafficlib` qmail-format log parser (needs an Exim parser), leftover `lxguard*` / `hostdeny` / `sendmailban` / `domaindefault` tables, legacy CentOS `kloxo/install/**` deleted.
3. **PARTIAL.** No Ubuntu package; `install-hiawatha` builds pinned 12.4
   (sha256 in the script). Config check is `hiawatha -k -c <init>`. **UNVERIFIED**
   on a real 24.04 VM. `lib.php` still contains dead Apache install/chown
   branches (legacy installer; P3 CLI does not replace it yet).

### P2: PHP 8.3 port (phase 1c)
1. **DONE: first-party parse.** First-party `.php`/`.inc` files `php -l` clean. `__autoload` → `kloxo_autoload` + `spl_autoload_register`. `includecore.php` no longer calls `ereg*`. `char_search_beg` accepts the extra `csb()` argument. Tests: `tests/p2/`.
2. **DONE: library boot.** `include.php` constructs `Sgbl` on PHP 8 (`test_boot.php`). Paths follow the tree / `KLOXO_ROOT`. Distro PHP via `kloxo_php_binary` and `init/php-cli.sh` (php 8.3 / 8.4 / 8.5). `#[AllowDynamicProperties]` on `Lxclass`, `Sgbl`, `HtmlLib`. Login files shipped. systemd PHP-FPM unit uses `kloxo-php-fpm.sh`.
3. **PARTIAL.** `init-panel-db` and `install-hiawatha` exist (php-cli tests in
   `tests/install/`). Admin `syncserver` is `localhost`; Ubuntu IPs come from
   `ip -4 addr` (`kloxo_ipaddr.php`); `php-type` SQL is `php_type`. Admin
   Servers list seeds `localhost` (`ensureLocalhostServer`). Install also
   seeds a `driver` row for `localhost` (`dns` = `bind`, `web` = `nginx`) and
   `generalmisc_b`, Login Message
   (`<p> Welcome to Vahanak </p>…`), and
   `etc/flag/enablecronforall.flg` (Enable Cron For All Users checked by
   default).    General Settings content tab is labelled **General Settings**.
   Domain Defaults (`domaindefault`) is removed; client Default Domain stays.
   Webmail System Default is **Roundcube** only
   (`Mmail::getWebmailProgList` / `getAvailableWebmailProgList`; Afterlogic,
   Rainloop, Roundcube-mobile, Squirrelmail, Telaen and `--chooser--` dropped;
   empty/legacy chooser maps to roundcube). Live Roundcube install on Ubuntu
   is **UNVERIFIED**.
   Home show no longer fatals on a null `used` object,
   missing driver row, or admin `getParentO()`.    The beige navigation
   crumb skips the signed-in client and its parent in `frm_o_o`, so
   Clients is `admin — {Clients}` and a customer session is
   `mesrob — {Domains}` (not `… — Clients — admin — {…}`).
   First login after install no longer fatals with
   `Attempt to assign property "__session_id" on null`: cookie restore
   (`kloxo_restore_cookie_login`) only assigns `__session_id` when
   `$login` is an object; a missing class, leftover auxiliary cookie,
   or a failed `get_login` clears through to `/login/` instead of
   crashing (`tests/p2/test_login_session.php`). **Blank page after first
   login (fixed):** Argon2id rehash called `Sqlite::setRow` with only
   `nname`+`password`; `createQueryStringUpdate` wrote every column and
   filled missing keys with `''`, wiping `cttype`/`cpstatus` so admin
   looked disabled and simplicity only painted the status-bar script.
   Fix: SET only provided columns; seed Argon2id in `init-panel-db`;
   exempt `nname=admin`; visible disabled body; `tests/p2/test_login_rehash.php`.
   Already-wiped hosts: `init-panel-db --keep-admin-password` then restart
   kloxo-php. Live first login after this fix is **UNVERIFIED**. Browser login against
   MariaDB on a real Ubuntu VM is **UNVERIFIED**. Admin SQL Manager
   opens phpMyAdmin in a new tab: live panel-admin SSO as MariaDB
   `kloxo_pma`@`127.0.0.1` (not root: unix_socket) via `kloxo-signon.php` (`auth_type=signon`,
   `AllowRoot`, `pma.pass`; unix_socket `root`@`localhost` unchanged).
   A client click on a database uses that row's username/password and
   `only_db` (tests in `tests/install/test-pma-signon.php`; not a live
   phpMyAdmin session). Live phpMyAdmin login after re-install is **UNVERIFIED**.
   Add Database creates a real MariaDB database (`KloxoMariadb`, tests in
   `tests/p2/test_mariadb.php`; no live MariaDB). Remaining
   compile failures are third-party (`webdisk/PEAR*`, formmail,
   urlrewrite examples). Runtime `split`/`ereg*`/`each` in those trees.
   `getAdminDbPass` throws `lxException` (not generic `Exception`);
   `Sqlite::connect`, `do_remote_exec`, `kloxo_import_sql_file`, and
   `changeSuperAdminPass` wrap a missing `kloxo.pass`. Live panel with a
   missing pass file is **UNVERIFIED**.    Admin reboot/poweroff uses
   `systemctl --no-block` (full path) instead of `system("reboot")`.
   Reboot/Poweroff content tabs use capitalized labels (`pserver::rebootPropertyTabs`).
   Switch Program content tab is labelled **Switch Program**.
   Backup / Restore has exactly five content tabs **Backup / Restore**,
   **FTP Configuration**, **Schedule Configuration**, **File Manager**,
   **Upload** (`lxbackup::backupPropertyTabs` forced). Show page sections:
   Schedule Backup, Restore From File, Restore From FTP. Clicking **FTP Configuration**
   or **Schedule Configuration** keeps `frm_o_o` lxbackup path (`getFullUrl` falls
   back to `__http_vars`) so the tab is selected. FTP form matches Kloxo-MR
   (FTP Server / Username / Password / Directory / upload flags / Upload Type
   `ftp` / Updateall). Schedule form matches Kloxo-MR (Schedule Backup select,
   Time To Backup, keep-count default 5, Updateall; always listed as a tab;
   `checkButton('backupschedule_flag')` for the select). Clicking **File Manager**
   keeps lxbackup+ffile path with `goback=1` tab hrefs so only File Manager is
   selected; list toolbar is T Hidden / Remove / Copy and columns match Kloxo-MR.
   File download (`sa=download`) skips the panel HTML chrome and sends
   `Content-Disposition: attachment` (`kloxo_send_download_headers`) so a `.tgz`
   is saved instead of shown as text.
    Clicking **Upload** selects that tab and shows the three Kloxo-MR multi-upload
    forms (local overwrite warning + file, HTTP URL, FTP credentials/file). After a
    successful local `__backup` save the panel sets `__kloxo_skip_was`, flushes
    `finishUploadRedirectNow` immediately, and for XHR returns a tiny **200**
    body with Refresh / `X-Kloxo-Redirect` / `data-kloxo-redirect` (**no**
    `Location` — XMLHttpRequest was following Location into a full File Manager
    show and sitting on "Wait for redirecting..."). URL is built from the object
    parent chain (`backupFileManagerPathArray`); the client rebuilds it from
    form `frm_o_o` (`uploadRedirectFromForm`) and arms a 12s grace redirect.
    Root-owned `__backup` is re-chowned via `lxbackup::MakeSureDirectoryExists`
    through kloxo-backend before the local write. Live Upload after this XHR
    fix is **UNVERIFIED**. File
    Manager and Upload create `__backup/` in-process when kloxo-backend is down
    (`getFfileFromVirtualList`), keep `ttype=directory` for `/`, and print
    Address `(Backup / Restore: …) /`. Forms still render when `sp_specialplay`
    or `c_session` is missing (`get_image_path`, `getCSRFToken`,
    `print_content_begin`). Backup Now / Restore (admin and client) go through
    `KloxoBackup` (`lib/php/kloxo_backup.php`): absolute `bin/common/backup.php`
    / `restore.php`, argument-array `mysqldump`/`mysql`/`tar`, `/var/vmail`
    packs for mmail, Ubuntu `www-data` on client restore.     Client mysqldb packs
    use `mysqlLoginForDump` → `kloxo_pma`@`127.0.0.1` from `pma.pass` (defaults
    file with `host=`; never `dbadmin` root over TCP — unix_socket / 1698).
    Failed dumps append mysqldump stderr into `could_not_connect_to_db`. A panel
    mysqldb row whose MariaDB schema is gone (error 1049 / Unknown database) is
    skipped (`.skipped.txt` note + Last Backup Status `done — skipped missing
    DB: …`); other dump failures still abort the backup. PHP 8
    crashes that aborted every run are fixed (`getRpmBranchList('unbackup')`,
    `Throwable` in the object loops, no `getFromFileserv` on a null driver
    result, tgz metadata extract instead of unzip). `lxbackup` writes the row
    before launching the job and resolves the parent from `client-admin` /
    `client-<name>`. Backup Now stores the archive in the File Manager tab
    directory (`/home/kloxo/client/<name>/__backup/`, `KloxoBackup::ensureDir`
    / `installFile`, chown `lxlabs`); Restore From File reads that same folder.
    Backup Now on kloxo-backend (root) runs `lxbackup::backupAccountInProcess`
    in-process (writes Last Backup Status in the same request; nested
    `backup.php` remains for CLI/cron). `clearLxbackup` forces `dbaction=update`
    so stage is persisted; locks use absolute `pid/` and are released after the
    job. UI Restore does not sleep (`--priority=low` is scheduled-only). A missing
    archive after pack fails the job. Live Backup Now (incl. client DB dump) after
    this path is **UNVERIFIED**. The archive
    also stores `kloxo.env.json` plus extras (DKIM keys, Let's Encrypt live
    files, admin `kloxo_mail` dump). Restore unpacks those, rewrites DNS IPs
    when they changed, then runs fixweb, fixdns and `kloxo-mail apply`. A
    failed client/mail/database pack aborts the backup so the archive is not
    half-done.     Backup Now / Restore forms show before/after notes; Last Restore
    Status lists leftover human steps (registrar DNS, Switch Program mismatch,
    missing PHP, firewall/panel SSL). Help matches that. Live migrate is
    **UNVERIFIED**.
    Restore From File no longer holds the panel worker until the archive is
    applied. Finish calls `lxbackup::startRestorephp` on kloxo-backend, which
    starts `restore.php` with `KloxoBackup::launchRestoreNow` (`systemd-run
    --no-block`, no scheduled 20 s sleep) and returns at once. The Backup /
    Restore page then polls `theme/lbin/backup-status.php`. `KloxoBackupJob`
    writes `__backup/.kloxo-job.json` with the current step (unpack, records,
    files, databases, mail, extras, services, finish), percent and estimated
    seconds remaining. `theme/js/kloxo-restore-progress.js` paints that card.
    The user can leave the page; restore keeps running, and coming back shows
    the latest step. Other panel pages are not blocked by a restore modal.
    Status poll only reads the job file. Opening the archive (Next) still
    waits. Schedule Backup queues the job and returns at once; the root worker
    starts the backup when the server load is low. Tested: `tests/p2/test_backup_job.php`.
    A live multi-GB restore on Ubuntu is **UNVERIFIED**.
    `extractArchive` no longer loads every member into PHP/`argv` (multi-GB
    Kloxo-MR restores hit ARG_MAX and hung on `tar -tv` of the whole stream):
    full extract is one `tar -x` plus a symlink/unsafe scrub; named metadata
    extract tries exact names then streams matches to `tar -T`. Refuses `../`,
    absolute paths and option-like names (no tar `--wildcards`). Restore From
    File picker paths go through `normalizeBackupPick` (keeps spaces/relative
    dirs under `__backup`; rejects traversal) and fail early if the archive is
    missing. Restore metadata (`getMetaData`, `getObjectFromFileWithThrow`) uses
    `KloxoBackup::unserializeMetadata` (`allowed_classes` of Remote / stdClass
    / first-party identifiers; namespaced classes, Phar/`C:` and PHPMailer
    rejected). Client Restore: unselected core objects now set `dbaction = clean`
    (was `==`, a no-op); empty `_accountselect` → `all`;
    `restoreAccountInProcess` forces `__var_list_flag = false` and
    defaults accounts; `doCoreRestore` uses Throwable for the
    `kloxo.file`→`lxadmin.file` fallback and skips mail when
    `contactemail` is empty. Tested:     Restore confirm checks every object consistency marked (Overwrite used to
    restore only the client row if that was the one box ticked). `doCoreRestore`
    re-registers `__list_list` / `__object_list` from the serialized children,
    writes the tree with `metadbaction=writeonly` so a mmail/web sync error
    cannot drop the domain row, rethrows child write failures, and fails if a
    selected domain or mail account is missing afterwards. `applyAfterRestore`
    still rebuilds web/DNS/mail. After the panel rows are written, restore
    imports every customer dump (`CREATE DATABASE` then `mysql < dump`, and
    recreates the DB user) and installs Maildirs at
    `/var/vmail/<domain>/<user>/Maildir` (Kloxo-MR packs are `user/Maildir`;
    a missing dump or mail pack is recorded and the other databases and
    mailboxes still restore).     Spam Training lists every message in that
    mailbox, including nested folders (page sizes 25/50/100/200/All, default 50).
    Only the current page's headers are read; the pager total is the full
    count so later pages are not empty. The list waits up to 90s for
    kloxo-backend; a miss is an error, not an empty mailbox. Subject and
    From are decoded, and search matches those fields. The old qmail
    `getMailContent` driver is gone.
    Clicking a message opens a modal with four tabs: Details (From, To,
    Date, Return-Path, Message-ID, Mailbox), Headers (the header text),
    Text (the message in plain text), and HTML (the message HTML in a
    sandboxed iframe) (`mail-view.php`, `KloxoMailView`). A long message
    scrolls inside the modal, and the card stays inside the screen.
    The path must stay inside that mailbox Maildir;
    scripts, images, links and remote content are stripped.
    `tests/p2/test_mail_view.php`. Live Ubuntu UNVERIFIED.
    phpMyAdmin uses `DisableIS`, `ShowStats` off and `SkipLockedTables` so
    opening SQL Manager after a large restore does not hang on
    information_schema or table stats. Per-database sign-on
    (`kloxo-signon.php?db=`) checks the MariaDB login first and repairs
    CREATE/GRANT only after Access denied / unknown database; those
    connections set `lock_wait_timeout=5`. Repair drops and recreates the
    customer user from the panel password (so a leftover unix_socket or
    drifted restore account cannot keep 1045), accepts passwords up to 128
    characters, rechecks the login even if GRANT/FLUSH throws, and shows
    the repair error when the reset cannot run. Restore normalizes the
    backup `dbpassword` and recreates that MariaDB user again after the
    dump import. Install writes
    `/etc/mysql/mariadb.conf.d/99-kloxo-lockwait.cnf` (`lock_wait_timeout=15`)
    so a metadata lock cannot pin a panel PHP worker for a day. Restore
    Next/Finish lifts the panel 90s / 256M cap to unlimited time and 1024M.
    The FPM pool uses `php_value` for those caps so the restore request can
    raise them; `php_admin_value` blocked that and a cPanel restore died at
    256M. cPanel detect reads `tar -t` from a pipe, and convert unpacks
    beside the backup file. Finish does not extract
    the archive a second time, and a PHP fatal on that request is shown as
    Restore failed instead of Hiawatha's HTTP 500 card. The MySQL Databases list shows a live Tables count (`SHOW TABLES`, 3s timeout).
    Tested: `tests/p2/test_restore_persist.php`
    (temp panel.sqlite: unregistered bookkeeping writes domain, subdomain,
    mmail and mailbox; client-only selection writes neither) and
    `tests/p2/test_restore_data.php` (nested dump archive, Kloxo-MR Maildir
    layout, schema CREATE). Live Ubuntu restore of a Kloxo-MR archive is
    **UNVERIFIED**.
    `tests/p2/test_backup.php` (105
    checks, fakes + local tar + File Manager store + slip + ARG_MAX-safe
    extract + gadget unserialize + client restore invariants). Multi-GB Upload
    that opened File Manager after the old 12s grace could toast **File uploaded**
    while the archive was still/never in `__backup`; grace is size-scaled and
    uses `upload_saving_refresh`; Backup FM shows the on-disk path; `*.uploading.*`
    sidecars are promoted on list. Each client has its own
    `/home/kloxo/client/<name>/__backup`. Live Schedule Backup / Restore From File /
    File Manager listing after deploy is **UNVERIFIED**.
    Restore From File detects a cPanel account backup and converts it to a
    Kloxo pack before the existing restore (`KloxoCpanel`,
    `tests/p2/test_cpanel_restore.php`). A real cPanel archive is **UNVERIFIED**.
    Mail restore places each domain once, unpacks on `/var/vmail` so Maildirs
    `rename` into place, and `chown -R vmail:vmail`. Extracted symlinks are
    dropped with `find -delete`. A database imported in the object loop is
    not imported again. A finished cPanel conversion is reused. Live Ubuntu
    timing is **UNVERIFIED**.
    On-demand account backup for admin, reseller and client is **Schedule Backup**
    (`lxbackup::updateBackup`, `KloxoBackupQueue` in `lib/php/kloxo_backup_queue.php`).
    The button is never Backup Now. One job per account is stored in
    `__backup/.kloxo-schedule.json`, or `var/backup-queue/<account>.json` when that
    folder cannot be written. A second schedule is refused. While a job is queued
    or running the button is disabled and reads "A scheduled backup will be done
    shortly during the day, depending on the server load, so other requests stay
    responsive." The root worker `bin/common/backup-queue.php` starts one backup
    at a time when the 1-minute load is at or below the CPU count; after 4 hours
    it allows up to 1.5 times the CPU count, and after 8 hours it starts anyway.
    The backup runs with `nice` and idle `ionice` when those tools exist. Cron
    `/etc/cron.d/kloxo-backup-queue` runs every 5 minutes, `kloxocp upcp` copies
    that file, and the watchdog starts the worker with `systemd-run --no-block`.
    The recurring Settings schedule (daily/weekly/monthly) is unchanged. A finished
    backup emails the account `contactemail` when that address is set; an empty
    address is skipped. MySQL Database Backup Now stays a separate dump download.
    Tested: `tests/p2/test_backup_queue.php` (22 checks, fake load and runner),
    `test_backup.php`, `test_atlas.php`, `test_watchdog.php`. Sandbox panel:
    admin and client `aklorcom` Backup / Restore show Schedule Backup; with a
    queued admin job the button was disabled and the full wait sentence stayed
    inside the card at desktop and 390px; clearing the queue restored the
    Schedule Backup label. The Before you back up note says the backup runs in
    the background and an email is sent when it finishes. A Schedule Backup POST
    on this Mac failed because `/home/kloxo` cannot be created here. NOT verified:
    a successful schedule on Ubuntu, the load gate on a real server, cron,
    watchdog, the background backup itself, the email leaving the server, a
    reseller login, and the client's own login.
   Mail Server Settings has exactly three content tabs **Mail Server Settings**
   (selected on `sa=update`), **SMTP Protection** (was Spamdyke), **Whitelist IPs**
   (`ServerMail::servermailPropertyTabs` forced); Switch To Another via
   `getSelfList`; update form matches Kloxo-MR field set and defaults
   (attachment 41943040, queue 604800, SMTP instances 50, send limit 30000).
   Clicking **SMTP Protection** selects that tab; first-visit defaults are greet
   delay 3, recipients 150, graylist on (300 / 1814400), missing-MX on, rDNS
   rejects off, DNS RBL prefilled `zen.spamhaus.org` + `bl.spamcop.net` (no
   UCEPROTECT), header rules for Mass Mailer / Flooder / Subject ADV:, and both
   Enable Default checkboxes on so Update installs them (empty saved lists show
   the shipped files). Clicking **Whitelist IPs** selects that tab (same three
   tabs; first tab stays **Mail Server Settings**; `mail_graylist_wlist_a::createListAlist`
   returns `servermailPropertyTabs()` with no `goback=1`, which would drop
   servermail and send the first tab to pserver). Add/list of
   `mail_graylist_wlist_a` (Whitelist IP field/column). Left-menu titles on
   those three pages stay distinct (they are not all "Mail Server Settings").
   Live Mail Server Settings after re-install is **UNVERIFIED**.
   SMTP Protection replaces Spamdyke (the Mail Server Settings tab that was called Spamdyke; Spamdyke itself is
   not installed or used). The settings are saved as `/etc/kloxo/mail-policy.json` (`KloxoMailPolicy`,
   `lib/php/kloxo_mailpolicy.php`) and installed by `kloxo-mail policy:apply --mta=exim|postfix`
   as root via kloxo-backend (php-cli). Exim without `mail.ini` uses a Debian
   `conf.d` overlay for the SMTP server
   chosen in Switch Program (`pg_servermail` follows `pg_smtp`; drivers `servermail__exim`/`__postfix`/`__none`;
   `migrateServermailDriver` fixes older installs; selecting another SMTP re-applies the saved policy). Exim: the
   settings render into `exim4.conf` (connect `delay`, `$recipients_count`, rDNS/RBL/`verify = sender` rules, `$h_` header
   rules, whitelist hostlist; no policy file = old behaviour). Postfix: `postconf`/`postconf -M` edits with state file, backup,
   `postfix check` and rollback (postscreen greet wait, `smtpd_recipient_limit`, `reject_unknown_*`, `reject_rbl_client`,
   `header_checks`, `check_client_access cidr:`; open-relay guard). Graylisting on both is Postgrey on 127.0.0.1:10023
   (`/etc/default/postgrey` `--delay`/`--max-age`; a dead Postgrey defers). Approximations: Postfix "RDNS contains the IP"
   is a regexp table, Postfix header rules also apply to locally submitted mail (`header_checks`).    Saving the form
   with the prefilled RBL list activates DNSBL. The first-tab fields (My Name, Domainkey, Virus Scan, Max Mail Attachment
   Size, Queue Life, Max SMTP Instances, SMTP Relay, Send Limit) are still not wired to a service. Tested:
   `tests/p2/test_mailpolicy.php` (75 checks: renderer, rendered Exim text, Postfix plan, the Postfix tool against Apple
   postconf 3.2.2 in a throw-away directory, panel hand-off with fakes), `tests/install/test_migrate_servermail.php`,
   `tests/p2/test_server_pages.php`. NOT verified: any real Exim (`exim -bV` not run), a real Postfix `postfix check`/reload/
   postscreen, a live Postgrey, a real SMTP session through the rules, the panel UI flow on Ubuntu. Also fixed: the
   template renderer's `@@NAME@@` pattern did not match digits, so `@@EXIM_DISABLE_IPV6@@` was never substituted in
   `exim4.conf` (it would have failed `exim -bV` and rolled the apply back).
   Live reboot from the UI is **UNVERIFIED**. Notification Welcome Message
   Panel → client mail (welcome, tickets, wall) goes through `lx_mail` →
   local `/usr/sbin/sendmail -t -odq` (queue only; not PHPMailer/SMTP).
   Welcome mail failed for three reasons: (1) `callInBackground` used a
   cwd-relative `background.php` under FPM; (2) `lx_mail` SIGTERM'd
   sendmail after ~1s, often before Exim finished queueing; (3) From
   could become `admin@` + null/IP. Fixed: queue-only `-odq`, wait up to
   15s, sane From (`kloxo_mail_default_from` / `kloxo_mail_from_ok`, no
   Sqlite required), direct `lx_mail` from `sendNotification`, default
   welcome text if notification row missing, UI warning on queue failure.
   Live follow-up: Exim `never_users=root` blocked `sudo kloxocp test-mail`
   and untrusted `-f` queued empty `<>` senders that froze; fix drops root
   to `lxlabs` for sendmail and sets `trusted_users = lxlabs` in
   `file/mail/exim/exim4.conf` (re-apply with `kloxo-mail apply`). Frozen
   leftovers: `exim4 -Mvh <id>` / `exim4 -Mrm <id>` (frozen `<>` rows are often
   bounce DSNs with `-localerror`, not the original welcome). Live: queueing
   works (`admin@srv` → recipient); `/etc/kloxo/mail.ini` may be missing until
   `kloxo-mail init --hostname=<FQDN>` + `apply` (full hosted stack); short
   hostname `srv` and placeholder `you@example.com` will not deliver — use a
   real inbox and a dotted FQDN in `/etc/mailname`. Live: `test-mail` queued
   then deferred: Exim 4.99.1 `domainlist kloxo_mail_domains` used
   `${quote_mysql:$key}` which does not exist → "unknown variable name key"
   / "domains check lookup or other defer". Fixed to `$domain` in
   `file/mail/exim/exim4.conf`; re-`kloxo-mail apply` then `exim4 -qff`.
   Also fix `/etc/mailname` if it is still the docs placeholder
   `mail.yourdomain.com`. Add Customer "Please wait…" with Welcome checked
   was held on in-request `lx_mail` while Exim deferred; welcome now goes
   through `callInBackground` so Add returns after client sync only. Add
   Client left the busy spinner up after success — root cause was not the
   spinner itself: Add Client with a Resource Plan POSTs `frm_action=continue`
   which `addnow`s in-request, but `isModifyAction()` excludes `continue`, so
   **page chrome was flushed before the add** while `login->was()` →
   kloxo-backend useradd still ran; the browser sat on a half-built page.
   Fix: defer chrome for `continue` (flush chrome only if the next step is
   another form); writeonly-was + **HTTP 200 stub** (no Location); drop-queue
   `log/client-sync.request` + `log/background.queue` for backend/watchdog;
   never spawn useradd from panel FPM. Related: deferred chrome + a broad
   `login->was()` catch (meant for Backup) swallowed sync failures on Add
   Domain, so the UI said "Domain was added successfully" while
   `writeEntireObject` never ran (empty Domains list). Catch is Backup-only
   again; on other was() failures the panel SQLite row is still written then
   the real error is shown. Drop-queue alone still raced Add Domain:
   `php-fpm -t` failed with `cannot get uid for user '<client>'` when the
   Unix account was not created yet. Fix: `KloxoClientUnix::ensure` via
   kloxo-backend in `kloxo_finish_client_add` **before** the redirect stub,
   and again in `KloxoPhpfpm::applyDomain` before pool install; full client
   sync stays on `client-sync.request`. Tests: `tests/p2/test_client_unix.php`
   (php-cli; no live useradd). Live Add Client → Add Domain confirmed on
   Ubuntu after this path (Unix user exists before `php-fpm -t`).
   **Add Domain `got_error_from_ur_end` (no row):** domain/mmail sync
   payloads include `driverApp = LxaClass` (no `Class__driver` yet) and
   quota object `Used` (PHP serialize uses that declared name; the
   allow-list only had lowercase `used`). The backend
   `kloxo_unserialize_panel_class_ok` rejected them → C daemon
   `got_error_from_ur_end` → toast "Could not reach the panel backend"
   and no row. Fix: allow `LxaClass` / `Lxdriverclass`, case-insensitive
   known names, and `Class__driver` when the base table is in
   `gl_class_array`; log rejected class names on failure
   (`remote_auth_gate.php`, `process_server_input`). Tests:
   `tests/p2/test_domain_sync_unserialize.php`, security X2/Z6.
   **Add Domain slow redirect + stuck busy (toast already “Domain added”):**
   `login->was()` after Add Domain waited on nginx -t / DNS / mail before the
   200 stub, so Please wait… stayed up a long time even when the Domains list
   finally showed the toast. Fix: same pattern as Add Client —
   `kloxo_finish_domain_add` (SQLite-only write + 200 stub +
   `log/domain-sync.request`); backend/watchdog drain via
   `kloxo_domain_system_sync`; `kloxo-busy.js` `hasToastQuery` clears the
   spinner on `frm_smessage` / `frm_emessage` (`?v=8`). Follow-up: first
   version called `parent->was()`, but `Client::$__desc_domain_l` is
   `RqdtB` (readonly) so `writeAndSyncChildren` skipped the domain — toast
   with empty Domains list. Now writes `$dom->was()` on the new child.
   Tests: `tests/p2/test_domain_fast_add.php`, `test_busy_spinner.php`. Live
   Add Domain after this path is **UNVERIFIED** (list may show the domain
   before web/DNS/mail finish).
   **Toast success without SQLite persist (same class as domain delete):**
   Admin → client → list add/update/delete mutated `$cobject` but only
   `$login->was()` ran; readonly `client_l` / `domain_l` / `mailaccount_l`
   skipped unclean children when the parent stayed clean. Fix:
   `kloxo_finish_list_delete` / `kloxo_finish_list_adds` /
   `kloxo_finish_list_child_was`, `kloxo_persist_cobject_was` before
   `$login->was()`, `kloxo_finish_client_add($nname, $parent)` for nested
   reseller Add Client, `writeAChildList` unclean-readonly writes. Tests:
   `tests/p2/test_persist_was.php`, `test_client_cascade_delete.php`. Live
   after upcp **UNVERIFIED**.
   **Add Domain toast + blank Domains row + tab spinner:** after fast-add the
   list showed `(1 to 1 of 1)` with no row while the browser tab kept loading.
   Causes: (1) `__refresh_lpanel` reloaded left/top frames immediately and
   raced the Domains list for the PHP session lock / FPM workers; (2)
   `display('docroot')` still called `getObject('web')`; (3) `printObjectElement`
   assumed `used`/`priv` objects; (4) `background.php` allow-list omitted
   `kloxo_domain_system_sync` / `kloxo_client_system_sync` so sync never ran,
   and backend `do_server_stuff` drained sync inline (would stall `rl_exec`).
   Fix: defer lpanel refresh to `window.load`; docroot never calls
   `getObject('web')`; guard used/priv; flush each list row; allow-list the
   sync functions; root CLI drain calls them directly; backend only
   `kloxo_kick_dropped_client_jobs`. Live after upcp **UNVERIFIED**.
   **OOM / host crash after Add Domain (fast-add waves):**
   `do_server_stuff` runs on every backend accept and every 30s select
   timeout. An unconditional `kloxo_kick_dropped_client_jobs` while
   `log/domain-sync.request` existed spawned a new PHP for every
   `rl_exec` / page hit; each runner loaded `include.php` before the
   drop file was consumed → fork bomb → OOM (MariaDB / panel killed on
   4 GB hosts). Fix: kick only when pending and not busy; spawn
   cooldown stamp; `run-dropped-client-jobs.php` exits before include
   when idle and takes `pid/dropped-client-jobs.lock` + pid
   (single-flight); watchdog skips a second drain while busy. Tests:
   `tests/p2/test_dropped_jobs_kick.php`, `test_domain_fast_add.php`.
   Live after upcp **UNVERIFIED**.
   **Domain Home empty tiles (before / during / after security waves):**
   Screenshot: Info + Resource OK, right column pure white.
   - **BEFORE** (import): `$parent->priv->isOn('webhosting_flag')` threw on
     null priv → whole Domain Home died.
   - **DURING** (try/catch wave `9f28703`+): that throw (and later
     specialplay/`createShowAlist` failures) was **swallowed** → empty
     `$showalist` → Info/Resource still painted, **right column white**.
     Separately, `print_action_block` → `get_expand_url` → unprotected
     `getSpecialObject` aborted before any section HTML. Stale
     `webhosting_flag=off` on a virtual domain forced mmail-only; if
     mmail failed, again white. `array_splice($aalist)` could scramble
     `__title_*` keys. Frame refresh re-armed busy.
   - **AFTER**: virtual / existing `web_o` always gets full web tiles;
     `createShowAlistWebBody` + non-empty fallback; show path seeds
     fallback tiles and prints a visible error instead of a void;
     `get_expand_url` / `kloxo_button_type` / `kloxo_ajax_enabled` never
     throw; no `array_splice` on the tile map; busy suppress on lpanel
     refresh. Tests: `test_domain_home.php`,
     `test_domain_home_timeline.php`. Live **UNVERIFIED**.
   **Add Domain / Add Subdomain nginx -t `*.pem`:** empty IP/SSL list used
   to set `certnamelist = ['*' => '*']`, so Nginx templates wrote
   `ssl_certificate /home/kloxo/ssl/*.pem` and `nginx -t` aborted the add
   (live: `blogtest15.mesrob.com`). Fix: fallback basename is the domain
   or `default` (never `*`); `KloxoSsl::siteCertBase` picks domain → parent
   (subdomain) → `default` and seeds `/home/kloxo/ssl/default` from
   `file/ssl` when missing; Nginx/Apache domain templates call it. Tests:
   `tests/p2/test_ssl.php` (siteCertBase), `test_nginx_ubuntu_prepare.php`.
   Follow-up when live still showed `*.pem` after the first fix: Nginx
   templates are read from `/opt/configs/nginx/tpl/` (copied at install),
   so a stale copy kept emitting `*.pem` even after upcp of `file/`. Now
   `web__lib::resolveCertNameListBasenames` rewrites the list to a real
   basename before render (works with an old tpl), and
   `syncWebTplFromProgram` refreshes `/opt/configs/.../tpl` from the
   program tree when newer or missing `siteCertBase`. Live still failed
   after that because earlier bad confs (`blogtest15` / `test` /
   `test2.mesrob.com`) kept `/home/kloxo/ssl/*.pem` and poisoned every
   later `nginx -t` even when a new subdomain conf used `mesrob.com.pem`.
   Now `KloxoSsl::sanitizeRenderedStarSslPaths` rewrites those leftovers
   before `nginx -t`, and `rollbackDomainWebConf` drops the domain conf
   just written when the check still fails. Live leftovers were sed-fixed
   on 2026-11-15 (`nginx -t` ok); live Add Subdomain `blogtest17.mesrob.com`
   then succeeded (`added_successfully`). Also: under a domain page,
   `subdomain::addform` used `$parent->getList('domain')` (empty on a
   domain) so the parent select had no options and posts became `name.`
   → Invalid domain name; under domain it now uses static `.parent.nname`.
   **Add Domain form:** the form keeps Domain Name, **I Confirm That I Am
   The Owner Of Domain**, and Document Root. Enable SSL, Enable Statistics,
   Enable CGI and Enable PHP are no longer on that form; a new domain still
   copies those permissions from the parent account (`tests/p2/test_domain_addform.php`).
   A new domain or subdomain document root gets a `cgi-bin` folder again
   (`Web::createDir`; `tests/p2/test_no_cgibin.php`). The default domain
   document root is what `public_html` points at, so the account sees
   `public_html/cgi-bin`. Nginx and Apache send `/cgi-bin/` to a per-domain
   fcgiwrap socket that runs as the site user, so a Perl or Python script
   there can run. The script must be executable. Install adds `fcgiwrap`,
   `perl` and `python3`. `kloxocp upcp` installs those packages when they
   are missing and rewrites the site configs so an existing account gets
   the folder and the socket. Live Add Domain, the update rewrite, and a
   live CGI request on Ubuntu are **UNVERIFIED**.
   **Limit / Domain Features:** Domain Home no longer has a Limit /
   Domain Features tile. A typed `sa=limit` URL on a domain answers
   “Domain Features has been removed.” Hotlink Protection is on Domain
   Home only when Switch Program Web is Apache: saving it writes Apache
   `.htaccess` rewrite rules, and Nginx does not read those. A typed Nginx
   URL is refused (`tests/p2/test_hotlink_nginx.php`). Checked in the
   sandbox panel (aklor.com and example.test Domain Home: no Hotlink tile;
   typed URL and save POST refuse). Apache Domain Home and live Ubuntu
   **UNVERIFIED**. Shell Access no longer offers `/usr/bin/lxjailshell`.
   The installer does not install that binary, only the old
   restricted-command file (`tests/p2/test_no_lxjailshell.php`). Checked in
   the sandbox panel (aklorcom Shell Access choices: `--Disabled--` and
   `/bin/bash`; a crafted lxjailshell save is refused). Live Ubuntu
   **UNVERIFIED**. Client Limit stays for the parent
   (admin) viewing a client, and stays hidden on the client’s own Home.
   Resource Plan add/edit, client Limit and Add Client no longer offer
   mailing lists, FastCGI children, Can Run Stats Program, Enable CGI,
   Enable PHP, Enable Statistics or Total Inode. Those values stay stored;
   a Limit save does not clear them. Missing PHP, SSL, statistics and CGI
   default on for a new plan, client or domain. A missing inode count
   defaults to Unlimited. The quota collector does not read inode usage,
   so that number never trips a limit. Can Change Limit stays on a plan
   and on a reseller Limit, and is omitted on a customer Limit.
   `tests/p2/test_limit_cleanup.php`. Checked in the sandbox panel:
   plan Limit, client Limit, Add Resource Plan, client Home Limit tile,
   domain Home with no Domain Features tile, typed domain URL refused.
   Live Ubuntu **UNVERIFIED**.
   Same path for Apache: domain + defaults tpls use `siteCertBase` and
   reject a star `certbase`; sanitizer covers apache domains/defaults and
   `validateWeb` cleans both drivers before either checker. Tests:
   `test_ssl.php` (sanitizer nginx+apache), `test_apache_defaults.php`,
   `test_subdomain_addform.php`. Live Apache Add Subdomain **UNVERIFIED**.
   **Subdomain/domain cron PHP:** crontab sync pins bare `php` /
   `/usr/bin/php` to the site’s Web Features `php_selected` when the cron
   parent is `web-`/`domain-`/`subdomain-` (exact FPM pool as fallback);
   client-level crons still use server PHP Used / first user pool. Changing
   PHP Selected refreshes the client crontab. Tests: `test_cron_php.php`.
   Live Ubuntu crontab **UNVERIFIED**.
   Verify: hotfix `$domain` in live exim4.conf, `exim4 -qff`, then Add
   Customer / `test-mail --to=real@…`. Tests: `tests/p2/test_panel_mail.php`,
   `run-tests.sh` domainlist check. Live welcome delivery after apply
   **UNVERIFIED**.
   For New Accounts defaults to the %name%/%password% hosting welcome text
   (`Notification::defaultWelcomeMessage`, `file/welcome.txt`). Live
   notification page after re-install is **UNVERIFIED**.

### P3: installer, packaging, updater (phase 1d)
1. **DONE: CLI skeleton.** `kloxo/bin/kloxocp` implements `help`, `version`, `status`,
   `doctor` (optional `--install` host checks: root, Ubuntu 24.04 or 26.x, no cPanel/Plesk/ISPConfig),
   `snapshot` / `rollback` of the panel codebase only (`bin`, `sbin`, `init`, `pscript`,
   `file`, `httpdocs/{lib,driver,theme,lang,login}`) under `--root` / `--snap-dir`.
   Hosting content is not snapshotted: `etc/`, `panel.sqlite`, sites, mail, DNS, FTP,
   customer databases. Default keep is 3 minor panel snapshots and 1 major.
   The Update page lists those snapshots (version + date) and **Roll back** starts
   `kloxo-selfupdate rollback-run` through kloxo-backend. Snapshot dirs are published
   so `lxlabs` can read them (`var/backups` was 0750 root:root, which hid the list);
   if the panel user still cannot read a stamp, the page asks kloxo-backend. Live
   listing on Ubuntu after that fix is **UNVERIFIED**.
   `component list` works;
   `update` / `upcp` snapshots the panel codebase, applies, health-checks, and
   auto-rolls back the panel files on failure. After the job finishes, the leftover
   "Updating..." Status toast is not shown next to the result toast that stays until Close.
   upcp waits until kloxo-backend is listening on 7776 after the restart.
   Close retries while that port is still coming up, so the notice can be
   dismissed right after the update. Live Close after an update is **UNVERIFIED**.
   `component upgrade` exits 2.
   PHP 8.3, `declare(strict_types=1)`, argument-array `proc_open`, no shell strings.
   Tests: `tests/p3/run-tests.sh` (php-cli only).
   Version stamp `10.1-YYYYMMDDNN` lives in `kloxo/bin/kloxoversion`; `tools/bump-version`
   bumps it and syncs `install.sh` / `kloxocp` / PHP fallbacks / README / AGENTS / docs.
   `.githooks/pre-commit` runs the bump on every commit (`cp` into `.git/hooks/pre-commit`
   once per clone; `SKIP_VERSION_BUMP=1` to skip). Current: **10.1-2027010203**.
2. **DONE: install.sh Ubuntu bootstrap.** Repo-root `install.sh` clones
   `https://github.com/ARDZIVE/kloxocp.git` when needed, installs Ubuntu 24.04
   or 26.x packages, links `/opt/kloxo`, generates TLS keys, enables `kloxo-php`
   and `kloxo-backend`. `--slave` writes `etc/conf/slave-db.db` (`init-slave`)
   and skips the panel UI. Default login is admin/admin with a forced password
   change after first login, then a forced **Mail Setup** modal for any
   missing admin contact email and dotted mail FQDN (so welcome/notify and
   watchdog mail work). Password + Mail Setup skip `login->was()` /
   kloxo-backend (SQLite-only write + local redirect) so a backend RPC
   failure does not toast `got_error_from_ur_end` after a successful save
   (`tests/p2/test_panel_mail.php`). **First-login 503 after Mail Setup:**
   `kloxo_admin_mail_setup_apply_mailname` used `rl_exec_get(..., false)` and
   could stall every `kloxo-php` worker; Hiawatha then served
   `error/503.html`. Now queues `log/mailname.request` (no FPM rl_exec);
   503 page tells root to `systemctl restart kloxo-php kloxo-web`. One-liner in `README.md` downloads
   `install.sh` from GitHub `main` to `/tmp` then runs that file (not
   `curl | bash`). Fresh-install apt lock: `pause_background_apt` stops and
   runtime-masks `unattended-upgrades` / `apt-daily*` (restored on EXIT),
   `wait_for_apt_locks` names the holder, `NEEDRESTART_SUSPEND=1` skips the
   long “outdated binaries” session scan. **UNVERIFIED on a real Ubuntu VM.**
   Does not add a signed apt repo. Live two-host add is **UNVERIFIED**.
3. **NOT DONE.** Signed apt repo, `debian/` packaging, apt-based component upgrade,
   LVM/ZFS snapshots. `kloxocp update` / `upcp` already snapshots the panel codebase
   (not `panel.sqlite` or hosting content), applies, health-checks, and auto-rolls
   back those panel files. Keep 3 minor panel snapshots and 1 major.
   `init-panel-db` / `install-hiawatha` exist
   (not verified on a real VM). Reuse `kloxo-mail apply` for service config once
   packages exist.

### P4: connect mail to the panel (phase 1e)
Add thin `*__exim` drivers (`Mmail__Exim`, `Mailaccount__Exim`, `Mailforward__Exim`, `Servermail__Exim`...) in `httpdocs/driver/mmail/` that call `kloxo-mail` (via the agent). Keep the existing UI screens. Then add Roundcube, Sieve vacation autoresponder, per-domain TLS, qmail import. Requires P2. Mail Queue already has `mailqueue__exim`.

### P5: later
AlmaLinux/Rocky support via distro map (paths, package and service names); billing extension point; CI matrix on real VMs (fresh install, update from N-1/N-2, forced failure + rollback); logo and branding assets; real project URLs replacing `kloxocp.invalid`; replace the legacy `lxlabs` service account name.

---

## 8. Working rules for the agent

1. **Never weaken security defaults** listed in section 5 or the audit; if a test fails, fix the cause, not the test, unless the test is wrong (explain why).
2. **Do not mass-rename** `lx*` identifiers, DB columns or the `lxlabs` account without tests and an explicit decision.
3. **AGPLv3:** keep license headers and `NOTICE`; add headers to new files; no code with incompatible licenses.
4. **No secrets in the repo** (keys, passwords, tokens). Generate at install time.
5. **New code** is PHP 8.3 with `declare(strict_types=1)`, prepared statements, no shell strings (argument arrays), validated input, tests included.
6. **Config changes to services** must go through render, validate with the service's own checker, atomic install, rollback on failure.
7. **Never claim something works** without running it. Say what was and was not tested. The sandbox had no systemd/IPv6/internet; real-server verification is still owed.
8. Keep `docs/` current; update `REBRAND_CHANGELOG.md` for rebrand-level changes and `AUDIT_REPORT.md` as findings are closed.
9. Prefer deleting dead code over porting it.

---

## 9. Open questions for the owner

1. **Answered:** multi-server (master/slave) is required in v1. Slave TLS 7779 binds all interfaces; plaintext 7776 stays loopback; C1 envelope stays. Live two-machine add-server is **UNVERIFIED** until a second Ubuntu host is available.
2. Repo/org name, domain, logo, and trademark check for "Kloxo CP".
3. A **test server**: fresh Ubuntu 24.04 VM with root and a domain with controllable DNS (needed to verify install, updates and mail deliverability).
4. **Answered:** a fresh install includes only the latest stable
   customer-site PHP apt can see at install time. Extra branches from
   5.6 up (each at its latest patch) can be installed later and do not
   remove versions already present. PHP Used chooses the default.
   `install-site-php` uses the distro first, then
   `https://packages.sury.org/php/` (deb822, suite =
   VERSION_CODENAME, amd64+arm64). The panel FPM stays `kloxo-php`.
   Webserver Configure keeps the Kloxo-MR section layout (PHP Used, PHP
   Branch, Multiple PHP already-installed/enable/install/remove, PHP Type,
   memory optimize, MariaDB convert, fix ownership, Pagespeed) with Ubuntu
   `phpX.Y` ids, not `php52m`. PHP Type and Memory Optimize follow Switch
   Program Web: **Nginx** labels + PHP-FPM note + secondary PHP, optimize
   rewrites `nginx.conf` workers/`keepalive_timeout` (`nginx -t` rollback);
   **Apache** labels + MPM/proxy_fcgi choices, optimize writes
   `/etc/apache2/conf-available/kloxo-optimize.conf` (`apache2ctl -t`
   rollback).    Multiple PHP Install has **Check for new PHP versions** (modal of
   php.net stable Sury/apt series not already Available; selected extras go to
   `etc/conf/sitephp-offer.json` and then Available for a later install;
   the check does not install). Multiple PHP Install submits the dual-listbox selection
   (Available highlights and/or Selected) as `phpX.Y` ids and sends
   `KloxoPhpver::queueInstall` to kloxo-backend (`rl_exec_get`; panel FPM
   is lxlabs and used to throw `could_not_execute [install-site-php]`).
   Root writes a job under `$ROOT/log/` (not `/tmp`: `kloxo-backend` has
   `PrivateTmp=true`) and `systemd-run`s it, or falls back to background
   bash as root. Multiple PHP Remove lists installed extra `phpX.Y` (cli
   or fpm binary; PHP Used is omitted) and sends `KloxoPhpver::queueRemove`
   the same way (root `apt-get purge --auto-remove` of the `phpX.Y` series
   via a job under `$ROOT/log/`; `rl_exec_get` does not fall back to the
   panel user). The same page shows a progress bar per version; after
   success the id leaves that list and appears on the other. Each section
   form loads without a DB password. Fix ownership maps to
   `--select=chown`, permissions to `--select=chmod`. **PHP Used**
   switches the default; a domain can still pick another installed
   version. 5.6 / 7.4 are EOL and only for legacy sites. Live Webserver
   Configure submit after deploy is **UNVERIFIED**.
5. FTP server choice (Pure-FTPd vs ProFTPd). **Answered:** DNS is BIND by default;
   Knot DNS (replaced PowerDNS) is packaged and prepared, started only when Switch Program selects `knot`.
   Live switch on Ubuntu is **UNVERIFIED**.

---

## 10. Suggested first prompts for Cursor

* "Start Debian packaging (`debian/`) and a private apt repo so `kloxocp update` has packages to orchestrate."
* "Add characterization tests, then continue the PHP 8.3 port of remaining runtime (`split`/`ereg*` in third-party trees, `create.php` Ubuntu)."
* "Start P4 mail UI drivers: thin `*__exim` wrappers around `kloxo-mail`, then drop qmail."
* "Re-check live Mail Server Settings tabs/form after deploy (UI tabs/labels/defaults match Kloxo-MR; backend still partly qmail-path)."
