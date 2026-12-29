<?php
/**
 * Web Features has no Pagespeed switch.
 * Ubuntu Nginx is not built with Pagespeed, and the installer does not add
 * the module. A leftover domain disable_pagespeed column stays for schema
 * compatibility. The Nginx template still includes Pagespeed only when
 * /etc/nginx/conf.d/pagespeed.conf already exists.
 * php-cli; no live site request.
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
$web = (string) file_get_contents($doc . '/driver/web/weblib.php');
$ngx = (string) file_get_contents($repo . '/kloxo/file/nginx/tpl/domains.conf.tpl');
$install = (string) file_get_contents($repo . '/install.sh');

$featStart = strpos($web, 'function updateWebfeatures');
$featEnd = $featStart === false ? false : strpos($web, 'function postUpdate', $featStart);
$featFn = ($featStart !== false && $featEnd !== false)
	? substr($web, $featStart, $featEnd - $featStart) : '';
$formStart = strpos($web, 'case "webfeatures":');
$formEnd = $formStart === false ? false : strpos($web, 'static function getPhpSelectedList', $formStart);
$formCase = ($formStart !== false && $formEnd !== false)
	? substr($web, $formStart, $formEnd - $formStart) : '';

check($featFn !== '' && !str_contains($featFn, 'disable_pagespeed'),
	'Web Features save does not write the Pagespeed switch');
check($formCase !== '' && !str_contains($formCase, 'disable_pagespeed'),
	'Web Features form does not list the Pagespeed switch');
check(str_contains($web, "static \$__desc_disable_pagespeed"),
	'the leftover disable_pagespeed column stays on the web object');
check(str_contains($ngx, '/etc/nginx/conf.d/pagespeed.conf'),
	'the Nginx domain template still looks for a custom Pagespeed config');
check(!str_contains($install, 'pagespeed'),
	'the Ubuntu installer does not add Pagespeed');

$var = sys_get_temp_dir() . '/kloxo-webfeat-pagespeed-' . getmypid();
@mkdir($var, 0700, true);
$srcDb = getenv('KLOXO_VAR_LIB');
$panel = '';
if (is_string($srcDb) && is_file(rtrim($srcDb, '/') . '/panel.sqlite')) {
	$panel = rtrim($srcDb, '/') . '/panel.sqlite';
} elseif (is_file('/tmp/kloxo-atlas-sandbox/var/panel.sqlite')) {
	$panel = '/tmp/kloxo-atlas-sandbox/var/panel.sqlite';
} elseif (is_file($repo . '/kloxo/var/lib/kloxo/panel.sqlite')) {
	$panel = $repo . '/kloxo/var/lib/kloxo/panel.sqlite';
}
check($panel !== '', 'a panel SQLite copy is available for the Web Features form');
if ($panel !== '') {
	copy($panel, $var . '/panel.sqlite');
	putenv('KLOXO_VAR_LIB=' . $var);
}

putenv('KLOXO_ROOT=' . $repo . '/kloxo');
$_SERVER['PHP_SELF'] = '/display.php';
$_SERVER['DOCUMENT_ROOT'] = $doc;
chdir($doc);
include_once $doc . '/lib/html/include.php';
include_once $doc . '/driver/web/weblib.php';

$w = new Web(null, 'localhost', 'example.com');
$w->nname = 'example.com';
$w->syncserver = 'localhost';
$w->web_selected = 'back-end';
$w->php_selected = '';
$w->time_out = '300';
$w->microcache_time = '0';
$w->microcache_insert_into = '';
$w->general_header = '';
$w->https_header = '';
$w->static_files_expire = '-1';
$w->docroot = 'example.com';
$w->customer_name = 'example';

$form = null;
$formErr = '';
try {
	$form = $w->updateform('webfeatures', array());
} catch (Throwable $e) {
	$formErr = $e->getMessage();
}
check($formErr === '' && is_array($form),
	'opening Web Features still returns the form', $formErr);
check(is_array($form) && !array_key_exists('disable_pagespeed', $form),
	'the Web Features form has no Pagespeed switch', is_array($form) ? implode(',', array_keys($form)) : '');
check(is_array($form) && array_key_exists('php_selected', $form)
	&& array_key_exists('time_out', $form)
	&& array_key_exists('microcache_time', $form),
	'Web Features still shows PHP Selected, Timeout and Microcache');

$saved = '';
try {
	$w->updateWebfeatures(array(
		'web_selected' => 'back-end',
		'php_selected' => '',
		'time_out' => '300',
		'microcache_time' => '0',
		'microcache_insert_into' => '',
		'general_header' => '',
		'https_header' => '',
		'static_files_expire' => '-1',
	));
} catch (Throwable $e) {
	$saved = $e->getMessage();
}
check($saved === '',
	'saving Web Features without the Pagespeed switch succeeds', $saved);

@unlink($var . '/panel.sqlite');
@rmdir($var);

printf("\n%d ok, %d fail\n", $pass, $fail);
exit($fail === 0 ? 0 : 1);
