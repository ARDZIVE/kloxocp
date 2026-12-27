<?php

declare(strict_types=1);

/**
 * Start a FileGator session for the current File Manager.
 *
 *   GET frm_o_o[...]   the same object path as the File Manager page
 *
 * The signed-in panel user is sent into FileGator with a short SSO ticket.
 * The FileGator home is that File Manager root.
 *
 * Copyright (C) 2026 Kloxo CP contributors
 * GNU Affero General Public License v3 or later. See LICENSE.txt.
 */

chdir(dirname(__DIR__, 2));
include_once 'lib/html/displayinclude.php';
include_once 'lib/php/kloxo_filetree.php';
include_once 'lib/php/kloxo_filegator.php';

/** @return never */
function kloxo_filegator_open_fail(int $code, string $text): void
{
	while (ob_get_level() > 0) {
		@ob_end_clean();
	}
	http_response_code($code);
	header('Content-Type: text/plain; charset=UTF-8');
	header('Cache-Control: private, no-store');
	header('X-Content-Type-Options: nosniff');
	echo $text;
	exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
	kloxo_filegator_open_fail(405, 'method');
}

try {
	initProgram();
} catch (Throwable $e) {
	kloxo_filegator_open_fail(403, 'forbidden');
}

global $login;
if (!is_object($login) || !isset($login->nname) || (string) $login->nname === '' || (string) $login->nname === 'guest') {
	kloxo_filegator_open_fail(403, 'forbidden');
}

$raw = $_GET['frm_o_o'] ?? null;
if (!is_array($raw) || $raw === array() || count($raw) > 8) {
	kloxo_filegator_open_fail(400, 'bad request');
}

$object = $login;
$lastClass = '';
foreach ($raw as $step) {
	if (!is_array($step)) {
		kloxo_filegator_open_fail(400, 'bad request');
	}
	$class = isset($step['class']) && is_string($step['class']) ? strtolower($step['class']) : '';
	$name = isset($step['nname']) && is_string($step['nname']) ? $step['nname'] : '';
	if ($class === '' || !preg_match('/^[a-z][a-z0-9_]{0,40}$/', $class) || strlen($name) > 1024 || str_contains($name, "\0") || str_contains($name, '..')) {
		kloxo_filegator_open_fail(400, 'bad request');
	}
	$next = KloxoFileTree::childObject($object, $class, $name);
	if (!is_object($next)) {
		kloxo_filegator_open_fail(403, 'forbidden');
	}
	$object = $next;
	$lastClass = $class;
}

if ($lastClass !== 'ffile' || !method_exists($object, 'isPanelFileManager') || !$object->isPanelFileManager()) {
	kloxo_filegator_open_fail(403, 'forbidden');
}

$admin = ((string) $login->nname === 'admin')
	|| (isset($login->cttype) && strtolower((string) $login->cttype) === 'admin');
$home = isset($object->root) ? (string) $object->root : '';
$home = KloxoFilegator::cleanHome($home);
if ($home === null || !KloxoFilegator::mayUseHome($home, $admin)) {
	kloxo_filegator_open_fail(403, 'This folder is not available.');
}
$realHome = realpath($home);
if (!is_string($realHome)) {
	kloxo_filegator_open_fail(403, 'This folder is not available.');
}
$home = $realHome;

$readonly = method_exists($object, 'isOn') && $object->isOn('readonly');
$user = KloxoFilegator::usernameFor((string) $login->nname, $home);
$perms = KloxoFilegator::permissions((bool) $readonly);
$display = (string) $login->nname;
$owner = isset($object->__username_o) ? (string) $object->__username_o : '';

$ensured = null;
try {
	$ensured = rl_exec_get(
		$object->__masterserver ?? null,
		$object->__readserver ?? null,
		array('KloxoFilegator', 'ensureUser'),
		array($user, $display, $home, $perms),
		false
	);
} catch (Throwable $e) {
	$ensured = null;
}
if (!is_array($ensured) || empty($ensured['ok'])) {
	$ensured = KloxoFilegator::ensureUser($user, $display, $home, $perms);
}
if (empty($ensured['ok'])) {
	kloxo_filegator_open_fail(503, 'File Manager is not ready.');
}

$sessionId = isset($login->__session_id) ? (string) $login->__session_id : '';
if (!KloxoFilegator::saveScope($sessionId, array(
	'home' => $home,
	'user' => $user,
	'owner' => $owner,
	'admin' => $admin,
))) {
	kloxo_filegator_open_fail(503, 'File Manager is not ready.');
}

$secret = KloxoFilegator::secret();
if ($secret === '' || !KloxoFilegator::reachable()) {
	kloxo_filegator_open_fail(503, 'File Manager is not ready.');
}

$nonce = bin2hex(random_bytes(16));
$url = KloxoFilegator::ssoUrl($user, $secret, time(), $nonce);
header('Cache-Control: private, no-store');
header('Referrer-Policy: no-referrer');
header('Location: ' . $url, true, 302);
exit;
