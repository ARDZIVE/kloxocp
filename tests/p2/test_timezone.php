<?php
/**
 * The panel timezone (Server > Timezone, pserver.timezone of localhost) drives PHP's default zone, so list
 * dates and the top-bar clock follow it; the OS timezone is never read or written. Temp SQLite DB; no panel.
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

$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$was = date_default_timezone_get();

check(KloxoTimezone::panelName($pdo) === 'UTC', 'no pserver table -> UTC');
$pdo->exec('CREATE TABLE pserver (nname TEXT, timezone TEXT)');
check(KloxoTimezone::panelName($pdo) === 'UTC', 'no localhost row -> UTC');
$pdo->exec("INSERT INTO pserver VALUES ('localhost', '')");
check(KloxoTimezone::panelName($pdo) === 'UTC', 'empty setting -> UTC (OS zone is not consulted)');

$pdo->exec("UPDATE pserver SET timezone = 'Europe/Paris' WHERE nname = 'localhost'");
check(KloxoTimezone::panelName($pdo) === 'Europe/Paris', 'saved Europe/Paris is read');
check(KloxoTimezone::apply($pdo) === 'Europe/Paris' && date_default_timezone_get() === 'Europe/Paris', 'apply() sets the PHP default timezone');
$ts = (new DateTime('2026-12-07 22:23:09', new DateTimeZone('UTC')))->getTimestamp();
check(date('Y/m/d H:i:s', $ts) === '2026/12/07 23:23:09', 'list-style date is printed in the panel zone');

$pdo->exec("UPDATE pserver SET timezone = 'America/New_York' WHERE nname = 'localhost'");
KloxoTimezone::apply($pdo);
check(date('H:i:s', $ts) === '17:23:09', 'changing the setting changes the printed time');

$pdo->exec("UPDATE pserver SET timezone = '../../etc/passwd' WHERE nname = 'localhost'");
check(KloxoTimezone::panelName($pdo) === 'UTC', 'hostile / unknown names fall back to UTC');
$pdo->exec("INSERT INTO pserver VALUES ('other', 'Asia/Tokyo')");
check(KloxoTimezone::panelName($pdo) === 'UTC', 'only the localhost row counts');
date_default_timezone_set($was);

$root = __DIR__ . '/../../kloxo/httpdocs/';
$inc = (string) file_get_contents($root . 'lib/html/include.php');
$lib = (string) file_get_contents($root . 'lib/html/lib.php');
check(preg_match('~storage/bootstrap\.php";\s*\nKloxoTimezone::apply\(\);~', $inc) === 1, 'bootstrap applies the panel timezone right after the storage layer loads');
check(!str_contains($lib, 'date_default_timezone_set("UTC")'), 'auto_update no longer forces UTC');
$clock = (string) file_get_contents($root . 'theme/skin/simplicity/default/js/clock.js');
check(str_contains($clock, 'kloxoClockDelta') && str_contains($clock, 'SERVER time'), 'clock keeps the server-rendered time as its base, not the browser zone');
$lin = (string) file_get_contents($root . 'driver/pserver/pserver__linuxlib.php');
check(!str_contains($lin, '/etc/localtime') && !str_contains($lin, '/etc/timezone'), 'setTimeZone does not touch the OS timezone');
$cls = (string) file_get_contents($root . 'lib/php/kloxo_timezone.php');
check(!str_contains($cls, '/etc/localtime') && !str_contains($cls, "'/etc/timezone"), 'KloxoTimezone does not read the OS timezone');

exit($fail === 0 ? 0 : 1);
