<?php
declare(strict_types=1);

/**
 * Pinned menu items are stored per account in panel.sqlite, not in the browser.
 * php-cli only.
 */

$doc = dirname(__DIR__, 2) . '/kloxo/httpdocs';
require_once $doc . '/lib/php/kloxo_pins.php';

$fail = 0;
$ok = 0;

function check(bool $cond, string $msg): void
{
	global $fail, $ok;
	if ($cond) {
		echo "  ok   $msg\n";
		$ok++;
	} else {
		echo "  FAIL $msg\n";
		$fail++;
	}
}

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$none = KloxoPins::read($pdo, 'admin');
check($none['saved'] === false && $none['pins'] === [], 'an account with no row is not saved');

$a = ['server|Configure|Services', 'security||UFW Firewall'];
check(KloxoPins::write($pdo, 'admin', $a), 'admin pins are written');
$got = KloxoPins::read($pdo, 'admin');
check($got['saved'] === true && $got['pins'] === $a, 'admin pins are read back in order');

check(KloxoPins::write($pdo, 'bob', ['task||Cron Tasks']), 'another account can store its own list');
check(KloxoPins::read($pdo, 'admin')['pins'] === $a, 'bob\'s list does not replace admin\'s');
check(KloxoPins::read($pdo, 'bob')['pins'] === ['task||Cron Tasks'], 'bob reads only his own list');

check(KloxoPins::write($pdo, 'admin', []), 'unpinning everything is a real save');
$empty = KloxoPins::read($pdo, 'admin');
check($empty['saved'] === true && $empty['pins'] === [], 'an empty list stays empty and is not "never saved"');

$dirty = [
	'server|Configure|Services',
	'server|Configure|Services',
	"bad\nkey",
	'<script>',
	str_repeat('x', 181),
	42,
	'basic||SQL Manager',
];
check(KloxoPins::write($pdo, 'admin', $dirty), 'a dirty list is still stored');
check(KloxoPins::read($pdo, 'admin')['pins'] === ['server|Configure|Services', 'basic||SQL Manager'], 'duplicates, controls, tags and over-long keys are dropped');

$home = [
	'server|Configure|Services',
	['k' => 'home|Basic|SQL Manager', 'label' => 'SQL Manager', 'href' => '/thirdparty/phpMyAdmin/kloxo-signon.php', 'form' => '', 'target' => '_blank'],
	['k' => 'home|Administration|Login As', 'label' => 'Login As', 'href' => '', 'form' => 'dologin'],
	['k' => 'home|Basic|Bad', 'label' => 'Bad', 'href' => 'https://evil.example/', 'form' => ''],
	['k' => 'home|Basic|Slash', 'label' => 'Slash', 'href' => '//evil.example/', 'form' => ''],
	['k' => 'not-home|Basic|SQL Manager', 'label' => 'SQL Manager', 'href' => '/x', 'form' => ''],
	['k' => 'home|Basic|Empty', 'label' => 'Empty', 'href' => '', 'form' => ''],
	['k' => 'home|Basic|Top', 'label' => 'Top', 'href' => '/display.php', 'form' => '', 'target' => '_top'],
];
check(KloxoPins::write($pdo, 'admin', $home), 'a Home-only pin is stored with the menu pins');
check(KloxoPins::read($pdo, 'admin')['pins'] === [
	'server|Configure|Services',
	['k' => 'home|Basic|SQL Manager', 'label' => 'SQL Manager', 'href' => '/thirdparty/phpMyAdmin/kloxo-signon.php', 'form' => '', 'target' => '_blank'],
	['k' => 'home|Administration|Login As', 'label' => 'Login As', 'href' => '', 'form' => 'dologin', 'target' => ''],
	['k' => 'home|Basic|Top', 'label' => 'Top', 'href' => '/display.php', 'form' => '', 'target' => ''],
], 'Home-only pins keep a same-origin path or form name; off-site and incomplete objects are dropped');

check(KloxoPins::account('../admin') === '' && KloxoPins::write($pdo, '../admin', ['x']) === false, 'an account name cannot leave its row');

$js = (string) file_get_contents($doc . '/theme/js/atlas.js');
$html = (string) file_get_contents($doc . '/theme/htmllib.php');
$ep = (string) file_get_contents($doc . '/theme/lbin/atlas-pins.php');
check(str_contains($html, 'kloxo_pins_island()'), 'every Atlas page prints the account pin list');
check(str_contains($js, "getElementById('kloxo-pins')") && str_contains($js, '/theme/lbin/atlas-pins.php'), 'the menu reads the island and posts changes');
check(str_contains($js, 'localStorage.removeItem(PINS_KEY)') && !str_contains($js, 'localStorage.setItem(PINS_KEY'), 'the browser copy is not written any more');
check(str_contains($ep, 'isCSRFTokenMatch') && str_contains($ep, '$login->nname') && !str_contains($ep, "\$_POST['account']") && !str_contains($ep, '$_POST["account"]'), 'the save uses the logged-in account and the panel token');

echo "\n$ok passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
