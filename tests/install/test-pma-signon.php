<?php
declare(strict_types=1);

/**
 * php-cli checks for phpMyAdmin panel sign-on. No MariaDB required.
 */

$root = dirname(__DIR__, 2);
$helper = $root . '/kloxo/httpdocs/lib/php/kloxo_pma.php';
if (!is_readable($helper)) {
	fwrite(STDERR, "missing kloxo_pma.php\n");
	exit(1);
}
require $helper;

$fail = 0;
$check = static function (bool $ok, string $msg) use (&$fail): void {
	if (!$ok) {
		fwrite(STDERR, "FAIL $msg\n");
		$fail++;
	}
};

$check(kloxo_pma_url() === '/thirdparty/phpMyAdmin/kloxo-signon.php', 'SQL Manager URL is phpMyAdmin sign-on');
$check(kloxo_pma_index_url() === '/thirdparty/phpMyAdmin/index.php', 'phpMyAdmin index is after logon');
$html = kloxo_pma_signon_form_html('/tmp/kloxo-pma-missing');
$check(str_contains($html, 'MySQL logon') && str_contains($html, 'name="pma_user"')
	&& str_contains($html, 'name="pma_pass"') && str_contains($html, 'Go'),
	'MySQL logon form has user, password and Go');
$check((bool)preg_match('/name="kloxo_pma_csrf" value="[0-9]{10}\.[a-f0-9]{64}"/', $html),
	'MySQL logon CSRF token does not need a PHP session');
$tok = kloxo_pma_csrf_issue('/tmp/kloxo-pma-missing');
$check(kloxo_pma_csrf_ok($tok, '/tmp/kloxo-pma-missing'), 'issued CSRF token verifies');
$check(!kloxo_pma_csrf_ok('nope', '/tmp/kloxo-pma-missing'), 'junk CSRF token is rejected');
$check(!kloxo_pma_csrf_ok('1000000000.' . str_repeat('a', 64), '/tmp/kloxo-pma-missing'),
	'tampered CSRF token is rejected');
$check(kloxo_pma_is_loopback('127.0.0.1') && kloxo_pma_is_loopback('::1')
	&& kloxo_pma_is_loopback('::ffff:127.0.0.1') && !kloxo_pma_is_loopback('8.8.8.8'),
	'loopback FastCGI REMOTE_ADDR is recognized');
$check(str_contains(kloxo_pma_link_attrs(), 'target="_blank"')
	&& str_contains(kloxo_pma_link_attrs(), 'noopener'), 'SQL Manager link opens a new tab');
// List/tile HTML used to drop target when rel= was also present.
require_once dirname(__DIR__, 2) . '/kloxo/httpdocs/theme/htmllib.php';
$pmaTgt = HtmlLib::linkTargetAttr(kloxo_pma_link_attrs());
$check(str_contains($pmaTgt, 'target="_blank"')
	&& str_contains($pmaTgt, 'noopener')
	&& HtmlLib::linkTargetAttr('javascript:alert(1)') === ''
	&& HtmlLib::linkTargetAttr('_blank') === 'target="_blank" rel="noopener noreferrer"',
	'list/tile target parser keeps _blank for SQL Manager (with rel)');
$check(kloxo_pma_href(true, 'localhost') === '/thirdparty/phpMyAdmin/kloxo-signon.php', 'localhost SQL Manager href is phpMyAdmin sign-on');
$check(kloxo_pma_login_is_admin() === false, 'SQL Manager admin check is false without a login');
$pmaTile = kloxo_pma_action_object(true, 'localhost');
$check(is_object($pmaTile) && ($pmaTile->url ?? '') === kloxo_pma_url()
	&& str_contains((string) ($pmaTile->purl ?? ''), 'phpmyadmin')
	&& str_contains((string) ($pmaTile->target ?? ''), '_blank'),
	'SQL Manager action object is phpMyAdmin in a new tab');
