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

// Under Maintenance page: illustration + admin message, escaped
$core = (string) file_get_contents(__DIR__ . '/../../kloxo/httpdocs/theme/coredisplaylib.php');
check(strpos($core, 'kloxo_print_maintenance_page((string) $g->text_maintenance_message)') !== false, 'maintenance mode prints the maintenance page');
check(strpos($core, 'class="kloxo-maint-art"') !== false && strpos($core, 'kloxo-maint-title') !== false, 'page has the illustration and a title');
check(strpos($core, 'nl2br($h($message), false)') !== false, 'admin message is escaped, line breaks kept');
check(strpos($css, '.kloxo-maint-card') !== false && strpos($css, 'prefers-reduced-motion: no-preference') !== false, 'card styled; animation only without reduced-motion');

// run the real function with a hostile message
$p = strpos($core, 'function kloxo_print_maintenance_page(');
$e = strpos($core, "\n}\n", $p);
$code = substr($core, $p, $e - $p + 3);
$code = str_replace('exit(0);', 'return;', $code);
eval($code);
ob_start();
kloxo_print_maintenance_page("<script>alert(1)</script>\nBack at 18:00");
$out = (string) ob_get_clean();
check(strpos($out, '<script>') === false && strpos($out, '&lt;script&gt;') !== false, 'message is HTML-escaped');
check(strpos($out, '<br>') !== false, 'line break kept');
ob_start();
kloxo_print_maintenance_page('  ');
$out = (string) ob_get_clean();
check(strpos($out, 'scheduled maintenance') !== false, 'empty message gets a default text');

exit($fail === 0 ? 0 : 1);
