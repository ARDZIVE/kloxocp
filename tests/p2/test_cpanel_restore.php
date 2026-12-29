<?php
/**
 * cPanel account backup detection and conversion to a Kloxo restore pack.
 * php-cli only. A real cPanel archive and a live Ubuntu restore are UNVERIFIED.
 */
declare(strict_types=1);

$pass = 0;
$fail = 0;
function check(bool $c, string $d, string $x = ''): void
{
	global $pass, $fail;
	if ($c) {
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

function tar_create(string $tgz, string $cwd, array $names): void
{
	$argv = array_merge(array('tar', '-czf', $tgz, '-C', $cwd), $names);
	$p = proc_open($argv, array(0 => array('pipe', 'r'), 1 => array('pipe', 'w'), 2 => array('pipe', 'w')), $pipes);
	fclose($pipes[0]);
	stream_get_contents($pipes[1]);
	stream_get_contents($pipes[2]);
	fclose($pipes[1]);
	fclose($pipes[2]);
	if (proc_close($p) !== 0) {
		throw new RuntimeException('tar create failed');
	}
}

$repo = dirname(__DIR__, 2);
require $repo . '/kloxo/httpdocs/lib/php/kloxo_backup.php';
require $repo . '/kloxo/httpdocs/lib/php/kloxo_cpanel.php';

$base = sys_get_temp_dir() . '/kloxo-cpanel-' . getmypid();
@mkdir($base, 0700, true);

echo "== detect\n";
$kloxoDir = $base . '/kloxo';
@mkdir($kloxoDir, 0700, true);
file_put_contents($kloxoDir . '/kloxo.file', 'O:6:"Remote":0:{}');
$kloxoTgz = $base . '/kloxo.tgz';
tar_create($kloxoTgz, $kloxoDir, array('kloxo.file'));
check(KloxoCpanel::hasKloxoMetadata($kloxoTgz), 'a Kloxo archive is recognised by kloxo.file');
check(KloxoCpanel::prepareRestoreArchive($kloxoTgz) === $kloxoTgz,
	'a Kloxo archive is left unchanged');

$cp = $base . '/cpmove-bob';
@mkdir($cp . '/cp', 0700, true);
@mkdir($cp . '/userdata', 0700, true);
@mkdir($cp . '/homedir/public_html', 0700, true);
@mkdir($cp . '/homedir/mail/example.test/info/cur', 0700, true);
@mkdir($cp . '/homedir/mail/example.test/info/new', 0700, true);
@mkdir($cp . '/homedir/mail/example.test/info/tmp', 0700, true);
@mkdir($cp . '/homedir/etc/example.test', 0700, true);
@mkdir($cp . '/mysql', 0700, true);
file_put_contents($cp . '/cp/bob', "USER=bob\nDNS=example.test\n");
file_put_contents($cp . '/userdata/main', "example.test\n");
file_put_contents($cp . '/userdata/example.test', "documentroot: /home/bob/public_html\nservername: example.test\n");
file_put_contents($cp . '/homedir/public_html/index.html', "hello-cpanel\n");
file_put_contents($cp . '/homedir/mail/example.test/info/cur/1.msg', "Subject: hi\n\nbody\n");
file_put_contents($cp . '/homedir/etc/example.test/passwd', "info:x:0:0:::\n");
file_put_contents($cp . '/mysql/bob_wp.sql', "CREATE TABLE wp (id int);\nINSERT INTO wp VALUES (1);\n");
file_put_contents($cp . '/mysql.sql', "GRANT ALL PRIVILEGES ON `bob_wp`.* TO 'bob_wp'@'localhost' IDENTIFIED BY 'WpPass_9';\n");
$cpTgz = $base . '/cpmove-bob.tar.gz';
tar_create($cpTgz, $base, array('cpmove-bob'));

$det = KloxoCpanel::detect($cpTgz);
check(($det['format'] ?? '') === 'cpanel' && ($det['user'] ?? '') === 'bob',
	'a cpmove archive is detected as cPanel', json_encode($det));
check(!KloxoCpanel::hasKloxoMetadata($cpTgz), 'a cPanel archive has no kloxo.file');

$listed = 0;
KloxoBackup::eachArchiveMember($cpTgz, static function (array $row) use (&$listed): bool {
	$listed++;
	return true;
});
check($listed > 5, 'archive listing reads every tar member', (string) $listed);

$stopped = 0;
$stopThrew = '';
try {
	KloxoBackup::eachArchiveMember($cpTgz, static function (array $row) use (&$stopped): bool {
		$stopped++;
		return false;
	});
} catch (Throwable $e) {
	$stopThrew = $e->getMessage();
}
check($stopped === 1 && $stopThrew === '',
	'stopping the listing early still lets tar finish', $stopThrew . ' stopped=' . $stopped);

$noTmp = $base . '/no-tmp';
@mkdir($noTmp, 0700, true);
@chmod($noTmp, 0555);
$prevTmp = getenv('TMPDIR');
putenv('TMPDIR=' . $noTmp);
$noTmpListed = 0;
$noTmpErr = '';
try {
	KloxoBackup::eachArchiveMember($cpTgz, static function (array $row) use (&$noTmpListed): bool {
		$noTmpListed++;
		return true;
	});
} catch (Throwable $e) {
	$noTmpErr = $e->getMessage();
}
if (is_string($prevTmp) && $prevTmp !== '') {
	putenv('TMPDIR=' . $prevTmp);
} else {
	putenv('TMPDIR');
}
@chmod($noTmp, 0700);
check($noTmpListed > 5 && $noTmpErr === '',
	'listing does not need a writable temp directory', $noTmpErr . ' listed=' . $noTmpListed);

$badTar = $base . '/broken.tar.gz';
file_put_contents($badTar, "not a tar archive\n");
$badList = '';
try {
	KloxoBackup::eachArchiveMember($badTar, static function (array $row): bool {
		return true;
	});
} catch (Throwable $e) {
	$badList = $e->getMessage();
}
check(str_contains($badList, 'could not list broken.tar.gz'),
	'a listing failure surfaces the tar error', $badList);

$trav = KloxoCpanel::detectFromMembers(array('homedir/../../etc/passwd', 'cp/bob', 'homedir/public_html'));
check(($trav['format'] ?? '') === 'unknown' && ($trav['detail'] ?? '') === 'unsafe archive member',
	'a listing with a traversal member is refused', json_encode($trav));
$bad = KloxoCpanel::detectFromMembers(array('../etc/passwd'));
check(($bad['format'] ?? '') !== 'cpanel', 'a traversal-only listing is not treated as cPanel');

echo "== convert\n";
$out = $base . '/converted.tgz';
$inv = KloxoCpanel::convert($cpTgz, $out, null);
check(is_file($out), 'conversion writes a Kloxo archive');
$prepared = KloxoCpanel::prepareRestoreArchive($cpTgz);
$mtime = is_file($prepared) ? (int) filemtime($prepared) : 0;
$again = KloxoCpanel::prepareRestoreArchive($cpTgz);
check($prepared !== $cpTgz && $again === $prepared && $mtime > 0
	&& (int) filemtime($again) === $mtime,
	'a finished cPanel conversion is reused');
check(($inv['main'] ?? '') === 'example.test', 'inventory keeps the main domain', json_encode($inv['main'] ?? null));
check(isset($inv['mail'][0]['user']) && $inv['mail'][0]['user'] === 'info',
	'inventory lists the mailbox', json_encode($inv['mail'] ?? null));
check(isset($inv['databases'][0]['name']) && $inv['databases'][0]['name'] === 'bob_wp',
	'inventory lists the database', json_encode($inv['databases'] ?? null));
check(($inv['databases'][0]['user'] ?? '') === 'bob_wp' && ($inv['databases'][0]['password'] ?? '') === 'WpPass_9',
	'cPanel database grant is read without loading mysql.sql whole', json_encode($inv['databases'][0] ?? null));

$unpack = $base . '/unpack';
@mkdir($unpack, 0700, true);
KloxoBackup::extractArchive($out, $unpack);
check(is_file($unpack . '/cpanel-inventory.json'), 'converted pack keeps the inventory');
$homeTgz = '';
$mailTgz = '';
$dbTgz = '';
foreach ((array) scandir($unpack) as $name) {
	if (!is_string($name)) {
		continue;
	}
	if (str_contains($name, '-client-any-')) {
		$homeTgz = $unpack . '/' . $name;
	}
	if (str_starts_with($name, 'example.test-mmail-any-')) {
		$mailTgz = $unpack . '/' . $name;
	}
	if (str_starts_with($name, 'bob_wp-mysqldb-any-')) {
		$dbTgz = $unpack . '/' . $name;
	}
}
check($homeTgz !== '' && is_file($homeTgz), 'converted pack has the client home archive');
check($mailTgz !== '' && is_file($mailTgz), 'converted pack has the mail archive');
check($dbTgz !== '' && is_file($dbTgz), 'converted pack has the database archive');

$home = $base . '/home';
@mkdir($home, 0700, true);
KloxoBackup::extractArchive($homeTgz, $home);
check(is_file($home . '/example.test/index.html')
	&& str_contains((string) file_get_contents($home . '/example.test/index.html'), 'hello-cpanel'),
	'public_html is mapped onto the domain document root');

$mail = $base . '/mail';
@mkdir($mail, 0700, true);
KloxoBackup::extractArchive($mailTgz, $mail);
check(is_dir($mail . '/example.test/info/cur') || is_dir($mail . '/example.test/info/Maildir/cur'),
	'cPanel mail is packed as domain/user Maildir');
KloxoBackup::$fsPrefix = $base;
$mailPlaced = false;
$mailErr = '';
try {
	$mailPlaced = KloxoBackup::unpackMailDomain('example.test', $unpack, (string) ($inv['backupid'] ?? ''));
} catch (Throwable $e) {
	$mailErr = $e->getMessage();
}
check($mailPlaced && $mailErr === ''
	&& is_file($base . '/var/vmail/example.test/info/Maildir/cur/1.msg'),
	'converted cPanel mail restores to /var/vmail/<domain>/<user>/Maildir', $mailErr);

$db = $base . '/db';
@mkdir($db, 0700, true);
KloxoBackup::extractArchive($dbTgz, $db);
check(is_file($db . '/mysql-bob_wp.dump')
	&& str_contains((string) file_get_contents($db . '/mysql-bob_wp.dump'), 'CREATE TABLE wp'),
	'database dump is renamed to mysql-<db>.dump');

$unknown = $base . '/unknown';
@mkdir($unknown, 0700, true);
file_put_contents($unknown . '/readme.txt', "nope\n");
$unkTgz = $base . '/unknown.tgz';
tar_create($unkTgz, $unknown, array('readme.txt'));
$threw = false;
try {
	KloxoCpanel::prepareRestoreArchive($unkTgz);
} catch (Throwable $e) {
	$threw = str_contains($e->getMessage(), 'not a Kloxo or cPanel backup');
}
check($threw, 'an unknown archive is refused');

$src = (string) file_get_contents($repo . '/kloxo/httpdocs/lib/html/lxbackuplib.php');
check(str_contains($src, 'KloxoCpanel::prepareRestoreArchive'),
	'Restore metadata reads a converted cPanel archive');
$core = (string) file_get_contents($repo . '/kloxo/httpdocs/lib/php/lxclass.php');
check(str_contains($core, 'KloxoCpanel::prepareRestoreArchive'),
	'doCoreRestore converts a cPanel archive before unpack');
$cpSrc = (string) file_get_contents($repo . '/kloxo/httpdocs/lib/php/kloxo_cpanel.php');
$bakSrc = (string) file_get_contents($repo . '/kloxo/httpdocs/lib/php/kloxo_backup.php');
check(str_contains($cpSrc, 'eachArchiveMember') && str_contains($bakSrc, 'function eachArchiveMember')
	&& str_contains($bakSrc, 'function streamTarLines') && !str_contains($bakSrc, 'streamTarToFile')
	&& !str_contains($cpSrc, "file_get_contents(\$root . '/mysql.sql')")
	&& str_contains($cpSrc, 'function scratchDir') && !str_contains($cpSrc, "sys_get_temp_dir() . '/kloxo-cpanel-'"),
	'cPanel detect streams the archive listing and grant file');
$inc = (string) file_get_contents($repo . '/kloxo/httpdocs/lib/html/include.php');
check(str_contains($inc, 'kloxo_cpanel.php'), 'panel boot loads the cPanel converter');

echo "== kloxo.file\n";
$doc = $repo . '/kloxo/httpdocs';
putenv('KLOXO_ROOT=' . $repo . '/kloxo');
$tmpDb = sys_get_temp_dir() . '/kloxo-cpanel-db-' . getmypid();
@mkdir($tmpDb, 0700, true);
require_once __DIR__ . '/kloxo_test_db.php';
$haveDb = false;
try {
	$made = kloxo_test_make_panel_db($repo, $tmpDb);
	putenv('KLOXO_VAR_LIB=' . $made['data']);
	$haveDb = true;
} catch (Throwable $e) {
	$haveDb = false;
}
if (!$haveDb) {
	check(false, 'converted kloxo.file belongs to the destination client', 'could not create a temp panel database');
	check(false, 'converted kloxo.file lists the domain, database and mailbox');
} else {
$_SERVER['DOCUMENT_ROOT'] = $doc;
$cwd = getcwd();
chdir($doc);
try {
	include_once $doc . '/lib/html/include.php';
	$client = new Client(null, null, 'admin');
	$client->get();
	$metaOut = $base . '/converted-meta.tgz';
	KloxoCpanel::convert($cpTgz, $metaOut, $client);
	$metaUnpack = $base . '/meta';
	@mkdir($metaUnpack, 0700, true);
	KloxoBackup::extractArchive($metaOut, $metaUnpack);
	$raw = is_file($metaUnpack . '/kloxo.file') ? (string) file_get_contents($metaUnpack . '/kloxo.file') : '';
	$rem = $raw !== '' ? KloxoBackup::unserializeMetadata($raw) : null;
	$ob = (is_object($rem) && isset($rem->bobject)) ? $rem->bobject : null;
	$domains = array();
	$dbs = array();
	$mail = array();
	if (is_object($ob)) {
		foreach ((array) ($ob->domain_l ?? array()) as $d) {
			if (is_object($d) && isset($d->nname)) {
				$domains[] = (string) $d->nname;
			}
			if (is_object($d) && isset($d->mmail_o) && is_object($d->mmail_o)) {
				foreach ((array) ($d->mmail_o->mailaccount_l ?? array()) as $a) {
					if (is_object($a) && isset($a->nname)) {
						$mail[] = (string) $a->nname;
					}
				}
			}
		}
		foreach ((array) ($ob->mysqldb_l ?? array()) as $d) {
			if (is_object($d) && isset($d->nname)) {
				$dbs[] = (string) $d->nname;
			}
		}
	}
	check(is_object($ob) && (string) $ob->nname === 'admin',
		'converted kloxo.file belongs to the destination client');
	check(in_array('example.test', $domains, true) && in_array('bob_wp', $dbs, true)
		&& in_array('info@example.test', $mail, true),
		'converted kloxo.file lists the domain, database and mailbox',
		implode(',', $domains) . ' / ' . implode(',', $dbs) . ' / ' . implode(',', $mail));
} catch (Throwable $e) {
	check(false, 'converted kloxo.file lists the domain, database and mailbox', $e->getMessage());
}
if (isset($cwd) && is_string($cwd) && $cwd !== '') {
	chdir($cwd);
}
}

exec('rm -rf ' . escapeshellarg($base));
printf("%d passed, %d failed\n", $pass, $fail);
exit($fail === 0 ? 0 : 1);
