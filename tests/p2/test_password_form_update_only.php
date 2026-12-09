<?php
/**
 * The Password form (own password page and the forced Change Password modal) has Update
 * only: Updateall would apply one password to every object in the Switch To Another list.
 */
declare(strict_types=1);

$pass = 0;
$fail = 0;
function check(bool $c, string $d): void { global $pass, $fail; if ($c) { $pass++; printf("  ok   %s\n", $d); } else { $fail++; printf("  FAIL %s\n", $d); } }

$src = (string) file_get_contents(dirname(__DIR__, 2) . '/kloxo/httpdocs/lib/client/lxclient.php');
$a = strpos($src, 'case "password":');
$b = $a === false ? false : strpos($src, 'return $vlist;', $a);
$block = ($a === false || $b === false) ? '' : substr($src, $a, $b - $a);
check($block !== '' && str_contains($block, "\$vlist['password'] = \"\";"), 'password case found and still has the password field');
check($block !== '' && !preg_match('/^\s*\$vlist\[\'__v_updateall_button\'\]/m', $block), 'password case adds no Updateall button');

echo "$pass passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
