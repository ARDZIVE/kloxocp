<?php
/**
 * Login-form PHP session: the sign-in token lives in PHPSESSID.
 * Panel FPM defaults drop an idle session after 1440 seconds, so a form left
 * open longer than that submitted an old token and printed the bare
 * "token mismatch" page. The session is kept for 12 hours and the open form
 * refreshes it. A token that is already gone returns the sign-in card.
 */
declare(strict_types=1);

const KLOXO_LOGIN_SESSION_LIFE = 43200;

function kloxo_login_session_configure(): void
{
	if (session_status() === PHP_SESSION_ACTIVE) {
		return;
	}
	ini_set('session.gc_maxlifetime', (string) KLOXO_LOGIN_SESSION_LIFE);
	ini_set('session.cookie_httponly', '1');
	ini_set('session.cookie_samesite', 'Lax');
	$https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
		|| (isset($_SERVER['SERVER_PORT']) && (string) $_SERVER['SERVER_PORT'] === '443');
	if ($https) {
		ini_set('session.cookie_secure', '1');
	}
}

function kloxo_login_session_start(): void
{
	kloxo_login_session_configure();
	if (session_status() !== PHP_SESSION_ACTIVE) {
		session_start();
	}
}

function kloxo_login_token_shape_ok(string $token): bool
{
	return (bool) preg_match('/^[a-f0-9]{32}$/', $token);
}

function kloxo_login_token_ensure(): string
{
	kloxo_login_session_start();
	$have = isset($_SESSION['frm_token']) && is_string($_SESSION['frm_token'])
		? $_SESSION['frm_token'] : '';
	if (!kloxo_login_token_shape_ok($have)) {
		$have = bin2hex(random_bytes(16));
		$_SESSION['frm_token'] = $have;
	}
	$_SESSION['login_seen'] = time();
	return $have;
}

function kloxo_login_token_present(): bool
{
	kloxo_login_session_start();
	$have = isset($_SESSION['frm_token']) && is_string($_SESSION['frm_token'])
		? $_SESSION['frm_token'] : '';
	return kloxo_login_token_shape_ok($have);
}

function kloxo_login_token_match(string $posted, string $stored): bool
{
	if (!kloxo_login_token_shape_ok($posted) || !kloxo_login_token_shape_ok($stored)) {
		return false;
	}
	return hash_equals($stored, $posted);
}

function kloxo_login_session_drop_token(): void
{
	kloxo_login_session_start();
	unset($_SESSION['frm_token']);
	if (session_status() === PHP_SESSION_ACTIVE) {
		session_regenerate_id(true);
	}
}
