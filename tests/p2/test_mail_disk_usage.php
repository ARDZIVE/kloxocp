<?php
/**
 * Mailbox disk usage: measure Dovecot Maildirs and stop the Mail Accounts
 * list from always printing 0.00. Temp tree only; not a live /var/vmail walk.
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
function check(bool $c, string $d, string $x = ''): void
{
	$c ? ok($d) : bad($d, $x);
}

$repo = dirname(__DIR__, 2);
require $repo . '/kloxo/httpdocs/lib/php/kloxo_mailusage.php';

$tmp = sys_get_temp_dir() . '/kloxo-mailusage-' . getmypid();
$vmail = $tmp . '/vmail';
@mkdir($vmail . '/aklor.com/info/Maildir/cur', 0700, true);
@mkdir($vmail . '/aklor.com/info/Maildir/new', 0700, true);
@mkdir($vmail . '/aklor.com/info/Maildir/tmp', 0700, true);
@mkdir($vmail . '/aklor.com/emptybox/Maildir/cur', 0700, true);

register_shutdown_function(static function () use ($tmp): void {
	if (!is_dir($tmp)) {
		return;
	}
	$it = new RecursiveIteratorIterator(
		new RecursiveDirectoryIterator($tmp, FilesystemIterator::SKIP_DOTS),
		RecursiveIteratorIterator::CHILD_FIRST
	);
	foreach ($it as $f) {
		$f->isDir() && !$f->isLink() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
	}
	@rmdir($tmp);
});

$payload = str_repeat('M', 1572864); // 1.50 MiB
file_put_contents($vmail . '/aklor.com/info/Maildir/cur/msg1', $payload);
file_put_contents($vmail . '/aklor.com/emptybox/Maildir/cur/.keep', '');

$outside = $tmp . '/outside.bin';
file_put_contents($outside, str_repeat('X', 1048576));
@symlink($outside, $vmail . '/aklor.com/info/Maildir/cur/escape');

KloxoMailUsage::$rootOverride = $vmail;
KloxoMailUsage::resetCache();

check(KloxoMailUsage::validEmail('info@aklor.com'), 'plain mailbox address is accepted');
check(!KloxoMailUsage::validEmail('../etc/passwd@aklor.com'), 'path traversal in the local part is rejected');
check(!KloxoMailUsage::validEmail('info@aklor.com/../../etc'), 'path traversal in the domain is rejected');
check(KloxoMailUsage::mailboxHomes('nope') === [], 'invalid address has no home');

$bytes = KloxoMailUsage::mailboxBytes('info@aklor.com');
check($bytes !== null && $bytes >= 1572864 && $bytes < 1572864 + 4096, 'info@ size counts the message and skips the symlink', (string) $bytes);

$mb = KloxoMailUsage::mailboxMb('info@aklor.com');
check($mb === 1.5, 'info@ usage is 1.50 MB', (string) $mb);

$empty = KloxoMailUsage::mailboxMb('emptybox@aklor.com');
check($empty === 0.0, 'empty mailbox is 0.00 MB', (string) $empty);

$missing = KloxoMailUsage::mailboxMb('nobody@aklor.com');
check($missing === 0.0, 'missing mailbox directory is 0.00 MB', (string) $missing);

$map = KloxoMailUsage::usageMap([
	'mailaccount-info@aklor.com' => ['nname' => 'info@aklor.com'],
	'mailaccount-emptybox@aklor.com' => ['nname' => 'emptybox@aklor.com'],
]);
check(($map['mailaccount-info@aklor.com'] ?? null) === 1.5, 'usageMap keys by clname and reports 1.50');
check(($map['mailaccount-emptybox@aklor.com'] ?? null) === 0.0, 'usageMap reports the empty mailbox as 0');

KloxoMailUsage::$rootOverride = $tmp . '/missing-root';
KloxoMailUsage::resetCache();
check(KloxoMailUsage::mailboxBytes('info@aklor.com') === null, 'unreadable store returns null, not a fake zero');
check(KloxoMailUsage::liveMb('info@aklor.com') === null, 'liveMb is null when the store cannot be read');

$mail = (string) file_get_contents($repo . '/kloxo/httpdocs/driver/mmail/mailaccountlib.php');
$html = (string) file_get_contents($repo . '/kloxo/httpdocs/theme/htmllib.php');
$inc = (string) file_get_contents($repo . '/kloxo/httpdocs/lib/html/include.php');
$cq = (string) file_get_contents($repo . '/kloxo/bin/collectquota.php');

check(str_contains($inc, 'kloxo_mailusage.php'), 'panel include loads KloxoMailUsage');
check(str_contains($mail, 'KloxoMailUsage::usageMap'), 'findTotalUsage measures Maildirs');
check(!str_contains($mail, 'Mailaccdisk_usage", $nname)'), 'findTotalUsage no longer calls a missing driver method');
check(str_contains($mail, 'function Mailaccdisk_usage'), 'Mailaccdisk_usage is implemented');
check(str_contains($mail, '__var_maildisk_usage'), 'getQuotamaildisk_usage reads the collectquota cache name');
check(!str_contains($mail, '__var_mdiskusage'), 'the old mdiskusage cache name is gone');
check(str_contains($html, "Mailaccount::applyLiveDiskUsage(\$obj_list)"), 'Mail Accounts list overlays live usage');
check(str_contains($html, "\$qrname === 'maildisk_usage'"), 'quota cells refresh mail disk usage');
check(str_contains($html, 'number_format((float) $val, 2, \'.\', \',\')'), 'quota used amount keeps fractional MB');
check(!str_contains($html, 'number_format((int)$val, 2'), 'quota used amount is not truncated to an integer');
check(str_contains($cq, "\$class === 'mailaccount'") && str_contains($cq, "getSyncClass(null, \$k, 'smtp')"),
	'collectquota falls back to the SMTP driver when pg_mailaccount is unset');

printf("%d passed, %d failed\n", $pass, $fail);
exit($fail === 0 ? 0 : 1);
