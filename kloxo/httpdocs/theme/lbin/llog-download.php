<?php

declare(strict_types=1);

/**
 * Download one Log Manager file.
 *
 *   GET frm_llog_file   absolute catalog path
 *
 * Admin only. The file is read the same way the Log Manager page reads it.
 *
 * Copyright (C) 2026 Kloxo CP contributors
 * GNU Affero General Public License v3 or later. See LICENSE.txt.
 */

chdir('../../');
include_once 'lib/html/displayinclude.php';

/** @return never */
function kloxo_llog_download_fail(int $code, string $msg): void
{
	while (ob_get_level() > 0) {
		@ob_end_clean();
	}
	http_response_code($code);
	header('Content-Type: text/plain; charset=UTF-8');
	header('Cache-Control: no-store');
	echo $msg;
	exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
	kloxo_llog_download_fail(405, 'download unavailable');
}

try {
	initProgram();
} catch (Throwable $e) {
	kloxo_llog_download_fail(403, 'download unavailable');
}

global $login;
if (!is_object($login) || !method_exists($login, 'isAdmin') || !$login->isAdmin()) {
	kloxo_llog_download_fail(403, 'download unavailable');
}

$path = $_GET['frm_llog_file'] ?? '';
if (!is_string($path) || $path === '' || str_contains($path, "\0") || str_contains($path, '..')) {
	kloxo_llog_download_fail(400, 'invalid log file');
}

if (!class_exists('Llog')) {
	include_once 'driver/pserver/lloglib.php';
}
if (!Llog::isSafeLogPath($path)) {
	kloxo_llog_download_fail(400, 'invalid log file');
}

try {
	$got = Llog::fetchLogFile($path, 'localhost');
} catch (Throwable $e) {
	kloxo_llog_download_fail(404, 'log file unavailable');
}

if (!empty($got['missing'])) {
	kloxo_llog_download_fail(404, 'log file unavailable');
}

$name = basename($path);
$size = (int) ($got['size'] ?? 0);
$bytes = (string) ($got['content'] ?? '');
if ($bytes === '' && $size > 0) {
	kloxo_llog_download_fail(404, 'log file unavailable');
}

if (!function_exists('kloxo_send_download_headers')) {
	include_once 'lib/php/lxlib.php';
}
kloxo_send_download_headers($name, strlen($bytes));
echo $bytes;
exit;
