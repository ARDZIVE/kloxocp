<?php

declare(strict_types=1);

/**
 * File Manager folder upload: one file or one folder at a time.
 *
 *   POST multipart dir=/folder&relative=pack/sub/a.txt&file=…
 *   POST multipart dir=/folder&relative=pack/empty&directory=1
 *
 * The signed-in panel session must already have opened File Manager.
 * Paths stay inside that File Manager root.
 *
 * Copyright (C) 2026 Kloxo CP contributors
 * GNU Affero General Public License v3 or later. See LICENSE.txt.
 */

chdir(dirname(__DIR__, 2));
include_once 'lib/html/displayinclude.php';
include_once 'lib/php/kloxo_filegator.php';

/** @return never */
function kloxo_file_folder_upload_fail(int $code, string $text): void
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

/** @param array<string,mixed> $info */
function kloxo_file_folder_upload_send(array $info, int $code = 200): void
{
	while (ob_get_level() > 0) {
		@ob_end_clean();
	}
	http_response_code($code);
	header('Content-Type: application/json; charset=UTF-8');
	header('Cache-Control: private, no-store');
	header('X-Content-Type-Options: nosniff');
	echo json_encode($info, JSON_UNESCAPED_SLASHES);
	exit;
}

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {
	kloxo_file_folder_upload_fail(405, 'method');
}

try {
	initProgram();
} catch (Throwable $e) {
	kloxo_file_folder_upload_fail(403, 'forbidden');
}

global $login;
if (!is_object($login) || !isset($login->nname) || (string) $login->nname === '' || (string) $login->nname === 'guest') {
	kloxo_file_folder_upload_fail(403, 'forbidden');
}

$sessionId = isset($login->__session_id) ? (string) $login->__session_id : '';
$scope = KloxoFilegator::loadScope($sessionId);
if ($scope === null) {
	kloxo_file_folder_upload_fail(403, 'Open File Manager from the panel.');
}

$dir = isset($_POST['dir']) && is_string($_POST['dir']) ? $_POST['dir'] : '';
$relative = isset($_POST['relative']) && is_string($_POST['relative']) ? $_POST['relative'] : '';
$directory = isset($_POST['directory']) && (string) $_POST['directory'] === '1';
$tmp = '';
if (!$directory) {
	$file = $_FILES['file'] ?? null;
	if (!is_array($file) || !isset($file['tmp_name'], $file['error']) || (int) $file['error'] !== UPLOAD_ERR_OK) {
		kloxo_file_folder_upload_fail(400, 'The file is not available.');
	}
	$tmp = (string) $file['tmp_name'];
	if ($tmp === '' || !is_uploaded_file($tmp)) {
		kloxo_file_folder_upload_fail(400, 'The file is not available.');
	}
}

$info = null;
try {
	$info = rl_exec_get(
		null,
		'localhost',
		array('KloxoFilegator', 'folderUpload'),
		array($scope['home'], $dir, $relative, $tmp, $directory),
		false
	);
} catch (Throwable $e) {
	$info = null;
}
if (!is_array($info) || !array_key_exists('ok', $info)) {
	$info = KloxoFilegator::folderUpload($scope['home'], $dir, $relative, $tmp, $directory);
}
if (!is_array($info)) {
	kloxo_file_folder_upload_fail(500, 'The folder could not be uploaded.');
}
kloxo_file_folder_upload_send($info, empty($info['ok']) ? 400 : 200);
