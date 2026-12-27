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
check(str_contains($panelJs, "data-action', 'ownership'") && str_contains($panelJs, 'file-owner.php') && str_contains($panelJs, 'kloxo-owner-modal'), 'the Actions menu has Ownership and opens it in a modal');
check(str_contains($ownerPhp, 'loadScope') && str_contains($ownerPhp, "array('KloxoFilegator', 'ownership')") && str_contains($panelCss, 'kloxo-owner-modal'), 'ownership is read only for an open File Manager and shown in the panel stylesheet');
check(str_contains($panelJs, 'kloxo.fm.folders') && str_contains($panelJs, 'kloxo-tree-split') && str_contains($panelJs, 'btn.click()') && str_contains($panelCss, '--kloxo-tree-width') && str_contains($panelCss, 'col-resize'), 'the folder column opens by default and its width can be dragged');
check(str_contains($panelJs, 'function syncTreeButton') && str_contains($panelJs, "aria-pressed") && str_contains($panelCss, '#btn-tree.is-active'), 'the folder button stays active while the folder column is open');
check(str_contains($panelJs, 'kloxo-upload-choice') && str_contains($panelJs, 'webkitdirectory') && str_contains($panelJs, 'uploadSelection') && str_contains($panelJs, 'webkitRelativePath') && str_contains($panelCss, 'kloxo-upload-choice'), 'Upload offers files or a folder and keeps the folder path');
check(str_contains($panelJs, 'kloxo-upload-bar') && str_contains($panelJs, "insertAdjacentElement('afterend'") && str_contains($panelJs, 'Upload complete') && str_contains($panelCss, '#kloxo-upload-bar') && str_contains($panelCss, '#upload-panel'), 'the upload progress and success bar sits beside the search field');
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
