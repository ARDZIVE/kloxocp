<?php
/**
 * kloxo_sql_like() on SQLite: `_` and `%` in the value are literal (ESCAPE '!'). The old backslash escape was
 * ignored by SQLite, so a client such as `client-jo_e` never matched: no unread message indicator in the top bar,
 * empty search results. Functions are cut from lxlib.php and run against an in-memory SQLite database.
 */
declare(strict_types=1);

$src = (string) file_get_contents(dirname(__DIR__, 2) . '/kloxo/httpdocs/lib/php/lxlib.php');
foreach (['kloxo_sql_quote', 'kloxo_sql_ident', 'kloxo_sql_like', 'kloxo_sql_eq'] as $fn) {
	if (preg_match('/^function ' . $fn . '\(.*?^\}\n/ms', $src, $m) !== 1) {
		fwrite(STDERR, "cannot find $fn\n");
		exit(2);
	}
	eval($m[0]);
}

$fail = 0;
function check(bool $c, string $d): void
{
	global $fail;
	printf("  %s %s\n", $c ? 'ok  ' : 'FAIL', $d);
	if (!$c) {
		$fail++;
	}
}

$pdo = new PDO('sqlite::memory:');
$pdo->exec('CREATE TABLE smessage (nname TEXT, sent TEXT, readby TEXT)');
$ins = $pdo->prepare('INSERT INTO smessage VALUES (?, ?, ?)');
$ins->execute(['1', ',client-jo_e,', ',,']);
$ins->execute(['2', ',client-joXe,', null]);
$ins->execute(['3', ',client-50%off,', ',,client-50%off,']);
$ins->execute(['4', ",client-o'brien,", ',,']);
$ins->execute(['5', ',client-bang!,', ',,']);

function ids(PDO $pdo, string $where): string
{
	$out = [];
	foreach ($pdo->query('SELECT nname FROM smessage WHERE ' . $where . ' ORDER BY nname') as $r) {
		$out[] = $r['nname'];
	}
	return implode(',', $out);
}

check(ids($pdo, kloxo_sql_like('sent', 'client-jo_e', 'csv')) === '1', 'underscore is literal: client-jo_e matches only itself, not client-joXe');
check(ids($pdo, kloxo_sql_like('sent', 'client-50%off', 'csv')) === '3', 'percent sign is literal');
check(ids($pdo, kloxo_sql_like('sent', "client-o'brien", 'csv')) === '4', 'a quote in the value is quoted, not injected');
check(ids($pdo, kloxo_sql_like('sent', 'client-bang!', 'csv')) === '5', 'the escape character itself is literal');
check(ids($pdo, kloxo_sql_like('sent', 'jo_e', 'contains')) === '1', 'contains mode');
check(ids($pdo, kloxo_sql_like('sent', ',client-jo', 'prefix')) === '1,2', 'prefix mode');
check(ids($pdo, kloxo_sql_like('sent', "' OR 1=1 --", 'csv')) === '', 'an injection attempt in the value matches nothing');
check(kloxo_sql_like('bad field', 'x') === '0 = 1', 'an unsafe column name is refused');

// Unread = sent to me and not read by me (NULL read list counts as unread), as used by the top bar.
$recv = kloxo_sql_like('sent', 'client-jo_e', 'csv');
$read = kloxo_sql_like('readby', 'client-jo_e', 'csv');
check(ids($pdo, "($recv) AND (readby IS NULL OR NOT ($read))") === '1', 'unread message for client-jo_e is found');
$pdo->exec("UPDATE smessage SET readby = ',,client-jo_e,' WHERE nname = '1'");
check(ids($pdo, "($recv) AND (readby IS NULL OR NOT ($read))") === '', 'it is no longer unread once read');
$recv2 = kloxo_sql_like('sent', 'client-joXe', 'csv');
$read2 = kloxo_sql_like('readby', 'client-joXe', 'csv');
check(ids($pdo, "($recv2) AND (readby IS NULL OR NOT ($read2))") === '2', 'a NULL read list counts as unread');

$top = (string) file_get_contents(dirname(__DIR__, 2) . '/kloxo/httpdocs/theme/skin/simplicity/default/topbar_left.php');
check(!str_contains($top, '$total_message_received - $total_message_readby') && str_contains($top, 'text_readby_cmlist IS NULL OR NOT'), 'top bar counts unread directly (sent to me AND not read by me)');

echo $fail === 0 ? "\nall passed\n" : "\n$fail failed\n";
exit($fail === 0 ? 0 : 1);
