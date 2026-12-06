<?php
/**
 * Quota columns (Mail Disk Usage etc.) print the infinity sign, not the text "&#x221E;".
 * Source check: the value is HTML-escaped, so it must hold the real character.
 */
declare(strict_types=1);

$src = (string) file_get_contents(dirname(__DIR__, 2) . '/kloxo/httpdocs/theme/htmllib.php');
$ok = str_contains($src, '$maxval_view = str_replace("Unlimited", "\u{221E}", $maxval);')
	&& !str_contains($src, '$maxval_view = str_replace("Unlimited", "&#x221E;"')
	&& str_contains($src, '$maxViewEsc = htmlspecialchars((string) $maxval_view');
$esc = htmlspecialchars("\u{221E}", ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$ok2 = $esc === "\u{221E}" && htmlspecialchars('&#x221E;', ENT_QUOTES, 'UTF-8') === '&amp;#x221E;';
printf("  %s quota view holds the real infinity character\n", $ok ? 'ok  ' : 'FAIL');
printf("  %s the escaped entity form is what showed as text (&amp;#x221E;)\n", $ok2 ? 'ok  ' : 'FAIL');
exit($ok && $ok2 ? 0 : 1);
