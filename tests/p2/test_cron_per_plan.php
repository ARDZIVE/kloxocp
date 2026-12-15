<?php
declare(strict_types=1);

/**
 * Cron Tasks are a Resource Plan option (cron_manage_flag, "Enable Cron Tasks"), not a global flag file:
 * Cron::cronAllowed(), the client Home/menu gate, and the one-time upgrade in init-panel-db.
 * php-cli only; fake objects, in-memory SQLite, temp directory.
 */

$root = dirname(__DIR__, 2);
$h = $root . '/kloxo/httpdocs/';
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

function method_src(string $src, string $re): string
{
	if (preg_match($re, $src, $m) !== 1) {
		return '';
	}

	return $m[0];
}

$cron = (string) file_get_contents($h . 'driver/pserver/cronlib.php');
$cl = (string) file_get_contents($h . 'lib/client/clientlib.php');
$ipdb = (string) file_get_contents($root . '/kloxo/bin/install/init-panel-db');
$desc = (string) file_get_contents($h . 'lang/en-us/desclib.php');
$menu = (string) file_get_contents($h . 'theme/skin/simplicity/default/menu.php');

echo "== no flag file gate left\n";
check(!str_contains($cron, 'enablecronforall'), 'cronlib no longer reads the flag file');
check(!str_contains($cl, 'enablecronforall'), 'clientlib no longer reads the flag file');
check(substr_count($cron, 'self::cronAllowed()') === 3, 'list, addform and updateform all use cronAllowed()');
check(str_contains($cl, "checkButton('cron_manage_flag')"), 'client Home uses the plan option');
check(str_contains($desc, '"allow_scheduler_management"] = array("Enable Cron Tasks")'), 'plan option is labelled Enable Cron Tasks');

echo "== General Settings is gone\n";
check(!str_contains($menu, 'generalsetting'), 'no General Settings menu link');
check(!str_contains($cl, 'generalsetting'), 'no General Settings tile or tab in clientlib');
check(!str_contains((string) file_get_contents($h . 'lib/client/clientbaselib.php'), 'generalsetting'), 'no tile in clientbaselib');
check(!str_contains((string) file_get_contents($h . 'theme/coredisplaylib.php'), 'generalPropertyTabs'), 'no forced General tabs');

echo "== Cron::cronAllowed()\n";
class Priv
{
	public function __construct(private bool $on) {}

	public function isOn($k)
	{
		return $k === 'cron_manage_flag' && $this->on;
	}
}
class Acct
{
	public $priv = null;

	public function __construct(public string $nname, private bool $admin = false) {}

	public function isAdmin()
	{
		return $this->admin;
	}
}
eval('final class KCron { ' . method_src($cron, '/\t\/\*\*\n\t \* Cron Tasks are available.*?\n\t\}\n/s') . ' }');
$a = new Acct('admin', true);
$on = new Acct('bob');
$on->priv = new Priv(true);
$off = new Acct('carol');
$off->priv = new Priv(false);
$none = new Acct('dave');
check(KCron::cronAllowed($a) === true, 'admin is always allowed');
check(KCron::cronAllowed($on) === true, 'client with Enable Cron Tasks on is allowed');
check(KCron::cronAllowed($off) === false, 'client with it off is refused');
check(KCron::cronAllowed($none) === false, 'account without priv is refused');
$login = $off;
check(KCron::cronAllowed() === false, 'defaults to the logged-in account');
$login = $on;
check(KCron::cronAllowed() === true, 'defaults to the logged-in account (on)');
$login = null;
check(KCron::cronAllowed() === false, 'no login is refused');

echo "== upgrade migration\n";
class IpdbException extends RuntimeException
{
}
eval('final class KMig { public string $root = ""; ' . str_replace('private function', 'public function', method_src($ipdb, '/    private function migrateCronForAllToPlans\(PDO \$pdo\): void\n    \{.*?\n    \}\n/s')) . ' }');

function make_db(): PDO
{
	$pdo = new PDO('sqlite::memory:');
	$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
	$pdo->exec('CREATE TABLE resourceplan (nname TEXT, ser_priv TEXT)');
	$pdo->exec('CREATE TABLE client (nname TEXT, priv_q_cron_manage_flag TEXT)');
	$blob = base64_encode('O:4:"priv":2:{s:16:"cron_manage_flag";s:2:"on";s:15:"cron_minute_flag";s:2:"on";}');
	$pdo->prepare('INSERT INTO resourceplan VALUES (?, ?)')->execute(['plan1', $blob]);
	$pdo->exec("INSERT INTO client VALUES ('admin','on'), ('bob','on'), ('carol','off')");

	return $pdo;
}
function plan_flag(PDO $pdo): string
{
	$raw = base64_decode((string) $pdo->query("SELECT ser_priv FROM resourceplan WHERE nname='plan1'")->fetchColumn(), true);

	return str_contains((string) $raw, 's:16:"cron_manage_flag";s:3:"off";') ? 'off' : 'on';
}
$tmp = sys_get_temp_dir() . '/kcron-' . getmypid();
@mkdir($tmp . '/etc/flag', 0755, true);
$m = new KMig();
$m->root = $tmp;

// Flag file present (cron was on for everyone): nothing is switched off.
file_put_contents($tmp . '/etc/flag/enablecronforall.flg', '');
$pdo = make_db();
$m->migrateCronForAllToPlans($pdo);
check(plan_flag($pdo) === 'on', 'flag present: plan keeps cron on');
check($pdo->query("SELECT priv_q_cron_manage_flag FROM client WHERE nname='bob'")->fetchColumn() === 'on', 'flag present: client keeps cron on');
check(!is_file($tmp . '/etc/flag/enablecronforall.flg') && is_file($tmp . '/etc/flag/cron-per-plan.done'), 'flag file removed, marker written');

// Flag file absent (cron was off for clients): plans and clients are switched off, admin untouched.
@unlink($tmp . '/etc/flag/cron-per-plan.done');
$pdo = make_db();
$m->migrateCronForAllToPlans($pdo);
check(plan_flag($pdo) === 'off', 'flag absent: plan cron switched off');
check($pdo->query("SELECT priv_q_cron_manage_flag FROM client WHERE nname='bob'")->fetchColumn() === 'off', 'flag absent: client switched off');
check($pdo->query("SELECT priv_q_cron_manage_flag FROM client WHERE nname='admin'")->fetchColumn() === 'on', 'admin row untouched');
check(str_contains((string) base64_decode((string) $pdo->query('SELECT ser_priv FROM resourceplan')->fetchColumn()), 's:15:"cron_minute_flag";s:2:"on";'), 'other plan options untouched');

// Second run (marker present): nothing changes, even if the admin turned the plan on again.
$pdo = make_db();
$m->migrateCronForAllToPlans($pdo);
check(plan_flag($pdo) === 'on', 'runs once: marker stops a second pass');

@unlink($tmp . '/etc/flag/cron-per-plan.done');
@rmdir($tmp . '/etc/flag');
@rmdir($tmp . '/etc');
@rmdir($tmp);

echo "\n$ok passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
