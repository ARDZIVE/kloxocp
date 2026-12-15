<?php
/**
 * Login Options is panel-wide and admin-only: one form on the admin's own page,
 * no menu entry/tile for other accounts, no per-client form, and the session
 * timeout the admin saves applies to every account (kloxo_session_timeout).
 */
declare(strict_types=1);

$root = dirname(__DIR__, 2) . '/kloxo/httpdocs';
$fail = 0;
function check(bool $c, string $d): void
{
	global $fail;
	printf("  %s %s\n", $c ? 'ok  ' : 'FAIL', $d);
	if (!$c) {
		$fail++;
	}
}

$menu = (string) file_get_contents($root . '/theme/skin/simplicity/default/menu.php');
check(preg_match_all('/if \(\$login->isAdmin\(\)\) \{\s*\?>\s*&#x00bb;&nbsp;<a href="[^"]*frm_subaction=login_options&frm_o_o\[0\]\[class\]=sp_specialplay"/s', $menu) === 2,
	'both menu entries are one plain link inside an isAdmin() check');
check(strpos($menu, 'frm_o_o[1][class]=sp_specialplay') === false, 'no per-client Login Options link');

foreach (['lib/client/clientbaselib.php', 'lib/client/clientlib.php', 'lib/domain/domainlib.php'] as $f) {
	$src = (string) file_get_contents($root . '/' . $f);
	check(strpos($src, 'if ($this->isLogin() && $login->isAdmin()) {') !== false
		&& !preg_match('/if \(\$this->isLogin\(\)\) \{\s*\$alist\[\'__v_dialog_login\'\]/', $src), "$f: Login Options tile only for the admin");
}

$app = (string) file_get_contents($root . '/lib/client/appearancelib.php');
check(strpos($app, 'Login Options is only available to the administrator.') !== false, 'non-admin refused');
check(strpos($app, 'if (!$this->getParentO()->isLogin()) {') !== false, 'no Login Options form on a client\'s page');
check(strpos($app, '$gen->session_timeout = $timeout;') !== false, 'update stores the timeout panel-wide (general)');

$lx = (string) file_get_contents($root . '/lib/php/lxlib.php');
check(substr_count($lx, 'kloxo_session_timeout(') === 4, 'session code (expiry, request, login) uses the panel-wide timeout');

// kloxo_session_timeout() against fake objects.
preg_match('/function kloxo_session_timeout\(.*?\n\}\n/s', $lx, $m);
check(isset($m[0]), 'helper found');
eval('?><?php ' . $m[0]);

class FakeGen { public $session_timeout; }
class FakeGeneral { public $generalmisc_b; }
class FakeAcct
{
	public $general;
	public $own = 0;
	public function __construct(public bool $admin) {}
	public function getObject($n) { return $this->general; }
	public function isAdmin() { return $this->admin; }
	public function getSpecialObject($n) { return (object) ['ssession_timeout' => $this->own]; }
}
$mk = static function ($value, bool $admin, $own = 0): FakeAcct {
	$g = new FakeGeneral();
	$g->generalmisc_b = new FakeGen();
	$g->generalmisc_b->session_timeout = $value;
	$a = new FakeAcct($admin);
	$a->general = $g;
	$a->own = $own;
	return $a;
};

$login = $mk(7777, true);
check(kloxo_session_timeout($mk(1, false)) === 7777, 'a client gets the admin\'s value (its own is ignored)');
$login = $mk(50, true);
check(kloxo_session_timeout($mk(1, false)) === 100, 'floor of 100');
$login = $mk('', true, 9000);
check(kloxo_session_timeout($login) === 9000, 'unset: the admin\'s own stored value');
check(kloxo_session_timeout($mk('', false, 9000)) === 18000, 'unset: a client gets the default 18000');
$login = null;
check(kloxo_session_timeout($mk(4000, false)) === 4000, 'at login ($login not set) the account\'s general object is used');
exit($fail === 0 ? 0 : 1);
