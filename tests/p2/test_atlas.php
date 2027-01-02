<?php
/**
 * Atlas skin (simplicity): assets exist, are wired into the page head, and the
 * progressive-enhancement hooks the JS relies on are present. Source checks only; the
 * visual result is checked by hand in a browser (see docs/HANDOFF_BRIEFING.md).
 */
declare(strict_types=1);

$pass = 0;
$fail = 0;
function check(bool $c, string $d): void
{
	global $pass, $fail;
	if ($c) { $pass++; printf("  ok   %s\n", $d); } else { $fail++; printf("  FAIL %s\n", $d); }
}

/** @return list<string> selector list split on top-level commas only */
function atlas_split_top(string $sel): array
{
	$out = [];
	$d = 0;
	$cur = '';
	foreach (str_split($sel) as $c) {
		if ($c === '(' || $c === '[') { $d++; }
		if ($c === ')' || $c === ']') { $d--; }
		if ($c === ',' && $d === 0) { $out[] = $cur; $cur = ''; continue; }
		$cur .= $c;
	}
	$out[] = $cur;
	return $out;
}

$doc = dirname(__DIR__, 2) . '/kloxo/httpdocs';
$read = static fn (string $p): string => (string) @file_get_contents($doc . '/' . $p);

$css = $read('theme/css/atlas.css');
$login = $read('theme/css/atlas-login.css');
$js = $read('theme/js/atlas.js');
$html = $read('theme/htmllib.php');
$core = $read('theme/coredisplaylib.php');
$menu = $read('theme/skin/simplicity/default/menu.php');
$idx = $read('login/index.php');
$rec = $read('lib/php/kloxo_recovery_page.php');
$toast = $read('theme/js/kloxo-toast.js');

