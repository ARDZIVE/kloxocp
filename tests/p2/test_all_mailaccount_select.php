<?php
/**
 * Administration > All Mail Accounts: every address except postmaster@ can be ticked and deleted
 * (the rows used to be all disabled). Deleting goes through the real Mailaccount/mmail parent.
 * Source checks (the behaviour was also run in a sandbox panel, see AGENTS.md).
 */
declare(strict_types=1);

$pass = 0;
$fail = 0;
function check(bool $c, string $d): void { global $pass, $fail; if ($c) { $pass++; printf("  ok   %s\n", $d); } else { $fail++; printf("  FAIL %s\n", $d); } }

$root = dirname(__DIR__, 2) . '/kloxo/httpdocs/';
$ma = (string) file_get_contents($root . 'driver/mmail/mailaccountlib.php');
$a = strpos($ma, 'class all_mailaccount extends mailaccount');
$cls = $a === false ? '' : substr($ma, $a, 1200);
check($cls !== '' && preg_match('/function isSelect\(\)\s*\{[^}]*return !csb\(\$this->nname, "postmaster@"\);/s', $cls) === 1, 'all_mailaccount rows are selectable except postmaster@');
check($cls !== '' && preg_match('/function isSelect\(\)\s*\{\s*return false;/', $cls) === 0, 'all_mailaccount no longer returns false for every row');

$lib = (string) file_get_contents($root . 'lib/php/lxlib.php');
$b = strpos($lib, 'function kloxo_delete_all_mailaccounts');
$fn = $b === false ? '' : substr($lib, $b, 1800);
check($fn !== '' && str_contains($fn, "isAdmin()"), 'delete helper is admin only');
check($fn !== '' && str_contains($fn, "str_starts_with(\$name, 'postmaster@')"), 'delete helper refuses postmaster@ server-side');
check($fn !== '' && str_contains($fn, "do_desc_delete(\$parent, 'mailaccount'"), 'delete goes through the real mailaccount list of its mmail parent');
check($fn !== '' && str_contains($fn, '[a-z0-9._%+\-]+@'), 'names are validated');

$cd = (string) file_get_contents($root . 'theme/coredisplaylib.php');
check(str_contains($cd, "if (\$cname === 'all_mailaccount') {") && str_contains($cd, 'kloxo_delete_all_mailaccounts($ll);'), 'delete action routes all_mailaccount to the helper');
$m = (string) file_get_contents($root . 'lang/en-us/messagelib.php');
check(str_contains($m, "'all_mailaccount' => 'The mailbox and the messages in it are deleted.'"), 'confirmation page uses the mailbox wording');

$css = (string) file_get_contents($root . 'theme/css/atlas.css');
check(str_contains($css, 'body.atlas form[name^="formselectall"] input[type="checkbox"] { margin: 0;') && str_contains($css, 'td.collist:has(> input.ch1[type="checkbox"]) { text-align: center; }'), 'select-all and row checkboxes share margin 0 + centred cell (one column)');

check(str_contains($css, 'body.atlas td:has(> form[name^="formselectall"]) { padding: 6px 10px !important;') && str_contains($css, 'border-bottom: 1px solid var(--line-2); vertical-align: middle; }'), 'select-all header cell has the same padding and bottom rule as the other header cells');

echo "$pass passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
