<?php
/**
 * Login Options is decided by the admin only: no menu entry or Home tile for
 * other accounts, the form/update refuse a non-admin, and the panel-wide
 * Disable IP Check is not offered on a client's form. Source checks.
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
check(preg_match_all('/if \(\$login->isAdmin\(\)\) \{\s*\?>\s*&#x00bb;&nbsp;(?:<a href="[^"]*login_options|<\?=kloxo_menu_title\("a=updateform&sa=login_options)/s', $menu) === 2,
	'both menu entries (own page, per-client two-link) sit inside an isAdmin() check');
check(substr_count($menu, 'frm_subaction=login_options') === 3, 'every Login Options menu link names its subaction');

foreach (['lib/client/clientbaselib.php', 'lib/client/clientlib.php', 'lib/domain/domainlib.php'] as $f) {
	$src = (string) file_get_contents($root . '/' . $f);
	check(strpos($src, 'if ($this->isLogin() && $login->isAdmin()) {') !== false
		&& !preg_match('/if \(\$this->isLogin\(\)\) \{\s*\$alist\[\'__v_dialog_login\'\]/', $src), "$f: Login Options tile only for the admin");
}

$app = (string) file_get_contents($root . '/lib/client/appearancelib.php');
check(substr_count($app, 'Login Options is only available to the administrator.') === 2, 'form and update refuse a non-admin');
check(strpos($app, '$login->isAdmin() && $this->getParentO()->isLogin()') !== false, 'Disable IP Check only on the admin\'s own form');
check(strpos($app, "isset(\$param['specialplay_b-disableipcheck'])") !== false, 'update leaves the panel-wide flag alone when the field is absent');
exit($fail === 0 ? 0 : 1);