check($css !== '' && $login !== '' && $js !== '', 'atlas.css, atlas-login.css and atlas.js exist');
check(str_contains($js, 'function buildBackupPage') && str_contains($js, "form[name^=\"schedule_backup\"]") && str_contains($js, 'Schedule backup') && str_contains($js, 'scheduled backup will be done shortly') && str_contains($js, "form[name^=\"restore_from_file\"]") && str_contains($js, "form[name^=\"restore_from_ftp\"]") && str_contains($js, "form[name^=\"schedule_configuration\"]") && str_contains($js, "form[name^=\"ftp_configuration\"]") && str_contains($js, "buildBackupPage(); }") && str_contains($js, 'backup-archives.php') && str_contains($js, 'backup-upload.php') && str_contains($js, 'bk-seg') && str_contains($js, 'Overwrite data?') && str_contains($js, 'kloxo-restore-progress-slot') && str_contains($css, '.bk-hero') && str_contains($css, '.bk-seg') && str_contains($css, '.bk-drop') && str_contains($css, '.bk-files') && str_contains($css, '.bk-pills') && str_contains($css, '.bk-notabs') && str_contains($css, '.kloxo-restore-progress'), 'Backup / Restore is one merged page (Backups / Settings) built by atlas.js: legacy forms are moved, archives list/upload/delete use the lbin endpoints, restore needs a second click, and a live restore progress card sits under the hero');
check(str_contains($js, 'X-Kloxo-Token') && str_contains($js, 'sendDelete(true)') && str_contains($js, "error: 'HTTP ' + r.status"), 'backup delete retries with an empty POST when the body POST returns HTTP 500');
check(str_contains($js, 'function buildSelfBackupPage') && str_contains($js, 'form[name^="self_backup_configure"]') && str_contains($js, "buildSelfBackupPage(); }") && str_contains($js, "delete needAll[k]") && str_contains($js, "pwd.type = 'password'") && str_contains($css, '.bk-single') && str_contains($css, '.sb-eye') && str_contains($css, '.sb-off'), 'Self Backup Configure is rebuilt by atlas.js (hero, switch, two-column fields, masked password, off = no required fields); the legacy form is moved, not rewritten');
check(str_contains($js, 'function buildProfilePage') && str_contains($js, 'form[name^="information"]') && str_contains($js, "buildProfilePage(); }") && str_contains($js, 'bk-avatar') && str_contains($css, '.bk-avatar') && str_contains($css, '.bk-profile') && str_contains($css, '.bk-danger-row'), 'Information (client profile) is rebuilt by atlas.js (avatar hero with live chips, two-column contact card, disable-login row); the legacy form is moved, not rewritten');
check(str_contains($css, '--hero: #e8ecf4') && substr_count($css, '--hero: #19254a') === 2 && str_contains($css, 'var(--hero-chip-bg)') && str_contains($css, 'color: var(--hero-ink)') && !str_contains($css, 'color: var(--hero-ink, #f3f6ff)'), 'page banner (.bk-hero) is a light grey-blue in light mode and keeps the dark navy in dark mode (tokens, not fixed colours)');
check(str_contains($css, 'Form polish for the .bk pages') && str_contains($css, 'html body.atlas .bk .bk-badge { display: none; }') && str_contains($css, 'html body.atlas .bk .bk-card::before { display: none; }') && str_contains($css, 'flex-direction: row-reverse; justify-content: space-between') && str_contains($css, 'justify-content: flex-end'), 'forms on the .bk pages: plain card with title bar, compact labelled fields, switch on the right, right-aligned footer action bar (no icon tiles, colour bars or button glow)');
$ccore = (string) file_get_contents(dirname(__DIR__, 2) . '/kloxo/httpdocs/lib/client/clientcorelib.php');
check(str_contains($ccore, "\$vlist['aux_count']") && str_contains($ccore, "should_create_auxiliary_id_before_disabling_admin") && str_contains($js, "rows['Auxiliary Logins']") && str_contains($js, 'sw.disabled = none && !sw.checked') && str_contains($js, 'frm_o_cname=auxiliary') && str_contains($css, '.bk-auxlink'), 'Disable Admin Login links to Auxiliary Logins and cannot be switched on with none (server check kept)');
check(preg_match('/data-theme="dark"\] body\.atlas ::selection \{ background: #[0-9a-f]{6}; color: #ffffff;/i', $css) === 1 && str_contains($css, ':root:not([data-theme="light"]) body.atlas ::selection'), 'dark theme text selection is a solid indigo with white text (explicit and auto dark)');
check(str_contains($css, '--accent') && str_contains($css, 'prefers-color-scheme: dark') && str_contains($css, '[data-theme="dark"]'), 'tokens: light, dark and auto');
check(str_contains($css, '@media (max-width: 767px)') || str_contains($css, '@media (max-width:767px)'), 'phone breakpoint present');
check(str_contains($css, 'prefers-reduced-motion'), 'reduced motion honoured');
// Every selector block must be scoped; a bare element rule would leak into the feather skin.
function atlas_unscoped(string $css): array
{
	$unscoped = [];
	$src = preg_replace('~/\*.*?\*/~s', '', $css) ?? '';
	$buf = '';
	$stack = [];
	for ($i = 0, $n = strlen($src); $i < $n; $i++) {
		$ch = $src[$i];
		if ($ch === '{') {
			$sel = trim($buf);
			$buf = '';
			$inAt = $stack !== [] && str_starts_with((string) end($stack), '@');
			$stack[] = $sel;
			if ($sel === '' || $sel[0] === '@' || (!$inAt && $stack !== [] && count($stack) > 1)) { continue; }
			if (str_starts_with($sel, ':root') || preg_match('/^(from|to|\d+%)/', $sel)) { continue; }
			foreach (atlas_split_top($sel) as $one) {
				$one = trim($one);
				if ($one !== '' && !preg_match('/body\.atlas|html\.at-js|html\.at-home-on|^\.at-|:root|^from|^to|^\d+%/', $one)) { $unscoped[] = $one; }
			}
		} elseif ($ch === '}') {
			array_pop($stack);
			$buf = '';
		} else {
			$buf .= $ch;
		}
	}
	return $unscoped;
}
$unscoped = atlas_unscoped($css);
check($unscoped === [], 'atlas.css rules are all scoped to body.atlas / html.at-js / .at-* (JS-built classes)' . ($unscoped ? ' (unscoped: ' . implode(' | ', array_slice($unscoped, 0, 5)) . ')' : ''));
$dashCss = $read('theme/css/atlas-dash.css');
$homeJs = $read('theme/js/atlas-home.js');
$iconsJs = $read('theme/js/atlas-icons.js');
check($dashCss !== '' && $homeJs !== '' && $iconsJs !== '', 'atlas-dash.css, atlas-home.js and atlas-icons.js exist');
$unscoped = atlas_unscoped($dashCss);
check($unscoped === [], 'atlas-dash.css rules are all scoped' . ($unscoped ? ' (unscoped: ' . implode(' | ', array_slice($unscoped, 0, 5)) . ')' : ''));
check(str_contains($html, 'atlas-dash.css') && str_contains($html, 'atlas-home.js') && str_contains($html, 'atlas-icons.js'), 'htmllib includes the dashboard assets');
check(str_contains($html, 'data-at-admin=') && str_contains($html, 'data-at-user='), 'body carries data-at-admin / data-at-user for the metrics poll');
check(strpos($html, 'atlasIconsJs);') < strpos($html, 'atlasHomeJs);') && strpos($html, 'atlasHomeJs);') < strpos($html, '$this->print_jscript_source($atlasJs, true)'), 'icons and home scripts load before atlas.js');
check(str_contains($homeJs, 'window.AtlasHome') || str_contains($homeJs, 'win.AtlasHome'), 'atlas-home.js exports AtlasHome');
check(str_contains($homeJs, "classList.add('at-home-on')") && str_contains($homeJs, "classList.remove('at-home-on')"), 'legacy Home stays visible unless the rebuild succeeds (at-home-on set last, removed on error)');
check(str_contains($homeJs, '/theme/lbin/atlas-metrics.php') && str_contains($homeJs, 'isAdmin()'), 'live metrics are polled only for admin');
check(str_contains($homeJs, 'stopPolling') && str_contains($homeJs, 'failures >= 3'), 'metrics polling stops after repeated failures');
check(str_contains($homeJs, 'doc.hidden'), 'metrics polling pauses in background tabs');
check(!preg_match('/\b(eval|document\.write)\s*\(|new Function\s*\(/', $homeJs . $js), 'no eval / document.write in Atlas scripts');
check(str_contains($dashCss, '.at-res') && str_contains($dashCss, 'inset: 12px 12px 12px auto'), 'Resource usage panel docks right on desktop');
check(str_contains($dashCss, 'html.at-home-on body.atlas .div_home_page { display: none !important; }'), 'rebuilt Home hides the legacy left column + tiles');
check(str_contains($dashCss, 'html.at-js body.atlas .div_home_left { display: none !important; }'), 'left column is hidden by CSS from first paint (never flashes)');
check(str_contains($dashCss, 'html.at-js:not(.at-home-done)') && str_contains($dashCss, '@keyframes at-reveal') && str_contains($homeJs, "classList.add('at-home-done')"), 'legacy Home stays invisible until rebuilt, with a CSS timer fallback');
check(str_contains($html, 'function atlasEnabled') && str_contains($html, 'atlas.css') && str_contains($html, 'atlas.js') && str_contains($html, 'panel-fonts.css'), 'htmllib includes Atlas assets');
check(str_contains($html, "'simplicity'") && str_contains($html, '<body class="atlas"'), 'only the simplicity skin gets body.atlas');
check(str_contains($html, 'AtlasChrome.boot()'), 'header boots AtlasChrome right after the menu markup');
check(str_contains($core, 'name="viewport"') && stripos($core, '<!DOCTYPE html>') !== false, 'panel pages send DOCTYPE + viewport');
check(substr_count($menu, 'data-at=') >= 8, 'menu.php tags the 8 top-level groups with data-at');
check(str_contains($js, "classList.add('at-js')") && str_contains($js, 'function bootRecover') && !str_contains($js, 'function bootFallback') && !str_contains($js, "classList.remove('at-js')"), 'atlas.js sets html.at-js and reloads instead of showing the legacy menu');
check(str_contains($html, 'kloxo-atlas-guard') && str_contains($html, 'print_css_source($atlasCss, true)') && str_contains($html, 'body.atlas #mmm { display: none !important; }') && str_contains($html, 'kloxo-atlas-wait'), 'legacy header and page stay hidden until Atlas is ready, even when atlas.css fails');
check(str_contains($js, 'kloxo-theme'), 'theme choice persisted in localStorage');
check(str_contains($idx, 'atlas-login') && str_contains($idx, 'name="viewport"'), 'login page uses the Atlas card + viewport');
check(str_contains($login, 'body.atlas-login') && !preg_match('/^(?!.*atlas-login)[a-z.#].*\{/m', preg_replace('~/\*.*?\*/~s', '', $login) ?? ''), 'atlas-login.css scoped');
check(str_contains($rec, 'prefers-color-scheme:dark') && str_contains($rec, "style-src 'unsafe-inline'") && str_contains($rec, "font-src 'self'") && str_contains($rec, 'Inter') && str_contains($rec, 'JetBrains Mono') && !str_contains($rec, '<script'), 'recovery console: inline CSS only, local Inter and JetBrains Mono, no script, dark via media query');
check(str_contains($toast, 'KIND_DELAY') && str_contains($toast, 'DELAY = 15000'), 'toast: per-kind delay, 15 s default kept');

