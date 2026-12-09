<?php
declare(strict_types=1);

/**
 * "Test Connection" button on the FTP forms (Backup FTP Configuration, Self Backup Configure,
 * File Manager Upload (ftp), Restore From FTP). POST + panel CSRF token, logged-in users only.
 * Returns JSON from KloxoFtpTest; the password is never echoed or logged.
 *
 * source=''          every value comes from the form
 * source='lxbackup'  empty server/user/password/directory fall back to the account's saved
 *                    Backup FTP Configuration (Restore From FTP shows only part of it)
 * source='selfbackup' same, from Self Backup Configure (admin only)
 *
 * Copyright (C) 2026 Kloxo CP contributors
 * GNU Affero General Public License v3 or later. See LICENSE.txt.
 */

chdir('../../');
include_once 'lib/html/displayinclude.php';

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

/** @return never */
function kloxo_ftp_test_out(array $data, int $code = 200): void
{
	http_response_code($code);
	echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
	exit;
}

try {
	initProgram();
} catch (Throwable $e) {
	kloxo_ftp_test_out(array('ok' => false, 'level' => 'error', 'type' => 'forbidden', 'title' => 'Not allowed',
		'message' => 'Please log in again.', 'steps' => array(), 'notes' => array()), 403);
}

global $login;
if (!is_object($login) || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !isCSRFTokenMatch()) {
	kloxo_ftp_test_out(array('ok' => false, 'level' => 'error', 'type' => 'forbidden', 'title' => 'Not allowed',
		'message' => 'The request was refused (not a POST from a logged-in page, or the page token expired). Reload the page and try again.',
		'steps' => array(), 'notes' => array()), 403);
}

$post = static function (string $k): string {
	return isset($_POST[$k]) && is_string($_POST[$k]) ? $_POST[$k] : '';
};

$in = array(
	'server' => $post('server'),
	'username' => $post('username'),
	'password' => $post('password'),
	'directory' => $post('directory'),
	'write' => $post('write') === '1',
);
$source = $post('source');
$isAdmin = method_exists($login, 'isAdmin') && $login->isAdmin();

// Saved settings fill whatever the page could not send.
$saved = null;
try {
	if ($source === 'lxbackup') {
		$o = $login->getObject('lxbackup');
		$saved = array('server' => (string) ($o->ftp_server ?? ''), 'username' => (string) ($o->rm_username ?? ''),
			'password' => (string) ($o->rm_password ?? ''), 'directory' => (string) ($o->rm_directory ?? ''));
	} elseif ($source === 'selfbackup' && $isAdmin) {
		$g = $login->getObject('general');
		$b = is_object($g) && isset($g->selfbackupparam_b) ? $g->selfbackupparam_b : null;
		if (is_object($b)) {
			$saved = array('server' => (string) ($b->ftp_server ?? ''), 'username' => (string) ($b->rm_username ?? ''),
				'password' => (string) ($b->rm_password ?? ''), 'directory' => (string) ($b->rm_directory ?? ''));
		}
	}
} catch (Throwable $e) {
	$saved = null;
}
if ($source !== '' && $saved === null) {
	kloxo_ftp_test_out(array('ok' => false, 'level' => 'error', 'type' => 'not_configured', 'title' => 'Nothing to test',
		'message' => 'No saved FTP settings were found for this account. Fill the form and test again.', 'steps' => array(), 'notes' => array()));
}
if (is_array($saved)) {
	foreach ($saved as $k => $v) {
		if ($in[$k] === '' || ($k === 'password' && is_star_password($in[$k]))) {
			$in[$k] = $v;
		}
	}
}

if ($source !== '' && trim($in['server']) === '') {
	kloxo_ftp_test_out(array('ok' => false, 'level' => 'error', 'type' => 'not_configured', 'title' => 'FTP is not set up',
		'message' => 'No FTP server is saved yet. Set it first under Backup / Restore > FTP Configuration, then test again.', 'steps' => array(), 'notes' => array()));
}

// Throttle: a test opens a connection to a host of the caller's choosing (20 per 5 minutes per account).
$now = time();
$throttleFile = dirname(__DIR__, 2) . '/log/ftptest-' . hash('sha256', (string) ($login->nname ?? '')) . '.json';
$hits = array();
if (is_file($throttleFile)) {
	$d = json_decode((string) @file_get_contents($throttleFile), true);
	$hits = is_array($d) ? array_values(array_filter($d, static fn($t) => is_int($t) && $t > $now - 300)) : array();
}
if (count($hits) >= 20) {
	kloxo_ftp_test_out(array('ok' => false, 'level' => 'error', 'type' => 'rate_limited', 'title' => 'Too many tests',
		'message' => 'Too many connection tests in a short time. Wait a few minutes and try again.', 'steps' => array(), 'notes' => array()), 429);
}
$hits[] = $now;
@file_put_contents($throttleFile, json_encode($hits), LOCK_EX);

$result = KloxoFtpTest::run($in, $isAdmin);

// Audit line without the password.
if (function_exists('log_log')) {
	log_log('ftp_test', ($login->nname ?? '?') . ' ' . KloxoFtpTest::clean($in['username'], 40) . '@' . KloxoFtpTest::clean($in['server'], 100) . ' => ' . $result['type']);
}

kloxo_ftp_test_out($result);