$check(kloxo_pma_href(false, '') === '/thirdparty/phpMyAdmin/kloxo-signon.php', 'empty remote server stays phpMyAdmin sign-on');
$check(kloxo_pma_try_admin_sso('/tmp/kloxo-pma-missing') === false, 'SSO without a panel session does not redirect');
$check(kloxo_pma_same_origin_nav() === true, 'missing Referer is not treated as cross-site');
$_SERVER['HTTP_SEC_FETCH_SITE'] = 'cross-site';
$check(kloxo_pma_same_origin_nav() === false, 'cross-site GET does not auto-SSO');
unset($_SERVER['HTTP_SEC_FETCH_SITE']);
$_SERVER['HTTPS'] = 'on';
$_SERVER['HTTP_HOST'] = '37.59.173.71:7777';
$_SERVER['SERVER_NAME'] = '37.59.173.71';
$_SERVER['SERVER_PORT'] = '7777';
$_SERVER['HTTP_REFERER'] = 'https://37.59.173.71:7777/display.php';
$check(kloxo_pma_same_origin_nav() === true, 'panel Referer is same-origin');
$_SERVER['HTTP_REFERER'] = 'https://evil.example/';
$check(kloxo_pma_same_origin_nav() === false, 'foreign Referer does not auto-SSO');
unset($_SERVER['HTTPS'], $_SERVER['HTTP_HOST'], $_SERVER['SERVER_NAME'], $_SERVER['SERVER_PORT'], $_SERVER['HTTP_REFERER']);
$src = (string)file_get_contents($helper);
$check(str_contains($src, 'kloxo_pma_try_admin_sso')
	&& str_contains($src, 'kloxo_pma_try_db_sso')
	&& str_contains($src, 'kloxo_pma_write_signon_and_redirect')
	&& str_contains($src, 'kloxo_pma_same_origin_nav')
	&& str_contains($src, 'PMA_single_signon_cfgupdate')
	&& !str_contains($src, 'session_regenerate_id')
	&& str_contains($src, 'kloxo_pma_database_url')
	&& str_contains($src, "header('Location: ' . \$dest, true, 302)"),
	'sign-on GET uses panel-admin SSO or per-database SSO then phpMyAdmin');
$check(kloxo_pma_db_href('mesrob_wp') === kloxo_pma_url() . '?db=mesrob_wp',
	'per-database SQL Manager href carries only the mysqldb nname');
$check(kloxo_pma_only_db_pattern('mesrob_db') === 'mesrob\\_db'
	&& kloxo_pma_only_db_pattern('mysql') === '',
	'only_db escapes underscore wildcards for a literal database name');
$check(kloxo_pma_database_url('mesrob_db')
	=== '/thirdparty/phpMyAdmin/index.php?route=/database/structure&db=mesrob_db',
	'client SSO redirects into that database structure page');
$cfgSrc = (string) file_get_contents($root . '/kloxo/file/phpmyadmin/config.inc.php');
$check(str_contains($cfgSrc, 'ShowCreateDb') && str_contains($cfgSrc, 'KloxoPmaSsoDb')
	&& str_contains($cfgSrc, "ShowCreateDb'] = false"),
	'phpMyAdmin config hides New database when KloxoPmaSsoDb is set');
$check(kloxo_pma_db_href('../etc/passwd') === kloxo_pma_url()
	&& kloxo_pma_db_href('mysql') === kloxo_pma_url(),
	'unsafe or reserved database names are not put in the SQL Manager href');
$check(kloxo_pma_db_ident('mesrob_wp') && !kloxo_pma_db_ident('mysql')
	&& !kloxo_pma_db_ident('kloxo_pma') && !kloxo_pma_db_ident('a b'),
	'database ident rejects system schemas and junk');
$_GET['db'] = 'mesrob_wp';
$check(kloxo_pma_request_db() === 'mesrob_wp', 'safe ?db= is accepted');
$_GET['db'] = 'mysql';
$check(kloxo_pma_request_db() === '', 'reserved ?db= is ignored');
$_GET['db'] = '../x';
$check(kloxo_pma_request_db() === '', 'path-like ?db= is ignored');
$_GET['db'] = 'mesrob_wp';
$dbForm = kloxo_pma_signon_form_html('/tmp/kloxo-pma-missing', '', 'kloxo_pma');
$check(str_contains($dbForm, 'its own MariaDB user') && !str_contains($dbForm, 'full privileges')
	&& str_contains($dbForm, 'name="kloxo_pma_db"'),
	'per-database logon form does not offer the admin kloxo_pma account');
unset($_GET['db']);
$_COOKIE['KloxoPmaSsoDb'] = 'mesrob_wp';
$bounceForm = kloxo_pma_signon_form_html('/tmp/kloxo-pma-missing', 'phpMyAdmin did not accept the sign-on session.', 'kloxo_pma');
$check(kloxo_pma_pending_db() === 'mesrob_wp'
	&& str_contains($bounceForm, 'its own MariaDB user') && !str_contains($bounceForm, 'full privileges')
	&& str_contains($bounceForm, 'name="kloxo_pma_db"'),
	'phpMyAdmin bounce after a database click still keeps that database, not kloxo_pma');
