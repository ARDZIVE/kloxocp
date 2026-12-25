<?php
/** Mail Account list + command pages: row icons, title text, tiles, dock section, Atlas boot hardening. Source/unit checks. */
declare(strict_types=1);

$fail = 0;
function check(bool $c, string $d): void
{
	global $fail;
	printf("  %s %s\n", $c ? 'ok  ' : 'FAIL', $d);
	if (!$c) {
		$fail++;
	}
}
$root = __DIR__ . '/../../kloxo/httpdocs/';
$html = (string) file_get_contents($root . 'theme/htmllib.php');
$js = (string) file_get_contents($root . 'theme/js/atlas.js');
$icons = (string) file_get_contents($root . 'theme/js/atlas-icons.js');
$mail = (string) file_get_contents($root . 'driver/mmail/mailaccountlib.php');

$grab = static function (string $fn) use ($html): string {
	$p = strpos($html, 'static function ' . $fn . '(');
	$e = strpos($html, "\n\t}\n", (int) $p);
	return substr($html, (int) $p, (int) $e - (int) $p + 4);
};
eval('final class T { ' . $grab('toolbarFaName') . $grab('rowIconStatus') . $grab('rowIconAction') . ' }');
$svgDir = $root . 'theme/fontawesome/svgs/solid/';

// Forward / Auto Responder status cells are switches; the pages they lead to have their own icons
check(T::rowIconStatus('forward_status_v_on', 'on')[0] === 'toggle-on', 'FR on = toggle-on');
check(T::rowIconStatus('forward_status_v_off', 'off')[0] === 'toggle-off', 'FR off = toggle-off');
check(T::rowIconStatus('autorespond_status_v_on', 'on') === ['toggle-on', 'on', ''], 'AR on = toggle-on, green');
check(T::rowIconStatus('autorespond_status_v_off', 'off') === ['toggle-off', 'off', ''], 'AR off = toggle-off, red');
$names = ['abutton_updateform_s_password' => 'key', 'abutton_updateform_s_limit' => 'sliders', 'abutton_list_s_forward_a' => 'paper-plane',
	'abutton_list_s_mailcontent' => 'graduation-cap', 'abutton_list_s_autoresponder' => 'reply', 'abutton_updateform_s_filter' => 'filter',
	'abutton_updateform_s_configuration' => 'gear', 'button_webmail_f' => 'envelope'];
$seen = [];
foreach ($names as $n => $fa) {
	$got = T::rowIconAction($n)[0];
	check($got === $fa, "row action $n -> $fa");
	check(is_file($svgDir . $got . '.svg'), "svg exists: $got");
	$seen[$got] = true;
}
check(count($seen) === count($names), 'every Mail Account row command has its own icon');
foreach (['train_as_spam' => 'ban', 'train_as_ham' => 'thumbs-up', 'train_as_system_spam' => 'ban', 'train_as_system_ham' => 'thumbs-up'] as $v => $fa) {
	check(T::toolbarFaName('mailcontent_update_' . $v) === $fa, "Spam Training toolbar $v -> $fa");
	check(is_file($svgDir . $fa . '.svg'), "svg exists: $fa");
}

// title is plain text (it is escaped on output; the HTML entity showed literally)
check(strpos($mail, "__title_mailaccount'] = \"Mail Account \\u{00bb}") !== false && strpos($mail, '&#x00bb;') === false, 'Mail Account page title has no HTML entity');

// tiles of the Mail Account page have their own Atlas icons
foreach (['Mail Forwards', 'Auto Responders', 'Filter Configure', 'Configure', 'Spam Training', 'Webmail'] as $t) {
	check(strpos($icons, "TI['$t']") !== false, "Atlas tile icon: $t");
}

// dock: the pages of one mail account belong to Task, not Home
check(strpos($js, "cur.cls[cur.cls.length - 1] === it.cname") !== false, 'dock: an object list entry matches the pages of one of its objects');
check(strpos($js, "if (it.cname === '' && it.sub === '') { return 0; }") !== false, 'dock: the Home link never scores for pages below it');

// Atlas boot: one failing step does not bring the legacy header back
check(strpos($js, 'function bootStep(') !== false && strpos($js, 'data-at-error') !== false, 'boot: steps are isolated and the failure is recorded');
check(preg_match("~bootStep\('dock', buildDock\);~", $js) === 1 && preg_match("~bootStep\('palette', buildPalette\);~", $js) === 1, 'boot: dock and palette fail alone');
check(strpos($js, "if (!bootStep('header', buildHeader))") !== false && strpos($js, 'bootRecover()') !== false && strpos($js, 'bootFallback') === false, 'boot: a missing header reloads instead of showing the legacy bar');
check(strpos($html, "print_jscript_source(\$atlasJs, true)") !== false && strpos($html, "data-retried") !== false, 'atlas.js is requested again once if the first request fails');

exit($fail === 0 ? 0 : 1);