$lxa = (string) file_get_contents($doc . '/theme/js/lxa.js');
$selHtml = (string) file_get_contents($doc . '/theme/html.php');
check(str_contains($lxa, 'function openFolderPicker') && str_contains($lxa, 'function closeFolderPicker') && str_contains($lxa, "createElement('iframe')"), 'folder chooser opens in an in-page modal (iframe), not a pop-up window');
check(str_contains($lxa, 'kloxoPickerHost()') && str_contains($selHtml, 'cancelSelectFolder()') && !str_contains($selHtml, 'href="javascript:window.close()"'), 'chooser Select/Cancel talk to the modal host');
check(str_contains($js, 'at-embed') && str_contains($js, 'frm_action=selectshow') && str_contains($css, 'html.at-embed body.atlas'), 'chooser list in the modal iframe drops the Atlas chrome');

$brandJs = $js;
check(str_contains($brandJs, '/theme/img/vahanak-logo.png') && str_contains($brandJs, 'Vahanak Secure Hosting Panel') && !str_contains($brandJs, '>Kloxo CP</span>'), 'top-left brand is the Vahanak lockup');
check(is_file($doc . '/theme/img/vahanak-logo.png') && is_file($doc . '/theme/img/vahanak.svg') && is_file($doc . '/favicon.svg') && is_file($doc . '/favicon.ico') && is_file($doc . '/apple-touch-icon.png'), 'lockup PNG, logo SVG, favicon.svg/.ico and apple-touch-icon ship in httpdocs');
$lockup = (string) file_get_contents($doc . '/theme/img/vahanak-logo.png');
check(strlen($lockup) === 37316 && hash('sha256', $lockup) === '3b369cb7ef7f8749c22010ca32aa67c1c13e1551d08c8cbd770519c49f9b44d7', 'lockup is the black VAHANAK wordmark');
check(!str_contains((string) file_get_contents($doc . '/theme/img/vahanak.svg'), 'c2pa'), 'logo SVG carries no embedded C2PA manifest');
check(str_contains($css, 'grid-template-columns: minmax(max-content, 1fr) minmax(0, var(--at-cmd-w, 34rem)) minmax(max-content, 1fr)') && str_contains($js, 'function fitHeader()') && str_contains($js, 'function watchHeaderFit()') && str_contains($js, 'new ResizeObserver') && str_contains($css, 'body.atlas .at-brand-mark img { max-height: 28px; }') && str_contains($css, 'body.atlas .at-brand-mark img { max-height: 22px; }') && !str_contains($css, 'body.atlas .at-cmd { flex: 0 0 44px'), 'search stays centred and refits when the health chip widens the tool cluster; the lockup scales down on medium and small screens');
check(str_contains($css, ':root[data-theme="dark"] body.atlas .at-brand-mark img { filter: invert(1); }') && str_contains($login, ':root[data-theme="dark"] body.atlas-login .login-form::before { filter: invert(1); }'), 'dark theme turns the black lockup white');
check(str_contains($login, '/theme/img/vahanak-logo.png') && str_contains($login, 'aspect-ratio: 1024 / 259') && str_contains($login, 'width: min(220px, 100%)') && str_contains($login, 'margin: 0 auto 14px') && str_contains($login, 'center center / contain'), 'sign-in and forgot-password cards center the lockup and scale it on a narrow screen');
check(str_contains($html, 'href="/favicon.svg"') && str_contains((string) file_get_contents($doc . '/login/index.php'), 'href="/favicon.svg"'), 'panel and sign-in heads link the favicon');
check(str_contains($rec, "img-src data:") && str_contains($rec, 'Vahanak recovery console') && str_contains($rec, 'rel="icon"'), 'recovery console: Vahanak brand, inline favicon, CSP allows data: images only');

check(str_contains($js, "'at-badge at-badge-dot', ''") && !str_contains($js, 'String(c.a)'), 'Message/Ticket icons show a red dot only (unread), never a count number');

check(str_contains($js, "doc.title = 'Vahanak'") && !str_contains($js, "' \\u2014 Vahanak'") && str_contains($css, 'max-height: 34px'), 'tab title is always just "Vahanak"; header lockup fits the 40px bar');

