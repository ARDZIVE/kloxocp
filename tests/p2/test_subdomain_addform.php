<?php
declare(strict_types=1);

/**
 * Subdomain addform under a domain must not leave an empty parent select.
 * php-cli only; no live panel.
 */

$root = dirname(__DIR__, 2);
$src = (string) file_get_contents($root . '/kloxo/httpdocs/lib/domain/domainlib.php');
$fail = 0;
$ok = 0;

function check(bool $cond, string $msg): void
{
	global $fail, $ok;
	if ($cond) {
		echo "  ok   $msg\n";
		$ok++;
	} else {
		echo "  FAIL $msg\n";
		$fail++;
	}
}

echo "== subdomain addform parent under domain\n";
check(str_contains($src, 'parentIsDomain'), 'addform detects domain parent');
check(str_contains($src, "posttext' => '.' . \$parent->nname"),
	'under domain uses static .parent posttext');
check(str_contains($src, "getList('domain') on it (empty)"),
	'comment explains empty select poison');

echo "\n== new subdomain is found after the add (toast with empty list)\n";
$lx = (string) file_get_contents($root . '/kloxo/httpdocs/lib/php/lxlib.php');
$core = (string) file_get_contents($root . '/kloxo/httpdocs/theme/coredisplaylib.php');
foreach (array('kloxo_subdomain_parent_name', 'kloxo_added_domain_name') as $fn) {
	if (preg_match('/^function ' . $fn . '\(.*?^}\n/ms', $lx, $m) === 1) {
		eval($m[0]);
	}
}
check(function_exists('kloxo_added_domain_name'), 'helpers extracted from lxlib.php');
if (function_exists('kloxo_added_domain_name')) {
	class FakeDom
	{
		public $nname = 'Mesrob.com';
		function getClass() { return 'domain'; }
	}
	class FakeClient
	{
		public $nname = 'mesrob';
		function getClass() { return 'client'; }
	}
	check(kloxo_added_domain_name('subdomain', array('nname' => 'Blog', 'subdomain_parent' => 'mesrob.com'), new FakeClient()) === 'blog.mesrob.com',
		'client page: first label + selected parent');
	check(kloxo_added_domain_name('subdomain', array('nname' => 'blog'), new FakeDom()) === 'blog.mesrob.com',
		'domain page: parent comes from the domain, nothing is posted');
	check(kloxo_added_domain_name('subdomain', array('nname' => 'blog.mesrob.com', 'subdomain_parent' => 'mesrob.com'), new FakeClient()) === 'blog.mesrob.com',
		'already full name is not doubled');
	check(kloxo_added_domain_name('domain', array('nname' => 'Example.com'), new FakeClient()) === 'example.com',
		'a domain keeps its own name');
	check(kloxo_subdomain_parent_name(array(), new FakeClient()) === '', 'no parent anywhere gives empty');
}
check(str_contains($core, "kloxo_added_domain_name('subdomain'"), 'Add Subdomain passes the full name to kloxo_finish_domain_add');
check(str_contains($src, 'kloxo_subdomain_parent_name($param, $parent)'), 'Domaind::add uses the same parent rule');

printf("\n%d passed, %d failed\n", $ok, $fail);
exit($fail > 0 ? 1 : 0);
