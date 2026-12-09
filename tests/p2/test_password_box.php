<?php
/**
 * Generate Password box: crypto-random 16-char alphanumeric password with all three
 * classes, built as a DOM card (no innerHTML), Atlas styles, and the form fields filled.
 * Source checks plus, when `node` is available, a run of the real generator.
 */
declare(strict_types=1);

$pass = 0;
$fail = 0;
function ok(string $d): void { global $pass; $pass++; printf("  ok   %s\n", $d); }
function bad(string $d, string $x = ''): void { global $fail; $fail++; printf("  FAIL %s\n", $d); if ($x !== '') { printf("       %s\n", $x); } }
function check(bool $c, string $d, string $x = ''): void { $c ? ok($d) : bad($d, $x); }

$doc = dirname(__DIR__, 2) . '/kloxo/httpdocs';
$lxa = (string) file_get_contents($doc . '/theme/js/lxa.js');
$pop = (string) file_get_contents($doc . '/theme/js/divpop.js');
$css = (string) file_get_contents($doc . '/theme/css/atlas.css');
$html = (string) file_get_contents($doc . '/theme/htmllib.php');
$lang = (string) file_get_contents($doc . '/lang/en-us/langkeywordlib.php');

check(str_contains($lxa, 'getRandomValues') && str_contains($lxa, 'function kloxoRandInt'), 'generator uses crypto.getRandomValues (rejection sampling)');
check(str_contains($lxa, 'getRanPassword(16)') && !str_contains($lxa, 'getRanPassword(12)'), 'generated password is 16 characters (was 11 by an off-by-one loop)');
check(str_contains($lxa, "window.kloxoGenPass = { form: form, variable: variable }"), 'generatePass remembers the form for Regenerate');
check(str_contains($lxa, "setFormVariableVlue(fm, 'frm_confirm_password', passw)"), 'both password fields are still filled');

check(!str_contains($pop, 'innerHTML'), 'password box builds DOM nodes only (no innerHTML)');
check(str_contains($pop, 'kpw-copy') && str_contains($pop, 'kpw-regen') && str_contains($pop, 'kloxoPasswordStrength'),
	'box has Copy, Regenerate and a strength meter');
check(str_contains($pop, 'navigator.clipboard') && str_contains($pop, "execCommand('copy')"), 'Copy has a clipboard API path and a plain-HTTP fallback');

check(str_contains($css, 'body.atlas .kpw') && str_contains($css, '.kpw-pass .kpw-d') && str_contains($css, 'kpw-lv4'), 'Atlas styles for the card exist');
check(str_contains($css, 'body.atlas .kloxo-password-box .kloxo-modal-bar::before { display: none; }'), 'required-modal warning dot is not drawn on the password box');
check(str_contains($html, 'kloxo-pw-esc') && str_contains($html, 'kloxo-genpass') && !str_contains($html, 'width: 120px;" class=textbox type=button value="Generate Password"'),
	'markup: Esc hint is its own muted span, Generate Password button is not fixed at 120px');
check(str_contains($lang, '$__keyword["password_box"] = "Generated Password";'), 'box title is "Generated Password"');

$node = trim((string) shell_exec('command -v node 2>/dev/null'));
if ($node === '') {
	ok('node not installed: generator run skipped');
} else {
	preg_match('/function getRandomNum.*?(?=function keyPressHandler)/s', $lxa, $m);
	$code = ($m[0] ?? '') . <<<'JS'

var seen = new Set(), bad = 0;
for (var i = 0; i < 3000; i++) {
	var p = getRanPassword(16);
	if (p.length !== 16 || !/^[A-Za-z0-9]+$/.test(p) || !/[A-Z]/.test(p) || !/[a-z]/.test(p) || !/[0-9]/.test(p)) { bad++; }
	seen.add(p);
}
var short = getRanPassword(1);
console.log(JSON.stringify({ bad: bad, unique: seen.size, shortLen: short.length }));
JS;
	$tmp = sys_get_temp_dir() . '/kloxo-genpass-' . getmypid() . '.js';
	file_put_contents($tmp, "var window = { crypto: require('crypto').webcrypto };\n" . $code);
	$out = json_decode((string) shell_exec(escapeshellarg($node) . ' ' . escapeshellarg($tmp) . ' 2>&1'), true);
	@unlink($tmp);
	check(is_array($out) && $out['bad'] === 0 && $out['unique'] === 3000 && $out['shortLen'] === 3,
		'3000 generated passwords: 16 chars, alphanumeric, upper+lower+digit, all unique', json_encode($out));
}

echo "$pass passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
