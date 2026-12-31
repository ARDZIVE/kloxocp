<?php

declare(strict_types=1);

/**
 * Owner and group of one File Manager item.
 *
 *   GET  path=/folder/file
 *   GET  dir=/folder&name[]=item
 *   POST {"path":"/folder/file","user":"name","group":"name","recursive":false}
 *
 * The signed-in panel session must already have opened File Manager.
 * The path is resolved inside that File Manager root.
 * Only an administrator can change the user or the group.
 *
 * Copyright (C) 2026 Kloxo CP contributors
 * GNU Affero General Public License v3 or later. See LICENSE.txt.
 */

chdir(dirname(__DIR__, 2));
include_once 'lib/html/displayinclude.php';
include_once 'lib/php/kloxo_filegator.php';

/** @return never */
function kloxo_file_owner_fail(int $code, string $text): void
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
function kloxo_file_owner_send(array $info, int $code = 200): void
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
function kloxo_file_owner_read(array $scope, string $path): array
{
	$info = null;
	try {
		$info = rl_exec_get(
			null,
			'localhost',
			array('KloxoFilegator', 'ownership'),
			array($scope['home'], $path),
			false
		);
	} catch (Throwable $e) {
		$info = null;
	}
	if (!is_array($info) || !array_key_exists('ok', $info)) {
		$info = KloxoFilegator::ownership($scope['home'], $path);
	}
	if (!is_array($info)) {
		return array('ok' => false, 'error' => 'Ownership is not available.');
	}
	$account = $scope['owner'] !== '' ? $scope['owner'] : basename($scope['home']);
	$choices = KloxoFilegator::ownershipChoices(
		$account,
		!empty($scope['admin']),
		isset($info['owner']) ? (string) $info['owner'] : '',
		isset($info['group']) ? (string) $info['group'] : ''
	);
	$info['can_change'] = !empty($scope['admin']) && (($info['path'] ?? '') !== '/');
	$info['users'] = $choices['users'];
	$info['groups'] = $choices['groups'];
	$info['account'] = $account;

	return $info;
}

$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? ''));
if ($method !== 'GET' && $method !== 'POST') {
	kloxo_file_owner_fail(405, 'method');
}

try {
	initProgram();
} catch (Throwable $e) {
	kloxo_file_owner_fail(403, 'forbidden');
}

global $login;
if (!is_object($login) || !isset($login->nname) || (string) $login->nname === '' || (string) $login->nname === 'guest') {
	kloxo_file_owner_fail(403, 'forbidden');
}

$sessionId = isset($login->__session_id) ? (string) $login->__session_id : '';
$scope = KloxoFilegator::loadScope($sessionId);
if ($scope === null) {
	kloxo_file_owner_fail(403, 'Open File Manager from the panel.');
}

if ($method === 'GET') {
	if (isset($_GET['name'])) {
		$dir = isset($_GET['dir']) && is_string($_GET['dir']) ? $_GET['dir'] : '';
		$rawNames = $_GET['name'];
		$names = array();
		if (is_array($rawNames)) {
			foreach ($rawNames as $name) {
				if (is_string($name)) {
					$names[] = $name;
				}
			}
		} elseif (is_string($rawNames)) {
			$names[] = $rawNames;
		}
		$info = null;
		try {
			$info = rl_exec_get(
				null,
				'localhost',
				array('KloxoFilegator', 'ownershipList'),
				array($scope['home'], $dir, $names),
				false
			);
		} catch (Throwable $e) {
			$info = null;
		}
		if (!is_array($info) || !array_key_exists('ok', $info)) {
			$info = KloxoFilegator::ownershipList($scope['home'], $dir, $names);
		}
		if (!is_array($info)) {
			kloxo_file_owner_fail(503, 'Ownership is not available.');
		}
		kloxo_file_owner_send($info, empty($info['ok']) ? 400 : 200);
	}
	$path = isset($_GET['path']) && is_string($_GET['path']) ? $_GET['path'] : '';
	$info = kloxo_file_owner_read($scope, $path);
	kloxo_file_owner_send($info, empty($info['ok']) ? 404 : 200);
}

if (empty($scope['admin'])) {
	kloxo_file_owner_fail(403, 'Only an administrator can change ownership.');
}

$raw = (string) file_get_contents('php://input');
$body = json_decode($raw, true);
if (!is_array($body)) {
	kloxo_file_owner_fail(400, 'bad request');
}
$path = isset($body['path']) && is_string($body['path']) ? $body['path'] : '';
$user = isset($body['user']) && is_string($body['user']) ? $body['user'] : '';
$group = isset($body['group']) && is_string($body['group']) ? $body['group'] : '';
$recursive = isset($body['recursive']) && $body['recursive'] === true;
$account = $scope['owner'] !== '' ? $scope['owner'] : basename($scope['home']);

$info = null;
try {
	$info = rl_exec_get(
		null,
		'localhost',
		array('KloxoFilegator', 'changeOwnership'),
		array($scope['home'], $path, $user, $group, $recursive, $account, true),
		false
	);
} catch (Throwable $e) {
	$info = null;
}
if (!is_array($info) || !array_key_exists('ok', $info)) {
	$info = KloxoFilegator::changeOwnership($scope['home'], $path, $user, $group, $recursive, $account, true);
}
if (!is_array($info) || !array_key_exists('ok', $info)) {
	kloxo_file_owner_fail(503, 'Ownership could not be changed.');
}
if (empty($info['ok'])) {
	kloxo_file_owner_send($info, 400);
}
$info = kloxo_file_owner_read($scope, $path);
kloxo_file_owner_send($info, empty($info['ok']) ? 404 : 200);
