<?php

declare(strict_types=1);

/**
 * One Spam Training message for the panel modal.
 *
 *   GET ?mailbox=user@domain&file=<token>
 *   Header X-Kloxo-Token: session CSRF
 *
 * JSON only. The file is read as root through kloxo-backend when the panel
 * user cannot open /var/vmail.
 *
 * Copyright (C) 2026 Kloxo CP contributors
 * GNU Affero General Public License v3 or later. See LICENSE.txt.
 */

chdir('../../');
include_once 'lib/html/displayinclude.php';
include_once 'lib/php/kloxo_backup.php';
include_once 'lib/php/kloxo_mailview.php';
include_once 'lib/php/storage/KloxoStore.php';

header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('Content-Type: application/json; charset=UTF-8');
header("Content-Security-Policy: default-src 'none'");
header('Referrer-Policy: no-referrer');

/** @return never */
function kloxo_mail_view_out(array $data, int $code = 200): void
{
	while (ob_get_level() > 0) {
		@ob_end_clean();
	}
	http_response_code($code);
	echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
	exit;
}

try {
	initProgram();
} catch (Throwable $e) {
	kloxo_mail_view_out(array('ok' => false, 'error' => 'forbidden'), 403);
}

global $login;
if (!is_object($login) || !isset($login->nname)) {
	kloxo_mail_view_out(array('ok' => false, 'error' => 'forbidden'), 403);
}

$token = '';
if (isset($_SERVER['HTTP_X_KLOXO_TOKEN']) && is_string($_SERVER['HTTP_X_KLOXO_TOKEN'])) {
	$token = $_SERVER['HTTP_X_KLOXO_TOKEN'];
}
$expect = function_exists('getCSRFToken') ? (string) getCSRFToken() : '';
if ($expect === '' || $token === '' || !hash_equals($expect, $token)) {
	kloxo_mail_view_out(array('ok' => false, 'error' => 'forbidden'), 403);
}

$mailbox = isset($_GET['mailbox']) && is_string($_GET['mailbox']) ? strtolower(trim($_GET['mailbox'])) : '';
$file = isset($_GET['file']) && is_string($_GET['file']) ? $_GET['file'] : '';
if ($mailbox === '' || $file === '' || strlen($file) > 512) {
	kloxo_mail_view_out(array('ok' => false, 'error' => 'invalid_request'), 400);
}

$admin = method_exists($login, 'isAdmin') && $login->isAdmin();
$loginCl = method_exists($login, 'getClName') ? (string) $login->getClName() : '';
$mailParent = null;
$domainParent = null;
$parentOf = static function (string $clname): string {
	return '';
};
try {
	$pdo = KloxoStore::panel(false);
	$st = $pdo->prepare('SELECT parent_clname FROM mailaccount WHERE nname = ? LIMIT 1');
	$st->execute(array($mailbox));
	$got = $st->fetchColumn();
	$mailParent = is_string($got) ? $got : null;
	$domain = substr($mailbox, (int) strrpos($mailbox, '@') + 1);
	$st = $pdo->prepare('SELECT parent_clname FROM domain WHERE nname = ? LIMIT 1');
	$st->execute(array($domain));
	$got = $st->fetchColumn();
	$domainParent = is_string($got) ? $got : null;
	$parentOf = static function (string $clname) use ($pdo): string {
		if (!str_starts_with($clname, 'client-')) {
			return '';
		}
		$name = substr($clname, 7);
		$st = $pdo->prepare('SELECT parent_clname FROM client WHERE nname = ? LIMIT 1');
		$st->execute(array($name));
		$got = $st->fetchColumn();

		return is_string($got) ? $got : '';
	};
} catch (Throwable $e) {
	kloxo_mail_view_out(array('ok' => false, 'error' => 'forbidden'), 403);
}

if (!KloxoMailView::allows($admin, $loginCl, $mailbox, $mailParent, $domainParent, $parentOf)) {
	kloxo_mail_view_out(array('ok' => false, 'error' => 'forbidden'), 403);
}

$got = null;
$euid = function_exists('posix_geteuid') ? (int) posix_geteuid() : 0;
if ($euid !== 0 && function_exists('rl_exec_get')) {
	try {
		$got = rl_exec_get(null, 'localhost', array('Mailcontent', 'readForView'), array($mailbox, $file), false);
	} catch (Throwable $e) {
		$got = null;
	}
}
if (!is_array($got)) {
	$got = KloxoMailView::read($mailbox, $file);
}
if (!is_array($got) || empty($got['ok'])) {
	$err = is_array($got) && isset($got['error']) ? (string) $got['error'] : 'message_unreadable';
	kloxo_mail_view_out(array('ok' => false, 'error' => $err), 404);
}

kloxo_mail_view_out($got);
