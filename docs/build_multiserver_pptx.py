#!/usr/bin/env python3
"""Generate Kloxo CP multi-server / slave infrastructure presentation (.pptx)."""
from __future__ import annotations

from pathlib import Path

from pptx import Presentation
from pptx.dml.color import RGBColor
from pptx.enum.text import PP_ALIGN, MSO_ANCHOR
from pptx.util import Inches, Pt

OUT = Path(__file__).resolve().parent / "Kloxo-CP-Multi-Server-Infrastructure.pptx"

ACCENT = RGBColor(0x4F, 0x46, 0xE5)  # indigo
INK = RGBColor(0x1E, 0x1E, 0x2E)
MUTED = RGBColor(0x64, 0x74, 0x8B)
WARN = RGBColor(0xB4, 0x53, 0x09)


def set_body(tf, lines: list[str], *, size: int = 16, bullet: bool = True) -> None:
    tf.clear()
    for i, line in enumerate(lines):
        if i == 0:
            p = tf.paragraphs[0]
        else:
            p = tf.add_paragraph()
        p.text = line
        p.font.size = Pt(size)
        p.font.color.rgb = INK
        p.level = 0
        if bullet and line.strip() and not line.startswith("  "):
            p.level = 0
        elif line.startswith("  "):
            p.text = line.strip()
            p.level = 1
            p.font.size = Pt(size - 1)


def add_title(slide, title: str, subtitle: str = "") -> None:
    slide.shapes.title.text = title
    slide.shapes.title.text_frame.paragraphs[0].font.color.rgb = INK
    slide.shapes.title.text_frame.paragraphs[0].font.size = Pt(32)
    if subtitle and len(slide.placeholders) > 1:
        ph = slide.placeholders[1]
        ph.text = subtitle
        ph.text_frame.paragraphs[0].font.size = Pt(18)
        ph.text_frame.paragraphs[0].font.color.rgb = MUTED


def add_content_slide(prs: Presentation, title: str, lines: list[str], subtitle: str = "") -> None:
    layout = prs.slide_layouts[1]
    slide = prs.slides.add_slide(layout)
    add_title(slide, title, subtitle)
    body = slide.placeholders[1].text_frame
    body.word_wrap = True
    set_body(body, lines)


def add_section(prs: Presentation, title: str) -> None:
    layout = prs.slide_layouts[5] if len(prs.slide_layouts) > 5 else prs.slide_layouts[0]
    slide = prs.slides.add_slide(layout)
    if slide.shapes.title:
        slide.shapes.title.text = title
        slide.shapes.title.text_frame.paragraphs[0].font.color.rgb = ACCENT
        slide.shapes.title.text_frame.paragraphs[0].font.size = Pt(36)