$allHtml = (string) file_get_contents($doc . '/theme/htmllib.php');
check(str_contains($allHtml, 'class="kloxo-adv-grid"') && str_contains($allHtml, 'class="kloxo-adv-field"') && str_contains($allHtml, 'class="kloxo-adv-actions"') && !str_contains($allHtml, 'lpfform_rsearch" method="get" action="<?= $urlEsc ?>" onsubmit="return true;" accept-charset="utf-8">\n\t\t\t\t<table'), 'Advanced Search is a labelled field grid + actions row, not a table');
check(str_contains($css, '.kloxo-adv-grid, .kloxo-ufw-adv-grid) { display: grid; grid-template-columns: repeat(auto-fill, minmax(190px, 1fr))') && str_contains($css, '.kloxo-adv-actions { grid-column: 1 / -1'), 'Atlas lays the Advanced Search grid out responsively (Generic lists and UFW)');

check(str_contains($css, 'td.kloxo-ufw-row-actions, td.kloxo-f2b-row-actions') && str_contains($css, 'width: 28px; height: 28px') && str_contains($css, 'svg[style*="#333"] { fill: var(--ink) !important; }') && str_contains($css, '.kloxo-ufw-table-wrap { overflow-x: visible; }'), 'UFW/Fail2Ban rule lists: 28px ghost icon buttons, auto-width actions cell, no horizontal scroller on desktop');

check(str_contains((string) file_get_contents($doc . '/theme/js/atlas-home.js'), "k.toLowerCase() === 'skin'"), 'Resource usage Account card omits the Skin row');

check(str_contains($css, 'body.atlas .kloxo-help-box ~ br { display: none; }'), 'File Manager: no empty band between the address box and the file list (help-box sibling <br> hidden)');

$ffl = (string) file_get_contents($doc . '/driver/pserver/ffilelib.php');
check(str_contains($ffl, 'class="kloxo-help-box"') && !str_contains($ffl, '$helpKwEsc') && !str_contains($ffl, '$helpTitleEsc') && !str_contains($ffl, 'background-color:#f88'), 'File Manager (all tabs, backup too): no "Help: File Manager" pill above the Address box');

check(str_contains($css, '.at-dk[data-active="true"] { background: var(--accent-soft); color: var(--accent);') && str_contains($css, 'body.atlas .verb3 { background: var(--accent-soft) !important; }') && str_contains($css, 'body.atlas .verb3 a, body.atlas .verb3 span { color: var(--accent) !important; }'), 'bottom dock active button uses the same accent wash as the selected page section tab');

check(str_contains($js, 'function activeSectionIndex()') && str_contains($js, 'function markActiveSection()') && str_contains($js, "setAttribute('aria-current', 'page')") && !str_contains($js, "homeDk.setAttribute('data-active'"), 'dock highlights the section the current page belongs to (menu link match, class hints), not only Home');

check(str_contains($js, 'function pageSigFromDom()') && str_contains($js, 'function dashboardShown()') && str_contains($js, 'markActiveSection();   // after AtlasHome'), 'dock section also works on form-post pages (bare /display.php): path read from hidden inputs/tab links; Home only when the dashboard is shown');

check(str_contains($css, 'body.atlas .at-cmd > span:not(.at-kbd)') && str_contains($css, 'body.atlas span.at-kbd { flex: none !important;') && !str_contains($css, 'body.atlas .at-cmd span { flex: 1 1 auto'), 'top search bar: the label stretches, the shortcut chip keeps its own size (was stretched to ~180px by the shared span rule)');

check(str_contains($css, ':not(.at-switch-keep, .kloxo-llog-toolbar) { display: none !important; }') && str_contains($js, ".td_top_align > .div_select_switch:not(.kloxo-llog-toolbar)"), 'Log Manager: the Application/Log file toolbar shares the .div_select_switch class and must not be hidden or moved like the Switch To Another bar');

check(!str_contains($js, "mkIconBtn('bell'") && str_contains($js, "el('button', 'at-ib at-notify'") && str_contains($js, 'bell:'), 'top bar has no Status bell icon (the Status toast still opens on its own); the notification inbox uses its own bell');

$icn = (string) file_get_contents($doc . '/theme/js/atlas-icons.js');
check(str_contains($icn, "'all clients': 'Clients'") && str_contains($icn, "'all domains': 'Default Domain'") && str_contains($icn, "'all mail accounts'") && str_contains($icn, "'all databases': 'MySQL Databases'") && str_contains($icn, 'PACK_FIRST') && str_contains($icn, "'password': 'lucide:key'") && str_contains($icn, 'tool-pack-icon') && is_file($doc . '/theme/icons/ikonate/key.svg') && is_dir($doc . '/theme/fonts/atlas-icons-font/packs'), 'Home tiles use bundled lucide/ikonate icons; Atlas Icons Font and Ikonate are vendored');
$homeJsIcons = (string) file_get_contents($doc . '/theme/js/atlas-home.js');
check(str_contains($homeJsIcons, 'tool-svg tool-svg-fb') && !str_contains($homeJsIcons, "glyph ? '<span class=\"tool-glyph\">'"), 'Home dashboard never falls back to legacy WHHG tile glyphs');
$homeJsNow = (string) file_get_contents($doc . '/theme/js/atlas-home.js');
check(str_contains($homeJsNow, "stats: 'chart'") && str_contains($homeJsNow, "web: 'window'") && str_contains($homeJsNow, "mail: 'mail'") && str_contains($homeJsNow, "apps: 'download'") && str_contains($homeJsNow, "extra: 'spark'"), 'Domain Home sections each have their own icon');
check(str_contains($icn, "TI['Error Log']") && str_contains($icn, "TI['Access Log']") && str_contains($icn, "TI['Mail Accounts']") && str_contains($icn, "TI['Manage DNS']") && str_contains($icn, "TI['Web Basics']") && strpos($icn, "TI['Error Log']") < strpos($icn, 'var LOOKUP'), 'Domain Home items each have their own icon, registered before the label lookup');

