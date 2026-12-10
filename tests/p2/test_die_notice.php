<?php
/** display_die / maintenance notice is a themed card, readable in dark mode. Source checks. */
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
$css = (string) file_get_contents(__DIR__ . '/../../kloxo/httpdocs/theme/css/atlas.css');
preg_match('~body\.atlas \.div_display_die \{([^}]*)\}~', $css, $m);
$rule = $m[1] ?? '';
check($rule !== '', 'Atlas styles .div_display_die');
check(strpos($rule, 'background: var(--surface)') !== false && strpos($rule, 'color: var(--ink)') !== false, 'uses the theme surface and text colours (light and dark)');
check(strpos($rule, '#fff') === false, 'no hard-coded white background');
exit($fail === 0 ? 0 : 1);
