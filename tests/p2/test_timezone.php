<?php
/**
 * PHP follows the system timezone (Server > Timezone) so list dates match the top-bar clock.
 * Fake /etc tree; no panel.
 */
declare(strict_types=1);

require __DIR__ . '/../../kloxo/httpdocs/lib/php/kloxo_timezone.php';

$fail = 0;
function check(bool $c, string $d): void
{
	global $fail;
	printf("  %s %s\n", $c ? 'ok  ' : 'FAIL', $d);
	if (!$c) {
		$fail++;
	}
}

$tmp = sys_get_temp_dir() . '/kloxo-tz-' . getmypid();
@mkdir($tmp . '/etc', 0777, true);
@mkdir($tmp . '/usr/share/zoneinfo/Europe', 0777, true);
KloxoTimezone::$fsPrefix = $tmp;

check(KloxoTimezone::systemName() === 'UTC', 'no /etc/localtime or /etc/timezone -> UTC');

symlink($tmp . '/usr/share/zoneinfo/Europe/Paris', $tmp . '/etc/localtime');
check(KloxoTimezone::systemName() === 'Europe/Paris', '/etc/localtime symlink -> Europe/Paris');

unlink($tmp . '/etc/localtime');
file_put_contents($tmp . '/etc/timezone', "America/New_York\n");
check(KloxoTimezone::systemName() === 'America/New_York', '/etc/timezone file used when there is no symlink');

symlink($tmp . '/usr/share/zoneinfo/Europe/Paris', $tmp . '/etc/localtime');
check(KloxoTimezone::systemName() === 'Europe/Paris', 'symlink wins over /etc/timezone');

unlink($tmp . '/etc/localtime');
symlink($tmp . '/usr/share/zoneinfo/Not/AZone', $tmp . '/etc/localtime');
file_put_contents($tmp . '/etc/timezone', "../../etc/passwd\n");
check(KloxoTimezone::systemName() === 'UTC', 'unknown / hostile names fall back to UTC');

unlink($tmp . '/etc/localtime');
file_put_contents($tmp . '/etc/timezone', "Europe/Paris\n");
$was = date_default_timezone_get();
$name = KloxoTimezone::apply();
check($name === 'Europe/Paris' && date_default_timezone_get() === 'Europe/Paris', 'apply() sets the PHP default timezone');
$ts = (new DateTime('2026-12-07 22:23:09', new DateTimeZone('UTC')))->getTimestamp();
// 22:23:09 UTC is 23:23:09 in Paris: the list prints the zone chosen in the panel
check(date('Y/m/d H:i:s', $ts) === '2026/12/07 23:23:09', 'list-style date is printed in the system zone, not UTC');
date_default_timezone_set($was);

$inc = (string) file_get_contents(__DIR__ . '/../../kloxo/httpdocs/lib/html/include.php');
$lib = (string) file_get_contents(__DIR__ . '/../../kloxo/httpdocs/lib/html/lib.php');
check(str_contains($inc, 'KloxoTimezone::apply();'), 'bootstrap applies the system timezone');
check(!str_contains($lib, 'date_default_timezone_set("UTC")'), 'auto_update no longer forces UTC');
$clock = (string) file_get_contents(__DIR__ . '/../../kloxo/httpdocs/theme/skin/simplicity/default/js/clock.js');
check(str_contains($clock, 'kloxoClockDelta') && str_contains($clock, 'SERVER time'), 'clock keeps the server-rendered time as its base, not the browser zone');
$lin = (string) file_get_contents(__DIR__ . '/../../kloxo/httpdocs/driver/pserver/pserver__linuxlib.php');
check(str_contains($lin, "/etc/timezone"), 'setTimeZone also writes /etc/timezone');

exec('rm -rf ' . escapeshellarg($tmp));
exit($fail === 0 ? 0 : 1);
