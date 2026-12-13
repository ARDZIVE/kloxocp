<?php
/**
 * Click Install databases are normal panel databases of the site owner:
 * a `mysqldb` row under the client, the client's quota counter, MariaDB
 * statements through the panel's own Add/Delete Database path, rollback.
 * php-cli + temp panel.sqlite + injected fake MariaDB (no real MariaDB).
 */
declare(strict_types=1);

$pass = 0;
$fail = 0;
function check(string $d, bool $c, string $x = ''): void
{
	global $pass, $fail;
	if ($c) {
		$pass++;
		printf("  ok   %s\n", $d);
	} else {
		$fail++;
		printf("  FAIL %s\n", $d);
		if ($x !== '') {
			printf("       %s\n", $x);
		}
	}
}

$repo = dirname(__DIR__, 2);
$tmp = sys_get_temp_dir() . '/kloxo-appsdb-' . getmypid();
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
	check('init-panel-db seeds panel.sqlite', false, trim($out));
	echo "$pass passed, $fail failed\n";
	exit(1);
}

$pdo = new PDO('sqlite:' . $dbFile);
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$admin = $pdo->query("SELECT * FROM client WHERE nname='admin'")->fetch(PDO::FETCH_ASSOC);
foreach (array('alice', 'Bad-Name') as $n) {
	$row = $admin;
	$row['nname'] = $n;
	$row['username'] = $n;
	$row['parent_clname'] = 'client-admin';
	$row['cttype'] = 'customer';
	$cols = array_keys($row);
	$pdo->prepare(
		'INSERT INTO client (' . implode(',', array_map(static fn($c) => '"' . $c . '"', $cols)) . ') VALUES ('
		. implode(',', array_fill(0, count($cols), '?')) . ')'
	)->execute(array_values($row));
}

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
require_once $tmp . '/root/httpdocs/lib/php/kloxo_mariadb.php';

check('include.php loads KloxoAppsPanelDb', class_exists('KloxoAppsPanelDb', false));
$jobsSrc = (string) file_get_contents($repo . '/kloxo/httpdocs/lib/php/kloxo_apps_jobs.php');
check('runJob uses the panel database deps unless a test supplies createDb', str_contains($jobsSrc, 'KloxoAppsPanelDb::deps()'));
$appsSrc = (string) file_get_contents($repo . '/kloxo/httpdocs/lib/php/kloxo_apps.php');
check('install passes the site owner to createDb/dropDb', str_contains($appsSrc, "\$vars['db_pass'], \$dbOwner)") && str_contains($appsSrc, "\$vars['db_user'], \$dbOwner)"));

// ---- names -----------------------------------------------------------
[$n1, $u1, $p1] = KloxoAppsPanelDb::names('alice', 'wordpress');
check('name is client_wp_hex like the panel names databases', preg_match('/^alice_wp_[0-9a-f]{6}$/', $n1) === 1, $n1);
check('user is the first 15 characters of the name (panel rule)', $u1 === substr($n1, 0, 15), $u1);
check('password is 24 characters', strlen($p1) === 24);
[$n2] = KloxoAppsPanelDb::names('alice', 'wordpress');
check('two installs get different names', $n1 !== $n2);
[$na] = KloxoAppsPanelDb::names('admin', 'dokuwiki');
check('admin-owned site uses the admin_ prefix', preg_match('/^admin_doku_[0-9a-f]{6}$/', $na) === 1, $na);
[$nl, $ul] = KloxoAppsPanelDb::names('averyveryverylongname', 'wordpress');
check('long client names keep a 15-char client part and a valid name', preg_match('/^averyveryverylo_wp_[0-9a-f]{6}$/', $nl) === 1, $nl);
check('long client names: user is the panel default while it is free', $ul === substr($nl, 0, 15), $ul);
$thrown = null;
try {
	KloxoAppsPanelDb::names('Bad-Name', 'wordpress');
} catch (KloxoAppsException $e) {
	$thrown = $e;
}
check('an account name that cannot be a database name is refused clearly', $thrown !== null && $thrown->errorCode === 'bad_db_name');
KloxoAppsPanelDb::$usernameTaken = static fn(string $u): bool => str_starts_with($u, 'alice_wp_');
[$nt, $ut] = KloxoAppsPanelDb::names('alice', 'wordpress');
KloxoAppsPanelDb::$usernameTaken = null;
check('a taken user name is replaced by a unique one (never ALTER another database\'s user)', !str_starts_with($ut, 'alice_wp_') && preg_match('/^wp_[0-9a-f]{10}$/', $ut) === 1, $ut);

