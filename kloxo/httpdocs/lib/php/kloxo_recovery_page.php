<?php
declare(strict_types=1);

/**
 * Request handler of the recovery console (httpdocs/recovery/index.php).
 * Pure function of its inputs so it can be tested without a web server:
 * session data, the client address and the clock are passed in.
 *
 * Copyright (C) 2026 Kloxo CP contributors
 * GNU Affero General Public License v3 or later. See LICENSE.txt.
 */

require_once __DIR__ . '/kloxo_recovery.php';

final class KloxoRecoveryPage
{
    /** Inline favicon (the recovery CSP allows img-src data: only). */
    private const FAVICON = 'data:image/png;base64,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';

    /**
     * @param array<string,mixed> $server
     * @param array<string,mixed> $get
     * @param array<string,mixed> $post
     * @param array<string,mixed> $session in/out
     * @return array{status:int,headers:list<string>,body:string,regenerate:bool,destroy:bool}
     */
    public static function handle(array $server, array $get, array $post, array &$session, string $ip, int $now): array
    {
        $out = ['status' => 200, 'headers' => self::baseHeaders(), 'body' => '', 'regenerate' => false, 'destroy' => false];

        $https = (string) ($server['HTTPS'] ?? '');
        if ($https === '' || strtolower($https) === 'off') {
            $out['status'] = 403;
            $out['body'] = self::page('Recovery console', '<p>Use the encrypted address: <code>https://&lt;server&gt;:7777/recovery/</code>. '
                . 'Passwords are never accepted over plain HTTP.</p>');

            return $out;
        }

        if (!KloxoRecovery::hasCredential()) {
            $out['body'] = self::page('Recovery console', '<p>No recovery password is set. On the server, as root, run:</p>'
                . '<pre>php /opt/kloxo/bin/kloxocp recovery-password --generate</pre>');

            return $out;
        }

        $method = strtoupper((string) ($server['REQUEST_METHOD'] ?? 'GET'));

        if (!empty($session['auth'])) {
            if ($now - (int) ($session['last'] ?? 0) > KloxoRecovery::SESSION_IDLE) {
                $session = [];
                $out['destroy'] = true;
            } else {
                $session['last'] = $now;
            }
        }

        $authed = !empty($session['auth']);

        if ($method === 'POST' && ($post['do'] ?? '') === 'login' && !$authed) {
            return self::login($out, $post, $session, $ip, $now);
        }

        if (!$authed) {
            $out['body'] = self::loginForm('');

            return $out;
        }

        $csrf = (string) ($session['csrf'] ?? '');

        if ($method === 'POST') {
            $sent = (string) ($post['csrf'] ?? '');
            if ($csrf === '' || !hash_equals($csrf, $sent)) {
                $out['status'] = 403;
                $out['body'] = self::page('Recovery console', '<p>The form expired. <a href="/recovery/">Reload</a>.</p>');

                return $out;
            }
            $do = (string) ($post['do'] ?? '');
            if ($do === 'logout') {
                $session = [];
                $out['destroy'] = true;
                $out['status'] = 303;
                $out['headers'][] = 'Location: /recovery/';

                return $out;
            }
            if ($do === 'control') {
                $act = (string) ($post['act'] ?? '');
                $name = (string) ($post['unit'] ?? '');
                $session['flash'] = self::control($act, $name);
                $out['status'] = 303;
                $out['headers'][] = 'Location: /recovery/';

                return $out;
            }
            $out['status'] = 400;
            $out['body'] = self::page('Recovery console', '<p>Unknown request.</p>');

            return $out;
        }

        $journal = isset($get['journal']) ? (string) $get['journal'] : '';
        if ($journal !== '') {
            $out['body'] = self::journalPage($journal, $csrf);

            return $out;
        }

        $flash = (string) ($session['flash'] ?? '');
        unset($session['flash']);
        $out['body'] = self::overview($csrf, $flash);

        return $out;
    }

