<?php
/**
 * Clients / All Clients list sort on SQLite.
 * Sorting by Clients, Plan, Domains, Traffic or Parent must not empty the list.
 */
declare(strict_types=1);

$pass = 0;
$fail = 0;
function ok(string $d): void
{
	global $pass;
	$pass++;
	printf("  ok   %s\n", $d);
}
function bad(string $d, string $x = ''): void
{
	global $fail;
	$fail++;
	printf("  FAIL %s\n", $d);
	if ($x !== '') {
		printf("       %s\n", $x);
	}
}

$root = dirname(__DIR__, 2);
$lx = (string) file_get_contents($root . '/kloxo/httpdocs/lib/php/lxlib.php');
$class = (string) file_get_contents($root . '/kloxo/httpdocs/lib/php/lxclass.php');
if (str_contains($lx, 'function kloxo_sqlite_order_expr') && str_contains($class, 'kloxo_sqlite_order_expr($class')) {
	ok('SQLite list queries use the list-sort mapper');
} else {
	bad('SQLite list queries use the list-sort mapper');
}

if (!function_exists('kloxo_sql_ident')) {
	function kloxo_sql_ident($name): bool
	{
		return is_string($name) && preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $name) === 1;
	}
}

// Load only the mapper. lxlib.php pulls the whole panel.
$src = $lx;
$start = strpos($src, 'function kloxo_sqlite_order_expr');
$end = strpos($src, "\nfunction ", $start + 10);
if ($start === false || $end === false) {
	bad('mapper source extracted');
	printf("\n%d passed, %d failed\n", $pass, $fail);
	exit(1);
}
eval(substr($src, $start, $end - $start));

$cases = array(
	'nname' => 'nname',
	'client_num' => '(used_q_client_num + 0)',
	'maindomain_num' => '(used_q_maindomain_num + 0)',
	'traffic_usage' => '(used_q_traffic_usage + 0)',
	'resourceplan_used_f' => 'resourceplan_used',
	'parent_name_f' => 'parent_clname',
	'client_num_per_f' => '(used_q_client_num + 0)',
	'nname;drop' => 'nname',
);
foreach ($cases as $in => $want) {
	$got = kloxo_sqlite_order_expr('all_client', $in);
	$got === $want ? ok("sort {$in} -> {$want}") : bad("sort {$in}", "got {$got}");
}

if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
	printf("  skip pdo_sqlite not available\n");
} else {
	$pdo = new PDO('sqlite::memory:');
	$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
	$pdo->exec('create table client (nname text, parent_clname text, resourceplan_used text, used_q_client_num text, used_q_maindomain_num text, used_q_traffic_usage text)');
	$pdo->exec("insert into client values ('admin','','', '0', '0', '0')");
	$pdo->exec("insert into client values ('amy','client-admin','default_plan___client-admin', '2', '1', '10')");
	$pdo->exec("insert into client values ('bob','client-admin','default_plan___client-admin', '0', '3', '40')");
	$where = "where (nname != 'admin') AND nname != '__dummy__dummy__'";

	$rawFailed = false;
	try {
		$pdo->query("select nname from client {$where} order by client_num asc");
	} catch (PDOException $e) {
		$rawFailed = str_contains($e->getMessage(), 'client_num');
	}
	$rawFailed ? ok('ordering by client_num is not a real SQLite column') : bad('ordering by client_num is not a real SQLite column');

	$expr = kloxo_sqlite_order_expr('client', 'client_num');
	$rows = $pdo->query("select nname from client {$where} order by {$expr} asc")->fetchAll(PDO::FETCH_COLUMN);
	$rows === array('bob', 'amy') ? ok('Clients sort lists the reseller and the customer') : bad('Clients sort lists both clients', json_encode($rows));

	$expr = kloxo_sqlite_order_expr('client', 'resourceplan_used_f');
	$rows = $pdo->query("select nname from client {$where} order by {$expr} asc")->fetchAll(PDO::FETCH_COLUMN);
	$rows === array('amy', 'bob') ? ok('Plan sort still lists both clients') : bad('Plan sort still lists both clients', json_encode($rows));

	$expr = kloxo_sqlite_order_expr('all_client', 'parent_name_f');
	$rows = $pdo->query("select nname from client {$where} order by {$expr} asc")->fetchAll(PDO::FETCH_COLUMN);
	$rows === array('amy', 'bob') ? ok('Parent sort still lists both clients') : bad('Parent sort still lists both clients', json_encode($rows));
}

printf("\n%d passed, %d failed\n", $pass, $fail);
exit($fail > 0 ? 1 : 0);
