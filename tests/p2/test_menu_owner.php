<?php
/**
 * Menu: a domain opened directly (frm_o_o[0] = domain) still offers the two
 * Kloxo-MR links (viewer / owning client). Runs kloxo_menu_domain_owner() from
 * menu.php against a fake Sqlite class, plus source checks.
 */
declare(strict_types=1);

$menu = dirname(__DIR__, 2) . '/kloxo/httpdocs/theme/skin/simplicity/default/menu.php';
$src = (string) file_get_contents($menu);
$fail = 0;
function check(bool $c, string $d): void
{
	global $fail;
	printf("  %s %s\n", $c ? 'ok  ' : 'FAIL', $d);
	if (!$c) {
		$fail++;
	}
}

class Sqlite
{
	public static array $rows = [];
	public function __construct($a, $b) {}
	public function getRowsWhere(string $w, ?array $l = null)
	{
		foreach (self::$rows as $name => $parent) {
			if ($w === "nname = '$name'") {
				return [['parent_clname' => $parent]];
			}
		}
		return null;
	}
}
function kloxo_sql_eq($f, $v): string
{
	return $f . " = '" . $v . "'";
}

preg_match('/if \(!function_exists\(\'kloxo_menu_domain_owner\'\)\) \{.*?\n\}\n/s', $src, $m);
check(isset($m[0]), 'helper found in menu.php');
eval('?><?php ' . $m[0]);

$login = new stdClass();
$login->nname = 'admin';
Sqlite::$rows = ['w1.test.com' => 'client-alice', 'mine.test.com' => 'client-admin', 'odd.test.com' => 'client-a/b', 'x.test.com' => 'domain-foo'];

check(kloxo_menu_domain_owner('w1.test.com') === 'alice', 'admin viewing alice\'s domain -> alice');
check(kloxo_menu_domain_owner('mine.test.com') === '', 'own domain -> no second link');
check(kloxo_menu_domain_owner('odd.test.com') === '', 'unsafe owner name refused');
check(kloxo_menu_domain_owner('x.test.com') === '', 'non-client parent refused');
check(kloxo_menu_domain_owner('missing.test.com') === '', 'unknown domain -> empty');
check(kloxo_menu_domain_owner('') === '', 'empty domain -> empty');

check(strpos($src, '$clientFromDomain = true;') !== false, 'owner sets the client query for domain-rooted pages');
check(strpos($src, "if (\$clientquery === '' || \$clientFromDomain) {") !== false, 'SSL entry keeps the domain-scoped link');
check(strpos($src, '!$login->isAdmin() || $clientquery !== ""') !== false, 'admin viewing a client keeps the two-link Clients entry');
check(strpos($src, 'menu-scope login=') !== false, 'menu-scope diagnostic comment is printed');
check(strpos($src, "if (\$clientquery !== '' && (string) \$clientid === (string) \$loginas) {") !== false, 'path admin > client uses the next client, not admin twice');
check(substr_count($src, 'frm_action=updateform&frm_subaction=login_options&') === 3 && strpos($src, 'frm_action=updateform&frm_o_o[0][class]=sp_specialplay') === false && strpos($src, 'frm_action=updateform&<?=$clientquery;?>frm_o_o[1][class]=sp_specialplay') === false, 'every Login Options link names frm_subaction=login_options');
exit($fail === 0 ? 0 : 1);
