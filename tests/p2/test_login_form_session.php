<?php
/**
 * A sign-in form left open must not end on the bare token-mismatch page.
 * php-cli only. Does not start Hiawatha.
 */
declare(strict_types=1);

$pass = 0;
$fail = 0;
function ok(string $d): void { global $pass; $pass++; printf("  ok   %s\n", $d); }
function bad(string $d, string $x = ''): void { global $fail; $fail++; printf("  FAIL %s\n", $d); if ($x !== '') { printf("       %s\n", $x); } }
function check(bool $c, string $d, string $x = ''): void { $c ? ok($d) : bad($d, $x); }

$root = dirname(__DIR__, 2) . '/kloxo';
$doc = $root . '/httpdocs';
$read = static fn(string $p): string => is_file($p) ? (string) file_get_contents($p) : '';

require $doc . '/lib/php/kloxo_login_session.php';

$tok = bin2hex(random_bytes(16));
check(kloxo_login_token_shape_ok($tok), 'a fresh login token is 32 hex characters');
check(!kloxo_login_token_shape_ok('') && !kloxo_login_token_shape_ok('abc')
	&& !kloxo_login_token_match($tok, '') && !kloxo_login_token_match('', $tok)
	&& kloxo_login_token_match($tok, $tok) && !kloxo_login_token_match($tok, bin2hex(random_bytes(16))),
	'login token match requires the same 32 hex characters');

$idx = $read($doc . '/lib/php/index.php');
check(str_contains($idx, 'kloxo_login_token_match')
	&& str_contains($idx, 'login_form_expired')
	&& !str_contains($idx, 'token_not_match')
	&& !str_contains($idx, 'session_destroy')
	&& !str_contains($idx, '***'),
	'a stale login token returns the sign-in card');

$inc = $read($doc . '/login/inc.php');
check(str_contains($inc, 'kloxo_login_token_ensure')
	&& str_contains($inc, 'login-note')
	&& str_contains($inc, 'print_message')
	&& !str_contains($inc, "\$_SESSION['frm_token'] = bin2hex"),
	'the sign-in card keeps one token and shows the message');

$js = $read($doc . '/theme/js/login.js');
check(str_contains($js, '/login/keep.php') && str_contains($js, 'login_form_expired'),
	'the open sign-in form refreshes its session');

$keep = $read($doc . '/login/keep.php');
check(str_contains($keep, 'kloxo_login_token_present') && !str_contains($keep, 'frm_token'),
	'the keep-alive answer does not include the token');

$mes = $read($doc . '/lang/en-us/messagelib.php');
check(str_contains($mes, 'This sign-in page was open too long. Please sign in again.')
	&& str_contains($mes, 'Your session ended. Please sign in again.')
	&& str_contains($mes, 'The username or password is incorrect.')
	&& !str_contains($mes, 'Login token mismatch')
	&& !str_contains($mes, "Session timeout."),
	'login and session messages use the current wording');

$fpm = $read($root . '/init/kloxo-php-fpm.conf');
check(str_contains($fpm, 'session.gc_maxlifetime] = 43200')
	&& str_contains($fpm, 'session.cookie_httponly'),
	'panel PHP keeps the login session for 12 hours');

$lib = $read($doc . '/lib/php/lxlib.php');
check(!str_contains($lib, 'Session error! Login again.'),
	'session name mismatch no longer prints the old line');

$tmp = sys_get_temp_dir() . '/kloxo-login-form-' . getmypid();
@mkdir($tmp, 0700, true);
$runner = $tmp . '/run.php';
file_put_contents($runner, <<<'PHP'
<?php
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$_SERVER['REQUEST_URI'] = '/login/?frm_emessage=login_form_expired';
$_SERVER['PHP_SELF'] = '/login/index.php';
$_SERVER['REQUEST_METHOD'] = 'GET';
$_GET['frm_emessage'] = 'login_form_expired';
$_REQUEST['frm_emessage'] = 'login_form_expired';
chdir($argv[1] . '/login');
include $argv[1] . '/login/index.php';
PHP);
$cmd = [PHP_BINARY, $runner, $doc];
$p = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, ['KLOXO_VAR_LIB' => $tmp, 'PATH' => (string) getenv('PATH')]);
$html = '';
$err = '';
if (is_resource($p)) {
	$html = (string) stream_get_contents($pipes[1]);
	$err = (string) stream_get_contents($pipes[2]);
	proc_close($p);
}
check(str_contains($html, 'This sign-in page was open too long. Please sign in again.')
	&& str_contains($html, 'class="login-note"')
	&& str_contains($html, 'name="loginform"')
	&& !str_contains($html, '***'),
	'the expired sign-in message is on the login card',
	$err !== '' ? $err : substr($html, 0, 240));
@unlink($runner);
@rmdir($tmp);

echo "$pass passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