check(str_contains($js, 'function portalToasts()') && str_contains($js, ".div_fixed_top #div_cfstatus") && str_contains($js, 'try { portalToasts(); }'), 'Status/live toasts are moved from the backdrop-filter top bar to <body> (a fixed child of the bar was laid out above the screen)');
check(str_contains($css, '.kloxo-toast-close') && str_contains($css, 'body.atlas #kloxo-update-toast button.kloxo-toast-close') && str_contains($css, 'color: var(--toast-ink)'), 'update toast Close uses the toast text colour, not the dark generic button ink');

$gen = (string) file_get_contents($doc . '/lib/php/generallib.php');
$ahome = (string) file_get_contents($doc . '/theme/js/atlas-home.js');
check(str_contains($ahome, 'function serverScope()') && str_contains($ahome, 'function ownHome()') && str_contains($ahome, 'function homeQuery(') && str_contains($ahome, 'decodeURIComponent(part.slice(0') && str_contains($ahome, 'homeObjectsFromDom') && substr_count($ahome, 'serverScope()') >= 4 && !str_contains($ahome, "if (A.isAdmin()) {\n\t\t\tvar m = last;") && str_contains($ahome, "(own ? '<section id=\"at-pinned\""), 'server dashboard (uptime/load/backup, live cards, admin pins, polling) only on the admin\'s own Home, not when the admin opens a client or domain Home; Switch To Another encodes frm_o_o brackets');
$adash = (string) file_get_contents($doc . '/theme/css/atlas-dash.css');
check(str_contains($adash, 'html.at-home-on:not(.at-home-nav) body.atlas .div_mmm_simplicity:has(.at-home) .div_tab_block') && str_contains($ahome, "root.classList.add('at-home-nav')"), 'client/domain Home keeps the main tabs, crumb, Login-as line and Switch To Another (only the admin\'s own dashboard hides them)');
check(str_contains($css, 'body.atlas .verb4 .tbl_navigation td:first-child > div > div { display: flex; align-items: center;') && str_contains($css, 'td:first-child > div > div img { width: 10px;'), 'crumb parts are one centred row (the status dot no longer pushes the current name below admin / Clients)');
check(str_contains($ahome, "(admin ? '<section id=\"at-hello\"") && !str_contains($ahome, 'id="at-status"'), 'client/domain Home has no server overview; the live gauges are only on the admin\'s own Home');
check(str_contains($ahome, "(admin ? '<div class=\"at-tools-bar\"><div class=\"at-tools-head\">") && str_contains($ahome, 'var qBox = $(\'#at-q\');') && !str_contains($ahome, 'id="at-tools-h"') && !str_contains($ahome, 'id="at-count"'), 'admin Home keeps the filter and category chips, with no Tools heading or count line; client/domain Home has no filter box');
check(str_contains($adash, 'html.at-home-on:not(.at-home-nav) body.atlas .at-home .at-tools-bar') && str_contains($adash, 'flex-wrap: wrap') && !str_contains($ahome, 'a.setAttribute(\'title\', it.label)') && !str_contains($ahome, 'title="\' + A.esc(it.label)'), 'admin Home keeps a compact sticky Tools bar and wrapping category chips, and tiles carry no hover title');
check(str_contains($ahome, 'at-cat-focus') && str_contains($ahome, 'A <b>red</b> icon means: use with care.') && str_contains($ahome, 'The tools most people use every day.') && str_contains($ahome, 'data-pin-tool') && str_contains($adash, 'body.atlas .at-dash .at-cat-focus .cat-hero'), 'selecting a category chip shows a tinted category header, tool descriptions, pin stars, and the red-icon care note');
check(str_contains($ahome, 'function appLogoSrc') && str_contains($ahome, 'kloxo-app-logo') && str_contains($adash, 'body.atlas .at-dash .kloxo-app-logo'), 'Apps tiles use the application logo');
check(str_contains($ahome, 'div_icons_desc') && str_contains($ahome, 'it.desc || toolDesc') && str_contains($ahome, "apps: 'Install an app on this site.'"), 'Apps tiles show the application description');
check(str_contains($ahome, "custom: 'navy'") && str_contains($adash, '.tone-navy { --t: #1d4ed8; }') && str_contains($ahome, "apps: 'amber'") && !str_contains($ahome, "custom: 'amber'") && !str_contains($ahome, "custom: 'teal'") && !str_contains($ahome, "custom: 'emerald'") && !str_contains($ahome, "custom: 'fuchsia'") && !str_contains($ahome, "custom: 'rose'"), 'Custom section uses navy, distinct from Domain green and Apps amber');
check(str_contains($ahome, "return '<div class=\"tool-cell\">' + hit + pinBtn(it) + '</div>';") && substr_count($ahome, "return '<div class=\"tool-cell\">' + hit + pinBtn(it) + '</div>';") >= 2 && str_contains($ahome, "it.pinKey = menu || ('home|' + sec.title + '|' + it.label)") && str_contains($ahome, 'A.pins.registerHome') && str_contains($js, 'function registerHome(list)') && str_contains($js, 'function serializePins()') && str_contains($ahome, "it.a.getAttribute('target') === '_blank'") && str_contains($ahome, 'target="_blank" rel="noopener noreferrer"'), 'every Home tile has a pin star, including tiles that are not in the menu');
check(str_contains($ahome, "function appsSection(title)") && str_contains($ahome, "it.pinKey = '';") && str_contains($ahome, "if (it.pinKey === '') { return ''; }") && str_contains($ahome, 'A.pins.dropApps') && str_contains($js, "key.indexOf('home|Apps|') === 0") && str_contains($js, 'dropApps: dropApps'), 'Apps tiles have no pin star, and a saved Apps pin is dropped');
check(str_contains($js, "var SECTION_ORDER = ['home', 'administration', 'resource', 'task', 'server', 'security', 'basic', 'advanced'];") && str_contains($js, 'm.sections = sortSections(m.sections);') && str_contains($ahome, "var CAT_ORDER = ['administration', 'resource', 'domain', 'server', 'security', 'basic', 'advanced'];") && str_contains($ahome, 'return sortCats(out);'), 'Sections list Administration, Resource, Domain, Server, Security, Basic, Advanced; the dock keeps Home first');
check(str_contains($css, '--at-top: 40px;') && str_contains($css, 'max-width: 32rem; height: 32px;') && str_contains($adash, 'html.at-home-on:not(.at-home-nav) body.atlas .div_mmm_simplicity { margin-top: calc(var(--at-top) + 8px); }'), 'the top bar is 40px on every Atlas page, with less space above admin Home');
check(str_contains($css, '--at-shell: min(1120px, calc(100% - 48px));') && str_contains($css, 'width: var(--at-shell);') && !str_contains($css, '--at-head:') && str_contains($css, 'padding: 0 calc((100% - var(--at-shell)) / 2);') && str_contains($adash, 'body.atlas .at-hchip .at-hchip-t { display: none; }') && str_contains($adash, '@media (max-width: 1100px) and (min-width: 1024px)'), 'top bar items sit in the same 1120px shell as the page content; the health chip keeps its dot and drops the status words');
check(str_contains($css, 'margin: calc(var(--at-top) + 8px) auto 0') && str_contains($css, 'padding: 8px 16px !important;') && str_contains($css, 'padding: 4px 8px !important; vertical-align: middle') && str_contains($css, 'min-height: 32px; padding: 4px 10px !important;') && str_contains($css, 'min-height: 42px !important;'), 'admin pages use compact chrome, breadcrumb, list rows and form fields; phone fields stay 42px');
check(str_contains($js, "mkIconBtn('logout', model.logout.label, 'at-logout at-hide-sm')") && str_contains($js, "name === 'logout' ? '0 0 512 512'") && str_contains($js, 'M288 0c0-17.7-14.3-32-32-32') && is_file($doc . '/theme/fontawesome/svgs/solid/power-off.svg') && str_contains((string) file_get_contents($doc . '/theme/fontawesome/svgs/solid/power-off.svg'), 'M288 0c0-17.7-14.3-32-32-32') && str_contains($js, "el('button', 'at-chip at-logout'") && str_contains($css, 'body.atlas .at-ib.at-logout { color: #ef1c1c; background: transparent; }') && str_contains($css, '.at-ffoot .at-chip.at-logout svg { color: #ef1c1c;') && !str_contains($js, 'at-btn at-logout') && !str_contains($adash, 'at-btn.at-logout'), 'Logout uses the Font Awesome power-off icon in red, with no red button background');
check(str_contains($adash, 'body.atlas .at-tools .at-theme { display: none !important; }') && str_contains($adash, 'body.atlas .at-tools .at-ib.at-logout,') && !str_contains($adash, 'body.atlas .at-tools .at-ib.at-ticket,') && str_contains($adash, 'body.atlas .at-tools .at-ib.at-notify { display: grid !important; }') && str_contains($js, "spec[0] === 'div_ticket' ? 'at-ib at-hide-sm at-ticket'") && str_contains($js, "el('button', 'at-ib at-notify'") && str_contains($js, "list.push({ act: 'theme', icon: isDark() ? 'sun' : 'moon', label: 'Theme' })"), 'phone top bar hides the theme and Ticket icons and keeps the notification bell and Logout; Theme stays on the bottom bar');
check(str_contains($js, 'M12 2.2v3.2M12 18.6v3.2') && str_contains($js, 'r="3.4"') && !str_contains($js, 'M12 2v2M12 20v2') && str_contains($css, 'body.atlas .at-ib svg { width: 18px; height: 18px; overflow: visible; }') && str_contains($css, '.at-bn svg { display: block; width: 21px; height: 21px; overflow: visible; fill: none; stroke: currentColor;'), 'the dark-mode theme icon is a sun with longer rays, and the phone Theme icon uses the same stroke');
check(str_contains($js, 'function showLogoutDialog()') && str_contains($js, 'Leaving already?') && str_contains($js, 'Stay signed in') && str_contains($js, "win.location = '/lib/php/logout.php'") && str_contains($css, '.at-card.at-logout-dlg') && str_contains($css, '.at-logout-mark') && str_contains($css, '.at-logout-go') && str_contains($js, "card.classList.remove('at-logout-dlg')") && str_contains($js, "dlg.setAttribute('aria-labelledby', 'at-logout-title')") && str_contains($js, 'id="at-dlg-title"') && str_contains($js, "dlg.setAttribute('aria-labelledby', 'at-dlg-title')"), 'Logout opens a dedicated confirm card with Stay signed in and Log out');
check(str_contains($adash, 'html.at-home-on:not(.at-home-nav) body.atlas .at-home .at-cats-wrap { flex: none; width: 100%; max-width: 100%; overflow-x: auto;'), 'admin Home phone chip row stays inside the page and scrolls sideways');
check(str_contains($ahome, '<h3 id="at-pin-h">Pinned</h3><span class="at-pinbar-n">') && str_contains($ahome, 'at-pinchip') && str_contains($adash, 'body.atlas .at-home .at-hello {') && str_contains($ahome, "fmtRate(rx) + ' in \\u00b7 '") && str_contains($adash, 'grid-template-columns: repeat(6, minmax(0, 1fr))'), 'admin Home shows a server overview with ring gauges, and Pinned is a compact chip row');
check(!str_contains($ahome, 'Good morning') && !str_contains($ahome, 'Good afternoon') && !str_contains($ahome, 'Good evening') && !str_contains($ahome, 'greetWord') && !str_contains($ahome, 'at-hello-id') && !str_contains($ahome, 'at-hello-h') && str_contains($ahome, '<span class="at-hello-ok" id="at-hello-ok"') && str_contains($adash, 'display: none; grid-column: 1 / -1;') && str_contains($adash, 'body.atlas .at-home .at-hello-ok { display: inline-flex; }'), 'admin Home has no salutation; the health pill sits above the graphs only on a phone, where the top-bar chip is hidden');
check(str_contains($ahome, 'function syncPinNav()') && str_contains($ahome, 'data-pin-scroll="-1"') && str_contains($ahome, 'Show previous pinned items') && str_contains($ahome, 'Show next pinned items') && str_contains($ahome, 'list.scrollWidth > list.clientWidth + 2') && str_contains($adash, 'body.atlas .at-home .at-pin-nav') && str_contains($css, '.tool-pin, .at-pin-nav, .at-pinchip)'), 'Pinned shows left and right arrows only when the chips overflow the visible row');
check(str_contains($adash, 'body.atlas .at-home .at-pinchip:hover { text-decoration: none; color: var(--ink); }') && !str_contains($adash, 'body.atlas .at-home .at-pinchip:hover, body.atlas .at-home .at-pinchip:focus-visible'), 'Pinned chips do not tint on hover and do not underline the label');
check(str_contains($js, 'function moveTabs()') && str_contains($js, 'crumb.parentNode.insertBefore(tabs, crumb.nextSibling)') && str_contains($js, 'try { moveTabs(); }') && str_contains($css, 'body.atlas .verb4 + .div_tab_block') && str_contains($css, 'html.at-js:not(.at-tabs-ready) body.atlas .div_mmm_simplicity > .div_tab_block'), 'breadcrumb above, tabs below on every page (tab strip moved after .verb4; hidden until moved, timer fallback)');
$dashcss = (string) file_get_contents($doc . '/theme/css/atlas-dash.css');
check(!str_contains($js, "el('nav', 'at-crumb')") && !str_contains($js, 'function setCrumb') && !str_contains($dashcss, '.at-crumb') && !str_contains($dashcss, '.at-srv'), 'top bar has no server / page crumb (localhost / Home); the page breadcrumb is under the bar');
check(!str_contains($gen, "portconfig_b-kloxowrapper") && !str_contains($gen, "portconfig_b-randomimage_flag") && !str_contains($gen, "portconfig_b-chooseimage") && !str_contains($gen, 'select-kloxo-wrapper') && str_contains($gen, "portconfig_b-redirecttodomain"), 'Control Panel Configure has no Select Wrapper / login background fields (ports and redirects only)');

