<?php
/**
 * Missing admin email: the notice belongs on the admin dashboard only.
 * Login and Forgot Password stay clear of it. Forgot Password labels Email.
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

$inc = $read($doc . '/login/inc.php');
$lib = $read($doc . '/lib/html/lib.php');
$disp = $read($doc . '/theme/coredisplaylib.php');
$loginCss = $read($doc . '/theme/css/atlas-login.css');
$css = $read($doc . '/theme/css/atlas.css');

check(!str_contains($inc, 'kloxo_print_admin_email_notice')
	&& !str_contains($inc, 'login-admin-email')
	&& !str_contains($inc, 'Set the admin email address'),
	'login and forgot-password pages do not print the admin email notice');
check(str_contains($inc, '<div class="inputlabel">Email</div>')
	&& !str_contains($inc, 'Email Id')
	&& str_contains($inc, 'Use a valid username and email to get password.')
	&& !str_contains($inc, 'email-id'),
	'Forgot Password field and text say Email');
check(str_contains($lib, 'function kloxo_admin_email_missing')
	&& str_contains($lib, 'function kloxo_admin_email_notice_on_dashboard')
	&& str_contains($lib, 'function kloxo_print_admin_email_notice')
	&& str_contains($lib, 'a forgotten admin password cannot be reset')
	&& !str_contains($lib, 'login-admin-email'),
	'notice helper is dashboard-only and explains password reset');
check(str_contains($disp, 'kloxo_admin_email_notice_on_dashboard($login, $ghtml)')
	&& str_contains($disp, 'kloxo_print_admin_email_notice()'),
	'admin dashboard prints the notice with a Set email address link');
check(!str_contains($loginCss, 'login-admin-email')
	&& str_contains($css, 'body.atlas .kloxo-admin-email-need'),
	'dashboard styles cover the admin email notice');

require_once $doc . '/lib/html/lib.php';

$admin = new class {
	public function isAdmin(): bool { return true; }
};
$client = new class {
	public function isAdmin(): bool { return false; }
};
$html = new class {
	public $frm_action = 'show';
	public $frm_subaction = '';
	public $frm_o_o = null;
};

check(kloxo_admin_email_notice_on_dashboard($admin, $html), 'bare admin Home is the dashboard');
$html->frm_o_o = array(array('class' => 'client', 'nname' => 'admin'));
check(kloxo_admin_email_notice_on_dashboard($admin, $html), 'admin Home with the admin object path is the dashboard');
$html->frm_o_o = array(array('class' => 'client', 'nname' => 'bob'));
check(!kloxo_admin_email_notice_on_dashboard($admin, $html), 'a client Home is not the admin dashboard');
$html->frm_o_o = null;
$html->frm_action = 'list';
check(!kloxo_admin_email_notice_on_dashboard($admin, $html), 'a list page is not the dashboard');
$html->frm_action = 'show';
check(!kloxo_admin_email_notice_on_dashboard($client, $html), 'a client login does not get the admin dashboard notice');

$tmpDb = sys_get_temp_dir() . '/kloxo-admin-email-db-' . getmypid();
@mkdir($tmpDb, 0700, true);
require_once __DIR__ . '/kloxo_test_db.php';
$db = '';
try {
	$made = kloxo_test_make_panel_db(dirname($root), $tmpDb);
	$db = $made['sqlite'];
} catch (Throwable $e) {
	$db = '';
}
check(is_file($db), 'sandbox panel.sqlite is available for the login render', $db);

if (is_file($db)) {
	$tmp = sys_get_temp_dir() . '/kloxo-admin-email-' . getmypid();
	@mkdir($tmp, 0700, true);
	$runner = $tmp . '/run.php';
	file_put_contents($runner, <<<'PHP'
<?php
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$_SERVER['REQUEST_URI'] = '/login/';
$_SERVER['PHP_SELF'] = '/login/index.php';
$_SERVER['REQUEST_METHOD'] = $argv[2] === '1' ? 'POST' : 'GET';
if ($argv[2] === '1') { $_POST['frm_forgotpwd'] = '1'; $_REQUEST['frm_forgotpwd'] = '1'; }
chdir($argv[1] . '/login');
include $argv[1] . '/login/index.php';
PHP);
	$render = static function (string $forgot) use ($doc, $runner, $db): string {
		$varLib = dirname($db);
		$cmd = [PHP_BINARY, $runner, $doc, $forgot];
		$p = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, [
			'KLOXO_VAR_LIB' => $varLib,
			'PATH' => (string) getenv('PATH'),
		]);
		if (!is_resource($p)) {
			return '';
		}
		$out = (string) stream_get_contents($pipes[1]);
		stream_get_contents($pipes[2]);
		proc_close($p);
		return $out;
	};

	$loginHtml = $render('0');
	$forgotHtml = $render('1');
	check($loginHtml !== '' && !str_contains($loginHtml, 'Set the admin email address')
		&& !str_contains($loginHtml, 'login-admin-email'),
		'rendered login page has no admin email notice');
	check($forgotHtml !== '' && !str_contains($forgotHtml, 'Set the admin email address')
		&& str_contains($forgotHtml, '>Email</div>')
		&& !str_contains($forgotHtml, 'Email Id')
		&& str_contains($forgotHtml, 'username and email to get password'),
		'rendered Forgot Password has no notice and labels the field Email');
	@unlink($runner);
	@rmdir($tmp);
}

echo "$pass passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
