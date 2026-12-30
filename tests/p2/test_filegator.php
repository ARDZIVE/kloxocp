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
check(str_contains($proxy, 'loadScope') && str_contains($proxy, '127.0.0.1'), 'the proxy requires a panel File Manager scope and talks to loopback');
check(str_contains($proxy, 'proxyRequestBody') && str_contains($proxy, 'HTTP/\\S+') && str_contains($proxy, 'http_response_code((int) $statusMatch[1])'), 'the proxy rebuilds a multipart upload and sends FileGator status before the body');
$panelCss = (string) file_get_contents($repo . '/kloxo/httpdocs/theme/css/filegator-panel.css');
$sample = KloxoFilegator::panelHtml("<html><head><title>FileGator</title><script type=\"module\" src=\"js/app.js\"></script></head><body></body></html>");
check(str_contains($sample, '/theme/css/filegator-panel.css') && str_contains($sample, '/theme/fonts/panel-fonts.css') && str_contains($sample, '/theme/js/filegator-panel.js') && str_contains($sample, '</head>'), 'the FileGator page loads the panel fonts, stylesheet and theme script');
$moduleVersion = KloxoFilegator::panelModuleVersion();
check((bool) preg_match('/^[a-f0-9]{16}$/', $moduleVersion) && str_contains($sample, 'src="js/app.js?v=' . $moduleVersion . '"'), 'the FileGator entry module URL carries a version so Refresh does not reuse an older script');
check(KloxoFilegator::panelHtml($sample) === $sample, 'the FileGator entry module is versioned only once');
$appJs = KloxoFilegator::panelAppJs("import { createBrowser } from \"./views/browser.js\";\n");
check(str_contains($appJs, './views/browser.js?v=' . $moduleVersion) && substr_count($appJs, '?v=') === 1, 'the File Manager browser script is imported with that same version');
check(KloxoFilegator::panelAppJs($appJs) === $appJs, 'the browser script import is versioned only once');
$cssFile = $repo . '/kloxo/httpdocs/theme/css/filegator-panel.css';
check(str_contains($sample, '/theme/css/filegator-panel.css?v=' . (string) filemtime($cssFile)), 'the File Manager stylesheet URL changes when the file changes');
check(str_contains($proxy, 'panelAppJs') && str_contains($proxy, '/js/app.js'), 'the proxy versions the FileGator entry module before the browser loads it');
check(str_contains($panelCss, '.app-brand') && str_contains($panelCss, '#btn-user-menu') && str_contains($panelCss, '#user-menu'), 'the panel stylesheet hides the FileGator logo and account menu');
check(str_contains($panelCss, '--primary: #5b5f97') && str_contains($panelCss, 'Inter') && str_contains($panelCss, 'max-width: none'), 'the panel stylesheet uses the panel colour, type and width');
$panelJs = (string) file_get_contents($repo . '/kloxo/httpdocs/theme/js/filegator-panel.js');
check(str_contains($panelJs, 'data-theme') && str_contains($panelJs, 'window.parent'), 'the File Manager frame follows the panel theme');
check(str_contains($panelJs, 'kloxo-fg-pager') && str_contains($panelJs, 'DEFAULT_SIZE = 20') && str_contains($panelJs, 'kloxo-page-off') && str_contains($panelJs, 'is-back'), 'the File Manager frame pages a long folder and keeps the parent row');
check(str_contains($panelJs, 'select-all') && str_contains($panelJs, 'visibleChecks') && str_contains($panelJs, 'trimHiddenSelection'), 'Select all and a hidden row stay on the current page');
check(str_contains($panelCss, 'kloxo-page-off') && str_contains($panelCss, 'kloxo-fg-pager'), 'the panel stylesheet hides off-page rows and styles the pager');
check(str_contains($proxy, 'panelHtml') && str_contains($proxy, 'text/html'), 'the proxy adds the panel stylesheet to the FileGator page');
$stockShow = 'treeView.show(currentPath).catch(() => {});';
$patchedJs = KloxoFilegator::panelBrowserJs("navigate();\n" . $stockShow . "\n" . $stockShow . "\n");
check(substr_count($patchedJs, 'treeView.refresh(currentPath)') === 2 && substr_count($patchedJs, 'treeView.show(currentPath)') === 2, 'the File Manager script reloads the open folder in the tree before showing it');
check(KloxoFilegator::panelBrowserJs($patchedJs) === $patchedJs, 'the tree reload is added to the File Manager script only once');
check(KloxoFilegator::panelBrowserJs('treeView.show("/other");') === 'treeView.show("/other");', 'an unexpected File Manager script is left unchanged');
check(str_contains($proxy, 'panelBrowserJs') && str_contains($proxy, '/js/views/browser.js'), 'the proxy reloads the folder tree when the listing is shown again');
$deleteJs = "async function deleteEntry(entry) {\n    run(() => api.remove([entry.path]), t(\"Done\"));\n}\nasync function deleteSelection() {\n      await api.remove(paths);\n}\n";
$deletePatched = KloxoFilegator::panelBrowserJs($deleteJs);
check(str_contains($deletePatched, 'function kloxoLeaveDeleted') && str_contains($deletePatched, 'kloxoLeaveDeleted(entry.path)') && str_contains($deletePatched, 'kloxoLeaveDeleted(p)') && str_contains($deletePatched, "currentPath = at <= 0 ? '/' : deleted.slice(0, at)"), 'deleting the open folder opens the folder above it');
check(KloxoFilegator::panelBrowserJs($deletePatched) === $deletePatched, 'the delete-to-parent rewrite is added only once');
check(str_contains($js, 'buildFilegator') && str_contains($js, 'd.filegator') && str_contains($js, 'watchGatorCard') && str_contains($js, 'folderCard'), 'the File Manager list opens FileGator under the open-folder card');
$gatorStart = strpos($js, 'function buildFilegator(');
$gatorEnd = strpos($js, 'function buildList(');
$gatorFn = ($gatorStart !== false && $gatorEnd !== false && $gatorEnd > $gatorStart) ? substr($js, $gatorStart, $gatorEnd - $gatorStart) : '';
check($gatorFn !== '' && !str_contains($gatorFn, 'addTabs(') && str_contains($gatorFn, 'hideTabs()'), 'the FileGator File Manager list has no tab strip');
check(str_contains($panelCss, '.pathbar .breadcrumb'), 'the FileGator frame leaves the folder path to the panel card');
check(!str_contains($panelJs, 'kloxo-fg-undo') && !str_contains($panelJs, 'function undoLast') && !str_contains($panelJs, 'stashDelete') && !str_contains($panelCss, '#kloxo-fg-undo'), 'the File Manager frame has no Undo button');
check(str_contains($panelCss, 'kloxo-undo-row') && str_contains($panelCss, 'kloxo-undo-node') && str_contains($panelJs, 'function hideUndoTree') && str_contains($panelJs, 'function syncListingCount'), 'a leftover undo folder stays hidden from the listing');
check(str_contains($panelJs, 'kloxo-move-confirm') && str_contains($panelJs, "data-action') === 'move'") && str_contains($panelJs, 'Select a folder, then confirm.'), 'Move waits for a folder choice and a Confirm click');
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
check(str_contains($panelJs, 'info.links') && str_contains($panelJs, "setAttribute('data-kloxo-link-dir'"), 'the items list remembers a link that points at a folder');
$ownerPhp = (string) file_get_contents($repo . '/kloxo/httpdocs/theme/lbin/file-owner.php');
check(str_contains($panelJs, "data-action', 'ownership'") && str_contains($panelJs, 'file-owner.php') && str_contains($panelJs, 'kloxo-owner-modal') && str_contains($panelJs, 'isCreateMenu'), 'the Actions menu has Ownership and opens it in a modal');
check(str_contains($panelJs, "data-action', 'permissions'") && str_contains($panelJs, 'kloxo-perm-modal') && str_contains($panelJs, '/api/files/chmod') && str_contains($panelJs, 'Change Permissions Recursively') && str_contains($panelJs, "label.textContent = 'Permissions'") && str_contains($panelCss, 'kloxo-perm-modal'), 'the Actions menu has Permissions and opens it in a modal');
check(str_contains($ownerPhp, 'loadScope') && str_contains($ownerPhp, "array('KloxoFilegator', 'ownership')") && str_contains($ownerPhp, "array('KloxoFilegator', 'changeOwnership')") && str_contains($ownerPhp, "array('KloxoFilegator', 'ownershipList')") && str_contains($panelCss, 'kloxo-owner-modal'), 'ownership is read for an open File Manager and an administrator can change it');
check(str_contains($panelJs, 'col-owner') && str_contains($panelJs, "ownerHead.textContent = 'Owner'") && str_contains($panelJs, 'file-owner.php?dir=') && str_contains($panelCss, '.file-table td.col-owner'), 'the items list has an Owner column');
check(str_contains($panelJs, 'col-owner') && str_contains($panelJs, "ownerHead.textContent = 'Owner'") && str_contains($panelCss, 'th.col-owner') && str_contains($panelCss, 'text-transform: none'), 'the Owner column header is Owner');
check(str_contains($panelJs, 'col-perm') && str_contains($panelJs, "permHead.textContent = 'Perms'") && str_contains($panelJs, 'info.modes') && str_contains($panelJs, 'data-kloxo-perm') && str_contains($panelCss, '.file-table td.col-perm') && str_contains($panelCss, 'th.col-perm'), 'the items list has a Perms column');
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
check(str_contains($panelJs, 'kloxo.fm.colwidths') && str_contains($panelJs, 'kloxo-col-split') && str_contains($panelJs, 'Name column width') && str_contains($panelCss, 'table-layout: fixed') && str_contains($panelCss, '.kloxo-col-split'), 'the list columns share the remaining width and can be dragged');
check(str_contains($panelJs, 'function setWidthStyle') && str_contains($panelJs, 'function scheduleSync')
	&& str_contains($panelJs, 'stamp === lastArea')
	&& str_contains($panelJs, "el.style.width !== value")
	&& str_contains($panelJs, "el.getAttribute(name) !== value")
	&& str_contains($panelCss, 'scrollbar-gutter: stable'),
	'column fitting writes a width only when it changed, so the list does not keep resizing');