$stats = (string) file_get_contents($doc . '/lib/php/kloxo_stats.php');
check(str_contains($stats, 'var(--surface') && str_contains($stats, 'var(--accent') && str_contains($stats, 'var(--muted') && !str_contains($stats, 'width:910px') && str_contains($stats, 'class="kloxo-stats-bar"'), 'Visitor Stats uses the Atlas tokens (surface/accent/muted, full width, themed chart bars) with legacy fallbacks');
check(str_contains($css, 'body.atlas .kloxo-stats a.kloxo-stats-range-on') && str_contains($css, 'body.atlas .kloxo-stats .kloxo-stats-card .val'), 'Visitor Stats range pills / numbers beat the generic Atlas link and paragraph resets (scoped to body.atlas)');

$node = trim((string) @shell_exec('command -v node 2>/dev/null'));
if ($node !== '') {
	$out = [];
	$rc = 0;
	exec(escapeshellarg($node) . ' --check ' . escapeshellarg($doc . '/theme/js/atlas.js') . ' 2>&1', $out, $rc);
	check($rc === 0, 'atlas.js parses (node --check)');
	exec(escapeshellarg($node) . ' --check ' . escapeshellarg($doc . '/theme/js/kloxo-toast.js') . ' 2>&1', $out, $rc);
	check($rc === 0, 'kloxo-toast.js parses (node --check)');
	foreach (['atlas-home.js', 'atlas-icons.js'] as $f) {
		exec(escapeshellarg($node) . ' --check ' . escapeshellarg($doc . '/theme/js/' . $f) . ' 2>&1', $out, $rc);
		check($rc === 0, $f . ' parses (node --check)');
	}
} else {
	printf("  skip node not installed: JS syntax not checked\n");
}

