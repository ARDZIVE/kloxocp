<?php
/**
 * Add Domain form: name, owner confirmation, document root.
 * SSL, statistics, CGI and PHP are not fields on that form.
 */
declare(strict_types=1);

$pass = 0;
$fail = 0;
function ok(string $d): void { global $pass; $pass++; printf("  ok   %s\n", $d); }
function bad(string $d, string $x = ''): void
{
	global $fail;
	$fail++;
	printf("  FAIL %s\n", $d);
	if ($x !== '') {
		printf("       %s\n", $x);
	}
}

$root = dirname(__DIR__, 2) . '/kloxo';
$doc = $root . '/httpdocs';
putenv('KLOXO_ROOT=' . $root);
$_SERVER['DOCUMENT_ROOT'] = $doc;
chdir($doc);
error_reporting(E_ALL & ~E_DEPRECATED);
ini_set('display_errors', '0');

include_once $doc . '/lib/html/include.php';

$src = (string) file_get_contents($doc . '/lib/domain/domainlib.php');
$addform = '';
if (preg_match('/static function addform\(\$parent, \$class, \$typetd = null\)\s*\{(.*?)\n\tstatic function getSelectList/s', $src, $m)) {
	$addform = $m[1];
}
if ($addform !== ''
	&& str_contains($addform, "\$vlist['nname']")
	&& str_contains($addform, "\$vlist['domain_owned_flag']")
	&& str_contains($addform, "\$vlist['docroot']")
	&& !str_contains($addform, "\$vlist['ssl_flag']")
	&& !str_contains($addform, "\$vlist['awstats_flag']")
	&& !str_contains($addform, "\$vlist['cgi_flag']")
	&& !str_contains($addform, "\$vlist['php_flag']")) {
	ok('Add Domain source keeps name, owner confirm and document root');
} else {
	bad('Add Domain source keeps name, owner confirm and document root');
}

$sub = '';
if (preg_match('/class subdomain extends Domaind\s*\{.*?static function addform\(\$parent, \$class, \$typetd = null\)\s*\{(.*?)\n\tstatic function addCommand/s', $src, $m)) {
	$sub = $m[1];
}
if ($sub !== ''
	&& str_contains($sub, "\$vlist['nname']")
	&& str_contains($sub, "\$vlist['docroot']")
	&& !str_contains($sub, "\$vlist['ssl_flag']")
	&& !str_contains($sub, "\$vlist['php_flag']")) {
	ok('Add Subdomain form has no SSL or PHP switch');
} else {
	bad('Add Subdomain form has no SSL or PHP switch');
}

$login = new Client(null, 'localhost', 'admin');
$login->nname = 'admin';
$login->cttype = 'admin';
$login->syncserver = 'localhost';
$GLOBALS['login'] = $login;

$parent = new Client(null, 'localhost', 'admin');
$parent->nname = 'admin';
$parent->cttype = 'admin';
$parent->syncserver = 'localhost';
$parent->username = 'admin';
$parent->websyncserver = 'localhost';

$form = null;
$err = '';
try {
	if (method_exists($parent, 'ensureAdminResourcePriv')) {
		$parent->ensureAdminResourcePriv();
	}
	$form = domain::addform($parent, 'domain');
} catch (Throwable $e) {
	$err = $e->getMessage();
}
$vars = (is_array($form) && isset($form['variable']) && is_array($form['variable'])) ? $form['variable'] : array();
$keys = array_keys($vars);
if (is_array($form) && ($form['action'] ?? '') === 'add'
	&& isset($vars['nname'], $vars['domain_owned_flag'], $vars['docroot'])
	&& !isset($vars['ssl_flag']) && !isset($vars['awstats_flag'])
	&& !isset($vars['cgi_flag']) && !isset($vars['php_flag'])) {
	ok('domain::addform returns name, owner confirm and document root');
} else {
	bad('domain::addform returns name, owner confirm and document root',
		$err !== '' ? $err : ('keys=' . implode(',', $keys)));
}

printf("%d passed, %d failed\n", $pass, $fail);
exit($fail === 0 ? 0 : 1);
