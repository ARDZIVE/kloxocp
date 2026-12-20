<?php
/**
 * KloxoBackupArchives: list / resolve / delete of archives in one folder, plus source
 * checks of the lbin endpoint (CSRF on delete, per-account access, name checks).
 * php-cli only. NOT covered: the endpoint over HTTP with a real session (checked by hand in a sandbox panel).
 */
declare(strict_types=1);

$pass = 0;
$fail = 0;
function check(bool $c, string $d): void
{
	global $pass, $fail;
	if ($c) { $pass++; printf("  ok   %s\n", $d); } else { $fail++; printf("  FAIL %s\n", $d); }
}

$doc = dirname(__DIR__, 2) . '/kloxo/httpdocs';
require_once $doc . '/lib/php/kloxo_backup_archives.php';

echo "== safeName\n";
foreach (array('a.tgz', 'kloxo-admin-2026-12-10-1200.tgz', 'with space.tar.gz') as $n) {
	check(KloxoBackupArchives::safeName($n) === $n, "accepts $n");
}
foreach (array('', '.', '..', '../x', 'a/b', 'a\\b', '.hidden', '-rf', "a\0b", "a\nb", 'x.uploading.123', 'a.tgz.partial', '_RESTORE_x', str_repeat('a', 201)) as $n) {
	check(KloxoBackupArchives::safeName($n) === null, 'rejects ' . json_encode($n));
}

echo "== listDir / resolve / delete\n";
$base = sys_get_temp_dir() . '/kloxo-arch-' . bin2hex(random_bytes(4));
$dir = $base . '/in';
mkdir($dir, 0700, true);
file_put_contents($dir . '/old.tgz', 'old');
touch($dir . '/old.tgz', time() - 5000);
file_put_contents($dir . '/new.tgz', 'newer!');
file_put_contents($dir . '/.hidden', 'x');
file_put_contents($dir . '/f.uploading.1', 'x');
file_put_contents($dir . '/new.tgz.partial', 'partial');
mkdir($dir . '/sub');
file_put_contents($base . '/secret.txt', 'secret');
$linkOk = @symlink($base . '/secret.txt', $dir . '/link.tgz');

$list = KloxoBackupArchives::listDir($dir);
$names = array_map(static fn(array $r): string => $r['name'], $list);
check($names === array('new.tgz', 'old.tgz'), 'lists files newest first, skips hidden, partial, directories: ' . implode(',', $names));
check(($list[0]['size'] ?? 0) === 6, 'size is reported');
if ($linkOk) {
	check(!in_array('link.tgz', $names, true), 'symlinks are not listed');
	check(KloxoBackupArchives::resolve($dir, 'link.tgz') === null, 'a symlink does not resolve');
	$d = KloxoBackupArchives::delete($dir, 'link.tgz');
	check($d['ok'] === false && is_file($base . '/secret.txt'), 'a symlink cannot be deleted and its target stays');
}
check(KloxoBackupArchives::listDir($base . '/missing') === array(), 'missing folder lists nothing');
check(KloxoBackupArchives::resolve($dir, 'new.tgz') === realpath($dir) . '/new.tgz', 'resolve returns the real path');
check(KloxoBackupArchives::resolve($dir, '../secret.txt') === null, 'resolve refuses ..');
check(KloxoBackupArchives::resolve($dir, 'sub') === null, 'resolve refuses a directory');
check(KloxoBackupArchives::resolve($dir, 'nope.tgz') === null, 'resolve refuses a missing file');

$d = KloxoBackupArchives::delete($dir, '../secret.txt');
check($d['ok'] === false && is_file($base . '/secret.txt'), 'delete refuses ..');
$d = KloxoBackupArchives::delete($dir, 'old.tgz');
check($d['ok'] === true && !is_file($dir . '/old.tgz'), 'delete removes the archive');
$d = KloxoBackupArchives::delete($dir, 'old.tgz');
check($d['ok'] === false && $d['error'] === 'not_found', 'deleting twice says not_found');

