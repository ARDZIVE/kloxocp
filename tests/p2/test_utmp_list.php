<?php
/**
 * Login History (utmp) must not print schema-dummy or unfinished session rows
 * as empty checkbox lines, and the pager must not invent a second page when
 * the count is an exact multiple of the page size.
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
$utmp = (string) file_get_contents($doc . '/lib/html/utmplib.php');
$html = (string) file_get_contents($doc . '/theme/htmllib.php');
$lxclass = (string) file_get_contents($doc . '/lib/php/lxclass.php');
$lib = (string) file_get_contents($doc . '/lib/html/lib.php');
$lxlib = (string) file_get_contents($doc . '/lib/php/lxlib.php');

if (str_contains($utmp, 'function listAliveRule')
	&& str_contains($utmp, "parent_clname', '!=', \"''\")")
	&& !str_contains($utmp, 'return "__v_table"')) {
	ok('utmp list rule drops dummy and empty parent_clname (no whole-table __v_table)');
} else {
	bad('utmp list rule drops dummy and empty parent_clname');
}

if (str_contains($utmp, "nname === '__dummy__dummy__'")
	&& str_contains($utmp, 'function isDisplay')) {
	ok('utmp isDisplay hides dummy and empty-name rows');
} else {
	bad('utmp isDisplay hides dummy and empty-name rows');
}

if (str_contains($lib, "trim((string) (\$ses->parent_clname ?? '')) === ''")) {
	ok('addToUtmp does not write a history row without a parent name');
} else {
	bad('addToUtmp does not write a history row without a parent name');
}

if (str_contains($html, "kloxo_list_total_pages")
	&& str_contains($lxlib, 'function kloxo_list_total_pages')) {
	ok('list pager uses kloxo_list_total_pages');
} else {
	bad('list pager uses kloxo_list_total_pages');
}

if (str_contains($html, "\$obj->nname ?? '') === '__dummy__dummy__'")
	&& str_contains($html, "strtolower((string) \$class) === 'utmp'")) {
	ok('list printer skips dummy and empty utmp rows');
} else {
	bad('list printer skips dummy and empty utmp rows');
}

if (str_contains($lxclass, "nname != '__dummy__dummy__'")
	&& str_contains($lxclass, "(string) \$row['nname'] === '__dummy__dummy__'")) {
	ok('virtual list count and setListFromArray skip the schema dummy row');
} else {
	bad('virtual list count and setListFromArray skip the schema dummy row');
}

putenv('KLOXO_ROOT=' . $root);
$_SERVER['DOCUMENT_ROOT'] = $doc;
chdir($doc);
error_reporting(E_ALL & ~E_DEPRECATED);
ini_set('display_errors', '0');
include_once $doc . '/lib/html/include.php';

if (function_exists('kloxo_list_total_pages')
	&& kloxo_list_total_pages(20, 20) === 1
	&& kloxo_list_total_pages(21, 20) === 2
	&& kloxo_list_total_pages(40, 20) === 2
	&& kloxo_list_total_pages(0, 20) === 1
	&& kloxo_list_total_pages(13, 20) === 1) {
	ok('kloxo_list_total_pages is exact on multiples (20 of 20 is one page)');
} else {
	$got = function_exists('kloxo_list_total_pages')
		? json_encode(array(
			kloxo_list_total_pages(20, 20),
			kloxo_list_total_pages(21, 20),
			kloxo_list_total_pages(40, 20),
		))
		: 'missing';
	bad('kloxo_list_total_pages is exact on multiples (20 of 20 is one page)', $got);
}

$rule = Utmp::listAliveRule();
$query = '';
if (is_array($rule)) {
	foreach ($rule as &$k) {
		if (is_array($k)) {
			$k = implode(' ', $k);
		}
	}
	unset($k);
	$query = 'where (' . implode(' ', $rule) . ')';
}

if ($query === "where (nname != '__dummy__dummy__' AND parent_clname != '')") {
	ok('listAliveRule becomes the same WHERE getDefaultQuery would use');
} else {
	bad('listAliveRule becomes the same WHERE getDefaultQuery would use', $query);
}

if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
	printf("  skip pdo_sqlite not available\n");
} else {
	$pdo = new PDO('sqlite::memory:');
	$pdo->exec('create table utmp (nname text, parent_clname text, ip_address text, logintime text)');
	$pdo->exec("insert into utmp values ('__dummy__dummy__','','','')");
	$pdo->exec("insert into utmp values ('empty1','','','')");
	$pdo->exec("insert into utmp values ('empty2','','46.1.2.3','')");
	$pdo->exec("insert into utmp values ('real1','client-admin','1.2.3.4','1700000000')");
	$pdo->exec("insert into utmp values ('real2','client-admin','5.6.7.8','1700000001')");
	$names = $pdo->query('select nname from utmp ' . $query . ' order by nname')
		->fetchAll(PDO::FETCH_COLUMN);
	if ($names === array('real1', 'real2')) {
		ok('dummy and blank parent_clname rows are not listed');
	} else {
		bad('dummy and blank parent_clname rows are not listed', json_encode($names));
	}
	$count = (int) $pdo->query('select count(*) from utmp ' . $query)->fetchColumn();
	if ($count === 2) {
		ok('count matches the listed history rows (no phantom page)');
	} else {
		bad('count matches the listed history rows (no phantom page)', (string) $count);
	}

	$u = new Utmp(null, null, 'empty1');
	$u->nname = 'empty1';
	$u->parent_clname = '';
	$d = new Utmp(null, null, '__dummy__dummy__');
	$d->nname = '__dummy__dummy__';
	$d->parent_clname = 'client-admin';
	$r = new Utmp(null, null, 'real1');
	$r->nname = 'real1';
	$r->parent_clname = 'client-admin';
	if ($u->isDisplay() === false && $d->isDisplay() === false && $r->isDisplay() === true) {
		ok('isDisplay keeps only a real history row');
	} else {
		bad('isDisplay keeps only a real history row');
	}
}

printf("\n%d passed, %d failed\n", $pass, $fail);
exit($fail > 0 ? 1 : 0);
