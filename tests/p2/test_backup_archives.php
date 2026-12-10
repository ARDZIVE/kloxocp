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
foreach (array('', '.', '..', '../x', 'a/b', 'a\\b', '.hidden', '-rf', "a\0b", "a\nb", 'x.uploading.123', '_RESTORE_x', str_repeat('a', 201)) as $n) {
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

echo "== endpoint source\n";
$ep = (string) file_get_contents($doc . '/theme/lbin/backup-archives.php');
check(str_contains($ep, 'isCSRFTokenMatch()') && strpos($ep, 'isCSRFTokenMatch()') < strpos($ep, '::delete('), 'delete runs only after the CSRF check');
check(str_contains($ep, 'clientAccountName') && str_contains($ep, 'isAdmin'), 'account is normalised and non-admins are limited to their own');
check(str_contains($ep, 'kloxo_send_download_headers') && str_contains($ep, 'KloxoBackupArchives::resolve'), 'download goes through resolve and the attachment headers');
$up = (string) file_get_contents($doc . '/theme/lbin/backup-upload.php');
check(!str_contains($up, "method_exists(\$login, 'nname')"), 'upload endpoint no longer tests the nname property with method_exists (it refused every upload)');

echo "\n$pass ok, $fail fail\n";
exit($fail > 0 ? 1 : 0);
