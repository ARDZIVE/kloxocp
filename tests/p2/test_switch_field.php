<?php
/** Plain yes/no checkbox of an update form is drawn as an on/off switch (Atlas). Source checks. */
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
$root = __DIR__ . '/../../kloxo/httpdocs/theme/';
$html = (string) file_get_contents($root . 'htmllib.php');
$css = (string) file_get_contents($root . 'css/atlas.css');

check(strpos($html, 'class="kloxo-switch" role="switch"') !== false && strpos($html, 'type=checkbox name="<?= $cbName ?>"') !== false, 'form checkbox keeps its input (name/value/checked) and gains the switch class');
check(strpos($html, '<label class="kloxo-switch-row">') !== false, 'the text is part of the label: clicking it toggles');
check(strpos($css, 'body.atlas input.kloxo-switch:checked') !== false && strpos($css, 'appearance: none') !== false, 'switch drawn in CSS, scoped to Atlas');
check(strpos($css, 'input.kloxo-switch:focus-visible') !== false, 'keyboard focus visible');
check(strpos($css, 'prefers-reduced-motion: reduce') !== false && strpos($css, 'kloxo-switch::before { transition: none; }') !== false, 'no animation with reduced motion');
exit($fail === 0 ? 0 : 1);
