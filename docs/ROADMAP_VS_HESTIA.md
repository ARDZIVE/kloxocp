# Roadmap: closing the gap with HestiaCP

Purpose: a prioritised list of what Vahanak (Kloxo CP) still needs before it can be offered as a
peer of HestiaCP. It complements `HANDOFF_BRIEFING.md` section 7 (the source of truth for the work
plan); it does not replace it.

Caveats:
- The HestiaCP side is from general knowledge, not re-checked against its current release.
- The Vahanak side is from this repository (`AGENTS.md`, the briefing, a quick source check on
  2026-12-10). Almost everything in the panel is "UNVERIFIED on a real Ubuntu server": tests use fake
  `systemctl`, `nginx`, `exim`, `ufw`, etc. on a macOS dev machine.
- "Done" below means "code exists and passes its fake-binary tests", not "works on a live server".

## Where Hestia is ahead

| Area | Hestia | Vahanak today |
| --- | --- | --- |
| Track record | Large installed base, years of bug reports, security audits, forum, docs | No public install base; no real-VM run of the full install |
| Attack surface | Bash `v-*` commands run as root + small PHP UI | Legacy PHP 5-era object model, serialized objects (about 31 untrusted `unserialize` sites left), 787 shell call sites, 55 `eval()` (briefing section 4), custom C daemon |
| Packaging / updates | Signed apt repo; `apt upgrade` | Git clone + hard reset; `kloxocp upcp` has snapshot + auto-rollback, but no signed packages, no `debian/` |
| TLS certificates | Let's Encrypt incl. wildcard, auto-renew, per-domain on/off in UI | `KloxoSsl` (certbot/acme.sh) and a renewal cron script exist; no real run, no wildcard/DNS-01 |
| Backups | Local, FTP, SFTP, S3-compatible; scheduled; restore per user | Local + FTP; schedule exists; no SFTP/S3; restore verified only with fake mysqldump |
| Automation | Full CLI and REST API with access keys | `kloxocp` operator CLI; only a legacy `webcommand` endpoint (add client) with a shared key |
| Login security | 2FA (TOTP), API access keys, per-user IP allow-list | Argon2id + forced password change + Fail2Ban; no 2FA |
| App installers | One-click WordPress etc. | Click Install: JSON manifests, pinned checksums, JSON registry; install, remove, backup, restore, upgrade, clone. The old Easy Installer stays disabled (C5). Live Ubuntu UNVERIFIED |
| Multi-PHP | Per-domain PHP versions, tested | Done in code (Sury repo, per-domain FPM pools); live install UNVERIFIED |
| CI | Automated builds/tests on real distros | Only php-cli tests on a dev machine; no CI, no VM matrix |

## Where Vahanak is ahead (keep and protect)

Reseller / client / domain hierarchy; Atlas UI; recovery console (works with MariaDB and web server
down); watchdog; SQLite panel database independent of MariaDB; Rspamd + Argon2id mail design with
generated-config rollback; Switch Program (Nginx/Apache, BIND/Knot, Exim/Postfix); UFW and Fail2Ban
managers; Visitor Stats from SQLite.

## Priorities

Order matters: do not spend time on features while an earlier step is open.

### Step 1: a real test server (blocks everything)
Everything depends on running the product. Needs a fresh Ubuntu 24.04 VM (and later 26.04) with root
and a domain with controllable DNS (briefing section 9, item 3).
- Run `get`/`install.sh` end to end, then log in, add client, add domain, add mailbox, send/receive
  mail, switch each Switch Program option once. Write every failure into an issue list.
- Re-run the mail tests on Ubuntu (briefing section 5).
- Exit criterion: a fresh VM installs with no manual fixes and the basic hosting flow works.

### Step 2: security blockers for a public server
The briefing says do not expose the legacy PHP publicly.
- Replace the remaining untrusted `unserialize` sites (about 31, plus `process_in_master` /
  `remote_main`) with JSON or an allow-list.
- Replace "daemon runs PHP on received data" with an allow-listed agent (P0.5 long term); turn on
  `verify_client` for slave TLS.
- Audit the highest-risk shell/`eval`/`extract` call sites; convert to argument arrays.
- Re-run the audit (`AUDIT_REPORT.md`) after each batch; get one independent review before a public
  release.
- Add 2FA (TOTP) for admin and clients, and an IP allow-list option per account.

### Step 3: Let's Encrypt that just works
- Verify `KloxoSsl` + renewal cron on a real domain (HTTP-01), including renewal and reload.
- Per-domain "auto SSL" toggle, automatic issue on Add Domain, expiry warning in the panel and in
  watchdog mail.
- Optional later: wildcard via DNS-01 using the Knot/BIND zone generator.

### Step 4: backups people can trust
- Add SFTP and S3-compatible targets (argument-array `rclone` or equivalent), keep the existing
  FTP path.
- Retention per target, and a verify step (list/extract test) after upload.
- Restore test on a real server: files, databases, mail, DNS, certificates.
- Update snapshots stay panel-code only. Do not put `panel.sqlite`, `etc/conf`, sites, mail, DNS, FTP, or customer databases in the update snapshot.

### Step 5: packaging and update channel
- `debian/` packaging and a private signed apt repo (briefing P3 item 3, first suggested prompt).
- `kloxocp update`: pre-flight, snapshot, apt, migrate, validate, health check, auto-rollback.
- Keep `install.sh` for first install; make it call apt instead of cloning git.

### Step 6: automation and API
- A small versioned REST/CLI layer over the existing object model: users, domains, mailboxes,
  databases, certificates; per-key scopes, rate limits, audit log. Do not extend the legacy
  `webcommand` endpoint.
- Document it in `docs/`.

### Step 7: CI
- GitHub Actions (or equivalent): `php -l`, the `tests/*` suites, shellcheck.
- Weekly VM job: fresh install, update from N-1, forced failure and rollback, on 24.04 and 26.04.

### Step 8: convenience features
- Click Install is in the tree: JSON manifests with a pinned https URL and SHA-256, a JSON registry
  (`etc/conf/apps-installed.json`), and file work as the site user. Remove, backup, restore, upgrade
  and clone are implemented; a weekly job reports newer upstream versions for review and does not
  change the pins. The old Easy Installer stays disabled (C5). Live install on Ubuntu is UNVERIFIED.
  See `docs/CLICK_INSTALL.md`.
- Webmail, DNS clustering, extra FTP/SFTP options as demand shows.

## Definition of "peer of Hestia"

1. Fresh install on Ubuntu 24.04 and 26.04 passes in CI.
2. Update and rollback pass in CI from the two previous versions.
3. No open P0 or P1 audit item; one external review done.
4. Automatic Let's Encrypt, remote backups with a tested restore, 2FA, API.
5. Signed packages.