def main() -> None:
    prs = Presentation()
    prs.slide_width = Inches(13.333)
    prs.slide_height = Inches(7.5)

    # Title
    slide = prs.slides.add_slide(prs.slide_layouts[0])
    add_title(
        slide,
        "Kloxo CP (Vahanak)\nMulti-server & slave infrastructure",
        "Roles, scenarios, setup, expansion, replacement — operator guide\n"
        "Sources: install.sh, pserver drivers, HANDOFF_BRIEFING.md (Jan 2027)",
    )

    add_content_slide(
        prs,
        "Important notices",
        [
            "Kloxo CP release candidate — not marketed as production-ready until you validate on your hosts.",
            "Multi-server (master + slave) is required in product design; live two-machine add-server is UNVERIFIED in project QA.",
            "This deck describes intended architecture and operator steps from code + docs — test on staging first.",
            "Panel state lives in SQLite: /var/lib/kloxo/panel.sqlite (independent of customer MariaDB).",
            "kloxocp snapshot/rollback covers panel codebase only — not panel.sqlite, sites, mail, or customer DBs.",
        ],
    )

    add_section(prs, "1 — Concepts")

    add_content_slide(
        prs,
        "Master vs slave",
        [
            "Master (full install): panel UI (Hiawatha 7777/7778), panel PHP, kloxo-backend on loopback, panel SQLite.",
            "Slave (install.sh --slave): no panel UI on 7777; kloxo-backend listens TLS on TCP 7779 (all interfaces).",
            "Master controls slaves via remote RPC (port 7779, TLS 1.2+, slave password in etc/conf/slave-db.db).",
            "Plaintext backend port 7776 remains localhost-only on both master and slave.",
            "Every install still has a logical server row localhost on the master (seeded by init-panel-db).",
        ],
    )

    add_content_slide(
        prs,
        "Four server roles (per physical host)",
        [
            "Internal names in the panel database — map to services as follows:",
            "  web — Nginx or Apache + PHP-FPM, site homes under /home/<user>/",
            "  dns — BIND 9 or Knot DNS, zones under /var/lib/knot or BIND paths",
            "  mmail — Exim/Postfix + Dovecot + Rspamd, maildirs under /var/vmail",
            "  mysqldb — MariaDB customer databases (panel DB is SQLite on master)",
            "When a slave is added, all four psrole_a records are created on that host (comma_psrole_a list).",
            "Assignment is per account: websyncserver, mmailsyncserver, dnssyncserver_list, mysqldbsyncserver.",
        ],
    )

    add_content_slide(
        prs,
        "Network & security prerequisites",
        [
            "Slave host OS: Ubuntu 24.04 LTS or Ubuntu 26.x; ~2 GB RAM, 10 GB disk (install.sh checks).",
            "Master → slave: TCP 7779 must reach the slave (UFW / cloud SG). Restrict source to master IP.",
            "Slave password: chosen at slave install (--slave-password=), min 8 chars; same value entered in panel Add Server.",
            "Use resolvable hostname or IPv4 for slave nname (validated in pserver::add).",
            "Keep master and slaves on the same Kloxo CP version (kloxocp upcp on each host after updates).",
        ],
        subtitle="Firewall: allow 7779 on slave from master only",
    )

    add_section(prs, "2 — Architecture scenarios")

    add_content_slide(
        prs,
        "Scenario A — Single server (default)",
        [
            "One full install; localhost holds all roles: web, mmail, dns, mysqldb.",
            "All resellers/clients use syncserver = localhost for web/mail/DNS/DB.",
            "check_if_many_server() is false — wholesale reseller UI is hidden (needs 2+ pserver rows).",
            "Good for: single box, staging, small hosting.",
            "Expansion path: add slave(s) later without reinstalling panel (see section 4).",
        ],
    )

    add_content_slide(
        prs,
        "Scenario B — Master + one full slave",
        [
            "Master: panel + optionally still localhost services for legacy accounts.",
            "Slave: install.sh --slave — full backend stack enabled on the slave host.",
            "New wholesale/reseller accounts can use server pools to place customers on the slave.",
            "Typical pattern: master = panel only over time; slave = all new hosting.",
            "Each role can still point to the same slave hostname for a given client.",
        ],
    )

    add_content_slide(
        prs,
        "Scenario C — Role split across multiple slaves",
        [
            "Slave WEB: websyncserver = web01.example.net",
            "Slave MAIL: mmailsyncserver = mail01.example.net",
            "Slave DNS: dnssyncserver_list includes dns01.example.net",
            "Slave DB: mysqldbsyncserver = db01.example.net",
            "Each slave still registers all four roles in the panel; you choose usage via sync fields.",
            "Reseller listpriv pools (webpserver, mmailpserver, dnspserver, mysqldbpserver) limit which servers they may assign.",
        ],
    )

    add_content_slide(
        prs,
        "Scenario D — Wholesale reseller tree",
        [
            "Requires check_if_many_server() true (2+ servers in pserver table).",
            "Admin can create wholesale accounts; wholesale can create sub-resellers and customers.",
            "Wholesale/multi-server: assign web/mail/DNS/MySQL server in add-client wizards (sync server pick lists).",
            "Regular reseller: customers only — cannot create sub-resellers.",
            "Isolation: resellers see only their descendant clients/domains (parent_clname tree).",
        ],
    )

    add_content_slide(
        prs,
        "Scenario E — Master panel + N slaves (scale-out)",
        [
            "One admin panel; many slaves registered under Server → Servers.",
            "Distribute clients by resource plan + listpriv server pools + per-client sync servers.",
            "Watchdog (kloxo-watchdog) runs on slaves — restarts failed units locally.",
            "update_all_slave / upcp: upgrade panel code; plan maintenance per host.",
            "Recovery console (7777/recovery) exists on full masters, not as UI on pure slaves.",
        ],
    )

    add_section(prs, "3 — New slave setup (greenfield)")

    add_content_slide(
        prs,
        "Step 1 — Prepare the slave VM",
        [
            "Fresh Ubuntu 24.04 or 26.x; no other control panel.",
            "Set hostname FQDN (used for TLS peer hints and mail/DNS identity where applicable).",
            "Ensure correct time (NTP) — TLS and mail depend on it.",
            "Plan disk: mail (/var/vmail), homes (/home), MariaDB data, DNS zones.",
        ],
    )

    add_content_slide(
        prs,
        "Step 2 — Slave install command",
        [
            "Choose a strong slave password (store in your password manager):",
            "curl -fsSL -H 'Cache-Control: no-cache' \\",
            '  "https://raw.githubusercontent.com/ARDZIVE/kloxocp/main/get?$(date +%s)" \\',
            "  | sudo bash -s -- --slave --slave-password='YOUR_SECRET'",
            "Install writes etc/conf/slave-db.db, enables stack, kloxo-backend, watchdog.",
            "End of install prints: IP/hostname + password for master registration.",
            "Log: /var/log/kloxo-install.log",
        ],
    )

    add_content_slide(
        prs,
        "Step 3 — Firewall on slave",
        [
            "Allow inbound TCP 7779 from the master public/management IP only.",
            "Example (UFW): ufw allow from <MASTER_IP> to any port 7779 proto tcp",
            "Do not expose 7779 to the entire internet without additional controls.",
            "7777/7778 are not used on a pure slave install.",
        ],
    )

    add_content_slide(
        prs,
        "Step 4 — Register slave on master (admin)",
        [
            "Log in as admin → Server → Servers (list add form on the page).",
            "Fields: IP or hostname (nname) + Password (ps_password) = slave install secret.",
            "Panel validates password length ≥ 8, connects via TLS:7779, runs findOsDetails.",
            "On success: server row created; roles web, mmail, dns, mysqldb attached; drivers synced to slave.",
            "Failure message example: Cannot reach server [host] on port 7779.",
        ],
    )

    add_content_slide(
        prs,
        "Step 5 — Make servers usable for accounts",
        [
            "Admin / wholesale Add Client: include new slave in listpriv server pools if restricted.",
            "Set default sync servers (web/mail/DNS/MySQL) on the client or resource plan.",
            "Add Client wizard (multi-server): pick Web Server, Mail Server, Mysql Server, Dns Servers.",
            "Add domains/mail/DB — backend runs on the client's syncserver via rl_exec_get.",
            "Run Switch Program / fix paths on the slave if drivers differ from master localhost.",
        ],
    )

    add_section(prs, "4 — Expand live master (existing resellers & clients)")

    add_content_slide(
        prs,
        "Expansion strategy (no forced migration)",
        [
            "Existing accounts keep websyncserver / mmailsyncserver / etc. until you change them.",
            "Adding a slave does not move data automatically — localhost remains authoritative for old tenants.",
            "Phase 1: Install + register slave; verify 7779 and Services on slave via master panel.",
            "Phase 2: Update resource plans & wholesale pools so new subs can use the slave.",
            "Phase 3: New clients/domains default to slave; existing stay on localhost until migrated.",
        ],
    )

    add_content_slide(
        prs,
        "Before changing a live client's sync server",
        [
            "Schedule maintenance — site/mail/DNS/DB downtime during cutover.",
            "Backup: panel Backup Now / mysqldump / rsync /var/vmail and /home/<user> from source host.",
            "Copy data to target slave BEFORE switching syncserver in the panel.",
            "Update client: Information / server privileges / sync server fields to the new slave nname.",
            "Trigger repairs from master (as admin): /script/fixweb, /script/fixdns, kloxo-mail apply on affected accounts.",
            "Verify: site HTTP/S, MX, mailbox login, DB connectivity, Visitor Stats.",
            "Project note: end-to-end live migration scripts are not shipped — plan manual rsync + panel updates.",
        ],
    )

    add_content_slide(
        prs,
        "Data to copy per role (manual migration)",
        [
            "Web: /home/<unixuser>/ (and SSL material under /home/kloxo/ssl referenced by domains).",
            "Mail: /var/vmail/<domain>/… — ownership vmail:vmail after copy.",
            "DNS: zone files on the DNS driver path (BIND or Knot); run Manage DNS → Rebuild on new server if rebuilding from panel DB.",
            "MariaDB: mysqldump per database; restore on target mysqldb slave; match panel mysqldb user passwords.",
            "Panel SQLite stays on master only — do not copy panel.sqlite to slaves for multi-server.",
        ],
    )

    add_content_slide(
        prs,
        "Resellers during expansion",
        [
            "Regular resellers: only Customers — server list comes from parent pools.",
            "Wholesale: edit Limit / listpriv to add new slave to webpserver, mmailpserver, dnspserver, mysqldbpserver lists.",
            "Reseller All Clients still shows only their subtree — not other resellers' tenants.",
            "Login As + change sync servers: only admin/parent accounts should perform migrations.",
        ],
    )

    add_section(prs, "5 — Detach, replace, or remove a slave")

    add_content_slide(
        prs,
        "Replace slave with a new host (B → B2)",
        [
            "1. Install B2 with --slave (new password or reuse policy per your security rules).",
            "2. For every client still using B: migrate data (previous slide) to B2.",
            "3. Update syncserver fields from B to B2 in the panel for each affected object.",
            "4. Run fixweb / fixdns / mail apply; validate production traffic on B2.",
            "5. Remove B from pools; decommission B hardware after soak period.",
        ],
    )

    add_content_slide(
        prs,
        "Force Delete Server (panel operation)",
        [
            "Admin → Force Delete Server (red tool) or server property — removes pserver row from panel SQLite.",
            "Help text: Force delete Server just removes the server from Kloxo CP's database.",
            "Does NOT delete files on the old host, does NOT migrate accounts, does NOT power off the machine.",
            "localhost cannot be selected for force delete.",
            "Use only after no client/domain/mail/DB rows reference that syncserver — or you accept orphans.",
        ],
    )

    add_content_slide(
        prs,
        "Detach a failed slave safely",
        [
            "If slave is dead: stop assigning new accounts; migrate survivors to localhost or another slave.",
            "Search panel DB / UI for syncserver = dead host (clients, domains, mail, mysqldb tables).",
            "After migration, Force Delete Server entry for the dead host.",
            "Clean up DNS A records / firewall rules pointing at the old IP.",
            "Install replacement slave with a NEW password; re-register — do not rely on orphan rows.",
        ],
    )

    add_content_slide(
        prs,
        "Slave password rotation",
        [
            "On slave: re-run init-slave with new password (see bin/install/init-slave) or edit via documented ops procedure.",
            "Update stored password on master: remote server password form (non-localhost pserver).",
            "Test rl_exec / Component Info on that server before bulk jobs.",
        ],
    )

    add_section(prs, "6 — Master server replacement")

    add_content_slide(
        prs,
        "When the master must be replaced",
        [
            "Master holds: panel.sqlite, Hiawatha, program tree (/usr/local/kloxo or install root), admin keys.",
            "If all hosting still on localhost on the OLD box: replacement = full server migration (panel + all data).",
            "If hosting on slaves: new master can be panel-only IF panel.sqlite + paths restored and slaves still reachable.",
            "No automated master-migration wizard in Kloxo CP — treat as DR project.",
        ],
    )

    add_content_slide(
        prs,
        "Master replacement — recommended backup set",
        [
            "/var/lib/kloxo/panel.sqlite (+ WAL/SHM if present)",
            "/var/lib/kloxo/stats.sqlite",
            "Program root: etc/, especially etc/conf/, kloxo.pass, TLS keys for backend",
            "/root/kloxo-admin-password, /root/kloxo-recovery-password",
            "If localhost still serves sites: full /home, /var/vmail, MariaDB dumps, DNS zone backups",
            "Record every slave hostname, slave password, and 7779 firewall rules",
        ],
    )

    add_content_slide(
        prs,
        "Master replacement — procedure outline",
        [
            "1. Freeze panel changes; notify customers if localhost carries production.",
            "2. Final backup (above); copy to safe storage.",
            "3. New VM: full install.sh (master) OR restore program tree + panel.sqlite from backup.",
            "4. Restore panel.sqlite; chown lxlabs; restart kloxo-web, kloxo-php, kloxo-backend.",
            "5. Re-add slaves if pserver rows lost — OR restore panel.sqlite containing slave rows.",
            "6. Verify 7779 to each slave; update DNS for panel hostname if IP changed.",
            "7. kloxocp upcp to match version; test admin login, client domain, mail, recovery console.",
            "8. If IP changed: update glue/A records, UFW, slave firewall allow rules for new master IP.",
        ],
    )

    add_content_slide(
        prs,
        "Master + slaves: minimal panel-only cutover",
        [
            "Precondition: all customer web/mail/DNS/DB already on remote syncservers (not localhost).",
            "New master gets fresh install; restore panel.sqlite from old master.",
            "Slaves unchanged — must allow NEW master IP on TCP 7779 (update UFW on each slave).",
            "Confirm pserver nname values still resolve and passwords still valid.",
            "localhost row still exists for local fixes — Switch Program on localhost still applies to master box services.",
        ],
    )

    add_section(prs, "7 — Operations & troubleshooting")

    add_content_slide(
        prs,
        "Upgrades & maintenance",
        [
            "Master: sudo kloxocp upcp (snapshots codebase, auto-rollback on failure).",
            "Slaves: run kloxocp upcp on each slave host (same git version).",
            "install.sh re-run on slave is not the normal update path — use upcp.",
            "After driver changes: Switch Program on each affected server (localhost + slaves).",
        ],
    )

    add_content_slide(
        prs,
        "Health checks",
        [
            "Master panel: Server → Services — green state for kloxo-backend, kloxo-php, kloxo-web.",
            "Slave: systemctl status kloxo-backend; ss -tlnp | grep 7779",
            "From master: add server retry / Component Info / show used domains on pserver",
            "Watchdog log on each node: log/watchdog.log; kloxo-watchdog --status",
            "Recovery: https://<master>:7777/recovery/ (when panel UI broken but host up)",
        ],
    )

    add_content_slide(
        prs,
        "Common failures",
        [
            "Cannot reach server on port 7779 — firewall, wrong IP, backend down, password mismatch.",
            "Client still on localhost after adding slave — expected until you change syncserver / pools.",
            "Force delete left accounts pointing at ghost server — fix syncserver or restore from backup.",
            "Wholesale missing — only one pserver row; add second server to enable multi-server features.",
            "Version skew — master upgraded, slave old: upgrade slave before remote exec errors accumulate.",
        ],
    )

    add_content_slide(
        prs,
        "Checklist — add first slave to live single-server",
        [
            "□ Staging rehearsal with clone or maintenance window",
            "□ Slave Ubuntu + install.sh --slave + document password",
            "□ UFW 7779 from master IP on slave",
            "□ Admin Add Server on master — OS details populate",
            "□ Add slave to wholesale/reseller server pools (if used)",
            "□ Create test client on slave only; domain + mailbox + DB",
            "□ Plan per-tenant migration for localhost production (data copy + sync fields + fix scripts)",
            "□ Document slave hostnames in runbook for DR",
        ],
    )

    slide = prs.slides.add_slide(prs.slide_layouts[0])
    add_title(
        slide,
        "Summary",
        "Master = panel + SQLite; slaves = TLS:7779 backends with four role types.\n"
        "Register slaves as admin; assign via sync servers and pools.\n"
        "Live expansion and DR are manual data moves + panel field updates — test on staging.\n"
        "Questions / runbook updates: ARDZIVE/kloxocp — docs/HANDOFF_BRIEFING.md",
    )

    prs.save(OUT)
    print(f"Wrote {OUT}")


if __name__ == "__main__":
    main()