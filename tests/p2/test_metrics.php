<?php
/**
 * Atlas Home counters: parse a fixture /proc, no live server needed.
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
require_once $doc . '/lib/php/kloxo_metrics.php';

$tmp = sys_get_temp_dir() . '/kloxo-metrics-' . bin2hex(random_bytes(4));
mkdir($tmp . '/net', 0700, true);
mkdir($tmp . '/bk', 0700, true);
file_put_contents($tmp . '/uptime', "3666742.55 14000000.10\n");
file_put_contents($tmp . '/loadavg', "0.31 0.40 0.52 1/312 12345\n");
file_put_contents($tmp . '/cpuinfo', "processor\t: 0\nmodel name\t: x\n\nprocessor\t: 1\nmodel name\t: x\n\nprocessor\t: 2\n\nprocessor\t: 3\n");
file_put_contents($tmp . '/stat', "cpu  1000 50 400 8000 500 10 40 0 0 0\ncpu0 250 12 100 2000 125 2 10 0 0 0\nintr 1\n");
file_put_contents($tmp . '/meminfo', "MemTotal:        8000000 kB\nMemFree:          500000 kB\nMemAvailable:    4900000 kB\nSwapTotal:       1000000 kB\nSwapFree:         900000 kB\n");
file_put_contents($tmp . '/net/dev', "Inter-|   Receive                                                |  Transmit\n face |bytes    packets errs drop fifo frame compressed multicast|bytes    packets errs drop fifo colls carrier compressed\n    lo: 999999 10 0 0 0 0 0 0 999999 10 0 0 0 0 0 0\n  eth0: 5000000 100 0 0 0 0 0 0 2000000 80 0 0 0 0 0 0\n docker0: 77777 1 0 0 0 0 0 0 77777 1 0 0 0 0 0 0\n  eth1: 1000 2 0 0 0 0 0 0 500 2 0 0 0 0 0 0\n");
file_put_contents($tmp . '/bk/old.tar.gz', 'x');
file_put_contents($tmp . '/bk/new.tar.gz', 'y');
touch($tmp . '/bk/old.tar.gz', 1700000000);
touch($tmp . '/bk/new.tar.gz', 1700005000);
file_put_contents($tmp . '/bk/.hidden', 'z');
touch($tmp . '/bk/.hidden', 1800000000);

$m = KloxoMetrics::collect($tmp, '/', $tmp . '/bk');
check($m['ok'] === true && is_float($m['ts']), 'collect returns ok + timestamp');
check($m['uptime'] === 3666742.55, 'uptime parsed');
check($m['load'] === [0.31, 0.4, 0.52], 'load average parsed');
check($m['cores'] === 4, 'cores counted from cpuinfo');
check($m['cpu'] === ['busy' => 1000 + 50 + 400 + 10 + 40, 'total' => 1000 + 50 + 400 + 8000 + 500 + 10 + 40], 'cpu jiffies: busy excludes idle + iowait');
check($m['mem']['total'] === 8000000 * 1024 && $m['mem']['avail'] === 4900000 * 1024, 'meminfo parsed in bytes');
check($m['net'] === ['rx' => 5001000, 'tx' => 2000500], 'net counters skip lo and docker bridges');
check(is_array($m['disk']) && $m['disk']['total'] > 0 && $m['disk']['free'] >= 0, 'disk usage from statvfs');
check($m['backup'] === ['ts' => 1700005000, 'name' => 'new.tar.gz'], 'newest backup file wins; dotfiles ignored');
check(is_int($m['boot']) && abs($m['boot'] - ($m['ts'] - 3666742.55)) < 2, 'boot time derived from uptime');

$empty = KloxoMetrics::collect($tmp . '/nope', '/', $tmp . '/nope');
check($empty['uptime'] === null && $empty['load'] === null && $empty['cpu'] === null && $empty['mem'] === null && $empty['net'] === null && $empty['backup'] === null && $empty['boot'] === null,
	'missing /proc (macOS, containers) gives nulls, not errors');
check(KloxoMetrics::lastBackup($tmp . '/bk/old.tar.gz') === null, 'a file is not a backup folder');

// Endpoint source invariants
$ep = (string) file_get_contents($doc . '/theme/lbin/atlas-metrics.php');
check(str_contains($ep, 'isAdmin') && str_contains($ep, 'http_response_code(403)') && str_contains($ep, 'no-store'), 'endpoint is admin-only, 403 otherwise, not cacheable');
check(str_contains($ep, "include_once 'lib/php/kloxo_backup.php'"), 'endpoint loads KloxoBackup itself (it is not autoloaded; without it Last backup always read None yet)');
check(!preg_match('/\b(exec|shell_exec|system|passthru|proc_open|popen)\s*\(/', (string) file_get_contents($doc . '/lib/php/kloxo_metrics.php')), 'metrics class runs no processes');

foreach (glob($tmp . '/bk/{,.}*', GLOB_BRACE) ?: [] as $f) { if (is_file($f)) { unlink($f); } }
foreach (glob($tmp . '/net/*') ?: [] as $f) { unlink($f); }
foreach (glob($tmp . '/*') ?: [] as $f) { if (is_file($f)) { unlink($f); } }
@rmdir($tmp . '/bk'); @rmdir($tmp . '/net'); @rmdir($tmp);

printf("\n%d passed, %d failed\n", $pass, $fail);
exit($fail > 0 ? 1 : 0);
