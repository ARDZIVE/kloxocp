<?php
/**
 * KloxoFtpTest against a fake FTP server on 127.0.0.1 (tests/p2/fake-ftp-server.php): success, every
 * failure type, input checks, the private-address policy. No real FTP server, no TLS (the ftps path
 * and the live panel button are NOT covered here).
 */
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/kloxo/httpdocs/lib/php/kloxo_ftptest.php';

$pass = 0;
$fail = 0;
function check(bool $c, string $d, string $x = ''): void
{
	global $pass, $fail;
	if ($c) { $pass++; printf("  ok   %s\n", $d); } else { $fail++; printf("  FAIL %s%s\n", $d, $x !== '' ? "\n       $x" : ''); }
}

if (!function_exists('ftp_connect')) {
	echo "  skip php ftp extension not available\n";
	exit(0);
}

function freePort(): int
{
	$s = stream_socket_server('tcp://127.0.0.1:0');
	$n = (int) substr(strrchr((string) stream_socket_get_name($s, false), ':'), 1);
	fclose($s);

	return $n;
}

$procs = array();
function startServer(string $mode): int
{
	global $procs;
	$port = freePort();
	$p = proc_open(array(PHP_BINARY, __DIR__ . '/fake-ftp-server.php', (string) $port, $mode),
		array(1 => array('pipe', 'w'), 2 => array('pipe', 'w')), $pipes);
	fgets($pipes[1]); // READY
	$procs[] = $p;

	return $port;
}

$T = static function (int $port, array $over = array(), bool $priv = true): array {
	return KloxoFtpTest::run($over + array('server' => "127.0.0.1:$port", 'username' => 'good', 'password' => 'secret'), $priv);
};

// --- parseServer
$p = KloxoFtpTest::parseServer('ftp.example.com');
check($p === array('scheme' => 'ftp', 'host' => 'ftp.example.com', 'port' => 21), 'plain host defaults to ftp:// port 21');
$p = KloxoFtpTest::parseServer('ftps://backup.example.com:2121');
check(($p['scheme'] ?? '') === 'ftps' && ($p['port'] ?? 0) === 2121, 'ftps:// with a port');
foreach (array('' => 'empty', 'ftp://u:p@h.example.com' => 'credentials in the address', 'sftp://h.example.com' => 'unsupported scheme',
	'ftp://h.example.com/folder' => 'folder in the address', "h.example.com\r\nQUIT" => 'control characters', 'ftp://h.example.com:99999' => 'port out of range',
	'bad host name' => 'spaces', 'ftp://-bad-.example.com' => 'host starting with a dash') as $in => $why) {
	$r = KloxoFtpTest::parseServer((string) $in);
	check(isset($r['error']) && $r['type'] === 'invalid_server', "rejected: $why");
}

// --- policy: non-admin may not test private/local addresses
foreach (array('127.0.0.1', '10.0.0.5', '192.168.1.10', '172.16.0.1', '169.254.169.254', '0.0.0.0', '2130706433') as $ip) {
	$r = KloxoFtpTest::run(array('server' => $ip, 'username' => 'u', 'password' => 'p'), false);
	check(!$r['ok'] && $r['type'] === 'blocked_host', "non-admin blocked for $ip", json_encode($r));
}
$r = KloxoFtpTest::run(array('server' => 'nonexistent-host.invalid', 'username' => 'u', 'password' => 'p'), false);
check(!$r['ok'] && $r['type'] === 'dns', 'unknown host name -> dns', json_encode($r));

// --- input checks
$r = KloxoFtpTest::run(array('server' => '127.0.0.1:1', 'username' => '', 'password' => 'p'), true);
check($r['type'] === 'invalid_input', 'empty user name -> invalid_input');
$r = KloxoFtpTest::run(array('server' => '127.0.0.1:1', 'username' => 'u', 'password' => "pa\r\nDELE x"), true);
check($r['type'] === 'invalid_input', 'password with CR/LF -> invalid_input (no FTP command injection)');
$r = KloxoFtpTest::run(array('server' => '127.0.0.1:1', 'username' => 'u', 'password' => 'p', 'directory' => "/a\r\nb"), true);
check($r['type'] === 'invalid_input', 'directory with CR/LF -> invalid_input');

// --- connect failures
$closed = freePort();
$r = $T($closed);
check(!$r['ok'] && $r['type'] === 'connect_refused', 'closed port -> connect_refused', json_encode($r));
$r = KloxoFtpTest::run(array('server' => '192.0.2.1', 'username' => 'u', 'password' => 'p', 'timeout' => 2), true);
check(!$r['ok'] && in_array($r['type'], array('connect_timeout', 'network_unreachable', 'connect_failed', 'connect_refused'), true), 'unroutable address fails at connect (' . $r['type'] . ')');
$np = startServer('nonftp');
$r = $T($np);
check(!$r['ok'] && $r['type'] === 'connect_failed', 'SSH banner instead of FTP -> connect_failed', json_encode($r));

