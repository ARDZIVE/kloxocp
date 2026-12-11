<?php
/**
 * Toast text: the value carried by a redirect is HTML-escaped (HtmlLib::redirectQueryValue), so quotes from a tool's
 * own error (mysqldump's  "Unknown database 'x'") showed as &quot; / &#039;. kloxo_toast_plain() now decodes the value
 * once and drops angle brackets. Also: Backup Now on a database that MariaDB does not have says so.
 * kloxo_toast_plain() is cut from lxlib.php and run with stubs.
 */
declare(strict_types=1);

$root = dirname(__DIR__, 2) . '/kloxo/httpdocs';
$src = (string) file_get_contents($root . '/lib/php/lxlib.php');
if (preg_match('/^function kloxo_toast_plain\(.*?^\}\n/ms', $src, $m) !== 1) {
	fwrite(STDERR, "cannot find kloxo_toast_plain\n");
	exit(2);
}
function kloxo_string($s) { return (string) $s; }
function kloxo_toast_humanize_key($k) { return ucfirst(str_replace('_', ' ', (string) $k)); }
eval($m[0]);

$fail = 0;
function check(bool $c, string $d): void
{
	global $fail;
	printf("  %s %s\n", $c ? 'ok  ' : 'FAIL', $d);
	if (!$c) {
		$fail++;
	}
}

$t = kloxo_toast_plain('could_not_connect_to_db', 'mysqldump: Got error: 1049: &quot;Unknown database &#039;mesrob_db&#039;&quot; when selecting the database');
check(str_contains($t, "\"Unknown database 'mesrob_db'\""), 'escaped quotes in the value come out as real quotes: ' . $t);
check(!str_contains($t, '&quot;') && !str_contains($t, '&#039;'), 'no entity text is left');

$x = kloxo_toast_plain('could_not_connect_to_db', '&lt;/script&gt;&lt;img src=x onerror=alert(1)&gt;');
check(!str_contains($x, '<') && !str_contains($x, '>'), 'angle brackets are never rebuilt from entities: ' . $x);
$y = kloxo_toast_plain('could_not_connect_to_db', '<b>bold</b> &amp; plain');
check(!str_contains($y, '<b>') && str_contains($y, '& plain'), 'tags are stripped, &amp; decoded: ' . $y);
check(kloxo_toast_plain('updated_successfully', 'ok') !== '', 'a normal key/value still works');

$dd = (string) file_get_contents($root . '/driver/pserver/ddatabaselib.php');
$lang = (string) file_get_contents($root . '/lang/en-us/langkeywordlib.php');
check(str_contains($dd, "preg_match('/\\b1049\\b|Unknown database/i', \$lastErr)") && str_contains($dd, "getThrow('database_missing_on_server')"), 'Backup Now maps MariaDB error 1049 to a clear message');
check(str_contains($lang, '$__throw["database_missing_on_server"]'), 'the message exists');

echo $fail === 0 ? "\nall passed\n" : "\n$fail failed\n";
exit($fail === 0 ? 0 : 1);
