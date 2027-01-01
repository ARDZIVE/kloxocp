<?php

declare(strict_types=1);

/**
 * One notification for the Atlas modal (JSON).
 *
 * GET ?id=<notification id>
 *
 * Copyright (C) 2026 Kloxo CP contributors
 * GNU Affero General Public License v3 or later. See LICENSE.txt.
 */

chdir('../../');
include_once 'lib/html/displayinclude.php';
include_once 'lib/php/kloxo_notifyinbox.php';

header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('Content-Type: application/json; charset=UTF-8');
header('Referrer-Policy: no-referrer');

/** @return never */
function kloxo_notify_view_out(array $data, int $code = 200): void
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
	kloxo_notify_view_out(['ok' => false, 'error' => 'forbidden'], 403);
}

global $login;
if (!is_object($login) || !isset($login->nname) || (string) $login->nname === '' || (string) $login->nname === 'guest'
	|| !method_exists($login, 'getClName')) {
	kloxo_notify_view_out(['ok' => false, 'error' => 'forbidden'], 403);
}

$recipient = (string) $login->getClName();
if (!KloxoNotifyInbox::recipientOk($recipient)) {
	kloxo_notify_view_out(['ok' => false, 'error' => 'forbidden'], 403);
}

$id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
if ($id < 1) {
	kloxo_notify_view_out(['ok' => false, 'error' => 'missing'], 400);
}

$item = KloxoNotifyInbox::open(null, $recipient, $id);
if ($item === null) {
	kloxo_notify_view_out(['ok' => false, 'error' => 'not_found'], 404);
}

kloxo_notify_view_out(KloxoNotifyInbox::viewData($item));