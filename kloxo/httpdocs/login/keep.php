<?php
/**
 * Keep the open sign-in form's PHP session alive.
 * Returns {"ok":true} while the login token is still in the session.
 * Does not return the token.
 */
declare(strict_types=1);

require dirname(__DIR__) . '/lib/php/kloxo_login_session.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

kloxo_login_session_start();
$ok = kloxo_login_token_present();
if ($ok) {
	$_SESSION['login_seen'] = time();
}

echo json_encode(array('ok' => $ok));
