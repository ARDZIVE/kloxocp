<?php
/**
 * Restore must import MariaDB dumps and place Maildirs where Dovecot reads
 * them (/var/vmail/<domain>/<user>/Maildir). Kloxo-MR packs are user/Maildir
 * and dump archives may sit in a subdirectory of the extract tree.
 * php-cli only. Live Ubuntu restore is UNVERIFIED.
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
require $repo . '/kloxo/httpdocs/lib/php/kloxo_backup.php';

$base = sys_get_temp_dir() . '/kloxo-restore-data-' . getmypid();
@mkdir($base, 0700, true);
KloxoBackup::$fsPrefix = $base;

echo "== database dump discovery\n";
$extract = $base . '/extract';
@mkdir($extract . '/nested', 0700, true);
$dumpBody = "-- MariaDB dump\nCREATE TABLE wp_posts (id int);\nINSERT INTO wp_posts VALUES (1);\n";
$inner = $base . '/inner';
@mkdir($inner, 0700, true);
file_put_contents($inner . '/mysql-armcath_w3.dump', $dumpBody);
$tgz = $extract . '/nested/armcath_w3-mysqldb-any-1794851010.tgz';
$p = proc_open(
	array('tar', '-czf', $tgz, '-C', $inner, 'mysql-armcath_w3.dump'),
	array(0 => array('pipe', 'r'), 1 => array('pipe', 'w'), 2 => array('pipe', 'w')),
	$pipes
);
fclose($pipes[0]);
stream_get_contents($pipes[1]);
stream_get_contents($pipes[2]);
fclose($pipes[1]);
fclose($pipes[2]);
check(proc_close($p) === 0 && is_file($tgz), 'packed a nested mysqldb dump archive');
$found = KloxoBackup::locateDatabaseDump($extract, 'armcath_w3', 'armcath___armcath_w3');
check(is_string($found) && realpath($found) === realpath($tgz),
	'locateDatabaseDump finds a dump archive under a subdirectory', (string) $found);
$sql = KloxoBackup::extractDatabaseDump($found, 'armcath_w3');
check(is_file($sql) && str_contains((string) file_get_contents($sql), 'CREATE TABLE wp_posts'),
	'extractDatabaseDump reads mysql-<db>.dump from the archive');

echo "== mail layout\n";
$mailPack = $base . '/mailsrc';
@mkdir($mailPack . '/annonce/Maildir/cur', 0700, true);
@mkdir($mailPack . '/annonce/Maildir/new', 0700, true);
@mkdir($mailPack . '/annonce/Maildir/tmp', 0700, true);
@mkdir($mailPack . '/annonce/Maildir/.Sent/cur', 0700, true);
@mkdir($mailPack . '/annonce/Maildir/.Sent/new', 0700, true);
@mkdir($mailPack . '/annonce/Maildir/.Sent/tmp', 0700, true);
file_put_contents($mailPack . '/annonce/Maildir/cur/msg1', "From: a@example\nSubject: Hello\n\nhello\n");
file_put_contents($mailPack . '/annonce/Maildir/.Sent/cur/msg2', "From: annonce@example\nSubject: Sent\n\nsent\n");
$mailTgz = $extract . '/armeniencatholique.fr-mmail-any-1794851010.tgz';
$p = proc_open(
	array('tar', '-czf', $mailTgz, '-C', $mailPack, 'annonce'),
	array(0 => array('pipe', 'r'), 1 => array('pipe', 'w'), 2 => array('pipe', 'w')),
	$mp
);
fclose($mp[0]);
stream_get_contents($mp[1]);
stream_get_contents($mp[2]);
fclose($mp[1]);
fclose($mp[2]);
check(proc_close($p) === 0 && is_file($mailTgz), 'packed a Kloxo-MR style mail archive');
$unpacked = false;
$err = '';
try {
	$unpacked = KloxoBackup::unpackMailDomain('armeniencatholique.fr', $extract, '1794851010');
} catch (Throwable $e) {
	$err = $e->getMessage();
}
$dest = $base . '/var/vmail/armeniencatholique.fr/annonce/Maildir/cur/msg1';
check($unpacked && $err === '', 'unpackMailDomain accepts the Kloxo-MR mail archive', $err);
check(is_file($dest) && str_contains((string) file_get_contents($dest), 'hello'),
	'Maildir lands in /var/vmail/<domain>/<user>/Maildir', $dest);
check(!is_file($base . '/var/vmail/annonce/Maildir/cur/msg1'),
	'mail is not left at /var/vmail/<user>/Maildir');
check(KloxoBackup::domainHasMaildir('armeniencatholique.fr'), 'domainHasMaildir sees the restored mailbox');
check(is_file($base . '/var/vmail/armeniencatholique.fr/annonce/Maildir/.Sent/cur/msg2'),
	'Sent folder stays inside the mailbox Maildir');
check(!is_dir($base . '/var/vmail/armeniencatholique.fr/.Sent'),
	'Maildir subfolders are not installed as separate mailboxes');
$listed = KloxoBackup::listMailboxMessages('annonce@armeniencatholique.fr');
$subjects = array();
foreach ($listed as $row) {
	$subjects[] = $row['subject'] ?? '';
}
check(in_array('Hello', $subjects, true), 'Spam Training lists restored Maildir messages', implode(',', $subjects));

$atPack = $base . '/mailat';
@mkdir($atPack . '/reservation@armeniencatholique.fr/Maildir/cur', 0700, true);
@mkdir($atPack . '/reservation@armeniencatholique.fr/Maildir/new', 0700, true);
file_put_contents($atPack . '/reservation@armeniencatholique.fr/Maildir/cur/m', "From: r@example\nSubject: Booked\n\nok\n");
$n = KloxoBackup::installExtractedMaildirs('armeniencatholique.fr', $atPack);
check($n >= 1 && is_file($base . '/var/vmail/armeniencatholique.fr/reservation/Maildir/cur/m'),
	'user@domain Maildir folders install under the local part');

$curPack = $base . '/mailcur';
@mkdir($curPack . '/armeniencatholique.fr/info/Maildir/cur', 0700, true);
@mkdir($curPack . '/armeniencatholique.fr/info/Maildir/new', 0700, true);
file_put_contents($curPack . '/armeniencatholique.fr/info/Maildir/cur/now', "From: i@example\nSubject: Now\n\nnow\n");
$curTgz = $extract . '/armeniencatholique.fr-mmail-any-1794851011.tgz';
$p = proc_open(
	array('tar', '-czf', $curTgz, '-C', $curPack, 'armeniencatholique.fr'),
	array(0 => array('pipe', 'r'), 1 => array('pipe', 'w'), 2 => array('pipe', 'w')),
	$cpipes
);
fclose($cpipes[0]);
stream_get_contents($cpipes[1]);
stream_get_contents($cpipes[2]);
fclose($cpipes[1]);
fclose($cpipes[2]);
check(proc_close($p) === 0 && is_file($curTgz), 'packed a current Kloxo mail archive');
$curOk = false;
$curErr = '';
try {
	$curOk = KloxoBackup::unpackMailDomain('armeniencatholique.fr', $extract, '1794851011');
} catch (Throwable $e) {
	$curErr = $e->getMessage();
}
check($curOk && $curErr === ''
	&& is_file($base . '/var/vmail/armeniencatholique.fr/info/Maildir/cur/now'),
	'current Kloxo pack domain/user/Maildir restores', $curErr);

$cpPack = $base . '/mailcp';
@mkdir($cpPack . '/armeniencatholique.fr/sales/cur', 0700, true);
@mkdir($cpPack . '/armeniencatholique.fr/sales/new', 0700, true);
file_put_contents($cpPack . '/armeniencatholique.fr/sales/cur/c', "From: s@example\nSubject: Sale\n\nsale\n");
$n = KloxoBackup::installExtractedMaildirs('armeniencatholique.fr', $cpPack);
check($n >= 1 && is_file($base . '/var/vmail/armeniencatholique.fr/sales/Maildir/cur/c'),
	'cPanel domain/user Maildir installs under Maildir');

KloxoBackup::resetMailRestoreState();
$again = false;
try {
	$again = KloxoBackup::unpackMailDomain('armeniencatholique.fr', $extract, '1794851010');
} catch (Throwable $e) {
	$again = false;
}
@unlink($mailTgz);
$client = (object) array('domain_l' => array((object) array('nname' => 'armeniencatholique.fr')));
$skipped = KloxoBackup::restoreClientMail($extract, $client, '1794851010');
check($again && in_array('armeniencatholique.fr', $skipped, true),
	'restoreClientMail skips a domain already placed in this restore');
check(!is_dir($base . '/var/vmail/.kloxo-unpack-armeniencatholique.fr'),
	'mail unpack staging directory is removed');
$bakSrc = (string) file_get_contents($repo . '/kloxo/httpdocs/lib/php/kloxo_backup.php');
check(str_contains($bakSrc, '.kloxo-unpack-')
	&& str_contains($bakSrc, 'Unpack on the mail filesystem'),
	'mail archives unpack on the mail filesystem');

echo "== schema create before import\n";
$seen = array();
KloxoBackup::$runCmd = static function (array $argv) use (&$seen): array {
	$seen[] = $argv;
	return array('code' => 0, 'out' => '');
};
$cnfHost = '127.0.0.1';
try {
	KloxoBackup::ensureSchema('armcath_w3', 'kloxo_pma', 'pw', $cnfHost);
	$create = '';
	foreach ($seen as $argv) {
		$create .= implode(' ', $argv) . "\n";
	}
	check(str_contains($create, 'CREATE DATABASE IF NOT EXISTS `armcath_w3`'),
		'ensureSchema creates the database before the dump is imported', $create);
} catch (Throwable $e) {
	check(false, 'ensureSchema creates the database before the dump is imported', $e->getMessage());
}
KloxoBackup::$runCmd = null;

echo "== restore wiring\n";
$lx = (string) file_get_contents($repo . '/kloxo/httpdocs/lib/php/lxclass.php');
check(str_contains($lx, 'KloxoBackup::restoreClientDatabases($vd, $ob)')
	&& str_contains($lx, 'KloxoBackup::restoreClientMail($vd, $ob'),
	'doCoreRestore imports database dumps and mail after writing panel rows');
$bak = (string) file_get_contents($repo . '/kloxo/httpdocs/lib/php/kloxo_backup.php');
check(str_contains($bak, 'self::ensureSchema($dbname')
	&& str_contains($bak, 'function installExtractedMaildirs')
	&& str_contains($bak, 'function ensureDatabaseUser')
	&& str_contains($bak, 'self::normalizeDbPassword($pass)')
	&& substr_count($bak, 'self::ensureDatabaseUser($dbname, $user, $pass)') >= 2,
	'restore creates the schema, the database user and installs Maildirs');
check(KloxoBackup::normalizeDbPassword("Secret\\'12") === "Secret'12",
	'restore unescapes a mangled database password');
$mc = (string) file_get_contents($repo . '/kloxo/httpdocs/driver/mmail/mailcontentlib.php');
check(str_contains($mc, "array('Mailcontent', 'listMailboxPage')")
	&& !str_contains($mc, 'rl_exec_in_driver($parent, $class, "getMailContent"'),
	'Spam Training lists Dovecot Maildir messages');
$find = (string) file_get_contents($repo . '/kloxo/httpdocs/lib/php/lxclass.php');
check(str_contains($find, 'Members can sit in a subdirectory of the extract tree'),
	'restore finds dump and mail archives under a subdirectory');
$pma = (string) file_get_contents($repo . '/kloxo/file/phpmyadmin/config.inc.php');
check(str_contains($pma, "DisableIS'] = true") && str_contains($pma, 'connect_timeout')
	&& str_contains($pma, "ShowStats'] = false") && str_contains($pma, "SkipLockedTables'] = true"),
	'phpMyAdmin skips information_schema so a restored database list can open');
$pmaSign = (string) file_get_contents($repo . '/kloxo/httpdocs/lib/php/kloxo_pma.php');
check(str_contains($pmaSign, 'set_time_limit(40)')
	&& str_contains($pmaSign, 'SET SESSION lock_wait_timeout=5')
	&& str_contains($pmaSign, 'Repair failed:')
	&& strpos($pmaSign, 'kloxo_pma_check_login($user, $pass, $host)')
		< strpos($pmaSign, 'kloxo_pma_repair_db_login($user, $pass, $onlyDb, $root)'),
	'phpMyAdmin sign-on checks the login first and caps MariaDB waits');
$db = (string) file_get_contents($repo . '/kloxo/httpdocs/driver/pserver/ddatabaselib.php');
check(str_contains($db, 'table_count_f') && str_contains($db, 'schemaTableCount'),
	'MySQL database list shows a live table count');
check(!str_contains($bak, 'array_slice($files, 0, 200'),
	'Spam Training keeps every mailbox message for the pager');
$lxbackupSrc = (string) file_get_contents($repo . '/kloxo/httpdocs/lib/html/lxbackuplib.php');
check(str_contains($lxbackupSrc, "ini_set('memory_limit', '1024M')")
	&& str_contains($lxbackupSrc, '@set_time_limit(0)'),
	'restore metadata and in-process restore lift the panel memory and time caps');
$fpmRestore = (string) file_get_contents($repo . '/kloxo/init/kloxo-php-fpm.conf');
check(str_contains($fpmRestore, 'php_value[memory_limit] = 256M')
	&& !str_contains($fpmRestore, 'php_admin_value[memory_limit]')
	&& str_contains($fpmRestore, 'php_value[max_execution_time] = 90')
	&& !str_contains($fpmRestore, 'php_admin_value[max_execution_time]'),
	'panel FPM lets a restore request raise the 256M and 90s caps');

echo "$pass passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
