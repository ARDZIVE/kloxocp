<?php

declare(strict_types=1);

/**
 * Disk usage of the open File Manager folder.
 *
 *   GET path=/folder
 *
 * The signed-in panel session must already have opened File Manager.
 * The path is resolved inside that File Manager root.
 *
 * Copyright (C) 2026 Kloxo CP contributors
 * GNU Affero General Public License v3 or later. See LICENSE.txt.
 */

chdir(dirname(__DIR__, 2));
include_once 'lib/html/displayinclude.php';
include_once 'lib/php/kloxo_filegator.php';

/** @return never */
function kloxo_file_usage_fail(int $code, string $text): void
{
	while (ob_get_level() > 0) {
		@ob_end_clean();
	}
	http_response_code($code);
	header('Content-Type: application/json; charset=UTF-8');
	header('Cache-Control: private, no-store');
	header('X-Content-Type-Options: nosniff');
	echo json_encode(array('ok' => false, 'error' => $text), JSON_UNESCAPED_SLASHES);
	exit;
}

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'GET') {
	kloxo_file_usage_fail(405, 'method');
}

try {
	initProgram();
} catch (Throwable $e) {
	kloxo_file_usage_fail(403, 'forbidden');
}

global $login;
if (!is_object($login) || !isset($login->nname) || (string) $login->nname === '' || (string) $login->nname === 'guest') {
	kloxo_file_usage_fail(403, 'forbidden');
}

$sessionId = isset($login->__session_id) ? (string) $login->__session_id : '';
$scope = KloxoFilegator::loadScope($sessionId);
if ($scope === null) {
	kloxo_file_usage_fail(403, 'Open File Manager from the panel.');
}

$path = isset($_GET['path']) && is_string($_GET['path']) ? $_GET['path'] : '/';
$info = null;
try {
	$info = rl_exec_get(
		null,
		'localhost',
		array('KloxoFilegator', 'folderUsage'),
		array($scope['home'], $path),
		false
	);
} catch (Throwable $e) {
	$info = null;
}
if (!is_array($info) || !array_key_exists('ok', $info)) {
	$info = KloxoFilegator::folderUsage($scope['home'], $path);
}
if (!is_array($info)) {
	kloxo_file_usage_fail(404, 'Disk usage is not available.');
}

while (ob_get_level() > 0) {
	@ob_end_clean();
}
http_response_code(empty($info['ok']) ? 404 : 200);
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
echo json_encode($info, JSON_UNESCAPED_SLASHES);
exit;