echo "== chunked upload\n";
$chunkDir = $base . '/chunks';
mkdir($chunkDir, 0700, true);
$payload = 'abcdefghij'; // 10 bytes, three chunks
$send = static function (string $bytes) {
	$fh = fopen('php://memory', 'rb+');
	fwrite($fh, $bytes);
	rewind($fh);

	return $fh;
};
$a = KloxoBackupArchives::writeChunk($chunkDir, 'arch.tgz', 0, $send('abcd'), 4, 10);
check($a['ok'] === true && $a['complete'] === false && $a['size'] === 4, 'first chunk stores the prefix');
check(KloxoBackupArchives::partialSize($chunkDir, 'arch.tgz') === 4, 'partial size is the prefix');
check(KloxoBackupArchives::listDir($chunkDir) === [], 'a .partial file is not an archive');
$gap = KloxoBackupArchives::writeChunk($chunkDir, 'arch.tgz', 2, $send('xx'), 2, 10);
check($gap['ok'] === false && $gap['error'] === 'resume' && $gap['size'] === 4, 'a chunk that skips ahead returns the stored size');
$b = KloxoBackupArchives::writeChunk($chunkDir, 'arch.tgz', 4, $send('ef'), 2, 10);
check($b['ok'] === true && $b['size'] === 6 && $b['complete'] === false, 'second chunk continues at the stored size');
$short = fopen('php://memory', 'rb+');
fwrite($short, 'g');
rewind($short);
$c = KloxoBackupArchives::writeChunk($chunkDir, 'arch.tgz', 6, $short, 3, 10);
fclose($short);
check($c['ok'] === true && $c['complete'] === false && $c['size'] === 7, 'a short body keeps the bytes that arrived');
$dch = KloxoBackupArchives::writeChunk($chunkDir, 'arch.tgz', 7, $send('hij'), 3, 10);
check($dch['ok'] === true && $dch['complete'] === true && $dch['size'] === 10, 'last chunk renames the partial to the archive');
check(file_get_contents($chunkDir . '/arch.tgz') === $payload, 'the archive is the chunks in order');
check(!is_file($chunkDir . '/arch.tgz.partial'), 'the partial file is gone after the last chunk');
$again = KloxoBackupArchives::writeChunk($chunkDir, 'arch.tgz', 0, $send('ZZ'), 2, 2);
check($again['ok'] === true && $again['complete'] === true && file_get_contents($chunkDir . '/arch.tgz') === 'ZZ', 'offset 0 replaces the previous archive');
$big = KloxoBackupArchives::writeChunk($chunkDir, 'arch.tgz', 0, $send('x'), KloxoBackupArchives::CHUNK_MAX + 1, KloxoBackupArchives::CHUNK_MAX + 1);
check($big['ok'] === false && $big['error'] === 'size_mismatch', 'a chunk over 32MB is refused');
$bad = KloxoBackupArchives::writeChunk($chunkDir, '../x.tgz', 0, $send('x'), 1, 1);
check($bad['ok'] === false && $bad['error'] === 'invalid_file_name' && file_get_contents($chunkDir . '/arch.tgz') === 'ZZ', 'a chunk name cannot leave the folder');
file_put_contents($chunkDir . '/held.tgz.partial', 'hello');
check(KloxoBackupArchives::finishPartial($chunkDir, 'held.tgz', 5) === true && file_get_contents($chunkDir . '/held.tgz') === 'hello', 'a finished partial is renamed when the connection dropped before rename');
check(KloxoBackupArchives::finishPartial($chunkDir, 'held.tgz', 4) === false, 'finishPartial refuses a different length');

echo "== account token and misplaced archive\n";
check(KloxoBackupArchives::nameBelongsToAccount('kloxomr70-scheduled-armcath-2026-Nov-16-1794851010.tgz', 'armcath'),
	'a scheduled archive name belongs to the client token');
check(!KloxoBackupArchives::nameBelongsToAccount('kloxomr70-scheduled-armcath-2026-Nov-16-1794851010.tgz', 'arm'),
	'a shorter name is not a token of armcath');
check(!KloxoBackupArchives::nameBelongsToAccount('admin-backup.tgz', 'armcath'),
	'an admin archive without the client token stays out of the client list');

require_once $doc . '/lib/php/kloxo_backup.php';
$home = sys_get_temp_dir() . '/kloxo-loc-' . bin2hex(random_bytes(4));
KloxoBackup::$fsPrefix = $home;
$clientDir = $home . '/home/kloxo/client/armcath/__backup';
$adminDir = $home . '/home/kloxo/client/admin/__backup';
mkdir($clientDir, 0700, true);
mkdir($adminDir, 0700, true);
$arch = 'kloxomr70-scheduled-armcath-2026-Nov-16-1794851010.tgz';
file_put_contents($adminDir . '/' . $arch, 'archive');
check(KloxoBackup::locateArchive('armcath', $arch, false) === null,
	'a client restore does not read admin\'s folder');
$found = KloxoBackup::locateArchive('armcath', $arch, true);
check($found === realpath($adminDir . '/' . $arch),
	'an admin restore finds the client archive stored in admin\'s folder');
file_put_contents($clientDir . '/' . $arch, 'client-copy');
check(KloxoBackup::locateArchive('armcath', $arch, true) === realpath($clientDir . '/' . $arch),
	'the client folder wins when both folders have the archive');
check(KloxoBackup::locateArchive('armcath', '../secret.tgz', true) === null, 'a parent path is refused');
KloxoBackup::$fsPrefix = '';
foreach (array($clientDir . '/' . $arch, $adminDir . '/' . $arch) as $f) {
	@unlink($f);
}

echo "== endpoint source\n";
$ep = (string) file_get_contents($doc . '/theme/lbin/backup-archives.php');
check(str_contains($ep, 'isCSRFTokenMatch()') && str_contains($ep, 'kloxo_archives_csrf_ok') && strpos($ep, 'kloxo_archives_csrf_ok()') < strpos($ep, '::delete('), 'delete runs only after the CSRF check');
check(str_contains($ep, 'HTTP_X_KLOXO_TOKEN') && str_contains($ep, 'array_merge($_GET, $_POST)'), 'empty-body delete reads the token header and the query fields');
check(str_contains($ep, 'clientAccountName') && str_contains($ep, 'isAdmin'), 'account is normalised and non-admins are limited to their own');
check(str_contains($ep, 'nameBelongsToAccount') && str_contains($ep, "backupDir('client', 'admin')"),
	'admin viewing a client also sees that client\'s archive when it was stored in admin\'s folder');
check(str_contains($ep, 'kloxo_send_download_headers') && str_contains($ep, 'KloxoBackupArchives::resolve'), 'download goes through resolve and the attachment headers');
$up = (string) file_get_contents($doc . '/theme/lbin/backup-upload.php');
check(!str_contains($up, "method_exists(\$login, 'nname')"), 'upload endpoint no longer tests the nname property with method_exists (it refused every upload)');

echo "\n$pass ok, $fail fail\n";
exit($fail > 0 ? 1 : 0);