    /** @return list<string> */
    private static function baseHeaders(): array
    {
        return [
            'Content-Type: text/html; charset=utf-8',
            'Cache-Control: no-store',
            'X-Frame-Options: DENY',
            'X-Content-Type-Options: nosniff',
            'Referrer-Policy: no-referrer',
            "Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; font-src 'self'; img-src data:; form-action 'self'; frame-ancestors 'none'; base-uri 'none'",
        ];
    }

    /**
     * @param array<string,mixed> $out
     * @param array<string,mixed> $post
     * @param array<string,mixed> $session
     * @return array{status:int,headers:list<string>,body:string,regenerate:bool,destroy:bool}
     */
    private static function login(array $out, array $post, array &$session, string $ip, int $now): array
    {
        $wait = KloxoRecovery::lockedFor($ip, null, $now);
        if ($wait > 0) {
            $out['status'] = 429;
            $out['body'] = self::loginForm('Too many failed attempts. Try again in ' . (int) ceil($wait / 60) . ' minute(s).');

            return $out;
        }
        $pw = (string) ($post['password'] ?? '');
        if ($pw !== '' && strlen($pw) <= 256 && KloxoRecovery::verifyCredential($pw)) {
            KloxoRecovery::clearFailures($ip);
            $session = ['auth' => true, 'last' => $now, 'csrf' => bin2hex(random_bytes(24))];
            $out['regenerate'] = true;
            $out['status'] = 303;
            $out['headers'][] = 'Location: /recovery/';

            return $out;
        }
        KloxoRecovery::recordFailure($ip, null, $now);
        KloxoAuthLog::failed('kloxo-recovery', '', $ip, KloxoRecovery::rootDir(), $now);
        $out['status'] = 401;
        $out['body'] = self::loginForm('Wrong password.');

        return $out;
    }

    private static function control(string $act, string $name): string
    {
        if (!KloxoRecovery::mayAct($name, $act)) {
            return 'Refused: ' . $act . ' ' . $name . ' is not allowed from the console.';
        }
        $r = KloxoRecovery::viaBackend('serverControl', [$act, $name]);
        if ($r === null) {
            return 'No answer from kloxo-backend. On the server run: systemctl restart kloxo-backend';
        }
        $state = in_array($act, ['enable', 'disable'], true)
            ? (string) ($r['enabled'] ?? $r['active'] ?? 'unknown')
            : (string) ($r['active'] ?? 'unknown');
        $verb = $act === 'enable' ? 'Enable at boot' : ucfirst($act);
        if (!empty($r['ok'])) {
            $note = trim((string) ($r['retired'] ?? ''));

            return ($note !== '' ? ucfirst($note) . '. ' : '') . $verb . ' ' . $name . ': OK (' . $state . ').';
        }

        return $verb . ' ' . $name . ' failed (' . $state . ')' . (($r['err'] ?? '') !== '' ? ': ' . $r['err'] : '.');
    }

