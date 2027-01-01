<?php
declare(strict_types=1);

/**
 * FileGator panel plug: SSO ticket, home checks, proxy path, install wiring.
 */

$repo = dirname(__DIR__, 2);
require_once $repo . '/kloxo/httpdocs/lib/php/kloxo_filegator.php';

$fail = 0;
$ok = 0;
function check(bool $cond, string $msg): void
{
	global $fail, $ok;
	if ($cond) {
		echo "  ok   $msg\n";
		$ok++;
	} else {
		echo "  FAIL $msg\n";
		$fail++;
	}
}

$tmp = sys_get_temp_dir() . '/kloxo-fg-test-' . getmypid();
mkdir($tmp . '/private', 0700, true);
KloxoFilegator::$homeOverride = $tmp;
file_put_contents($tmp . '/sso.secret', str_repeat('ab', 32) . "\n");
file_put_contents($tmp . '/private/config.json', json_encode(array(
	'storage' => array('type' => 'local', 'root' => $tmp),
)) . "\n");

$secret = str_repeat('ab', 32);
$url = KloxoFilegator::ssoUrl('alice', $secret, 1792933215, 'cf9683ba000000000000000000000000', 60);
check(str_starts_with($url, '/filegator/auth/sso?'), 'SSO URL uses the FileGator base path');
parse_str((string) parse_url($url, PHP_URL_QUERY), $q);
$payload = 'alice|panel|1792933275|cf9683ba000000000000000000000000';
check(($q['sig'] ?? '') === hash_hmac('sha256', $payload, $secret), 'SSO signature is HMAC-SHA256 over user|app|exp|nonce');
check(($q['user'] ?? '') === 'alice' && ($q['app'] ?? '') === 'panel' && (string) ($q['exp'] ?? '') === '1792933275', 'SSO query carries the signed fields');

check(KloxoFilegator::cleanHome('/home/alice') === '/home/alice', 'a normal home is kept');
check(KloxoFilegator::cleanHome('/home/../etc') === null, 'a parent segment is refused');
check(KloxoFilegator::cleanHome('home/alice') === null, 'a relative home is refused');
check(KloxoFilegator::usernameFor('bob', '/home/bob') === KloxoFilegator::usernameFor('bob', '/home/bob'), 'the FileGator user is stable for one login and root');
check(KloxoFilegator::usernameFor('bob', '/home/bob') !== KloxoFilegator::usernameFor('bob', '/home/bob/site'), 'a different root gets a different FileGator user');
check((bool) preg_match('/^p[a-f0-9]{16}$/', KloxoFilegator::usernameFor('bob', '/home/bob')), 'the FileGator user name is a short safe id');

check(KloxoFilegator::proxyPath('/js/app.js') === '/js/app.js', 'a FileGator asset path is accepted');
check(KloxoFilegator::proxyPath('/../etc/passwd') === null, 'a proxy path with .. is refused');
check(KloxoFilegator::proxyQuery('path=%2F.file&path=%2F.VolumeIcon.icns') === 'path=%2F.file&path=%2F.VolumeIcon.icns', 'a batch download keeps every selected path');
check(KloxoFilegator::proxyQuery('fgpath=%2Fapi%2Ffiles%2Fbatch&path=%2Fa&path=%2Fb') === 'path=%2Fa&path=%2Fb', 'the panel rewrite key is dropped and both download paths stay');
check(KloxoFilegator::permissions(true) === 'read|download|batchdownload', 'a read-only File Manager cannot write');
check(str_contains(KloxoFilegator::permissions(false), 'upload') && str_contains(KloxoFilegator::permissions(false), 'chmod'), 'a writable File Manager can upload and change permissions');

$home = $tmp . '/account';
mkdir($home, 0755);
$ensured = KloxoFilegator::ensureUser(KloxoFilegator::usernameFor('bob', $home), 'bob', $home, KloxoFilegator::permissions(false));
check(!empty($ensured['ok']), 'ensureUser writes the FileGator account');
$users = json_decode((string) file_get_contents($tmp . '/private/users.json'), true);
$row = null;
if (is_array($users)) {
	foreach ($users as $item) {
		if (is_array($item) && ($item['username'] ?? '') === KloxoFilegator::usernameFor('bob', $home)) {
			$row = $item;
		}
	}
}
check(is_array($row) && ($row['homedir'] ?? '') === '/account' && ($row['role'] ?? '') === 'user', 'the FileGator account is confined to that home');
check(KloxoFilegator::relativeHome('/') === null, 'a File Manager root of / stays outside a storage root that is not /');
check(KloxoFilegator::relativeHome($home) === '/account', 'a home inside the storage root is stored relative to it');
file_put_contents($tmp . '/private/config.json', json_encode(array(
	'storage' => array('type' => 'local', 'root' => '/'),
)) . "\n");
check(KloxoFilegator::relativeHome('/') === '/', 'a File Manager root of / is the FileGator home when storage is /');
check(KloxoFilegator::relativeHome($home) === (realpath($home) ?: $home), 'a folder keeps its own path when storage is /');
file_put_contents($tmp . '/private/config.json', json_encode(array(
	'storage' => array('type' => 'local', 'root' => $tmp),
)) . "\n");
check(is_array($row) && isset($row['password']) && str_starts_with((string) $row['password'], '$2'), 'the FileGator account password is a hash');

