<?php
/**
 * Client restore must write domains, subdomains and mail accounts into
 * panel.sqlite. Covers a Kloxo-MR-style tree whose __list_list / __object_list
 * were not serialized, and the confirm-tree default of restoring every object.
 * php-cli + temp panel.sqlite. Live Ubuntu restore is UNVERIFIED.
 */
declare(strict_types=1);

$pass = 0;
$fail = 0;
function check(bool $cond, string $d, string $x = ''): void
{
	global $pass, $fail;
	if ($cond) {
		$pass++;
		printf("  ok   %s\n", $d);
		return;
	}
	$fail++;
	printf("  FAIL %s\n", $d);
	if ($x !== '') {
		printf("       %s\n", $x);
	}
}

$repo = dirname(__DIR__, 2);
$tmp = sys_get_temp_dir() . '/kloxo-restore-persist-' . getmypid();
@mkdir($tmp . '/varlib', 0700, true);
@mkdir($tmp . '/root/etc', 0700, true);
@mkdir($tmp . '/root/log', 0700, true);
symlink($repo . '/kloxo/file', $tmp . '/root/file');
symlink($repo . '/kloxo/bin', $tmp . '/root/bin');
symlink($repo . '/kloxo/httpdocs', $tmp . '/root/httpdocs');

$desc = array(0 => array('pipe', 'r'), 1 => array('pipe', 'w'), 2 => array('pipe', 'w'));
$p = proc_open(
	array(PHP_BINARY, $repo . '/kloxo/bin/install/init-panel-db', '--root=' . $tmp . '/root', '--sqlite-only', '--data-dir=' . $tmp . '/varlib'),
	$desc,
	$pipes,
	null,
	array('KLOXO_VAR_LIB' => $tmp . '/varlib')
);
fclose($pipes[0]);
$out = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
fclose($pipes[1]);
fclose($pipes[2]);
$rc = proc_close($p);
$dbFile = $tmp . '/varlib/panel.sqlite';
if ($rc !== 0 || !is_file($dbFile)) {
	check(false, 'init-panel-db seeds panel.sqlite', trim($out));
	echo "$pass passed, $fail failed\n";
	exit(1);
}
check(true, 'init-panel-db seeds panel.sqlite');

putenv('KLOXO_ROOT=' . $tmp . '/root');
putenv('KLOXO_VAR_LIB=' . $tmp . '/varlib');
$_SERVER['DOCUMENT_ROOT'] = $tmp . '/root/httpdocs';
$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$_SERVER['SCRIPT_NAME'] = '/display.php';
$_SERVER['SERVER_NAME'] = 'localhost';
chdir($tmp . '/root/httpdocs');
error_reporting(E_ALL & ~E_DEPRECATED);
ini_set('display_errors', '0');
include_once $tmp . '/root/httpdocs/lib/html/include.php';
initProgram('admin');

global $gbl;
$gbl->__var_list_flag = false;
$gbl->__restore_flag = true;

$pdo = new PDO('sqlite:' . $dbFile);
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$admin = $pdo->query("SELECT * FROM client WHERE nname='admin'")->fetch(PDO::FETCH_ASSOC);
$row = $admin;
$row['nname'] = 'armcath';
$row['username'] = 'armcath';
$row['parent_clname'] = 'client-admin';
$row['cttype'] = 'customer';
$cols = array_keys($row);
$pdo->prepare(
	'INSERT INTO client (' . implode(',', array_map(static fn($c) => '"' . $c . '"', $cols)) . ') VALUES ('
	. implode(',', array_fill(0, count($cols), '?')) . ')'
)->execute(array_values($row));

function restore_build_client(bool $registerLists): object
{
	$c = new client(null, 'localhost', 'armcath');
	$c->get();
	$c->syncserver = 'localhost';
	$c->parent_clname = 'client-admin';

	$dom = new domain(null, 'localhost', 'armcath.example');
	$dom->nname = 'armcath.example';
	$dom->parent_clname = 'client-armcath';
	$dom->syncserver = 'localhost';
	$dom->dtype = 'domain';
	$dom->dbaction = 'clean';
	$dom->__parent_o = $c;

	$sub = new domain(null, 'localhost', 'blog.armcath.example');
	$sub->nname = 'blog.armcath.example';
	$sub->parent_clname = 'client-armcath';
	$sub->syncserver = 'localhost';
	$sub->dtype = 'subdomain';
	$sub->dbaction = 'clean';
	$sub->__parent_o = $c;

	$mmail = new mmail(null, 'localhost', 'armcath.example');
	$mmail->nname = 'armcath.example';
	$mmail->parent_clname = 'domain-armcath.example';
	$mmail->syncserver = 'localhost';
	$mmail->dbaction = 'clean';
	$mmail->__parent_o = $dom;

	$mbox = new mailaccount(null, 'localhost', 'info@armcath.example');
	$mbox->nname = 'info@armcath.example';
	$mbox->parent_clname = 'mmail-armcath.example';
	$mbox->syncserver = 'localhost';
	$mbox->dbaction = 'clean';
	$mbox->__parent_o = $mmail;

	$mmail->mailaccount_l = array('info@armcath.example' => $mbox);
	$dom->mmail_o = $mmail;
	$c->domain_l = array(
		'armcath.example' => $dom,
		'blog.armcath.example' => $sub,
	);

	if ($registerLists) {
		$c->__list_list = array('domain');
		$dom->__object_list = array('mmail');
		$mmail->__list_list = array('mailaccount');
	} else {
		$c->__list_list = null;
		$dom->__object_list = null;
		$mmail->__list_list = null;
	}

	return unserialize(serialize($c));
}

