<?php

declare(strict_types=1);

/**
 * In-panel inbox for the four Notification Configure events.
 * JSON feeds the top-bar dropdown. Opening an item marks it read
 * and jumps to the ticket or client. The full list is a panel page.
 *
 * Copyright (C) 2026 Kloxo CP contributors
 * GNU Affero General Public License v3 or later. See LICENSE.txt.
 */

chdir('../../');
include_once 'lib/html/displayinclude.php';
include_once 'lib/php/kloxo_notifyinbox.php';

header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');

try {
	initProgram();
} catch (Throwable $e) {
	header('Location: /login/', true, 302);
	exit;
}

global $login;
if (!is_object($login) || !isset($login->nname) || (string) $login->nname === '' || (string) $login->nname === 'guest'
	|| !method_exists($login, 'getClName')) {
	header('Location: /login/', true, 302);
	exit;
}

$recipient = (string) $login->getClName();
if (!KloxoNotifyInbox::recipientOk($recipient)) {
	header('Location: /login/', true, 302);
	exit;
}

$wantJson = (isset($_GET['format']) && $_GET['format'] === 'json')
	|| (isset($_SERVER['HTTP_ACCEPT']) && is_string($_SERVER['HTTP_ACCEPT'])
		&& str_contains($_SERVER['HTTP_ACCEPT'], 'application/json'));

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
	if (!function_exists('isCSRFTokenMatch') || !isCSRFTokenMatch()) {
		http_response_code(403);
		header('Content-Type: text/plain; charset=UTF-8');
		echo 'refused';
		exit;
	}
	$act = isset($_POST['act']) && is_string($_POST['act']) ? $_POST['act'] : '';
	if ($act === 'readall') {
		KloxoNotifyInbox::markAllRead(null, $recipient);
	}
	if ($wantJson || (isset($_POST['format']) && $_POST['format'] === 'json')) {
		header('Content-Type: application/json; charset=UTF-8');
		echo json_encode(KloxoNotifyInbox::payload(null, $recipient), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
		exit;
	}
	header('Location: ' . KloxoNotifyInbox::withConsumed(KloxoNotifyInbox::PAGE), true, 303);
	exit;
}

$open = isset($_GET['open']) ? (int) $_GET['open'] : 0;
if ($open > 0) {
	$item = KloxoNotifyInbox::open(null, $recipient, $open);
	$href = is_array($item) ? (string) $item['href'] : '';
	if ($href !== '' && KloxoNotifyInbox::hrefOk($href)) {
		header('Location: ' . KloxoNotifyInbox::withConsumed($href), true, 302);
		exit;
	}
	header('Location: ' . KloxoNotifyInbox::withConsumed(KloxoNotifyInbox::PAGE), true, 302);
	exit;
}

if ($wantJson) {
	header('Content-Type: application/json; charset=UTF-8');
	echo json_encode(KloxoNotifyInbox::payload(null, $recipient), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
	exit;
}

header('Location: ' . KloxoNotifyInbox::withConsumed(KloxoNotifyInbox::PAGE), true, 302);
exit;
