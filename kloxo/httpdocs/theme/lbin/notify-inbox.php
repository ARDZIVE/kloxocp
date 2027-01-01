<?php

declare(strict_types=1);

/**
 * In-panel inbox for the four Notification Configure events.
 * Opening an item marks it read and jumps to the ticket or client.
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
	header('Location: /theme/lbin/notify-inbox.php', true, 303);
	exit;
}

$open = isset($_GET['open']) ? (int) $_GET['open'] : 0;
if ($open > 0) {
	$item = KloxoNotifyInbox::open(null, $recipient, $open);
	$href = is_array($item) ? (string) $item['href'] : '';
	if ($href !== '' && KloxoNotifyInbox::hrefOk($href)) {
		header('Location: ' . $href, true, 302);
		exit;
	}
	header('Location: /theme/lbin/notify-inbox.php', true, 302);
	exit;
}

$items = KloxoNotifyInbox::listFor(null, $recipient);
$unread = KloxoNotifyInbox::unreadCount(null, $recipient);
$token = function_exists('getCSRFToken') ? (string) getCSRFToken() : '';
$home = '/display.php?frm_action=show';

header('Content-Type: text/html; charset=UTF-8');
?>
<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<title>Vahanak</title>
	<link rel="stylesheet" href="/theme/fonts/panel-fonts.css">
	<link rel="stylesheet" href="/theme/css/atlas.css">
	<link rel="stylesheet" href="/theme/css/atlas-dash.css">
	<script>
	(function () {
		try {
			var t = localStorage.getItem('kloxo-theme');
			if (t === 'light' || t === 'dark') { document.documentElement.setAttribute('data-theme', t); }
		} catch (e) {}
	})();
	</script>
</head>
<body class="atlas">
	<main class="at-notify-page">
		<div class="at-notify-bar">
			<h1>Notifications</h1>
			<div>
				<a class="at-btn" href="<?= htmlspecialchars($home, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">Home</a>
<?php if ($unread > 0) { ?>
				<form method="post" action="/theme/lbin/notify-inbox.php" style="display:inline">
					<input type="hidden" name="frm_token" value="<?= htmlspecialchars($token, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
					<input type="hidden" name="act" value="readall">
					<button class="at-btn" type="submit">Mark all read</button>
				</form>
<?php } ?>
			</div>
		</div>
<?php if ($items === []) { ?>
		<p class="at-notify-empty">No notifications.</p>
<?php } else { ?>
		<ul class="at-notify-list">
<?php foreach ($items as $item) {
	$when = $item['created_at'] > 0 ? date('Y-m-d H:i', $item['created_at']) : '';
	$cls = $item['unread'] ? ' class="is-unread"' : '';
	$href = '/theme/lbin/notify-inbox.php?open=' . (int) $item['id'];
?>
			<li<?= $cls ?>>
				<a href="<?= htmlspecialchars($href, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
					<?= htmlspecialchars($item['title'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>
					<span class="at-notify-meta"><?= htmlspecialchars($when, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></span>
				</a>
			</li>
<?php } ?>
		</ul>
<?php } ?>
	</main>
</body>
</html>
