<?php

declare(strict_types=1);

/**
 * Edit one File Manager file that has no extension.
 *
 *   GET  path=/folder/README
 *   POST {"path":"/folder/README","content":"..."}
 *
 * FileGator refuses a name with no extension, so the panel reads and writes
 * that file itself. The signed-in panel session must already have opened
 * File Manager. The path is resolved inside that File Manager root.
 *
 * Copyright (C) 2026 Kloxo CP contributors
 * GNU Affero General Public License v3 or later. See LICENSE.txt.
 */

chdir(dirname(__DIR__, 2));
include_once 'lib/html/displayinclude.php';
include_once 'lib/php/kloxo_filegator.php';

/** @return never */
function kloxo_file_edit_fail(int $code, string $text): void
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
function kloxo_file_edit_send(array $info, int $code = 200): void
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

/**
 * @param array{home:string,user:string,owner:string,admin:bool} $scope
 * @return array<string,mixed>
 */
function kloxo_file_edit_read(array $scope, string $path): array
{
	$info = null;
	try {
		$info = rl_exec_get(
			null,
			'localhost',
			array('KloxoFilegator', 'readPlainText'),
			array($scope['home'], $path),
			false
		);
	} catch (Throwable $e) {
		$info = null;
	}
	if (!is_array($info) || !array_key_exists('ok', $info)) {
		$info = KloxoFilegator::readPlainText($scope['home'], $path);
	}
	if (!is_array($info)) {
		return array('ok' => false, 'error' => 'That file is not available.');
	}

	return $info;
}

$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? ''));
if ($method !== 'GET' && $method !== 'POST') {
	kloxo_file_edit_fail(405, 'method');
}

try {
	initProgram();
} catch (Throwable $e) {
	kloxo_file_edit_fail(403, 'forbidden');
}

global $login;
if (!is_object($login) || !isset($login->nname) || (string) $login->nname === '' || (string) $login->nname === 'guest') {
	kloxo_file_edit_fail(403, 'forbidden');
}

$sessionId = isset($login->__session_id) ? (string) $login->__session_id : '';
$scope = KloxoFilegator::loadScope($sessionId);
if ($scope === null) {
	kloxo_file_edit_fail(403, 'Open File Manager from the panel.');
}

if ($method === 'GET') {
	$path = isset($_GET['path']) && is_string($_GET['path']) ? $_GET['path'] : '';
	$info = kloxo_file_edit_read($scope, $path);
	kloxo_file_edit_send($info, empty($info['ok']) ? 400 : 200);
}

$raw = (string) file_get_contents('php://input');
$body = json_decode($raw, true);
if (!is_array($body)) {
	kloxo_file_edit_fail(400, 'bad request');
}
$path = isset($body['path']) && is_string($body['path']) ? $body['path'] : '';
$content = isset($body['content']) && is_string($body['content']) ? $body['content'] : null;
if ($content === null) {
	kloxo_file_edit_fail(400, 'bad request');
}

$info = null;
try {
	$info = rl_exec_get(
		null,
		'localhost',
		array('KloxoFilegator', 'savePlainText'),
		array($scope['home'], $path, $content),
		false
	);
} catch (Throwable $e) {
	$info = null;
}
if (!is_array($info) || !array_key_exists('ok', $info)) {
	$info = KloxoFilegator::savePlainText($scope['home'], $path, $content);
}
if (!is_array($info) || !array_key_exists('ok', $info)) {
	kloxo_file_edit_fail(503, 'The file could not be saved.');
}
kloxo_file_edit_send($info, empty($info['ok']) ? 400 : 200);