// --- working server
$port = startServer('ok');
$r = $T($port);
check($r['ok'] && $r['level'] === 'success' && $r['type'] === 'ok', 'good login at the root: success', json_encode($r));
check(str_contains($r['message'], 'logged in as good') && str_contains($r['message'], "127.0.0.1:$port"), 'success message names the user and host:port');
check(count(array_filter($r['notes'], static fn($n) => str_contains($n, 'plain FTP'))) === 1, 'plain FTP note about the unencrypted password');
$r = $T($port, array('directory' => '/backups', 'write' => true));
check($r['ok'] && $r['level'] === 'success' && str_contains($r['message'], 'Write test passed') && str_contains($r['message'], "'/backups' is present"), 'directory + write test pass', json_encode($r));
check(!str_contains(json_encode($r), 'secret'), 'the password is not in the result');
$r = $T($port, array('password' => 'wrong'));
check(!$r['ok'] && $r['type'] === 'login_failed' && str_contains($r['message'], 'Login incorrect'), 'wrong password -> login_failed with the server text', json_encode($r));
$r = $T($port, array('directory' => '/nope'));
check($r['ok'] && $r['level'] === 'warning' && $r['type'] === 'ok_directory_missing', 'missing directory -> warning, not an error (backups create it)', json_encode($r));
$r = $T($port, array('directory' => '/noaccess'));
check(!$r['ok'] && $r['type'] === 'directory_denied', 'directory without permission -> directory_denied', json_encode($r));
$r = $T($port, array('directory' => '/nolist'));
check(!$r['ok'] && $r['type'] === 'listing_failed' && str_contains($r['message'], 'passive'), 'login ok but data connection fails -> listing_failed (passive hint)', json_encode($r));
$r = $T($port, array('directory' => '/ro'));
check($r['ok'] && $r['type'] === 'ok', 'read-only folder passes without the write test');
$r = $T($port, array('directory' => '/ro', 'write' => true));
check(!$r['ok'] && $r['type'] === 'write_denied', 'read-only folder with the write test -> write_denied', json_encode($r));

// --- server behaviours
$tp = startServer('tlsreq');
$r = $T($tp);
check(!$r['ok'] && $r['type'] === 'tls_required' && str_contains($r['message'], 'ftps://'), 'server demands encryption -> tls_required (suggests ftps://)', json_encode($r));
$bp = startServer('busy');
$r = $T($bp);
check(!$r['ok'] && $r['type'] === 'server_busy', 'too many connections -> server_busy', json_encode($r));
$dp = startServer('nodelete');
$r = $T($dp, array('directory' => '/backups', 'write' => true));
check($r['ok'] && count(array_filter($r['notes'], static fn($n) => str_contains($n, 'could not be deleted'))) === 1, 'test file that cannot be deleted is reported in notes', json_encode($r));

// ftps:// against a server without AUTH TLS (the fake answers 502)
$r = $T($port, array('server' => "ftps://127.0.0.1:$port"));
check(!$r['ok'] && $r['type'] === 'tls_failed' && str_contains($r['message'], 'ftp://'), 'ftps:// to a server without TLS -> tls_failed', json_encode($r));
$c = KloxoFtpTest::classifyLogin('Login incorrect.', true);
check($c['type'] === 'login_failed', 'a wrong password over TLS is still login_failed');

// --- messages are safe to print
check(!str_contains(KloxoFtpTest::clean('ftp_login(): Login incorrect.'), 'ftp_login'), 'PHP function prefix is stripped from server text');
check(KloxoFtpTest::clean("a\r\nb\x00c") === 'a b c' && strlen(KloxoFtpTest::clean(str_repeat('x', 999), 50)) <= 52, 'clean() is one line and bounded');

// --- wiring (source checks)
$root = dirname(__DIR__, 2) . '/kloxo/httpdocs';
$ep = (string) file_get_contents("$root/theme/lbin/ftp-test.php");
check(str_contains($ep, "'POST'") && str_contains($ep, 'isCSRFTokenMatch()') && str_contains($ep, 'no-store'), 'endpoint: POST only, CSRF token, no-store');
check(str_contains($ep, 'isAdmin') && str_contains($ep, 'KloxoFtpTest::run($in, $isAdmin)'), 'endpoint: private addresses only for the admin');
check(!preg_match('/log_log\([^;]*password/i', $ep), 'endpoint: the password is not logged');
$js = (string) file_get_contents("$root/theme/js/kloxo-ftptest.js");
check(!str_contains($js, 'innerHTML') && str_contains($js, 'textContent'), 'JS: result text goes in with textContent, not innerHTML');
check(str_contains((string) file_get_contents("$root/theme/htmllib.php"), 'kloxo-ftptest.js'), 'kloxo-ftptest.js is included on every page');
check(str_contains((string) file_get_contents("$root/lib/html/include.php"), 'kloxo_ftptest.php'), 'KloxoFtpTest is loaded by include.php');

foreach ($procs as $pr) {
	proc_terminate($pr);
	proc_close($pr);
}
echo "$pass passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
