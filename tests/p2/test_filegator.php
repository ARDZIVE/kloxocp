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
check(str_contains($proxy, 'loadScope') && str_contains($proxy, '127.0.0.1'), 'the proxy requires a panel File Manager scope and talks to loopback');
$panelCss = (string) file_get_contents($repo . '/kloxo/httpdocs/theme/css/filegator-panel.css');
$sample = KloxoFilegator::panelHtml("<html><head><title>FileGator</title></head><body></body></html>");
check(str_contains($sample, '/theme/css/filegator-panel.css') && str_contains($sample, '/theme/fonts/panel-fonts.css') && str_contains($sample, '/theme/js/filegator-panel.js') && str_contains($sample, '</head>'), 'the FileGator page loads the panel fonts, stylesheet and theme script');
$cssFile = $repo . '/kloxo/httpdocs/theme/css/filegator-panel.css';
check(str_contains($sample, '/theme/css/filegator-panel.css?v=' . (string) filemtime($cssFile)), 'the File Manager stylesheet URL changes when the file changes');
check(KloxoFilegator::panelHtml($sample) === $sample, 'the panel stylesheet is added only once');
check(str_contains($panelCss, '.app-brand') && str_contains($panelCss, '#btn-user-menu') && str_contains($panelCss, '#user-menu'), 'the panel stylesheet hides the FileGator logo and account menu');
check(str_contains($panelCss, '--primary: #5b5f97') && str_contains($panelCss, 'Inter') && str_contains($panelCss, 'max-width: none'), 'the panel stylesheet uses the panel colour, type and width');
$panelJs = (string) file_get_contents($repo . '/kloxo/httpdocs/theme/js/filegator-panel.js');
check(str_contains($panelJs, 'data-theme') && str_contains($panelJs, 'window.parent'), 'the File Manager frame follows the panel theme');
check(str_contains($panelJs, 'kloxo-fg-pager') && str_contains($panelJs, 'DEFAULT_SIZE = 20') && str_contains($panelJs, 'kloxo-page-off') && str_contains($panelJs, 'is-back'), 'the File Manager frame pages a long folder and keeps the parent row');
check(str_contains($panelJs, 'select-all') && str_contains($panelJs, 'visibleChecks') && str_contains($panelJs, 'trimHiddenSelection'), 'Select all and a hidden row stay on the current page');
check(str_contains($panelCss, 'kloxo-page-off') && str_contains($panelCss, 'kloxo-fg-pager'), 'the panel stylesheet hides off-page rows and styles the pager');
check(str_contains($proxy, 'panelHtml') && str_contains($proxy, 'text/html'), 'the proxy adds the panel stylesheet to the FileGator page');
check(str_contains($js, 'buildFilegator') && str_contains($js, 'd.filegator') && str_contains($js, 'watchGatorCard') && str_contains($js, 'folderCard'), 'the File Manager list opens FileGator under the open-folder card');
check(str_contains($panelCss, '.pathbar .breadcrumb'), 'the FileGator frame leaves the folder path to the panel card');
check(str_contains($panelJs, 'kloxo-fg-undo') && str_contains($panelJs, '/api/files/delete') && str_contains($panelJs, '.kloxo-undo') && str_contains($panelJs, 'function undoLast') && str_contains($panelJs, "on_collision: 'refuse'") && str_contains($panelJs, 'listing.entries') && str_contains($panelJs, 'function syncListingCount') && str_contains($panelJs, "toast.classList.add('is-info')"), 'the File Manager frame has an Undo button that can restore a deleted item');
check(str_contains($panelCss, 'kloxo-undo-row') && str_contains($panelCss, 'kloxo-undo-node') && str_contains($panelCss, '#kloxo-fg-undo') && str_contains($panelJs, 'function hideUndoTree'), 'the panel stylesheet hides the undo folder and styles the Undo button');
check(str_contains($panelJs, 'kloxo-move-confirm') && str_contains($panelJs, "data-action') === 'move'") && str_contains($panelJs, 'Select a folder, then confirm.'), 'Move waits for a folder choice and a Confirm click');
$ownerFile = $tmp . '/owned.txt';
file_put_contents($ownerFile, "owner\n");
$owned = KloxoFilegator::ownership($tmp, '/owned.txt');
check(!empty($owned['ok']) && ($owned['name'] ?? '') === 'owned.txt' && ($owned['owner'] ?? '') !== '' && ($owned['group'] ?? '') !== '', 'ownership reports the owner and group of a file in the File Manager root');
check(empty(KloxoFilegator::ownership($tmp, '/../owned.txt')['ok']), 'ownership refuses a parent path');
check(empty(KloxoFilegator::ownership($tmp, '/missing.txt')['ok']), 'ownership refuses a missing item');
$ownerPhp = (string) file_get_contents($repo . '/kloxo/httpdocs/theme/lbin/file-owner.php');
check(str_contains($panelJs, "data-action', 'ownership'") && str_contains($panelJs, 'file-owner.php') && str_contains($panelJs, 'kloxo-owner-modal') && str_contains($panelJs, 'replaceChild(item, chmod)') && str_contains($panelJs, 'isCreateMenu'), 'the Actions menu replaces Mode with Ownership and opens it in a modal');
check(str_contains($ownerPhp, 'loadScope') && str_contains($ownerPhp, "array('KloxoFilegator', 'ownership')") && str_contains($ownerPhp, "array('KloxoFilegator', 'changeOwnership')") && str_contains($panelCss, 'kloxo-owner-modal'), 'ownership is read for an open File Manager and an administrator can change it');
check(str_contains($panelJs, 'kloxo-owner-change') && str_contains($panelJs, 'Change Ownership Recursively') && str_contains($panelJs, 'can_change'), 'the Ownership modal lets an administrator pick a user and a group');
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
check(str_contains($panelJs, 'kloxo.fm.folders') && str_contains($panelJs, 'kloxo-tree-split') && str_contains($panelJs, 'btn.click()') && str_contains($panelCss, '--kloxo-tree-width') && str_contains($panelCss, 'col-resize'), 'the folder column opens by default and its width can be dragged');
check(str_contains($panelJs, 'function syncTreeButton') && str_contains($panelJs, "aria-pressed") && str_contains($panelCss, '#btn-tree.is-active'), 'the folder button stays active while the folder column is open');
check(str_contains($panelJs, 'kloxo-upload-choice') && str_contains($panelJs, 'webkitdirectory') && str_contains($panelJs, 'uploadSelection') && str_contains($panelJs, 'webkitRelativePath') && str_contains($panelCss, 'kloxo-upload-choice'), 'Upload offers files or a folder and keeps the folder path');
check(str_contains($panelJs, 'kloxo-upload-bar') && str_contains($panelJs, "insertAdjacentElement('afterend'") && str_contains($panelJs, 'Upload complete') && str_contains($panelCss, '#kloxo-upload-bar') && str_contains($panelCss, '#upload-panel'), 'the upload progress and success bar sits beside the search field');
$filesCss = (string) file_get_contents($repo . '/kloxo/httpdocs/theme/css/atlas-files.css');
$filesJs = (string) file_get_contents($repo . '/kloxo/httpdocs/theme/js/atlas-files.js');
check(str_contains($filesCss, '.fm-gator-frame') && !str_contains($filesCss, '100vh - 168px') && !str_contains($filesCss, 'min-height: 520px'), 'the File Manager frame is not locked to the window height');
check(str_contains($filesJs, 'function fitGatorFrame') && str_contains($filesJs, 'function gatorListingHeight') && str_contains($filesJs, 'file-area') && str_contains($filesJs, 'file-table') && str_contains($filesJs, 'frame.style.height') && str_contains($filesJs, 'fitGatorFrame(frame); }, 160)') && !str_contains($filesJs, 'documentElement.scrollHeight') && !str_contains($filesJs, 'body.scrollHeight'), 'the File Manager frame height follows the listing');
check(str_contains($filesJs, 'function fitTreeColumn') && str_contains($filesJs, "tree.style.height = '0px'") && str_contains($filesJs, 'tree.style.height') && str_contains($panelCss, '#tree-panel .tree-body') && str_contains($panelCss, 'max-height: none !important'), 'the folder column height follows the listing container');
check(str_contains($filesJs, 'function gatorListFloor') && str_contains($filesJs, 'function fitListFloor') && str_contains($filesJs, '10 * rowH') && str_contains($filesJs, 'area.style.minHeight'), 'the items list stays at least ten rows tall');
check(str_contains($panelJs, 'function paintIcon') && str_contains($panelJs, 'kloxo-fic') && str_contains($panelJs, "html: ['html', 'HTML']") && str_contains($panelCss, '.file-table .file-icon .kloxo-fic'), 'the file list uses the panel file icons');
check(str_contains($panelJs, 'function paintTree') && str_contains($panelJs, 'function faSvg') && str_contains($panelJs, 'pen-to-square') === false && str_contains($panelJs, 'M471.6 21.7') && str_contains($panelCss, '.row-menu .row-menu-icon .kloxo-fa') && str_contains($panelCss, '.kloxo-upload-icon'), 'the folder tree, menus and Upload choices use the Font Awesome icons');
check(str_contains($panelCss, '.browser-view') && str_contains($panelCss, 'height: auto !important') && str_contains($panelCss, '.browser-body .file-area') && str_contains($panelCss, 'overflow: visible !important'), 'the File Manager listing grows with its rows');
check(str_contains($panelJs, 'function visibleBand') && str_contains($panelJs, 'dialog-root'), 'a File Manager dialog stays in the part of the frame that is on screen');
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
$usagePhp = (string) file_get_contents($repo . '/kloxo/httpdocs/theme/lbin/file-usage.php');
check(str_contains($usagePhp, 'loadScope') && str_contains($usagePhp, "array('KloxoFilegator', 'folderUsage')"), 'folder usage is read only for an open File Manager');
check(str_contains($filesJs, 'file-usage.php') && str_contains($filesJs, 'fm-chip-size') && str_contains($filesJs, "chip('Items'"), 'the folder card shows the open folder size beside the item count');
check(str_contains($panelJs, '/api/files/size?path=') && str_contains($panelJs, 'function formatSize') && str_contains($panelJs, "paintRow(rows[i], '…')") && str_contains($panelJs, '.col-size') && str_contains($panelJs, "href.charAt(0) === '#'"), 'a folder row shows its size in place of the word Folder');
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