$open = (string) file_get_contents($repo . '/kloxo/httpdocs/theme/lbin/filegator-open.php');
$proxy = (string) file_get_contents($repo . '/kloxo/httpdocs/theme/lbin/filegator-proxy.php');
$js = (string) file_get_contents($repo . '/kloxo/httpdocs/theme/js/atlas-files.js');
$hia = (string) file_get_contents($repo . '/kloxo/init/hiawatha.conf.base');
$ins = (string) file_get_contents($repo . '/kloxo/bin/install/install-filegator');
$sh = (string) file_get_contents($repo . '/install.sh');
$up = (string) file_get_contents($repo . '/kloxo/bin/kloxocp');
check(str_contains($open, 'KloxoFilegator::ssoUrl') && str_contains($open, 'isPanelFileManager'), 'the open endpoint signs in only a panel File Manager');
$pserverLib = (string) file_get_contents($repo . '/kloxo/httpdocs/driver/pserver/pserverlib.php');
$pserverCore = (string) file_get_contents($repo . '/kloxo/httpdocs/driver/pserver/pservercorelib.php');
$ffileLib = (string) file_get_contents($repo . '/kloxo/httpdocs/driver/pserver/ffilelib.php');
check(str_contains($pserverLib, 'a=show&l[class]=ffile&l[nname]=/') && !str_contains($pserverLib, 'a=show&l[class]=ffile&l[nname]=";'), 'the server File Manager link names the root folder');
check(str_contains($pserverCore, 'a=show&l[class]=ffile&l[nname]=/') && !str_contains($pserverCore, 'a=show&l[class]=ffile&l[nname]=";'), 'the server core File Manager link names the root folder');
check(str_contains($ffileLib, "strtolower(\$class) === 'ffile' && \$nname === ''") && str_contains($ffileLib, "\$nname = '/'"), 'an empty File Manager name in the page path is stored as the root');
check(str_contains($proxy, 'loadScope') && str_contains($proxy, '127.0.0.1') && str_contains($proxy, 'issueSession') && str_contains($proxy, 'blockedAuthPath'), 'the proxy requires a panel File Manager scope, renews FileGator from that session, and talks to loopback');
check(str_contains($proxy, 'proxyRequestBody') && str_contains($proxy, 'HTTP/\\S+') && str_contains($proxy, 'http_response_code($status)'), 'the proxy rebuilds a multipart upload and sends FileGator status before the body');
$embedCss = (string) file_get_contents($repo . '/kloxo/httpdocs/theme/css/filegator-embed.css');
$sample = KloxoFilegator::panelHtml("<html><head><title>FileGator</title><script type=\"module\" src=\"js/app.js\"></script></head><body></body></html>");
check(str_contains($sample, '/theme/css/filegator-embed.css') && str_contains($sample, '</head>') && !str_contains($sample, 'filegator-panel.js') && !str_contains($sample, 'filegator-panel.css'), 'the FileGator page loads the embed stylesheet and keeps FileGator\'s own scripts');
check(str_contains($sample, 'src="js/app.js"') && !str_contains($sample, 'js/app.js?v='), 'the FileGator entry module stays the stock script');
check(KloxoFilegator::panelHtml($sample) === $sample, 'the embed stylesheet is added only once');
$loginHtml = "<html><head><title>FileGator</title></head><body><div id=\"login-view\" class=\"login-view\"><form id=\"login-form\"><input id=\"login-username\" type=\"text\" /><input id=\"login-password\" type=\"password\" /><button>Log in</button></form></div><div id=\"share-view\" class=\"share-view hidden\"></div><div id=\"browser-view\"></div></body></html>";
$stripped = KloxoFilegator::panelHtml($loginHtml);
check(!str_contains($stripped, 'Log in') && !str_contains($stripped, 'type="password"') && !str_contains($stripped, 'type="text"') && str_contains($stripped, 'id="login-view"') && str_contains($stripped, 'browser-view'), 'the File Manager page drops the FileGator login form');
check(KloxoFilegator::blockedAuthPath('/api/auth/login') && KloxoFilegator::blockedAuthPath('/api/auth/mfa') && !KloxoFilegator::blockedAuthPath('/api/auth/me') && !KloxoFilegator::blockedAuthPath('/auth/sso'), 'FileGator password login is closed and the panel SSO ticket stays open');
$appSrc = "import { createBrowser } from \"./views/browser.js\";\n";
check(KloxoFilegator::panelAppJs($appSrc) === $appSrc, 'the File Manager entry module is served unchanged');
$cssFile = $repo . '/kloxo/httpdocs/theme/css/filegator-embed.css';
check(str_contains($sample, '/theme/css/filegator-embed.css?v=' . (string) filemtime($cssFile)), 'the File Manager stylesheet URL changes when the file changes');
check(str_contains($proxy, 'panelHtml') && str_contains($proxy, 'text/html'), 'the proxy adds the panel stylesheet to the FileGator page');
check(!str_contains($proxy, 'panelBrowserJs') && !str_contains($proxy, 'panelAppJs'), 'the proxy streams FileGator scripts without rewriting them');
check(str_contains($embedCss, '.app-brand') && str_contains($embedCss, '#btn-user-menu') && str_contains($embedCss, '#user-menu') && str_contains($embedCss, 'height: 100%'), 'the embed stylesheet hides the FileGator account menu and fills the frame');
check(str_contains($embedCss, '.tree-panel-title') && str_contains($embedCss, '.tree-panel-head') && str_contains($embedCss, 'display: none !important'), 'the folder sidebar has no Folders title');
check(str_contains($js, 'function paintGatorTreeJump') && str_contains($js, 'Collapse All') && str_contains($js, 'function gatorCollapseAll') && str_contains($embedCss, '.kloxo-tree-jump') && str_contains($embedCss, 'house.svg'), 'the folder sidebar has a path field, Go and Collapse All');
check(str_contains($js, 'function ensureGatorTreePref') && str_contains($js, "localStorage.setItem('filegator.tree', 'open')") && str_contains($js, 'function ensureGatorTreeBuilt') && str_contains($js, '#tree-panel-body') && str_contains($embedCss, '.tree-panel.hidden') && str_contains($embedCss, 'display: none !important'), 'a first File Manager visit opens the folder tree, and a closed tree hides the empty sidebar');
check(str_contains($embedCss, '--max-width: none') && str_contains($embedCss, '.browser-card') && str_contains($embedCss, '#breadcrumb'), 'the embed stylesheet lets FileGator use the full frame and hides the path breadcrumb');
check(str_contains($embedCss, '#btn-upload-label') && str_contains($embedCss, 'content: none !important') && !str_contains($embedCss, 'content: "Upload"') && !str_contains($embedCss, 'content: "Refresh"') && str_contains($embedCss, '.tree-name.is-current') && str_contains($embedCss, '.file-table tbody tr:hover'), 'the embed toolbar is icon-only, hover names come from the Atlas tip, and the tree and rows use the panel theme');
check(str_contains($embedCss, '/theme/fontawesome/svgs/solid/folder.svg') && str_contains($embedCss, '/theme/fontawesome/svgs/solid/file.svg') && str_contains($embedCss, '/theme/fontawesome/svgs/solid/upload.svg') && str_contains($embedCss, 'data-new="folder"') && str_contains($embedCss, 'data-new="file"') && str_contains($embedCss, '#btn-new') && str_contains($js, 'function ensureGatorNewButtons') && str_contains($js, 'function gatorChooseNew') && str_contains($js, 'kloxo-gator-new-folder') && str_contains($js, 'kloxo-gator-new-file') && !str_contains($embedCss, '/theme/fontawesome/svgs/solid/plus.svg') && str_contains($embedCss, '/theme/fontawesome/svgs/solid/folder-tree.svg') && str_contains($embedCss, '/theme/img/fm-refresh.svg') && !str_contains($embedCss, '/theme/fontawesome/svgs/solid/arrows-rotate.svg') && str_contains($embedCss, '/theme/fontawesome/svgs/solid/ellipsis.svg') && str_contains($embedCss, '/theme/fontawesome/svgs/solid/chevron-right.svg') && str_contains($embedCss, '.row-menu-icon::before') && str_contains($embedCss, 'data-action="edit"') && str_contains($embedCss, 'data-action="chmod"') && str_contains($embedCss, 'data-action="delete"') && str_contains($js, 'function paintGatorKinds') && str_contains($js, 'data-kloxo-kind'), 'File Manager icons use the panel Font Awesome set, including the row action menu');
check(str_contains($embedCss, 'data-new="folder"]:hover') && str_contains($embedCss, 'color: var(--kloxo-folder) !important') && str_contains($embedCss, 'a.file-name.is-dir .file-icon') && str_contains($embedCss, '--kloxo-folder: #f69e00'), 'New folder and File Manager folders use the folder orange');
check(str_contains($embedCss, 'data-cmd="move"]::before { -webkit-mask-image: url("/theme/img/fm-move.svg")') && str_contains($embedCss, 'data-cmd="rename"]::before { -webkit-mask-image: url("/theme/img/fm-rename.svg")') && str_contains($embedCss, 'data-cmd="zip"]::before { -webkit-mask-image: url("/theme/fontawesome/svgs/solid/box-archive.svg")') && str_contains($embedCss, 'data-cmd="unzip"]::before { -webkit-mask-image: url("/theme/img/fm-unzip.svg")') && str_contains($embedCss, 'data-cmd="size"]::before { -webkit-mask-image: url("/theme/fontawesome/svgs/solid/hard-drive.svg")') && str_contains($embedCss, 'data-action="move"] .row-menu-icon::before { -webkit-mask-image: url("/theme/fontawesome/svgs/solid/right-to-bracket.svg")') && str_contains($embedCss, 'data-action="rename"] .row-menu-icon::before { -webkit-mask-image: url("/theme/fontawesome/svgs/solid/file-signature.svg")') && str_contains($embedCss, 'data-action="zip"] .row-menu-icon::before { -webkit-mask-image: url("/theme/fontawesome/svgs/solid/box-archive.svg")') && str_contains($embedCss, 'data-action="unzip"] .row-menu-icon::before { -webkit-mask-image: url("/theme/fontawesome/svgs/solid/file-export.svg")') && str_contains($embedCss, 'data-action="size"] .row-menu-icon::before { -webkit-mask-image: url("/theme/fontawesome/svgs/solid/hard-drive.svg")') && !str_contains($embedCss, 'data-cmd="move"]::before { -webkit-mask-image: url("/theme/fontawesome/svgs/solid/up-down-left-right.svg")') && !str_contains($embedCss, 'data-cmd="rename"]::before { -webkit-mask-image: url("/theme/fontawesome/svgs/solid/i-cursor.svg")') && !str_contains($embedCss, 'data-cmd="size"]::before { -webkit-mask-image: url("/theme/fontawesome/svgs/solid/calculator.svg")'), 'Move, Rename, Zip, Unzip and Calculate size use clearer File Manager icons');
$unzipSvg = (string) file_get_contents($repo . '/kloxo/httpdocs/theme/img/fm-unzip.svg');
check(str_contains($unzipSvg, 'viewBox="0 0 256 256"') && str_contains($unzipSvg, 'M 126.99 17.01') && str_contains($unzipSvg, 'M 99.75 84.61') && str_contains($embedCss, 'data-cmd="unzip"]::before { -webkit-mask-image: url("/theme/img/fm-unzip.svg")'), 'the File Manager Unzip toolbar icon is the open box with an upward arrow');
$moveSvg = (string) file_get_contents($repo . '/kloxo/httpdocs/theme/img/fm-move.svg');
check(str_contains($moveSvg, 'viewBox="0 0 256 256"') && str_contains($moveSvg, 'M 80.32 35.45') && str_contains($moveSvg, 'fill-rule="evenodd"') && str_contains($embedCss, 'data-cmd="move"]::before { -webkit-mask-image: url("/theme/img/fm-move.svg")'), 'the File Manager Move toolbar icon is the curved arrow beside two squares');
check(str_contains($embedCss, 'grid-template-columns: minmax(0, 1fr) minmax(180px, 280px)') && str_contains($embedCss, '.app-header') && str_contains($embedCss, 'grid-column: 2') && str_contains($embedCss, '.header-search'), 'the File Manager search sits on the right of the toolbar row');
check(str_contains($embedCss, 'border-radius: 11px !important') && str_contains($embedCss, 'height: 32px !important') && str_contains($embedCss, '.header-search-box:focus-within') && str_contains($embedCss, 'font: 500 13.5px/1 Inter') && str_contains($embedCss, '.header-search-box::before') && str_contains($embedCss, 'magnifying-glass.svg') && str_contains($embedCss, '.header-search-icon') && str_contains($embedCss, 'display: none !important'), 'the File Manager search bar uses the panel search height, radius, type and magnifying glass');
check(str_contains($js, 'function paintGatorSearchModal') && str_contains($js, 'function gatorApplySearchPick') && str_contains($js, 'kloxo-search-modal') && str_contains($js, 'kloxo-search-field') && str_contains($js, 'restoreGatorSearchBox') && str_contains($js, 'gatorSearchPick.at') && str_contains($embedCss, '.kloxo-search-modal.is-open') && str_contains($embedCss, '.kloxo-search-modal .header-search-results') && str_contains($embedCss, '.kloxo-search-modal .header-search-box'), 'File Manager search results open in a modal that keeps the search field, and a choice lands in the listing');
check(str_contains($embedCss, '.file-table th.col-select') && str_contains($embedCss, '.file-table td.col-select') && str_contains($js, 'function bindGatorRowSelect') && str_contains($js, '.row-check'), 'the File Manager listing hides the checkbox column and still selects by row');
check(str_contains($js, 'function paintGatorPerms') && str_contains($js, 'function loadGatorPerms') && str_contains($js, 'file-owner.php?dir=') && str_contains($js, "th.textContent = 'Perms'") && str_contains($embedCss, '.col-perms') && str_contains($embedCss, '.file-table th.col-perms') && str_contains($embedCss, 'font-family: Inter, ui-sans-serif, system-ui, sans-serif') && str_contains($embedCss, '.file-table td.col-perms'), 'the File Manager listing has a Perms column');
check(str_contains($js, 'function paintGatorTimes') && str_contains($js, "return hit[1] + '-' + pad(month) + '-' + pad(day) + ', ' + pad(hour) + ':' + hit[5]") && str_contains($js, 'data-kloxo-mtime') && str_contains($embedCss, 'width: 11.8rem') && str_contains($embedCss, 'td.col-meta') && str_contains($embedCss, 'th.col-time .sort-button') && str_contains($embedCss, 'justify-content: flex-start !important'), 'the File Manager Modified column uses 2026-12-25, 18:27');
check(str_contains($embedCss, 'padding: 2px 8px !important') && str_contains($embedCss, 'height: 28px !important') && str_contains($embedCss, 'min-height: 22px !important') && str_contains($embedCss, '"meta meta"') && !str_contains($embedCss, '"meta meta actions"') && !str_contains($embedCss, '"select meta meta actions"'), 'File Manager listing rows stay compact');
check(str_contains($embedCss, '.file-table th.col-actions') && str_contains($embedCss, '.file-table td.col-actions') && str_contains($embedCss, 'display: none !important') && str_contains($js, "new MouseEvent('contextmenu'") && str_contains($js, 'function gatorRunMenu'), 'the File Manager listing hides the actions column and still opens the actions list from a right-click');
check(str_contains($js, 'function paintGatorTools') && str_contains($js, 'function gatorCmdOn') && str_contains($js, 'function paintGatorBrowseButtons') && str_contains($js, "id: 'rename'") && str_contains($js, "id: 'size'") && !str_contains($js, "id: 'share'") && !str_contains($embedCss, 'data-cmd="share"]') && str_contains($embedCss, '.kloxo-gator-cmd') && str_contains($js, "id: 'size', label: 'Calculate size'") && str_contains($js, "id: 'chmod', label: 'Permissions', menu: 'Mode'") && !str_contains($js, "id: 'chmod', label: 'Mode'") && str_contains($embedCss, '#selection-actions') && str_contains($embedCss, '.selection-actions') && !str_contains($embedCss, 'choose an action') && !str_contains($embedCss, '.browser-view.is-selecting .pathbar-actions > .kloxo-gator-cmd') && !str_contains($embedCss, '#btn-upload.hidden') && !str_contains($embedCss, '.kloxo-gator-new.hidden'), 'the File Manager toolbar always lists every action icon and only disables a command that cannot run');
check(str_contains($js, 'AtlasChrome.bindFrameTips(frame)'), 'File Manager toolbar icons use the Atlas tooltip');
$atlasJs = (string) file_get_contents($repo . '/kloxo/httpdocs/theme/js/atlas.js');
check(str_contains($atlasJs, 'function tipListItem') && str_contains($atlasJs, ".file-table tbody tr") && str_contains($atlasJs, 'if (tipListItem(n)) { return null; }') && str_contains($atlasJs, "n.removeAttribute('title')") && str_contains($atlasJs, "n.removeAttribute('data-at-tip')"), 'File Manager list items do not show a hover message');
check(str_contains($atlasJs, "#tree-panel .tree-node") && str_contains($atlasJs, ".tree-dialog .tree-node") && str_contains($atlasJs, ".fm-tree-r"), 'File Manager folder tree nodes do not show a hover message');
check(!str_contains($js, "frame.title = 'File Manager'") && str_contains($js, "frame.setAttribute('aria-label', 'File Manager')") && str_contains($atlasJs, "tag === 'IFRAME'"), 'the File Manager frame does not show a File Manager hover message while the page loads');
check(str_contains($js, 'function paintGatorToolbarOrder') && str_contains($js, "getElementById('btn-tree')") && str_contains($js, "getElementById('btn-refresh')") && str_contains($js, 'bar.insertBefore(tree, bar.firstElementChild)') && str_contains($js, 'bar.appendChild(refresh)') && str_contains($js, 'paintGatorToolbarOrder(frameDoc)'), 'the File Manager toolbar puts the folder tree first and Refresh last');
$refreshSvg = (string) file_get_contents($repo . '/kloxo/httpdocs/theme/img/fm-refresh.svg');
check(str_contains($refreshSvg, 'viewBox="0 0 256 256"') && str_contains($refreshSvg, 'fill-rule="evenodd"') && str_contains($refreshSvg, 'M 115.00 4.00') && str_contains($embedCss, '#btn-refresh::before { -webkit-mask-image: url("/theme/img/fm-refresh.svg")') && str_contains($js, "tbtn('refresh', 'fm-refresh', 'Refresh')") && str_contains($js, "name === 'fm-refresh'") && str_contains($js, 'function paintGatorBrowseIcons') && str_contains($js, "['btn-upload', 'upload', 'Upload']") && str_contains($js, "['btn-refresh', 'refresh', 'Refresh']") && str_contains($js, 'kloxo-gator-svg') && str_contains($js, 'M12 15.5V5') && str_contains($embedCss, '.kloxo-gator-svg') && str_contains($embedCss, '#btn-upload.kloxo-gator-drawn::before') && str_contains($embedCss, '#btn-refresh.kloxo-gator-drawn::before'), 'the File Manager Refresh toolbar icon is the supplied circular arrow, and Upload and Refresh are drawn as inline icons with a name');
check(str_contains($js, "getElementById('btn-upload')") && str_contains($js, '.kloxo-gator-cmd[data-cmd="download"]') && str_contains($js, 'download.previousElementSibling !== upload') && str_contains($js, 'bar.insertBefore(download, upload.nextSibling)'), 'the File Manager toolbar puts Download immediately to the right of Upload');
check(str_contains($js, "id: 'cut'") && str_contains($js, "id: 'paste'") && str_contains($js, 'function gatorCutSelection') && str_contains($js, 'function gatorPasteClip') && str_contains($embedCss, 'data-cmd="copy"]::before { -webkit-mask-image: url("/theme/img/fm-copy.svg")') && str_contains($embedCss, 'data-cmd="cut"]::before { -webkit-mask-image: url("/theme/img/fm-cut.svg")') && str_contains($embedCss, 'data-cmd="paste"]::before { -webkit-mask-image: url("/theme/img/fm-paste.svg")') && is_file($repo . '/kloxo/httpdocs/theme/img/fm-copy.svg') && is_file($repo . '/kloxo/httpdocs/theme/img/fm-cut.svg') && is_file($repo . '/kloxo/httpdocs/theme/img/fm-paste.svg'), 'the File Manager toolbar has Cut and Paste and uses the supplied Copy icon');
check(str_contains($js, "id: 'copy', label: 'Copy' }") && !str_contains($js, "id: 'copy', label: 'Copy', batch: 'btn-batch-copy'") && str_contains($js, 'function gatorCopySelection') && str_contains($js, "gatorStoreClip(frameDoc, rows, 'copy')") && str_contains($js, "cmd.id === 'copy'") && str_contains($js, "gatorClip.action === 'copy' ? '/filegator/api/files/copy'") && str_contains($js, "if (id === 'paste') { return gatorClip.paths.length > 0 && gatorCaps.write; }"), 'Copy keeps the selection on the clipboard so Paste can run later');
$ownCss = (string) file_get_contents($repo . '/kloxo/httpdocs/theme/css/atlas-files.css');
check(str_contains($js, "id: 'own'") && str_contains($js, "label: 'Ownership'") && str_contains($js, 'function openOwnModal') && str_contains($js, 'file-owner.php') && str_contains($js, "cmd.id === 'own'") && str_contains($embedCss, 'data-cmd="own"]::before') && str_contains($embedCss, 'user.svg') && str_contains($js, "label: 'Ownership'") && str_contains($ownCss, '.kloxo-own-modal') && str_contains($js, "ibtn('user', 'Ownership'"), 'the File Manager toolbar has Ownership and opens it in a modal');
check(str_contains($js, "var gatorViewExts = ['.ico', '.gif', '.png', '.jpg', '.jpeg', '.webp', '.svg'") && str_contains($js, "id === 'view'") && str_contains($js, 'gatorNameEnds(name, gatorViewExts)') && str_contains($js, 'function openImageViewer') && str_contains($js, "cmd.id === 'view'") && str_contains($js, 'file-preview.php?path=') && str_contains($ownCss, '.kloxo-image-modal'), 'the File Manager View button opens ico, gif, png, jpg, jpeg, webp and svg in the image viewer');
check(str_contains($js, 'function gatorNoExt') && str_contains($js, 'gatorNoExt(name)') && str_contains($js, 'function openPlainEditor') && str_contains($js, 'file-edit.php') && str_contains($js, 'function bindGatorPlainEdit') && str_contains($js, 'file-table input[type="checkbox"]') && str_contains($js, 'gatorSelectOnly(frameDoc, row);') && str_contains($ownCss, '.kloxo-edit-modal') && is_file($repo . '/kloxo/httpdocs/theme/lbin/file-edit.php'), 'the File Manager Edit button is active for a file with no extension');
check(str_contains($js, 'function paintGatorMoveConfirm') && str_contains($js, 'function bindGatorMoveGuard') && str_contains($js, "confirm.textContent = 'Confirm'") && str_contains($js, '.row-menu-item[data-action="move"]') && str_contains($js, 'stopImmediatePropagation') && str_contains($embedCss, '.kloxo-move-confirm') && str_contains($embedCss, '.is-kloxo-move-pick'), 'Move asks for Confirm before the destination folder is used');
$renameSvg = (string) file_get_contents($repo . '/kloxo/httpdocs/theme/img/fm-rename.svg');
check(str_contains($renameSvg, 'viewBox="0 0 256 256"') && str_contains($renameSvg, 'fill-rule="evenodd"') && str_contains($renameSvg, 'M 16.00 77.57') && str_contains($embedCss, 'data-cmd="rename"]::before { -webkit-mask-image: url("/theme/img/fm-rename.svg")') && str_contains($js, "ibtn('fm-rename', 'Rename'") && !str_contains($js, 'function bindGatorInlineRename') && !str_contains($js, 'function startGatorInlineRename') && !str_contains($js, 'kloxo-inline-rename') && !str_contains($embedCss, '.kloxo-inline-rename'), 'the File Manager Rename toolbar icon is the supplied mark, and a double-click does not rename on the line');
check(str_contains($js, 'function bindGatorRowSelect') && str_contains($js, 'function gatorSelectOnly') && str_contains($js, 'function gatorSelectRange') && str_contains($js, 'data-kloxo-row-select') && str_contains($embedCss, 'user-select: none'), 'a File Manager row click selects the row and a drag selects the rows it passes');
check(str_contains($js, 'function bindGatorMenuDismiss') && str_contains($js, 'function bindGatorMenuDismissParent') && str_contains($js, 'function gatorDismissMenu') && str_contains($js, 'data-kloxo-menu-dismiss') && str_contains($js, 'data-kloxo-gator-menu-dismiss') && str_contains($js, "key: 'Escape'") && str_contains($js, "closest('iframe.fm-gator-frame')"), 'an open File Manager actions list closes on a click anywhere else');
check(str_contains($js, 'function bindGatorTrash') && str_contains($js, 'function openTrashConfirm') && str_contains($js, 'function openTrashViewer') && str_contains($js, 'function gatorMenuDeletePath') && str_contains($js, 'file-trash.php') && str_contains($js, 'Skip the trash and permanently delete the files') && str_contains($embedCss, '.kloxo-gator-trash') && str_contains($embedCss, '.kloxo-trash-modal') && str_contains($embedCss, 'data-cmd="delete"]::before') && str_contains($embedCss, '/theme/img/fm-delete.svg') && str_contains($embedCss, '/theme/img/fm-trash.svg') && is_file($repo . '/kloxo/httpdocs/theme/img/fm-delete.svg') && is_file($repo . '/kloxo/httpdocs/theme/img/fm-trash.svg') && str_contains((string) file_get_contents($repo . '/kloxo/httpdocs/theme/img/fm-delete.svg'), '#db2626') && str_contains((string) file_get_contents($repo . '/kloxo/httpdocs/theme/img/fm-trash.svg'), '#16803e') && !str_contains($embedCss, 'data-cmd="delete"]::before { -webkit-mask-image: url("/theme/fontawesome/svgs/solid/trash.svg")') && is_file($repo . '/kloxo/httpdocs/theme/lbin/file-trash.php'), 'every File Manager delete asks for Trash confirm, Delete uses a red can, and Trash uses a green can');
check(str_contains($js, 'function gatorVisibleRows') && str_contains($js, 'row.hidden') && str_contains($js, "gatorEntryName(row) !== '.trash'") && str_contains($js, 'function paintGatorListingCount') && str_contains($js, "querySelector('.listing-count')") && str_contains($js, 'paintGatorListingCount(frameDoc)'), 'the File Manager item count skips the hidden trash folder');
check(str_contains($js, 'function hideGatorTrashTree') && str_contains($js, 'function leaveGatorTrashPath') && str_contains($js, "path === '/.trash'") && str_contains($js, 'hideGatorTrashTree(frameDoc)') && str_contains($js, 'leaveGatorTrashPath(frameDoc)') && str_contains($js, 'openTrashViewer(doc'), 'opening the raw trash folder returns to Home and opens the Trash viewer');
check(str_contains($js, "action: 'restore'") && str_contains($js, 'restore.disabled = true') && str_contains($js, "openTrashConfirm(hostDoc, labels, function () {\n\t\t\t\tif (onDone) { onDone(); }") && !str_contains($js, "openTrashViewer(hostDoc, onDone);\n\t\t\t}, true, ids);"), 'Restore and permanent delete close the trash modal');
$trashHome = $tmp . '/trash-home';
mkdir($trashHome . '/docs', 0700, true);
file_put_contents($trashHome . '/docs/note.txt', "trash-me\n");
$moved = KloxoFilegator::trashMove($trashHome, array('/docs/note.txt'));
$listedTrash = KloxoFilegator::trashList($trashHome);
check(!empty($moved['ok']) && !is_file($trashHome . '/docs/note.txt') && !empty($listedTrash['items'][0]['path']) && $listedTrash['items'][0]['path'] === '/docs/note.txt', 'moving a file to the trash removes it from the folder and lists it in the trash');
check(empty(KloxoFilegator::trashMove($trashHome, array('/../note.txt'))['ok']), 'the trash refuses a parent path');
$restored = KloxoFilegator::trashRestore($trashHome, array($listedTrash['items'][0]['id']));
check(!empty($restored['ok']) && is_file($trashHome . '/docs/note.txt'), 'a trash item can be restored to its folder');
KloxoFilegator::trashMove($trashHome, array('/docs/note.txt'));
$again = KloxoFilegator::trashList($trashHome);
$purged = KloxoFilegator::trashPurgeIds($trashHome, array($again['items'][0]['id']));
check(!empty($purged['ok']) && KloxoFilegator::trashList($trashHome)['items'] === array(), 'a trash item can be deleted permanently');
$stockShow = "navigate();\ntreeView.show(currentPath).catch(() => {});\n";
check(KloxoFilegator::panelBrowserJs($stockShow) === $stockShow, 'the File Manager browser script is served unchanged');
$deleteJs = "async function deleteEntry(entry) {\n    run(() => api.remove([entry.path]), t(\"Done\"));\n}\nasync function deleteSelection() {\n      await api.remove(paths);\n}\n";
check(KloxoFilegator::panelBrowserJs($deleteJs) === $deleteJs, 'the File Manager delete script is served unchanged');
check(str_contains($js, 'buildFilegator') && str_contains($js, 'd.filegator') && str_contains($js, 'watchGatorCard') && str_contains($js, 'folderCard') && str_contains($js, 'fm-hero-list'), 'the File Manager list opens FileGator under the open-folder card');
check(str_contains($js, 'function checkGatorSession') && str_contains($js, 'function gatorResume') && str_contains($js, 'data-kloxo-open') && str_contains($js, 'function gatorFrameOnApp') && str_contains($js, '/filegator/api/auth/me') && !str_contains($js, 'session_expired') && str_contains($embedCss, '#login-view'), 'a lost FileGator cookie is renewed from the panel File Manager open URL');
check(str_contains($embedCss, '.upload-row') && str_contains($embedCss, 'display: contents !important') && str_contains($embedCss, '.upload-row-detail') && str_contains($embedCss, 'grid-template-columns: minmax(0, 1fr) auto auto auto'), 'the File Manager upload panel keeps each file on one compact row');
check(str_contains($embedCss, '.upload-panel') && str_contains($embedCss, 'grid-row: 3') && str_contains($embedCss, 'bottom: auto !important') && str_contains($js, 'function clearGatorDrop') && str_contains($js, "classList.remove('is-dragging')") && str_contains($js, "dispatchEvent(new view.Event('dragleave'"), 'the upload progress sits at the top of the listing, and a drop clears the drag outline');
check(str_contains($js, 'function bindGatorFolderUpload') && str_contains($js, 'function gatorUploadFolderPack') && str_contains($js, 'function openUploadChoice') && str_contains($js, 'kloxo-upload-modal') && str_contains($js, 'webkitdirectory') && str_contains($js, 'webkitGetAsEntry') && !str_contains($js, "btn.id = 'kloxo-gator-upload-folder'") && !str_contains($embedCss, 'Upload folder') && str_contains($ownCss, '.kloxo-upload-modal') && str_contains($embedCss, 'flex: 0 0 32px') && is_file($repo . '/kloxo/httpdocs/theme/lbin/file-folder-upload.php'), 'the Upload button opens a modal to choose a file or an entire folder');
$packHome = $tmp . '/folder-up';
mkdir($packHome . '/here', 0700, true);
file_put_contents($tmp . '/pack-src.txt', "nested\n");
$stored = KloxoFilegator::folderUpload($packHome, '/here', 'pack/sub/note.txt', $tmp . '/pack-src.txt', false);
$made = KloxoFilegator::folderUpload($packHome, '/here', 'pack/empty', '', true);
check(!empty($stored['ok']) && is_file($packHome . '/here/pack/sub/note.txt') && (string) file_get_contents($packHome . '/here/pack/sub/note.txt') === "nested\n" && !empty($made['ok']) && is_dir($packHome . '/here/pack/empty'), 'a folder upload keeps the subfolder path and can create an empty folder');
check(empty(KloxoFilegator::folderUpload($packHome, '/here', '../escape.txt', $tmp . '/pack-src.txt', false)['ok']), 'a folder upload refuses a parent path');
$gatorStart = strpos($js, 'function buildFilegator(');
$gatorEnd = strpos($js, 'function buildList(');
$gatorFn = ($gatorStart !== false && $gatorEnd !== false && $gatorEnd > $gatorStart) ? substr($js, $gatorStart, $gatorEnd - $gatorStart) : '';
check($gatorFn !== '' && !str_contains($gatorFn, 'addTabs(') && str_contains($gatorFn, 'hideTabs()'), 'the FileGator File Manager list has no tab strip');
check(!str_contains($js, 'filegator-panel.js'), 'the File Manager page does not load the old overlay script');
check(!is_file($repo . '/kloxo/httpdocs/theme/js/filegator-panel.js') && !is_file($repo . '/kloxo/httpdocs/theme/css/filegator-panel.css'), 'the old File Manager overlay files are gone');
$ownerFile = $tmp . '/owned.txt';
file_put_contents($ownerFile, "owner\n");
$owned = KloxoFilegator::ownership($tmp, '/owned.txt');
check(!empty($owned['ok']) && ($owned['name'] ?? '') === 'owned.txt' && ($owned['owner'] ?? '') !== '' && ($owned['group'] ?? '') !== '', 'ownership reports the owner and group of a file in the File Manager root');
check(empty(KloxoFilegator::ownership($tmp, '/../owned.txt')['ok']), 'ownership refuses a parent path');
check(empty(KloxoFilegator::ownership($tmp, '/missing.txt')['ok']), 'ownership refuses a missing item');
symlink('owned.txt', $tmp . '/owned-link');
$linked = KloxoFilegator::ownership($tmp, '/owned-link');
check(!empty($linked['ok']) && ($linked['type'] ?? '') === 'link' && ($linked['target'] ?? '') === 'owned.txt' && ($linked['target_type'] ?? '') === 'file', 'ownership reports a link and the file it points to');
symlink('missing-target.txt', $tmp . '/broken-link');
$broken = KloxoFilegator::ownership($tmp, '/broken-link');
check(!empty($broken['ok']) && ($broken['type'] ?? '') === 'link' && ($broken['target_type'] ?? '') === 'missing', 'ownership reports a broken link without following it');
$listed = KloxoFilegator::ownershipList($tmp, '/', array('owned.txt', '../owned.txt', 'missing.txt'));
check(!empty($listed['ok']) && ($listed['owners']['owned.txt'] ?? '') === ($owned['owner'] ?? '') && !isset($listed['owners']['../owned.txt']) && !isset($listed['owners']['missing.txt']), 'the owner list names a file in the folder and skips a parent path');
chmod($ownerFile, 0640);
$listedMode = KloxoFilegator::ownershipList($tmp, '/', array('owned.txt'));
$ownedMode = KloxoFilegator::ownership($tmp, '/owned.txt');
check(($listedMode['modes']['owned.txt'] ?? '') === '0640' && ($ownedMode['mode'] ?? '') === '0640', 'the owner list reports the permission of a file in the folder');
check(empty(KloxoFilegator::ownershipList($tmp, '/../', array('owned.txt'))['ok']), 'the owner list refuses a parent folder');
mkdir($tmp . '/sub');
symlink('sub', $tmp . '/sub-link');
$listedLink = KloxoFilegator::ownershipList($tmp, '/', array('sub-link', 'owned-link', 'owned.txt'));
check(($listedLink['links']['sub-link'] ?? '') === '/sub' && !isset($listedLink['links']['owned-link']) && !isset($listedLink['links']['owned.txt']), 'the owner list names a link that points at a folder');
$ownerPhp = (string) file_get_contents($repo . '/kloxo/httpdocs/theme/lbin/file-owner.php');
check(str_contains($ownerPhp, 'loadScope') && str_contains($ownerPhp, "array('KloxoFilegator', 'ownership')") && str_contains($ownerPhp, "array('KloxoFilegator', 'changeOwnership')") && str_contains($ownerPhp, "array('KloxoFilegator', 'ownershipList')") && str_contains($ownerPhp, 'KloxoFilegator::changeOwnership($scope[\'home\'], $path, $user, $group, $recursive, $account, true)'), 'ownership is read for an open File Manager and an administrator can change it');
$who = function_exists('posix_getpwuid') ? posix_getpwuid(posix_geteuid()) : null;
$me = is_array($who) && isset($who['name']) ? (string) $who['name'] : '';
$grp = function_exists('posix_getgrgid') ? posix_getgrgid(posix_getegid()) : null;
$myGroup = is_array($grp) && isset($grp['name']) ? (string) $grp['name'] : '';
$adminChoices = KloxoFilegator::ownershipChoices($me !== '' ? $me : 'alice', true, $me, $myGroup);
$userChoices = KloxoFilegator::ownershipChoices('alice', false, 'alice', 'alice');
check(in_array('root', $adminChoices['users'], true) && in_array('root', $adminChoices['groups'], true), 'an administrator can choose root');
check(!in_array('root', $userChoices['users'], true) && in_array('alice', $userChoices['users'], true), 'a client choice list has the account and not root');
$denied = KloxoFilegator::changeOwnership($tmp, '/owned.txt', $me, $myGroup, false, $me, false);
check(empty($denied['ok']), 'a client cannot change ownership');
$badUser = KloxoFilegator::changeOwnership($tmp, '/owned.txt', 'not a user', $myGroup, false, $me, true);
check(empty($badUser['ok']), 'ownership change refuses a user that is not on the list');
check(empty(KloxoFilegator::changeOwnership($tmp, '/../owned.txt', $me, $myGroup, false, $me, true)['ok']), 'ownership change refuses a parent path');
check(empty(KloxoFilegator::changeOwnership($tmp, '/', $me, $myGroup, false, $me, true)['ok']), 'ownership change leaves the File Manager root alone');
$changed = ($me !== '' && $myGroup !== '')
	? KloxoFilegator::changeOwnership($tmp, '/owned.txt', $me, $myGroup, false, $me, true)
	: array('ok' => false);