check(!str_contains($css, ':has(.div_home_page)') && str_contains($css, '.div_content:has(.div_home_right > *) {'), 'only a real dashboard (tiles in .div_home_right) drops the content card; pages with an empty Home table keep it');

check(str_contains($js, 'function initTips') && str_contains($js, "td.collist a.insidelist") && str_contains($js, "try { initTips(); }")
	&& str_contains($js, "removeAttribute('title')") && str_contains($css, 'body.atlas .at-tip.on') && str_contains($css, 'pointer-events: none'),
	'list-row icons get an instant Atlas action-name popover (title moved to data-at-tip, fallback from the link action)');
check(str_contains($js, "n.closest('.at-ib')") && str_contains($js, 'function bindFrameTips') && str_contains($js, 'bindFrameTips: bindFrameTips')
	&& str_contains($css, 'background: var(--lg-tip-fill)') && str_contains($css, 'font-size: 12px !important; font-weight: 600 !important'),
	'top-bar and File Manager icon labels use the Atlas liquid-glass tooltip');
check(str_contains($js, 'function tipAdopt') && str_contains($js, "querySelectorAll('[title]')")
	&& str_contains($js, "n.closest('[data-at-tip], [title], button[aria-label], a[aria-label], [role=\"button\"][aria-label]')")
	&& str_contains($js, "attributeFilter: ['title', 'aria-label']") && str_contains($js, 'function tipAdoptAriaNode')
	&& str_contains($css, 'body.atlas .at-tip.on') && str_contains($css, 'backdrop-filter: var(--lg-tip-blur)')
	&& str_contains($css, '--lg-tip-fill:') && str_contains($css, '--lg-tip-blur: blur(6px) saturate(180%) brightness(1.08)')
	&& str_contains($css, 'body.atlas .at-tip::before, .at-tip::before') && str_contains($css, 'background: var(--lg-tip-sheen)')
	&& str_contains($css, 'radial-gradient(120% 80% at 15% 0%') && str_contains($css, 'body.atlas .at-tip-rim, .at-tip-rim')
	&& str_contains($css, 'inset 1px 1px 1px rgb(255 255 255 / .65)')
	&& str_contains($js, "el('i', 'at-tip-rim')") && str_contains($js, "el('span', 'at-tip-txt')")
	&& str_contains($css, '.at-dock {') && str_contains($css, '.at-bnav {')
	&& str_contains($css, '.at-fly {') && str_contains($css, 'background: var(--lg-menu)')
	&& str_contains($css, '.at-dk::after') && str_contains($css, 'background: var(--lg-tip-fill); color: var(--lg-tip-ink)')
	&& str_contains($css, 'backdrop-filter: var(--lg-blur)') && str_contains($css, '--lg-blur: blur(32px)')
	&& str_contains($js, 'function tipAnchor') && str_contains($js, 'box.width >= 4 && box.height >= 4')
	&& str_contains($js, 'tipAnchor(a).getBoundingClientRect()')
	&& str_contains($js, "n.closest('.at-brand, .at-cmd, .at-notify-drop, .at-dash .tool, .at-pinchip, .div_container_icons, .verb4, .div_tab_block')")
	&& str_contains($js, "nb.title = nsrc.getAttribute('title') || 'Notifications'")
	&& str_contains($js, "notifyBtn.setAttribute('data-at-tip', notifyBtn.getAttribute('aria-label'))")
	&& str_contains($js, "if (ib && tipSkip(ib)) { return null; }")
	&& str_contains($js, 'function tipListItem') && str_contains($js, ".file-table tbody tr") && str_contains($js, ".fm-row") && str_contains($js, "#tree-panel .tree-node") && str_contains($js, ".fm-tree-r")
	&& str_contains($js, "n.closest('.div_showhide')") && str_contains($js, "root.classList.contains('at-fm')")
	&& str_contains($js, "n.closest('td.collist')") && str_contains($js, "n.closest('.tableheadtext')")
	&& str_contains($js, "n.querySelector('.tableheadtext')") && !str_contains($js, 'toggle_boot_state')
	&& str_contains($js, 'if (tipListItem(n))') && str_contains($js, "n.closest('.at-dk') || tipListItem(n)") && str_contains($js, "tag === 'IFRAME'")
	&& str_contains($js, 'function tipModalClose') && str_contains($js, '.kloxo-modal-close, .kp-x')
	&& !str_contains($adash, '.tool:hover { transform:') && !str_contains($css, 'body.atlas .div_container_icons:hover'),
	'hover shows data-at-tip or aria-label in a visible Apple liquid-glass Atlas tooltip, and the bottom menu keeps the glass dock');

