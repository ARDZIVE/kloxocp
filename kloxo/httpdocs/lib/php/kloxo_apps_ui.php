<?php
declare(strict_types=1);

/**
 * Apps page (Domain Home > Apps): app cards, a prefilled form, a live
 * progress bar and a result screen. Pure renderer: it reads the catalog and
 * the installed-apps registry and returns HTML; it never installs anything
 * itself. The page talks to /theme/lbin/click-install.php, which checks the
 * login, the CSRF token and who owns the domain.
 *
 * The CSS reads the Atlas tokens with fallbacks so other skins stay readable.
 * All text that reaches the DOM from the server goes through textContent.
 *
 * Copyright (C) 2026 Kloxo CP contributors
 * GNU Affero General Public License v3 or later. See LICENSE.txt.
 */

require_once __DIR__ . '/kloxo_apps_jobs.php';

final class KloxoAppsUi
{
    /** @var null|callable(string):list<string> */
    public static $domainsFor = null;

    /** Font Awesome Free 7 (CC BY 4.0, see NOTICE): copy, arrows-rotate. */
    private const ICON_COPY = '<svg viewBox="0 0 448 512" width="14" height="14" aria-hidden="true" focusable="false"><path fill="currentColor" d="M192 0c-35.3 0-64 28.7-64 64l0 256c0 35.3 28.7 64 64 64l192 0c35.3 0 64-28.7 64-64l0-200.6c0-17.4-7.1-34.1-19.7-46.2L370.6 17.8C358.7 6.4 342.8 0 326.3 0L192 0zM64 128c-35.3 0-64 28.7-64 64L0 448c0 35.3 28.7 64 64 64l192 0c35.3 0 64-28.7 64-64l0-16-64 0 0 16-192 0 0-256 16 0 0-64-16 0z"/></svg>';
    private const ICON_REFRESH = '<svg viewBox="0 0 512 512" width="14" height="14" aria-hidden="true" focusable="false"><path fill="currentColor" d="M65.9 228.5c13.3-93 93.4-164.5 190.1-164.5 53 0 101 21.5 135.8 56.2 .2 .2 .4 .4 .6 .6l7.6 7.2-47.9 0c-17.7 0-32 14.3-32 32s14.3 32 32 32l128 0c17.7 0 32-14.3 32-32l0-128c0-17.7-14.3-32-32-32s-32 14.3-32 32l0 53.4-11.3-10.7C390.5 28.6 326.5 0 256 0 127 0 20.3 95.4 2.6 219.5 .1 237 12.2 253.2 29.7 255.7s33.7-9.7 36.2-27.1zm443.5 64c2.5-17.5-9.7-33.7-27.1-36.2s-33.7 9.7-36.2 27.1c-13.3 93-93.4 164.5-190.1 164.5-53 0-101-21.5-135.8-56.2-.2-.2-.4-.4-.6-.6l-7.6-7.2 47.9 0c17.7 0 32-14.3 32-32s-14.3-32-32-32L32 320c-8.5 0-16.7 3.4-22.7 9.5S-.1 343.7 0 352.3l1 127c.1 17.7 14.6 31.9 32.3 31.7S65.2 496.4 65 478.7l-.4-51.5 10.7 10.1c46.3 46.1 110.2 74.7 180.7 74.7 129 0 235.7-95.4 253.4-219.5z"/></svg>';

    /** Font Awesome Free 7 (CC BY 4.0, see NOTICE): circle-info. */
    private const ICON_INFO = '<svg viewBox="0 0 512 512" width="16" height="16" aria-hidden="true" focusable="false"><path fill="currentColor" d="M256 512a256 256 0 1 0 0-512 256 256 0 1 0 0 512zM224 160a32 32 0 1 1 64 0 32 32 0 1 1 -64 0zm-8 64l48 0c13.3 0 24 10.7 24 24l0 88 8 0c13.3 0 24 10.7 24 24s-10.7 24-24 24l-80 0c-13.3 0-24-10.7-24-24s10.7-24 24-24l24 0 0-64-24 0c-13.3 0-24-10.7-24-24s10.7-24 24-24z"/></svg>';
    private const ICON_CLOSE = '<svg viewBox="0 0 384 512" width="14" height="14" aria-hidden="true" focusable="false"><path fill="currentColor" d="M55.1 73.4c-12.5-12.5-32.8-12.5-45.3 0s-12.5 32.8 0 45.3L147.2 256 9.9 393.4c-12.5 12.5-12.5 32.8 0 45.3s32.8 12.5 45.3 0L192.5 301.3 329.9 438.6c12.5 12.5 32.8 12.5 45.3 0s12.5-32.8 0-45.3L237.8 256 375.1 118.6c12.5-12.5 12.5-32.8 0-45.3s-32.8-12.5-45.3 0L192.5 210.7 55.1 73.4z"/></svg>';
    private const ICON_PREV = '<svg viewBox="0 0 320 512" width="14" height="14" aria-hidden="true" focusable="false"><path fill="currentColor" d="M9.4 233.4c-12.5 12.5-12.5 32.8 0 45.3l192 192c12.5 12.5 32.8 12.5 45.3 0s12.5-32.8 0-45.3L77.3 256 246.6 86.6c12.5-12.5 12.5-32.8 0-45.3s-32.8-12.5-45.3 0l-192 192z"/></svg>';
    private const ICON_NEXT = '<svg viewBox="0 0 320 512" width="14" height="14" aria-hidden="true" focusable="false"><path fill="currentColor" d="M311.1 233.4c12.5 12.5 12.5 32.8 0 45.3l-192 192c-12.5 12.5-32.8 12.5-45.3 0s-12.5-32.8 0-45.3L243.2 256 73.9 86.6c-12.5-12.5-12.5-32.8 0-45.3s32.8-12.5 45.3 0l192 192z"/></svg>';

    private const CATEGORIES = array(
        'cms' => 'Website',
        'blog' => 'Blog',
        'shop' => 'Online shop',
        'forum' => 'Forum',
        'cloud' => 'Files and cloud',
        'analytics' => 'Analytics',
        'wiki' => 'Wiki',
        'learning' => 'Learning',
        'tools' => 'Tools',
    );