check(!empty($changed['ok']) && ($changed['owner'] ?? '') === $me && ($changed['group'] ?? '') === $myGroup, 'an administrator can set the user and group of a file');
mkdir($tmp . '/owndir/sub', 0700, true);
file_put_contents($tmp . '/owndir/sub/inside.txt', "in\n");
$rec = ($me !== '' && $myGroup !== '')
	? KloxoFilegator::changeOwnership($tmp, '/owndir', $me, $myGroup, true, $me, true)
	: array('ok' => false);
$inside = KloxoFilegator::ownership($tmp, '/owndir/sub/inside.txt');
check(!empty($rec['ok']) && !empty($inside['ok']) && ($inside['owner'] ?? '') === $me, 'a recursive change keeps the folder and the files inside it');
$filesCss = (string) file_get_contents($repo . '/kloxo/httpdocs/theme/css/atlas-files.css');
$filesJs = (string) file_get_contents($repo . '/kloxo/httpdocs/theme/js/atlas-files.js');
check(str_contains($filesCss, '.fm-gator-frame') && str_contains($filesCss, 'calc(100dvh - 280px)') && str_contains($filesCss, 'min-height: 420px') && str_contains($filesCss, 'overflow: hidden') && str_contains($filesCss, 'body.atlas .fm-tree') && str_contains($filesCss, 'overscroll-behavior: contain'), 'the File Manager frame fills the page container and the folder tree scrolls');
check(str_contains($filesJs, 'function fitGatorFrame') && str_contains($filesJs, 'function fitFilePane') && str_contains($filesJs, '.at-dock') && str_contains($embedCss, '.tree-panel .tree-body') && str_contains($embedCss, 'max-height: none !important') && str_contains($embedCss, '.tree-dialog .tree-body') && !str_contains($filesJs, 'fitGatorFrame(frame); }, 160)'), 'the File Manager frame follows the page container and the folder sidebar scrolls');
check(str_contains($embedCss, 'padding: 12px 14px !important') && str_contains($embedCss, 'max-width: 360px !important') && str_contains($embedCss, 'max-height: min(40dvh, 280px) !important') && str_contains($embedCss, 'width: min(28rem, 100%)') && str_contains($filesCss, 'width: min(400px, calc(100% - 24px))') && str_contains($filesCss, 'max-width: min(640px, calc(100% - 24px))') && str_contains($filesCss, 'width: min(640px, calc(100% - 24px))') && str_contains($filesCss, 'width: min(340px, calc(100% - 24px))'), 'File Manager modals stay compact');
check(str_contains($embedCss, '.dialog-header') && str_contains($embedCss, 'background: #2b2b2b !important') && str_contains($embedCss, '.kloxo-search-card::before') && str_contains($embedCss, 'content: "Search"') && str_contains($filesCss, 'body.atlas .kloxo-upload-head') && str_contains($filesCss, 'background: #2b2b2b') && str_contains($filesCss, 'body.atlas .fm-modal-h') && str_contains($filesCss, 'background: #2b2b2b; color: #fff'), 'File Manager modals use the same dark top bar as the Upload modal');
check(str_contains($filesCss, 'body.atlas .kloxo-trash-modal .kloxo-trash-foot button.kloxo-trash-confirm') && str_contains($filesCss, 'background: var(--btn-primary) !important') && str_contains($filesCss, 'body.atlas .kloxo-trash-modal .kloxo-trash-foot button') && str_contains($filesCss, 'font: 500 12.5px/1 var(--font) !important') && str_contains($embedCss, '.kloxo-trash-confirm'), 'the Trash Confirm button uses the same primary style as the other File Manager modal buttons');
check(str_contains($filesJs, 'function bindTreeResize') && str_contains($filesJs, 'kloxo-fm-tree-w') && str_contains($filesJs, 'function saveTreeWidth') && str_contains($embedCss, '.kloxo-tree-resize') && str_contains($filesCss, '.fm-tree-resize') && str_contains($filesCss, '--fm-tree-w'), 'the folder tree width can be dragged and is remembered');
check(!str_contains($filesJs, "fm-tree-h', 'Folders'") && !str_contains($filesCss, '.fm-tree-h {'), 'the Atlas folder sidebar has no Folders title');
$proxyPhp = (string) file_get_contents($repo . '/kloxo/httpdocs/theme/lbin/filegator-proxy.php');
check(str_contains($proxyPhp, 'connection_aborted()') && str_contains($proxyPhp, 'CURLOPT_XFERINFOFUNCTION'), 'the File Manager proxy stops a size walk when the browser gives up');
check(str_contains($proxyPhp, 'KloxoFilegator::proxyQuery') && !str_contains($proxyPhp, 'http_build_query($query)'), 'the File Manager proxy keeps every repeated download path');
$usageRoot = $tmp . '/usage';
mkdir($usageRoot . '/sub', 0700, true);
file_put_contents($usageRoot . '/a.txt', str_repeat('a', 100));
file_put_contents($usageRoot . '/sub/b.txt', str_repeat('b', 50));
$usage = KloxoFilegator::folderUsage($usageRoot, '/');
check(!empty($usage['ok']) && (int) ($usage['bytes'] ?? 0) >= 150, 'folder usage counts the files in the open folder');
$nested = KloxoFilegator::folderUsage($usageRoot, '/sub');
check(!empty($nested['ok']) && (int) ($nested['bytes'] ?? 0) >= 50 && (int) ($nested['bytes'] ?? 0) < (int) ($usage['bytes'] ?? 0), 'folder usage of a child folder is smaller than the parent');
check(empty(KloxoFilegator::folderUsage($usageRoot, '/../usage')['ok']), 'folder usage refuses a parent path');
check(empty(KloxoFilegator::folderUsage($usageRoot, '/missing')['ok']), 'folder usage refuses a missing folder');
check(empty(KloxoFilegator::folderUsage('/', '/')['ok']), 'folder usage does not walk the whole disk');
$usagePhp = (string) file_get_contents($repo . '/kloxo/httpdocs/theme/lbin/file-usage.php');
check(str_contains($usagePhp, 'loadScope') && str_contains($usagePhp, "array('KloxoFilegator', 'folderUsage')"), 'folder usage is read only for an open File Manager');
check(str_contains($filesJs, 'file-usage.php') && str_contains($filesJs, 'fm-chip-size') && str_contains($filesJs, "chip('Items'"), 'the folder card shows the open folder size beside the item count');
check(str_contains($filesJs, "if (!gator)") && str_contains($filesJs, 'fm-chip-size'), 'the FileGator folder card leaves the size chip off');
check(!str_contains($gatorFn, 'requestFolderUsage'), 'the FileGator list does not start a folder size walk');
@unlink($ownerFile);
check(str_contains($hia, 'filegator_proxy') && str_contains($hia, 'filegator-proxy.php'), 'Hiawatha sends /filegator to the panel proxy');
check(str_contains($ins, '3aef3403e829f6cd9617976135da6a35a0e451598c30b2e2d5df4ae48d8d888c') && str_contains($ins, 'hash_equals') && str_contains($ins, 'if root == sep'), 'install-filegator builds FileGator with the root path fix');
check(is_file($repo . '/kloxo/file/filegator/within-root.patch'), 'the FileGator root path fix is kept next to the installer');
check(str_contains($ins, 'fg_close_published_logins') && str_contains($ins, 'admin123'), 'install-filegator replaces the published FileGator password');
check(str_contains($ins, 'chmod($private, 0750)') && str_contains($ins, "@chgrp(\$configFile, 'lxlabs')") && str_contains($ins, "@chown(\$scopes, 'lxlabs')"), 'install-filegator lets the panel user read the config and write the scope');
check(str_contains($ins, 'chmod($usersFile, 0600)') && str_contains($ins, "@chown(\$usersFile, 'root')"), 'the FileGator user database stays root-only');
check(!str_contains((string) file_get_contents($repo . '/kloxo/httpdocs/lib/php/kloxo_filegator.php'), '/tmp/kloxo-filegator'), 'the panel does not load FileGator state from a shared temp directory');
check(str_contains($sh, 'prepare_filegator') && str_contains($up, 'ensureFilegator'), 'install and update both prepare FileGator');
check(KloxoFilegator::PORT !== 8080 && KloxoFilegator::PORT !== 7777, 'FileGator does not take the panel or web cache port');