function restore_wipe(PDO $pdo): void
{
	$pdo->exec('DELETE FROM mailaccount');
	$pdo->exec('DELETE FROM mmail');
	$pdo->exec('DELETE FROM domain');
	try {
		$pdo->exec('DELETE FROM web');
	} catch (Throwable $e) {
	}
}

function restore_names(PDO $pdo, string $table): array
{
	return $pdo->query('SELECT nname FROM ' . $table . ' ORDER BY nname')->fetchAll(PDO::FETCH_COLUMN);
}

function restore_apply(object $ob, $accounts): array
{
	global $gbl;
	$gbl->__var_list_flag = false;
	$gbl->__restore_flag = true;
	$ob->checkForConsistency(null, $accounts, true);
	$ob->prepareBackupRestoreTree();
	$expect = $ob->collectBackupRestoreExpect();
	$ob->was();
	$missing = $ob->missingBackupRestoreRows($expect);
	return array($expect, $missing);
}

echo "== unregistered bookkeeping, restore all\n";
$a = restore_build_client(false);
check($a->__list_list === null || $a->__list_list === array(),
	'unserialized client starts with empty __list_list');
check(isset($a->domain_l['armcath.example']) && isset($a->domain_l['blog.armcath.example']),
	'unserialized client still carries domain_l');
$err = '';
try {
	list($expect, $missing) = restore_apply($a, array('all'));
} catch (Throwable $e) {
	$err = $e->getMessage();
	$expect = array();
	$missing = array('threw');
}
check($err === '', 'restore all writes without throwing', $err);
check($missing === array(), 'selected domain and mail rows exist after restore', implode(',', $missing));
$domains = restore_names($pdo, 'domain');
$mail = restore_names($pdo, 'mailaccount');
$mmail = restore_names($pdo, 'mmail');
check(in_array('armcath.example', $domains, true), 'main domain row is written', json_encode($domains));
check(in_array('blog.armcath.example', $domains, true), 'subdomain row is written', json_encode($domains));
check(in_array('armcath.example', $mmail, true), 'mmail row is written', json_encode($mmail));
check(in_array('info@armcath.example', $mail, true), 'mail account row is written', json_encode($mail));

echo "== client-only selection leaves domains unrestored\n";
restore_wipe($pdo);
$c = restore_build_client(true);
$err = '';
try {
	restore_apply($c, array('client-armcath'));
} catch (Throwable $e) {
	$err = $e->getMessage();
}
check($err === '', 'client-only restore does not throw', $err);
check(restore_names($pdo, 'domain') === array(), 'client-only selection does not write domains');
check(restore_names($pdo, 'mailaccount') === array(), 'client-only selection does not write mail accounts');

echo "== source invariants\n";
$lx = (string) file_get_contents($repo . '/kloxo/httpdocs/lib/php/lxclass.php');
check(str_contains($lx, 'function registerBackupChildren')
	&& str_contains($lx, 'function prepareBackupRestoreTree')
	&& str_contains($lx, 'function missingBackupRestoreRows'),
	'restore tree helpers exist');
check(str_contains($lx, '$ob->prepareBackupRestoreTree()')
	&& str_contains($lx, 'missingBackupRestoreRows($expect)'),
	'doCoreRestore registers children and checks the written rows');
check(str_contains($lx, 'if (!empty($gbl->__restore_flag))')
	&& str_contains($lx, 'throw $e;'),
	'restore rethrows a child write failure');
check(str_contains($lx, '!empty($gbl->__restore_flag)')
	&& str_contains($lx, 'applyAfterRestore rebuilds web, DNS and mail'),
	'restore skips per-object backend sync');
$addTree = '';
if (preg_match('/function addToTree\(.*?^[\t ]*function /sm', $lx, $mAt) === 1) {
	$addTree = $mAt[0];
}
check($addTree !== ''
	&& str_contains($addTree, "if (!empty(\$this->__var_checked))")
	&& str_contains($addTree, "\$checked = 'checked'"),
	'restore confirm checks every consistency-marked object');

echo "$pass passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
