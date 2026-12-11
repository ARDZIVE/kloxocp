<?php
/**
 * Client (customer) Home: a Domains tile (the way into Add Domain), Username and
 * Default Domain filled in, no second Cron Tasks tile. Source checks only.
 */
declare(strict_types=1);

$fail = 0;
function check(bool $c, string $d): void
{
	global $fail;
	if ($c) {
		printf("  ok   %s\n", $d);
	} else {
		$fail++;
		printf("  FAIL %s\n", $d);
	}
}

$src = (string) file_get_contents(dirname(__DIR__, 2) . '/kloxo/httpdocs/lib/client/clientlib.php');

check(
	(bool) preg_match('/__title_domain_rec.*?if \(!\$this->isAdmin\(\) && is_object\(\$login\) && \$login->checkButton\(\'domain_add_flag\'\)\) \{\s*\$alist\[\] = "a=list&c=domain";/s', $src),
	'non-admin Domain section starts with the Domains tile gated by domain_add_flag'
);
check(
	str_contains($src, "\$this->username !== ''") && str_contains($src, '$uname = ('),
	'Username falls back to the account name when the stored username is empty'
);
check(
	str_contains($src, "getRows('parent_clname', \$this->getClName(), array('nname'))")
	&& str_contains($src, 'No default chosen yet'),
	'Default Domain falls back to the first owned domain'
);
check(
	str_contains($src, '!in_array("a=list&c=cron", $alist, true)'),
	'Cron Tasks tile is not added twice'
);

$core = (string) file_get_contents(dirname(__DIR__, 2) . '/kloxo/httpdocs/lib/client/clientcorelib.php');
$info = (string) substr($core, (int) strpos($core, 'case "information":'), 3000);
check(
	strpos($info, "\$vlist['add_domain']") !== false
	&& strpos($info, "\$vlist['text_comment']") > strpos($info, "\$vlist['add_domain']"),
	'Information form: Comments is the last field (after Domain Name)'
);

exit($fail === 0 ? 0 : 1);