    private static function h(string $s): string
    {
        return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private static function css(): string
    {
        return <<<'CSS'
:root{--bg:#eef1f6;--paper:#fff;--paper2:#f4f6fa;--ink:#0d1626;--muted:#5b6578;--line:rgba(13,22,38,.09);--line2:rgba(13,22,38,.16);--acc:#3a4bff;--accink:#fff;--ok:#0f8a52;--bad:#d92d20;--warn:#9a6700;--okbg:rgba(23,178,106,.13);--badbg:rgba(240,68,56,.12);--warnbg:rgba(245,165,36,.18);--mutebg:rgba(91,101,120,.12);--glass:rgba(255,255,255,.82);--shadow:0 1px 2px rgba(13,22,38,.05),0 14px 30px -16px rgba(13,22,38,.2);--btn:#5b5f97;--btnh:#4a4d7d;--btnb:#cbd5e1;--btnt:#334155;--field:#fff;--ring:0 0 0 3px rgba(91,95,151,.28);color-scheme:light dark}
@media (prefers-color-scheme:dark){:root{--bg:#080c14;--paper:#0f1624;--paper2:#151e31;--ink:#e8edf7;--muted:#93a0b8;--line:rgba(255,255,255,.09);--line2:rgba(255,255,255,.18);--acc:#8b98ff;--accink:#0b1020;--ok:#3be08f;--bad:#ff6b60;--warn:#ffbf47;--okbg:rgba(59,224,143,.14);--badbg:rgba(255,107,96,.16);--warnbg:rgba(255,191,71,.16);--mutebg:rgba(147,160,184,.14);--glass:rgba(15,22,36,.8);--shadow:0 1px 2px rgba(0,0,0,.4),0 14px 30px -16px rgba(0,0,0,.7);--btn:#6d71b5;--btnh:#7a7ec4;--btnb:rgba(255,255,255,.2);--btnt:#cbd5e1;--field:#0b1220;--ring:0 0 0 3px rgba(139,143,214,.38)}}
@font-face{font-family:Inter;src:url("/theme/fonts/inter/InterVariable.woff2") format("woff2");font-weight:100 900;font-style:normal;font-display:swap}
@font-face{font-family:Inter;src:url("/theme/fonts/inter/InterVariable-Italic.woff2") format("woff2");font-weight:100 900;font-style:italic;font-display:swap}
@font-face{font-family:"JetBrains Mono";src:url("/theme/fonts/jetbrains-mono/JetBrainsMono-Regular.woff2") format("woff2");font-weight:400;font-style:normal;font-display:swap}
@font-face{font-family:"JetBrains Mono";src:url("/theme/fonts/jetbrains-mono/JetBrainsMono-Medium.woff2") format("woff2");font-weight:500;font-style:normal;font-display:swap}
@font-face{font-family:"JetBrains Mono";src:url("/theme/fonts/jetbrains-mono/JetBrainsMono-SemiBold.woff2") format("woff2");font-weight:600 650;font-style:normal;font-display:swap}
@font-face{font-family:"JetBrains Mono";src:url("/theme/fonts/jetbrains-mono/JetBrainsMono-Bold.woff2") format("woff2");font-weight:700;font-style:normal;font-display:swap}
*{box-sizing:border-box}
html,body{margin:0;min-height:100%}
body{font:15px/1.5 Inter,ui-sans-serif,system-ui,sans-serif;background:radial-gradient(900px 420px at 50% -10%,color-mix(in srgb,var(--acc) 12%,transparent),transparent 70%),var(--bg);background-attachment:fixed;color:var(--ink);-webkit-font-smoothing:antialiased}
header{position:sticky;top:0;z-index:5;background:var(--glass);-webkit-backdrop-filter:saturate(1.4) blur(14px);backdrop-filter:saturate(1.4) blur(14px);border-bottom:1px solid var(--line);color:var(--ink);padding:.7em 1.4em;display:flex;justify-content:space-between;align-items:center;gap:1em;flex-wrap:wrap}
.brand{display:flex;flex-direction:column;gap:.05em;min-width:0;padding-left:46px;position:relative}
.brand::before{content:"";position:absolute;left:0;top:50%;width:36px;height:36px;margin-top:-18px;background-image:url("data:image/png;base64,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");background-size:contain;background-position:center;background-repeat:no-repeat}
.brand strong{font-size:1rem;font-weight:700;letter-spacing:-.01em}
.brand-sub{font-size:.76rem;color:var(--muted);font-weight:500}
.head-right{display:flex;align-items:center;gap:.75em;margin-left:auto;flex-shrink:0}
.tagline{font-size:.8rem;color:var(--muted);white-space:nowrap}
.accent{display:none}
main{width:100%;max-width:76em;margin:1.4em auto 2.4em;padding:0 1.2em}
body.login main{max-width:27em;margin-top:clamp(1.5em,10vh,6em)}
h2{font-size:1.2rem;margin:0 0 .8em;font-weight:700;letter-spacing:-.015em}
.toolbar{display:flex;justify-content:space-between;align-items:baseline;gap:1em;margin-bottom:.6em}
.card{background:var(--paper);border:1px solid var(--line);border-radius:18px;box-shadow:var(--shadow);overflow:hidden;width:100%;max-width:100%}
.card-pad{padding:1.5em 1.5em 1.6em}
.card-login{border-radius:22px}
.card-login h2{margin-bottom:.35em;font-size:1.4rem}
.hint{color:var(--muted);margin:.2em 0 1.1em;font-size:.92rem}
label{display:block;font-size:13px;font-weight:500;margin:0 0 .35em;color:var(--ink)}
input[type=password]{width:100%;min-height:40px;padding:0 12px;border:1px solid var(--btnb);border-radius:6px;font:inherit;font-size:14px;font-weight:400;background:var(--field);color:var(--ink)}@media (max-width:767px){input[type=password]{font-size:16px}}
input[type=password]:focus{outline:0;border-color:var(--btn);box-shadow:var(--ring)}
.login-row{display:flex;flex-direction:column;gap:.9em}
table{border-collapse:collapse;width:100%;background:var(--paper)}
th,td{padding:.6em .8em;text-align:left;vertical-align:middle;border-bottom:1px solid var(--line)}
th:last-child,td:last-child{width:1%;white-space:nowrap}
tbody tr:last-child td{border-bottom:0}
th{background:var(--paper2);font-size:.7rem;text-transform:uppercase;letter-spacing:.06em;color:var(--muted);font-weight:700}
tbody tr:hover{background:var(--paper2)}
tr.mute td{color:var(--muted)}
.wrap{overflow-x:auto;border-radius:18px;max-width:100%;-webkit-overflow-scrolling:touch}
.name{white-space:nowrap;font-weight:600}
.pill{display:inline-block;padding:.14em .65em;border-radius:999px;font-size:.76rem;font-weight:650;white-space:nowrap}
.pill-ok,.ok{color:var(--ok)}.pill-ok{background:var(--okbg)}
.pill-bad,.bad{color:var(--bad)}.pill-bad{background:var(--badbg)}
.pill-mute,.mute{color:var(--muted)}.pill-mute{background:var(--mutebg)}
.flash,.alert,.note{border-radius:14px;padding:.8em 1em;margin:0 0 .9em;overflow-wrap:anywhere;border:1px solid var(--line);border-left-width:4px}
.flash{background:var(--warnbg);border-left-color:var(--warn)}
.alert{background:var(--badbg);border-left-color:var(--bad)}
.note{background:var(--paper2);color:var(--muted);font-size:.92rem;border-left-color:var(--line2)}
.actions{display:flex;flex-wrap:nowrap;gap:.35em;align-items:center}
form{display:inline;margin:0}
.btn,.btn-log{appearance:none;font:inherit;font-size:13px;font-weight:500;min-height:34px;padding:0 14px;border-radius:6px;border:1px solid var(--btnb);background:transparent;color:var(--btnt);cursor:pointer;white-space:nowrap;text-decoration:none;display:inline-flex;align-items:center;justify-content:center;transition:background .15s,border-color .15s,transform .1s}
.btn:hover,.btn-log:hover{background:var(--paper2)}
.btn:active,.btn-log:active{transform:scale(.97)}
.btn:focus-visible,.btn-log:focus-visible{outline:0;box-shadow:var(--ring)}a:focus-visible{outline:2px solid var(--acc);outline-offset:2px}
.btn-primary{background:var(--btn);border-color:var(--btn);color:#fff;min-height:40px;font-size:14px;width:100%}
.btn-primary:hover{background:var(--btnh);border-color:var(--btnh)}
.btn-start{border-color:transparent;color:var(--ok);background:var(--okbg)}
.btn-stop{border-color:transparent;color:var(--bad);background:var(--badbg)}
.btn-restart{border-color:var(--line2)}
.btn-boot{border-color:transparent;color:var(--acc);background:color-mix(in srgb,var(--acc) 12%,transparent)}
.btn-logout{background:transparent}
a{color:var(--acc);text-decoration:none}
a:hover{text-decoration:underline}
.sys{display:grid;grid-template-columns:repeat(auto-fit,minmax(13em,1fr));gap:.75em;margin:.4em 0 1.2em}
.sys-card{background:var(--paper);border:1px solid var(--line);border-radius:16px;padding:.9em 1.05em;box-shadow:var(--shadow)}
.sys-k{font-size:.7rem;text-transform:uppercase;letter-spacing:.06em;color:var(--muted);font-weight:700}
.sys-v{margin-top:.25em;font-weight:650}
pre{background:#0b1220;color:#dbe4f5;padding:1em;overflow:auto;max-height:36em;margin:0;font:12px/1.5 "JetBrains Mono",ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;border-radius:0}
.foot{color:var(--muted);font-size:.88rem;margin:1.1em 0 0}
.back{display:inline-block;margin:0 0 .8em;font-weight:600}
.tag{font-size:.75rem;color:var(--muted);font-weight:600;margin-left:.35em}
@media (max-width:960px){.tagline{display:none}th:nth-child(4),td:nth-child(4),th:nth-child(5),td:nth-child(5){display:none}}
@media (max-width:720px){header{padding:.6em 1em}main{padding:0 .8em}.card-pad{padding:1.2em}.btn,.btn-log{min-height:40px}}
@media (prefers-reduced-motion:reduce){*{transition:none!important}}
CSS;
    }

    /**
     * @param array{kind?:string,logout?:string} $opts
     */
    private static function page(string $title, string $inner, array $opts = []): string
    {
        $kind = (string) ($opts['kind'] ?? 'app');
        $logout = (string) ($opts['logout'] ?? '');
        $bodyClass = $kind === 'login' ? ' class="login"' : '';

        return '<!doctype html><html lang="en"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">'
            . '<meta name="color-scheme" content="light dark">'
            . '<title>Vahanak</title>'
            . '<link rel="icon" type="image/png" href="' . self::h(self::FAVICON) . '">'
            . '<style>' . self::css() . '</style></head>'
            . '<body' . $bodyClass . '><header><div class="brand"><strong>Vahanak recovery console</strong>'
            . '<span class="brand-sub">Restore services when the panel or a daemon is down</span></div>'
            . '<div class="head-right"><span class="tagline">Works without MariaDB, Nginx or Apache</span>'
            . $logout . '</div></header><div class="accent"></div><main>' . $inner . '</main></body></html>';
    }

    private static function loginForm(string $msg): string
    {
        $m = $msg !== '' ? '<div class="alert">' . self::h($msg) . '</div>' : '';

        return self::page('Recovery console', '<div class="card card-login card-pad"><h2>Recovery login</h2>' . $m
            . '<p class="hint">Use the recovery password printed at install time (not the panel password).</p>'
            . '<form method="post" action="/recovery/" autocomplete="off" class="login-row">'
            . '<input type="hidden" name="do" value="login">'
            . '<div><label for="password">Recovery password</label>'
            . '<input type="password" id="password" name="password" autofocus required maxlength="256"></div>'
            . '<button type="submit" class="btn btn-primary">Log in</button></form></div>',
            ['kind' => 'login']);
    }

    private static function bytes(float $b): string
    {
        $u = ['B', 'KB', 'MB', 'GB', 'TB'];
        $i = 0;
        while ($b >= 1024 && $i < 4) {
            $b /= 1024;
            $i++;
        }

        return sprintf('%.1f %s', $b, $u[$i]);
    }

    private static function system(): string
    {
        $rows = [];
        $free = @disk_free_space('/');
        $tot = @disk_total_space('/');
        if ($free !== false && $tot !== false && $tot > 0) {
            $rows[] = ['Disk /', self::bytes((float) $free) . ' free of ' . self::bytes((float) $tot)
                . ' (' . (int) round(100 * (1 - $free / $tot)) . '% used)'];
        }
        $mem = is_readable('/proc/meminfo') ? (string) @file_get_contents('/proc/meminfo') : '';
        if (preg_match('/MemTotal:\s+(\d+)/', $mem, $t) === 1 && preg_match('/MemAvailable:\s+(\d+)/', $mem, $a) === 1) {
            $rows[] = ['Memory', self::bytes((float) $a[1] * 1024) . ' available of ' . self::bytes((float) $t[1] * 1024)];
        }
        $load = function_exists('sys_getloadavg') ? @sys_getloadavg() : false;
        if (is_array($load)) {
            $rows[] = ['Load average', sprintf('%.2f %.2f %.2f', $load[0], $load[1], $load[2])];
        }
        if ($rows === []) {
            return '';
        }
        $h = '<div class="sys">';
        foreach ($rows as $r) {
            $h .= '<div class="sys-card"><div class="sys-k">' . self::h($r[0]) . '</div>'
                . '<div class="sys-v">' . self::h($r[1]) . '</div></div>';
        }

        return $h . '</div>';
    }

    private static function logoutForm(string $csrf): string
    {
        return '<form method="post" action="/recovery/">'
            . '<input type="hidden" name="do" value="logout"><input type="hidden" name="csrf" value="' . self::h($csrf) . '">'
            . '<button type="submit" class="btn btn-logout">Log out</button></form>';
    }

    private static function actButton(string $csrf, string $name, string $act, string $label, string $class): string
    {
        return '<form method="post" action="/recovery/"><input type="hidden" name="do" value="control">'
            . '<input type="hidden" name="csrf" value="' . self::h($csrf) . '">'
            . '<input type="hidden" name="unit" value="' . $name . '"><input type="hidden" name="act" value="' . $act . '">'
            . '<button type="submit" class="' . $class . '">' . self::h($label) . '</button></form>';
    }

    /**
     * systemd-style "active (running)" / "inactive (dead)" / "failed (failed)".
     *
     * @param array{name:string,unit:string,installed:bool,active:string,sub:string,enabled:string,self:bool} $s
     */
    private static function formatState(array $s): string
    {
        $active = $s['active'] !== '' ? $s['active'] : 'unknown';
        $sub = $s['sub'];
        if ($sub !== '' && $sub !== $active) {
            return $active . ' (' . $sub . ')';
        }

        return $active;
    }

    /**
     * @param array{name:string,unit:string,installed:bool,active:string,sub:string,enabled:string,self:bool} $s
     * @param array{updated:int,units:array<string,array<string,mixed>>} $wd
     */
    private static function watchdogCell(array $s, array $wd, string $root): string
    {
        $unit = $s['unit'];
        if (KloxoWatchdog::isHeld($unit, $root)) {
            return '<span class="mute">held: stopped on purpose, not restarted</span>';
        }
        $u = $wd['units'][$unit] ?? null;
        if (is_array($u) && !empty($u['gave_up'])) {
            return '<span class="bad">gave up (keeps failing)</span>';
        }
        if (is_array($u) && isset($u['last'], $u['last_ts']) && in_array($u['last'], ['restarted', 'restart_failed'], true)) {
            return self::h(($u['last'] === 'restarted' ? 'restarted ' : 'restart failed ') . date('Y-m-d H:i', (int) $u['last_ts']));
        }

        return $s['enabled'] === 'enabled' ? '<span class="mute">watching</span>' : '';
    }

    private static function overview(string $csrf, string $flash): string
    {
        $states = KloxoRecovery::states();
        $db = null;
        foreach ($states as $s) {
            if ($s['name'] === 'mariadb') {
                $db = $s;
            }
        }
        $h = '';
        if ($flash !== '') {
            $h .= '<div class="flash">' . self::h($flash) . '</div>';
        }
        $sys = self::system();
        if ($sys !== '') {
            $h .= '<h2>System</h2>' . $sys;
        }
        $h .= '<div class="toolbar"><h2>Server applications</h2></div>';
        if ($db !== null && $db['installed'] && $db['active'] !== 'active') {
            $h .= '<div class="alert"><strong>MariaDB is ' . self::h($db['active']) . '.</strong> '
                . 'Customer databases, phpMyAdmin and mail lookups will not work until it is started. '
                . 'The panel itself stays up (SQLite). Use Start on the mariadb row, then check its log.</div>';
        }
        $root = KloxoRecovery::rootDir();
        $wd = KloxoWatchdog::readState($root);
        if (KloxoWatchdog::recipient($root) === '') {
            $h .= '<p class="note bad">The watchdog has no admin email address, so it cannot mail you when it restarts a service. Set the contact email in the panel profile.</p>';
        }
        $h .= '<div class="card wrap"><table><thead><tr><th>Application</th><th>State</th><th>Actions</th><th>At boot</th><th>Watchdog</th><th>Log</th></tr></thead><tbody>';
        $installed = [];
        $missing = [];
        foreach ($states as $s) {
            if ($s['installed']) {
                $installed[] = $s;
            } else {
                $missing[] = $s;
            }
        }
        foreach (array_merge($installed, $missing) as $s) {
            $n = self::h($s['name']);
            if (!$s['installed']) {
                $h .= '<tr class="mute"><td>' . $n . '</td><td><span class="pill pill-mute">not installed</span></td>'
                    . '<td></td><td></td><td></td><td></td></tr>';
                continue;
            }
            $cls = $s['active'] === 'active' ? 'ok' : ($s['active'] === 'failed' ? 'bad' : 'mute');
            $pill = $s['active'] === 'active' ? 'pill-ok' : ($s['active'] === 'failed' ? 'pill-bad' : 'pill-mute');
            $bootPill = KloxoRecovery::isEnabledAtBoot($s['enabled']) ? 'pill-ok' : 'pill-mute';
            $h .= '<tr><td class="name"><strong>' . $n . '</strong>' . ($s['self'] ? ' <span class="tag">(panel)</span>' : '') . '</td>'
                . '<td class="' . $cls . '"><span class="pill ' . $pill . '">' . self::h(self::formatState($s)) . '</span></td>'
                . '<td class="actions">';
            $btn = ['start' => 'btn btn-start', 'stop' => 'btn btn-stop', 'restart' => 'btn btn-restart'];
            foreach (['start', 'stop', 'restart'] as $act) {
                if (!KloxoRecovery::mayAct($s['name'], $act)) {
                    continue;
                }
                $h .= self::actButton($csrf, $n, $act, ucfirst($act), $btn[$act]);
            }
            if (KloxoRecovery::mayAct($s['name'], 'enable') && !KloxoRecovery::isEnabledAtBoot($s['enabled'])) {
                $h .= self::actButton($csrf, $n, 'enable', 'Enable at boot', 'btn btn-boot');
            }
            $h .= '</td><td><span class="pill ' . $bootPill . '">' . self::h($s['enabled']) . '</span></td>'
                . '<td>' . self::watchdogCell($s, $wd, $root) . '</td>'
                . '<td><a class="btn-log" href="/recovery/?journal=' . rawurlencode($s['name']) . '">log</a></td></tr>';
        }
        $h .= '</tbody></table></div>'
            . '<p class="foot">Panel units cannot be stopped or restarted here because that would end this page. '
            . 'Back to the <a href="/">panel</a>.</p>';

        return self::page('Recovery console', $h, ['logout' => self::logoutForm($csrf)]);
    }

    private static function journalPage(string $name, string $csrf): string
    {
        if (!KloxoRecovery::isKnown($name)) {
            return self::page('Recovery console', '<p>Unknown application.</p><p><a class="back" href="/recovery/">Back</a></p>',
                ['logout' => self::logoutForm($csrf)]);
        }
        $r = KloxoRecovery::viaBackend('serverJournal', [$name, 40]);
        $text = is_array($r) && isset($r['text']) ? (string) $r['text'] : 'No answer from kloxo-backend.';

        return self::page('Recovery console', '<p><a class="back" href="/recovery/">&larr; Back</a></p><h2>Log: '
            . self::h($name) . '</h2><div class="card"><pre>' . self::h($text) . '</pre></div>',
            ['logout' => self::logoutForm($csrf)]);
    }
}