// ---- create / drop through the panel -----------------------------------
$fake = new KloxoMariadb(null);
KloxoMariadb::$injected = $fake;
$sqlOf = static fn(): string => implode("\n", array_map(static fn($r) => $r[0], $fake->log));
$rows = static fn(): array => $pdo->query('SELECT nname, parent_clname, dbname, username, dbtype, syncserver FROM mysqldb ORDER BY nname')->fetchAll(PDO::FETCH_ASSOC);
$quota = static fn(): string => (string) $pdo->query("SELECT used_q_mysqldb_num FROM client WHERE nname='alice'")->fetchColumn();

KloxoAppsPanelDb::create($n1, $u1, $p1, 'alice');
$r = $rows();
check('a mysqldb row exists under the client', count($r) === 1 && $r[0]['nname'] === $n1 && $r[0]['parent_clname'] === 'client-alice', json_encode($r));
check('row has the database name, user, type and server', $r[0]['dbname'] === $n1 && $r[0]['username'] === $u1 && $r[0]['dbtype'] === 'mysql' && $r[0]['syncserver'] === 'localhost', json_encode($r));
check('MariaDB database and user were created', str_contains($sqlOf(), 'CREATE DATABASE IF NOT EXISTS `' . $n1 . '`') && str_contains($sqlOf(), "'" . $u1 . "'@'localhost'"));
check('grants are on that database only', str_contains($sqlOf(), 'GRANT ALL PRIVILEGES ON `' . $n1 . '`.*') && !str_contains($sqlOf(), 'ON *.* TO'));
check('client database counter went up', $quota() === '1', $quota());
$stored = (string) $pdo->query("SELECT dbpassword FROM mysqldb WHERE nname='" . $n1 . "'")->fetchColumn();
check('panel stores the password so SQL Manager can sign in as the database user', $stored === $p1, 'stored=' . substr($stored, 0, 3) . '...');

// a second database with a user that differs from the first 15 characters of its name
$fake->log = array();
$nx = 'alice_wp_ffffff';
KloxoAppsPanelDb::create($nx, 'wp_0123456789ab', 'Pass12345678901234567890', 'alice');
$r2 = $pdo->query("SELECT username FROM mysqldb WHERE nname='" . $nx . "'")->fetchColumn();
check('our user name is kept when it differs from the panel default', $r2 === 'wp_0123456789ab', (string) $r2);
check('both databases are listed and counted', count($rows()) === 2 && $quota() === '2', $quota());

KloxoAppsPanelDb::drop($nx, 'wp_0123456789ab', 'alice');
check('drop removes the row, the counter goes back', count($rows()) === 1 && $quota() === '1', $quota() . ' ' . json_encode($rows()));
check('drop sent DROP DATABASE to MariaDB', str_contains($sqlOf(), 'DROP DATABASE'));
KloxoAppsPanelDb::drop($n1, $u1, 'alice');
check('dropping the other one empties the list', $rows() === [] && $quota() === '0', $quota());

// ---- failure: MariaDB refuses -> exception, nothing registered ---------
KloxoMariadb::$injected = new KloxoMariadb(new PDO('sqlite::memory:'));
$thrown = null;
try {
	KloxoAppsPanelDb::create('alice_wp_aaaaaa', 'alice_wp_aaaaaa', 'Pass12345678901234567890', 'alice');
} catch (Throwable $e) {
	$thrown = $e;
}
check('a MariaDB failure is raised, not swallowed', $thrown !== null);
KloxoMariadb::$injected = $fake;
try {
	KloxoAppsPanelDb::drop('alice_wp_aaaaaa', 'alice_wp_aaaaaa', 'alice');
} catch (Throwable $e) {
	// a rollback of something that never existed may complain; the check below is the point
}
check('after the rollback no row is left', $rows() === [], json_encode($rows()));
check('after the rollback the counter is not stuck above zero', $quota() === '0', $quota());

// ---- admin-owned site, unknown owner -----------------------------------
KloxoAppsPanelDb::create($na, substr($na, 0, 15), 'Pass12345678901234567890', 'admin');
$ra = $pdo->query("SELECT parent_clname, username FROM mysqldb WHERE nname='" . $na . "'")->fetch(PDO::FETCH_ASSOC);
check('admin-owned site database is registered under admin', is_array($ra) && $ra['parent_clname'] === 'client-admin' && $ra['username'] === substr($na, 0, 15), json_encode($ra));
KloxoAppsPanelDb::drop($na, '', 'admin');
check('admin database is dropped too', $rows() === []);
$thrown = null;
try {
	KloxoAppsPanelDb::create('nobody_wp_000000', 'nobody_wp_0000', 'Pass12345678901234567890', 'nobody');
} catch (KloxoAppsException $e) {
	$thrown = $e;
}
check('an owner that is not a panel account is refused', $thrown !== null && $thrown->errorCode === 'bad_target');

exec('rm -rf ' . escapeshellarg($tmp));
echo "$pass passed, $fail failed\n";
exit($fail > 0 ? 1 : 0);
