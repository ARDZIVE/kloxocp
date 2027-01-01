<?php
/**
 * All Clients (admin) must not list the admin account itself as a ghost client.
 * Source check + the rule's SQL against an in-memory SQLite table (no panel, no server).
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

$src = (string) file_get_contents(dirname(__DIR__, 2) . '/kloxo/httpdocs/lib/client/clientlib.php');
$a = strpos($src, 'class all_client extends client');
$body = $a === false ? '' : substr($src, $a);
if (str_contains($body, "return array('nname', '!=', \"'admin'\");") && !str_contains($body, 'return "__v_table";')) {
	ok('all_client list rule excludes the admin account (no whole-table __v_table)');
} else {
	bad('all_client list rule excludes the admin account');
}
if (str_contains($body, 'function descendantNames') && str_contains($body, "array('nname', 'IN'") && str_contains($body, 'only_reseller_and_admin')) {
	ok('reseller All Clients lists descendant accounts, and a customer is still refused');
} else {
	bad('reseller All Clients lists descendant accounts');
}

// same query string shape lxclass::getDefaultQuery + initListIfUndef build for an array rule
$rule = array('nname', '!=', "'admin'");
$query = 'where (' . implode(' ', $rule) . ')' . 'order by nname';
if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
	printf("  skip pdo_sqlite not available\n");
} else {
	$pdo = new PDO('sqlite::memory:');
	$pdo->exec('create table client (nname text, parent_clname text, cttype text)');
	$pdo->exec("insert into client values ('admin','','admin')");
	$only = $pdo->query('select nname from client ' . $query)->fetchAll(PDO::FETCH_COLUMN);
	$only === array() ? ok('only the admin row exists: the list is empty (count 0)') : bad('admin-only table gives an empty list', json_encode($only));
	$pdo->exec("insert into client values ('bob','client-admin','customer'), ('amy','client-admin','reseller')");
	$all = $pdo->query('select nname from client ' . $query)->fetchAll(PDO::FETCH_COLUMN);
	$all === array('amy', 'bob') ? ok('real clients are listed, ordered by name, admin left out') : bad('clients listed without admin', json_encode($all));
}

printf("\n%d passed, %d failed\n", $pass, $fail);
exit($fail > 0 ? 1 : 0);
