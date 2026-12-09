<?php
/**
 * No form shows the Updateall button (and its "Click Here to Update all objects" line), and the
 * backend no longer honours frm_change=updateall (one form applied to every Switch To Another object).
 */
declare(strict_types=1);

$pass = 0;
$fail = 0;
function check(bool $c, string $d): void { global $pass, $fail; if ($c) { $pass++; printf("  ok   %s\n", $d); } else { $fail++; printf("  FAIL %s\n", $d); } }

$src = (string) file_get_contents(dirname(__DIR__, 2) . '/kloxo/httpdocs/theme/coredisplaylib.php');
check($src !== '', 'coredisplaylib.php read');
check(!str_contains($src, "object_variable_button('updateall')"), 'form builder never creates the updateall button');
check(!preg_match("/frm_change\)\s*===\s*'updateall'/", $src), 'Update handler has no frm_change=updateall loop');
check(!str_contains($src, 'getSelfList()') || !preg_match("/updateall[\s\S]{0,200}getSelfList/", $src), 'no updateall -> getSelfList loop left');

echo "$pass passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