unset($_COOKIE['KloxoPmaSsoDb']);
$remote = kloxo_pma_href(false, 'bad host');
$check(str_contains($remote, 'kloxo-signon.php') && !str_contains($remote, ' '), 'unsafe remote host does not invent a URL');
$login = kloxo_pma_login('/tmp/kloxo-pma-missing');
$check($login['user'] === 'kloxo_pma', 'sign-on user is kloxo_pma (root@localhost is unix_socket: error 1698 over TCP)');
$check($login['host'] === '127.0.0.1', 'sign-on host is 127.0.0.1');
$check($login['pass'] === '', 'missing pma.pass does not invent a password');
$check(kloxo_pma_panel_is_admin('/tmp/kloxo-pma-missing') === false, 'no cookies is not admin');
$emptyCred = kloxo_pma_signon_credentials('/tmp/kloxo-pma-missing');
$check($emptyCred === array('', ''), 'SignonScript without a panel session returns no password');
$check(kloxo_pma_same_ip('127.0.0.1', '127.0.0.1'), 'same IPv4 matches');
$check(kloxo_pma_same_ip('127.0.0.1', '::ffff:127.0.0.1'), 'IPv4-mapped IPv6 matches');
$check(!kloxo_pma_same_ip('127.0.0.1', '8.8.8.8'), 'different IPs do not match');
$ck = kloxo_pma_signon_cookie_params();
$check(($ck['path'] ?? '') === '/' && ($ck['samesite'] ?? '') === 'Lax',
	'signon cookie is visible to phpMyAdmin index.php');

// Redirect-loop guard: a rejected MariaDB login must not bounce panel -> phpMyAdmin -> panel forever.
$bad = kloxo_pma_check_login('kloxo_nobody', 'wrong', '127.0.0.1');
$check(!extension_loaded('pdo_mysql') || str_contains($bad, 'MariaDB refused the login'),
	'a login MariaDB rejects is reported instead of being handed to phpMyAdmin');
ob_start();
$_COOKIE[kloxo_pma_sso_marker_name()] = (string)time();
$bounce = kloxo_pma_bounced_back();
$_COOKIE[kloxo_pma_sso_marker_name()] = (string)(time() - 60);
$stale = kloxo_pma_bounced_back();
unset($_COOKIE[kloxo_pma_sso_marker_name()]);
$none = kloxo_pma_bounced_back();
ob_end_clean();
$check(str_contains($bounce, 'phpMyAdmin') && $stale === '' && $none === '',
	'coming straight back from phpMyAdmin shows the form instead of signing in again');
$src2 = (string)file_get_contents($helper);
$check(str_contains($src2, 'kloxo_pma_bounced_back()') && str_contains($src2, 'kloxo_pma_check_login('),
	'sign-on page uses the login check and the bounce guard');

$tmp = sys_get_temp_dir() . '/kloxo-pma-' . bin2hex(random_bytes(4));
mkdir($tmp . '/etc/conf', 0750, true);
mkdir($tmp . '/session', 0750, true);
file_put_contents($tmp . '/etc/conf/pma.pass', "secret-pma-pass\n");
$with = kloxo_pma_login($tmp);
$check($with['pass'] === 'secret-pma-pass', 'reads pma.pass');
$check(strpos($with['pass'], '?') === false, 'password is not a URL query');

// Panel sessions are JSON files in <root>/session/<id> (not the ssession table).
$sid = 'AbC123xyzSESSIONid0123456789abcdefghijklmnopqrstuv';
$sess = static function (string $parent, int $last, string $ip = '127.0.0.1') use ($tmp, $sid): void {
	file_put_contents($tmp . '/session/' . $sid, json_encode(array(
		'nname' => $sid, 'parent_clname' => $parent, 'ip_address' => $ip,
		'last_access' => $last, 'timeout' => $last + 100,
	)));
};
$_COOKIE['kloxo-classname'] = 'client';
$_COOKIE['kloxo-clientname'] = 'admin';
$_COOKIE['kloxo-session-id'] = $sid;
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$check(kloxo_pma_panel_is_admin($tmp) === false, 'cookie without a session file is not admin');
$sess('client-admin', time());
$row = kloxo_pma_session_row($sid, $tmp);
$check(is_array($row) && ($row['parent_clname'] ?? '') === 'client-admin', 'session row is read from the session file');
$check(kloxo_pma_panel_is_admin($tmp) === true, 'live admin session file is admin');
$check(kloxo_pma_signon_credentials($tmp) === array('kloxo_pma', 'secret-pma-pass'),
	'SignonScript returns kloxo_pma + pma.pass for a live admin session');
