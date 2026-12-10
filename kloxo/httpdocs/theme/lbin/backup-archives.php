<?php

declare(strict_types=1);

/**
 * Backup / Restore page data: the archives in the account's __backup folder.
 *
 *   GET  ?account=A                 JSON list {ok, items:[{name,size,mtime}], total}
 *   GET  ?account=A&download=NAME   the archive as an attachment
 *   POST account=A&name=N&action=delete + frm_token   remove one archive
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
$src = $isPost ? $_POST : $_GET;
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

if ($isPost) {
	$action = isset($_POST['action']) && is_string($_POST['action']) ? $_POST['action'] : '';
	if ($action !== 'delete' || !isCSRFTokenMatch()) {
		kloxo_archives_out(['ok' => false, 'error' => 'refused'], 403);
	}
	$name = isset($_POST['name']) && is_string($_POST['name']) ? $_POST['name'] : '';
	$res = KloxoBackupArchives::delete($dir, $name);
	if (!$res['ok']) {
		kloxo_archives_out(['ok' => false, 'error' => $res['error']], $res['error'] === 'not_found' ? 404 : 500);
	}
	kloxo_archives_out(['ok' => true, 'deleted' => $name]);
}

if (isset($_GET['download']) && is_string($_GET['download'])) {
	$path = KloxoBackupArchives::resolve($dir, $_GET['download']);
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
$total = 0;
foreach ($items as $it) {
	$total += $it['size'];
}
kloxo_archives_out(['ok' => true, 'items' => $items, 'total' => $total, 'now' => time()]);
