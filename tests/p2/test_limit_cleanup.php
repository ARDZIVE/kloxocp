<?php
/**
 * Limit / Domain Features cleanup: leftover plan fields stay stored but are
 * not offered; Domain Features is gone from the domain dashboard.
 * php-cli. No live panel.
 */
declare(strict_types=1);

$pass = 0;
$fail = 0;
function check(bool $cond, string $d, string $x = ''): void
{
	global $pass, $fail;
	if ($cond) {
		$pass++;
		printf("  ok   %s\n", $d);
		return;
	}
	$fail++;
	printf("  FAIL %s\n", $d);
	if ($x !== '') {
		printf("       %s\n", $x);
	}
}

$repo = dirname(__DIR__, 2);
$doc = $repo . '/kloxo/httpdocs';
putenv('KLOXO_ROOT=' . $repo . '/kloxo');
$_SERVER['DOCUMENT_ROOT'] = $doc;
chdir($doc);
error_reporting(E_ALL & ~E_DEPRECATED);
ini_set('display_errors', '0');

include_once $doc . '/lib/html/include.php';

$hidden = kloxo_limit_hidden_fields();
foreach (['mailinglist_num', 'phpfcgiprocess_num', 'totalinode_usage', 'runstats_flag', 'cgi_flag', 'php_flag', 'awstats_flag'] as $k) {
	check(in_array($k, $hidden, true), "hidden field list includes {$k}");
}
check(!in_array('ssl_flag', $hidden, true) && !in_array('cron_manage_flag', $hidden, true)
	&& !in_array('can_change_limit_flag', $hidden, true), 'SSL, cron and Can Change Limit stay on the form list');

$login = new Client(null, 'localhost', 'admin');
$login->nname = 'admin';
$login->cttype = 'admin';
$login->syncserver = 'localhost';
$login->priv = new priv(null, null, 'admin');
$GLOBALS['login'] = $login;

$list = getQuotaListForClass('client');
$missing = [];
foreach ($hidden as $k) {
	if (array_key_exists($k, $list)) {
		$missing[] = $k;
	}
}
check($missing === [], 'client quota form omits leftover fields', implode(',', $missing));
check(isset($list['ssl_flag'], $list['totaldisk_usage'], $list['cron_manage_flag'], $list['mailaccount_num']),
	'client quota form still offers SSL, disk, cron and mailboxes',
	implode(',', array_keys($list)));

$plan = resourceplan::addform($login, 'resourceplan');
$pvars = (is_array($plan) && isset($plan['variable']) && is_array($plan['variable'])) ? $plan['variable'] : [];
$planHit = [];
foreach ($hidden as $k) {
	if (array_key_exists($k, $pvars)) {
		$planHit[] = $k;
	}
}
check($planHit === [] && isset($pvars['ssl_flag'], $pvars['totaldisk_usage']),
	'Add Resource Plan omits leftover fields and keeps SSL and disk',
	$planHit !== [] ? implode(',', $planHit) : ('keys=' . implode(',', array_keys($pvars))));

$priv = new Priv(null, null, 'bob');
$priv->php_flag = 'off';
$priv->ssl_flag = '';
kloxo_limit_apply_hidden_defaults($priv);
check($priv->php_flag === 'off', 'an explicit PHP off is left alone');
check($priv->ssl_flag === 'on' && $priv->awstats_flag === 'on' && $priv->cgi_flag === 'on',
	'missing SSL, statistics and CGI default on');
check($priv->mailinglist_num === 'Unlimited' && $priv->phpfcgiprocess_num === 'Unlimited'
	&& $priv->totalinode_usage === 'Unlimited',
	'missing mailing-list, FastCGI and inode counts default to Unlimited');

$dom = (string) file_get_contents($doc . '/lib/domain/domainlib.php');
$base = (string) file_get_contents($doc . '/lib/domain/domainbaselib.php');
$core = (string) file_get_contents($doc . '/theme/coredisplaylib.php');
$client = (string) file_get_contents($doc . '/lib/client/clientlib.php');
$lx = (string) file_get_contents($doc . '/lib/client/lxclient.php');

check(!str_contains($dom, 'a=updateform&sa=limit') && !str_contains($dom, '__v_dialog_limit'),
	'domain dashboard and fallback lists no longer link Domain Features');
check(str_contains($base, "domain_features_removed") && str_contains($dom, 'function updateLimit'),
	'a typed Domain Features URL is refused');
check(str_contains($client, '!$this->isLogin()') && str_contains($client, '__v_dialog_limit'),
	'client Limit stays on the parent view of a client');
check(str_contains($lx, 'kloxo_limit_form_list') && str_contains($lx, 'can_change_limit_flag'),
	'client Limit form drops leftover fields and hides Can Change Limit for a customer');
check(str_contains($core, "\$oclass === 'client'") && !preg_match("/domain.*sa=limit/s", substr($core, strpos($core, 'show tiles empty'), 900)),
	'empty Domain Home fallback no longer seeds Domain Features');

$js = (string) file_get_contents($doc . '/theme/js/atlas-limits.js');
check(!str_contains($js, 'mailinglist_num') && !str_contains($js, 'phpfcgiprocess_num')
	&& !str_contains($js, 'totalinode_usage')
	&& !str_contains($js, 'php_flag:') && !str_contains($js, 'cgi_flag:')
	&& !str_contains($js, 'awstats_flag:') && !str_contains($js, 'runstats_flag:'),
	'Atlas Limit metadata no longer describes the leftover fields');
check(str_contains($js, 'ssl_flag:') && str_contains($js, 'cron_manage_flag:'),
	'Atlas Limit metadata still describes SSL and cron');

$seed = (string) file_get_contents($repo . '/kloxo/bin/install/init-panel-db');
check(str_contains($seed, "'php_flag'") && str_contains($seed, "'cgi_flag'") && str_contains($seed, "'ssl_flag'"),
	'default plan seed still turns PHP, CGI and SSL on');

printf("\n%d passed, %d failed\n", $pass, $fail);
exit($fail === 0 ? 0 : 1);