$_GET['db'] = 'bob_wp';
$check(kloxo_pma_try_admin_sso($tmp) === false,
	'admin SSO is not used when a specific database is selected');
unset($_GET['db']);

mkdir($tmp . '/var/lib/kloxo', 0700, true);
$sqlite = $tmp . '/var/lib/kloxo/panel.sqlite';
$pdo = new PDO('sqlite:' . $sqlite);
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE mysqldb (
	nname TEXT PRIMARY KEY, dbname TEXT, username TEXT, dbpassword TEXT,
	parent_clname TEXT, parent_cmlist TEXT
)');
$ins = $pdo->prepare('INSERT INTO mysqldb (nname, dbname, username, dbpassword, parent_clname, parent_cmlist)
	VALUES (?, ?, ?, ?, ?, ?)');
$ins->execute(array('bob_wp', 'bob_wp', 'bob_wp', 'bob-secret', 'client-bob', ',client-bob,client-alice,client-admin,'));
$ins->execute(array('eve_wp', 'eve_wp', 'eve_wp', 'eve-secret', 'client-eve', ',client-eve,client-admin,'));
$ins->execute(array('bad_pma', 'bad_pma', 'kloxo_pma', 'pma-secret', 'client-bob', ',client-bob,'));
$pdo = null;

$_COOKIE['kloxo-clientname'] = 'bob';
$sess('client-bob', time());
$bob = kloxo_pma_panel_session($tmp);
$check(is_array($bob) && ($bob['name'] ?? '') === 'bob' && empty($bob['admin']),
	'live client session file is a panel client, not admin');
$own = kloxo_pma_db_login('bob_wp', $tmp);
$check(is_array($own) && ($own['user'] ?? '') === 'bob_wp' && ($own['dbname'] ?? '') === 'bob_wp'
	&& ($own['pass'] ?? '') === 'bob-secret' && ($own['user'] ?? '') !== 'kloxo_pma',
	'client opening their database uses that database user, not kloxo_pma');
$check(kloxo_pma_db_login('eve_wp', $tmp) === null, 'client cannot open another client database');
$check(kloxo_pma_db_login('bad_pma', $tmp) === null, 'a row whose MariaDB user is kloxo_pma is refused');
$check(kloxo_pma_normalize_db_password("Secret\\'12") === "Secret'12"
	&& kloxo_pma_normalize_db_password('plain') === 'plain',
	'legacy getToArray quote mangling is undone for MariaDB login');
$insPdo = new PDO('sqlite:' . $sqlite);
$insPdo->prepare('INSERT INTO mysqldb (nname, dbname, username, dbpassword, parent_clname, parent_cmlist)
	VALUES (?, ?, ?, ?, ?, ?)')->execute(
	array('quote_db', 'quote_db', 'quote_db', "Secret\\'12", 'client-bob', ',client-bob,')
);
$insPdo = null;
$_COOKIE['kloxo-clientname'] = 'bob';
$sess('client-bob', time());
$quoteRow = kloxo_pma_db_login('quote_db', $tmp);
$check(is_array($quoteRow) && ($quoteRow['pass'] ?? '') === "Secret'12",
	'mangled dbpassword from sqlite is normalized for SSO');
require_once $root . '/kloxo/httpdocs/lib/php/kloxo_mariadb.php';
$fakeMdb = new KloxoMariadb(null);
KloxoMariadb::$injected = $fakeMdb;
$repaired = kloxo_pma_repair_db_login('bob_wp', 'bob-secret', 'bob_wp', $tmp);
$joinedRepair = implode("\n", array_map(static fn (array $r): string => $r[0], $fakeMdb->log));
$check($repaired && str_contains($joinedRepair, 'CREATE DATABASE IF NOT EXISTS `bob_wp`')
	&& str_contains($joinedRepair, "DROP USER IF EXISTS 'bob_wp'@'127.0.0.1'")
	&& str_contains($joinedRepair, "CREATE USER IF NOT EXISTS 'bob_wp'@'127.0.0.1'")
	&& str_contains($joinedRepair, "GRANT ALL PRIVILEGES ON `bob_wp`.*")
	&& str_contains($joinedRepair, 'FLUSH PRIVILEGES'),
	'repair creates the MariaDB schema then ensureUser + GRANT');
$longRepair = kloxo_pma_repair_db_login('bob_wp', str_repeat('Aa1', 27), 'bob_wp', $tmp);
KloxoMariadb::$injected = null;
$check($longRepair, 'repair accepts a restored password longer than 64 characters');
$srcRepair = (string) file_get_contents($helper);
$check(str_contains($srcRepair, 'kloxo_pma_repair_db_login')
	&& str_contains($srcRepair, 'Access denied')
	&& str_contains($srcRepair, 'createDatabase')
	&& str_contains($srcRepair, 'Repair failed:')
	&& str_contains($srcRepair, 'kloxo_pma_check_login($user, $pass, $host)')
	&& strpos($srcRepair, 'kloxo_pma_check_login($user, $pass, $host)')
		< strpos($srcRepair, 'kloxo_pma_repair_db_login($user, $pass, $onlyDb, $root)'),
	'per-database sign-on checks the login before CREATE DATABASE repair');
$sqlSrc = (string) file_get_contents($root . '/kloxo/httpdocs/lib/php/sqlitelib.php');
$check(!preg_match('/\$ret\[\$key\]\s*=\s*str_replace\("\'",\s*"\\\\\'"/', $sqlSrc),
	'Sqlite::getToArray no longer stores backslash-escaped quotes in dbpassword');
$_COOKIE['kloxo-clientname'] = 'alice';
$sess('client-alice', time());
$resell = kloxo_pma_db_login('bob_wp', $tmp);
$check(is_array($resell) && ($resell['user'] ?? '') === 'bob_wp',
	'reseller in parent_cmlist opens the child database as the child user');
$_COOKIE['kloxo-clientname'] = 'admin';
$sess('client-admin', time());
$asAdmin = kloxo_pma_db_login('bob_wp', $tmp);
$check(is_array($asAdmin) && ($asAdmin['user'] ?? '') === 'bob_wp' && ($asAdmin['user'] ?? '') !== 'kloxo_pma',
	'admin click on a specific database still uses that database user, not kloxo_pma');
$_POST['kloxo_pma_csrf'] = kloxo_pma_csrf_issue($tmp);
$_POST['pma_user'] = 'kloxo_pma';
$_POST['pma_pass'] = 'secret-pma-pass';
$_COOKIE['kloxo-clientname'] = 'bob';
$sess('client-bob', time());
$check(kloxo_pma_signon_submit($tmp) === 'That account is not available.',
	'client cannot sign on as kloxo_pma from the logon form');
unset($_POST['kloxo_pma_csrf'], $_POST['pma_user'], $_POST['pma_pass']);
$_GET['db'] = 'eve_wp';
$_POST['kloxo_pma_csrf'] = kloxo_pma_csrf_issue($tmp);
$check(kloxo_pma_signon_submit($tmp) === 'You can only open your own database.',
	'client POST for another database is refused');
unset($_GET['db'], $_POST['kloxo_pma_csrf']);

$_COOKIE['kloxo-clientname'] = 'admin';
$sess('client-bob', time());
$check(kloxo_pma_panel_is_admin($tmp) === false, 'non-admin session file is not admin');
$sess('client-admin', time() - 90000);
$check(kloxo_pma_panel_is_admin($tmp) === false, 'stale admin session file is not admin');
$sess('client-admin', time(), '203.0.113.9');
$_SERVER['REMOTE_ADDR'] = '198.51.100.7';
$check(kloxo_pma_panel_is_admin($tmp) === false, 'admin session from another IP is not admin');
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$_COOKIE['kloxo-session-id'] = '../etc/conf/pma.pass';
$check(kloxo_pma_panel_is_admin($tmp) === false, 'path-like session id is rejected');
$_COOKIE['kloxo-session-id'] = '..';
$check(kloxo_pma_panel_is_admin($tmp) === false, 'dot session id is rejected');
unset($_COOKIE['kloxo-classname'], $_COOKIE['kloxo-clientname'], $_COOKIE['kloxo-session-id'], $_SERVER['REMOTE_ADDR']);
@unlink($tmp . '/session/' . $sid);
@rmdir($tmp . '/session');
@unlink($tmp . '/etc/conf/pma.pass');
@rmdir($tmp . '/etc/conf');
@rmdir($tmp . '/etc');
@unlink($tmp . '/var/lib/kloxo/panel.sqlite');
@rmdir($tmp . '/var/lib/kloxo');
@rmdir($tmp . '/var/lib');
@rmdir($tmp . '/var');
@rmdir($tmp);

exit($fail === 0 ? 0 : 1);
