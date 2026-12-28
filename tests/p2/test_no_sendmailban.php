<?php
/**
 * Sendmail Ban is gone. The list lived only in the panel database;
 * the Exim driver had no control file to write, so a ban never reached mail.
 * Source checks (php-cli).
 */
declare(strict_types=1);

$root = dirname(__DIR__, 2);
$http = $root . '/kloxo/httpdocs';
$fail = 0;

function check(bool $c, string $d): void
{
	global $fail;
	printf("  %s %s\n", $c ? 'ok  ' : 'FAIL', $d);
	if (!$c) {
		$fail++;
	}
}

check(!is_file($http . '/lib/php/sendmailbanlib.php'), 'sendmailbanlib.php removed');

$scan = [
	$http . '/lib/define.php',
	$http . '/lib/client/clientlib.php',
	$http . '/lang/en-us/desclib.php',
	$http . '/lang/en-us/messagelib.php',
	$http . '/theme/js/atlas-home.js',
	$http . '/theme/js/atlas-icons.js',
];
foreach ($scan as $path) {
	$src = is_file($path) ? (string) file_get_contents($path) : '';
	check($src !== '' && !preg_match('/sendmailban|Sendmail to ban/i', $src), basename($path) . ' has no Sendmail Ban');
}

$client = (string) file_get_contents($http . '/lib/client/clientlib.php');
check(!str_contains($client, 'a=list&c=sendmailban'), 'client Home has no Sendmail Ban tile');
check(str_contains($client, 'a=list&c=dnsslave'), 'client Home still has Secondary/Slave DNS');

putenv('KLOXO_ROOT=' . $root . '/kloxo');
$_SERVER['DOCUMENT_ROOT'] = $http;
chdir($http);
include_once $http . '/lib/html/include.php';
check(!class_exists('sendmailban') && !class_exists('Sendmailban'), 'Sendmailban class is gone');
$cli = new Client(null, 'localhost', 'admin');
$cli->nname = 'admin';
$typed = '';
try {
	$cli->getList('sendmailban');
} catch (Throwable $e) {
	$typed = $e->getMessage();
}
check($typed === 'This page has been removed.', 'typed-in Sendmail Ban URL refuses with a plain message');

exit($fail === 0 ? 0 : 1);
