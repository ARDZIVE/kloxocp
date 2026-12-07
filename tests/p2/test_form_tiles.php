<?php
/**
 * Admin -> client Home: the Disable It / Enable It / CP Disable / CP Enable tiles are POST forms.
 * 1. Their hidden inputs must carry the object path (frm_o_o is an array; it used to print as an empty
 *    string, so the POST acted on the logged-in admin, not on the client, and said "Update failed").
 * 2. CP Disable refuses the logged-in / admin account (would lock it out).
 * 3. Atlas Home keeps those tiles (form tiles with an icon) instead of dropping everything that is not a link.
 * Source checks plus the real hiddenInputs() body evaluated on its own (no panel, no browser).
 */
declare(strict_types=1);

$root = dirname(__DIR__, 2) . '/kloxo/httpdocs';
$fail = 0;
function check(bool $c, string $d): void
{
	global $fail;
	printf("  %s %s\n", $c ? 'ok  ' : 'FAIL', $d);
	if (!$c) {
		$fail++;
	}
}

$html = (string) file_get_contents($root . '/theme/htmllib.php');
check(substr_count($html, 'echo self::hiddenInputs((string) $k, $v);') === 2, 'both POST-form builders flatten array values through hiddenInputs()');
check(!str_contains($html, "is_scalar(\$v) ? (string) \$v : ''"), 'no builder prints an array value as an empty string any more');

if (preg_match('/static function hiddenInputs\(.*?\n\t}\n/s', $html, $m) === 1) {
	$code = str_replace('self::', 'KloxoHiddenProbe::', $m[0]);
	eval('final class KloxoHiddenProbe { ' . $code . ' }');
	$out = KloxoHiddenProbe::hiddenInputs('frm_o_o', [0 => ['class' => 'client', 'nname' => 'admin'], 1 => ['class' => 'client', 'nname' => 'bo"b']]);
	check(str_contains($out, 'name="frm_o_o[0][class]" value="client"')
		&& str_contains($out, 'name="frm_o_o[1][nname]" value="bo&quot;b"'), 'object path becomes frm_o_o[n][class|nname] inputs, values escaped');
	check(KloxoHiddenProbe::hiddenInputs('frm_action', 'update') === '<input type="hidden" name="frm_action" value="update">' . "\n", 'scalar value unchanged');
} else {
	check(false, 'hiddenInputs() found');
}

$cl = (string) file_get_contents($root . '/lib/client/lxclient.php');
check(preg_match('/function updateCpDisable\(\$param\)\s*\{\s*\/\/[^\n]*\n\s*if \(\$this->isLogin\(\) \|\| \$this->isAdmin\(\)\) \{\s*throw new lxException/', $cl) === 1, 'CP Disable refuses the logged-in / admin account');

$home = (string) file_get_contents($root . '/theme/js/atlas-home.js');
check(str_contains($home, "form[name]', c)") && str_contains($home, 'data-atform') && str_contains($home, 'doc.forms[fb.getAttribute'), 'Atlas Home turns form tiles into buttons that submit the hidden legacy form');
check(str_contains($home, '/disable/i.test(fl)') && str_contains($home, 'win.confirm'), 'disable tiles ask for confirmation');
$icons = (string) file_get_contents($root . '/theme/js/atlas-icons.js');
foreach (['Disable It', 'Enable It', 'CP Disable', 'CP Enable', 'Limit', 'Change Plan', 'Resend Welcome Message', 'Change Owner'] as $l) {
	check(str_contains($icons, "TI['$l']"), "Atlas icon for \"$l\"");
}
check(str_contains($icons, "'dns template pool': 'DNS Templates'"), 'Atlas icon alias for DNS Template Pool');
$cs = (string) file_get_contents($root . '/lib/client/clientlib.php');
check(preg_match('/"a=update&sa=dologin";\s*\}\s*if \(\$this->checkButton\(\'webhosting_flag\'\)\) \{\s*\$alist\[\'__title_resource\'\]/s', $cs) === 1 && !preg_match('/function createShowActionList[^}]*dologin/s', $cs), 'Login As is the last Administration tile (right before the Resource title) on a client opened by its parent');
check(preg_match('/function updateDoLogin\(\$param\)\s*\{.*?isLogin\(\).*?checkIfSomeParent\(\$login->getClName\(\)\).*?throw new lxException/s', $cl) === 1, 'Login As refuses yourself and a reseller logging in as a non-child');
check(str_contains($home, "/dologin/.test(fb.getAttribute('data-atform'))") && str_contains($home, "fm.target = '_blank'"), 'Login As opens in its own tab (admin session stays)');
check(str_contains($icons, "TI['Login As']"), 'Atlas icon for "Login As"');
exit($fail === 0 ? 0 : 1);
