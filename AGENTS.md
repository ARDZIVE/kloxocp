# AGENTS.md: Kloxo CP

**Read `docs/HANDOFF_BRIEFING.md` first**; it is the source of truth for decisions, state and the work plan.

## What this is
Kloxo CP: a hosting control panel forked from Kloxo-MR (AGPLv3), being modernised for Ubuntu 24.04
and Ubuntu 26.x,
Nginx + PHP-FPM default for sites (Apache selectable), Hiawatha for the panel itself, no billing for now, existing UI kept,
mail via Exim + Dovecot + Rspamd + MariaDB (templates done; re-run mail tests on Ubuntu), easy install/update with automatic
rollback (`kloxocp upcp` / `update`: snapshot then auto-rollback on failure).

## Status
10.1-2026120917. NOT safe to run. The legacy PHP does not run on PHP 8.3. Audit C1–C5 for phase 1a
(`process_server_input` auth, daemon bind/TLS/size, committed keys, setuid helpers, easyinstaller
HTTP) are closed. CentOS/RHEL installer (`kloxo/install/`), yum/rpm drivers and CentOS-only pscripts are removed (Ubuntu apt/systemd only). P1 web/DNS shrink is done (Nginx + panel Hiawatha; BIND/Knot DNS; qmail, courier-imap and
ezmlm code deleted, mail dirs under `/var/vmail`). Rails Apps UI/drivers removed (dead
Kloxo-MR stub; Domain Home tile and `rubyrails` class map gone; DB quota columns kept). P2 first-party `php -l` is clean and `include.php` loads on PHP 8 (`tests/p2/test_boot.php`).
P3 CLI skeleton is in (`kloxo/bin/kloxocp`: status, doctor, snapshot, rollback).
`get` / `install.sh` bootstraps Ubuntu 24.04 or 26.x from https://github.com/ARDZIVE/kloxocp.git (one-liner: `curl -fsSL -H 'Cache-Control: no-cache' "…/get?$(date +%s)" | sudo bash`)
(Hiawatha 12.4 source build + `init-panel-db`; MariaDB 11.8 row-size rewrite;
`ufw`, `pure-ftpd`, `redis-server`, and `imagemagick` are packaged (`ufw`
**enabled by default**; Redis and Pure-FTPd enabled; ImageMagick for File Manager Thumbnail);
install defaults to `--profile=full`. File Manager Thumbnail no longer probes
(ImageMagick via `/usr/bin/convert` / `magick`; CentOS rpm/yum paths removed). The README one-liner is `curl -fsSL -H 'Cache-Control: no-cache' "…/get?$(date +%s)" | sudo bash`
(cache-bust raw GitHub; `get` fetches `install.sh` the same way;
install is pipe-safe via `exec </dev/null`, prints `[1/8]…[8/8]` steps, auto-sets a
localhost hostname from the primary IP; Exim, Dovecot, Rspamd;
Postfix not co-installed with Exim (Switch Program apt-swaps);
Ubuntu universe enabled when needed;
no SpamAssassin/sqlite; bogofilter is not offered). `install.sh` then
fetches `origin/main` and hard-resets when the clone already exists
(`kloxocp update`/`upcp` is built with snapshot + auto-rollback; signed apt packaging is not). Hiawatha is not an apt package. Default panel login is admin/admin; the UI requires a password
change after first login (required Change Password modal with the form
inside; Esc/Close cannot skip it; the form posts to the logged-in client and
does not inherit the page underneath, which made Update throw unsettable
`old_password_f` on Services). Right after that, a required **Mail Setup**
modal asks for any missing fields so the panel can send mail to users:
admin **Email Address** (real inbox, not example.com; used as From for
welcome/notify and for watchdog alerts) and a dotted **Mail Server Hostname**
FQDN (saved as localhost `realhostname`, written to `/etc/mailname` when the
backend can; not an IP or short name like `srv`). Esc/Close cannot skip it
(`kloxo-mail-setup-force`; `ClientCore::updateMailsetup`). Password change and
Mail Setup both write SQLite only (`metadbaction=writeonly`, `kloxo_skip_was_now`,
200 stub redirect) so a failed kloxo-backend RPC cannot toast
`got_error_from_ur_end` after a successful save. Mail Setup must not call
`rl_exec_get` for `/etc/mailname` from FPM (that blocked workers and made
Hiawatha show Error 503); it queues `log/mailname.request` for
backend/watchdog. Live first-login mail setup on Ubuntu is UNVERIFIED. Simplicity Status toast auto-opens for
alerts/info (`#div_cfstatus` and `print_inline_alert` share `.kloxo-toast`:
top-centre, white, light shadow, typed icon info/success/warning/error;
`kloxo-toast.js` hides after 15s). Toast text comes from `kloxo_toast_plain`
(messagelib keys or humanized free text, HTML/links stripped; full message, no ellipsis).
Update/delete redirects use `updated_successfully` / `deleted_successfully` /
`update_failed`. Status peek does not consume the message; content does not
print a second toast on simplicity. Unread HelpDesk tickets do not set `you_have_unread_ticket`
(no Status toast or inline text); a red dot sits on the top-left Ticket pill
(`#div_ticket .kloxo-unread-dot`) when `unread_flag` is on. Admin Servers list seeds `localhost`. Server show section titles use plain
text from `getTitleWithSync` (`Server » linux`); the old HTML spans were
htmlspecialchars'd into visible markup (`tests/p2/test_title_with_sync.php`).
The Update
screen shows **10.1-2026120917** and note **Kloxo fork by Hampik TALATINIAN** (`kloxocp upcp` updates with auto-rollback).
Switch Program DNS default is BIND (`pg_dns=bind`); **Knot DNS replaces PowerDNS** (all pdns code,
templates, `install-pdns` and the MariaDB `powerdns` user are gone): `knot knot-dnsutils knot-dnssecutils` are packaged and
prepared (`install-knot`) but the `knot` unit stays disabled until selected (apt postinst is blocked from
starting it; a re-run of `install.sh` leaves an enabled Knot/Apache alone). Details in the Knot DNS note below.
Web default is Nginx (`pg_web=nginx`); Apache is packaged and prepared
(`install-apache`, PHP-FPM via proxy_fcgi, no mod_php) but `apache2` stays
disabled until selected. Apache catch-all (`file/apache/tpl/defaults.conf.tpl`)
must not use `ServerAlias *`: on Apache 2.4 that wildcard steals every Host
from named domain vhosts so sites hit the empty `/home/kloxo/httpd/default`
and return 403 (`Options -Indexes`); unknown Hosts still use the first-listed
vhost. Live mesrob.com after Switch Program → Apache was fixed by removing that
alias and seeding a default `index.html` (`tests/p2/test_apache_defaults.php`,
`tests/p1` invariant); a re-run of fixweb before `upcp` can rewrite `init.conf`
from an old template copy under `/opt/configs/apache/tpl`. Admin SQL Manager opens phpMyAdmin in a new tab
(`/thirdparty/phpMyAdmin/kloxo-signon.php`, `target="_blank"`): a live
panel-admin session is signed in as MariaDB `kloxo_pma`@`127.0.0.1` (not `root`: root@localhost is unix_socket, error 1698 over TCP) and
redirected; otherwise the MySQL logon form is shown (panel admin may
leave the password blank; signed CSRF, sign-on cookie path `/`). Not mywebsql. SQL Manager **tile** (phpMyAdmin, new tab) is **admin-only**: pserver Basic (`webmailanddb`), not home Domain. A client click on a database opens SQL Manager as that mysqldb's own MariaDB user with `only_db` (never `kloxo_pma`). Component Info
lists Ubuntu packages (nginx, apache2, bind9, knot, mariadb-server,
pure-ftpd, redis-server, exim4, postfix, dovecot, rspamd, phpX.Y-cli/fpm) plus source-built Hiawatha, with
on/off from dpkg. SMTP `none` / `exim` (default, `pg_smtp=exim`) / `postfix`
(apt-swaps with Exim on select; POP3/IMAP default is **Dovecot**
(`pg_pop3=dovecot`; Switch Program lists none/dovecot; `pop3__dovecot` uses
apt + systemctl, not qmail supervise; live switch UNVERIFIED); hosted mail is Exim via `kloxo-mail`; DNS `none` (and the Services page Sb icon, and `KloxoMta::turnOff`) now disable the REAL unit: on Debian/Ubuntu `bind9.service` is an alias of `named.service` and systemd refuses `enable`/`disable` on an alias ("Refusing to operate on alias name or linked unit file"), so `systemctl disable --now bind9` did nothing and BIND kept green Sb and State; `kloxo_dns_canonical_unit` / `systemctl show -p Id` name the real unit and the stop is issued separately (`tests/p2/test_dns_alias.php`, fake systemctl modelling the alias refusal; real Ubuntu UNVERIFIED, cause inferred from systemd behaviour). Switching Dovecot, Rspamd or an MTA to `none` goes through `KloxoMta::turnOff` (`lib/php/kloxo_mta.php`): stop + disable the unit and its `.socket`, read the boot state back, `update-rc.d -f <unit> remove` if still on, then (Dovecot, Rspamd) raise `Could not turn off at boot: <unit> (UnitFileState=..., SourcePath=...)` instead of leaving a green Sb; it also refuses with "Switch Program must run as root" when the backend did not answer and the call would run as the panel user. Switch Program Spam is **none/rspamd** only (SpamAssassin driver removed); Rspamd may be switched to `none` only when POP3/IMAP and SMTP are both `none` in the same submit (otherwise a clear refuse message); Services cannot start/stop/enable/disable Rspamd (`switchProgramOnlyUnits`); per-mailbox spam enable/disable UI is gone. Cause of a green Dovecot Sb on a live server NOT established (all code paths read: `disable` was already issued), so this is a guard + diagnostic; UNVERIFIED on Ubuntu. an Exim<->Postfix switch retires the old MTA with `KloxoMta` (`lib/php/kloxo_mta.php`): stop + disable, apt remove, then `daemon-reload` and disable again (apt keeps `/etc/init.d/<mta>` and its rc links, which systemd turns into an enabled generated unit, so the old MTA kept a green Sb icon; `update-rc.d -f <unit> remove` if it is still on). Second cause: the leftover SysV script makes systemd generate a unit whose `UnitFileState` is always `generated`, which `Service__Linux::bootStateOn` counted as enabled (green Sb whatever `disable` did); `generated` from `/etc/init.d/<unit>` is now decided by the `/etc/rc[2-5].d/S??<unit>` links, and a SysV script with no native unit file whose dpkg package is not installed (`rc`) is a removed leftover (`isRemovedSysvLeftover`): its row STAYS on the Services list after Switch Program replaces it (Exim after choosing Postfix, and the reverse) with State and Sb both off (red), and its icons refuse with "X is not installed (it was replaced in Switch Program)" (`tests/p2/test_mta_leftover.php`, fake probes). The row stays only while the script (a dpkg conffile that `apt remove` keeps) exists; a purged package drops off the list. Call order checked with fake systemctl/apt-get in `tests/p2/test_switchprogram.php`; the cause is inferred from Debian packaging, not reproduced, and the real Ubuntu behaviour is UNVERIFIED;
qmail-toaster is no longer the selectable MTA). PHP Module Status
reads Ubuntu `mods-available`. Empty allowedip/blockedip lists no longer
`count(null)` after login. Admin reboot/poweroff uses `systemctl --no-block`
(or `/sbin/reboot`) instead of `system("reboot")`. `getAdminDbPass` throws `lxException` (not generic
`Exception`); Sqlite/do_remote_exec/import/superadmin wrap a missing `kloxo.pass`. Install seeds a `localhost` driver row and
`generalmisc_b` so the home page does not fatal on a missing driver or
null `used`. General Settings tab is labelled **General Settings**;
Client Processing Logs (`domaindefault`) beige tab is **Client Processing Logs**;
install seeds Login Message
`<p> Welcome to <%programname%>  </p><p>Use a valid username and password to gain access to the console. </p>`
and `etc/flag/enablecronforall.flg` so Enable Cron For All Users is checked
by default. Switch Program Spam none/rspamd install through `KloxoApt` (bogofilter and SpamAssassin were removed: drivers, options and package entries are gone) (`lib/php/kloxo_apt.php`: non-interactive `apt-get`, one retry after `apt-get update`, error text names the package and the apt `E:` line; the old `yum`/`rpm` calls were why it said Install failed); selecting rspamd enables the `rspamd` unit (and stops leftover `spamd`/`spamassassin`); Exim/Postfix already talk to Rspamd on 11333 via `kloxo-mail`; live switch UNVERIFIED. The Switch Program form no longer shows the **Use Pagespeed** checkbox or the **Cache** (web cache) list (removed on request; the Web Cache driver stays `none`, and the Pagespeed flag is no longer written by that form). The back end still accepts `webcache_driver=nginx` (used by the tests) but no UI sets it. Web Cache offers **none** (default; the Nginx side cache on 8080 -> 80 stays a Watchdog service) and **nginx**: an Nginx proxy cache in front of the Nginx or Apache site server (`bin/install/install-webcache --mode=front|none`, `KloxoWebcache`, `webcache__nginx`; varnish/squid/ATS stay gone). Selecting nginx: Pserver::updateSwitchProgram saves the driver, runs `fixweb` so the site templates listen on 127.0.0.1:8081 (http) and 127.0.0.1:8444 (https, TLS; nginx `listen_*_back*.conf`, Apache `$bind/$httpPort/$httpsPort`), then `install-webcache` renders the cache config (cache on 80/443/8080; HTTPS terminated with the certificate each domain already uses, from `etc/webfront/domains/<domain>.json` written next to the site config), validates with `nginx -t`, moves Apache `ports.conf` to loopback and trusts `X-Forwarded-For` from 127.0.0.1 (nginx `real_ip`, Apache `remoteip`), reloads the site servers, restarts `kloxo-webcache`, checks the ports, and rolls files back on failure; if it fails the driver is reverted and `fixweb` re-run. The cache never stores requests with session/login cookies, an Authorization header, `/wp-admin`, `/wp-login.php`, `/administrator` or ACME challenges; default TTL 60 s for 200/301 when the site sends no cache headers; `install-webfront` keeps the front config while `etc/flag/webcache_front.flg` exists. Tested only against fake nginx/systemctl/apache2 binaries (`tests/install/test-webcache.php`, `tests/p2/test_webcache.php`); the rendered cache config has NOT been through a real `nginx -t`, and a live switch (80/443 hand-over, Apache restart, certificates, per-domain on/off, purge) is UNVERIFIED. Webmail System Default is **Roundcube** only (`Mmail::getWebmailProgList`;
Afterlogic/Rainloop/Squirrelmail/Telaen/chooser dropped; empty/legacy chooser
maps to roundcube). Panel FPM hides PHP errors (`log/php.err`). The middle column
is no longer dropped by splash `flush()`/`ob_start()` or an
uncaught PHP 8 `Error` after the header. Dashboard tiles and the
simplicity top-bar items after Server (Security, Basic, Task,
Help, Logout) no longer vanish on a missing action description.
Status, Show/Hide and the clock stay on the top right in one row.
The green menu strip fills the middle of the red bar (Home…Task on
the left of the green, Help/Logout on the right of the green, still
immediately left of Status). Content tabs sit on the beige header
like Kloxo-MR; the Kloxo CP logo sits on the right of the screen.
The content white panel fills to the bottom of the page.
Customer sites default to the newest installed PHP-FPM; extra series
(8.1–8.4, 7.4, 5.6) come from `https://packages.sury.org/php/`
(`install-site-php`, deb822 Signed-By; not ppa:ondrej/php) and can be
chosen on Webserver Configure (PHP Used / PHP Branch list phpX.Y — not php52m).
Each domain stores `php_selected` and gets a pool in `/etc/php/X.Y/fpm/pool.d/`
with socket `/run/php/<domain>-phpX.Y.sock`. Web Features PHP Selected sends `KloxoPhpfpm::applyDomain` to
kloxo-backend (`rl_exec_get`; a pool failure is the real reason);
nginx `-t` does not run Apache configtest.
Webserver Configure section forms (PHP Used/Branch,
Multiple PHP, PHP Type, Apache optimize, MariaDB convert, fix ownership,
Pagespeed) load without the panel DB; Multiple PHP Install drops
`log/sitephp.request` and sends `KloxoPhpver::runDroppedRequest` to
kloxo-backend (`rl_exec_get`; the panel user cannot systemd-run or apt);
if 7776 does not answer, the backend 30s loop and kloxo-watchdog run the
job; that queues `install-site-php` for the selected `phpX.Y` ids (job
under `$ROOT/log/`, not `/tmp`, because `kloxo-backend` uses `PrivateTmp`);
the Webserver Configure page stays open and shows a progress bar per
phpX.Y (`theme/js/kloxo-sitephp.js` polls `theme/lbin/sitephp-progress.php`,
admin-only JSON of `log/sitephp.jobs`); when a job finishes the version
moves between Multiple PHP Install and Multiple PHP Remove; a leftover
queued bar after apt is done is completed to 100% (`completeIdleJobs`)
instead of staying at “Waiting to start removal”; the bars animate until
the lock is gone, then the lists refresh and the progress box is hidden;
Multiple PHP Remove sends
`KloxoPhpver::queueRemove` (`apt-get purge --auto-remove` of the `phpX.Y`
metapackage, `phpX.Y-fpm`/`cli`/`common` and the other series packages as
root, after stopping `phpX.Y-fpm`; no lxlabs fallback) so they
leave Remove and reappear on Install; PHP Used stays off the Remove list
so Update does not abort extras; the job only marks ok when the cli/fpm
binaries are gone; the same progress bars show the purge; Apache optimize writes
`kloxo-optimize.conf` when Web is Apache; when Web is Nginx it rewrites
`worker_processes` / `worker_connections` / `keepalive_timeout` in `nginx.conf`
(with `nginx -t` rollback). PHP Type / Memory Optimize labels follow Switch
Program Web (Nginx vs Apache); on Nginx, PHP Type explains PHP-FPM and keeps
Multiple PHP secondary; on Apache, PHP Type is proxy_fcgi + mpm_event/worker;
fix-ownership is `--select=chown`. The panel itself stays on distro PHP. PHP Configure and Advanced PHP Configure share exactly two beige tabs
(**PHP Configure** / **Advanced PHP Configure**; `phpiniPropertyTabs`, forced; no parent Home/Domain
tabs on either page; different links `a=show` and `a=updateform&sa=extraedit`).
`kloxo_menu_title` must not assign `$ghtml->frm_o_o`; `getFullUrl` falls back to
`__http_vars` so tabs keep the object path (no bare Home tab). Nested `phpini_flag_b-*` form
fields resolve without a TypeError when the flag class has no `$__desc`.
Heading uses the phpini nname (`client-admin`). Output Compression is a text
value (`off`), not a checkbox; defaults match Kloxo-MR (execution 600, input
180, post/upload 1024M, allow_url_include on, PHP-fpm Type static, extensions
`.php .php3 .php4 .php5`). Advanced fields match the screenshot (Sendmail From,
Enable Dl, Output Buffering, Allow URL FOpen/Include, Register Argc Argv,
Disable Functions, times/limits, File Uploads, CGI Force Redirect). Parent/login
guards keep both forms loadable when the parent or `$login` is missing. Security has a **UFW Firewall** button (`a=show&o=ufwfirewall`; font icon WebHostingHub
`firewall`/`f021`, collage `ufwfirewall_*.gif`) with beige tab **UFW Firewall** (UFW **enabled by default** at install): list-only show (no inline add form); toolbar **Refresh / Add Rule / Delete**; multi-select checkboxes; **Port Rules** pink toolbar, Advanced Search; columns #/Action/Protocol/Port/From/Comment/Actions (no Family — IPv4+IPv6 pairs collapsed to one row); Actions icons are Font Awesome Free SVGs (`theme/fontawesome/`, CC BY 4.0, listed in `NOTICE`): edit (pen-to-square) / pause (suspend: rule is removed from the UFW tables but stays in the list) or play (unsuspend: re-added to UFW) / trash; suspended rows show a red ● beside Action; Add/Edit on separate `updateform` pages (`sa=addrule` / `sa=editrule`; no rule list on those pages; Edit has beige tabs **UFW Firewall** / **Edit**, and the rule number is a hidden field) with Action DENY (default, ufw `deny`) / ALLOW / REJECT, Protocol TCP (default) / UDP / ICMP and optional Comment; every field (Action, Protocol, Port incl. lists/ranges, From IPv4/IPv6/CIDR, Comment) is editable, live rules are re-applied to UFW immediately (delete + add, original restored if the add fails) and suspended rules can be edited in the store; the edit logic is tested against `tests/p2/fake-ufw.php` (not real ufw); default install rules (21, 22, 25, 53 tcp/udp, 80, 110, 143, 443, 465, 587, 993, 995, 7777, 7778, 8080, 30080) carry their purpose as the UFW comment (`KloxoUfw::defaultComments`; older uncommented default rules show the same text in the list and edit form, saved on first edit); no Disable/defaults UI (Enable UFW button when inactive; `updateUfwenable` → `KloxoUfw::enable`); `KloxoUfw` via kloxo-backend; deny/reject of panel ports and deleting the last panel allow are refused. Live UFW after deploy is UNVERIFIED. Watchdog under localhost lists the Kloxo-MR eight services
(add form + Switch To Another; mail uses `__driver_mail`; webcache 8080
and webproxy 30080 are nginx frontends started by `install-webfront`). SSH Configure beige tab is **SSH Configure** (not Home). Log/driver/php/backup/webserver/SSH Configure/LxGuard/SSH Terminal/File Manager/HelpDesk ticket/Notification/Message/Update/Manage DNS/Mail Queue/PHPinfo show pages
omit the left Find box (Message and Auxiliary Login lists keep the search toolbar). Auxiliary Login show (`a=show` of `name.aux`) and SSL Certificate show (`sslcert`) also omit Find (`kloxo_skip_find_show_class`; SSL list toolbar search stays). Manage DNS beige tabs are Manage DNS, Rebuild, NS, A, AAAA, CNAME, FCNAME, MX, TXT, CAA, SRV, General Settings; show lists `dns_record_a` without `write()`/`setUpdateSubaction` (template records often lack `parent_clname`; dirtying the zone made `login->was()` sync DNS and bounce Home). Live Manage DNS after deploy is UNVERIFIED. Client PHPinfo is web `a=show&sa=phpinfo` (native phpinfo tables/CSS of the site PHP; Domain Home tile **PHPinfo**); `getTrueParentO`/`getParentO` treat `client-admin` as root (`isRootClient`) and never print `no parent_clname`. Live PHPinfo after deploy is UNVERIFIED. Change Owner (`a=updateform&sa=changeowner`) builds a client select without calling methods on a missing parent; `Lxclient::updateform` does not load `general` first; help text does not explode a null string. Live Change Owner after deploy is UNVERIFIED. SSL Certificates under a domain has beige tabs SSL Certificates, Add SSL File, Add SSL Text, Add Let's Encrypt, Add SSL Link, Switch To Another of sibling domains, and columns User Name, Certificate Name, Add Type, Parent Domain, Syncserver (list toolbar search stays). Domain SSL install / Let's Encrypt / self-signed run as root via kloxo-backend (`KloxoSsl`, certbot or acme.sh, `/home/kloxo/ssl`); failure stays on the addform (`__kloxo_redirect_back`), success opens the SSL list (`tests/p2/test_ssl.php`; live UNVERIFIED). HelpDesk ticket show has Switch To Another
(sibling ticket ids), Ticket / Add Reply / Escalate, inline Add Reply
(State, Text Reason), and Replies Under N (Changed By, Text Reason,
Date, State); the replies toolbar search stays. Escalate is Switch To
Another plus a confirmation Update (no extra fields). File Manager keeps the list toolbar search (T Hidden,
New dir, Copy/Cut/Paste, columns Size/Name/Modified/Owner/Permissions) like
Kloxo-MR; listing uses kloxo-backend on loopback 7776 when the panel is not
root, with in-process fallback. File Manager beige tabs are File Manager,
Permissions, Ownership, Disk Usage, Upload, Thumbnail. On show the first
tab is **File Manager** (selected; not Home) with the list toolbar and
columns (T/Size/File Name/Modified/Owner/Permissions/Rename/Download).
Download sends `Content-Disposition: attachment` with no panel HTML around the
bytes (`kloxo_send_download_headers`; `do_display_init` skips the page chrome).
Clicking **Permissions** keeps the ffile path, selects that tab, and shows
the Kloxo-MR Change Permissions form (User/Group/Others matrix, Totals,
Target All, Change Permssions Recursively, Change). Clicking **Ownership**
keeps the path, selects that tab, and shows Change Ownership (Current,
User/Group selects, Change Ownership Recursively, Change; web user is
`www-data` on Ubuntu). Clicking **Disk Usage** goes to `a=show&sa=diskspace`
(selected) and lists files with Size plus **% Of Tot** (`16,384.00 (13%) / 0`;
column is on that URL, not a one-shot session `duflag`). Clicking **Upload**
keeps the path, selects that tab, and shows three forms (local Upload with
overwrite warning + progress, Upload (http), Upload (ftp)). Clicking
**Thumbnail** uses lowercase `a=updateform&sa=thumbnail` (selected) with
Width/Height default `20` and Update. Live File Manager after deploy needs a
tree with the getFullUrl path fallback. Backup / Restore has exactly five beige tabs
(**Backup / Restore** selected on show, **FTP Configuration**, **Schedule Configuration**,
**File Manager**, **Upload**): show has Backup Now / Restore From File /
Restore From FTP; clicking **FTP Configuration** keeps the lxbackup path and
selects that tab (FTP Server, Username, Password, Directory, Upload Files To
Remote Server, Upload Type `ftp`, Dont Keep A Local Copy, Dont Verify FTP
Credentials, Update / Updateall). Clicking **Schedule Configuration** keeps the
path and selects that tab (Schedule Backup select default `disabled`, Time To
Backup default `6` for admin, Keep This Many Backups On The Server default `5`,
Update / Updateall; schedule privilege uses `checkButton`, tab always listed).
File Manager under backup keeps those five tabs with **File Manager** selected
(`goback=1` so Backup / Restore is not also selected): Address
`(Backup / Restore: …) /`, toolbar T Hidden / Remove / Copy (+ Refresh/search/
Showall), columns T / Size / File Name / Modified / Owner / Permissions / Rename /
Download. Clicking **Upload** keeps lxbackup+ffile path with **Upload** selected
(`goback=1`): three sections Upload / Upload (http) / Upload (ftp) (local file
with overwrite warning + progress upload, URL + overwrite, FTP Server/Username/
Password/File Name + overwrite). Bare Home tab label maps to **Backup / Restore**
when current object is lxbackup (same frm_o_o path fix as PHP Configure). File Manager
and Upload under Backup create `__backup/` locally if kloxo-backend is down, keep
`ttype=directory` for `/`, and the address bar is `(Backup / Restore: …) /`.
Schedule privilege is read from the parent client (`checkButton`). Backup Now /
Restore for admin and client go through `KloxoBackup` (absolute backup.php /
restore.php, argument-array mysqldump, `/var/vmail` mail packs, Ubuntu
`www-data` on restore; PHP 8 `unbackup` constant and null fileserv crashes
fixed). Client DB dumps use `KloxoBackup::mysqlLoginForDump` → `kloxo_pma`@`127.0.0.1`
(`pma.pass`, defaults-extra-file with `host=`; never panel `dbadmin` root over TCP —
ubuntu root@localhost is unix_socket / error 1698; mysqldump stderr is surfaced in
`could_not_connect_to_db`). Orphan panel DB rows (MariaDB 1049 Unknown database)
are skipped so Backup Now still finishes (`done — skipped missing DB: …`). Restore lists archive members and refuses `../` / absolute paths
(`KloxoBackup::extractArchive`); `kloxo.file` is unserialized with an
allow-list (`unserializeMetadata`), not a raw `unserialize`. Backup Now writes the archive into the same `__backup/` directory the
File Manager tab lists (`KloxoBackup::ensureDir` / `installFile`, owned by
`lxlabs`); Restore From File picks from that folder. Backup Now on kloxo-backend runs `lxbackup::backupAccountInProcess` in-process
(sets Last Backup Status in the same request; `backup.php` stays for CLI/cron).
`clearLxbackup` forces `dbaction=update`; pid locks are absolute and released.
UI Restore skips the scheduled `--priority=low` sleep. Restore From File waits
(`restoreAccountInProcess` / `runRestore`), applies web/DNS/mail/DKIM/certificates/DNS IPs,
and lists leftover human steps on Last Restore Status. Help and the Backup Now / Restore forms show what is
saved and what you still do by hand. Client Restore From File: unselected domains/clients set `dbaction = clean`
    (was `==`, a no-op that still restored them); empty account select means
    all; `restoreAccountInProcess` clears `__var_list_flag` and defaults
    `_accountselect` to `all`; `doCoreRestore` falls back `kloxo.file`→`lxadmin.file`
    on Throwable and skips notify mail when `contactemail` is empty.
    `tests/p2/test_backup.php` (121 checks, fake mysqldump). Live Backup Now / Restore From File /
    File Manager listing / client DB dump after deploy is UNVERIFIED. LxGuard first beige tab is **LxGuard**. LxGuard show has Switch To Another (pserver list, at least localhost)
and the Connections / Raw Connections / White List tabs; those list tabs
also omit the Find/search input. SSH Terminal is admin-only (under the server, not client
home) and shows a WebConsole-like black terminal as root via kloxo-backend
(no Java applet, no NOPASSWD sudoers). Install seeds a Welcome HelpDesk ticket (Created By Kloxo). HelpDesk ticket show skips Find and lists Switch To Another. SSH Authorized Keys under localhost lists `/root/.ssh/authorized_keys` (via kloxo-backend); Full Key is prefilled with this server's public key (`id_ed25519.pub`, else rsa/ecdsa, else `/etc/ssh/ssh_host_*_key.pub`; generates `id_ed25519` as root only if none exist); Add appends; private key is not shown; `~/.ssh/config` is not written; Unix usernames are restricted (`^[A-Za-z_][A-Za-z0-9_-]{0,31}$`, no `/` or `..`) (`tests/p2/test_sshauthorizedkey.php`; live UNVERIFIED). List/driver calls guard a missing
Ubuntu driver so the page does not TypeError. Re Read IPaddress
uses `ipaddress::fixstatus` and live `ip -4 addr` on Ubuntu;
`updateReadIpAddress` returns a non-empty `$param` (empty POST is falsy)
and always redirects to that server’s IP Addresses list with
`updated_successfully` (Resource menu must not stay on the referer).
Directory Index list does not `count()` a missing `dirindexlist_a`.
Traceroute (admin Server / Task, client Home tile + Task): Host/IP Trace form
on the list; session host + cached lines; no DB/quota child
(`submitTraceAndRedirect` runs the trace during POST under busy
"Tracing route...", then toast `traceroute_completed` = Trace to X complete);
backend then local `KloxoTraceroute`; parses both formats; times to 3 decimals;
`*` for unreachable; one-row note when binary missing / no hops. Live after
deploy is UNVERIFIED.
Cron Tasks Mail To does not need the C daemon on TCP 7776.
DNS Template links list `dnstemplate`, not Backup/Restore.
The DNS Templates list has the add form on that tab; there is no separate
Add this template tab. The add form leaves DNS Template Name, Primary DNS
and Secondary DNS empty. Adding a DNS template does not throw `no_ip_address` on an empty IP table
(live `ip -4 addr` is used; IPs are typed when that list is empty), does not run `fixIpAddress.php`,
qualifies a blank or short nameserver to `ns1.<template>.dnst`, and writes default NS/A/MX records into
`dns_record_a`. Secondary NS is validated separately from primary.
FTP Configure is `serverftp` under localhost, not Backup FTP Configuration;
the beige tab is labelled **FTP Configure**.
The Services list shows the catalog (installed or not), same idea as recovery: a **Status** column with systemd `ActiveState` only (for example `active` / `inactive` / `not installed`, no SubState in parentheses). Missing packages stay dull. Ubuntu `postfix.service` is often an alias of `postfix@-.service`; `hiawatha` resolves to `kloxo-web`. `systemctl --system` is used so a user bus does not hide system units. The catalog includes **fail2ban**, **ufw**, **redis-server**, kloxo-webcache/webproxy/backend/watchdog as well as nginx/apache2/bind9/knot/exim4/postfix/dovecot/rspamd/mariadb/php-fpm/kloxo-php/hiawatha/pure-ftpd; running
and boot status come from systemd `ActiveState` / `UnitFileState`
(aliases: bind9/named, mariadb/mysqld, phpX.Y-fpm). Duplicate RHEL/Debian
names collapse to one row (`apache2` not `httpd`, `bind9` not `named`,
`mariadb` not `mysqld`). Service start/stop/restart/enable/disable uses
absolute `systemctl --no-block` via argument-array `proc_open`
(`Service__Linux::systemctlRun`); driver includes use `__DIR__`. Stop/disable/restart
of panel-critical units is refused on click (`kloxo-php`, `kloxo-web`, `kloxo-backend`, `kloxo-wrap`, `hiawatha`, `sqlite`/`sqlite3`)
— Hiawatha (`kloxo-web`) and the panel SQLite file must stay up; stopping them is
refused. MariaDB (`mariadb`/`mysql`/`mysqld`/`mariadbd`) is not critical: the panel
database is SQLite, so Stop/Sb/State on the MariaDB row work. The panel's own database is `/var/lib/kloxo/panel.sqlite` (`Sgbl::__var_database_type=sqlite`,
`KloxoStore` WAL factory, `KloxoSqlite`, `init-panel-db --sqlite-only`): login and the UI work with MariaDB
and every other service stopped. Stats live in `/var/lib/kloxo/stats.sqlite` (daily/monthly plus top pages,
referrers, status, UA, hashed visitors — migration `002_visitor_details`);
raw domain logs stay under `/var/log/kloxo/domains/` (Nginx dual-writes
`access.log` there and the legacy custom_log; logrotate; never in SQLite).
Domain list stats icon and Domain Home open in-panel **Visitor Stats**
(`n=web&a=show&sa=stats`, `KloxoStats` / `Web::printVisitorStats`);
`kloxo-stats.timer` runs the aggregator every 5 minutes (`install_stats_timer`).
Tested: `tests/p2/test_stats.php`, `test_storage.php`. Live traffic on Ubuntu is UNVERIFIED. Hiawatha reads only rendered files
(`kloxo-regen`: flock, `hiawatha -k -c`, rename or keep old). Nightly `VACUUM INTO` keeps 7
(`kloxo-backup-sqlite`). `tests/p2/test_sqlite_panel.php`, `tests/p2/test_storage.php`. Live panel
on SQLite after deploy is UNVERIFIED.
Stopping MariaDB used to blank every page (`No such file or directory` missing DB socket);
that path is the SQLite file now.
Start/Stop/Restart icons stay visible for every row (headers Start / Stop / Restart);
Sb and State are view-only for those critical units. Icon clicks call
`runServiceControl` (systemctl via the service driver) immediately so list
children are not skipped by `login->was()`. Start/enable of critical units remains
allowed. Start/Stop/Restart/Sb/State on a local unit call `Service::runDirect`: `Service__Linux::controlUnit` sends `systemctlRunDetail` to kloxo-backend as root (the panel user cannot stop units; the generic object sync fell back to it silently), waits for the unit's `ActiveState`, and throws `Could not <act> service <x>: <reason>` instead of doing nothing (reason names a non-root `systemctl` run when the backend did not answer). The State and Sb icons now read the real `ActiveState`/`UnitFileState` first (`Service::refreshLiveState`, also in `initThisObject`): the `service` table has no state columns, so a freshly loaded object defaulted to `off` and clicking a running unit sent `start`, an enabled one `enable` (nothing visible happened). `tests/p2/test_service_toggle.php` (12 checks); redirect alerts (`print_redirect_back`/`_success`) now URL-encode the message (`HtmlLib::redirectQueryValue`): `kloxo_html` turned `'` into `&#039;` and the unencoded `#` cut every alert at its first quote or `&` (a pdns journal line was shown only up to "controlsocket in"), and the failure text lists error-looking journal lines before the last ones; Start/Restart no longer fail silently: `systemctl --no-block start` returns 0 even when the daemon then dies, so `Service__Linux::systemctlRunDetail` (root backend) now waits for the unit and, if it is `failed`/`inactive`/restart-looping, returns the journal tail (`describeStartFailure`, shown as `Could not start service X: X is failed after start: ...`; checked in a local panel copy with a fake systemctl/journalctl, not on real systemd); also exercised in a local panel copy with a fake systemctl and a stand-in for the C daemon (Sb click on an enabled unit sent `disable`, State click on a running unit sent `stop`, Start/Stop/Restart ran through the backend round trip). Busy modal on every panel page (one CSS-only card with a two-ring comet spinner, pulsing core and a sliding bar on the card's bottom edge, injected by `theme/js/kloxo-busy.js` itself so every page, skin and the sign-in page share it; no GIF/image, `kloxo-spinner.gif` deleted; Atlas only supplies colour hooks `--kb-a/--kb-b/--kb-card`; `theme/js/kloxo-busy.js`, `KloxoBusy.show/hide`, included from `print_include_jscript` and on the login page): any navigation away from a page (link, form submit, `location=`, `form.submit()`) starts it on `beforeunload`, but the modal only appears when the navigation has taken longer than `DELAY` (500 ms, counted from the click across the page change; quick pages never build it). `print_redirect` uses HTTP 200 + stub (clears `kloxo-busy` in sessionStorage) and never `303 Location` — a Location discarded the stub and left Add Domain stuck on Please wait... with the success toast; refresh re-armed the flag until `beforeunload` skipped when `settled` and `pageshow` cleared a finished page. The delay is a JS timer in the live document (old page while the server has not answered, then the new page), not a CSS fade; once shown it carries over to the next page at once (`shown` in the flag), so redirect hops have no gap; the busy flag is kept in `sessionStorage` so the next page shows the modal again from its `<head>` (before `<body>` exists) and hides it at `DOMContentLoaded` (= the streamed response is complete; no time-out). A page that ends in `<meta http-equiv=Refresh content="0;URL=...">` (the redirect after an action) keeps it up until the target page has loaded. Not shown for navigations that leave the page on screen: downloads (`frm_subaction=download`, `filedownload.php`), `mailto:`/`tel:`/`#`, `download`/`target` links or forms, forms with a chosen file (`input[type=file]` with a value: own progress; the panel renders every form as `multipart/form-data`, so the encoding is not used), anything marked `data-kloxo-nobusy`. The card is a frosted glass surface over a blurred dark backdrop. Service icons (Sb, State, Start, Stop, Restart) still run in the background via `fetch` and then follow the redirect. `data-kloxo-busy="text"` sets the text. Tested: `tests/p2/test_busy_spinner.php` (source checks) and a throw-away page set in the Cursor browser (quick page and a 250 ms page: overlay never built; 4 s streamed page: on at ~515 ms, off at DOMContentLoaded; page with no bytes for 3 s: on at ~510 ms in the old page; 2 s page redirecting to a 4 s page: on at ~518 ms, kept across the hop, off at the end; earlier, before the delay: form submit, `location=`, `form.submit()`: modal on until complete; download, mailto, `target=_blank`: no modal; the flag is cleared at the end); NOT tested: the real panel pages, the left-frame/`mainframe` targets (links with a `target` are skipped), a visual check that the new document paints the modal while streaming (in the iframe harness the browser kept showing the old frame until the response ended; only the DOM state was observed), Hiawatha in front. Live Services actions after deploy are UNVERIFIED.
`httpd` and `apache2` are the same Apache daemon (RHEL vs Debian unit name);
`named` and `bind9` are the same BIND daemon. Customer SQL is **MariaDB**
(`systemctl enable --now mariadb`); `mysql`/`mysqld` alias rows are not listed
as a second installed service while MariaDB is present. A distinct MySQL
package unit (different FragmentPath) stays disabled until started from Services.
FTP Sessions lists `ftpsession` under localhost `pserver`, not a parentless client list.
Mails Per Client lists under the selected pserver and shows Switch To Another.
It reads `/var/log/exim4/mainlog` (then `mail.log` / `maillog`) and counts Exim
SMTP-auth (`A=…`) and local form/panel injects (`P=local` with `U=www-data` or
`U=lxlabs`) plus Postfix `from=` for the last two days (real `user@domain.tld`
only; skips `U=root`/`Debian-exim` system mail such as LogWatch/watchdog,
bounces, and Unix-user@hostname like lxlabs@srv).
Auxiliary Login is `name.aux` (customer staff `client_staff.aux`): login becomes
the parent client with `__auxiliary_object`; action log/session store
`auxiliary_id`; Disable Admin Login needs at least one auxiliary and only
blocks the name `admin`. `delete_flag` is enforced on delete; `pserver_flag`
gates the Server menu and pserver list (`canSeePserver`). New passwords use
Argon2id. `tests/p2/test_auxiliary.php`; live login UNVERIFIED.
Admin Servers can add a remote host (hostname or IPv4 plus the slave password)
on the list page; there is no separate Add Server tab. Adding a domain no longer fails with
`Unsupported operand types: string + int`: quota counters (`priv`/`used`) are strings (`''`, `Unlimited`), and
`changeUsedFromParent`, `check_priv`, `getEffectivePriv`, parent-quota checks and `delete` now do arithmetic through
`kloxo_quota_num()` (`lib/php/lxlib.php`; `tests/p2/test_quota_math.php`). Disable Policy auto-disables an
account when usage reaches the percentage: General Disable Percentage
(`dpercentage`, default 110) unless the account/plan sets Disable When Usage
Reaches (`disable_per`, including `off`); Notify Policy (`npercentage`, default
90) is the warning. Admin Home → Disable Policy is that panel-wide percentage (exactly one beige tab **Disable Policy**)
(plus Disable notify), not `can_not_set_own_limit`; a customer opening it on
themselves still cannot set their own tripwire. `collectquota` uses
`kloxo_quota_policy_check` (PHP 8-safe; `tests/p2/test_disable_policy.php`). Live
collectquota / admin Disable Policy form after deploy is UNVERIFIED.
The rest of the domain-add path (DB writes,
web/DNS/mail sync). Add Domain / Subdomain now matches Add Client: SQLite write
+ HTTP 200 stub (`kloxo_finish_domain_add`), then `log/domain-sync.request` for
kloxo-backend/watchdog (`kloxo_domain_system_sync`); the busy spinner no longer
waits on nginx -t / fixdns. `kloxo_finish_domain_add` must call `was()` on the
new domain child — `Client::$__desc_domain_l` is readonly (`RqdtB`), so
`parent->was()` never persists domains (toast “Domain added” with an empty
list). A destination URL with `frm_smessage` / `frm_emessage` clears busy
immediately; stale `sessionStorage` flags expire in 8s and Refresh/frame
races call `clearBusyNow` (`kloxo-busy.js`); frame refresh after Add Domain
sets `kloxo-busy-suppress` so left/top reloads do not keep Please wait...
flashing. Domains list never calls
`getObject('web')` for docroot; `__refresh_lpanel` waits for `window.load`
(no session/FPM race that blanked the row while the tab kept spinning);
`printObjectElement` guards missing `used`/`priv` and flushes each row;
`background.php` allow-lists `kloxo_domain_system_sync` /
`kloxo_client_system_sync`; backend only kicks the detached runner (never
drains sync inline). Unconditional kick from `do_server_stuff` (every accept
+ 30s) while a drop file existed fork-bombed PHP to OOM after fast-add —
kick is now pending+busy gated with a spawn cooldown, and
`run-dropped-client-jobs.php` takes a single-flight lock before
`include.php` (`tests/p2/test_dropped_jobs_kick.php`). Tests:
`tests/p2/test_domain_fast_add.php`, `test_busy_spinner.php`,
`test_domain_home.php`, `test_domain_home_timeline.php`). Domain Home
tiles (before/during/after security waves): BEFORE null `priv->isOn`
killed the page; DURING try/catch left Info/Resource up and a **white
right column**; AFTER virtual/`web_o` always gets full tiles,
`createShowAlistWebBody` + non-empty fallback, show path seeds fallback
and never `array_splice`s the tile map, `get_expand_url` /
`kloxo_button_type` never throw. Info falls back to domain nname/docroot;
`getShowActions` initialises `$onl` and tolerates a null `$ghtml`. Live
Add Domain / Domain Home after this path is UNVERIFIED (site may appear
in the list before web/DNS/mail finish). Add Domain used to toast `got_error_from_ur_end` with no
row: domain/mmail sync payloads carry `LxaClass` (no Class__driver yet) and
`Used` (declared casing; allow-list had only `used`) and the backend rejected
them (`kloxo_unserialize_panel_class_ok` now allows `LxaClass`, case-insensitive
known names, and `Class__driver` when the base table is in `gl_class_array`;
`tests/p2/test_domain_sync_unserialize.php`). Mail Account > Set Auto Responder with no autoresponders shows "First add some autoresponders" as a green info message, not an error (`lxInfoException` in `lib/php/lxlib.php`, caught in `theme/coredisplaylib.php` and printed with `print_inline_alert(..., 'info')`; the Set / Enable / Disable Auto Responder pages show the same five beige tabs as the Auto Responders list (`Mailaccount::createShowPropertyList`; which tab is highlighted in the browser is UNVERIFIED); other `lxException` text from `do_updateform` is printed plain instead of "The requested form could not be loaded."; `tests/p2/test_autoresponder_form.php`; live UNVERIFIED). Mail Account dashboard tiles (Password, Limit, Mail Forwards, Filter Configure, Configure, Spam Training, Auto Responders, Webmail) use local Font Awesome Free SVGs (`HtmlLib::mailTileFaName`/`faTileIcon`, `theme/fontawesome/svgs/solid/`; `tests/p2/test_mail_tile_icons.php`; browser look UNVERIFIED). Adding a client does
not implode() a string (contact email / coma_* lists), does not TypeError
on a missing plan priv/listpriv or parent quota, and chowns the home to
www-data on Ubuntu. Add Client runs `KloxoClientUnix::ensure` through
kloxo-backend before the redirect stub so the Unix account exists before
Add Domain / PHP-FPM (`php-fpm -t` no longer hits `cannot get uid for user`);
`KloxoPhpfpm::applyDomain` ensures the pool user again; full sync stays on
`client-sync.request` (`tests/p2/test_client_unix.php`; live Add Client →
Add Domain confirmed). Add Domain / Add Subdomain no longer fail
`nginx -t` / `apache2ctl configtest` on literal `/home/kloxo/ssl/*.pem`
(empty IP/SSL list used to set cert basename `*`); `KloxoSsl::siteCertBase`
picks domain → parent → `default` for Nginx and Apache domain/defaults
tpls; leftover star-ssl confs under both drivers (domains + defaults) are
rewritten before either checker (`sanitizeRenderedStarSslPaths`) and a
failed check rolls back the domain conf (`tests/p2/test_ssl.php`,
`test_apache_defaults.php`; live `blogtest17.mesrob.com` on Nginx after
clearing poisoned confs; live Apache switch UNVERIFIED). Under a domain
page, subdomain addform uses static `.parent` (not an empty parent select).
Cron under a domain/subdomain (`n=web&a=list&c=cron`) pins bare `php` to
that site's Web Features **PHP Selected** (not the first pool for the Unix
user); changing PHP Selected rewrites the client crontab
(`tests/p2/test_cron_php.php`; live Ubuntu crontab UNVERIFIED).
Adding a Resource Plan
does not need a DNS template, does not TypeError on a missing listpriv, and
accepts a display name with spaces (sanitized to a plan id). Fresh install
seeds Resource Plan `default_plan` (`default_plan___client-admin`, Unlimited
quotas, localhost server pools) so Add Client has a plan; re-run does not
overwrite an existing row (`init-panel-db` `seedResourceplan`).
`install.sh --slave` writes `slave-db.db` and starts `kloxo-backend` on TLS 7779
(all interfaces); plaintext 7776 stays on localhost. Live two-host add is unverified.
Home keeps
Find / Information / Resource on the left and the dashboard tiles
on the right. The beige navigation crumb does not repeat the signed-in
client or its parent (`admin — {Clients}` / `mesrob — {Domains}`,
not `… — Clients — admin — {…}`). Client Domains (`a=list&c=domain`) keeps the
Kloxo-MR columns (S, T, DNS/traffic/addon/phpinfo/view/DNS-check/preview/webmail/stats,
Domain Name, Date, Document Root, Traffic) even when `priv` or `general`
is missing; the icon stubs immediately before Domain Name (`pvview_f`,
`check_dns_f`, `dnvview_f`, `webmail_f`, `awstats_f`) have blank titles
(type-b empty labels no longer fall back to the class name `domain`).
Live client Domains after deploy is UNVERIFIED.
SQL Manager tile is admin-only (pserver Basic; not home Domain or domain show). Clients open a selected database in SQL Manager as that database's own MariaDB user (`only_db`), not `kloxo_pma`. Live SQL Manager after deploy is UNVERIFIED.
Client Administration (`__title_administer`) shows Login As (`sa=dologin`) only to the parent opening the client (see below). **Hostname** is on the server page and Server menu only (`pserver` `sa=hostname`; not Administration): dotted FQDN, explanation text, `KloxoHostname` via kloxo-backend (`hostnamectl`, `/etc/hostname`, `/etc/mailname`, `/etc/hosts`); `tests/p2/test_hostname.php`; live UNVERIFIED. Live client home after deploy is UNVERIFIED.
First-party `ereg*`/`split`
and live theme `escape`/`document.all` are gone. First login after
install no longer fatals with `Attempt to assign property "__session_id" on null`
(`kloxo_restore_cookie_login` only assigns when `$login` is an object;
unknown/auxiliary cookies clear through to `/login/`; `tests/p2/test_login_session.php`).
First login no longer blanks the page: `Sqlite::createQueryStringUpdate` only
SETs columns present in the update array (a password rehash to Argon2id used to
write every column as `''`, wiping `cttype`/`cpstatus` so admin looked disabled
and simplicity only painted the status-bar script); `init-panel-db` seeds
Argon2id; `nname=admin` stays exempt from the disabled gate; `tests/p2/test_login_rehash.php`.
Live first login after this fix is UNVERIFIED. A host already wiped needs
`init-panel-db --keep-admin-password` (or `--fresh`) then restart kloxo-php.
Browser login as admin/admin against the live panel succeeded; every page still died
in the Server menu at the SSH Client title until `kloxo_menu_title`
and `install.sh` git-pull/rsync. Re-run install after pulling this
tree, then re-check Home.
Mail Server Settings under localhost has exactly three beige tabs (**Mail Server
Settings** selected on `sa=update`, **SMTP Protection**, **Whitelist IPs**), Switch To
Another (pserver list), and the Kloxo-MR update form (My Name, Enable SMTP Protection,
Enable Domainkey/DKIM, Enable Virus Scan, Max Mail Attachment Size default
41943040, Queue Life Time 604800, Max SMTP Instances 50, SMTP Relay, Send Limit
30000, Update). Clicking **SMTP Protection** keeps the servermail path and selects that
tab (Greet Delay, max recipients 150, graylisting, RDNS/MX reject flags, DNS RBL
Servers textarea, Blacklist Headers, Update). Clicking **Whitelist IPs** selects
that tab (same three tabs, first tab still **Mail Server Settings**; list `createListAlist`
does not `goback=1`, which would drop servermail and relabel the first tab) and lists
`mail_graylist_wlist_a` (add Whitelist IP + list column). Live
Mail Server Settings after deploy is UNVERIFIED.
SMTP Protection replaces Spamdyke (the Mail Server Settings tab that was called Spamdyke; Spamdyke itself is
not installed or used). The settings are saved as `/etc/kloxo/mail-policy.json` (`KloxoMailPolicy`,
`lib/php/kloxo_mailpolicy.php`) and installed by `kloxo-mail policy:apply --mta=exim|postfix` as root via kloxo-backend (php-cli, not php-fpm). Exim without a completed `mail.ini` uses a Debian `conf.d` overlay (`acl_kloxo_*` then `acl_check_rcpt`); a full `kloxo-mail apply` still runs when hostname and Rspamd are configured. Chosen
in Switch Program (`pg_servermail` follows `pg_smtp`; drivers `servermail__exim`/`__postfix`/`__none`;
`migrateServermailDriver` fixes older installs; selecting another SMTP re-applies the saved policy). Exim: the
settings render into `exim4.conf` (connect `delay`, `$recipients_count`, rDNS/RBL/`verify = sender` rules, `$h_` header
rules, whitelist hostlist; no policy file = old behaviour). Postfix: `postconf`/`postconf -M` edits with state file, backup,
`postfix check` and rollback (postscreen greet wait, `smtpd_recipient_limit`, `reject_unknown_*`, `reject_rbl_client`,
`header_checks`, `check_client_access cidr:`; open-relay guard). Graylisting on both is Postgrey on 127.0.0.1:10023
(`/etc/default/postgrey` `--delay`/`--max-age`; a dead Postgrey defers). Approximations: Postfix "RDNS contains the IP"
is a regexp table, Postfix header rules also apply to locally submitted mail (`header_checks`). First visit (empty lists):
greet delay 3, graylisting on, missing-MX on, rDNS rejects off, DNS RBL prefilled `zen.spamhaus.org` + `bl.spamcop.net`
(no UCEPROTECT), header rules for Mass Mailer / Flooder / Subject ADV:, both Enable Default checkboxes on so Update
installs them. Saving the form with the prefilled RBL list activates DNSBL. The first-tab fields (My Name, Domainkey, Virus Scan, Max Mail Attachment
Size, Queue Life, Max SMTP Instances, SMTP Relay, Send Limit) are still not wired to a service. Tested:
`tests/p2/test_mailpolicy.php` (75 checks: renderer, rendered Exim text, Postfix plan, the Postfix tool against Apple
postconf 3.2.2 in a throw-away directory, panel hand-off with fakes), `tests/install/test_migrate_servermail.php`,
`tests/p2/test_server_pages.php`. NOT verified: any real Exim (`exim -bV` not run), a real Postfix `postfix check`/reload/
postscreen, a live Postgrey, a real SMTP session through the rules, the panel UI flow on Ubuntu. Also fixed: the
template renderer's `@@NAME@@` pattern did not match digits, so `@@EXIM_DISABLE_IPV6@@` was never substituted in
`exim4.conf` (it would have failed `exim -bV` and rolled the apply back).
`init-panel-db` seeds the `dbadmin` row `mysql___localhost` (MariaDB account
`kloxo_pma`, password from `pma.pass`) so Add Database no longer fails with
"no Database administrator entries". Add Database creates a real MariaDB
database (`KloxoMariadb`: CREATE DATABASE utf8mb4, CREATE USER + ALTER USER +
GRANT on localhost / 127.0.0.1 / `%`; IDENTIFIED BY quotes the password,
native `?` is MariaDB 1064; the old `mysql` extension `exit` and
`GRANT ... IDENTIFIED BY` are gone). Live database creation on Ubuntu is UNVERIFIED.
phpMyAdmin admin SSO reads the panel session JSON in `<root>/session/<id>`
(the `ssession` table is unused; before this fix SQL Manager always showed the
MySQL logon form on a live server); live SSO after deploy is UNVERIFIED.
`install.sh` re-runs keep an existing admin password
(`init-panel-db --keep-admin-password` when `/var/lib/kloxo/panel.sqlite` already
exists; not MariaDB `kloxo.client`) unless `KLOXO_ADMIN_PASSWORD` is set.
`install.sh` pauses background apt for the install (`pause_background_apt`:
stop + runtime-mask `unattended-upgrades` and `apt-daily*` timers/services,
restored on EXIT), waits for any in-flight dpkg lock (`wait_for_apt_locks`
names the holder, e.g. `unattended-upgr`), and sets `NEEDRESTART_SUSPEND=1`
so needrestart does not scan "User sessions running outdated binaries" for
minutes. A temporary `apt.conf.d/99kloxo-install` still sets
`DPkg::Lock::Timeout`; `apt_update` / `repair_apt_cache` drop a half-written
`pkgcache.bin` / `srcpkgcache.bin` (needrestart rename ENOENT / "package
cache file is corrupted") then retry; `get` does the same when it must
apt-install curl. The one-liner uses `-o DPkg::Lock::Timeout=600`. Tested
for bash -n and source invariants on a non-Ubuntu host; a live run on
Ubuntu 26.04 is UNVERIFIED.
Switch Program audit: `updateSwitchProgram` now only treats the six driver keys (web/webcache/dns/spam/pop3/smtp) as programs (before, `use_pagespeed` reached `switchDriver` as class `use`), rejects names not on the offered list, no longer reinstalls the web server on every Update, calls `/script/fixmail` (there is no `/script/fixmmail`) after spam/pop3/smtp switches, and Exim/Postfix/Dovecot installs go through `KloxoApt` (non-interactive, errors shown, old choice kept). `tests/p2/test_switchprogram.php` runs this in a copy of the tree with fake apt-get/systemctl; web driver switch, real apt and a live server are UNVERIFIED.
Recovery console (`https://<host>:7777/recovery/`, `httpdocs/recovery/index.php`, `lib/php/kloxo_recovery.php`, `lib/php/kloxo_recovery_page.php`): works with MariaDB, Nginx and Apache down. Own login (Argon2id hash in `etc/conf/recovery.json`, 0640 root:lxlabs; `install.sh` generates it once and saves the password to `/root/kloxo-recovery-password`; `kloxocp recovery-password --generate|--password-env=VAR`), HTTPS only, CSRF token, own session under `var/recovery`, 5 failures per address locks 15 min, idle 15 min. Whitelisted units only (including postfix); panel units (kloxo-web/php/backend) start/enable only. Starting, restarting or enabling nginx/apache2, bind9/knot or exim4/postfix stops and disables the other of the pair so both cannot run. Installed units that are not enabled at boot get an **Enable at boot** button (`systemctl enable` on the canonical unit). Root work (systemctl, journalctl) goes through `rl_exec_get` to kloxo-backend (`KloxoRecovery::serverControl/serverJournal`); the legacy client is included only for a logged-in request. `kloxo-backend` master mode now survives a missing database (`db_degraded`, retries in `do_server_stuff`), `lx_exception_handler` shows a 503 with a link when mysqli reports 2002/2003/2006/2013, `kloxo-web.service` and a MariaDB drop-in (`mariadb.service.d/kloxo-restart.conf`) restart on failure. Debian `bind9.service` is an alias of `named.service` and `postfix.service` of `postfix@-.service`: recovery asks for those real units too (a multi-unit `systemctl show` can omit the alias names, which listed bind9 and postfix as not installed), retries each missing unit on its own, and treats a unit file / cgroup as installed when systemd still says not-found. `systemctl --system` is used so a user bus does not hide system units. Start/stop/journal use the canonical unit. Overview shows exact systemd status `ActiveState (SubState)` (for example `active (running)`). `tests/p2/test_recovery.php` (76 checks, fake systemctl/journalctl, bind9→named and postfix→postfix@- aliases, unit-file fallback, phpX.Y-fpm) plus a manual run of a real backend in a temp tree (round trip while the DB was unreachable). Login, overview and journal use the panel red/beige/green (inline CSS only; CSP stays `style-src 'unsafe-inline'`): Actions sit next to State so the buttons stay on screen, installed rows list first. Tested against HTML dumps in a local browser. NOT verified: real systemd as root, Hiawatha/FPM serving the page, the MariaDB-down page flow on Ubuntu, a reboot with MariaDB failing, live bind9 row on Ubuntu.

Watchdog (`kloxo-watchdog` systemd service, `bin/kloxo-watchdog`, `lib/php/kloxo_watchdog.php`, `init/kloxo-watchdog.service`; replaces the RHEL-era `watchdog__sync::watchRun`, now a no-op): standalone root loop (cPanel chkservd model), no panel, no MariaDB. Every 60 s it checks the enabled units (web nginx/apache2 by driver, webcache, webproxy, dns bind9/knot, mail exim4/postfix, pop3 dovecot, ftp, mariadb, every phpX.Y-fpm, rspamd, redis, kloxo-php/web/backend): unit not `active`, or active but its port/socket not answering (3 tries), -> `reset-failed` + `restart`, then waits for it to answer. Skips: boot grace 300 s, not installed, not enabled, masked, activating, **held**, switched off on the panel's Watchdog screen (`etc/watchdog.conf`) or in `etc/conf/watchdog.json` (`interval`, `max_restarts` 3, `window` 1800, `grace`, `notify`, `disabled`). A unit stopped/disabled on purpose from the recovery console or the panel Services page is held (`var/watchdog/hold/<unit>`) and released on start/restart. After `max_restarts` in the window it gives up (one "GAVE UP" mail, shown in the recovery console) and tries again after the window; one mail per unit per window to `notify` or the admin contact email from `etc/slavedb/contactemail` (written by `save_admin_contactemail` to the program root, not a cwd-relative path, when the admin saves the profile via `Lxclient::postUpdate`, and by `init-panel-db` `syncAdminContactEmail` for existing installs; `KloxoWatchdog::contactEmail` also reads `client.contactemail` from panel.sqlite if that file is missing, so the recovery console does not warn after the profile was saved; with no address the watchdog logs `no admin email set` and the recovery console shows a warning; `kloxo-watchdog --test-mail` sends a test). Log `log/watchdog.log`; `kloxo-watchdog --status`; the recovery console has a Watchdog column. `tests/p2/test_watchdog.php` (fake systemd, sockets, clock, mailer, sqlite fallback). NOT verified: a real systemd run as root, real sockets, real sendmail, a live crash/restart on Ubuntu, `install.sh` enabling the unit.
Fail2Ban (Security > **Fail2Ban**, admin only; `lib/php/kloxo_fail2ban.php`, `driver/pserver/fail2banlib.php`, `bin/install/install-fail2ban`, `install.sh prepare_fail2ban`): packages `fail2ban python3-systemd nftables` are installed by default; the installer's SSH client is whitelisted. Beige tabs split the UI: **Fail2Ban** (16 jails — SSH, recidive, panel + recovery via `log/auth-failures.log`, Exim, Dovecot, Postfix, Nginx, Apache, Pure-FTPd, MariaDB — with state badges, limits, enable/disable/edit), **Banned IPs** (Unban / Unban All / Ban IP), **Whitelist** (Add + Settings; trash removes; loopback required), **Recent Activity** (`/var/log/fail2ban.log`), plus **Ban IP** / **Settings** forms; page-title band and pink toolbar match UFW (`kloxo-f2b-*`). `/etc/fail2ban/jail.d/kloxo-cp.local` is generated from `etc/conf/fail2ban.json` (render, `fail2ban-client -t`, atomic install, reload, rollback of file and settings); bans use the nftables action, not UFW; loopback is always whitelisted, ban refuses whitelisted/own addresses. Watchdog keeps `fail2ban` running. Panel FPM must use kloxo-backend with **no local fallback** (`rl_exec_get`…`false`): falling back as `lxlabs` hits `Permission denied … fail2ban.sock (you must be root)`. Same for UFW `execUfw`. Localhost RPC skips the slave version gate (`slave_upgrading_please_try_after_a_few_minutes` after upcp when the long-running backend still had the old stamp); `kloxocp upcp` `try-restart`s `kloxo-backend` and `kloxo-php`. Jail availability also accepts SysV `/etc/init.d/<unit>`, known binaries (e.g. `/usr/sbin/pure-ftpd`), and live `systemctl show LoadState` so Ubuntu Pure-FTPd is not shown as “not installed” when Services has it active. Default Fail2Ban rule: never `nftables[type=allports]`; `ports=all` → SSH/FTP/mail/web only (`allPortsExceptPanel`); only panel/recovery jails ban 7777/7778; panel/recovery maxretry 10; whitelist still needs the admin egress after install. `tests/p2/test_fail2ban.php` (81 checks, fake `fail2ban-client`/systemctl) and `test_server_pages.php`; a real Fail2Ban, nftables, journal matches, live bans and a live install are UNVERIFIED.
`install.sh --fresh` (`fresh_wipe`; asks for YES, `--yes` skips, refuses without a terminal) removes the previous install (units, program root and default clone, panel DB `kloxo` plus accounts `kloxo`/`kloxo_pma`, saved passwords, Kloxo Fail2Ban jails) and then installs normally; customer sites, mail, customer DBs, UFW rules and apt packages are kept. Tested only as a sandboxed function run (fake systemctl/mysql, `tests/install/run-tests.sh`); a live run is UNVERIFIED.
Knot DNS (Switch Program DNS `knot`; `lib/php/kloxo_knot.php` `KloxoKnot`, `driver/dns/dns__knotlib.php`, `lib/php/kloxo_dns.php` for the unit/switch helpers, `bin/install/install-knot`): zones are generated, not templated. Each domain (and addon domain) becomes `/var/lib/knot/zones/<domain>.zone` (absolute names, SOA serial raised above the live file's, unchanged zones skipped; ns/mx/a/aaaa/cname/fcname/txt/caa/srv, invalid or conflicting records skipped with a warning in `log/dns_knot`; a CNAME is dropped if other records share its name) and checked with `kzonecheck -o <domain>` before an atomic install (0640 root:knot). `/etc/knot/knot.conf` is rendered from the zone list, the slave/master lists and the other name servers (transfer ACL + notify; our own IPs excluded), checked with `knotc -c <tmp> conf-check`, installed atomically (`.kloxo-bak`), then `knotc reload` when the unit is active; a failed reload puts the previous conf back and raises. `listen:` is always explicit (this host's global IPs + 127.0.0.1, never the wildcard: systemd-resolved owns 127.0.0.53/54:53 on Ubuntu, which is what broke a wildcard bind before), so a changed IP needs `/script/fixdns` or a Manage DNS rebuild. Zone files of deleted domains are removed; zones whose file is missing are not listed. `install.sh` masks `knot` during apt (`policy-rc.d` + runtime mask, only for units not already enabled) because Debian's postinst would start it on 127.0.0.1:53; `init-panel-db` moves an install that had `pg_dns=pdns` back to `bind` and swaps the `pdns___localhost` Services row for `knot___localhost`. After switching to Knot, run `/script/fixdns` (or Manage DNS > Rebuild) once so the zone files exist. A failed unit start whose journal says "already in use" appends `port N is held by: <addr (process)>` from `ss` (root backend; fake `ss`/`ip` only). Reverse zones are not generated. Tested: `tests/p2/test_knot.php` (95 checks: renderers, injection attempts, kzonecheck/conf-check failure paths, reload rollback, `install-knot`, `knot-dnssecutils`) and `tests/p2/test_knot_driver.php` (9 checks), both against FAKE `kzonecheck`/`knotc`/`systemctl`, plus `tests/install/run-tests.sh` (`standby_off`, install.sh invariants) and `test_migrate_servermail.php` (pdns -> bind). NOT verified: the real `kzonecheck`/`knotc`/`knotd` (the zone and conf syntax has never been through them, neither the Knot 3.3 of Ubuntu 24.04 nor a newer one), a real reload, a real query, `syncCreateConf` (needs the panel daemon round trip), the live switch on Ubuntu. Site PHP extra versions use `https://packages.sury.org/php/` (deb822 Signed-By, suite = Ubuntu VERSION_CODENAME, amd64+arm64), not `ppa:ondrej/php`. `install-site-php` checks Sury `dists/<codename>/Release` first, removes leftover `ondrej-*php*` sources, fails clearly if the suite or package is missing, and writes `log/install-site-php.status`. Per-domain pools: `/etc/php/X.Y/fpm/pool.d/kloxo-<domain>.conf`, socket `/run/php/<domain>-phpX.Y.sock` (`KloxoPhpfpm`; never `/run/php/php-fpm.sock`). Multiple PHP Install (`KloxoPhpver::availableToInstall`, cached Sury probe `etc/conf/sitephp-sury.json`) lists only installable versions. PHP Used also runs `update-alternatives` for the CLI. Tested with probes/fakes (`tests/install/test_phpver.php`, `tests/p2/test_phpfpm.php`, `run-tests.sh`); live extra-version install on Ubuntu 26.04 is UNVERIFIED.
Atlas look and feel (simplicity skin only; feather untouched): `theme/css/atlas.css` + `theme/js/atlas.js`
(dock, flyout, bottom nav, command palette, help/logout dialogs, light/dark/auto, toasts, modals, busy overlay),
`theme/css/atlas-login.css` for the sign-in card and a re-skinned recovery console. All rules scoped to
`body.atlas`; the legacy menu is the fallback if `atlas.js` fails. Home follows the template dashboard
(`theme/js/atlas-home.js` + `theme/css/atlas-dash.css` + `atlas-icons.js`): the legacy left column (Find /
Information / Resource) is removed from the page and shown in a right-hand **Resource usage** panel (gauge button
in the top bar, any page); status ribbon, Pinned card (stars in the flyout, dock star, `P` key; `localStorage`),
admin-only live CPU/memory/disk/network cards from `theme/lbin/atlas-metrics.php` (`KloxoMetrics`, raw `/proc`
counters, browser computes rates; `KLOXO_PROC_ROOT` overrides for tests), health chip from thresholds (not service
status), All tools with filter and category chips. If the rebuild throws, the legacy Home stays. Tested by
`tests/p2/test_atlas.php`, `tests/p2/test_metrics.php` and headless-Chrome screenshots at 1440/768/390 px (light and
dark) against a sandbox panel with a simulated `/proc`; live Ubuntu, real `/proc`, Safari/Firefox and a non-admin
(client) Home are UNVERIFIED (details in the briefing). The folder/file chooser (the folder icon beside Backup From File and other `fileselect` fields) opens in an in-page modal, not a pop-up window: `selectFolder` in `theme/js/lxa.js` builds `#kloxo-picker` with an iframe of the `selectshow` list; inside the iframe `atlas.js` sets `html.at-embed` (no top bar, dock, logo or help box) and Select/Cancel call the parent (`kloxoPickerHost`, `closeFolderPicker`); Esc, the X and the backdrop close it; if the modal cannot be built the old `window.open` is used. Tested in the sandbox panel in headless Chrome (Select fills the field, Cancel/Esc/X/backdrop close, light, dark, 390 px) and `tests/p2/test_atlas.php`; live Ubuntu, Safari/Firefox are UNVERIFIED, and on a phone the Select column needs a horizontal scroll. Branding: the top-left logo and name on every Atlas page are the **Vahanak** shield (`theme/img/vahanak.svg`, built by `atlas.js`) with the name in bold 800 at 25.6px (80% of the 32px logo height; hidden on phones as before), also the sign-in card, the recovery console (inline data-URI icon; its CSP now allows `img-src data:` only), the browser tab title (always just `Vahanak` next to the favicon; `atlas.js` `setTitle`, the page name is only in the breadcrumb, because legacy titles carry icon-font glyphs that show as an empty box in a tab) and the favicon (`/favicon.svg`, `/favicon.ico`, `/apple-touch-icon.png` in `httpdocs`, linked from `print_include_jscript`, the login page and the recovery page). The login message says Vahanak; internal names (`kloxo`, `lx*`, service units, the Update screen, help texts) are NOT renamed. Checked in the sandbox panel in headless Chrome (header light/dark, sign-in dark, link tags) and `tests/p2/test_atlas.php`; the recovery console and a real tab icon were not viewed in a browser. The top-bar Ticket and Message icons show only a red dot when something is unread (unread ticket / unread message); there is no number badge (an opened but still open ticket used to show "1"). Checked in the sandbox panel in headless Chrome (unread: dot; read: nothing) and `tests/p2/test_atlas.php`; the Message dot with a real unread message was not exercised. Advanced Search on list pages (`HtmlLib` search form, `form[name=lpfform_rsearch]`) is a CSS grid, not a table: `.kloxo-adv` > `.kloxo-adv-grid` > `.kloxo-adv-field` (label above field) plus `.kloxo-adv-actions` (Search, right-aligned row); the stray corner image is gone; UFW's `.kloxo-ufw-adv` shares the Atlas grid rules; `common.css` has a plain flex fallback for other skins. Checked in the sandbox Action Logs page (light, dark, 390 px) and `tests/p2/test_atlas.php`; the UFW and other list pages' Advanced Search, Safari/Firefox and the feather skin were not viewed. Control Panel Configure (`general` `sa=portconfig`) now has only SSL Port, Plain Port, Redirect Non-SSL To SSL and Redirect To Domain: the Select Wrapper (RHEL-era `select-kloxo-wrapper`) and the login-page background fields (Random Background / Background For Login Page) are gone, and Update no longer reads, writes or runs anything for them (an existing `login/.norandomimage` file is left as is). Checked in the sandbox page and `tests/p2/test_atlas.php`; saving the form was not run. UFW Firewall rules list (and the Fail2Ban row actions) no longer show a horizontal scroller on desktop: the pause/trash row buttons were picking up the generic Atlas button skin (34px indigo blocks) and the actions cell was fixed at 72px; `atlas.css` now makes them 28px ghost icon buttons, auto-width cell, wrapping comments, scroller kept only below 768px, and recolours the inline `#333`/`#ccc` icon fills for dark mode. Checked in headless Chrome against the real driver output with `tests/p2/fake-ufw.php` in a sandbox panel (1440/1280/1024/800 px: table width == container width; light and dark); a live UFW page on Ubuntu and the Fail2Ban page (same CSS classes, not rendered) are UNVERIFIED. File Manager (and any page with the help box followed by a list) no longer has a ~50px empty band between the Address box and the `Files Under` title: two legacy `<br>` (one from the page, one before the list header in `htmllib.php`) are hidden with `body.atlas .kloxo-help-box ~ br` in `atlas.css`; checked in the sandbox panel at 1280px (gap fell from ~56px to ~24px, same as other list pages); a listing with real files on Ubuntu and other skins are UNVERIFIED. The Resource usage Account card omits the Skin row (`atlas-home.js`). File Manager pages (File Manager, Permissions, Ownership, Disk Usage, Upload, Thumbnail; also under Backup / Restore) no longer show the "Help: File Manager" pill above the Address box (`ffilelib.php`; checked in the sandbox panel on all six tabs by text; the Backup File Manager variant is covered by the same code but was not opened). The bottom dock's active/open button is the muted indigo `--btn-primary` (with a soft shadow; hover tint and focus ring follow) instead of the saturated `--accent` blue, so it matches the other buttons; checked in headless Chrome, light and dark, on Home only (the open/expanded state and the other pages' dock were not screenshotted). The bottom dock now highlights the section the current page belongs to (`atlas.js` `activeSectionIndex`/`markActiveSection`, `aria-current=page`): the page's `frm_o_o` class chain, `frm_o_cname` and `frm_subaction` are scored against every menu link; Home only on the dashboard (before, the hidden `.div_home_page` table on File Manager made Home look active); unmatched pages fall back to class hints (`pserver` → Server, client/domain/web/mail/… → Task, `all_*` → Administration). Checked in the sandbox panel for 16 URLs (File Manager and Permissions → Task, UFW → Security, Backup → Resource, Action Logs → Administration, Services → Server, Control Panel Configure → Advanced, PHP Configure → Basic, Domain home → Task); the Backup File Manager page errors in the sandbox (no /home/kloxo) so it was not checked, and pages that are in two sections (Information, SSL Certificates, FTP Sessions, Traceroute) take the first section. Dock follow-up: a bare `/display.php` (any form POST: tab, Search, Show All, pager) used to count as Home; now Home needs the dashboard on screen (`.at-home` or a visible `table.div_home_page`), otherwise the page's object path is read from hidden `frm_o_o[n][class]`/`frm_o_cname` inputs or the beige tab links (`pageSigFromDom`), and no button is lit when nothing can be determined. Checked by rewriting the URL to bare `/display.php` on five sandbox pages (`AtlasChrome.markActive`), not with a real POST round trip (the sandbox has no valid token flow for it). Top search bar (`.at-cmd`): the shared `.at-cmd span` rule also hit the shortcut chip `.at-kbd` (flex 1 1 auto) and the generic span reset gave both 14px/ink text, so the chip stretched to ~180px; the label is now a muted 13.5px, the chip is `flex:none` in the mono face, and the hover/focus/selected-row colours use the muted indigo `--btn-primary` (command palette selected row too). Measured in headless Chrome (chip 178px before) and viewed in light/dark; Safari/Firefox and the phone layout were not viewed. Log Manager (`pserver` > `llog`) showed only "Choose an application above" with no drop-down: the Application / Log file toolbar (`.kloxo-llog-toolbar`) carries the class `div_select_switch`, and the Atlas rule that hides the legacy Switch To Another bar once it is moved to the header (`html.at-js … .td_top_align > .div_select_switch:not(.at-switch-keep)`) hid it too (and `moveSwitch` could have grabbed it). Both now exclude `.kloxo-llog-toolbar`. Checked in the sandbox panel: the Application list shows all 21 applications and choosing one reloads with the Log file list; the sandbox (macOS) has no `/var/log/syslog` etc., so a real log file listing and content view on Ubuntu are UNVERIFIED. The Atlas top bar has no Status bell any more (`atlas.js`): the Status toast still opens by itself for alerts/info and hides after 15s, but there is no icon to re-open it (the legacy `#div_status` chip stays hidden under Atlas). Checked in the sandbox panel header; a toast on a real action was not re-triggered. Pinned/search tiles for menu-only entries had an empty icon box (All Clients etc.: `AtlasIcons` only knows the Home tool labels and the grid fallback was drawn in the near-white tile line colour). `atlas-icons.js` `ALIAS` now maps those labels to the icon of their tool (All Clients → Clients, All/Pointer Domains → Default Domain, All Mail … → Mail Server Settings, All Databases/FTP Users/Cron Tasks/Auxiliaries, HelpDesk Configuration/Categories, Release Notes, Appearance, Allowed Logins, LxGuard sub-pages, LogWatch, Hostname …) and the fallback uses the tone accent. Still no own icon for the ambiguous labels `localhost` and `Upload`. Checked with All Clients / All Domains / Mail Accounts pinned in the sandbox Home. Admin Administration > All Clients no longer lists a ghost client: the `all_client` rule was `__v_table` (every row of the `client` table), which includes the admin account itself (empty name column, install date, 0.00 MB, counted "1 of 1"); it now uses `nname != 'admin'` (`clientlib.php`). Checked in the sandbox panel (admin only: `0 to 0 of 0`, "No All Clients"; with an inserted test client `bob`: `1 to 1`, listed) and `tests/p2/test_all_client_list.php`; the other All … lists (domains, mail, databases …) were not audited for similar ghosts. Toasts on every page were invisible under Atlas: `#div_cfstatus` is printed inside `.div_fixed_top`, and the Atlas bar's `backdrop-filter` makes that bar the containing block of fixed descendants, so the toast (`bottom: 92px`) was laid out relative to the bar at top -80px, off screen. `atlas.js` `portalToasts()` (run in `enhance`) now moves the Status/live toast to `<body>`. Checked in the sandbox panel (success and error messages on Action Logs: visible 43px above the dock at bottom centre, success gone after ~7s, `KloxoToast.show` live toast visible); in-page notices (`.kloxo-inline-alert`), the login page toast, the dark theme and phone width were not re-checked. Client (customer) Home now has a **Domains** tile first in its Domain section (`a=list&c=domain`, gated by `domain_add_flag`; it had no entry to Add Domain except the Task menu), Username shows the account name when the stored username is empty, Default Domain shows the client's oldest domain when none is chosen, and Cron Tasks is no longer listed twice (`clientlib.php` `createShowAlist`/`createShowInfoList`; `tests/p2/test_client_home.php`, source checks). In the sandbox panel a client created through Add Client added two domains through the Add Domain form (rows written, 200 stub redirect to the Domains list with the success toast, both listed, Domain Home opens); the earlier "File not found"/`ERR_NAME_NOT_RESOLVED` was my test harness waiting on `networkidle`, not the panel. Not run: a live Ubuntu client login, the web/DNS/mail sync of the new domain (needs kloxo-backend), a client without `domain_add_flag`. When a parent (admin) opens a client's Home the crumb said `admin — Clients — {Customer Home}` with no client name; it now reads `admin — Clients — hitpublish` (`kloxo_crumb_client_name` in `objectactionlib.php`, used by `coredisplaylib.php`; own Home still `{Admin Home}`; `tests/p2/test_crumb_client.php`, fake objects, plus the rendered HTML in the sandbox panel). I could not reproduce the old blue tab style from the report screenshot (that colour is not in this tree; the sandbox renders these tabs in the Atlas style, which also hides them on the Home dashboard), so the tab styling itself is unchanged. Admin Home dashboard parts (Uptime / Server load / Last backup cells, live CPU/memory/disk/network cards, the Pinned card with the admin's pins, metrics polling and the disk health chip) are shown only on the admin's own Home: when the admin opens a client's or a domain's Home (`frm_o_o` in the URL names another object) `atlas-home.js` `ownHome()`/`serverScope()` leave them out and show that account's Login IP / Last login and tools only (a client login never had them: `data-at-admin=0`). Checked in the sandbox panel by DOM for four URLs (own Home, Home with only admin in `frm_o_o`, admin→client, admin→client→domain) and a screenshot of admin→client; `tests/p2/test_atlas.php` source check; a live admin→client click on Ubuntu is UNVERIFIED. A client's or domain's Home (the account's own login, or the admin opening it) now also keeps the legacy page's information in Atlas styling: the main tabs (Home / Domains / Subdomains / Mail Accounts / Appearance), the crumb (`admin › Clients › bob`), the "Login as" line and Switch To Another; only the admin's own Home hides them (`html.at-home-nav` set by `atlas-home.js` when not `serverScope()`; `atlas-dash.css`). Checked in the sandbox panel (admin → client screenshot) and `tests/p2/test_atlas.php`; the client's own login view was screenshotted too (Home tab marked current by `atlas-home.js` when the server's URL comparison did not); the domain Home view and phone width were not screenshotted. The **Appearance** page (skin chooser, `sp_specialplay`/`sp_childspecialplay` `sa=skin`) is removed for admin, clients and domains: no Appearance tab on the client/domain pages, no entry in the Other menu (own and `Login as` variants), no Administration/Advanced tile, no Skin row in Information; a typed-in `frm_subaction=skin` URL or `updateSkin` answers "The Appearance page has been removed." (`appearancelib.php`). Login Options and Upload Logo on `sp_specialplay` stay; stored skin values are untouched (the panel renders Atlas on the simplicity skin). `tests/p2/test_no_appearance.php`; sandbox DOM checks on admin Home, admin→client, admin→client→domain and the typed-in URL (client's own login checked by text only); live UNVERIFIED. Crumb alignment: the status dot after the current name (`admin › Clients › mesrob ●`) sat on the text baseline and pushed that name lower than `admin ›` / `Clients ›`; each crumb part is now a centred flex row with a 10px dot (`atlas.css`, `.verb4 .tbl_navigation`). Measured in headless Chrome (all four parts share the same vertical centre, 153.5px) and viewed at 2x; other skins and phone width not checked. Mail Disk Usage (and every quota column drawn by `HtmlLib` `print_quota`-style cells) showed `0.00 (0%) / &#x221E;`: the infinity entity was HTML-escaped a second time; the view string now holds the real ∞ character and an empty unit no longer leaves a double space (`htmllib.php`; `tests/p2/test_quota_text.php`; sandbox Mail Accounts list now reads `0.00 (0%) / ∞`; live UNVERIFIED). The status ribbon (Login IP / Last login cells) is also gone from client and domain Homes (own login or admin opening them); it stays on the admin's own Home only (`atlas-home.js` `buildHome`). Checked by DOM for four URLs and a screenshot of the client's own Home in the sandbox panel; live UNVERIFIED. The "All tools" heading, tool count and filter box are also gone from client and domain Homes (category chips and tool cards stay; the admin's own Home keeps them) (`atlas-home.js`). Checked by DOM in the sandbox panel (no heading/filter on admin→client, chip clicks still filter); live UNVERIFIED. Order of the two top blocks on admin and client pages: breadcrumb (with Switch To Another and the Login-as line) first, the tab strip under it. `atlas.js` `moveTabs()` moves `.div_tab_block` to just after `.verb4` inside the content card (a thin row with a bottom rule; on dashboards it stays a pill under the breadcrumb); the strip is invisible until moved, with a 2.5s CSS fallback if the script never runs, and pages without both blocks are untouched. Checked in the sandbox panel by bounding boxes on five pages and screenshots of client Domains, client Home and the UFW page; File Manager/phpini pages in the sandbox have no visible tab strip so were not seen; phone width, Safari/Firefox and live UNVERIFIED. The top bar no longer carries the `localhost / Home` server/page crumb (`atlas.js` builds brand, search, health, clock and tools only; the `.at-crumb`/`.at-srv` CSS and `setCrumb` are deleted; the page's own breadcrumb is the one under the bar). Checked in the sandbox panel (admin Home 1280px, Action Logs 390px) and `tests/p2/test_atlas.php`; live UNVERIFIED. Admin viewing a client's Home (Administration section): **Disable It / Enable It** and **CP Disable / CP Enable** were POST-form tiles that Atlas dropped (it only kept `<a>` tiles) and that never worked: the legacy form builder printed the array `frm_o_o` (object path) as an empty hidden input, so the POST acted on the logged-in admin and answered "Update failed: CP Disable" while the client stayed unchanged. `HtmlLib::hiddenInputs()` now flattens arrays to `frm_o_o[n][class|nname]` in both POST-form builders (every update/add/delete tile that is a form, not only these); `updateCpDisable` refuses the logged-in/admin account; `atlas-home.js` keeps form tiles as buttons that submit the hidden legacy form (disable tiles ask `confirm()` first); new Atlas icons for those four tiles and for Limit, Change Plan, DNS Template Pool, Resend Welcome Message, Change Owner. Checked in the sandbox panel in headless Chrome as admin on client `bob`: tiles shown with icons, CP Disable -> CP Enable and back, Disable It -> Enable It and back (SQLite status/cpstatus read after each click); `tests/p2/test_form_tiles.php`. Not run: live Ubuntu, a client with real domains (disable also stops their sites through the backend), other form tiles in other pages, Safari/Firefox. Action Logs / HelpDesk / Login Options tiles appear on a client's own Home but not when the admin views it (the Action Logs and HelpDesk lists are the admin's own menu entries; not changed). **Login As** is the last Administration tile when a parent (admin, or a reseller on its own clients) opens a client's Home (`createShowAlist`, right before the Resource title, `a=update&sa=dologin`; not shown on the client's own Home): a POST form, opened in a new tab by `atlas-home.js`, that runs `Lxclient::updateDoLogin` (own `-consumed` session cookies and `frm_consumedlogin=true`, so the client's real Home shows `Login as 'bob'` while the admin tab keeps its own session); `updateDoLogin` now throws for yourself or a reseller logging in as a non-child. Checked in the sandbox panel (new tab = Customer Home as bob, admin tab still admin; `tests/p2/test_form_tiles.php`); a reseller account, a live Ubuntu server and Safari/Firefox (popup handling) are UNVERIFIED. This supersedes the earlier "no Login As tile" note.
Visitor Stats page (`KloxoStats::renderHtml`, `n=web&a=show&sa=stats`) now uses the Atlas elements: its embedded CSS reads the Atlas tokens (`--surface/--ink/--muted/--line/--accent/--btn-primary/--shadow`, light and dark, legacy colours kept as `var()` fallbacks for other skins), full content width instead of the fixed 910px, 14px-radius cards for the four totals (24px numbers) and the chart, pill range selector (active = `--btn-primary`), four table panels with muted uppercase headers, themed chart bars (`.kloxo-stats-bar` fill `--accent`); a short `body.atlas .kloxo-stats` block at the end of `atlas.css` beats the generic link/paragraph/table resets. Checked in the sandbox panel with seeded `stats.sqlite` data in headless Chrome (light and dark, 1440px); `tests/p2/test_atlas.php` source checks and `tests/p2/test_stats.php`. The note under the tables (aggregated by kloxo-stats ... better than Awstats) and the Domain Home **Run Stats** tile (`lib/domain/domainlib.php`; the `run_stats` form/driver code stays but has no entry point) are removed. Phone width, Safari/Firefox, other skins and real traffic on Ubuntu are UNVERIFIED.
Add forms on list pages start collapsed (`HtmlLib::printCollapsedAddForm`, used by both the `createListAddForm` path in `__ac_desc_list` and `printListAddForm`): a `+ Add <thing>` pill button (primary when closed, outlined when open) toggles the form wrapper (`.kloxo-addform-wrap[hidden]`, `aria-expanded`); the form markup is always in the page, only hidden, and the form title is dropped (the button names it); the old per-user `close_add_form` open-by-default switch is no longer read there. Checked in the sandbox panel in headless Chrome on Domains, DNS Templates, Servers and Resource Plans (closed -> open -> closed; Atlas styling checked on Domains and DNS Templates); `tests/p2/test_collapsed_addform.php`. Not checked: submitting an add through the revealed form on every list, other skins, phone width, a list whose add form is the only content (none found). Pages that are themselves the add form (`a=addform`, e.g. Add SSL) are unchanged. `test_server_pages.php` Login As check updated to the new last-tile position (it was left failing by the earlier move).
Client Information form (`clientcorelib.php` `updateform('information')`): **Comments** (`text_comment`, shown to a parent only) is now the last field, after Real Name / Address / City / Country / Telephone / Fax. Checked in the sandbox panel (bottom of the form, above Update) and `tests/p2/test_client_home.php`; live UNVERIFIED.
Times: the panel timezone is **Server > Timezone** (pserver `localhost` `timezone` in panel.sqlite). `KloxoTimezone` (`lib/php/kloxo_timezone.php`) reads it (validated against `timezone_identifiers_list()`, `UTC` when empty/unknown/DB missing) and `include.php` applies it with `date_default_timezone_set` on every request right after the storage layer loads (and in `auto_update()`), so list dates (`lxgettime`) and the server-rendered top-bar clock (`theme/skin/simplicity/default/js/clock.js` ticks from that H:i:s, not the browser zone) both show it. The OS timezone is neither read nor written any more: `pserver__linux::setTimeZone` is a no-op (the server stays UTC; an earlier attempt that followed `/etc/localtime` and wrote `/etc/timezone` was rolled back), and the form help text says so. Stored dates are epoch seconds, so existing rows display in the chosen zone unchanged; logs/cron written by other processes keep their own zone. Checked in the sandbox panel (macOS with system zone Europe/Paris): the Timezone form posted UTC -> America/New_York -> Europe/Paris wrote `pserver.timezone` and the clock read 23:43 -> 18:43 -> 00:43 while UTC was 23:43; the Domains list date 22:13:27 UTC showed 23:13:27 under Paris; plus `tests/p2/test_timezone.php` (temp SQLite). UNVERIFIED: a real Ubuntu server (kloxo-backend long-running process keeps the zone it started with), DST changes, other pages that format dates without `date()`/`getdate()`.
Delete confirmation page (`display.php?frm_action=delete`): the pink double-border box is now an Atlas card (`.div_mmm_warning.kloxo-del-warn`: surface, red left bar, red title, muted notes, bold last line) and the client cascade preview is a matching amber-bar card (`.kloxo-delete-cascade`, no inline colours). The text is shorter and scoped to what is being deleted (`general_delete_scope` in `messagelib.php`: client, domain, subdomain, database, FTP user, mailbox, cron; unknown kinds keep the generic list; the shared-folder note only for client/domain/subdomain); the old `ATTENTION for deletion` wording and the `sudomains` typo are gone. Checked in the sandbox panel on a domain deletion (light; dark uses the same tokens but the screenshot did not switch theme) and `tests/p2/test_delete_warning.php` (source checks). The whole confirmation page (`.div_mmm_inside`) is now a white Atlas card like other pages (it was transparent, so the table sat on the grey page); Confirm / Cancel have an 18px gap above them (`form:has(> input.submitbutton)`); checked in the sandbox panel. Not viewed: the client, database, FTP user, mailbox and cron confirmations, the client cascade preview, other skins, phone width; live UNVERIFIED.
Dialogs: every JavaScript `alert()`, `confirm()` and native form-validation bubble is an Atlas-styled modal (`theme/js/kloxo-dialog.js`, injected style with the Atlas tokens and fallbacks, light/dark, queue, Esc, focus trap, ARIA; loaded before `lxa.js` by `print_include_jscript`, the sign-in pages and the bottom frame). `alert()` is non-blocking. `confirm()` cannot be asynchronous, so it records the user's click/submit/change, cancels it and aborts the handler with a silent throw (so the handler's "no" branch cannot run early), shows the modal, and on the answer replays the same event with the answer remembered (OK -> true; Cancel -> false, so handlers such as Recursive? that still submit with "off" keep working; chains such as UpdateAll's two confirms repeat). Handlers therefore run twice (once aborted, once answered); a confirm with no replayable user event (timer, ajax callback) uses the native box. Danger wording (delete/remove/logout/…) gets a red trash icon, a red button and Cancel focused; other confirms and alerts use the question/info/warning icon. Checked in headless Chrome against the sandbox panel with fixtures: alert, queue of two, onclick/onsubmit/javascript: confirms with OK, Cancel and Esc, a two-confirm chain (yes/yes and yes/no), a Recursive?-style yes/no handler, `required` validation (focus returns to the field), the sign-in page empty submit, and a real list Delete with no selection ("Please select an Entry."); light and dark screenshots; no native dialog opened in any of them; `tests/p2/test_dialog.php` (source checks). Not exercised: the real UFW/Fail2Ban/Update-all/chmod/chown confirms and the Atlas Disable tile on a live server, Safari/Firefox (`window.event`, `requestSubmit`), phone width, screen readers. Debug `alert()` calls left in `lxa.js` (lines 472, 510) and `prompt()` in the bundled ExtJS are untouched.
Content card on pages that carry an empty legacy Home table (IP Address edit and its sibling tabs): the white card (`.div_content`) was dropped for any page containing `.div_home_page`, which is meant for the dashboards; the rule now applies only when `.div_home_right` has tiles (`:has(.div_home_right > *)`, in `atlas.css`), so the IP Address page, tabs and form sit in the card again. Checked in the sandbox panel with a seeded IP row (page now carded) and the admin Home and a client Home (still transparent dashboards, unchanged); other pages with an empty Home table were not individually viewed; live UNVERIFIED.
List icons: the toolbar buttons above lists (File Manager T Hidden / New dir / New file / Copy / Cut / Paste / Trash / Remove / Zip / Refresh, and Delete / Refresh on every list) and the icons inside list rows (status and type column, action columns such as view, DNS, webmail, stats, rename, download, start/stop) are Font Awesome Free SVGs (`theme/fontawesome/svgs/solid/`, CC BY 4.0, listed in `NOTICE`; mapping in `HtmlLib::toolbarFaName`, `rowIconStatus`, `rowIconAction`; unknown actions get a play/circle icon) instead of the black icon-font glyphs. Toolbar items are one aligned row (icon + nowrap label, 16px icon in the muted colour, accent on hover); the inactive **Paste** button is a dimmed `.button.kloxo-tb-off` (it used to be bare text with the icon above it, which broke the alignment). Row icons take Atlas tones (on = green, off = red, dull = grey, exceed = amber, start/stop/restart/enable/disable coloured). Other skins get the same SVGs without the Atlas CSS. Checked in the sandbox panel (File Manager toolbar light and dark at 1280px, the Domains list rows and toolbar); the File Manager file rows (folder, archive, rename, download icons) and the other lists' action icons were not viewed (no files in the sandbox, same code path as the Domains rows), the legacy glyph fallback is only used when an SVG is missing; live UNVERIFIED. `tests/p2/test_toolbar_icons.php`; `test_servers_list_icons.php` now expects the SVG names. Mail Accounts list and the pages of one mail account: the FR / AR cells are on/off switches (green toggle-on / red toggle-off; they used to repeat the arrow and reply glyphs of the Mail Forwards and Auto Responders buttons), the commands have distinct Font Awesome icons (Password key, Limit sliders, Mail Forwards paper-plane, Spam Training graduation-cap, Auto Responders reply, Filter funnel, Configure gear, Webmail envelope; tooltips unchanged), the Spam Training toolbar has Train As Spam / Ham icons (ban / thumbs-up; they were the generic play glyph), the Mail Account page title no longer shows a literal `&#x00bb;` ("Mail Account » name"), its eight tiles have their own Atlas icons, and the dock marks Task (not Home) on every page below one mail account (`scoreItem`: an entry listing that object type matches, the plain "show the parent" Home link never scores for deeper pages). Atlas boot is now fault-isolated (`bootStep` in `atlas.js`): a failing dock/flyout/palette/dialog/chip no longer throws the whole chrome away and shows the old header (Message/Ticket pills, green strip, Status); only a missing top bar falls back to the legacy bar (half-built Atlas parts are removed first), and every failure is written to `html[data-at-error]` and the console. `atlas.js` is also requested a second time when the first request fails (`print_jscript_source($src, true)`). The live page in the report (old header, tabs above the card, raw `{Mail Accounts}` crumb) was NOT reproduced: in the sandbox the same page renders full Atlas, and an injected header failure reproduces the old header but still tidies the crumb and tabs, so on that server the page's script most likely never ran (failed request, or still loading), which the retry now covers; if it still appears, read `document.documentElement.dataset.atError` and the console. Checked in the sandbox panel (client with two mailboxes: list, show, Password, Limit, Mail Forwards, Spam Training, Auto Responders, Filter Configure, Configure; light/dark; injected dock/palette/header failures; first atlas.js request aborted -> retry restores Atlas); `tests/p2/test_mail_account_pages.php`. NOT checked: Webmail link target, saving any of those forms, Spam Training on a real mailbox (the SpamAssassin/bogofilter back end it was written for is gone, so Train As Spam/Ham is probably inert with Rspamd), a live Ubuntu server, Safari/Firefox, phone width.
 Log Manager: an open log file has a **Copy** button beside Refresh (`kloxo_print_llog_content`, `coredisplaylib.php`) that puts the text shown in the log view on the clipboard (`navigator.clipboard`, `execCommand` fallback on plain HTTP; when the log is truncated, only the shown last 50 KB is copied, as the tooltip says); success/failure shows the Status toast and the label flips to Copied for 2s; not printed for an error or a missing/empty log. Checked in headless Chrome against a harness that runs the real function with a stub log object (clipboard content equals the shown text, light, label resets, fallback path with `navigator.clipboard` removed) and `tests/p2/test_llog_copy.php`; a real log on Ubuntu (permissions, backend read), Safari/Firefox and dark mode were not checked.

Panel web server binary (outage 2026-12-05 → 12-08: `kloxo-web` crash-looped with status 203/EXEC for ~3.5 days after needrestart, run by the nightly `apt-daily-upgrade`, restarted it and `/opt/kloxo/init/kloxo-hiawatha` was gone; `/opt/kloxo` is a symlink into the git clone, so an untracked built file there is exposed to git cleanup and to the `upcp` `init/` directory swap; the actual deleter is NOT established). Changes: the real binary is now `/usr/local/lib/kloxo/kloxo-hiawatha` (`KloxoHiawatha`, `lib/php/kloxo_hiawatha.php`, `KLOXO_HIAWATHA_LIB_DIR` overrides; `kloxo-web.service` starts it from there); `install-hiawatha` installs it atomically (`.new` + `mv`), migrates an in-tree binary and its patch stamp without a rebuild, leaves `<root>/init/kloxo-hiawatha` as a compatibility symlink, and always runs `daemon-reload`; `kloxocp upcp` keeps a legacy in-tree binary across the `init/` swap; `install.sh --fresh` removes the new location; `pscript/restart` no longer does `ln -sf /usr/sbin/hiawatha init/kloxo-hiawatha` (dangling link). Verification: `kloxocp upcp` fails and rolls back when the binary is missing or `kloxo-web` is not `active` after the restart and a settle delay (`requirePanelWeb`, `KLOXO_UPCP_REQUIRE_WEB=1` forces it without root, `KLOXO_UPCP_SETTLE`), then restarts the services again after the rollback; `kloxocp doctor` `hiawatha_binary` is a failure when missing and the unit is installed. Watchdog: `activating (auto-restart)` with `NRestarts` ≥ 3 is a crash loop, not a start in progress (restarted, reason names 203/EXEC); a missing binary with an enabled `kloxo-web` starts `install-hiawatha --no-start` detached (`systemd-run --unit=kloxo-hiawatha-repair`, else a detached `sh`), mails `BINARY MISSING`, throttled to once per 15 min (`repair` key in the watchdog state), and logs when it is back. Tests: `tests/p2/test_hiawatha_binary.php` (40 checks, fake systemd/clock/mailer, extracted migration block run in a sandbox), `tests/p3/run-tests.sh` (fake `systemctl`: missing binary, inactive, crash loop, healthy, legacy binary, dangling link), `tests/install/run-tests.sh` (dry-run locations, unit path, `pscript/restart`). NOT verified: a real `install-hiawatha` run on Ubuntu (migration/symlink/daemon-reload), real systemd/`systemd-run`, a live needrestart restart, the watchdog repairing on a real host. `tests/install` (2: install.sh defaults, ufw) and several `tests/p2` files (switchprogram, server_pages, mta_leftover, webcache, login_info, quota_math, …) fail identically with and without this change on the macOS dev machine.

Old green header after a row icon click (Mail Accounts and other lists): `kloxo-busy.js` `run()` POSTs mutating/service icon links with `fetch` and, when the answer is a page rather than a redirect stub, rewrites the document with `document.open/write/close`. That keeps the `window`, so `KloxoBusy`, `KloxoDialog`, `KloxoToast`, `KloxoSitephp`, `AtlasHome` and `AtlasChrome` were still set and each script returned at its "already loaded" guard: no Atlas top bar/dock (legacy Message/Ticket pills and green strip showed), no dialogs, busy modal or toasts on the new page. `run()` now deletes those globals before `document.open()`. Cause inferred from the code and the two screenshots (Atlas card CSS applied, legacy header, raw `{Mail Accounts}` crumb = `atlas.js` never booted); source check in `tests/p2/test_busy_spinner.php`. The same bug made the SECOND icon click on a rewritten page a plain GET (the old page's click handler is gone after `document.open`), which the CSRF check refuses with "Post token not match or using get instead post"; reproduced in headless Chrome with a throw-away page (`kloxo-busy.js` before the fix: click 1 POSTs, click 2 is a GET and shows that error; after the fix: both clicks POST) using a stand-in server, NOT the real panel pages. Cache: `kloxo-busy.js` was printed with a hard-coded `?v=18`, and `print_jscript_source` only appends the file mtime when there is no `?`, so browsers kept the old cached script after `upcp` and the error persisted; the fixed `?v=` is gone (`htmllib.php`, source check in `test_busy_spinner.php`). Which exact icons take the fetch path on a live server and the Atlas header coming back are UNVERIFIED (any link matching `frm_action=update|add|delete` or a service subaction does).

Mail Accounts list AR / FR toggle icons showed "Update failed: Toggle Autorespond (info@…)" although the state flipped: `do_desc_update` (`lib/html/objectactionlib.php`) returned false whenever the update function returned null, and every toggle (`updateToggle_autorespond`, `updateToggle_forward`, `updateToggle_Status`, …) returns null after changing the object itself (saved by `was()`); `__ac_desc_Update` then picked the failure toast. Null/`[]` is now success, only an explicit `false` fails. `tests/p2/test_autoresponder_form.php` (real `Mailaccount`; the new checks fail on the old code, 13 checks pass now); full `tests/p2` run shows only the pre-existing failures. This is a generic path, so other null-returning updates now report success instead of failure; none audited one by one. NOT verified on a live server. Observed in the code, not changed: nothing reads `autorespond_status` to build an Exim auto-reply (the `sync_autorespond` subaction has no handler in `mailaccount__exim`), so the AR switch only stores the flag.

List-row icon popover: hovering (or focusing) a small icon in a list row (`td.collist a.insidelist`: status, type, DNS, stats, webmail, rename, download, …) shows its action name at once in an Atlas tooltip above the icon (`atlas.js` `initTips`, `.at-tip` in `atlas.css`; flips below at the top edge; light/dark). The native `title` (slow, tiny hit area) is moved to `data-at-tip` so it does not show twice; an icon with an empty title gets a name built from its link (`sa=`/`c=`/`a=`, e.g. `Check dns`). Checked in headless Chrome on a throw-away page with the real `atlas.js`/`atlas.css` (synthetic mouseover/mouseout: text, 8px above the icon, hides on mouseout, fallback name, screenshot) and `tests/p2/test_atlas.php` (source check); NOT checked on the real list pages, with a real mouse, in dark mode, Safari/Firefox, or on touch (no hover). The wording of each name is whatever the row already carried as its title (the action's help text), not rewritten.

SSH Terminal repair (`driver/pserver/sshclientlib.php`; the report said only "repair ssh terminal", so these are defects found by reading the code and running it, not a reproduced live symptom): (1) the command ran in a fresh `bash -lc` every time, so `cd` did nothing; `runTerminal` now reports the final directory (fd 3, `eval` of the command, remembered in the admin session, shown in the prompt as `root@host /etc#`, `~` for `/root`, `#` only for root) and `clear`/`reset` empties the screen; (2) when kloxo-backend did not answer, the command silently ran in-process as the panel user (`lxlabs`, home `/home/kloxo`) while the prompt said root, which looks like permission denied everywhere: the backend call now passes no-local-fallback and the page says `kloxo-backend (root) did not answer: ... nothing was run` with `systemctl status kloxo-backend`; (3) the session history could grow to 40 x 64 KB and is rewritten on every page of that login: now at most 30 entries, 16 KB per output, about 128 KB total. Still admin-only, 15 s limit, no interactive programs (stdin closed). `tests/p2/test_sshterminal.php` (17 checks, in-process path) and the existing SSH checks in `test_server_pages.php`. NOT verified: the real kloxo-backend round trip and the live page on Ubuntu (the failure on the server is still unknown), Atlas look of the black terminal, long-running commands.

Sign-in page is the Atlas card only (`httpdocs/login/{index,inc,inc2}.php`): the old login form kept coming back because `setDefaultPages` (run by cleanup/upcp) and `pscript/restart` (`/script/restart`, also run by set-kloxo-php, make-slave/master and the "panel not accessible" advice) copied `file/pages/default_index.php` + `login_inc.php` + `login_inc2.php` over the shipped login files; that is the generic Kloxo-MR page with no Atlas CSS/JS. Those copies are gone, `file/pages/login_inc.php`, `login_inc2.php` and `theme/css/admin_login.css` are deleted (`default_index.php` stays for the default/cp/webmail/disable site pages), and the login page no longer loads `common.css`/`admin_login.css`, the inline legacy skin or the random `theme/background` image; Forgot Password text says Vahanak. A host that already has the old login recovers on the next `kloxocp upcp`/`install.sh` (tree is restored from git). `tests/p2/test_login_atlas_only.php` (21 checks: sources, no template writers, one form per rendered page, no legacy CSS; renders the real page in a child php-cli). Checked in the Cursor browser against `php -S` on `httpdocs` (sign-in, `login_error` toast, Forgot Password: same Atlas card as before). NOT verified: a live Ubuntu host after `/script/restart` or cleanup, Hiawatha serving it, dark mode, phone width. Security tests that read the deleted template now read `login/inc.php` only. Stale login CSS: a live Forgot Password page showed the OLD Atlas login (blue cube icon, saturated blue button) with the new markup, because `login/index.php`/`inc2.php` linked `/theme/css/atlas*.css` and the JS without a version and Hiawatha serves css/js with a 1 week Expires (`static_file`); they now append `?v=<mtime>` (`$loginAsset`, as `print_css_source` does for panel pages; the login HTML is no-store, so the first load after `upcp` fetches the new files). Cause inferred from the screenshot matching `atlas-login.css` at commit 9edbc85 (cube `::before`, `--accent` button); not reproduced on the live host. Test checks every theme css/js URL on both rendered pages carries `?v=<digits>`.

Generate Password box (the button on every password form; `generatePass` in `lxa.js`, `password_showbox` in `divpop.js`, `.kpw*` in `atlas.css`): the modal is now titled **Generated Password** (muted "Press Esc to close" beside it), shows the password in a large mono card (digits in the accent colour, capitals bold), a 4-segment strength meter with a label and bit estimate, **Copy** (Clipboard API, `execCommand` fallback on plain HTTP; the label flips to Copied, or to Press Ctrl+C with the text selected when both fail; clicking the password copies too) and **Regenerate** (refills both password fields). The generator now uses `crypto.getRandomValues` with rejection sampling, 16 letters/digits with at least one upper, lower and digit (it was `Math.random`, 11 characters because of an off-by-one loop). The card is built from DOM nodes, no `innerHTML`. Checked in the sandbox panel in the Cursor browser (light and dark: open, Regenerate changes the text and both fields, Copy success path with a stubbed clipboard, fallback path with the real one) and `tests/p2/test_password_box.php` (12 checks, runs the real generator under node when present); not checked: Safari/Firefox, a real clipboard write on HTTPS, phone width, other skins (plain box without the card styling), screen readers.

Clients list CPS column: the shield icon turns red (`kloxo-ri-off`, `rowIconStatus` in `htmllib.php`) when the client's control-panel login is disabled (`cpstatus` off); enabled keeps the neutral shield. Checked by `tests/p2/test_toolbar_icons.php` (icon name and tone only); not viewed in a browser, so the red colour on a real row is UNVERIFIED (it reuses the same class as the red S column icon).

Password form (own Password page and the forced Change Password modal, `lxclient.php` `updateform('password')`) has **Update only**: the Updateall button and its "Click Here to Update all objects" line are gone (it would have set one password on every object in the Switch To Another list). Other forms keep Updateall. Checked against a sandbox panel over HTTP (first-login page and the `updateform&frm_subaction=password` page: no `updateall` text, one Update button) and `tests/p2/test_password_form_update_only.php`; not looked at in a browser, live UNVERIFIED.
Updateall is gone from every form (not only Password): `coredisplaylib.php` no longer builds the `updateall` button (the `__v_updateall_button` entries in the form lists are inert) and the Update handler no longer honours `frm_change=updateall` (it looped one form over every object in Switch To Another; a hand-made request is now a plain update). Checked in a sandbox panel over HTTP on 81 admin `updateform` pages from Home (old code: 135 `updateall` mentions, new: 0; the DNS Template Pool page itself needs a client and was not opened) and `tests/p2/test_no_updateall.php`; the ajax `frm_change` JS in `htmllib.php` is untouched and unreachable; live UNVERIFIED.
Administration > All Mail Accounts: every address except `postmaster@` can now be ticked and deleted (all rows were disabled: `all_mailaccount::isSelect()` returned false). Delete cannot act on the read-only `all_mailaccount` rows, so `kloxo_delete_all_mailaccounts` (`lxlib.php`, admin only, validates names, refuses `postmaster@`) loads each address as a real Mailaccount, takes its mmail parent and deletes through `do_desc_delete`/`kloxo_finish_list_delete` like the per-domain list; the confirmation says the mailbox and its messages are deleted. Checked in a sandbox panel in the browser (postmaster@ box disabled, info@/sales@ enabled; Delete -> confirm -> both rows gone from `panel.sqlite`, postmaster@ kept, success toast) and `tests/p2/test_all_mailaccount_select.php` (source checks). NOT verified: that `Mailaccount__Exim::dbactionDelete` / `kloxo-mail mailbox:del` actually ran (no kloxo-backend in the sandbox, same as the per-domain path), client-owned domains, other All ... lists (still not selectable).
List checkboxes are vertically aligned: the header select-all box had a 4px right margin and a padding-less centred cell, so it sat 2px left of the row boxes; `atlas.css` now gives it margin 0 and centres the row cell (`td.collist:has(> input.ch1)`). Measured in the sandbox All Mail Accounts page (header and three rows all at x=34, 15x15); not screenshotted (the forced password modal covered the page), other skins and phone width not checked; `tests/p2/test_all_mailaccount_select.php`.

Next: remaining P2 runtime, Debian packaging, or P4 exim UI. See briefing
section 7.

## Commands
```
# Version bump on every commit (once per clone):
#   cp .githooks/pre-commit .git/hooks/pre-commit && chmod +x .git/hooks/pre-commit
# Opt out: SKIP_VERSION_BUMP=1 git commit ...
php tools/bump-version                # bump 10.1-YYYYMMDDNN + sync copies now
php tools/bump-version --print        # show current (kloxo/bin/kloxoversion)
php -l <file>                         # lint with PHP 8.3
bash tests/tls/run-tests.sh           # generate-tls-keys checks (php-cli + openssl; safe locally)
php kloxo/bin/install/generate-tls-keys --help
bash tests/remote/run-tests.sh        # C1 auth-before-unserialize checks (php-cli only)
bash tests/security/run-tests.sh      # P0.4/P0.5 source invariants (php-cli only)
bash tests/p1/run-tests.sh            # P1 stack-shrink source invariants (php-cli only)
bash tests/p2/run-tests.sh            # P2 first-party PHP 8 parse + autoload + UFW (php-cli only)
php tests/p2/test_mariadb.php         # Add Database MariaDB SQL (no live server)
php tests/p2/test_domain_sync_unserialize.php # Add Domain LxaClass sync allow-list
php tests/p2/test_domain_fast_add.php # Add Domain fast redirect + domain-sync drop
php tests/p2/test_dropped_jobs_kick.php # drop-queue kick pending/busy/single-flight (OOM guard)
php tests/p2/test_domain_home.php # Domain Home tiles with missing client priv / web fields
php tests/p2/test_domain_home_timeline.php # before/during/after blank-tile security-wave timeline
php tests/p2/test_busy_spinner.php # busy modal + Add Client/Domain stub redirects
php tests/p2/test_atlas.php # Atlas skin assets, scoping, wiring, JS syntax (no browser)
php tests/p2/test_metrics.php # Atlas Home counters from a fixture /proc (no live server)
php tests/p2/test_crash_guards.php # Domain Home OOM / FPM / frame-reload crash guards
php tests/p2/test_backup.php          # admin/client Backup Now / Restore argv + dump (no live server)
php tests/p2/test_sitepreview.php     # DNSless Preview parse/ACL/rewrite/Host fetch (no live panel)
php tests/p2/test_disable_policy.php  # Disable Policy percentage / warn / disable (no live collectquota)
php tests/p2/test_auxiliary.php       # Auxiliary Login class, hash, delete/pserver flags (no live login)
php tests/p2/test_sshauthorizedkey.php # SSH Authorized Keys ~/.ssh/authorized_keys parse/add/delete
php tests/p2/test_ssl.php             # domain SSL install + Let's Encrypt redirects (fake certbot)
php tests/p2/test_cron_php.php        # subdomain/domain cron pins to Web Features PHP Selected
php tests/p2/test_stats.php           # visitor stats aggregator + dashboard HTML (fake logs)
bash tests/p3/run-tests.sh            # P3 kloxocp CLI + snapshot/rollback (php-cli only)
bash tests/install/run-tests.sh       # Ubuntu schema + Hiawatha installer invariants (php-cli only)
php kloxo/bin/install/init-panel-db --help
php kloxo/bin/install/init-slave --help
php kloxo/bin/install/install-knot --help
php kloxo/bin/install/install-apache --help
php kloxo/bin/install/install-webfront --help
bash kloxo/bin/install/install-hiawatha --help
php kloxo/bin/install/install-webcache --help
php kloxo/bin/install/install-fail2ban --help
bash tests/mail/run-tests.sh          # mail checks (needs MariaDB root socket; disposable machine only)
python3 tests/mail/e2e.py             # 25 live mail checks (needs running Exim/Dovecot/Rspamd; see tests/mail/README.md)
php kloxo/bin/mail/kloxo-mail help
php kloxo/bin/kloxocp help            # status, doctor, upcp/update, snapshot, rollback
php kloxo/bin/storage/kloxo-migrate   # panel.sqlite + stats.sqlite PRAGMA user_version
php kloxo/bin/storage/kloxo-regen     # render Hiawatha config, validate, rename
php kloxo/bin/storage/kloxo-stats     # incremental access-log aggregator
php kloxo/bin/storage/kloxo-backup-sqlite  # VACUUM INTO, keep 7
```

## Hard rules
- Never weaken the security defaults in `docs/MAIL_DESIGN.md` section 3 or `docs/AUDIT_REPORT.md`.
- Do not mass-rename `lx*` identifiers, DB columns or the `lxlabs` service account.
- Keep AGPLv3 notices and `NOTICE`; no secrets or private keys in the repo.
- New code: PHP 8.3, `declare(strict_types=1)`, prepared statements, no shell strings, validated input, tests.
- Service config changes: render, validate with the service's own checker, atomic install, roll back on failure.
- Say exactly what you tested and what you did not. Update `docs/` as you go.