check(str_contains($panelCss, '.file-table thead th + th') && str_contains($panelCss, 'border-left: 1px solid var(--border-strong)'), 'the list header shows a vertical line between columns');
check(str_contains($panelJs, 'function syncTreeButton') && str_contains($panelJs, "aria-pressed") && str_contains($panelCss, '#btn-tree.is-active') && str_contains($panelJs, "if (id === 'btn-tree') { return 'tree'; }") && str_contains($panelJs, "tree: '<path d=\"M4 3v18\"/>"), 'the folder tree button uses a tree icon and stays active while the folder column is open');
check(str_contains($panelJs, 'function paintToolbar') && str_contains($panelJs, 'function keepToolbarLabels') && str_contains($panelJs, 'function restoreToolbarLabels') && str_contains($panelJs, "className = 'sr-only'") && str_contains($panelJs, 'btn-new-label') && str_contains($panelJs, 'data-kloxo-tip') && str_contains($panelJs, "tipEl.id = 'kloxo-tip'") && str_contains($panelCss, '#btn-upload-label') && str_contains($panelCss, '.pathbar-actions .sr-only') && str_contains($panelCss, '.row-menu .row-menu-item') && str_contains($panelCss, 'width: 32px'), 'the File Manager toolbar and actions menu are small icons, and the name shows on hover');
check(str_contains($panelJs, 'function keepBrowseActions') && str_contains($panelJs, "btn.dataset.allowed === 'false'") && !str_contains($panelJs, 'unzip.hidden') && str_contains($panelCss, '.pathbar-actions > .button.hidden') && str_contains($panelCss, 'display: inline-flex !important'), 'every File Manager toolbar icon stays visible and a blocked action is disabled');
check(str_contains($panelJs, 'function ensureCreateButtons') && str_contains($panelJs, "btn-kloxo-newfolder") && str_contains($panelJs, "btn-kloxo-newfile") && str_contains($panelJs, "folderPlus:") && str_contains($panelJs, "filePlus:") && str_contains($panelCss, 'pathbar-actions > #btn-new') && str_contains($panelJs, "edit: '<path d=\"M6 3h7l4 4v6\"/>") && str_contains($panelJs, "rename: '<path d=\"M8 5h8M8 19h8M12 5v14\"/>") && str_contains($panelJs, "zip: '<rect x=\"4\" y=\"3\" width=\"16\" height=\"18\" rx=\"2\"/>"), 'New folder and New file replace the plus, and Edit, Rename and Zip use their own icons');
check(str_contains($panelJs, 'kloxo-upload-choice') && str_contains($panelJs, 'webkitdirectory') && str_contains($panelJs, 'uploadSelection') && str_contains($panelJs, 'webkitRelativePath') && str_contains($panelJs, 'kloxo-upload-files') && str_contains($panelJs, 'filesInput().click()') && str_contains($panelJs, "res.data.status !== 'stored'") && str_contains($panelJs, 'payload.error') && str_contains($panelCss, 'kloxo-upload-choice'), 'Upload offers files or a folder and keeps the folder path');
check(str_contains($panelJs, 'function clearDropShadow') && str_contains($panelJs, "classList.remove('is-dragging')") && substr_count($panelJs, 'clearDropShadow()') >= 2, 'the drop shadow is cleared after a drop and after the upload');
check(str_contains($panelJs, 'kloxo-upload-bar') && str_contains($panelJs, 'insertBefore(bar, search)') && str_contains($panelJs, 'Upload complete') && str_contains($panelCss, '#kloxo-upload-bar') && str_contains($panelCss, '#upload-panel'), 'the upload progress and success bar sits beside the search field');
check(str_contains($panelJs, 'function placeSearch') && str_contains($panelJs, "pathbar.appendChild(search)") && str_contains($panelCss, '.pathbar .header-search') && str_contains($panelCss, 'margin-left: auto') && str_contains($panelCss, 'kloxo-search-moved'), 'the search field sits on the Upload row and is aligned right');
check(str_contains($panelCss, '.pathbar .header-search-results') && str_contains($panelCss, 'right: 0') && str_contains($panelCss, 'transform: none') && str_contains($panelCss, 'calc(100vw - 1.75rem)'), 'the search results stay on the right edge of the search field');
$filesCss = (string) file_get_contents($repo . '/kloxo/httpdocs/theme/css/atlas-files.css');
$filesJs = (string) file_get_contents($repo . '/kloxo/httpdocs/theme/js/atlas-files.js');
check(str_contains($filesCss, '.fm-gator-frame') && !str_contains($filesCss, '100vh - 168px') && !str_contains($filesCss, 'min-height: 520px'), 'the File Manager frame is not locked to the window height');
check(str_contains($filesJs, 'function fitGatorFrame') && str_contains($filesJs, 'function gatorListingHeight') && str_contains($filesJs, 'function gatorFrameChrome') && str_contains($filesJs, 'borderTopWidth') && str_contains($filesJs, 'borderBottomWidth') && str_contains($filesJs, 'file-area') && str_contains($filesJs, 'file-table') && str_contains($filesJs, 'frame.style.height') && str_contains($filesJs, 'fitGatorFrame(frame); }, 160)') && !str_contains($filesJs, 'documentElement.scrollHeight') && !str_contains($filesJs, 'body.scrollHeight'), 'the File Manager frame height follows the listing');
check(str_contains($filesJs, 'function gatorBlock') && str_contains($filesJs, "clip === 'auto'") && str_contains($filesJs, 'overflowY') && str_contains($filesJs, 'search results hanging'), 'the frame height ignores the search results hanging under the path bar');
check(str_contains($filesJs, 'function fitTreeColumn') && str_contains($filesJs, "tree.style.height = '0px'") && str_contains($filesJs, 'tree.style.height') && str_contains($panelCss, '#tree-panel .tree-body') && str_contains($panelCss, 'max-height: none !important'), 'the folder column height follows the listing container');
check(str_contains($filesJs, 'function gatorListFloor') && str_contains($filesJs, 'function fitListFloor') && str_contains($filesJs, '10 * rowH') && str_contains($filesJs, "setProperty('min-height'") && str_contains($filesJs, "'important'"), 'the items list stays at least ten rows tall');
check(str_contains($panelJs, 'function paintIcon') && str_contains($panelJs, 'kloxo-fic') && str_contains($panelJs, "html: ['html', 'HTML']") && str_contains($panelCss, '.file-table .file-icon .kloxo-fic'), 'the file list uses the panel file icons');
check(str_contains($panelJs, 'A double-click opens a folder. A double-click on a file does not download it.') && str_contains($panelJs, 'function openDownload') && str_contains($panelJs, 'api/files/download?path=') && !str_contains($panelJs, 'downloadFile(path);') && str_contains($panelJs, 'function cancelPendingInfo') && str_contains($panelJs, 'function openInfo') && str_contains($panelJs, 'function openItem') && str_contains($panelJs, "getElementById('kloxo-info')") && str_contains($panelJs, "file-owner.php?path=") && str_contains($panelJs, "target.closest('.row-check, .col-select, .col-actions, .row-menu, button, input')") && str_contains($panelJs, "linkKind") && str_contains($panelJs, "kloxo-info-open") && str_contains($panelJs, "kloxo-fm-view") && str_contains($panelJs, 'function selectRange') && str_contains($panelJs, 'function rangeAnchor') && str_contains($panelJs, 'ev.shiftKey') && str_contains($panelJs, "kloxo-item-actions") && str_contains($panelCss, '.file-table .col-select') && str_contains($panelCss, 'display: none !important') && str_contains($panelCss, 'height: 28px') && str_contains($panelCss, '.kloxo-info-panel') && str_contains($panelCss, 'kloxo-info-in'), 'a click selects the row, View opens the details, and a double-click opens a folder without downloading a file');
check(str_contains($panelJs, 'AbortController') && str_contains($panelJs, '}, 8000)') && str_contains($panelJs, "data-kloxo-info") && str_contains($panelJs, 'kloxo-info-open') && str_contains($panelJs, 'kloxo-info-closed') && str_contains($panelJs, 'inflight < 1') && str_contains($panelJs, 'icns') && str_contains($panelJs, 'data-kloxo-link-dir') && str_contains($panelJs, 'sizeAbort.abort()'), 'a folder size walk stops after eight seconds and waits while the details panel is open');
$proxyPhp = (string) file_get_contents($repo . '/kloxo/httpdocs/theme/lbin/filegator-proxy.php');
check(str_contains($proxyPhp, 'connection_aborted()') && str_contains($proxyPhp, 'CURLOPT_XFERINFOFUNCTION'), 'the File Manager proxy stops a size walk when the browser gives up');
check(str_contains($proxyPhp, 'KloxoFilegator::proxyQuery') && !str_contains($proxyPhp, 'http_build_query($query)'), 'the File Manager proxy keeps every repeated download path');
check(str_contains($panelJs, 'function paintTree') && str_contains($panelJs, 'function faSvg') && str_contains($panelJs, 'pen-to-square') === false && str_contains($panelJs, 'M128.1 0c-35.3') && str_contains($panelJs, 'M.1 29.3C-1.4 47') && str_contains($panelCss, '.row-menu .row-menu-icon .kloxo-fa') && str_contains($panelCss, '.kloxo-upload-icon'), 'the folder tree, menus and Upload choices use the Font Awesome icons');
$menuGray = strpos($panelCss, '.row-menu .row-menu-icon .kloxo-fa {');
$menuFolder = strpos($panelCss, '.row-menu .row-menu-icon .kloxo-fa.kloxo-fa-folder');
check($menuGray !== false && $menuFolder !== false && $menuFolder > $menuGray && str_contains($panelCss, "color: #f59e0b"), 'the New menu Folder icon uses the same orange as the file list');
check(str_contains($panelCss, '.browser-view') && str_contains($panelCss, 'height: auto !important') && str_contains($panelCss, '.browser-body .file-area') && str_contains($panelCss, 'overflow: auto !important'), 'the File Manager listing grows with its rows');
check(str_contains($panelCss, '.kloxo-col-split') && str_contains($panelCss, 'right: 0') && !str_contains($panelCss, 'right: -4px') && str_contains($filesCss, 'overflow: auto'), 'the File Manager shows a scrollbar only when the list does not fit');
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
check(str_contains($panelJs, "dropAction(menus[i], 'size')") && str_contains($panelCss, '.row-menu [data-action="size"]'), 'the Actions menu leaves Calculate size out');
check(str_contains($panelJs, 'function tidyActionMenu') && str_contains($panelJs, 'function placeActionMenu') && str_contains($panelJs, 'menu.children[w] !== want[w]') && str_contains($panelJs, 'lastPointer = { x: ev.clientX, y: ev.clientY }') && str_contains($panelJs, 'left = lastPointer.x') && str_contains($panelJs, 'top = lastPointer.y') && str_contains($panelJs, "actionItem('edit', 'Edit'") && str_contains($panelJs, "actionItem('download', 'Download'") && str_contains($panelJs, "actionItem('view', 'View'") && str_contains($panelJs, '/api/files/batch?path=') && str_contains($panelJs, '/api/files/content?path=') && str_contains($panelJs, '/api/files/save') && str_contains($panelJs, 'isImagePath') && !str_contains($panelJs, 'top = box.bottom + 4') && str_contains($panelCss, 'z-index: 120') && str_contains($panelCss, '.kloxo-edit') && str_contains($panelCss, '.file-table td.col-actions') && str_contains($ins, "'.py'") && str_contains($ins, "'.sh'"), 'the Actions menu opens at the pointer, with Edit for text files and Download for files and folders');
check(str_contains($panelJs, 'window.parent.document.addEventListener(\'pointerdown\', closeMenu, true)') && str_contains($panelJs, "key: 'Escape'"), 'a click on the panel around the File Manager closes the Actions menu');
check(str_contains($panelJs, 'Right-click on a file or folder row opens the Actions menu.') && str_contains($panelJs, "addEventListener('contextmenu'") && str_contains($panelJs, "btn.click()") && str_contains($panelJs, "closest('.row-menu, .row-menu-button, .col-actions')") && str_contains($panelJs, 'hideMenu()'), 'right-click on a row opens the Actions menu and a click anywhere hides it');
check(str_contains($panelCss, ".file-table td.col-size {\n\tfont-size: 12px;\n}"), 'the Size column uses a smaller 12px font');
check(str_contains($panelCss, ".file-table td.col-time {\n\tfont-size: 12px;\n") && str_contains($panelJs, 'function shortStamp') && str_contains($panelJs, 'data-kloxo-time') && str_contains($panelJs, "cell.setAttribute('title', full)"), 'the Modified column uses a short datetime and keeps the full stamp on the title');
check(str_contains($panelCss, ".file-table .file-icon {\n\tdisplay: inline-flex;\n\talign-items: center;\n\tjustify-content: center;\n\twidth: 18px;\n\theight: 22px;") && str_contains($panelCss, ".file-table .file-icon .kloxo-fa {\n\twidth: 14px;\n\theight: 14px;\n}"), 'the File Manager list icons are smaller than the row text');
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
