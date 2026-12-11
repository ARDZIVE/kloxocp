<?php
/**
 * Client Information: Domain Name replaces Fax, and a Business Information tab (all optional).
 * Source checks plus the schema statements run on a throw-away SQLite file; the form round trip
 * (save, invalid values, reload) was run in a sandbox panel in headless Chrome.
 */
declare(strict_types=1);

$kroot = dirname(__DIR__, 2) . '/kloxo';
$root = $kroot . '/httpdocs';
$fail = 0;
function check(bool $c, string $d): void
{
	global $fail;
	printf("  %s %s\n", $c ? 'ok  ' : 'FAIL', $d);
	if (!$c) {
		$fail++;
	}
}

$core = (string) file_get_contents($root . '/lib/client/clientcorelib.php');
$cl = (string) file_get_contents($root . '/lib/client/clientlib.php');
$lx = (string) file_get_contents($root . '/lib/php/lxlib.php');
$js = (string) file_get_contents($root . '/theme/js/atlas.js');
$lang = (string) file_get_contents($root . '/lang/en-us/langkeywordlib.php');
$sql = (string) file_get_contents($kroot . '/file/sql/db-structure-update.sql');

$information = (string) substr($core, (int) strpos($core, 'case "information":'), 3600);
check(!str_contains($information, "\$vlist['add_fax']") && str_contains($information, "\$vlist['add_domain']"), 'the Information form has Domain Name and no Fax field');
check(str_contains($core, 'case "business":') && str_contains($core, 'function updateBusiness('), 'Business Information form and its update handler exist');
check(str_contains($cl, 'a=updateform&sa=information') && str_contains($cl, 'a=updateform&sa=business') && str_contains($cl, "=== 'business'"), 'the property list has the two tabs (Personal / Business Information)');
check(str_contains($lx, "return 'Personal Information'") && str_contains($lx, "return 'Business Information'"), 'tab labels are Personal Information and Business Information');
check(str_contains($lang, 'business_email_is_not_valid') && str_contains($lang, 'information_domain_name_is_not_valid'), 'throw messages for the invalid business email / domain name exist');
check(str_contains($js, 'function buildBusinessPage()') && str_contains($js, "markInfoTab('business')") && str_contains($js, "markInfoTab('information')") && !str_contains($js, "bk-notabs'); }\n\t}\n\n\t/* The Personal"), 'atlas.js builds the business page and marks the current tab; the profile page keeps its tabs');

// Schema: every new column is added to `client`, and applying the script twice is harmless.
preg_match_all('/^ALTER TABLE `client` ADD COLUMN IF NOT EXISTS `((?:add_domain|biz_)[a-z_]*)`.*;$/m', $sql, $m);
check(count($m[1]) === 13, 'update.sql adds 13 client columns (add_domain + 12 biz_*): ' . count($m[1]));
require_once $root . '/lib/php/kloxo_sqlite.php';
$file = tempnam(sys_get_temp_dir(), 'kci');
$pdo = KloxoSqlite::open($file, false);
$pdo->exec('CREATE TABLE client (nname TEXT PRIMARY KEY, add_fax TEXT)');
$errors = KloxoSqlite::applyScript($pdo, implode("\n", $m[0]));
$errors2 = KloxoSqlite::applyScript($pdo, implode("\n", $m[0]));
$cols = KloxoSqlite::columns($pdo, 'client');
check($errors === [] && $errors2 === [], 'the ALTER statements apply cleanly, twice');
check(array_diff($m[1], $cols) === [], 'all new columns exist after the migration');
unlink($file);

// Every column has a field description on the Client class and a label.
$desc = (string) file_get_contents($root . '/lang/en-us/desclib.php');
$ok = true;
foreach ($m[1] as $c) {
	if (!str_contains($cl, 'static $__desc_' . $c . ' =')) {
		$ok = false;
		echo "    missing desc: $c\n";
	}
}
check($ok, 'each new column is declared on the Client class');
foreach (['business_information', 'company_name', 'legal_form', 'company_registration_number', 'vat_tax_number', 'share_capital', 'legal_representative', 'business_address', 'postal_code', 'business_email'] as $k) {
	if (!str_contains($desc, '$__description["' . $k . '"]')) {
		$ok = false;
		echo "    missing label: $k\n";
	}
}
check($ok, 'labels exist for the new fields');

// Domain name pattern used by updateInformation.
$re = '/^(?=.{1,253}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z0-9-]{2,63}$/';
check(str_contains($core, $re), 'the domain pattern in updateInformation is the one under test');
check(preg_match($re, 'my-shop.example.com') === 1 && preg_match($re, 'xn--bcher-kva.example') === 1
	&& preg_match($re, 'not a domain') === 0 && preg_match($re, 'localhost') === 0 && preg_match($re, '-a.com') === 0 && preg_match($re, 'a..com') === 0,
	'domain pattern accepts real names and rejects spaces, single labels and bad dots');

echo $fail === 0 ? "\nall passed\n" : "\n$fail failed\n";
exit($fail === 0 ? 0 : 1);
