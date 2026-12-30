<?php

declare(strict_types=1);

/**
 * File Manager trash: list, move, restore, and permanent delete.
 *
 *   GET
 *   POST {"action":"move|purge|restore|empty","paths":["/file"],"ids":["…"],"permanent":false}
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
function kloxo_file_trash_fail(int $code, string $text): void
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
function kloxo_file_trash_send(array $info, int $code = 200): void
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
 * @param list<mixed> $args
 * @return array<string,mixed>
 */
function kloxo_file_trash_run(string $method, array $args): array
{
	$info = null;
	try {
		$info = rl_exec_get(null, 'localhost', array('KloxoFilegator', $method), $args, false);
	} catch (Throwable $e) {
		$info = null;
	}
	if (!is_array($info) || !array_key_exists('ok', $info)) {
		$info = KloxoFilegator::$method(...$args);
	}
	if (!is_array($info)) {
		return array('ok' => false, 'error' => 'Trash is not available.');
	}

	return $info;
}

$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? ''));
if ($method !== 'GET' && $method !== 'POST') {
	kloxo_file_trash_fail(405, 'method');
}

try {
	initProgram();
} catch (Throwable $e) {
	kloxo_file_trash_fail(403, 'forbidden');
}

global $login;
if (!is_object($login) || !isset($login->nname) || (string) $login->nname === '' || (string) $login->nname === 'guest') {
	kloxo_file_trash_fail(403, 'forbidden');
}

$sessionId = isset($login->__session_id) ? (string) $login->__session_id : '';
$scope = KloxoFilegator::loadScope($sessionId);
if ($scope === null) {
	kloxo_file_trash_fail(403, 'Open File Manager from the panel.');
}

if ($method === 'GET') {
	$info = kloxo_file_trash_run('trashList', array($scope['home']));
	kloxo_file_trash_send($info, empty($info['ok']) ? 400 : 200);
}

$raw = (string) file_get_contents('php://input');
$body = json_decode($raw, true);
if (!is_array($body)) {
	kloxo_file_trash_fail(400, 'bad request');
}
$action = isset($body['action']) && is_string($body['action']) ? $body['action'] : '';
$paths = array();
if (isset($body['paths']) && is_array($body['paths'])) {
	foreach ($body['paths'] as $path) {
		if (is_string($path)) {
			$paths[] = $path;
		}
	}
}
$ids = array();
if (isset($body['ids']) && is_array($body['ids'])) {
	foreach ($body['ids'] as $id) {
		if (is_string($id)) {
			$ids[] = $id;
		}
	}
}

if ($action === 'move') {
	$info = kloxo_file_trash_run('trashMove', array($scope['home'], $paths));
} elseif ($action === 'purge') {
	$info = kloxo_file_trash_run('trashPurgePaths', array($scope['home'], $paths));
} elseif ($action === 'restore') {
	$info = kloxo_file_trash_run('trashRestore', array($scope['home'], $ids));
} elseif ($action === 'empty') {
	$info = kloxo_file_trash_run('trashPurgeIds', array($scope['home'], $ids));
} else {
	kloxo_file_trash_fail(400, 'bad request');
}
kloxo_file_trash_send($info, empty($info['ok']) ? 400 : 200);