$jsonBody = KloxoFilegator::proxyRequestBody('POST', '{"parent":"/"}', 'application/json', array(), array());
check($jsonBody === '{"parent":"/"}', 'a JSON proxy body is forwarded unchanged');
check(KloxoFilegator::proxyRequestBody('GET', 'ignored', 'multipart/form-data; boundary=abc', array('a' => 'b'), array()) === '', 'a GET proxy body stays empty');
$uploadTmp = tempnam(sys_get_temp_dir(), 'kxup');
file_put_contents($uploadTmp, "hello-upload\n");
KloxoFilegator::$allowLocalUploadFiles = true;
$built = KloxoFilegator::proxyRequestBody('POST', '', 'multipart/form-data; boundary=----KloxoUpload', array(
	'resumableFilename' => 'note.txt',
	'resumableRelativePath' => '/pack/sub/deep',
), array(
	'file' => array(
		'name' => 'note.txt',
		'type' => 'text/plain',
		'tmp_name' => $uploadTmp,
		'error' => UPLOAD_ERR_OK,
		'size' => 13,
	),
));
KloxoFilegator::$allowLocalUploadFiles = false;
check(str_contains($built, 'name="resumableFilename"') && str_contains($built, 'note.txt') && str_contains($built, 'hello-upload') && str_contains($built, 'filename="note.txt"') && str_contains($built, '/pack/sub/deep'), 'an empty multipart body is rebuilt from the posted file and keeps the folder path');
check(KloxoFilegator::rebuildMultipart('multipart/form-data', array('resumableFilename' => 'note.txt'), array()) === '', 'a multipart rebuild without a boundary is refused');
$badName = KloxoFilegator::rebuildMultipart('multipart/form-data; boundary=----KloxoUpload', array("bad name" => 'x'), array());
check($badName === '', 'a multipart field name with a space is refused');