$crumbSrc = (string) @file_get_contents($doc . '/lib/html/objectactionlib.php');
$coreSrc = (string) @file_get_contents($doc . '/theme/coredisplaylib.php');
check(str_contains($crumbSrc, 'function kloxo_crumb_icon_name') && str_contains($coreSrc, 'kloxo-crumb-ico') && str_contains($css, '.kloxo-crumb-ico'),
	'breadcrumb icon is a Font Awesome SVG per object kind in a soft tile (old red glyph only as fallback)');

check(str_contains($js, 'function buildPhpPage') && str_contains($js, 'form[name*="php_configure"]') && str_contains($js, "buildPhpPage(); }")
	&& str_contains($js, 'bk-presets') && str_contains($js, 'bk-dirty') && str_contains($css, '.bk-phpgrid') && str_contains($css, '.bk-phpbar'),
	'Advanced PHP Configure (merged phpini form) is regrouped by atlas.js into section cards with search, presets and an edited counter; the legacy form is moved, not rewritten');
$phpIniSrc = (string) @file_get_contents($doc . '/driver/pserver/phpinilib.php');
check(str_contains($phpIniSrc, 'array_merge($this->getLocalList(), $this->getExtraList())')
	&& !str_contains($phpIniSrc, "'a=updateform&sa=extraedit',"),
	'phpini updateform returns basic + advanced fields for every subaction and the tab list has one entry');

check(str_contains($js, "at-tab-single") && str_contains($js, ':scope > .verb, :scope > .verb3') && str_contains($css, '.div_tab_block.at-tab-single { display: none !important; }'),
	'a beige tab strip with a single tab is hidden (it repeats the breadcrumb); strips with two or more tabs are kept');

check(str_contains($js, 'scopes: scopes.length > 1 ? scopes : []') && str_contains($js, 'if (lab === \'\' || seen[lab]) { return; }'),
	'menu scope chips are de-duplicated by label and dropped when fewer than two remain (no "admin admin" / "localhost localhost")');

$dashCss = (string) @file_get_contents($doc . '/theme/css/atlas-dash.css');
check(str_contains($dashCss, 'html.at-home-nav body.atlas .at-dash .tool-ic { width: 44px; height: 44px;') && str_contains($dashCss, 'html.at-home-nav body.atlas .at-dash .tool-svg { width: 26px; height: 26px; }'),
	'client / domain Home tool icons are larger (html.at-home-nav only; the admin Home keeps the compact tiles)');

printf("\n%d passed, %d failed\n", $pass, $fail);
exit($fail > 0 ? 1 : 0);
