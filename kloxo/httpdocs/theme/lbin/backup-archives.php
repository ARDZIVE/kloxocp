<?php

declare(strict_types=1);

/**
 * Backup / Restore page data: the archives in the account's __backup folder.
 *
 *   GET  ?account=A                 JSON list {ok, items:[{name,size,mtime}], total}
 *   GET  ?account=A&download=NAME   the archive as an attachment
 *   POST account=A&name=N&action=delete + frm_token   remove one archive
 *   POST ?account=A&name=N&action=delete + X-Kloxo-Token  same, empty body
 *
 * An account may only use its own folder; the admin may use any client's.
 *
 * Copyright (C) 2026 Kloxo CP contributors
 * GNU Affero General Public License v3 or later. See LICENSE.txt.
 */

chdir('../../');
include_once 'lib/html/displayinclude.php';
include_once 'lib/php/kloxo_backup_archives.php';
if (!class_exists('KloxoBackup', false)) {
	include_once 'lib/php/kloxo_backup.php';
}

header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

/**
 * Form POST carries frm_token in the body. An empty-body POST (used when the
 * panel web server rejects a body) sends the same token in X-Kloxo-Token.
 */
function kloxo_archives_csrf_ok(): bool
{
	if (isCSRFTokenMatch()) {
		return true;
	}
	if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
		return false;
	}
	global $gbl;
	$header = isset($_SERVER['HTTP_X_KLOXO_TOKEN']) && is_string($_SERVER['HTTP_X_KLOXO_TOKEN'])
		? $_SERVER['HTTP_X_KLOXO_TOKEN'] : '';
	$session = '';
	if (isset($gbl->c_session) && is_object($gbl->c_session)
		&& isset($gbl->c_session->ssession_vars['__tmp_csrf_token'])) {
		$session = (string) $gbl->c_session->ssession_vars['__tmp_csrf_token'];
	}

	return $header !== '' && $session !== '' && hash_equals($session, $header);
}

/** @return never */
function kloxo_archives_out(array $data, int $code = 200): void
{
	while (ob_get_level() > 0) {
		@ob_end_clean();
	}
	http_response_code($code);
	header('Content-Type: application/json; charset=UTF-8');
	echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
	exit;
}

try {
	initProgram();
} catch (Throwable $e) {
	kloxo_archives_out(['ok' => false, 'error' => 'forbidden'], 403);
}

global $login;
if (!is_object($login) || !isset($login->nname)) {
	kloxo_archives_out(['ok' => false, 'error' => 'forbidden'], 403);
}

$isPost = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
// Empty-body delete puts account/name/action on the query string.
$src = $isPost ? array_merge($_GET, $_POST) : $_GET;
$account = KloxoBackup::clientAccountName(isset($src['account']) && is_string($src['account']) ? trim($src['account']) : '');
if ($account === '') {
	kloxo_archives_out(['ok' => false, 'error' => 'invalid_account'], 400);
}
$isAdmin = method_exists($login, 'isAdmin') && $login->isAdmin();
if (!$isAdmin && $account !== (string) $login->nname) {
	kloxo_archives_out(['ok' => false, 'error' => 'forbidden'], 403);
}
try {
	$dir = KloxoBackup::backupDir('client', $account);
} catch (Throwable $e) {
	kloxo_archives_out(['ok' => false, 'error' => 'invalid_account'], 400);
}

$adminDir = '';
if ($isAdmin && $account !== 'admin') {
	try {
		$adminDir = KloxoBackup::backupDir('client', 'admin');
	} catch (Throwable $e) {
		$adminDir = '';
	}
}

if ($isPost) {
	$action = isset($src['action']) && is_string($src['action']) ? $src['action'] : '';
	if ($action !== 'delete' || !kloxo_archives_csrf_ok()) {
		kloxo_archives_out(['ok' => false, 'error' => 'refused'], 403);
	}
	$name = isset($src['name']) && is_string($src['name']) ? $src['name'] : '';
	$res = KloxoBackupArchives::delete($dir, $name);
	if (!$res['ok'] && ($res['error'] ?? '') === 'not_found' && $adminDir !== ''
		&& KloxoBackupArchives::nameBelongsToAccount($name, $account)) {
		$res = KloxoBackupArchives::delete($adminDir, $name);
	}
	if (!$res['ok']) {
		kloxo_archives_out(['ok' => false, 'error' => $res['error']], $res['error'] === 'not_found' ? 404 : 500);
	}
	kloxo_archives_out(['ok' => true, 'deleted' => $name]);
}

if (isset($_GET['download']) && is_string($_GET['download'])) {
	$path = KloxoBackupArchives::resolve($dir, $_GET['download']);
	if ($path === null && $adminDir !== ''
		&& KloxoBackupArchives::nameBelongsToAccount($_GET['download'], $account)) {
		$path = KloxoBackupArchives::resolve($adminDir, $_GET['download']);
	}
	if ($path === null) {
		kloxo_archives_out(['ok' => false, 'error' => 'not_found'], 404);
	}
	$fh = @fopen($path, 'rb');
	if ($fh === false) {
		kloxo_archives_out(['ok' => false, 'error' => 'not_readable'], 500);
	}
	@ignore_user_abort(false);
	@set_time_limit(0);
	@ini_set('zlib.output_compression', '0');
	kloxo_send_download_headers(basename($path), (int) (@filesize($path) ?: 0));
	while (!feof($fh)) {
		$chunk = fread($fh, 1048576);
		if ($chunk === false || $chunk === '') {
			break;
		}
		echo $chunk;
		flush();
	}
	fclose($fh);
	exit;
}

$items = KloxoBackupArchives::listDir($dir);
if ($adminDir !== '') {
	$have = [];
	foreach ($items as $it) {
		$have[$it['name']] = true;
	}
	foreach (KloxoBackupArchives::listDir($adminDir) as $it) {
		if (!isset($have[$it['name']]) && KloxoBackupArchives::nameBelongsToAccount($it['name'], $account)) {
			$items[] = $it;
			$have[$it['name']] = true;
		}
	}
	usort($items, static function (array $a, array $b): int {
		return $b['mtime'] <=> $a['mtime'] ?: strcmp($a['name'], $b['name']);
	});
	$items = array_slice($items, 0, KloxoBackupArchives::MAX_LISTED);
}
$total = 0;
foreach ($items as $it) {
	$total += $it['size'];
}
kloxo_archives_out(['ok' => true, 'items' => $items, 'total' => $total, 'now' => time()]);
