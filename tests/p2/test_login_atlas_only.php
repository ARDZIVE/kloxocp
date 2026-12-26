<?php
/**
 * The panel sign-in page is the Atlas login only: no legacy login skin is loaded,
 * no legacy template can overwrite login/{index,inc,inc2}.php (setDefaultPages and
 * pscript/restart used to copy file/pages/default_index.php + login_inc.php over
 * them, which put the old login form back), and the rendered page has one form.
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

$index = $read($doc . '/login/index.php');
$inc = $read($doc . '/login/inc.php');
$inc2 = $read($doc . '/login/inc2.php');

// --- source: the login pages themselves
check(str_contains($index, 'body class="atlas atlas-login"')
	&& str_contains($index, '/theme/fonts/panel-fonts.css')
	&& str_contains($index, '/theme/css/atlas.css') && str_contains($index, '/theme/css/atlas-login.css')
	&& str_contains($index, '/theme/js/atlas.js'), 'login/index.php is the Atlas card page');
check(!str_contains($index, '<style') && !str_contains($index, 'background-image')
	&& !str_contains($index, 'norandomimage') && !str_contains($index, 'theme/background'),
	'login/index.php has no legacy inline skin or random background');
check(!str_contains($inc2, 'admin_login.css') && !str_contains($inc2, 'common.css')
	&& !preg_match('~<link[^>]+rel=["\']stylesheet~i', $inc2), 'login/inc2.php loads no legacy stylesheet');
check(!is_file($doc . '/theme/css/admin_login.css'), 'legacy admin_login.css is deleted');
check(!str_contains($inc, '<style') && !str_contains($inc, 'rel="stylesheet"'), 'login/inc.php carries no stylesheet');

// --- source: nothing can overwrite the login files from a legacy template
check(!is_file($root . '/file/pages/login_inc.php') && !is_file($root . '/file/pages/login_inc2.php'),
	'legacy file/pages login templates are deleted');

$lib = $read($doc . '/lib/html/lib.php');
$a = strpos($lib, 'function setDefaultPages');
$b = $a === false ? false : strpos($lib, "\nfunction ", $a + 10);
$body = ($a === false || $b === false) ? '' : substr($lib, $a, $b - $a);
check($body !== '' && !preg_match('~lxfile_cp\([^;]*login/(index|inc|inc2)\.php~', $body)
	&& !preg_match('~login_inc2?\.php~', $body), 'setDefaultPages does not copy over login/*.php');
check($body !== '' && str_contains($body, '"default_index.php"'), 'setDefaultPages still builds the default/cp/webmail/disable pages');

$restart = $read($root . '/pscript/restart');
check($restart !== '' && !preg_match('~^\s*cp\s[^\n]*(login_inc|default_index|/login)~m', $restart)
	&& !str_contains($restart, 'login_inc'), 'pscript/restart does not copy over login/*.php');

// --- source: no first-party code writes into httpdocs/login/{index,inc,inc2}.php
$rii = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
$writers = [];
foreach ($rii as $f) {
	/** @var SplFileInfo $f */
	$path = $f->getPathname();
	if (!$f->isFile() || str_contains($path, '/thirdparty/') || str_contains($path, '/.git/')
		|| preg_match('~\.(zip|png|gif|jpg|svg|ico|woff2?|ttf|eot|gz|swf)$~i', $path)) {
		continue;
	}
	$t = (string) file_get_contents($path);
	if (preg_match('~(lxfile_cp|\bcp\s+-?\w*\s*)[^\n;]*login/(index|inc|inc2)\.php~', $t)) {
		$writers[] = substr($path, strlen($root) + 1);
	}
}
check($writers === [], 'nothing copies a template over login/{index,inc,inc2}.php', implode(', ', $writers));

// --- only one first-party login form exists
$forms = [];
foreach ($rii as $f) {
	$path = $f->getPathname();
	if (!$f->isFile() || !str_ends_with($path, '.php') || str_contains($path, '/thirdparty/')
		|| str_contains($path, '/tests/')) {
		continue;
	}
	if (str_contains((string) file_get_contents($path), 'name="frm_clientname"')) {
		$forms[] = substr($path, strlen($root) + 1);
	}
}
sort($forms);
$known = ['httpdocs/lib/demologins.php', 'httpdocs/lib/ticket/tickethistorylib.php', 'httpdocs/login/inc.php'];
check($forms === array_values(array_intersect($known, $forms)) && in_array('httpdocs/login/inc.php', $forms, true),
	'login/inc.php is the only sign-in form markup', implode(', ', $forms));

// --- render the real page in a child process: sign-in and forgot-password
$tmp = sys_get_temp_dir() . '/kloxo-login-atlas-' . getmypid();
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
$render = static function (string $forgot) use ($doc, $runner, $tmp): string {
	$cmd = [PHP_BINARY, $runner, $doc, $forgot];
	$p = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, ['KLOXO_VAR_LIB' => $tmp, 'PATH' => (string) getenv('PATH')]);
	if (!is_resource($p)) {
		return '';
	}
	$out = (string) stream_get_contents($pipes[1]);
	stream_get_contents($pipes[2]);
	proc_close($p);
	return $out;
};

foreach (['0' => 'sign-in', '1' => 'forgot-password'] as $flag => $label) {
	$flag = (string) $flag;
	$html = $render($flag);
	check($html !== '' && str_contains($html, 'class="atlas atlas-login"'), "$label page renders with the Atlas body class");
	check(substr_count($html, '<form') === ($flag === '0' ? 2 : 1)
		&& substr_count($html, 'name="frm_password"') === ($flag === '0' ? 1 : 0),
		"$label page has one visible form" . ($flag === '0' ? ' (+ the hidden forgot-password poster)' : ''),
		'forms=' . substr_count($html, '<form'));
	check(!preg_match('~common\.css|admin_login\.css|<style~i', $html), "$label page loads no legacy skin and has no inline style");
	check(substr_count($html, 'atlas-login.css') === 1 && substr_count($html, '/theme/css/atlas.css') === 1,
		"$label page loads each Atlas stylesheet once");
	preg_match_all('~(?:href|src)="(/theme/[^"]+\.(?:css|js))(\?[^"]*)?"~', $html, $m, PREG_SET_ORDER);
	$unver = array_filter($m, static fn(array $x): bool => !isset($x[2]) || !preg_match('~^\?v=\d{6,}$~', $x[2]));
	check($m !== [] && $unver === [], "$label page versions every theme css/js with the file mtime (no stale cached Atlas CSS)",
		implode(', ', array_map(static fn(array $x): string => $x[1], $unver)));
	if ($flag === '0') {
		check(str_contains($html, 'name="loginform"') && !str_contains($html, 'name="sendmail"'), 'sign-in page shows the login form, not the forgot form');
	} else {
		check(str_contains($html, 'name="sendmail"') && !str_contains($html, 'name="loginform"'), 'forgot page shows the forgot form, not the login form');
		check(str_contains($html, '>Email</div>') && !str_contains($html, 'Email Id')
			&& str_contains($html, 'username and email to get password'),
			'forgot page labels the field Email');
	}
}
@unlink($runner);
@rmdir($tmp);

echo "$pass passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