$recvDir = sys_get_temp_dir() . '/kloxo-upload-recv-' . getmypid();
mkdir($recvDir, 0700, true);
file_put_contents($recvDir . '/index.php', "<?php\nheader('Content-Type: application/json');\necho json_encode(array('raw' => strlen((string) file_get_contents('php://input')), 'name' => isset(\$_FILES['file']['name']) ? \$_FILES['file']['name'] : '', 'bytes' => isset(\$_FILES['file']['tmp_name']) && is_uploaded_file(\$_FILES['file']['tmp_name']) ? (string) file_get_contents(\$_FILES['file']['tmp_name']) : '', 'field' => isset(\$_POST['resumableFilename']) ? (string) \$_POST['resumableFilename'] : ''));\n");
$port = 18000 + (getmypid() % 1000);
$server = proc_open(array(PHP_BINARY, '-S', '127.0.0.1:' . $port, '-t', $recvDir), array(0 => array('pipe', 'r'), 1 => array('file', $recvDir . '/out', 'a'), 2 => array('file', $recvDir . '/err', 'a')), $pipes);
$ready = false;
for ($i = 0; $i < 40; $i++) {
	$fp = @fsockopen('127.0.0.1', $port, $errno, $errstr, 0.2);
	if (is_resource($fp)) {
		fclose($fp);
		$ready = true;
		break;
	}
	usleep(50000);
}
$parsed = null;
$emptyRaw = null;
if ($ready && is_resource($server)) {
	$ch = curl_init('http://127.0.0.1:' . $port . '/');
	curl_setopt_array($ch, array(
		CURLOPT_POST => true,
		CURLOPT_RETURNTRANSFER => true,
		CURLOPT_HTTPHEADER => array('Content-Type: multipart/form-data; boundary=----KloxoUpload'),
		CURLOPT_POSTFIELDS => $built,
		CURLOPT_TIMEOUT => 5,
	));
	$got = curl_exec($ch);
	curl_close($ch);
	$parsed = is_string($got) ? json_decode($got, true) : null;
	$ch = curl_init('http://127.0.0.1:' . $port . '/');
	$boundary = '----KloxoEmpty';
	$orig = "--$boundary\r\nContent-Disposition: form-data; name=\"resumableFilename\"\r\n\r\nnote.txt\r\n--$boundary\r\nContent-Disposition: form-data; name=\"file\"; filename=\"note.txt\"\r\nContent-Type: text/plain\r\n\r\nhello-upload\n\r\n--$boundary--\r\n";
	curl_setopt_array($ch, array(
		CURLOPT_POST => true,
		CURLOPT_RETURNTRANSFER => true,
		CURLOPT_HTTPHEADER => array('Content-Type: multipart/form-data; boundary=' . $boundary),
		CURLOPT_POSTFIELDS => $orig,
		CURLOPT_TIMEOUT => 5,
	));
	$gotRaw = curl_exec($ch);
	curl_close($ch);
	$emptyRaw = is_string($gotRaw) ? json_decode($gotRaw, true) : null;
}
if (is_resource($server)) {
	proc_terminate($server);
	proc_close($server);
}
check(is_array($emptyRaw) && (int) ($emptyRaw['raw'] ?? -1) === 0 && ($emptyRaw['field'] ?? '') === 'note.txt' && ($emptyRaw['bytes'] ?? '') === "hello-upload\n", 'PHP leaves php://input empty for a multipart upload');
check(is_array($parsed) && ($parsed['name'] ?? '') === 'note.txt' && ($parsed['field'] ?? '') === 'note.txt' && ($parsed['bytes'] ?? '') === "hello-upload\n", 'the rebuilt multipart body is accepted as a file upload');
@unlink($uploadTmp);
@unlink($recvDir . '/index.php');
@unlink($recvDir . '/out');
@unlink($recvDir . '/err');
@rmdir($recvDir);

foreach (glob($tmp . '/scopes/*') ?: array() as $f) {
	@unlink($f);
}
@unlink($tmp . '/private/users.json');
@unlink($tmp . '/private/config.json');
@unlink($tmp . '/sso.secret');
@rmdir($home);
@rmdir($tmp . '/private');
@rmdir($tmp);

echo "\n$ok passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
