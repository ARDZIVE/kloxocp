<?php
/**
 * Clients board mail totals: mailbox count per client and Maildir space.
 * Temp SQLite and a temp vmail tree only.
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

$tmp = sys_get_temp_dir() . '/kloxo-board-mail-' . getmypid();
@mkdir($tmp, 0700, true);
$db = $tmp . '/panel.sqlite';
$vmail = $tmp . '/vmail';
@mkdir($vmail . '/aklor.com/info/Maildir/cur', 0700, true);
@mkdir($vmail . '/aklor.com/postmaster/Maildir/cur', 0700, true);
@mkdir($vmail . '/shop.example/sales/Maildir/cur', 0700, true);
file_put_contents($vmail . '/aklor.com/info/Maildir/cur/msg1', str_repeat('M', 1572864));
file_put_contents($vmail . '/shop.example/sales/Maildir/cur/msg1', str_repeat('S', 262144));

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

$pdo = new PDO('sqlite:' . $db, null, null, [
	PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
	PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);
$pdo->exec('CREATE TABLE domain (nname TEXT, parent_clname TEXT)');
$pdo->exec('CREATE TABLE addondomain (nname TEXT, parent_clname TEXT)');
$pdo->exec('CREATE TABLE mailaccount (nname TEXT, parent_clname TEXT)');
$pdo->exec("INSERT INTO domain VALUES ('aklor.com', 'client-aklorcom')");
$pdo->exec("INSERT INTO domain VALUES ('other.com', 'client-other')");
$pdo->exec("INSERT INTO addondomain VALUES ('shop.example', 'client-aklorcom')");
$pdo->exec("INSERT INTO mailaccount VALUES ('info@aklor.com', 'mmail-aklor.com')");
$pdo->exec("INSERT INTO mailaccount VALUES ('postmaster@aklor.com', 'mmail-aklor.com')");
$pdo->exec("INSERT INTO mailaccount VALUES ('sales@shop.example', 'mmail-shop.example')");
$pdo->exec("INSERT INTO mailaccount VALUES ('bob@other.com', 'mmail-other.com')");
$pdo->exec("INSERT INTO mailaccount VALUES ('../etc/passwd@aklor.com', 'mmail-aklor.com')");
$pdo->exec("INSERT INTO mailaccount VALUES ('admin@localhost', 'mmail-localhost')");

$map = KloxoMailUsage::clientMailboxes($pdo, ['aklorcom', 'other', 'admin', '../x', 'missing']);
check(($map['aklorcom'] ?? null) === ['info@aklor.com', 'postmaster@aklor.com', 'sales@shop.example']
	|| (isset($map['aklorcom']) && count($map['aklorcom']) === 3
		&& in_array('info@aklor.com', $map['aklorcom'], true)
		&& in_array('postmaster@aklor.com', $map['aklorcom'], true)
		&& in_array('sales@shop.example', $map['aklorcom'], true)),
	'aklorcom owns the domain and addon mailboxes', json_encode($map['aklorcom'] ?? null));
check(($map['other'] ?? null) === ['bob@other.com'], 'other owns only its own mailbox', json_encode($map['other'] ?? null));
check(!isset($map['admin']), 'admin is never a board client');
check(!isset($map['../x']), 'a path-like client name is dropped');
check(($map['missing'] ?? null) === [], 'a client with no mailboxes is an empty list');
check(!in_array('../etc/passwd@aklor.com', $map['aklorcom'] ?? [], true), 'an invalid mailbox address is not counted');

KloxoMailUsage::$rootOverride = $vmail;
KloxoMailUsage::resetCache();
$sum = 0.0;
foreach ($map['aklorcom'] as $email) {
	$sum += KloxoMailUsage::mailboxMb($email);
}
check(abs($sum - 1.75) < 0.001, 'aklorcom mail space is 1.50 MB + 0.25 MB', (string) $sum);

$cl = (string) file_get_contents($repo . '/kloxo/httpdocs/lib/client/clientlib.php');
$js = (string) file_get_contents($repo . '/kloxo/httpdocs/theme/js/atlas-clients.js');
$css = (string) file_get_contents($repo . '/kloxo/httpdocs/theme/css/atlas-clients.css');
check(str_contains($cl, "'mails' => self::boardMails"), 'board data includes mails');
check(str_contains($cl, 'boardMailSpace'), 'board measures live mail space');
check(str_contains($js, "meter('Mailboxes', 'mail', acc)"), 'the Clients card draws a Mailboxes meter');
check(str_contains($js, "meter('Mail space', 'mail', sp, fmtMb)"), 'the Clients card draws a Mail space meter');
check(str_contains($js, "ms.appendChild(meter('MySQL'"), 'every card keeps a MySQL meter so the columns line up');
check(str_contains($js, "['Mails', nMail"), 'the hero counts mail accounts');
check(str_contains($css, 'repeat(7, minmax(0, 1fr))') && str_contains($css, 'repeat(8, minmax(0, 1fr))'), 'wide rows use the same seven or eight meter columns');
check(str_contains($css, 'grid-template-areas: "head ms sws acts"'), 'a wide row keeps the meters on the line under the client');
check(str_contains($js, 'cl-site') && str_contains($cl, 'function boardSites'), 'the row names the site the client hosts');

printf("%d passed, %d failed\n", $pass, $fail);
exit($fail === 0 ? 0 : 1);