    private static function h(string $s): string
    {
        return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /**
     * @param array{domain:string,unix_user?:string,owner?:string,account?:string,email?:string,token?:string,endpoint?:string,open?:string,embed?:bool,home?:string} $ctx
     */
    public static function render(array $ctx): string
    {
        $domain = strtolower((string) ($ctx['domain'] ?? ''));
        $endpoint = (string) ($ctx['endpoint'] ?? '/theme/lbin/click-install.php');
        $token = (string) ($ctx['token'] ?? '');
        $open = (string) ($ctx['open'] ?? '');
        $embed = !empty($ctx['embed']);
        $home = (string) ($ctx['home'] ?? '');
        $owner = (string) ($ctx['owner'] ?? '');
        if (preg_match('/^[A-Za-z0-9._-]{1,64}$/', $owner) !== 1) {
            $owner = '';
        }
        $account = (string) ($ctx['account'] ?? '');
        if (preg_match('/^[A-Za-z0-9._@-]{1,64}$/', $account) !== 1) {
            $account = '';
        }
        if ($home !== '' && preg_match('#^(display\.php\?|/)[^\s"\'<>]*$#', $home) !== 1) {
            $home = '';
        }
        if (preg_match('/^[a-z][a-z0-9-]{1,30}$/', $open) !== 1) {
            $open = '';
        }
        $h = static fn(string $s): string => self::h($s);

        $errors = array();
        $apps = KloxoApps::catalog($errors);
        $installed = array();
        foreach (KloxoAppsRegistry::all() as $r) {
            $rd = strtolower((string) ($r['domain'] ?? ''));
            $ro = (string) ($r['owner'] ?? '');
            if ($owner !== '') {
                if ($ro === $owner || ($ro === '' && $rd === $domain)) {
                    $installed[] = $r;
                }
            } elseif ($rd === $domain) {
                $installed[] = $r;
            }
        }
        $domains = self::accountDomains($owner, $domain, $installed);
        $byDomain = array();
        foreach ($domains as $dname) {
            $byDomain[$dname] = array();
        }
        foreach ($installed as $r) {
            $rd = strtolower((string) ($r['domain'] ?? ''));
            if ($rd === '') {
                continue;
            }
            if (!isset($byDomain[$rd])) {
                $byDomain[$rd] = array();
                $domains[] = $rd;
            }
            $byDomain[$rd][] = $r;
        }
        $domainCount = count($domains);
        $withApps = 0;
        foreach ($byDomain as $rows) {
            if ($rows !== array()) {
                $withApps++;
            }
        }

        $o = '<div class="kloxo-apps' . ($embed ? ' ka-embed' : '') . '" data-endpoint="' . $h($endpoint) . '" data-token="' . $h($token)
            . '" data-domain="' . $h($domain) . '" data-open="' . $h($open) . '" data-account="' . $h($account) . '"'
            . ' data-scope="' . ($owner !== '' ? 'account' : 'domain') . '"'
            . ($embed ? ' data-embed="1"' : '')
            . ($home !== '' ? ' data-home="' . $h($home) . '"' : '') . '>';
        if (!$embed) {
            $o .= '<div class="ka-head">';
            if ($home !== '') {
                $o .= '<a class="ka-btn ka-back" href="' . $h($home) . '" aria-label="Back to Domain" title="Domain">&lt;</a>';
            }
            $o .= '<h2>Apps <span class="ka-dom">' . $h($domain) . '</span></h2></div>';
            $who = $owner !== '' ? $owner : $account;
            $o .= '<section class="ka-hero">'
                . '<div class="ka-hero-copy"><p class="ka-kicker">' . ($who !== '' ? 'Account ' . $h($who) : 'This site') . '</p>'
                . '<p class="ka-hero-title">Your applications</p>'
                . '<p class="ka-sub">Install on <strong>' . $h($domain) . '</strong>. Open Installed to manage this domain or every domain on the account.</p>'
                . '<p class="ka-dest"><span>Installing on</span> <strong>' . $h($domain) . '</strong></p></div>'
                . '<div class="ka-stats">'
                . '<button type="button" class="ka-stat" data-jump="manage"><strong>' . count($installed) . '</strong><span>installed</span></button>'
                . '<button type="button" class="ka-stat" data-jump="account"><strong>' . $domainCount . '</strong><span>domains</span></button>'
                . '<button type="button" class="ka-stat" data-jump="catalog"><strong>' . count($apps) . '</strong><span>to install</span></button>'
                . '</div></section>';
            $o .= '<div class="ka-top">'
                . '<div class="ka-tabs" role="tablist" aria-label="Apps views">'
                . '<button type="button" class="ka-btn ka-btn-primary" data-tab="catalog" aria-pressed="true">Applications</button>'
                . '<button type="button" class="ka-btn" data-tab="manage" aria-pressed="false">Installed <span class="ka-count">' . count($installed) . '</span></button>'
                . '</div>'
                . '<input type="search" class="ka-search" placeholder="Search applications" aria-label="Search applications" autocomplete="off">'
                . '</div>';
            $cats = array();
            foreach ($apps as $a) {
                $ck = (string) ($a['category'] ?? '');
                if ($ck !== '' && !isset($cats[$ck])) {
                    $cats[$ck] = self::CATEGORIES[$ck] ?? 'App';
                }
            }
            if ($cats !== array()) {
                $o .= '<div class="ka-cats" data-cats><button type="button" class="ka-chip is-on" data-cat="" aria-pressed="true">All</button>';
                foreach ($cats as $ck => $clabel) {
                    $o .= '<button type="button" class="ka-chip" data-cat="' . $h($ck) . '" aria-pressed="false">' . $h($clabel) . '</button>';
                }
                $o .= '</div>';
            }
        }
        $newer = KloxoAppsUpdates::newer();
        if ($newer !== array()) {
            $bits = array();
            foreach ($newer as $row) {
                $bits[] = $h((string) ($row['app'] ?? '')) . ' ' . $h((string) ($row['pinned'] ?? ''))
                    . ' → ' . $h((string) ($row['latest'] ?? ''));
            }
            $o .= '<p class="ka-sub">Newer upstream versions are waiting for review: ' . implode(', ', $bits) . '.</p>';
        }

        // ---- list view
        $o .= '<div class="ka-view" data-view="list"' . ($embed && $installed === array() && $open === '' ? ' hidden' : '') . '>';
        $o .= '<div data-pane="manage" hidden><div class="ka-panel ka-manage"><h3>Installed applications</h3>'
            . '<p class="ka-note" data-manage-msg hidden></p>';
        if ($owner !== '' && !$embed) {
            $o .= '<div class="ka-scope" role="group" aria-label="Show installs for">'
                . '<button type="button" class="ka-seg" data-scope="domain" aria-pressed="false">This domain</button>'
                . '<button type="button" class="ka-seg is-on" data-scope="account" aria-pressed="true">Whole account</button>'
                . '</div><div class="ka-board"><div class="ka-map" data-domain-rail>';
            $o .= '<button type="button" class="ka-map-card is-on" data-pick="" aria-pressed="true"><span class="ka-map-name">All domains</span>'
                . '<span class="ka-map-meta">' . count($installed) . (count($installed) === 1 ? ' app' : ' apps') . ' · ' . $domainCount . ($domainCount === 1 ? ' domain' : ' domains') . '</span></button>';
            foreach ($domains as $dname) {
                $rows = $byDomain[$dname] ?? array();
                $n = count($rows);
                $marks = '';
                foreach ($rows as $mr) {
                    $ml = KloxoApps::logoSrc((string) ($mr['app'] ?? ''));
                    if ($ml !== '') {
                        $marks .= '<img src="' . $h($ml) . '" width="18" height="18" alt="">';
                    }
                }
                $o .= '<button type="button" class="ka-map-card" data-pick="' . $h($dname) . '" aria-pressed="false">'
                    . '<span class="ka-map-name">' . $h($dname) . '</span>'
                    . '<span class="ka-map-meta">' . $n . ($n === 1 ? ' app' : ' apps')
                    . ($dname === $domain ? ' · this domain' : '') . '</span>'
                    . ($marks !== '' ? '<span class="ka-map-logos">' . $marks . '</span>' : '')
                    . '</button>';
            }
            $o .= '</div>';
        } else {
            $o .= '<div class="ka-board ka-board-plain">';
        }
        $o .= '<div class="ka-board-main">';
        if ($domains === array()) {
            $o .= '<p class="ka-empty">No applications are installed for this client.</p>';
        } else {
            $o .= '<p class="ka-empty ka-nomatch" hidden>No installed application matches that search.</p>';
            $o .= '<p class="ka-sub ka-install-on">A new install goes on <strong>' . $h($domain) . '</strong>.</p>';
            foreach ($domains as $dname) {
                $rows = $byDomain[$dname] ?? array();
                $o .= '<section class="ka-group" data-group="' . $h($dname) . '"><header class="ka-group-head"><h3>' . $h($dname) . '</h3>'
                    . '<span class="ka-muted">' . count($rows) . (count($rows) === 1 ? ' app' : ' apps') . '</span>'
                    . ($dname === $domain ? '<span class="ka-here">This domain</span>' : '')
                    . '</header>';
                if ($rows === array()) {
                    $o .= '<div class="ka-empty-card"><p class="ka-empty">No application is installed on this domain.</p>'
                        . ($dname === $domain ? '<button type="button" class="ka-btn ka-btn-primary" data-tab="catalog">Browse applications</button>' : '')
                        . '</div></section>';
                    continue;
                }
                $o .= '<ul class="ka-installed">';
                foreach ($rows as $r) {
                    $o .= self::installedCard($r, $h);
                }
                $o .= '</ul></section>';
            }
        }
        $o .= '</div></div>';
        $o .= '</div></div>';
        $o .= '<div data-pane="catalog">';
        if ($apps === array() && !$embed) {
            $o .= '<p class="ka-empty">No apps are available in this panel yet.</p>';
        } elseif (!$embed) {
            $o .= '<p class="ka-empty ka-nomatch" hidden>No application matches that search.</p><div class="ka-lines">';
            $featureDone = false;
            foreach ($apps as $a) {
                $id = (string) $a['id'];
                $cat = self::CATEGORIES[(string) $a['category']] ?? 'App';
                $shots = is_array($a['screenshots'] ?? null) ? $a['screenshots'] : array();
                $info = $shots === array() ? '' : '<button type="button" class="ka-info" data-info="' . $h($id)
                    . '" title="Screenshots of ' . $h((string) $a['name']) . '" aria-label="Screenshots of ' . $h((string) $a['name'])
                    . '" aria-haspopup="dialog">' . self::ICON_INFO . '</button>';
                $logo = KloxoApps::logoSrc($id);
                $ico = $logo !== ''
                    ? '<img class="kloxo-app-logo" src="' . $h($logo) . '" width="32" height="32" alt="">'
                    : $h(strtoupper(substr((string) $a['name'], 0, 1)));
                $feature = !$featureDone && $id === 'wordpress';
                if ($feature) {
                    $featureDone = true;
                }
                $cover = ($feature && $shots !== array()) ? (string) ($shots[0]['src'] ?? '') : '';
                $preview = '';
                if (!$feature) {
                    $shot = ($shots !== array()) ? (string) ($shots[0]['src'] ?? '') : '';
                    $preview = $shot !== ''
                        ? '<div class="ka-preview"><img src="' . $h($shot) . '" alt=""></div>'
                        : '<div class="ka-preview ka-preview-plain"></div>';
                }
                $o .= '<div class="ka-line ka-app' . ($feature ? ' ka-feature' : '') . '" data-cat="' . $h((string) ($a['category'] ?? '')) . '">'
                    . ($cover !== '' ? '<img class="ka-cover" src="' . $h($cover) . '" alt="">' : '')
                    . $preview
                    . $info
                    . '<div class="ka-ico">' . $ico . '</div><div class="ka-body"><h3>' . $h((string) $a['name'])
                    . ' <span class="ka-muted">' . $h((string) $a['version']) . '</span></h3><p>' . $h((string) $a['description'])
                    . '</p><p class="ka-pills"><span class="ka-pill">' . $h($cat) . '</span>'
                    . ($a['needs_db'] ? '<span class="ka-pill">Database</span>' : '<span class="ka-pill">No database</span>')
                    . '</p></div>'
                    . '<button type="button" class="ka-btn ka-btn-primary" data-install="' . $h($id) . '">Install</button></div>';
            }
            $o .= '</div>';
        }
        $o .= '</div>';
        if (!$embed) {
            foreach ($apps as $a) {
                $o .= self::modal($a);
            }
        }
        foreach ($errors as $id => $why) {
            $o .= '<!-- app ' . $h((string) $id) . ' skipped: ' . $h((string) $why) . ' -->';
        }
        $o .= '</div>';

        // ---- form view
        $backLabel = ($embed || ($home !== '' && $open !== '')) ? 'Back' : 'All apps';
        $o .= '<div class="ka-view" data-view="form" hidden><button type="button" class="ka-btn ka-link" data-back>&larr; ' . $backLabel . '</button>';
        foreach ($apps as $a) {
            $o .= self::form($a, $domain, (string) ($ctx['unix_user'] ?? ''), (string) ($ctx['email'] ?? ''));
        }
        $o .= '</div>';

        // ---- progress and result views
        $o .= '<div class="ka-view" data-view="run" hidden><div class="ka-panel ka-run">'
            . '<h3 data-run-title>Installing</h3>'
            . '<div class="ka-bar" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0"><span data-bar></span></div>'
            . '<p class="ka-label" data-label aria-live="polite">Starting</p>'
            . '<p class="ka-muted">You can leave this page open; it takes about a minute.</p>'
            . '</div></div>';
        $o .= '<div class="ka-view" data-view="error" hidden><div class="ka-panel ka-fail">'
            . '<h3>The install did not finish</h3><p data-error></p>'
            . '<p class="ka-muted">Nothing was left on your site. You can fix the problem and try again.</p>'
            . '<button type="button" class="ka-btn ka-btn-primary" data-retry>Back to the form</button> '
            . '<button type="button" class="ka-btn" data-back>' . $backLabel . '</button></div></div>';
        $o .= '<div class="ka-view" data-view="uninstall" hidden><div class="ka-panel ka-fail">'
            . '<h3>Uninstall <span data-un-name></span></h3>'
            . '<p>Signed in as <strong data-un-who></strong>. Nothing is deleted until you confirm.</p>'
            . '<ol class="ka-steps" data-un-steps></ol>'
            . '<p class="ka-err" data-un-err></p>'
            . '<button type="button" class="ka-btn ka-btn-primary" data-un-confirm>Confirm uninstall</button> '
            . '<button type="button" class="ka-btn" data-un-cancel>Cancel</button></div></div>';
        $o .= '<div class="ka-view" data-view="done" hidden><div class="ka-panel ka-ok">'
            . '<h3 data-done-title>Installed</h3>'
            . '<p>Your site is ready at <a data-site-link target="_blank" rel="noopener noreferrer"></a></p>'
            . '<dl class="ka-cred"><dt>Admin address</dt><dd><a data-admin-link target="_blank" rel="noopener noreferrer"></a></dd>'
            . '<dt>Username</dt><dd data-admin-user></dd>'
            . '<dt data-db-dt>Database</dt><dd data-db-dd><code data-db-name></code> '
            . '<span class="ka-muted">It is in your Databases list; open it with SQL Manager there.</span></dd>'
            . '<dt data-pass-dt>Password</dt><dd data-pass-dd><code data-pass></code> '
            . '<button type="button" class="ka-btn ka-small" data-copy>Copy</button></dd></dl>'
            . '<ul class="ka-warn" data-warnings></ul>'
            . '<p class="ka-muted">Write the password down now: it is not stored in the panel.</p>'
            . '<a class="ka-btn ka-btn-primary" data-open-site target="_blank" rel="noopener noreferrer">Open site</a> '
            . '<a class="ka-btn" data-open-admin target="_blank" rel="noopener noreferrer">Open admin</a> '
            . '<button type="button" class="ka-btn" data-again>' . ($embed ? 'Back' : 'Install another app') . '</button></div></div>';
        $o .= '</div>';

        return $o . self::css() . self::js();
    }

    /**
     * Screenshot dialog of one app (hidden; moved to <body> while open so no
     * parent transform or filter can trap its fixed positioning).
     *
     * @param array<string,mixed> $a catalog summary
     */
    private static function modal(array $a): string
    {
        $shots = is_array($a['screenshots'] ?? null) ? $a['screenshots'] : array();
        if ($shots === array()) {
            return '';
        }
        $h = static fn(string $s): string => self::h($s);
        $id = (string) $a['id'];
        $cat = self::CATEGORIES[(string) $a['category']] ?? 'App';
        $o = '<div class="ka-modal" data-modal="' . $h($id) . '" role="dialog" aria-modal="true" aria-labelledby="ka-m-' . $h($id)
            . '" hidden><div class="ka-m-card" tabindex="-1">'
            . '<div class="ka-m-head"><div><h3 id="ka-m-' . $h($id) . '">' . $h((string) $a['name']) . ' <span class="ka-muted">'
            . $h((string) $a['version']) . '</span></h3><p class="ka-muted">' . $h($cat) . ($a['needs_db'] ? ' · uses a database' : '')
            . '</p></div><button type="button" class="ka-m-x" data-close aria-label="Close">' . self::ICON_CLOSE . '</button></div>'
            . '<div class="ka-m-view"><button type="button" class="ka-m-nav ka-m-prev" data-prev aria-label="Previous screenshot">' . self::ICON_PREV . '</button>'
            . '<div class="ka-strip" tabindex="0" role="region" aria-label="Screenshots of ' . $h((string) $a['name']) . '">';
        $n = count($shots);
        foreach ($shots as $i => $s) {
            $o .= '<figure class="ka-shot"><img src="' . $h((string) $s['src']) . '" width="' . (int) $s['w'] . '" height="' . (int) $s['h']
                . '" alt="' . $h((string) $s['caption']) . '" loading="lazy" decoding="async"><figcaption><span>' . $h((string) $s['caption'])
                . '</span><span class="ka-muted">' . ($i + 1) . ' / ' . $n . '</span></figcaption></figure>';
        }
        $o .= '</div><button type="button" class="ka-m-nav ka-m-next" data-next aria-label="Next screenshot">' . self::ICON_NEXT . '</button></div>'
            . '<div class="ka-m-dots" aria-hidden="true">' . str_repeat('<i></i>', $n) . '</div>'
            . '<div class="ka-m-foot"><p>' . $h((string) $a['description']) . '</p><div class="ka-m-actions">'
            . '<a class="ka-btn ka-small" href="' . $h((string) $a['homepage']) . '" target="_blank" rel="noopener noreferrer" data-kloxo-nobusy="1">About ' . $h((string) $a['name']) . '</a> '
            . '<button type="button" class="ka-btn ka-btn-primary" data-install="' . $h($id) . '" data-close>Install</button></div></div>'
            . '</div></div>';

        return $o;
    }

    /** @param array<string,mixed> $a catalog summary */
    private static function form(array $a, string $domain, string $unixUser, string $email): string
    {
        $h = static fn(string $s): string => self::h($s);
        $sug = KloxoApps::suggest($a, array('domain' => $domain, 'owner' => $unixUser, 'email' => $email));
        $id = (string) $a['id'];
        $rootOnly = (($a['web_root'] ?? '') !== '');
        $formLogo = KloxoApps::logoSrc($id);
        $o = '<form class="ka-form ka-panel" data-app="' . $h($id) . '" hidden autocomplete="off" novalidate>'
            . '<div class="ka-form-head">'
            . ($formLogo !== '' ? '<span class="ka-ico"><img class="kloxo-app-logo" src="' . $h($formLogo) . '" width="32" height="32" alt=""></span>' : '')
            . '<div><p class="ka-kicker">Install on ' . $h($domain) . '</p><h3>Install ' . $h((string) $a['name']) . '</h3></div></div>';
        if ($rootOnly) {
            $o .= '<input type="hidden" name="subdir" value="">'
                . '<p class="ka-help">' . $h((string) $a['name']) . ' is installed on ' . $h($domain)
                . ' itself. The site address then serves the app folder.</p>';
        } else {
            $o .= '<div class="ka-row"><label for="ka-' . $h($id) . '-subdir">Where to install</label>'
                . '<div class="ka-where"><span>' . $h($domain) . '/</span>'
                . '<input type="text" id="ka-' . $h($id) . '-subdir" name="subdir" maxlength="200" placeholder="leave empty for the main address" spellcheck="false" autocapitalize="off"></div>'
                . '<p class="ka-help">Leave this empty to put ' . $h((string) $a['name']) . ' on ' . $h($domain)
                . ' itself, or type a folder name such as <em>blog</em> to use ' . $h($domain) . '/blog. The folder must be empty.</p>'
                . '<div class="ka-err" data-for="subdir"></div></div>';
        }
        foreach ($a['fields'] as $f) {
            $name = (string) $f['name'];
            $fid = 'ka-' . $id . '-' . $name;
            $type = (string) $f['type'];
            $val = (string) ($sug[$name] ?? '');
            $o .= '<div class="ka-row"><label for="' . $h($fid) . '">' . $h((string) $f['label']) . '</label>';
            $attrs = ' id="' . $h($fid) . '" name="f[' . $h($name) . ']" value="' . $h($val) . '" maxlength="' . (int) $f['max'] . '"'
                . ' spellcheck="false" autocapitalize="off"';
            if ($type === 'password') {
                $o .= '<div class="ka-pass"><input type="password"' . $attrs . ' autocomplete="new-password">'
                    . '<button type="button" class="ka-btn ka-small" data-show-pass>Show</button>'
                    . '<button type="button" class="ka-btn ka-small ka-icon" data-copy-field title="Copy password" aria-label="Copy password">' . self::ICON_COPY . '</button>'
                    . '<button type="button" class="ka-btn ka-small ka-icon" data-regen-pass title="Generate a new password" aria-label="Generate a new password">' . self::ICON_REFRESH . '</button></div>';
            } elseif ($type === 'email') {
                $o .= '<input type="email"' . $attrs . ' autocomplete="off">';
            } else {
                $o .= '<input type="text"' . $attrs . ' autocomplete="off">';
            }
            if ((string) $f['help'] !== '') {
                $o .= '<p class="ka-help">' . $h((string) $f['help']) . '</p>';
            }
            $o .= '<div class="ka-err" data-for="' . $h($name) . '"></div></div>';
        }
        $o .= '<div class="ka-err ka-err-all" data-for="_form"></div>'
            . '<div class="ka-block" data-block hidden><p class="ka-block-title" data-block-title></p><ul data-block-reasons></ul></div>'
            . '<div class="ka-submit"><button type="submit" class="ka-btn ka-btn-primary">Install ' . $h((string) $a['name']) . '</button> '
            . '<a class="ka-muted" href="' . $h((string) $a['homepage']) . '" target="_blank" rel="noopener noreferrer">About ' . $h((string) $a['name']) . '</a></div>'
            . '</form>';

        return $o;
    }

    /**
     * Domains of this account, current domain first. A missing panel database
     * still lists the domains that already have an install.
     *
     * @param list<array<string,mixed>> $installed
     * @return list<string>
     */
    private static function accountDomains(string $owner, string $domain, array $installed): array
    {
        $found = array();
        if ($domain !== '' && preg_match('/^[a-z0-9.-]{1,253}$/', $domain) === 1) {
            $found[$domain] = true;
        }
        if ($owner !== '') {
            $listed = array();
            if (self::$domainsFor !== null) {
                $got = (self::$domainsFor)($owner);
                $listed = is_array($got) ? $got : array();
            } elseif (class_exists('Sqlite')) {
                try {
                    $rows = (new Sqlite(null, 'domain'))->getRows('parent_clname', 'client-' . $owner, array('nname'));
                    if (is_array($rows)) {
                        foreach ($rows as $row) {
                            if (is_array($row) && isset($row['nname'])) {
                                $listed[] = (string) $row['nname'];
                            }
                        }
                    }
                } catch (Throwable $e) {
                    $listed = array();
                }
            }
            foreach ($listed as $name) {
                $name = strtolower(trim((string) $name));
                if (preg_match('/^[a-z0-9.-]{1,253}$/', $name) === 1) {
                    $found[$name] = true;
                }
            }
        }
        foreach ($installed as $r) {
            $name = strtolower((string) ($r['domain'] ?? ''));
            if (preg_match('/^[a-z0-9.-]{1,253}$/', $name) === 1) {
                $found[$name] = true;
            }
        }
        $names = array_keys($found);
        sort($names, SORT_STRING);
        if ($domain !== '' && isset($found[$domain])) {
            $names = array_values(array_diff($names, array($domain)));
            array_unshift($names, $domain);
        }

        return $names;
    }

    /**
     * @param array<string,mixed> $r
     * @param callable(string):string $h
     */
    private static function installedCard(array $r, callable $h): string
    {
        $rid = (string) ($r['id'] ?? '');
        $rdom = strtolower((string) ($r['domain'] ?? ''));
        $where = $rdom;
        $sub = (string) ($r['subdir'] ?? '');
        if ($sub !== '') {
            $where .= '/' . $sub;
        }
        $appId = (string) ($r['app'] ?? '');
        $logo = KloxoApps::logoSrc($appId);
        $ico = $logo !== ''
            ? '<img class="kloxo-app-logo" src="' . $h($logo) . '" width="32" height="32" alt="">'
            : $h(strtoupper(substr((string) ($r['name'] ?? '?'), 0, 1)));
        $backup = (string) ($r['last_backup'] ?? '');
        $hasBackup = preg_match('/^[0-9]{8}-[0-9]{6}$/', $backup) === 1;
        $backupLine = $hasBackup
            ? '<span class="ka-badge ka-badge-ok">Backup ' . $h($backup) . '</span>'
            : '<span class="ka-badge">No backup yet</span>';

        return '<li class="ka-line ka-inst" data-domain="' . $h($rdom) . '"><div class="ka-inst-head"><div class="ka-ico">' . $ico . '</div><div class="ka-body"><strong>' . $h((string) ($r['name'] ?? '')) . '</strong> <span class="ka-muted">'
            . $h((string) ($r['version'] ?? '')) . '</span><span class="ka-where">'
            . $h($where) . '</span></div><div class="ka-inst-meta">'
            . (($r['db_name'] ?? '') !== '' ? '<span class="ka-muted">Database ' . $h((string) $r['db_name']) . '</span>' : '')
            . $backupLine
            . '</div></div><div class="ka-tiles">'
            . self::tileLink((string) ($r['url'] ?? ''), 'Site', 'globe')
            . self::tileLink((string) ($r['admin_url'] ?? ''), 'Admin', 'user-shield')
            . self::tileButton('Clone', 'copy', 'data-clone="' . $h($rid) . '" data-domain="' . $h($rdom) . '"')
            . self::tileButton('Upgrade', 'arrow-up', 'data-upgrade="' . $h($rid) . '" data-domain="' . $h($rdom) . '"')
            . self::tileButton('Backup', 'box-archive', 'data-backup="' . $h($rid) . '" data-domain="' . $h($rdom) . '"')
            . self::tileButton('Restore', 'clock-rotate-left', 'data-restore="' . $h($rid) . '" data-domain="' . $h($rdom) . '"')
            . self::tileButton('Uninstall', 'trash-can', 'data-remove="' . $h($rid) . '" data-domain="' . $h($rdom) . '"')
            . '</div></li>';
    }

    private static function safeUrl(string $u): string
    {
        return preg_match('#^https?://[^\s"\'<>`\\\\]+$#', $u) === 1 ? $u : '';
    }

    private static function link(string $url, string $text): string
    {
        $u = self::safeUrl($url);
        if ($u === '') {
            return '';
        }

        return '<a class="ka-btn ka-small" href="' . self::h($u) . '" target="_blank" rel="noopener noreferrer" data-kloxo-nobusy="1">' . self::h($text) . '</a> ';
    }

    /** Bundled Font Awesome Free solid icon, already in the panel. */
    private static function fa(string $name): string
    {
        if (preg_match('/^[a-z0-9-]{1,40}$/', $name) !== 1) {
            return '';
        }
        $file = dirname(__DIR__, 2) . '/theme/fontawesome/svgs/solid/' . $name . '.svg';
        $raw = is_file($file) ? (string) file_get_contents($file) : '';
        if (preg_match('/<svg\b([^>]*)>(.*)<\/svg>/s', $raw, $m) !== 1) {
            return '';
        }
        $view = '0 0 512 512';
        if (preg_match('/viewBox="([^"]+)"/', $m[1], $vm) === 1) {
            $view = $vm[1];
        }
        $inner = preg_replace('/<!--.*?-->/s', '', $m[2]);
        if (!is_string($inner) || $inner === '') {
            return '';
        }

        return '<svg viewBox="' . self::h($view) . '" width="22" height="22" aria-hidden="true" focusable="false">' . $inner . '</svg>';
    }

    private static function tileButton(string $label, string $icon, string $attrs): string
    {
        return '<button type="button" class="ka-btn ka-tile" ' . $attrs . '>' . self::fa($icon)
            . '<span>' . self::h($label) . '</span></button>';
    }

    private static function tileLink(string $url, string $label, string $icon): string
    {
        $u = self::safeUrl($url);
        if ($u === '') {
            return '';
        }

        return '<a class="ka-btn ka-tile" href="' . self::h($u) . '" target="_blank" rel="noopener noreferrer" data-kloxo-nobusy="1">'
            . self::fa($icon) . '<span>' . self::h($label) . '</span></a>';
    }

    private static function css(): string
    {
        return <<<'CSS'
<style type="text/css">
.kloxo-apps{--ka-warm:#d97706;box-sizing:border-box;width:100%;margin:6px 0 1.5em;color:var(--ink,#333);font-family:var(--font,Tahoma,Verdana,Arial,sans-serif);font-size:14px;line-height:1.5;text-align:left}
.kloxo-apps.ka-embed{margin-top:14px}
.kloxo-apps *{box-sizing:border-box}
.kloxo-apps .ka-head{display:flex;align-items:center;gap:10px;margin:0 0 4px}
.kloxo-apps h2{font:inherit;font-size:18px;font-weight:700;letter-spacing:-.02em;margin:0;color:var(--ink,#369)}
.kloxo-apps .ka-dom{font-weight:500;color:var(--muted,#666);margin-left:6px}
.kloxo-apps .ka-sub{margin:0 0 12px;font-size:12.5px;color:var(--muted,#666)}
.kloxo-apps .ka-hero{display:flex;justify-content:space-between;gap:18px;align-items:center;margin:8px 0 14px;padding:16px 18px;border-radius:22px;border:1px solid color-mix(in srgb,var(--ka-warm) 28%,var(--line,#dcb));background:
  radial-gradient(640px 180px at 100% 0%, color-mix(in srgb,var(--ka-warm) 18%,transparent), transparent 62%),
  linear-gradient(135deg, color-mix(in srgb,var(--ka-warm) 12%,var(--surface,#fff)), var(--surface,#fff) 52%);box-shadow:var(--shadow,none)}
.kloxo-apps .ka-hero-copy{min-width:0}
.kloxo-apps .ka-kicker{margin:0 0 4px;font-size:11.5px;font-weight:700;letter-spacing:.08em;text-transform:uppercase;color:var(--ka-warm)}
.kloxo-apps .ka-hero-title{margin:0 0 4px;font-size:26px;font-weight:700;letter-spacing:-.035em;color:var(--ink,#333);line-height:1.1}
.kloxo-apps .ka-hero .ka-sub{margin:0 0 10px;max-width:58ch;line-height:1.45}
.kloxo-apps .ka-dest{display:inline-flex;align-items:center;gap:8px;margin:0;padding:6px 10px;border-radius:999px;background:color-mix(in srgb,var(--ka-warm) 12%,var(--surface,#fff));font-size:12.5px}
.kloxo-apps .ka-dest span{color:var(--muted,#666);font-weight:600}
.kloxo-apps .ka-dest strong{color:var(--ink,#333)}
.kloxo-apps .ka-stats{display:flex;gap:8px;flex:none}
body.atlas .kloxo-apps button.ka-stat,.kloxo-apps button.ka-stat{min-width:92px;padding:12px 12px 10px;border-radius:16px;background:color-mix(in srgb,var(--surface,#fff) 88%,transparent) !important;border:1px solid var(--line,#dcb) !important;text-align:center;cursor:pointer;color:var(--ink,#333) !important;box-shadow:none}
body.atlas .kloxo-apps button.ka-stat:hover,.kloxo-apps button.ka-stat:hover{border-color:color-mix(in srgb,var(--ka-warm) 55%,var(--line,#dcb)) !important;background:var(--surface,#fff) !important}
.kloxo-apps .ka-stats strong{display:block;font-size:24px;line-height:1;color:var(--ink,#333)}
.kloxo-apps .ka-stats span{display:block;margin-top:4px;font-size:11.5px;font-weight:600;color:var(--muted,#666)}
.kloxo-apps .ka-tabs{display:inline-flex;padding:3px;gap:3px;border-radius:999px;background:var(--surface-2,#f4f6fa);border:1px solid var(--line,#dcb)}
body.atlas .kloxo-apps .ka-tabs .ka-btn,.kloxo-apps .ka-tabs .ka-btn{border-color:transparent !important;background:transparent !important}
body.atlas .kloxo-apps .ka-tabs .ka-btn.ka-btn-primary,.kloxo-apps .ka-tabs .ka-btn.ka-btn-primary{background:var(--btn-primary,#369) !important;border-color:var(--btn-primary,#369) !important}
.kloxo-apps .ka-cats{display:flex;flex-wrap:wrap;gap:8px;margin:0 0 12px}
.kloxo-apps .ka-cats[hidden],.kloxo-apps .ka-map[hidden]{display:none}
body.atlas .kloxo-apps button.ka-chip,.kloxo-apps button.ka-chip{display:inline-flex;align-items:center;gap:6px;height:32px;min-height:32px;padding:0 12px;border-radius:999px;border:1px solid var(--line-2,#c9a) !important;background:var(--surface,#fff) !important;color:var(--ink,#333) !important;font:inherit;font-size:12.5px;font-weight:600;cursor:pointer}
body.atlas .kloxo-apps button.ka-chip.is-on,.kloxo-apps button.ka-chip.is-on{background:var(--btn-primary,#369) !important;border-color:var(--btn-primary,#369) !important;color:var(--btn-primary-ink,#fff) !important}
.kloxo-apps .ka-count{display:inline-block;min-width:1.2em;margin-left:4px}
.kloxo-apps .ka-scope{display:inline-flex;padding:3px;gap:3px;margin:0 0 12px;border-radius:999px;background:var(--surface-2,#f4f6fa);border:1px solid var(--line,#dcb)}
body.atlas .kloxo-apps button.ka-seg,.kloxo-apps button.ka-seg{height:32px;min-height:32px;padding:0 14px;border:0 !important;border-radius:999px !important;background:transparent !important;color:var(--ink,#333) !important;font:inherit;font-size:13px;font-weight:600;cursor:pointer}
body.atlas .kloxo-apps button.ka-seg.is-on,.kloxo-apps button.ka-seg.is-on{background:var(--btn-primary,#369) !important;color:var(--btn-primary-ink,#fff) !important}
.kloxo-apps .ka-board{display:grid;grid-template-columns:220px minmax(0,1fr);gap:16px;align-items:start}
.kloxo-apps .ka-board-plain,.kloxo-apps .ka-board:has([data-domain-rail][hidden]){grid-template-columns:minmax(0,1fr)}
.kloxo-apps .ka-board-main{min-width:0}
.kloxo-apps .ka-map{display:flex;flex-direction:column;gap:8px;margin:0;position:sticky;top:96px}
body.atlas .kloxo-apps button.ka-map-card,.kloxo-apps button.ka-map-card{display:flex !important;flex-direction:column;align-items:flex-start;justify-content:center;gap:2px;width:100%;min-width:0;min-height:64px;padding:10px 12px;border-radius:14px !important;border:1px solid var(--line,#dcb) !important;background:var(--surface,#fff) !important;color:var(--ink,#333) !important;text-align:left;cursor:pointer;box-shadow:none}
body.atlas .kloxo-apps button.ka-map-card.is-on,.kloxo-apps button.ka-map-card.is-on{border-color:var(--ka-warm) !important;box-shadow:0 0 0 3px color-mix(in srgb,var(--ka-warm) 22%,transparent);background:color-mix(in srgb,var(--ka-warm) 8%,var(--surface,#fff)) !important}
.kloxo-apps .ka-map-name{display:block;max-width:100%;font-size:13.5px;font-weight:700;line-height:1.25;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.kloxo-apps .ka-map-meta{font-size:12px;font-weight:500;color:var(--muted,#666)}
.kloxo-apps .ka-map-logos{display:flex;flex-wrap:wrap;gap:4px;margin-top:6px}
.kloxo-apps .ka-map-logos img{width:18px;height:18px;object-fit:contain;display:block}
.kloxo-apps .ka-group{margin:0 0 14px;padding:14px;border:1px solid var(--line,#dcb);border-radius:18px;background:color-mix(in srgb,var(--surface-2,#f6f7fb) 70%,var(--surface,#fff))}
.kloxo-apps .ka-empty-card{padding:18px 14px;border:1px dashed var(--line,#dcb);border-radius:14px;background:var(--surface,#fff);text-align:center}
.kloxo-apps .ka-empty-card .ka-empty{margin:0 0 10px}
.kloxo-apps .ka-group[hidden]{display:none}
.kloxo-apps .ka-group-head{display:flex;align-items:center;gap:8px;margin:0 0 10px}
.kloxo-apps .ka-group-head h3{margin:0;font:inherit;font-size:15px;font-weight:700}
.kloxo-apps .ka-here{margin-left:auto;padding:2px 8px;border-radius:999px;font-size:11.5px;font-weight:700;color:var(--ka-warm);background:color-mix(in srgb,var(--ka-warm) 14%,transparent)}
.kloxo-apps .ka-install-on{margin:0 0 12px}
.kloxo-apps .ka-pills{display:flex;flex-wrap:wrap;gap:6px;margin:6px 0 0}
.kloxo-apps .ka-pill{display:inline-flex;align-items:center;height:22px;padding:0 8px;border-radius:999px;background:var(--surface-2,#f4f6fa);color:var(--muted,#666);font-size:11.5px;font-weight:600}
@media (max-width:900px){.kloxo-apps .ka-board{grid-template-columns:minmax(0,1fr)}.kloxo-apps .ka-map{position:static;flex-direction:row;overflow-x:auto;padding-bottom:4px}.kloxo-apps .ka-map-card{min-width:168px;flex:0 0 auto}}
@media (max-width:760px){.kloxo-apps .ka-hero{flex-direction:column;align-items:stretch;padding:16px}.kloxo-apps .ka-hero-title{font-size:22px}.kloxo-apps .ka-stats{width:100%}.kloxo-apps .ka-stats .ka-stat{flex:1}.kloxo-apps .ka-top{align-items:stretch}.kloxo-apps .ka-search{flex-basis:100%}}
body.atlas .kloxo-apps a.ka-back,.kloxo-apps a.ka-back{width:34px;min-width:34px;height:34px;min-height:34px;padding:0;border-radius:10px;font-size:20px;line-height:1;font-weight:700}
.kloxo-apps .ka-search{flex:1 1 180px;min-width:140px;height:34px;margin:0;padding:6px 12px;border:1px solid var(--line-2,#c9a);border-radius:999px;background:var(--surface,#fff);color:var(--ink,#333);font:inherit;font-size:13px}
.kloxo-apps .ka-search:focus{outline:2px solid var(--accent,#2d6a3e);outline-offset:1px}
.kloxo-apps [hidden]{display:none !important}
.kloxo-apps .ka-muted{color:var(--muted,#666);font-size:12.5px;font-weight:400}
.kloxo-apps .ka-top{display:flex;flex-wrap:wrap;align-items:center;gap:10px;margin:0 0 12px;position:sticky;top:48px;z-index:3;padding:8px 0;background:color-mix(in srgb,var(--surface,#fff) 92%,transparent)}
.kloxo-apps .ka-lines{display:grid;grid-template-columns:1fr;gap:10px;margin:0;padding:0}
.kloxo-apps .ka-installed{display:flex;flex-direction:column;gap:10px;margin:0;padding:0;list-style:none}
@media (min-width:640px){.kloxo-apps .ka-lines{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media (min-width:980px){.kloxo-apps .ka-lines{grid-template-columns:repeat(3,minmax(0,1fr))}}
.kloxo-apps .ka-line{position:relative;display:flex;align-items:center;gap:12px;background:var(--surface,#fff);border:1px solid var(--line,#dcb);border-radius:18px;padding:14px;box-shadow:var(--shadow,none)}
.kloxo-apps .ka-line.ka-app{display:grid;grid-template-columns:minmax(0,1fr);grid-template-areas:"preview" "body" "go";align-items:start;gap:0;min-height:0;padding:0 0 12px;overflow:hidden}
.kloxo-apps .ka-preview{grid-area:preview;position:relative;height:112px;background:var(--surface-2,#eef1f6);overflow:hidden}
.kloxo-apps .ka-preview img{display:block;width:100%;height:100%;object-fit:cover;object-position:top center}
.kloxo-apps .ka-line.ka-app .ka-ico{position:absolute;left:12px;top:84px;z-index:1;width:48px;height:48px;border-radius:14px;box-shadow:0 4px 12px color-mix(in srgb,var(--ink,#333) 12%,transparent)}
.kloxo-apps .ka-line.ka-app .ka-ico .kloxo-app-logo{width:28px;height:28px}
.kloxo-apps .ka-line.ka-app .ka-body{grid-area:body;padding:28px 14px 0}
.kloxo-apps .ka-line.ka-app .ka-body > p:not(.ka-pills){display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden;min-height:2.6em;color:var(--muted,#666);font-size:13px}
.kloxo-apps .ka-line.ka-app .ka-btn.ka-btn-primary{grid-area:go;width:calc(100% - 28px);margin:12px 14px 0;justify-self:stretch}
.kloxo-apps .ka-line.ka-feature{grid-column:1 / -1;grid-template-columns:minmax(240px,1.15fr) 56px minmax(0,1fr) auto;grid-template-areas:"cover ico body go";align-items:center;gap:14px;min-height:168px;padding:12px;overflow:hidden;background:linear-gradient(115deg, color-mix(in srgb,var(--ka-warm) 12%,var(--surface,#fff)), var(--surface,#fff) 48%)}
.kloxo-apps .ka-cover{grid-area:cover;width:100%;height:156px;object-fit:cover;object-position:top left;border-radius:14px;border:1px solid var(--line,#dcb);background:var(--surface-2,#f4f6fa)}
.kloxo-apps .ka-line.ka-feature .ka-ico{grid-area:ico;position:static;width:56px;height:56px;box-shadow:none}
.kloxo-apps .ka-line.ka-feature .ka-body{grid-area:body;padding:0}
.kloxo-apps .ka-line.ka-feature .ka-btn.ka-btn-primary{grid-area:go}
.kloxo-apps .ka-line.ka-feature .ka-body > p:not(.ka-pills){display:block;min-height:0;color:var(--ink,#333);font-size:14px;-webkit-line-clamp:unset}
.kloxo-apps .ka-line.ka-feature .ka-btn.ka-btn-primary{width:auto;min-width:112px;margin:0}
.kloxo-apps .ka-line.ka-app:hover{border-color:color-mix(in srgb,var(--ka-warm) 50%,var(--line,#dcb));box-shadow:0 12px 28px color-mix(in srgb,var(--ink,#333) 8%,transparent)}
.kloxo-apps .ka-line .ka-body{flex:1 1 auto;min-width:0}
.kloxo-apps .ka-line h3{margin:0 0 2px;font:inherit;font-size:15px;font-weight:700}
.kloxo-apps .ka-line.ka-feature h3{font-size:22px}
.kloxo-apps .ka-line p{margin:0 0 2px}
.kloxo-apps .ka-line .ka-btn.ka-btn-primary,.kloxo-apps .ka-line .ka-actions{flex:none}
@media (max-width:760px){.kloxo-apps .ka-line.ka-feature{grid-template-columns:52px 1fr;grid-template-areas:"cover cover" "ico body" "go go"}.kloxo-apps .ka-cover{height:132px}.kloxo-apps .ka-line.ka-feature .ka-btn.ka-btn-primary{width:100%}}
.kloxo-apps .ka-line .ka-actions{display:flex;flex-wrap:wrap;gap:6px;justify-content:flex-end;align-items:center}
body.atlas .kloxo-apps .ka-line button.ka-info,.kloxo-apps .ka-line button.ka-info{position:absolute !important;top:10px;right:10px;z-index:2;flex:none;background:color-mix(in srgb,var(--surface,#fff) 88%,transparent) !important}
body.atlas .kloxo-apps .ka-line.ka-feature button.ka-info,.kloxo-apps .ka-line.ka-feature button.ka-info{left:18px;right:auto;top:18px}
.kloxo-apps .ka-steps{margin:8px 0 12px;padding-left:1.3em}
.kloxo-apps .ka-steps li{margin:0 0 6px}
.kloxo-apps .ka-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(220px,1fr));gap:10px}
.kloxo-apps .ka-card,.kloxo-apps .ka-panel{background:var(--surface,#fff);border:1px solid var(--line,#dcb);border-radius:14px;box-shadow:var(--shadow,none);padding:16px}
.kloxo-apps .ka-panel{margin:0 0 16px;max-width:720px}
.kloxo-apps .ka-panel.ka-manage{max-width:none;width:100%;padding:0;border:0;background:transparent;box-shadow:none}
.kloxo-apps .ka-manage > h3{margin:0 0 10px;font-size:18px}
.kloxo-apps .ka-card{display:grid;grid-template-columns:44px 1fr;gap:4px 12px;align-items:start}
.kloxo-apps .ka-card.ka-app{cursor:pointer;border-radius:15px;padding:10px 12px 10px 10px;transition:border-color .16s,box-shadow .16s,background .16s}
.kloxo-apps .ka-card.ka-app:hover,.kloxo-apps .ka-card.ka-app:focus-visible{border-color:color-mix(in srgb,var(--btn-primary,#369) 40%,var(--line,#dcb));box-shadow:var(--shadow,0 6px 18px rgba(20,24,40,.08));outline:none}
.kloxo-apps .ka-card .ka-btn{grid-column:1 / -1;justify-self:start;margin-top:8px}
.kloxo-apps .ka-ico{width:44px;height:44px;border-radius:13px;display:flex;align-items:center;justify-content:center;background:var(--surface,#fff);border:1px solid var(--line,#dcb);overflow:hidden}
.kloxo-apps .ka-ico .kloxo-app-logo{width:28px;height:28px;object-fit:contain;display:block}
.kloxo-apps .ka-card h3,.kloxo-apps .ka-panel h3{margin:0 0 4px;font:inherit;font-size:15px;font-weight:700;color:var(--ink,#333);border:0;padding:0}
.kloxo-apps .ka-card p{margin:0 0 4px;color:var(--ink,#333)}
.kloxo-apps .ka-card p.ka-muted{color:var(--muted,#666)}
.kloxo-apps .ka-installed{list-style:none;margin:8px 0 0;padding:0;width:100%}
.kloxo-apps .ka-installed .ka-inst{display:block;width:100%;padding:14px;border-radius:18px;background:var(--surface,#fff)}
.kloxo-apps .ka-inst-head{display:flex;align-items:center;gap:12px;margin:0 0 12px}
.kloxo-apps .ka-inst .ka-ico{width:52px;height:52px;border-radius:16px;flex:none}
.kloxo-apps .ka-inst .ka-body{flex:1 1 auto}
.kloxo-apps .ka-inst .ka-body strong{font-size:16px}
.kloxo-apps .ka-inst-meta{display:flex;flex-direction:column;align-items:flex-end;gap:6px;flex:none;text-align:right}
.kloxo-apps .ka-where{display:block;margin-top:2px;font:600 12.5px ui-monospace,Menlo,Consolas,monospace;color:var(--ink,#333)}
.kloxo-apps .ka-badge{display:inline-flex;margin:0;padding:2px 8px;border-radius:999px;font-size:11.5px;font-weight:700;color:var(--muted,#666);background:var(--surface-2,#f4f6fa)}
.kloxo-apps .ka-badge-ok{color:var(--ok,#2d6a3e);background:color-mix(in srgb,var(--ok,#2d6a3e) 12%,var(--surface,#fff))}
.kloxo-apps .ka-form-head{display:flex;align-items:center;gap:12px;margin:0 0 16px;padding-bottom:14px;border-bottom:1px solid var(--line,#dcb)}
.kloxo-apps .ka-form-head h3{margin:0}
.kloxo-apps .ka-form-head .ka-ico{width:52px;height:52px;border-radius:16px}
@media (max-width:640px){.kloxo-apps .ka-inst-head{flex-wrap:wrap}.kloxo-apps .ka-inst-meta{align-items:flex-start;text-align:left;width:100%}}
body.atlas .kloxo-apps button.ka-tile[data-remove],.kloxo-apps button.ka-tile[data-remove]{color:var(--bad,#b3261e) !important;border-color:color-mix(in srgb,var(--bad,#b3261e) 35%,var(--line,#dcb)) !important}
.kloxo-apps .ka-tiles{display:grid;grid-template-columns:repeat(auto-fit,minmax(92px,1fr));gap:8px;width:100%}
body.atlas .kloxo-apps a.ka-btn.ka-tile,body.atlas .kloxo-apps button.ka-btn.ka-tile,.kloxo-apps a.ka-btn.ka-tile,.kloxo-apps button.ka-btn.ka-tile{display:flex !important;flex-direction:column;align-items:center;justify-content:center;gap:6px;width:100%;min-height:84px;padding:10px 6px;border-radius:8px !important;font-size:12.5px}
.kloxo-apps .ka-tile svg{display:block;width:22px;height:22px}
.kloxo-apps .ka-tile span{display:block;line-height:1.2}
@media (max-width:760px){.kloxo-apps .ka-tiles{grid-template-columns:repeat(4,minmax(0,1fr))}}
@media (max-width:420px){.kloxo-apps .ka-tiles{grid-template-columns:repeat(2,minmax(0,1fr))}}
.kloxo-apps .ka-row{margin:0 0 14px}
.kloxo-apps .ka-row label{display:block;font-weight:600;margin:0 0 4px;color:var(--ink,#333)}
.kloxo-apps .ka-row input[type=text],.kloxo-apps .ka-row input[type=email],.kloxo-apps .ka-row input[type=password]{width:100%;max-width:420px;height:36px;padding:6px 10px;border:1px solid var(--line-2,#c9a);border-radius:8px;background:var(--surface,#fff);color:var(--ink,#333);font:inherit}
.kloxo-apps .ka-row input:focus{outline:2px solid var(--accent,#2d6a3e);outline-offset:1px}
.kloxo-apps .ka-where{display:flex;align-items:center;gap:6px;flex-wrap:wrap}
.kloxo-apps .ka-where span{color:var(--muted,#666)}
.kloxo-apps .ka-where input{flex:1 1 220px;max-width:320px !important}
.kloxo-apps .ka-pass{display:flex;gap:8px;align-items:center;flex-wrap:wrap}
.kloxo-apps .ka-pass input{flex:1 1 220px}
body.atlas .kloxo-apps .ka-btn.ka-icon,.kloxo-apps .ka-btn.ka-icon{min-width:34px;padding:3px 9px}
.kloxo-apps .ka-btn.ka-icon svg{display:block}
.kloxo-apps .ka-help{margin:4px 0 0;font-size:12.5px;color:var(--muted,#666)}
.kloxo-apps .ka-err{margin:4px 0 0;font-size:12.5px;font-weight:600;color:var(--bad,#b3261e)}
.kloxo-apps .ka-err:empty{display:none}
.kloxo-apps .ka-block{margin:10px 0 0;padding:10px 12px;border:1px solid var(--bad,#b3261e);border-radius:10px;background:var(--surface,#fff)}
.kloxo-apps .ka-block[hidden]{display:none}
.kloxo-apps .ka-block-title{margin:0 0 6px;font-weight:700;color:var(--bad,#b3261e)}
.kloxo-apps .ka-block ul{margin:0;padding:0 0 0 18px}
.kloxo-apps .ka-block li{margin:0 0 4px}
.kloxo-apps .ka-note{margin:0 0 10px;font-weight:600}
.kloxo-apps .ka-note[hidden]{display:none}
.kloxo-apps .ka-note.ka-note-bad{color:var(--bad,#b3261e)}
.kloxo-apps .ka-submit{margin-top:6px;display:flex;gap:14px;align-items:center;flex-wrap:wrap}
body.atlas .kloxo-apps .ka-btn,.kloxo-apps .ka-btn{display:inline-flex;align-items:center;justify-content:center;height:auto;min-height:34px;padding:7px 16px;border-radius:999px;font:inherit;font-size:13px;font-weight:600;line-height:1.3;cursor:pointer;text-decoration:none;
  color:var(--ink,#333) !important;background:var(--surface,#fff) !important;border:1px solid var(--line-2,#c9a) !important;box-shadow:none}
body.atlas .kloxo-apps .ka-btn:hover,.kloxo-apps .ka-btn:hover{background:var(--btn-primary-tint,#eef) !important;text-decoration:none}
body.atlas .kloxo-apps .ka-btn.ka-btn-primary,.kloxo-apps .ka-btn.ka-btn-primary{color:var(--btn-primary-ink,#fff) !important;background:var(--btn-primary,#369) !important;border-color:var(--btn-primary,#369) !important}
body.atlas .kloxo-apps .ka-btn.ka-btn-primary:hover{background:var(--btn-primary-hover,#258) !important;border-color:var(--btn-primary-hover,#258) !important}
body.atlas .kloxo-apps .ka-btn.ka-small,.kloxo-apps .ka-btn.ka-small{min-height:28px;padding:3px 12px;font-size:12px}
body.atlas .kloxo-apps .ka-btn.ka-link{border:0 !important;background:transparent !important;padding:4px 0;margin:0 0 10px;color:var(--muted,#666) !important}
.kloxo-apps .ka-btn[disabled]{opacity:.55;cursor:not-allowed}
.kloxo-apps .ka-bar{position:relative;height:12px;border-radius:999px;background:var(--surface-2,#eee);border:1px solid var(--line,#ddd);overflow:hidden;margin:12px 0 10px}
.kloxo-apps .ka-bar>span{display:block;height:100%;width:0;border-radius:999px;background:var(--accent,#2d6a3e);transition:width .6s ease}
.kloxo-apps .ka-bar.ka-wait>span{background-image:linear-gradient(90deg,rgba(255,255,255,0) 0,rgba(255,255,255,.35) 50%,rgba(255,255,255,0) 100%);background-size:200% 100%;animation:ka-slide 1.4s linear infinite}
@keyframes ka-slide{from{background-position:200% 0}to{background-position:-200% 0}}
.kloxo-apps .ka-label{margin:0 0 6px;font-weight:600}
.kloxo-apps .ka-fail{border-left:4px solid var(--bad,#b3261e)}
.kloxo-apps .ka-fail [data-error]{font-weight:600;color:var(--bad,#b3261e);margin:6px 0}
.kloxo-apps .ka-ok{border-left:4px solid var(--ok,#2d6a3e)}
.kloxo-apps .ka-cred{display:grid;grid-template-columns:max-content 1fr;gap:6px 16px;margin:12px 0}
.kloxo-apps .ka-cred dt{color:var(--muted,#666)}
.kloxo-apps .ka-cred dd{margin:0;word-break:break-all}
.kloxo-apps .ka-cred code{font:600 13px ui-monospace,Menlo,Consolas,monospace;background:var(--surface-2,#f4f4f4);padding:2px 6px;border-radius:6px}
.kloxo-apps .ka-warn{margin:0 0 10px;padding-left:1.2em;color:var(--warn,#8a5a00);font-size:12.5px}
.kloxo-apps .ka-warn:empty{display:none}
.kloxo-apps .ka-empty{color:var(--muted,#666)}
.kloxo-apps .ka-card{position:relative}
.kloxo-apps .ka-card .ka-body{padding-right:30px}
body.atlas .kloxo-apps button.ka-info,.kloxo-apps button.ka-info{position:absolute;top:10px;right:10px;width:30px !important;height:30px !important;min-width:0 !important;min-height:0 !important;padding:0 !important;margin:0;border-radius:50% !important;display:inline-flex !important;align-items:center;justify-content:center;cursor:pointer;
  color:var(--muted,#666) !important;background:transparent !important;border:1px solid transparent !important;box-shadow:none}
body.atlas .kloxo-apps button.ka-info:hover,.kloxo-apps button.ka-info:hover,.kloxo-apps button.ka-info:focus-visible{color:var(--btn-primary,#369) !important;background:var(--btn-primary-tint,#eef) !important;border-color:var(--line-2,#c9a) !important}
.kloxo-apps .ka-info svg,.kloxo-apps .ka-m-x svg,.kloxo-apps .ka-m-nav svg{display:block;flex:none}
.kloxo-apps .ka-modal{position:fixed;inset:0;z-index:100000;display:flex;align-items:center;justify-content:center;padding:20px;background:rgba(10,12,22,.58);-webkit-backdrop-filter:blur(4px);backdrop-filter:blur(4px)}
.kloxo-apps .ka-m-card{width:min(980px,100%);max-height:calc(100vh - 40px);overflow:auto;display:flex;flex-direction:column;background:var(--surface,#fff);color:var(--ink,#333);border:1px solid var(--line,#dcb);border-radius:18px;box-shadow:0 24px 80px rgba(0,0,0,.38);outline:none}
.kloxo-apps .ka-m-head{display:flex;justify-content:space-between;gap:12px;align-items:flex-start;padding:16px 18px 10px}
.kloxo-apps .ka-m-head h3{margin:0;font-size:17px}
.kloxo-apps .ka-m-head p{margin:2px 0 0}
body.atlas .kloxo-apps button.ka-m-x,.kloxo-apps button.ka-m-x{flex:none;width:32px !important;height:32px !important;min-width:0 !important;min-height:0 !important;padding:0 !important;margin:0;border-radius:50% !important;display:inline-flex !important;align-items:center;justify-content:center;cursor:pointer;
  color:var(--muted,#666) !important;background:transparent !important;border:1px solid var(--line-2,#c9a) !important;box-shadow:none}
body.atlas .kloxo-apps button.ka-m-x:hover,.kloxo-apps button.ka-m-x:hover{background:var(--btn-primary-tint,#eef) !important;color:var(--ink,#333) !important}
.kloxo-apps .ka-m-view{position:relative;padding:0 18px}
.kloxo-apps .ka-strip{position:relative;display:flex;gap:14px;overflow-x:auto;overflow-y:hidden;scroll-snap-type:x mandatory;scroll-behavior:smooth;overscroll-behavior-x:contain;padding:4px 0 10px;scrollbar-width:thin;outline:none}
.kloxo-apps .ka-strip:focus-visible{outline:2px solid var(--accent,#2d6a3e);outline-offset:2px;border-radius:8px}
.kloxo-apps .ka-shot{flex:0 0 84%;margin:0;scroll-snap-align:start}
.kloxo-apps .ka-shot img{display:block;width:100%;height:auto;aspect-ratio:auto;border-radius:10px;border:1px solid var(--line,#ddd);background:var(--surface-2,#f4f4f4)}
.kloxo-apps .ka-shot figcaption{display:flex;justify-content:space-between;gap:12px;margin:8px 2px 0;font-size:13px;font-weight:600;color:var(--ink,#333)}
.kloxo-apps .ka-shot figcaption .ka-muted{flex:none}
body.atlas .kloxo-apps button.ka-m-nav,.kloxo-apps button.ka-m-nav{position:absolute;top:34%;z-index:2;width:36px !important;height:36px !important;min-width:0 !important;min-height:0 !important;padding:0 !important;margin:0;border-radius:50% !important;display:inline-flex !important;align-items:center;justify-content:center;cursor:pointer;
  color:var(--ink,#333) !important;background:var(--surface,#fff) !important;border:1px solid var(--line-2,#c9a) !important;box-shadow:0 4px 16px rgba(0,0,0,.25)}
.kloxo-apps .ka-m-prev{left:26px}.kloxo-apps .ka-m-next{right:26px}
.kloxo-apps .ka-m-nav[disabled]{opacity:0;pointer-events:none}
.kloxo-apps .ka-m-dots{display:flex;justify-content:center;gap:7px;padding:0 0 4px}
.kloxo-apps .ka-m-dots i{width:7px;height:7px;border-radius:50%;background:var(--line-2,#c9a);transition:background .2s,transform .2s}
.kloxo-apps .ka-m-dots i.on{background:var(--btn-primary,#369);transform:scale(1.3)}
.kloxo-apps .ka-m-foot{display:flex;justify-content:space-between;gap:14px;align-items:center;flex-wrap:wrap;padding:10px 18px 18px}
.kloxo-apps .ka-m-foot p{margin:0;flex:1 1 320px;color:var(--ink,#333)}
.kloxo-apps .ka-m-actions{display:flex;gap:8px;flex-wrap:wrap}
.kloxo-apps.ka-portal{width:0;height:0;margin:0;overflow:visible}
@media (max-width:640px){.kloxo-apps .ka-modal{padding:8px}.kloxo-apps .ka-shot{flex-basis:92%}.kloxo-apps button.ka-m-nav,body.atlas .kloxo-apps button.ka-m-nav{display:none !important}}
@media (prefers-reduced-motion:reduce){.kloxo-apps .ka-bar>span{transition:none}.kloxo-apps .ka-bar.ka-wait>span{animation:none}.kloxo-apps .ka-strip{scroll-behavior:auto}.kloxo-apps .ka-m-dots i{transition:none}}
</style>
CSS;
    }

    private static function js(): string
    {
        return <<<'JS'
<script>
(function () {
  'use strict';
  var root = document.querySelector('.kloxo-apps');
  if (!root || root.getAttribute('data-ready')) { return; }
  root.setAttribute('data-ready', '1');
  var ep = root.getAttribute('data-endpoint'), domain = root.getAttribute('data-domain');
  var token = function () { return String(window.kloxoCsrfToken || root.getAttribute('data-token') || ''); };
  var key = 'kloxo-apps-job:' + domain;
  var views = root.querySelectorAll('.ka-view');
  var current = null, lastPass = '', timer = null, polling = 0, pendingUn = null;
  function q(sel, ctx) { return (ctx || root).querySelector(sel); }
  function show(name) {
    for (var i = 0; i < views.length; i++) { views[i].hidden = views[i].getAttribute('data-view') !== name; }
    var top = q('.ka-top'); if (top) { top.hidden = name !== 'list'; }
    var hero = q('.ka-hero'); if (hero) { hero.hidden = name !== 'list'; }
    var cats = q('[data-cats]');
    if (cats && name !== 'list') { cats.hidden = true; }
    if (name === 'list') { syncChrome(); }
    if (name === 'form' || name === 'list') { window.scrollTo({ top: root.getBoundingClientRect().top + window.pageYOffset - 80, behavior: 'smooth' }); }
  }
  function safeUrl(u) { return /^https?:\/\/[^\s"'<>]+$/.test(String(u || '')) ? u : ''; }
  function clearErrors(form) { var e = form.querySelectorAll('.ka-err'); for (var i = 0; i < e.length; i++) { e[i].textContent = ''; } hideBlock(form); }
  function setErr(form, name, msg) { var e = form.querySelector('.ka-err[data-for="' + name + '"]'); if (e) { e.textContent = msg; } }
  function hideBlock(form) { var box = form.querySelector('[data-block]'); if (box) { box.hidden = true; } }
  function manageMsg(text, bad) {
    var el = q('[data-manage-msg]'); if (!el) { return; }
    el.textContent = text || '';
    el.hidden = !text;
    el.className = bad ? 'ka-note ka-note-bad' : 'ka-note';
  }
  function rowDomain(btn) { return btn.getAttribute('data-domain') || root.getAttribute('data-domain') || ''; }
  function showBlock(form, title, reasons) {
    var box = form.querySelector('[data-block]'); if (!box) { return; }
    var head = box.querySelector('[data-block-title]'); var list = box.querySelector('[data-block-reasons]');
    if (head) { head.textContent = title; }
    if (list) {
      list.textContent = '';
      (reasons || []).forEach(function (t) { var li = document.createElement('li'); li.textContent = String(t); list.appendChild(li); });
    }
    box.hidden = !(reasons && reasons.length);
  }
  function formFor(app) { return q('form[data-app="' + app + '"]'); }
  function showForm(app) {
    var forms = root.querySelectorAll('form.ka-form'); current = app;
    for (var i = 0; i < forms.length; i++) { forms[i].hidden = forms[i].getAttribute('data-app') !== app; }
    show('form');
    var f = formFor(app); if (f) { hideBlock(f); var first = f.querySelector('input:not([type=hidden])'); if (first) { first.focus({ preventScroll: true }); } }
    if (!f) { return; }
    post({ act: 'preflight', domain: domain, app: app }).then(function (r) {
      if (current !== app || !f) { return; }
      if (r && r.ok) { return; }
      var reasons = (r && r.reasons && r.reasons.length) ? r.reasons : [(r && r.error) || 'The install requirements could not be checked.'];
      showBlock(f, 'This app cannot be installed on this site yet.', reasons);
    }).catch(function () {
      if (current === app && f) { showBlock(f, 'This app cannot be installed on this site yet.', ['The panel did not answer. Check your connection and try again.']); }
    });
  }
  function post(data) {
    var body = new FormData(); body.append('frm_token', token());
    Object.keys(data).forEach(function (k) { body.append(k, data[k]); });
    return fetch(ep, { method: 'POST', body: body, credentials: 'same-origin', cache: 'no-store' }).then(function (r) { return r.json(); });
  }
  function setProgress(s) {
    var pct = Math.max(0, Math.min(100, s.percent | 0)), bar = q('.ka-bar');
    q('[data-bar]').style.width = pct + '%'; bar.setAttribute('aria-valuenow', String(pct));
    bar.className = 'ka-bar' + (pct >= 55 && pct < 97 ? ' ka-wait' : '');
    q('[data-label]').textContent = s.label || 'Working';
    q('[data-run-title]').textContent = 'Installing ' + (s.name || '');
  }
  function finishOk(s) {
    try { sessionStorage.removeItem(key); } catch (e) {}
    q('[data-done-title]').textContent = (s.name || 'The app') + ' is installed';
    var site = safeUrl(s.url), adm = safeUrl(s.admin_url);
    var a = q('[data-site-link]'); a.textContent = site; a.href = site || '#';
    var b = q('[data-admin-link]'); b.textContent = adm; b.href = adm || '#';
    q('[data-open-site]').href = site || '#'; q('[data-open-admin]').href = adm || '#';
    q('[data-admin-user]').textContent = s.admin_user || '';
    var hasDb = !!s.db_name; q('[data-db-dt]').hidden = !hasDb; q('[data-db-dd]').hidden = !hasDb;
    q('[data-db-name]').textContent = s.db_name || '';
    var has = lastPass !== ''; q('[data-pass]').textContent = has ? lastPass : 'the password you chose in the form';
    q('[data-copy]').hidden = !has;
    var w = q('[data-warnings]'); w.textContent = '';
    (s.warnings || []).forEach(function (t) { var li = document.createElement('li'); li.textContent = String(t); w.appendChild(li); });
    show('done');
  }
  function finishFail(s) {
    try { sessionStorage.removeItem(key); } catch (e) {}
    q('[data-error]').textContent = s.error || 'The install failed.';
    show('error');
  }
  function poll(id) {
    window.clearTimeout(timer); var mine = ++polling;
    (function tick() {
      fetch(ep + '?act=status&job=' + encodeURIComponent(id), { credentials: 'same-origin', cache: 'no-store' })
        .then(function (r) { return r.json(); })
        .then(function (s) {
          if (mine !== polling) { return; }
          if (!s || !s.ok) { finishFail({ error: (s && s.error) || 'The install status could not be read.' }); return; }
          setProgress(s);
          if (s.state === 'done') { finishOk(s); } else if (s.state === 'failed') { finishFail(s); }
          else { timer = window.setTimeout(tick, 1500); }
        })
        .catch(function () { if (mine === polling) { timer = window.setTimeout(tick, 3000); } });
    })();
  }
  function copyText(text, done) {
    if (navigator.clipboard && window.isSecureContext) { navigator.clipboard.writeText(text).then(done, function () {}); return; }
    var ta = document.createElement('textarea'); ta.value = text; ta.style.position = 'fixed'; ta.style.opacity = '0';
    document.body.appendChild(ta); ta.select();
    try { if (document.execCommand('copy')) { done(); } } catch (e) {}
    document.body.removeChild(ta);
  }
  function flash(btn) {
    return function () {
      var old = Array.prototype.slice.call(btn.childNodes); btn.textContent = 'Copied';
      window.setTimeout(function () { btn.textContent = ''; old.forEach(function (n) { btn.appendChild(n); }); }, 2000);
    };
  }
  function newPassword(n) {
    var sets = ['abcdefghijkmnpqrstuvwxyz', 'ABCDEFGHJKLMNPQRSTUVWXYZ', '23456789', '!@#$%&*'], all = sets.join(''), out;
    function pick(str) { var lim = 256 - (256 % str.length), b = new Uint8Array(1); do { crypto.getRandomValues(b); } while (b[0] >= lim); return str.charAt(b[0] % str.length); }
    do { out = ''; for (var i = 0; i < n; i++) { out += pick(all); } }
    while (!sets.every(function (st) { return new RegExp('[' + st + ']').test(out); }));
    return out;
  }
  function begin(form) {
    clearErrors(form);
    var btn = form.querySelector('button[type=submit]'); btn.disabled = true;
    var data = { act: 'start', domain: domain, app: form.getAttribute('data-app'), subdir: (form.elements.subdir.value || '').trim() };
    var els = form.elements;
    for (var i = 0; i < els.length; i++) { var n = els[i].name || ''; var m = /^f\[(.+)\]$/.exec(n); if (m) { data['f[' + m[1] + ']'] = els[i].value; } }
    var pw = form.querySelector('input[type=password]'); lastPass = pw ? pw.value : '';
    post(data).then(function (r) {
      btn.disabled = false;
      if (r && r.ok && r.job) {
        try { sessionStorage.setItem(key, r.job); } catch (e) {}
        setProgress({ percent: 0, label: 'Waiting to start', name: '' }); show('run'); poll(r.job); return;
      }
      var fe = (r && r.field_errors) || {}, any = false;
      Object.keys(fe).forEach(function (k) { setErr(form, k, String(fe[k])); any = true; });
      var reasons = (r && r.reasons && r.reasons.length) ? r.reasons : [];
      if (!reasons.length && !any) { reasons = [(r && r.error) || 'The install could not be started.']; }
      if (reasons.length) {
        showBlock(form, ((form.querySelector('h3') || {}).textContent || 'This app').replace(/^Install\s+/, '') + ' was not installed.', reasons);
      }
      if (!reasons.length) {
        setErr(form, '_form', (r && r.error) || 'The install could not be started.');
      }
    }).catch(function () { btn.disabled = false; showBlock(form, 'This app was not installed.', ['The panel did not answer. Check your connection and try again.']); });
  }
  root.addEventListener('click', function (ev) {
    var t = ev.target; if (!(t instanceof Element)) { return; }
    var inf = t.closest('[data-info]');
    if (inf) { openInfo(inf.getAttribute('data-info'), inf); return; }
    var inst = t.closest('[data-install]');
    if (inst) { showForm(inst.getAttribute('data-install')); return; }
    var cl = t.closest('[data-clone]');
    if (cl) {
      var cid = cl.getAttribute('data-clone') || '';
      if (!/^[a-f0-9]{12}$/.test(cid)) { return; }
      var folder = window.prompt('Folder for the copy (empty uses the site root):', 'staging');
      if (folder === null) { return; }
      if (!window.confirm('Clone this app into that folder? A new database is created when the app uses one.')) { return; }
      cl.disabled = true;
      post({ act: 'clone', domain: rowDomain(cl), id: cid, dest_domain: rowDomain(cl), subdir: folder, confirm: '1' }).then(function (r) {
        if (r && r.ok) { window.location.reload(); return; }
        cl.disabled = false;
        window.alert((r && r.error) || 'The clone failed.');
      }).catch(function () { cl.disabled = false; window.alert('The panel did not answer. Check your connection and try again.'); });
      return;
    }
    var up = t.closest('[data-upgrade]');
    if (up) {
      var uid = up.getAttribute('data-upgrade') || '';
      if (!/^[a-f0-9]{12}$/.test(uid)) { return; }
      if (!window.confirm('Upgrade this app? A backup is taken first, and it is restored if the upgrade fails.')) { return; }
      up.disabled = true;
      post({ act: 'upgrade', domain: rowDomain(up), id: uid, confirm: '1' }).then(function (r) {
        if (r && r.ok) { window.location.reload(); return; }
        up.disabled = false;
        window.alert((r && r.error) || 'The upgrade failed.');
      }).catch(function () { up.disabled = false; window.alert('The panel did not answer. Check your connection and try again.'); });
      return;
    }
    var bk = t.closest('[data-backup]');
    if (bk) {
      var bid = bk.getAttribute('data-backup') || '';
      if (!/^[a-f0-9]{12}$/.test(bid)) { return; }
      bk.disabled = true;
      manageMsg('Backing up…', false);
      post({ act: 'backup', domain: rowDomain(bk), id: bid }).then(function (r) {
        bk.disabled = false;
        if (r && r.ok) { manageMsg('Backup saved.', false); return; }
        manageMsg((r && r.error) || 'The backup failed.', true);
      }).catch(function () { bk.disabled = false; manageMsg('The panel did not answer. Check your connection and try again.', true); });
      return;
    }
    var rs = t.closest('[data-restore]');
    if (rs) {
      var sid = rs.getAttribute('data-restore') || '';
      if (!/^[a-f0-9]{12}$/.test(sid)) { return; }
      if (!window.confirm('Restore the last backup? The current files and database will be replaced.')) { return; }
      rs.disabled = true;
      post({ act: 'restore', domain: rowDomain(rs), id: sid, confirm: '1' }).then(function (r) {
        if (r && r.ok) { window.location.reload(); return; }
        rs.disabled = false;
        window.alert((r && r.error) || 'The restore failed.');
      }).catch(function () { rs.disabled = false; window.alert('The panel did not answer. Check your connection and try again.'); });
      return;
    }
    var jump = t.closest('[data-jump]');
    if (jump) {
      var dest = jump.getAttribute('data-jump') || 'catalog';
      if (dest === 'account' || dest === 'manage') {
        showTab('manage');
        if (dest === 'account') { setScope('account'); }
      } else {
        showTab('catalog');
      }
      return;
    }
    var tab = t.closest('[data-tab]');
    if (tab) {
      showTab(tab.getAttribute('data-tab') || 'catalog');
      return;
    }
    var scopeBtn = t.closest('[data-scope]');
    if (scopeBtn && scopeBtn.tagName === 'BUTTON') {
      setScope(scopeBtn.getAttribute('data-scope') || 'domain');
      return;
    }
    var pickBtn = t.closest('[data-pick]');
    if (pickBtn) {
      var pick = pickBtn.getAttribute('data-pick') || '';
      var chips = root.querySelectorAll('[data-pick]');
      for (var ci = 0; ci < chips.length; ci++) {
        var pon = (chips[ci].getAttribute('data-pick') || '') === pick;
        chips[ci].className = pon ? 'ka-map-card is-on' : 'ka-map-card';
        chips[ci].setAttribute('aria-pressed', pon ? 'true' : 'false');
      }
      filterApps();
      return;
    }
    var catBtn = t.closest('[data-cat]');
    if (catBtn && catBtn.tagName === 'BUTTON') {
      var cat = catBtn.getAttribute('data-cat') || '';
      var catBtns = root.querySelectorAll('button[data-cat]');
      for (var cti = 0; cti < catBtns.length; cti++) {
        var con = (catBtns[cti].getAttribute('data-cat') || '') === cat;
        catBtns[cti].className = con ? 'ka-chip is-on' : 'ka-chip';
        catBtns[cti].setAttribute('aria-pressed', con ? 'true' : 'false');
      }
      filterApps();
      return;
    }
    if (t.closest('[data-un-cancel]')) { pendingUn = null; show('list'); return; }
    if (t.closest('[data-un-confirm]')) {
      if (!pendingUn) { return; }
      var cfm = t.closest('[data-un-confirm]');
      cfm.disabled = true;
      post({ act: 'remove', domain: pendingUn.domain, id: pendingUn.id, confirm: '1' }).then(function (r) {
        if (r && r.ok) { window.location.reload(); return; }
        cfm.disabled = false;
        var err = q('[data-un-err]'); if (err) { err.textContent = (r && r.error) || 'The app could not be uninstalled.'; }
      }).catch(function () { cfm.disabled = false; var err = q('[data-un-err]'); if (err) { err.textContent = 'The panel did not answer. Check your connection and try again.'; } });
      return;
    }
    var rm = t.closest('[data-remove]');
    if (rm) {
      var rid = rm.getAttribute('data-remove') || '';
      var rdom = rm.getAttribute('data-domain') || root.getAttribute('data-domain') || '';
      if (!/^[a-f0-9]{12}$/.test(rid) || !/^[a-z0-9.-]{1,253}$/.test(rdom)) { return; }
      rm.disabled = true;
      post({ act: 'remove_plan', domain: rdom, id: rid }).then(function (r) {
        rm.disabled = false;
        if (!r || !r.ok || !Array.isArray(r.steps)) {
          window.alert((r && r.error) || 'The uninstall plan could not be read.');
          return;
        }
        pendingUn = { id: rid, domain: rdom };
        q('[data-un-name]').textContent = String(r.name || 'this app') + (r.version ? ' ' + String(r.version) : '');
        q('[data-un-who]').textContent = root.getAttribute('data-account') || 'this account';
        var ol = q('[data-un-steps]'); ol.textContent = '';
        r.steps.forEach(function (step) { var li = document.createElement('li'); li.textContent = String(step); ol.appendChild(li); });
        var err = q('[data-un-err]'); if (err) { err.textContent = ''; }
        var go = q('[data-un-confirm]'); if (go) { go.disabled = false; }
        show('uninstall');
      }).catch(function () { rm.disabled = false; window.alert('The panel did not answer. Check your connection and try again.'); });
      return;
    }
    if (t.closest('[data-back]') || t.closest('[data-again]')) {
      var home = root.getAttribute('data-home') || '';
      var opened = String(root.getAttribute('data-open') || '');
      if (home !== '' && opened !== '' && t.closest('[data-back]')) {
        window.location.href = home;
        return;
      }
      if (root.getAttribute('data-embed') === '1') {
        try {
          var u = new URL(window.location.href);
          u.searchParams.delete('app');
          window.location.href = u.pathname + u.search;
        } catch (e) { show('list'); }
        return;
      }
      show('list'); return;
    }
    if (t.closest('[data-retry]')) { if (current) { showForm(current); } else { show('list'); } return; }
    var sp = t.closest('[data-show-pass]');
    if (sp) { var inp = sp.parentNode.querySelector('input'); var on = inp.type === 'password'; inp.type = on ? 'text' : 'password'; sp.textContent = on ? 'Hide' : 'Show'; return; }
    var cf = t.closest('[data-copy-field]');
    if (cf) {
      var src = cf.parentNode.querySelector('input');
      if (src && src.value !== '') { copyText(src.value, flash(cf)); }
      return;
    }
    var rg = t.closest('[data-regen-pass]');
    if (rg) {
      var box = rg.parentNode, fld = box.querySelector('input'), eye = box.querySelector('[data-show-pass]');
      fld.value = newPassword(16); fld.type = 'text'; if (eye) { eye.textContent = 'Hide'; }
      return;
    }
    if (t.closest('[data-copy]')) {
      var btn = t.closest('[data-copy]');
      copyText(lastPass, flash(btn));
    }
  });
  // ---- screenshot dialog: moved into a wrapper on <body> while open
  var portal = null, openM = null, opener = null, home = null, homeNext = null, oldOverflow = '';
  function strip(m) { return m.querySelector('.ka-strip'); }
  function figs(m) { return strip(m).querySelectorAll('.ka-shot'); }
  function curIndex(m) {
    var s = strip(m), f = figs(m), i, best = 0, d, bd = 1e9;
    if (s.scrollLeft + s.clientWidth >= s.scrollWidth - 2) { return f.length - 1; }
    for (i = 0; i < f.length; i++) { d = Math.abs(f[i].offsetLeft - s.scrollLeft); if (d < bd) { bd = d; best = i; } }
    return best;
  }
  function paintInfo(m) {
    var i = curIndex(m), n = figs(m).length, dots = m.querySelectorAll('.ka-m-dots i');
    for (var k = 0; k < dots.length; k++) { dots[k].className = k === i ? 'on' : ''; }
    m.querySelector('[data-prev]').disabled = i <= 0; m.querySelector('[data-next]').disabled = i >= n - 1;
  }
  function goInfo(m, i) {
    var f = figs(m); i = Math.max(0, Math.min(f.length - 1, i));
    strip(m).scrollTo({ left: f[i].offsetLeft, behavior: 'smooth' });
  }
  function openInfo(id, btn) {
    var m = root.querySelector('.ka-modal[data-modal="' + id + '"]'); if (!m) { return; }
    closeInfo(false);
    if (!portal) { portal = document.createElement('div'); portal.className = 'kloxo-apps ka-portal'; document.body.appendChild(portal); }
    openM = m; opener = btn; home = m.parentNode; homeNext = m.nextSibling;
    portal.appendChild(m); m.hidden = false;
    oldOverflow = document.documentElement.style.overflow; document.documentElement.style.overflow = 'hidden';
    strip(m).scrollLeft = 0; paintInfo(m);
    var c = m.querySelector('.ka-m-card'); if (c) { c.focus({ preventScroll: true }); }
  }
  function closeInfo(back) {
    if (!openM) { return; }
    var m = openM; openM = null; m.hidden = true;
    if (home) { home.insertBefore(m, homeNext && homeNext.parentNode === home ? homeNext : null); }
    document.documentElement.style.overflow = oldOverflow;
    if (back !== false && opener && document.body.contains(opener)) { opener.focus({ preventScroll: true }); }
    opener = null; home = null; homeNext = null;
  }
  Array.prototype.forEach.call(root.querySelectorAll('.ka-modal'), function (m) {
    strip(m).addEventListener('scroll', function () { window.requestAnimationFrame(function () { paintInfo(m); }); }, { passive: true });
    m.addEventListener('click', function (ev) {
      var t = ev.target; if (!(t instanceof Element)) { return; }
      if (t === m) { closeInfo(); return; }
      if (t.closest('[data-prev]')) { goInfo(m, curIndex(m) - 1); return; }
      if (t.closest('[data-next]')) { goInfo(m, curIndex(m) + 1); return; }
      var ins = t.closest('[data-install]');
      if (ins) { closeInfo(false); showForm(ins.getAttribute('data-install')); return; }
      if (t.closest('[data-close]')) { closeInfo(); }
    });
  });
  document.addEventListener('keydown', function (ev) {
    if (!openM) { return; }
    if (ev.key === 'Escape') { ev.preventDefault(); ev.stopPropagation(); closeInfo(); return; }
    if (ev.key === 'ArrowLeft' || ev.key === 'ArrowRight') {
      if (ev.target && /^(input|textarea|select)$/i.test(ev.target.tagName || '')) { return; }
      ev.preventDefault(); goInfo(openM, curIndex(openM) + (ev.key === 'ArrowRight' ? 1 : -1)); return;
    }
    if (ev.key === 'Tab') {
      var foc = Array.prototype.filter.call(openM.querySelectorAll('button:not([disabled]), a[href], [tabindex="0"]'), function (e) { return e.offsetParent !== null || e === document.activeElement; });
      if (!foc.length) { return; }
      var first = foc[0], last = foc[foc.length - 1];
      if (ev.shiftKey && (document.activeElement === first || document.activeElement === openM.querySelector('.ka-m-card'))) { ev.preventDefault(); last.focus(); }
      else if (!ev.shiftKey && document.activeElement === last) { ev.preventDefault(); first.focus(); }
    }
  }, true);
  root.addEventListener('submit', function (ev) { var f = ev.target; if (f && f.classList && f.classList.contains('ka-form')) { ev.preventDefault(); begin(f); } });
  root.addEventListener('keydown', function (ev) {
    if (ev.key !== 'Enter' && ev.key !== ' ') { return; }
    var t = ev.target; if (!(t instanceof Element)) { return; }
    var card = t.closest('.ka-card.ka-app');
    if (!card || t.closest('[data-info]') || t.closest('button.ka-btn')) { return; }
    ev.preventDefault();
    showForm(card.getAttribute('data-install'));
  });
  function showTab(which) {
    var searchBox = q('.ka-search');
    if (searchBox && searchBox.value !== '') { searchBox.value = ''; }
    var panes = root.querySelectorAll('[data-pane]');
    for (var pi = 0; pi < panes.length; pi++) { panes[pi].hidden = panes[pi].getAttribute('data-pane') !== which; }
    var tabs = root.querySelectorAll('[data-tab]');
    for (var ti = 0; ti < tabs.length; ti++) {
      var on = tabs[ti].getAttribute('data-tab') === which;
      tabs[ti].setAttribute('aria-pressed', on ? 'true' : 'false');
      tabs[ti].className = on ? 'ka-btn ka-btn-primary' : 'ka-btn';
    }
    syncChrome();
    filterApps();
  }
  function setScope(scope) {
    root.setAttribute('data-scope', scope);
    var scopes = root.querySelectorAll('button[data-scope]');
    for (var si = 0; si < scopes.length; si++) {
      var son = scopes[si].getAttribute('data-scope') === scope;
      scopes[si].setAttribute('aria-pressed', son ? 'true' : 'false');
      scopes[si].className = son ? 'ka-seg is-on' : 'ka-seg';
    }
    if (scope === 'domain') {
      var picks = root.querySelectorAll('[data-pick]');
      for (var pi2 = 0; pi2 < picks.length; pi2++) {
        var all = (picks[pi2].getAttribute('data-pick') || '') === '';
        picks[pi2].className = all ? 'ka-map-card is-on' : 'ka-map-card';
        picks[pi2].setAttribute('aria-pressed', all ? 'true' : 'false');
      }
    }
    syncChrome();
    filterApps();
  }
  function syncChrome() {
    var manageTab = root.querySelector('[data-tab="manage"]');
    var manage = !!(manageTab && manageTab.getAttribute('aria-pressed') === 'true');
    var cats = q('[data-cats]'); if (cats) { cats.hidden = manage; }
    var rail = q('[data-domain-rail]');
    if (rail) { rail.hidden = root.getAttribute('data-scope') !== 'account'; }
    var search = q('.ka-search');
    if (search) {
      search.placeholder = manage ? 'Search installed apps' : 'Search applications';
      search.setAttribute('aria-label', search.placeholder);
    }
  }
  function filterApps() {
    var box = q('.ka-search');
    var needle = box ? String(box.value || '').toLowerCase().replace(/^\s+|\s+$/g, '') : '';
    var catOn = root.querySelector('button[data-cat].is-on');
    var cat = catOn ? (catOn.getAttribute('data-cat') || '') : '';
    var scope = root.getAttribute('data-scope') || 'domain';
    var here = root.getAttribute('data-domain') || '';
    var pickOn = root.querySelector('[data-pick].is-on');
    var pick = pickOn ? (pickOn.getAttribute('data-pick') || '') : '';
    var apps = root.querySelectorAll('.ka-app');
    var appShown = 0;
    for (var ai = 0; ai < apps.length; ai++) {
      var appHit = (cat === '' || apps[ai].getAttribute('data-cat') === cat)
        && (needle === '' || String(apps[ai].textContent || '').toLowerCase().indexOf(needle) !== -1);
      apps[ai].hidden = !appHit;
      if (appHit) { appShown++; }
    }
    var catNone = root.querySelector('[data-pane="catalog"] .ka-nomatch');
    if (catNone) { catNone.hidden = (needle === '' && cat === '') || appShown > 0 || apps.length === 0; }
    var groups = root.querySelectorAll('.ka-group');
    var instShown = 0;
    var instRows = 0;
    for (var gi = 0; gi < groups.length; gi++) {
      var gdom = groups[gi].getAttribute('data-group') || '';
      var inScope = scope !== 'domain' ? (pick === '' || pick === gdom) : gdom === here;
      var rows = groups[gi].querySelectorAll('.ka-line');
      var gShown = 0;
      for (var ri = 0; ri < rows.length; ri++) {
        instRows++;
        var hit = inScope && (needle === '' || String(rows[ri].textContent || '').toLowerCase().indexOf(needle) !== -1);
        rows[ri].hidden = !hit;
        if (hit) { gShown++; instShown++; }
      }
      groups[gi].hidden = !inScope || (needle !== '' && gShown === 0);
    }
    var instNone = root.querySelector('[data-pane="manage"] .ka-nomatch');
    if (instNone) { instNone.hidden = needle === '' || instShown > 0 || instRows === 0; }
  }
  var search = q('.ka-search');
  if (search) { search.addEventListener('input', filterApps); }
  syncChrome();
  filterApps();
  var saved = null; try { saved = sessionStorage.getItem(key); } catch (e) {}
  if (saved && /^[a-f0-9]{12}$/.test(saved)) { setProgress({ percent: 0, label: 'Checking the install', name: '' }); show('run'); poll(saved); }
  else {
    var want = String(root.getAttribute('data-open') || '');
    if (!want) { try { want = String(new URLSearchParams(window.location.search).get('app') || ''); } catch (e) {} }
    if (/^[a-z][a-z0-9-]{1,30}$/.test(want) && formFor(want)) { showForm(want); }
  }
})();
</script>
JS;
    }
}
