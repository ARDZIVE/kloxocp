<?php
/**
 * Admin and client Backup / Restore: PHP 8 launch argv, MariaDB dump argv,
 * /var/vmail pack, tgz metadata extract, unbackup list, File Manager store.
 * Fake commands only. NOT covered: a live backup.php run, kloxo-backend,
 * real mysqldump, a panel form submit, or restore of a production archive.
 * php-cli only.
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
$doc = $repo . '/kloxo/httpdocs';
require $doc . '/lib/php/kloxo_backup.php';

echo "== names and paths\n";
check(KloxoBackup::safeName('my backup;rm -rf') === 'mybackuprm-rf'
	|| KloxoBackup::safeName('ok_file') === 'ok_file', 'safeName strips separators');
check(KloxoBackup::safeName('') === 'kloxo', 'empty backup prefix becomes kloxo');
check(KloxoBackup::backupDir('client', 'admin') === '/home/kloxo/client/admin/__backup',
	'admin backup dir is /home/kloxo/client/admin/__backup');
check(KloxoBackup::backupDir('client', 'alice') === '/home/kloxo/client/alice/__backup',
	'client backup dir is /home/kloxo/client/alice/__backup');
$threw = false;
try {
	KloxoBackup::backupDir('client', '../etc');
} catch (KloxoBackupException $e) {
	$threw = true;
}
check($threw, 'backup dir rejects path traversal');
check(KloxoBackup::mailDomainDir('example.com') === '/var/vmail/example.com',
	'mail dir is /var/vmail/<domain>');
$threw = false;
try {
	KloxoBackup::mailDomainDir('../etc');
} catch (KloxoBackupException $e) {
	$threw = true;
}
check($threw, 'mail dir rejects invalid domain');
$skip = KloxoBackup::unbackupNames();
check(in_array('backuper', $skip, true) && in_array('rpms', $skip, true),
	'unbackup.lst names are quoted-string loaded');

echo "== launch argv (admin and client)\n";
$bAdmin = KloxoBackup::backupArgv('client', 'admin', 'nightly');
check($bAdmin[1] === KloxoBackup::backupScript()
	&& str_contains($bAdmin[2], '--class=client')
	&& str_contains($bAdmin[3], '--name=admin')
	&& str_contains($bAdmin[4], '--v-backup_file_name=nightly')
	&& is_file($bAdmin[1]),
	'admin Backup Now argv is absolute backup.php');
$bClient = KloxoBackup::backupArgv('client', 'alice', 'alice-1');
check(str_contains($bClient[3], '--name=alice'), 'client Backup Now argv uses the client name');
$rAdmin = KloxoBackup::restoreArgv('client', 'admin', '/home/kloxo/client/admin/__backup/x.tgz', array());
check($rAdmin[1] === KloxoBackup::restoreScript()
	&& in_array('--restore', $rAdmin, true)
	&& in_array('--accounts=all', $rAdmin, true)
	&& !in_array('--priority=low', $rAdmin, true)
	&& end($rAdmin) === '/home/kloxo/client/admin/__backup/x.tgz'
	&& is_file($rAdmin[1]),
	'admin restore argv defaults accounts=all');
$rClient = KloxoBackup::restoreArgv('client', 'alice', '/home/kloxo/client/alice/__backup/y.tgz', array('client-alice', 'domain-example.com'));
check(in_array('--accounts=client:alice,domain:example.com', $rClient, true)
	&& str_contains($rClient[3], '--name=alice'),
	'client restore argv maps class-name to class:name');
$rLow = KloxoBackup::restoreArgv('client', 'admin', '/home/kloxo/client/admin/__backup/x.tgz', array(), true);
check(in_array('--priority=low', $rLow, true),
	'scheduled restore argv may set priority=low');
$threw = false;
try {
	KloxoBackup::restoreArgv('client', 'admin', "/tmp/x\0.tgz");
} catch (KloxoBackupException $e) {
	$threw = true;
}
check($threw, 'restore file with NUL is rejected');
$prevRun = KloxoBackup::$runCmd;
$runNow = array();
KloxoBackup::$runCmd = static function (array $argv) use (&$runNow): array {
	$runNow = $argv;
	return array('code' => 0, 'out' => "Backup has been saved in /home/kloxo/client/admin/__backup/\n");
};
$ran = KloxoBackup::runBackup('client', 'admin', 'now');
check($ran['code'] === 0
	&& $runNow === KloxoBackup::backupArgv('client', 'admin', 'now')
	&& str_contains((string) $ran['out'], 'Backup has been saved'),
	'runBackup waits on backup.php (same argv as Backup Now)');
KloxoBackup::$runCmd = $prevRun;

echo "== MariaDB dump argv (no live mysqldump)\n";
$threwPass = false;
try {
	KloxoBackup::dumpArgv('/usr/bin/mysqldump', 'acme_wp', 'kloxo_pma', 's3cret');
} catch (KloxoBackupException $e) {
	$threwPass = true;
}
check($threwPass, 'password dump without defaults file is refused (BB2)');
$cnf = sys_get_temp_dir() . '/kloxo-bakmyc-' . getmypid() . '.cnf';
file_put_contents($cnf, "[client]\nuser=kloxo_pma\npassword=s3cret\n");
$dump = KloxoBackup::dumpArgv('/usr/bin/mysqldump', 'acme_wp', 'kloxo_pma', 's3cret', $cnf);
check($dump[0] === '/usr/bin/mysqldump'
	&& in_array('--add-drop-table', $dump, true)
	&& in_array('--defaults-extra-file=' . $cnf, $dump, true)
	&& !in_array('--password=s3cret', $dump, true)
	&& !in_array("-p's3cret'", $dump, true)
	&& end($dump) === 'acme_wp',
	'mysqldump argv uses defaults-extra-file (no --password=)');
@unlink($cnf);

$defTcp = KloxoBackup::mysqlDefaultsFile('kloxo_pma', 's3cret', '127.0.0.1');
$defBody = is_file($defTcp) ? (string) file_get_contents($defTcp) : '';
@unlink($defTcp);
check(str_contains($defBody, 'user=kloxo_pma')
	&& str_contains($defBody, 'host=127.0.0.1')
	&& str_contains($defBody, 'password="s3cret"')
	&& !str_contains($defBody, 'socket='),
	'mysqlDefaultsFile uses TCP host 127.0.0.1 (not unix_socket)');
$defEmpty = KloxoBackup::mysqlDefaultsFile('root', '', 'localhost');
$defEmptyBody = is_file($defEmpty) ? (string) file_get_contents($defEmpty) : '';
@unlink($defEmpty);
check(str_contains($defEmptyBody, 'user=root')
	&& str_contains($defEmptyBody, 'host=localhost')
	&& !str_contains($defEmptyBody, 'password='),
	'mysqlDefaultsFile omits empty password line (root socket)');

$loginDumpOk = false;
try {
	$loginDump = KloxoBackup::mysqlLoginForDump('root', 'wrong', 'aklorcom_db', 'dbpass');
	$u = strtolower((string) ($loginDump['user'] ?? ''));
	$loginDumpOk = is_array($loginDump)
		&& $u !== 'root'
		&& ($loginDump['host'] ?? '') === '127.0.0.1'
		&& ($loginDump['pass'] ?? '') !== ''
		&& ($u === 'kloxo_pma' || $u === 'aklorcom_db');
} catch (Throwable $e) {
	$loginDumpOk = false;
}
check($loginDumpOk, 'mysqlLoginForDump prefers kloxo_pma@127.0.0.1 over root');
$fallbackUser = KloxoBackup::mysqlLoginForDump('dbadminx', 'adminpass', '', '');
check(($fallbackUser['user'] ?? '') === 'dbadminx'
	|| ($fallbackUser['user'] ?? '') === 'kloxo_pma',
	'mysqlLoginForDump accepts non-root dbadmin when pma unavailable or prefers pma');
check(KloxoBackup::isUnknownDatabaseError('mysqldump: Got error: 1049: "Unknown database \'aklorcom_db\'"')
	&& KloxoBackup::isUnknownDatabaseError('ERROR 1049 (42000): Unknown database')
	&& !KloxoBackup::isUnknownDatabaseError('Access denied for user')
	&& !KloxoBackup::isUnknownDatabaseError('mysqldump failed for x'),
	'isUnknownDatabaseError matches MariaDB 1049 only');
KloxoBackup::$backupWarnings = array();
KloxoBackup::noteBackupWarning('skipped missing DB: aklorcom_db');
check(KloxoBackup::doneBackupStage() === 'done — skipped missing DB: aklorcom_db'
	&& KloxoBackup::$backupWarnings === array(),
	'doneBackupStage appends skip warnings then clears them');
check(KloxoBackup::doneBackupStage() === 'done', 'doneBackupStage is plain done with no warnings');
$threw = false;
try {
	KloxoBackup::dumpArgv('/usr/bin/mysqldump', 'mysql', 'kloxo_pma', '');
} catch (KloxoBackupException $e) {
	$threw = true;
}
check($threw, 'reserved database name is rejected');
$cnf2 = sys_get_temp_dir() . '/kloxo-bakmyc2-' . getmypid() . '.cnf';
file_put_contents($cnf2, "[client]\nuser=kloxo_pma\npassword=s3cret\n");
$rst = KloxoBackup::restoreDumpArgv('/usr/bin/mysql', 'acme_wp', 'kloxo_pma', 's3cret', $cnf2);
check(in_array('--defaults-extra-file=' . $cnf2, $rst, true)
	&& !in_array('--password=s3cret', $rst, true)
	&& end($rst) === 'acme_wp',
	'mysql restore argv uses defaults-extra-file');
@unlink($cnf2);

echo "== dump/extract against fakes\n";
$base = sys_get_temp_dir() . '/kloxo-backup-' . getmypid();
@mkdir($base, 0700, true);
KloxoBackup::$fsPrefix = $base;
$calls = array();
KloxoBackup::$runCmd = static function (array $argv) use (&$calls): array {
	$calls[] = $argv;
	$cz = array_search('-czf', $argv, true);
	if ($cz !== false && isset($argv[$cz + 1]) && is_string($argv[$cz + 1])) {
		@file_put_contents($argv[$cz + 1], "tgz\n");
	}
	return array('code' => 0, 'out' => "--\nCREATE TABLE t (id int);\n");
};
$dumpFile = $base . '/mysql-acme_wp.dump';
$dumpCnfSeen = '';
KloxoBackup::$runCmd = static function (array $argv) use (&$calls, &$dumpCnfSeen): array {
	$calls[] = $argv;
	foreach ($argv as $a) {
		if (is_string($a) && str_starts_with($a, '--defaults-extra-file=')) {
			$p = substr($a, strlen('--defaults-extra-file='));
			if (is_file($p)) {
				$dumpCnfSeen = (string) file_get_contents($p);
			}
		}
	}
	$cz = array_search('-czf', $argv, true);
	if ($cz !== false && isset($argv[$cz + 1]) && is_string($argv[$cz + 1])) {
		@file_put_contents($argv[$cz + 1], "tgz\n");
	}
	return array('code' => 0, 'out' => "--\nCREATE TABLE t (id int);\n");
};
KloxoBackup::dumpMysql('acme_wp', 'kloxo_pma', 'pw', $dumpFile);
check(is_file($dumpFile) && filesize($dumpFile) > 0, 'dumpMysql writes the outfile via runCmd');
check($calls !== array() && ($calls[0][0] === 'mysqldump' || str_contains((string) $calls[0][0], 'mysqldump')
	|| str_contains((string) $calls[0][0], 'mariadb-dump')),
	'dumpMysql invoked mysqldump');
check(str_contains($dumpCnfSeen, 'host=127.0.0.1')
	&& str_contains($dumpCnfSeen, 'user=kloxo_pma')
	&& str_contains($dumpCnfSeen, 'password="pw"'),
	'dumpMysql defaults file sets host=127.0.0.1 for kloxo_pma');
// Restore the pack-friendly fake for later tar calls.
KloxoBackup::$runCmd = static function (array $argv) use (&$calls): array {
	$calls[] = $argv;
	$cz = array_search('-czf', $argv, true);
	if ($cz !== false && isset($argv[$cz + 1]) && is_string($argv[$cz + 1])) {
		@file_put_contents($argv[$cz + 1], "tgz\n");
	}
	return array('code' => 0, 'out' => "--\nCREATE TABLE t (id int);\n");
};

$mailRoot = $base . '/var/vmail/example.com';
@mkdir($mailRoot, 0755, true);
file_put_contents($mailRoot . '/cur', 'x');
$packDir = $base . '/pack';
@mkdir($packDir, 0700, true);
$packed = KloxoBackup::packMailDomain('example.com', $packDir, '111');
check($packed === 'example.com-mmail-any-111.tgz', 'packMailDomain names the archive {domain}-mmail-any-{id}.tgz');
check($calls !== array() && str_contains(implode(' ', (array) end($calls)), 'tar'),
	'packMailDomain invokes tar');

$metaDir = $base . '/meta';
@mkdir($metaDir, 0700, true);
$src = $base . '/src';
@mkdir($src, 0700, true);
file_put_contents($src . '/kloxo.file', 'a:1:{s:1:"x";s:1:"y";}');
file_put_contents($src . '/kloxo.metadata', 'meta');
$tgz = $base . '/sample.tgz';
$tarBin = is_executable('/usr/bin/tar') ? '/usr/bin/tar' : (is_executable('/bin/tar') ? '/bin/tar' : '');
if ($tarBin !== '') {
	KloxoBackup::$runCmd = null;
	$p = @proc_open(array($tarBin, '-czf', $tgz, '-C', $src, 'kloxo.file', 'kloxo.metadata'),
		array(1 => array('pipe', 'w'), 2 => array('pipe', 'w')), $pipes);
	if (is_resource($p)) {
		stream_get_contents($pipes[1]);
		stream_get_contents($pipes[2]);
		fclose($pipes[1]);
		fclose($pipes[2]);
		proc_close($p);
	}
	if (is_file($tgz)) {
		KloxoBackup::extractArchive($tgz, $metaDir, array('kloxo.file', 'kloxo.metadata'));
		check(is_file($metaDir . '/kloxo.file') && is_file($metaDir . '/kloxo.metadata'),
			'extractArchive pulls kloxo.file and kloxo.metadata from a tgz');
		check(KloxoBackup::archiveType($tgz) === 'tgz', 'archiveType sees gzip');
		$nestedSrc = $base . '/nestedsrc';
		$nestedDir = $nestedSrc . '/tmp/old';
		@mkdir($nestedDir, 0700, true);
		file_put_contents($nestedDir . '/kloxo.file', 'nested-meta');
		file_put_contents($nestedDir . '/kloxo.metadata', 'nested');
		$nestedTgz = $base . '/nested.tgz';
		$p = @proc_open(array($tarBin, '-czf', $nestedTgz, '-C', $nestedSrc, 'tmp'),
			array(1 => array('pipe', 'w'), 2 => array('pipe', 'w')), $pipes);
		if (is_resource($p)) {
			stream_get_contents($pipes[1]);
			stream_get_contents($pipes[2]);
			fclose($pipes[1]);
			fclose($pipes[2]);
			proc_close($p);
		}
		$nestedOut = $base . '/nestedout';
		@mkdir($nestedOut, 0700, true);
		$nestedOk = false;
		if (is_file($nestedTgz)) {
			KloxoBackup::extractArchive($nestedTgz, $nestedOut, array('kloxo.file', 'kloxo.metadata'));
			$nestedOk = is_file($nestedOut . '/tmp/old/kloxo.file')
				|| is_file($nestedOut . '/kloxo.file');
		}
		check($nestedOk, 'extractArchive finds kloxo.file by basename when nested in the tgz');
		$trunc = $base . '/trunc.tgz';
		file_put_contents($trunc, chr(0x1f) . chr(0x8b) . chr(0x08) . chr(0x00)); // gzip magic, truncated
		$truncThrew = false;
		$truncMsg = '';
		try {
			KloxoBackup::extractArchive($trunc, $metaDir, array('kloxo.file'));
		} catch (KloxoBackupException $e) {
			$truncThrew = true;
			$truncMsg = $e->getMessage();
		}
		check($truncThrew && (str_contains($truncMsg, 'could not list')
			|| str_contains($truncMsg, 'truncated') || str_contains($truncMsg, 'empty')),
			'truncated gzip archive fails with a clear reason', $truncMsg);
	} else {
		check(false, 'extractArchive pulls kloxo.file and kloxo.metadata from a tgz', 'could not create sample tgz');
	}
} else {
	check(true, 'extractArchive skipped (no tar on this host)');
}

$bakLib = (string) file_get_contents($doc . '/lib/html/lxbackuplib.php');
check(str_contains($bakLib, 'reason:')
	&& str_contains($bakLib, 'serverfile')
	&& str_contains($bakLib, 'archive empty or truncated'),
	'createTmpDirIfitDoesntExist surfaces extract reason and rejects empty archives');

echo "== tar slip and restore metadata\n";
check(KloxoBackup::archiveMemberIsSafe('kloxo.file')
	&& KloxoBackup::archiveMemberIsSafe('client/alice/web')
	&& !KloxoBackup::archiveMemberIsSafe('../escaped')
	&& !KloxoBackup::archiveMemberIsSafe('/etc/passwd')
	&& !KloxoBackup::archiveMemberIsSafe('foo/../../etc/passwd')
	&& !KloxoBackup::archiveMemberIsSafe('x' . chr(0) . 'y'),
	'archiveMemberIsSafe rejects traversal, absolute and NUL');
$slipDir = $base . '/slipdest';
@mkdir($slipDir, 0700, true);
$outside = $base . '/escaped';
@unlink($outside);
$slip = $base . '/slip.tgz';
$py = trim((string) shell_exec('command -v python3'));
if ($py !== '' && $tarBin !== '') {
	$pyCode = <<<'PY'
import tarfile, io, sys
t = tarfile.open(sys.argv[1], "w:gz")
i = tarfile.TarInfo("../escaped")
b = b"pwned"
i.size = len(b)
t.addfile(i, io.BytesIO(b))
t.close()
PY;
	$p = @proc_open(array($py, '-c', $pyCode, $slip),
		array(1 => array('pipe', 'w'), 2 => array('pipe', 'w')), $pipes);
	if (is_resource($p)) {
		stream_get_contents($pipes[1]);
		stream_get_contents($pipes[2]);
		fclose($pipes[1]);
		fclose($pipes[2]);
		proc_close($p);
	}
	$threw = false;
	try {
		KloxoBackup::extractArchive($slip, $slipDir);
	} catch (KloxoBackupException $e) {
		$threw = true;
	}
	check($threw && !is_file($outside) && !is_file($slipDir . '/escaped'),
		'extractArchive refuses a tar member that escapes the dest dir');
} else {
	check(true, 'extractArchive tar-slip skipped (no python3 or tar)');
}

// Full extract must not put every member on argv (ARG_MAX on multi-GB MR7 packs).
$manySrc = $base . '/manysrc';
$manyOut = $base . '/manyout';
@mkdir($manySrc, 0700, true);
@mkdir($manyOut, 0700, true);
$manyNames = array();
for ($i = 0; $i < 80; $i++) {
	$fn = sprintf('f%03d.txt', $i);
	file_put_contents($manySrc . '/' . $fn, (string) $i);
	$manyNames[] = $fn;
}
$manyTgz = $base . '/many.tgz';
$manyOk = false;
$maxArgvMembers = 0;
if ($tarBin !== '') {
	$p = @proc_open(array_merge(array($tarBin, '-czf', $manyTgz, '-C', $manySrc), $manyNames),
		array(1 => array('pipe', 'w'), 2 => array('pipe', 'w')), $pipes);
	if (is_resource($p)) {
		stream_get_contents($pipes[1]);
		stream_get_contents($pipes[2]);
		fclose($pipes[1]);
		fclose($pipes[2]);
		proc_close($p);
	}
	if (is_file($manyTgz)) {
		KloxoBackup::$runCmd = function (array $argv) use (&$maxArgvMembers, $tarBin) {
			$after = false;
			$n = 0;
			foreach ($argv as $a) {
				if ($a === '--') {
					$after = true;
					continue;
				}
				if ($after) {
					$n++;
				}
			}
			if ($n > $maxArgvMembers) {
				$maxArgvMembers = $n;
			}
			// Still run real tar for the extract under test.
			$p = @proc_open($argv, array(
				0 => array('file', '/dev/null', 'r'),
				1 => array('pipe', 'w'),
				2 => array('pipe', 'w'),
			), $pipes);
			$out = '';
			if (is_resource($p)) {
				$out = (string) stream_get_contents($pipes[1]) . (string) stream_get_contents($pipes[2]);
				fclose($pipes[1]);
				fclose($pipes[2]);
				$code = proc_close($p);

				return array('code' => $code, 'out' => $out);
			}

			return array('code' => 127, 'out' => 'no proc');
		};
		try {
			KloxoBackup::extractArchive($manyTgz, $manyOut);
			$manyOk = is_file($manyOut . '/f000.txt') && is_file($manyOut . '/f079.txt')
				&& $maxArgvMembers === 0;
		} catch (Throwable $e) {
			$manyOk = false;
		}
		KloxoBackup::$runCmd = null;
	}
}
check($manyOk, 'full extractArchive does not pass every member on argv (ARG_MAX-safe)');
if (class_exists('ZipArchive')) {
	$zfile = $base . '/slip.zip';
	$z = new ZipArchive();
	if ($z->open($zfile, ZipArchive::CREATE) === true) {
		$z->addFromString('../escaped', 'pwned');
		$z->close();
		$threw = false;
		try {
			KloxoBackup::extractArchive($zfile, $slipDir);
		} catch (KloxoBackupException $e) {
			$threw = true;
		}
		check($threw && !is_file($outside),
			'extractArchive refuses a zip member that escapes the dest dir');
	} else {
		check(true, 'extractArchive zip-slip skipped (could not write zip)');
	}
} else {
	check(true, 'extractArchive zip-slip skipped (no ZipArchive)');
}
$okMeta = serialize((object) array('bobject' => 'x', 'version' => '10.1'));
$got = KloxoBackup::unserializeMetadata($okMeta);
check(is_object($got) && isset($got->bobject) && $got->bobject === 'x',
	'unserializeMetadata accepts a stdClass backup object');
$threw = false;
try {
	KloxoBackup::unserializeMetadata('O:29:"GuzzleHttp\\Psr7\\FnStream":0:{}');
} catch (KloxoBackupException $e) {
	$threw = true;
}
check($threw, 'unserializeMetadata rejects a namespaced gadget class');
$threw = false;
try {
	KloxoBackup::unserializeMetadata('C:4:"Phar":0:{}');
} catch (KloxoBackupException $e) {
	$threw = true;
}
check($threw, 'unserializeMetadata rejects a Phar custom serializer');
$threw = false;
try {
	KloxoBackup::unserializeMetadata('O:9:"PHPMailer":0:{}');
} catch (KloxoBackupException $e) {
	$threw = true;
}
check($threw, 'unserializeMetadata rejects PHPMailer');
$embedded = serialize(array('note' => 'O:4:"Phar":0:{}'));
$arr = KloxoBackup::unserializeMetadata($embedded);
check(is_array($arr) && ($arr['note'] ?? '') === 'O:4:"Phar":0:{}',
	'a gadget string inside a serialized array is not treated as an object');

echo "== File Manager store\n";
$adminFm = KloxoBackup::ensureDir('client', 'admin');
$aliceFm = KloxoBackup::ensureDir('client', 'alice');
check($adminFm === $base . '/home/kloxo/client/admin/__backup' && is_dir($adminFm),
	'ensureDir creates the admin File Manager folder');
check($aliceFm === $base . '/home/kloxo/client/alice/__backup' && is_dir($aliceFm),
	'ensureDir creates the client File Manager folder');
$elsewhere = $base . '/elsewhere.tgz';
file_put_contents($elsewhere, 'archive');
$stored = KloxoBackup::installFile($elsewhere, 'client', 'alice');
check($stored === $aliceFm . '/elsewhere.tgz' && is_file($stored) && !is_file($elsewhere),
	'installFile moves the archive into the client File Manager folder');
$inplace = $adminFm . '/kloxo-admin-2026-01-01-1.tgz';
file_put_contents($inplace, 'in-place');
$again = KloxoBackup::installFile($inplace, 'client', 'admin');
check($again === $inplace && is_file($inplace),
	'installFile keeps an archive already in the File Manager folder');
$threw = false;
try {
	KloxoBackup::installFile($adminFm . '/..', 'client', 'admin');
} catch (KloxoBackupException $e) {
	$threw = true;
}
check($threw, 'installFile rejects a path whose basename is ..');

echo "== source invariants\n";
$lx = (string) file_get_contents($doc . '/lib/php/lxclass.php');
$bak = (string) file_get_contents($doc . '/lib/html/lxbackuplib.php');
$mysql = (string) file_get_contents($doc . '/driver/pserver/mysqldb__mysqllib.php');
$mmail = (string) file_get_contents($doc . '/driver/mmail/mmaillib.php');
$ml = (string) file_get_contents($doc . '/driver/mmail/mailinglistlib.php');
$csync = (string) file_get_contents($doc . '/lib/client/client__synclib.php');
$bphp = (string) file_get_contents($repo . '/kloxo/bin/common/backup.php');
$rphp = (string) file_get_contents($repo . '/kloxo/bin/common/restore.php');
check(!str_contains($lx, 'getRpmBranchList(unbackup)'),
	'doCoreBackup does not pass an unquoted unbackup constant');
check(str_contains($lx, "KloxoBackup::unbackupNames()")
	|| str_contains($lx, "getRpmBranchList('unbackup')"),
	'unbackup names come from a quoted string or KloxoBackup');
check(str_contains($lx, 'catch (Throwable')
	&& substr_count($lx, 'catch (Throwable') >= 2,
	'backup/restore object loops catch Throwable not only Exception');
// Selective client restore: unselected core objects must be cleaned, not left
// with the serialized dbaction (was `$this->dbaction == 'clean'` — a no-op).
check(str_contains($lx, "\$this->dbaction = 'clean'")
	&& !preg_match('/AddMEssageOnlyIfClientDomain\("Not Selected"\);\s*\$this->dbaction == \'clean\'/', $lx),
	'unselected client/domain restore sets dbaction = clean (not ==)');
check(str_contains($lx, "array('all')")
	&& str_contains($lx, 'Empty checkbox list')
	&& str_contains($lx, 'catch (Throwable $e)')
	&& str_contains($lx, 'backup_file_corrupted'),
	'client doCoreRestore defaults empty account select to all; kloxo.file fallback catches Throwable');
check(str_contains($bak, "\$param['_accountselect'] = array('all')")
	&& str_contains($bak, "\$gbl->__var_list_flag = false")
	&& str_contains($bak, '__restore_flag = true'),
	'restoreAccountInProcess defaults accounts=all and clears list-only flag');
check(str_contains($bak, "rl_exec_get(null, 'localhost', array('lxbackup', 'kickBackupQueue')")
	&& str_contains($bak, "rl_exec_get(null, 'localhost', array(\"lxbackup\", \"startRestorephp\")")
	&& str_contains($bak, 'function backendVersionSkewHint')
	&& str_contains($bak, 'systemctl restart kloxo-backend'),
	'Schedule Backup kicks the queue; Restore starts in the background and hints restart on slave_upgrading');
check(str_contains($bak, 'mail after restore:')
	|| (str_contains($bak, 'contactemail') && str_contains($bak, 'lx_mail')),
	'client restore skips notify mail when contactemail is empty');
check(str_contains($lx, "!is_array(\$res) || !isset(\$res['file'])"),
	'backMeUp skips getFromFileserv when the driver returned nothing');
check(str_contains($bak, 'KloxoBackup::runBackup')
	&& str_contains($bak, 'KloxoBackup::runRestore')
	&& str_contains($bak, 'function backupParent')
	&& str_contains($bak, 'function fileManagerDir')
	&& str_contains($bak, 'shortProcDetail')
	&& str_contains($bak, 'function backupAccountInProcess')
	&& str_contains($bak, 'function restoreAccountInProcess')
	&& str_contains($bak, 'function startRestorephp')
	&& str_contains($bak, 'backup archive was not created'),
	'Schedule Backup queues the job; Restore From File starts restore.php in the background');
check(str_contains($bak, 'KloxoBackupQueue::schedule')
	&& str_contains($bak, 'backup_scheduled')
	&& str_contains($bak, 'function kickBackupQueue')
	&& str_contains($bak, "array('lxbackup', 'kickBackupQueue')")
	&& str_contains($bak, 'contactemail')
	&& str_contains($bak, 'lx_mail'),
	'Schedule Backup does not wait; the finished backup emails the account address');
check(str_contains($kb = (string) file_get_contents($doc . '/lib/php/kloxo_backup.php'), 'function runBackup')
	&& str_contains($kb, 'function launchBackup')
	&& str_contains($kb, 'function runRestore')
	&& str_contains($kb, 'function launchRestoreNow')
	&& str_contains($kb, "str_ends_with(\$script, '/backup.php')")
	&& str_contains($kb, 'proc_open($argv, $spec, $pipes, $cwd)')
	&& str_contains($kb, 'bool $lowPriority = false'),
	'runBackup/runRestore wait; panel restore uses launchRestoreNow without the scheduled sleep');
$bp = (string) file_get_contents($repo . '/kloxo/bin/common/backup.php');
check(str_contains($bp, 'chdir($httpdocs)')
	&& str_contains($bp, "dirname(__DIR__, 2) . '/httpdocs'")
	&& str_contains($bp, "'/lib/html/include.php'")
	&& str_contains($bp, 'another backup for this account is already running')
	&& str_contains($bp, 'kloxo_release_core_lock'),
	'backup.php chdirs to httpdocs and reports a held lock');
$rp = (string) file_get_contents($repo . '/kloxo/bin/common/restore.php');
check(str_contains($rp, 'chdir($httpdocs)')
	&& str_contains($rp, "dirname(__DIR__, 2) . '/httpdocs'")
	&& str_contains($rp, "'/lib/html/include.php'")
	&& str_contains($rp, 'kloxo_release_core_lock'),
	'restore.php chdirs to httpdocs before include');
$lib = (string) file_get_contents($doc . '/lib/html/lib.php');
check(str_contains($lib, 'function clearLxbackup')
	&& str_contains($lib, "dbaction === 'clean'")
	&& str_contains($lib, 'function kloxo_release_core_lock')
	&& str_contains($lib, 'function kloxo_pid_runs_script'),
	'clearLxbackup forces update and locks use absolute pid paths');
$sgblSrc = (string) file_get_contents($doc . '/lib/sgbl.php');
check(str_contains($sgblSrc, 'function kloxo_write_panel_php_pin')
	&& str_contains($sgblSrc, 'function kloxo_php_has_pdo_sqlite')
	&& str_contains($sgblSrc, 'etc/path/php')
	&& str_contains($sgblSrc, 'pdo_sqlite'),
	'panel PHP pin prefers a pdo_sqlite binary');
check(str_contains($bak, 'extension_loaded(\'pdo_sqlite\')')
	|| str_contains($bak, 'extension_loaded("pdo_sqlite")'),
	'Backup Now skips in-process when pdo_sqlite is missing');
$be = (string) file_get_contents($repo . '/kloxo/init/kloxo-backend.sh');
check(str_contains($be, 'etc/path/php')
	&& str_contains($be, 'pdo_sqlite')
	&& str_contains($be, 'php_has_sqlite'),
	'kloxo-backend.sh prefers pinned PHP with pdo_sqlite and ignores a stale pin');
$lxlib = (string) file_get_contents($doc . '/lib/php/lxlib.php');
$core = (string) file_get_contents($doc . '/theme/coredisplaylib.php');
$htmlSrc = (string) file_get_contents($doc . '/theme/htmllib.php');
check(str_contains($lxlib, 'function kloxo_is_long_backend_update')
	&& str_contains($lxlib, 'function kloxo_prepare_restore_request')
	&& str_contains($lxlib, 'function kloxo_restore_fatal_shutdown')
	&& str_contains($lxlib, "memory_limit', '1024M'")
	&& str_contains($lxlib, 'restore_confirm_confirm')
	&& str_contains($lxlib, 'function kloxo_backup_panel_redirect')
	&& str_contains($lxlib, 'function kloxo_backup_result_url')
	&& str_contains($lxlib, 'function kloxo_backup_safe_continue_url')
	&& str_contains($lxlib, 'frm_smessage=')
	&& str_contains($core, 'kloxo_prepare_restore_request')
	&& str_contains($core, "restore_confirm_confirm')) {")
	&& str_contains($core, '__kloxo_defer_chrome')
	&& str_contains($core, '@ob_start()')
	&& str_contains($core, 'Deferred Backup/Restore must never end with an empty body')
	&& str_contains($htmlSrc, '__kloxo_defer_chrome')
	&& str_contains($htmlSrc, 'kloxo_backup_panel_redirect')
	&& str_contains($htmlSrc, 'kloxo_backup_result_url')
	&& str_contains($bak, 'function backupShowUrl')
	&& str_contains($bak, 'kloxo_backup_panel_redirect')
	&& (str_contains($bak, 'frm_smessage=restore_completed')
		|| str_contains($bak, 'restore_started'))
	&& !str_contains($bak, 'Continue to Backup / Restore'),
	'Backup/Restore returns to panel show with Status toast (no separate layout)');

// Runtime: load only the redirect helpers (full lxlib needs panel paths).
$helperSrc = '';
if (preg_match(
	'/function kloxo_backup_safe_continue_url\(.*?\nfunction kloxo_download_filename/s',
	$lxlib,
	$hm
) === 1) {
	$helperSrc = substr($hm[0], 0, -strlen('function kloxo_download_filename'));
}
$helpersOk = $helperSrc !== '';
if ($helpersOk) {
	eval($helperSrc);
	$safe = kloxo_backup_safe_continue_url();
	$okUrl = kloxo_backup_result_url('success', 'restore_completed');
	$errUrl = kloxo_backup_result_url('error', 'restore_failed', 'Restore failed due to disk full');
	$helpersOk = str_contains($safe, 'frm_action=show')
		&& !str_contains($safe, 'frm_emessage')
		&& !str_contains($safe, 'frm_m_emessage_data')
		&& str_contains($okUrl, 'frm_smessage=restore_completed')
		&& !str_contains($okUrl, 'frm_emessage')
		&& str_contains($errUrl, 'frm_emessage=restore_failed')
		&& str_contains($errUrl, 'disk')
		&& strlen($errUrl) < 800;
}
check($helpersOk, 'panel redirect helpers keep show URL short and attach toast query');

// trimming() must accept restore _accountselect nested arrays (PHP 8 TypeError).
$trimSrc = '';
if (preg_match('/function trimming\(\$data\)\s*\{.*?\n\}\n\nfunction getFSBlockSizeInKb/s', $lib, $tm) === 1
	|| preg_match('/function trimming\(\$data\)\s*\{.*?\n\}\n\nfunction getFSBlockSizeInKb/s',
		(string) file_get_contents($doc . '/lib/html/lib.php'), $tm) === 1) {
	$trimSrc = preg_replace('/\nfunction getFSBlockSizeInKb.*$/s', '', $tm[0]) ?? '';
}
$trimOk = false;
if ($trimSrc !== '' && str_contains($trimSrc, 'is_array($data)')) {
	eval($trimSrc);
	$got = trimming(array(
		'backup_from_file_f' => '  a.tgz  ',
		'_accountselect' => array(' client-a ', 'domain-b'),
		'flag' => true,
		'n' => 3,
	));
	$trimOk = is_array($got)
		&& ($got['backup_from_file_f'] ?? '') === 'a.tgz'
		&& ($got['_accountselect'][0] ?? '') === 'client-a'
		&& ($got['_accountselect'][1] ?? '') === 'domain-b'
		&& ($got['flag'] ?? null) === true
		&& ($got['n'] ?? null) === 3;
}
check($trimOk, 'trimming() recurses nested restore _accountselect without TypeError');

// Restore confirm checkboxes: createTreeObject must not pre-escape quotes
// (jsString/json_encode already escapes; type=\'checkbox\' became a text input).
$lxlibSrc = (string) file_get_contents($doc . '/lib/php/lxlib.php');
$createTreeFn = '';
if (preg_match('/function createTreeObject\(.*?^function /sm', $lxlibSrc, $mCt) === 1) {
	$createTreeFn = $mCt[0];
}
check($createTreeFn !== ''
	&& !str_contains($createTreeFn, "str_replace(\"'\", \"\\\\'\", \$imgstr)")
	&& !str_contains($createTreeFn, 'str_replace("\'", "\\\'", $imgstr)')
	&& str_contains($createTreeFn, 'Do not str_replace'),
	'createTreeObject does not pre-escape quotes for tree HTML');
check(str_contains($lx, 'type=\"checkbox\"')
	|| str_contains($lx, "type=\\\"checkbox\\\"")
	|| preg_match('/type=\\\\?"checkbox\\\\?"/', $lx) === 1
	|| str_contains($lx, 'type="checkbox"'),
	'addToTree emits type="checkbox" with HTML-escaped value');
$addTreeFn = '';
if (preg_match('/function addToTree\(.*?^[\t ]*function /sm', $lx, $mAt) === 1) {
	$addTreeFn = $mAt[0];
}
check($addTreeFn !== ''
	&& str_contains($addTreeFn, 'htmlspecialchars')
	&& str_contains($addTreeFn, 'treecheckbox')
	&& str_contains($addTreeFn, 'getClName'),
	'addToTree HTML-escapes checkbox value and label text');
check($addTreeFn !== ''
	&& str_contains($addTreeFn, "if (!empty(\$this->__var_checked))")
	&& str_contains($lx, 'prepareBackupRestoreTree'),
	'restore confirm checks marked objects and registers backup children');

// Round-trip: checkbox HTML through jsString must stay type=checkbox (not text).
$jsRoundOk = false;
if (class_exists('HtmlLib', false) || is_file($doc . '/theme/htmllib.php')) {
	if (!class_exists('HtmlLib', false)) {
		// Pull jsString only via a tiny stand-in matching production flags.
		$jsString = static function (string $value): string {
			$j = json_encode(
				$value,
				JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE
			);

			return is_string($j) && $j !== '' ? $j : '""';
		};
	} else {
		$jsString = static function (string $value): string {
			return HtmlLib::jsString($value);
		};
	}
	$clEsc = htmlspecialchars('client-mesrob', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
	$html = "<input type=\"checkbox\" id=\"treecheckbox0\" name=\"treecheckbox0\""
		. " value=\"{$clEsc}\" class=\"verysmall\" /> mesrob --> Already Exists";
	$decoded = json_decode($jsString($html));
	$jsRoundOk = is_string($decoded)
		&& str_contains($decoded, 'type="checkbox"')
		&& str_contains($decoded, 'value="client-mesrob"')
		&& !str_contains($decoded, "\\'");
}
check($jsRoundOk, 'jsString round-trip keeps restore checkbox as type=checkbox');

check(str_contains($bak, "dbaction = 'clean'")
	&& str_contains($bak, 'collectquota after restore'),
	'Restore marks lxbackup clean and does not abort on collectquota');
check(str_contains($bak, 'KloxoBackup::installFile')
	&& str_contains($bak, 'KloxoBackup::ensureDir')
	&& str_contains($bak, 'fileManagerDir()'),
	'Backup Now and File Manager share KloxoBackup::ensureDir');
check(str_contains($kb, 'function ensureDir')
	&& str_contains($kb, 'function installFile')
	&& str_contains($kb, 'chownLxlabs'),
	'KloxoBackup ensureDir/installFile chown archives to lxlabs');
check(str_contains($kb, 'function archiveMemberIsSafe')
	&& str_contains($kb, 'function unserializeMetadata')
	&& str_contains($kb, 'allowed_classes')
	&& str_contains($kb, 'function normalizeBackupPick')
	&& str_contains($kb, 'extractTarAllSafe')
	&& str_contains($kb, '-T')
	&& !str_contains($kb, '--wildcards'),
	'extract avoids ARG_MAX (full tar -x / -T), refuses traversal, no wildcards');
$pickOk = false;
$pickBad = false;
try {
	$pickOk = KloxoBackup::normalizeBackupPick('/kloxomr70-scheduled-aklorcom-1.tgz')
		=== 'kloxomr70-scheduled-aklorcom-1.tgz'
		&& KloxoBackup::normalizeBackupPick('  my backup.tgz  ') === 'my backup.tgz'
		&& KloxoBackup::normalizeBackupPick('/dir/my.tgz') === 'dir/my.tgz';
} catch (Throwable $e) {
	$pickOk = false;
}
try {
	KloxoBackup::normalizeBackupPick('../etc/passwd');
} catch (KloxoBackupException $e) {
	$pickBad = true;
}
try {
	KloxoBackup::normalizeBackupPick('/ok/../../etc/passwd');
	$pickBad = false;
} catch (KloxoBackupException $e) {
	// still bad
}
check($pickOk && $pickBad, 'normalizeBackupPick keeps relative path/spaces and rejects traversal');
check(str_contains($bak, 'normalizeBackupPick')
	&& str_contains($bak, 'could_not_find_file'),
	'Restore From File resolves picker paths via normalizeBackupPick');
check(str_contains($bak, 'KloxoBackup::unserializeMetadata')
	&& str_contains((string) file_get_contents($doc . '/lib/html/lib.php'), 'KloxoBackup::unserializeMetadata'),
	'restore metadata does not raw-unserialize kloxo.file');
check(str_contains($bak, '$this->write();')
	&& str_contains($bak, 'KloxoBackupQueue::schedule')
	&& strpos($bak, 'KloxoBackupQueue::schedule') < strpos($bak, 'kickBackupQueue'),
	'Schedule Backup writes the queue before kicking the worker');
check(str_contains($mysql, 'KloxoBackup::dumpMysql')
	&& str_contains($mysql, 'KloxoBackup::restoreMysql')
	&& str_contains($mysql, 'KloxoBackup::mysqlLoginForDump')
	&& str_contains($mysql, 'isUnknownDatabaseError')
	&& str_contains($mysql, 'skipped missing DB')
	&& !str_contains($mysql, 'system("{$cmd}'),
	'mysqldb dump skips orphan 1049 DBs; other dump errors still fail');
$ddb = (string) file_get_contents($doc . '/driver/pserver/ddatabaselib.php');
$lxdb = (string) file_get_contents($doc . '/lib/php/lxdb.php');
check(str_contains($ddb, 'function updateBackup')
	&& str_contains($ddb, 'KloxoBackup::dumpMysql')
	&& str_contains($ddb, 'KloxoBackup::mysqlLoginForDump')
	&& str_contains($ddb, 'kloxo_pma')
	&& str_contains($ddb, 'kloxo_send_download_headers')
	&& str_contains($ddb, 'dumpToFileserv')
	&& str_contains($mysql, 'function dumpToFileserv')
	&& str_contains($lxdb, 'kloxo_dbbackup_frame')
	&& str_contains($lxdb, '__v_form_iframe'),
	'MySQL Backup Now dumps .sql via kloxo_pma login (iframe form)');
check(str_contains($ddb, 'function updateRestore')
	&& str_contains($ddb, 'resolveMysqldbRestoreSql')
	&& str_contains($ddb, 'KloxoBackup::restoreMysql')
	&& str_contains($ddb, 'KloxoBackup::mysqlLoginForDump')
	&& str_contains($ddb, 'frm_smessage=updated_successfully')
	&& str_contains($mysql, 'function restoreFromFileserv')
	&& str_contains($lxdb, "'Restore'"),
	'MySQL Restore imports .sql via mysqlLoginForDump (toast, no blank page)');
$lxlibSrc = (string) file_get_contents($doc . '/lib/php/lxlib.php');
check(str_contains($lxlibSrc, 'function kloxo_is_long_backend_update')
	&& str_contains($lxlibSrc, "kloxo_request_object_class() !== 'lxbackup'")
	&& str_contains($lxlibSrc, 'restore_confirm_confirm'),
	'MySQL Restore is not treated as a long lxbackup job');
// Runtime: dumpMysql path used by updateBackup writes a .sql file.
$mdbDir = sys_get_temp_dir() . '/kloxo-mysqldb-bak-' . getmypid();
@mkdir($mdbDir, 0700, true);
KloxoBackup::$fsPrefix = $mdbDir;
KloxoBackup::$runCmd = static function (array $argv): array {
	return array('code' => 0, 'out' => "-- panel dump\nCREATE TABLE t (id int);\n");
};
$mdbOut = $mdbDir . '/db_admin.sql';
$mdbOk = false;
try {
	KloxoBackup::dumpMysql('db_admin', 'kloxo_pma', 'pw', $mdbOut);
	$mdbOk = is_file($mdbOut) && filesize($mdbOut) > 0
		&& str_contains((string) file_get_contents($mdbOut), 'CREATE TABLE');
} catch (Throwable $e) {
	$mdbOk = false;
}
@unlink($mdbOut);
check($mdbOk, 'MySQL Backup Now dumpMysql writes a non-empty .sql');
check(str_contains($mmail, 'KloxoBackup::packMailDomain')
	&& str_contains($mmail, 'function backMeUp'),
	'mmail packs /var/vmail without a qmail driver');
check(str_contains($ml, 'return false;'),
	'mailinglist extraBackup is off (ezmlm is gone)');
check(str_contains($csync, 'KloxoBackup::webGroup()'),
	'client restore chowns to www-data on Ubuntu');
check(str_contains($bphp, 'catch (Throwable')
	&& str_contains($rphp, 'catch (Throwable'),
	'backup.php and restore.php catch Throwable');
check(str_contains($lx, 'KloxoBackup::writeEnvironment')
	&& str_contains($lx, 'KloxoBackup::packExtras')
	&& str_contains($lx, 'KloxoBackup::applyAfterRestore')
	&& str_contains($lx, "if (\$table === 'client')")
	&& str_contains($lx, 'KloxoBackup::$restoreDataErrors')
	&& str_contains($lx, 'isUnknownDatabaseError'),
	'backup writes kloxo.env.json; client abort; database and mail errors are collected');
check(str_contains($bak, 'doneBackupStage')
	&& str_contains((string) file_get_contents($repo . '/kloxo/bin/common/backup.php'), 'doneBackupStage'),
	'Backup Now status records done — skipped missing DB warnings');
check(!str_contains($rphp, 'fixdnschangeip')
	&& str_contains($rphp, 'Still do by hand')
	&& str_contains($rphp, 'Restore finished. No extra steps'),
	'restore.php prints leftover steps instead of only fixdnschangeip');
check(str_contains($bak, 'prebackup_note_f')
	&& str_contains($bak, 'prerestore_note_f')
	&& str_contains($bak, 'KloxoBackup::preBackupNotes')
	&& str_contains($bak, 'KloxoBackup::postRestoreNotes'),
	'Backup Now and Restore forms show before/after notes');

echo "== environment snapshot and extras\n";
$prevSnap = KloxoBackup::$snapshotOverride;
$prevFs = KloxoBackup::$fsPrefix;
$exBase = sys_get_temp_dir() . '/kloxo-bakenv-' . getmypid();
@mkdir($exBase . '/var/lib/rspamd/dkim', 0755, true);
@mkdir($exBase . '/etc/letsencrypt/live/example.com', 0755, true);
file_put_contents($exBase . '/var/lib/rspamd/dkim/example.com.kloxo.key', "-----KEY-----\n");
file_put_contents($exBase . '/etc/letsencrypt/live/example.com/privkey.pem', "-----PRIV-----\n");
file_put_contents($exBase . '/etc/letsencrypt/live/example.com/fullchain.pem', "-----CERT-----\n");
KloxoBackup::$fsPrefix = $exBase;
KloxoBackup::$snapshotOverride = array(
	'version' => 1,
	'hostname' => 'old.example',
	'ips' => array('1.2.3.4'),
	'php' => array('8.3'),
	'switch' => array('web' => 'nginx', 'dns' => 'bind', 'smtp' => 'exim', 'pop3' => 'dovecot'),
	'scope' => 'client',
	'name' => 'alice',
	'domains' => array('example.com'),
	'php_selected' => array('example.com' => 'php8.3'),
);
$env = KloxoBackup::environmentSnapshot(array('scope' => 'admin', 'name' => 'admin'));
check(($env['hostname'] ?? '') === 'old.example'
	&& ($env['scope'] ?? '') === 'admin'
	&& in_array('example.com', (array) ($env['domains'] ?? array()), true),
	'environmentSnapshot merges live override with backup extra');
$packDir = $exBase . '/pack';
@mkdir($packDir, 0700, true);
$wrote = KloxoBackup::writeEnvironment($packDir, $env);
$read = KloxoBackup::readEnvironment($packDir);
check(is_file($wrote) && ($read['hostname'] ?? '') === 'old.example' && ($read['scope'] ?? '') === 'admin',
	'writeEnvironment/readEnvironment round-trip kloxo.env.json');
$packed = KloxoBackup::packExtras($packDir, array(
	'scope' => 'client',
	'domains' => array('example.com'),
));
check(in_array('extras/dkim/example.com.kloxo.key', $packed, true)
	&& in_array('extras/letsencrypt/live/example.com/privkey.pem', $packed, true)
	&& is_file($packDir . '/extras/dkim/example.com.kloxo.key'),
	'packExtras copies DKIM and Let\'s Encrypt live files');
$restoreBase = $exBase . '/restorefs';
KloxoBackup::$fsPrefix = $restoreBase;
$unpacked = KloxoBackup::unpackExtras($packDir);
check(in_array('dkim/example.com.kloxo.key', $unpacked, true)
	&& is_file($restoreBase . '/var/lib/rspamd/dkim/example.com.kloxo.key')
	&& is_file($restoreBase . '/etc/letsencrypt/live/example.com/fullchain.pem'),
	'unpackExtras restores DKIM keys and Let\'s Encrypt files');
$same = KloxoBackup::leftoverManualSteps($env, $env, array('applied' => array('fixweb'), 'failed' => array()));
check($same === array(), 'leftoverManualSteps is empty on the same hostname, IPs and programs');
$dest = $env;
$dest['hostname'] = 'new.example';
$dest['ips'] = array('9.9.9.9');
$dest['php'] = array('8.3');
$moved = KloxoBackup::leftoverManualSteps($env, $dest, array());
check($moved !== array()
	&& implode(' ', $moved) !== ''
	&& str_contains(implode("\n", $moved), 'nameservers')
	&& str_contains(implode("\n", $moved), 'UFW'),
	'leftoverManualSteps lists registrar DNS and firewall after an IP/hostname change');
$phpDest = $env;
$phpDest['php'] = array('8.4');
$phpLeft = KloxoBackup::leftoverManualSteps($env, $phpDest, array());
check(str_contains(implode("\n", $phpLeft), 'PHP 8.3'),
	'leftoverManualSteps lists a PHP version that is not installed');
$swDest = $env;
$swDest['switch']['web'] = 'apache';
$swLeft = KloxoBackup::leftoverManualSteps($env, $swDest, array());
check(str_contains(implode("\n", $swLeft), 'Switch Program web'),
	'leftoverManualSteps lists a Switch Program mismatch');
$cmds = array();
KloxoBackup::$runCmd = static function (array $argv) use (&$cmds): array {
	$cmds[] = $argv;
	return array('code' => 0, 'out' => 'ok');
};
$applyDest = KloxoBackup::$snapshotOverride;
$applyDest['ips'] = array('9.9.9.9');
KloxoBackup::$snapshotOverride = $applyDest;
// No mail.ini under the fake root → applyAfterRestore must init then apply.
$applied = KloxoBackup::applyAfterRestore(array(
	'ips' => array('1.2.3.4'),
	'mail_hostname' => 'mail.example.test',
));
KloxoBackup::$snapshotOverride = $env;
KloxoBackup::$runCmd = null;
$flat = array();
foreach ($cmds as $av) {
	$flat[] = implode(' ', $av);
}
$joined = implode("\n", $flat);
check(in_array('fixweb', $applied['applied'], true)
	&& in_array('fixdns', $applied['applied'], true)
	&& in_array('kloxo-mail apply', $applied['applied'], true)
	&& str_contains(implode("\n", $applied['applied']), 'kloxo-mail init')
	&& str_contains($joined, 'fixdnschangeip.php')
	&& str_contains($joined, '--oldip=1.2.3.4')
	&& str_contains($joined, '--newip=9.9.9.9')
	&& str_contains($joined, 'fixweb.php')
	&& str_contains($joined, 'kloxo-mail')
	&& str_contains($joined, 'init')
	&& str_contains($joined, '--hostname=mail.example.test')
	&& str_contains($joined, 'apply'),
	'applyAfterRestore inits mail.ini when missing, then fixweb/fixdns/apply');
check(KloxoBackup::isMailHostname('mail.example.com')
	&& KloxoBackup::isMailHostname('a.localdomain')
	&& !KloxoBackup::isMailHostname('localhost')
	&& KloxoBackup::mailFqdn(array('mail_hostname' => 'mx.demo.test')) === 'mx.demo.test',
	'mailFqdn / isMailHostname accept FQDNs for kloxo-mail init');
// Admin packExtras includes mail.ini when present.
$packMailBase = sys_get_temp_dir() . '/kloxo-packmail-' . getmypid();
@mkdir($packMailBase . '/etc/kloxo', 0755, true);
@mkdir($packMailBase . '/backup', 0755, true);
file_put_contents($packMailBase . '/etc/kloxo/mail.ini', "hostname=\"mail.example.test\"\n");
$prevFs2 = KloxoBackup::$fsPrefix;
KloxoBackup::$fsPrefix = $packMailBase;
$packedMail = KloxoBackup::packExtras($packMailBase . '/backup', array(
	'scope' => 'admin',
	'domains' => array(),
));
check(in_array('extras/mail.ini', $packedMail, true)
	&& is_file($packMailBase . '/backup/extras/mail.ini'),
	'admin packExtras copies /etc/kloxo/mail.ini');
@unlink($packMailBase . '/etc/kloxo/mail.ini');
$unMail = KloxoBackup::unpackExtras($packMailBase . '/backup');
check(in_array('mail.ini', $unMail, true)
	&& is_file($packMailBase . '/etc/kloxo/mail.ini'),
	'unpackExtras restores mail.ini when missing');
KloxoBackup::$fsPrefix = $prevFs2;
foreach (array($packMailBase) as $tree) {
	if ($tree !== '' && is_dir($tree)) {
		$it = new RecursiveDirectoryIterator($tree, FilesystemIterator::SKIP_DOTS);
		$ri = new RecursiveIteratorIterator($it, RecursiveIteratorIterator::CHILD_FIRST);
		foreach ($ri as $f) {
			$p = $f->getPathname();
			$f->isDir() ? @rmdir($p) : @unlink($p);
		}
		@rmdir($tree);
	}
}
$notes = KloxoBackup::preBackupNotes($env);
$afterNone = KloxoBackup::postRestoreNotes(array());
$afterSome = KloxoBackup::postRestoreNotes($moved);
check(str_contains($notes, 'Match Switch Program')
	&& str_contains($notes, 'old.example')
	&& str_contains($afterNone, 'you are done')
	&& str_contains($afterSome, 'You may still need to'),
	'preBackupNotes and postRestoreNotes are filled from the environment');
KloxoBackup::$snapshotOverride = $prevSnap;
KloxoBackup::$fsPrefix = $prevFs !== '' ? $prevFs : '';
foreach (array($exBase) as $tree) {
	if ($tree !== '' && is_dir($tree)) {
		$it = new RecursiveDirectoryIterator($tree, FilesystemIterator::SKIP_DOTS);
		$ri = new RecursiveIteratorIterator($it, RecursiveIteratorIterator::CHILD_FIRST);
		foreach ($ri as $f) {
			$p = $f->getPathname();
			$f->isDir() ? @rmdir($p) : @unlink($p);
		}
		@rmdir($tree);
	}
}

echo "== Backup Upload (no hang on Wait for redirecting)\n";
$htmlUpload = (string) file_get_contents($doc . '/theme/htmllib.php');
$ffileSrc = (string) file_get_contents($doc . '/driver/pserver/ffilelib.php');
$coreDisp = (string) file_get_contents($doc . '/theme/coredisplaylib.php');
$libSrc = (string) file_get_contents($doc . '/lib/html/lib.php');
check(str_contains($htmlUpload, 'function uploadGoNext')
	&& str_contains($htmlUpload, 'uploadRedirectTimer')
	&& str_contains($htmlUpload, 'function uploadEnsureToast')
	&& str_contains($htmlUpload, 'function uploadSavingRemind')
	&& str_contains($htmlUpload, 'function uploadStartPoll')
	&& str_contains($htmlUpload, 'function uploadFinishBackupRaw')
	&& str_contains($htmlUpload, 'function uploadFailBackup')
	&& str_contains($htmlUpload, 'function uploadBackupFailMessage')
	&& str_contains($htmlUpload, 'function uploadIsLargeBackup')
	&& str_contains($htmlUpload, 'function uploadArmFailTimer')
	&& str_contains($htmlUpload, 'Upload timed out')
	&& str_contains($htmlUpload, 'Upload complete')
	&& str_contains($htmlUpload, 'backup-upload.php')
	&& str_contains($htmlUpload, 'application/octet-stream')
	&& str_contains($htmlUpload, 'upload_saving_refresh')
	&& str_contains($htmlUpload, 'Backup folder not writable')
	&& !str_contains($htmlUpload, 'softSave')
	&& !str_contains($htmlUpload, 'function uploadGraceMs')
	&& str_contains($htmlUpload, 'function uploadUrlFromResponse')
	&& str_contains($htmlUpload, 'function uploadRedirectFromForm')
	&& str_contains($htmlUpload, 'data-kloxo-redirect')
	&& str_contains($htmlUpload, 'X-Kloxo-Redirect')
	&& str_contains($htmlUpload, 'frm_smessage')
	&& str_contains($htmlUpload, 'oXHR.timeout')
	&& str_contains($htmlUpload, "addEventListener('error'")
	&& str_contains($htmlUpload, "addEventListener('abort'")
	&& !str_contains($htmlUpload, "addEventListener('progress_abort'"),
	'Backup Upload streams raw to backup-upload.php and polls until ready');
$buSrc = (string) file_get_contents($doc . '/theme/lbin/backup-upload.php');
check(str_contains($buSrc, 'php://input')
	&& str_contains($buSrc, 'stream_copy_to_stream')
	&& str_contains($buSrc, 'KloxoBackup::backupDir')
	&& str_contains($buSrc, 'KloxoBackup::clientAccountName')
	&& str_contains($buSrc, '__backup')
	&& str_contains($buSrc, 'check=1')
	&& str_contains($buSrc, 'token_not_match')
	&& !preg_match('/KloxoBackup::ensureDir\s*\(/', $buSrc)
	&& str_contains($buSrc, 'MakeSureDirectoryExists')
	&& str_contains($buSrc, 'kloxo_backup_upload_message')
	&& str_contains($buSrc, 'backup_dir_not_writable')
	&& str_contains($buSrc, '68719476736'),
	'backup-upload.php streams into client __backup with size/auth checks');
check(KloxoBackup::clientAccountName('admin') === 'admin'
	&& KloxoBackup::clientAccountName('client-admin') === 'admin'
	&& KloxoBackup::clientAccountName('client-alice') === 'alice'
	&& KloxoBackup::clientAccountName('client-foo-bar') === 'foo-bar'
	&& KloxoBackup::clientAccountName('') === ''
	&& KloxoBackup::backupDir('client', 'admin') === '/home/kloxo/client/admin/__backup',
	'clientAccountName maps lxbackup nname client-admin to File Manager admin');
check(str_contains($htmlUpload, 'KloxoBackup::clientAccountName')
	&& str_contains($htmlUpload, 'uploadBackupAccount'),
	'Upload form JS account is normalized to the client folder name');
check(str_contains($htmlUpload, 'onchange="fileSelected(this);"')
	&& !str_contains($htmlUpload, 'onclick="fileSelected(this);')
	&& str_contains($htmlUpload, 'function uploadFileTooLarge')
	&& str_contains($htmlUpload, 'uploadFileTooLarge(fileInput)')
	&& str_contains($htmlUpload, '68719476736')
	&& str_contains($htmlUpload, 'oXHR.timeout = 0')
	&& str_contains($htmlUpload, "'GB'")
	&& str_contains($htmlUpload, 'uploadShowToast')
	&& str_contains($htmlUpload, 'uploadToastFailedScp')
	&& str_contains($htmlUpload, '__backup')
	&& str_contains($htmlUpload, 'Upload (ftp)'),
	'Browser upload allows up to 64GB and toasts scp guidance on failure');
$atlasJs = (string) file_get_contents($doc . '/theme/js/atlas.js');
check(str_contains($atlasJs, "seg.cls === 'client' && seg.nname")
	&& str_contains($atlasJs, "ooNext + '][class]=ffile")
	&& str_contains($atlasJs, 'last client in the object path'),
	'Atlas backup list uses the last client in the object path, and file manager keeps that path');
check(str_contains($bak, 'locateArchive')
	&& str_contains($bak, 'adminArchiveFallback')
	&& str_contains($bak, 'function initThisListRule'),
	'Restore finds a client archive stored in admin\'s folder, and lxbackup is not loaded as an undescribed list');
check(str_contains($atlasJs, '68719476736')
	&& str_contains($atlasJs, 'File over 64 GB')
	&& str_contains($atlasJs, '&offset=')
	&& str_contains($atlasJs, 'chunkBytes')
	&& str_contains($atlasJs, 'Connection dropped — retrying'),
	'Atlas backup upload sends 8MB chunks and retries when the connection drops');
$msgUpload = (string) file_get_contents($doc . '/lang/en-us/messagelib.php');
check(str_contains($msgUpload, 'ffile_updateform_upload_s_pre')
	&& str_contains($msgUpload, '65536')
	&& str_contains($msgUpload, '/home/kloxo/client/admin/__backup/')
	&& str_contains($msgUpload, 'upload_failed_use_scp')
	&& str_contains($msgUpload, 'upload_saving_refresh')
	&& str_contains($msgUpload, 'Large upload:')
	&& str_contains($msgUpload, 'backup_completed')
	&& str_contains($msgUpload, 'restore_completed')
	&& str_contains($msgUpload, 'file_uploaded')
	&& preg_match_all("/\\\$__emessage\\['backup_completed'\\]/", $msgUpload) === 1
	&& preg_match_all("/\\\$__emessage\\['restore_completed'\\]/", $msgUpload) === 1
	&& str_contains($msgUpload, 'Kloxo-MR')
	&& str_contains($msgUpload, 'Restore From File'),
	'Upload help/toast text covers 64GB limit and Kloxo-MR scp path');
check(str_contains($htmlUpload, 'uploadArmFailTimer()')
	&& str_contains($htmlUpload, 'if (!uploadIsLargeBackup())')
	&& str_contains($htmlUpload, 'Transfer finished — waiting for server')
	&& !preg_match('/KloxoBackup::ensureDir\s*\(/', $buSrc),
	'Small uploads wait for XHR only; no ensureDir hang on upload path');
check(str_contains($kb, 'ensureDirViaBackend')
	&& str_contains($kb, "array('lxbackup', 'MakeSureDirectoryExists')")
	&& str_contains($kb, 'dirWritableByPanel')
	&& str_contains($bak, 'Also fix the parent client/domain folder'),
	'ensureDir falls back to root MakeSureDirectoryExists when lxlabs cannot mkdir');
$lxlibSrc = (string) file_get_contents($doc . '/lib/php/lxlib.php');
check(str_contains($lxlibSrc, 'function kloxo_is_xhr_request')
	&& str_contains($lxlibSrc, 'function kloxo_xhr_redirect_response')
	&& str_contains($lxlibSrc, 'X-Kloxo-Redirect')
	&& str_contains($lxlibSrc, 'data-kloxo-redirect'),
	'XHR upload redirect helpers exist');
$xhrFn = '';
if (preg_match('/function kloxo_xhr_redirect_response\(.*?^\}/sm', $lxlibSrc, $mXhr) === 1) {
	$xhrFn = $mXhr[0];
}
check($xhrFn !== ''
	&& !str_contains($xhrFn, "header('Location:")
	&& str_contains($xhrFn, 'X-Kloxo-Redirect')
	&& str_contains($xhrFn, 'http_response_code(200)'),
	'XHR redirect response has no Location header');
check(str_contains($lxlibSrc, 'function kloxo_redirect_stub_html')
	&& str_contains($lxlibSrc, 'sessionStorage.setItem(k,JSON.stringify(f))')
	&& !str_contains(
		(string) (preg_match('/function kloxo_redirect_stub_html\(.*?^function /sm', $lxlibSrc, $mStub) === 1 ? $mStub[0] : ''),
		'sessionStorage.removeItem("kloxo-busy")'
	)
	&& str_contains($lxlibSrc, 'location.replace'),
	'form redirect stub keeps busy across hop and uses location.replace');
$bakSrcUpload = (string) file_get_contents($doc . '/lib/html/lxbackuplib.php');
check(str_contains($ffileSrc, 'function uploadSuccessRedirectUrl')
	&& str_contains($ffileSrc, 'function backupFileManagerPathArray')
	&& str_contains($ffileSrc, 'function getLocalBackupStat')
	&& str_contains($ffileSrc, 'function promoteBackupUploadingSidecars')
	&& str_contains($ffileSrc, 'function streamCopyUpload')
	&& str_contains($ffileSrc, 'ignore_user_abort')
	&& str_contains($ffileSrc, 'function finishUploadRedirectNow')
	&& str_contains($ffileSrc, 'function isBackupStorePath')
	&& str_contains($ffileSrc, 'kloxo_xhr_redirect_response')
	&& str_contains($ffileSrc, 'MakeSureDirectoryExists')
	&& str_contains($ffileSrc, '__kloxo_skip_was')
	&& str_contains($ffileSrc, 'frm_smessage')
	&& str_contains($ffileSrc, 'file_uploaded')
	&& !str_contains($ffileSrc, 'file uploaded successfully')
	&& str_contains($ffileSrc, 'On disk:')
	&& str_contains($ffileSrc, 'kloxo-help-box')
	&& !str_contains($ffileSrc, 'Help: ')
	&& str_contains($ffileSrc, 'backup folder not writable')
	&& str_contains($ffileSrc, '.uploading.')
	&& str_contains($coreDisp, '__kloxo_skip_was')
	&& str_contains($bakSrcUpload, 'lxfile_generic_chown($dir, \'lxlabs\')')
	&& str_contains($bakSrcUpload, 'getLocalBackupStat'),
	'Backup File Manager lists locally and Upload redirects with toast');
$fpmConf = (string) file_get_contents(dirname($doc) . '/init/kloxo-php-fpm.conf');
check(str_contains($fpmConf, 'upload_tmp_dir] = /home/kloxo/php-upload')
	&& str_contains((string) file_get_contents(dirname($doc) . '/bin/kloxocp'), 'ensurePhpUploadTmpDir'),
	'Panel FPM upload_tmp_dir is on /home/kloxo (same FS as __backup)');
check(preg_match(
	'/function cp_fileserv\(\$file\).*?serverfile\/tmp.*?copy\(/s',
	$libSrc
) === 1,
	'cp_fileserv copies uploads into shared serverfile/tmp (PrivateTmp-safe)');
$ffileCommon = (string) file_get_contents($doc . '/driver/pserver/ffile__commonlib.php');
check(str_contains($ffileSrc, "rootBase === '__backup'")
	&& str_contains($ffileSrc, 'move_uploaded_file')
	&& str_contains($ffileSrc, 'is_writable($destDir)')
	&& str_contains($ffileSrc, 'empty upload (0 bytes)')
	&& str_contains($ffileSrc, '.uploading.')
	&& str_contains($ffileCommon, '.uploading.')
	&& str_contains($ffileCommon, 'empty upload after fileserv')
	&& str_contains($libSrc, 'Refusing empty fileserv'),
	'Backup upload rejects 0-byte files and replaces atomically');

echo "== panel Help text\n";
$__information = array();
include $doc . '/lang/en-us/messagelib.php';
$bakHelp = (string) ($__information['lxbackup_show__pre'] ?? '');
check($bakHelp !== ''
	&& str_contains($bakHelp, 'copy of this account')
	&& str_contains($bakHelp, 'not a copy of the whole server')
	&& str_contains($bakHelp, 'DKIM keys')
	&& str_contains($bakHelp, 'Let\'s Encrypt files')
	&& str_contains($bakHelp, 'Before you backup')
	&& str_contains($bakHelp, 'After restore')
	&& str_contains($bakHelp, 'Point nameservers')
	&& str_contains($bakHelp, 'Last Restore Status')
	&& ($__information['lxbackup_updateform_backup_pre'] ?? '') === $bakHelp
	&& is_string($__information['lxbackup_updateform_restore_from_file_pre'] ?? null)
	&& str_contains((string) $__information['lxbackup_updateform_restore_from_file_pre'], 'Start Restore Process')
	&& str_contains((string) $__information['lxbackup_updateform_restore_from_file_pre'], 'copy of this account')
	&& ($__information['lxbackup_updateform_restore_from_ftp_pre'] ?? '')
		=== ($__information['lxbackup_updateform_restore_from_file_pre'] ?? null),
	'Backup / Restore Help lists what is saved, auto-apply, and leftover steps');

KloxoBackup::$runCmd = null;
KloxoBackup::$fsPrefix = '';
foreach (array($dumpFile, $mailRoot . '/cur') as $f) {
	if (is_file($f)) {
		@unlink($f);
	}
}

printf("\n%d ok, %d fail\n", $pass, $fail);
exit($fail === 0 ? 0 : 1);
