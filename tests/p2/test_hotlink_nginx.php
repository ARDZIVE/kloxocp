<?php
/**
 * Hotlink Protection writes Apache .htaccess rules. Nginx does not read them.
 * The Domain Home tile and form stay available when Web is Apache.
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
$dom = (string) file_get_contents($doc . '/lib/domain/domainlib.php');
$drv = (string) file_get_contents($doc . '/driver/web/web__lib.php');
$ngx = (string) file_get_contents($repo . '/kloxo/file/nginx/tpl/domains.conf.tpl');
$apa = (string) file_get_contents($repo . '/kloxo/file/apache/tpl/domains.conf.tpl');

check(str_contains($web, 'static function hotlinkOnApache'),
	'Web can tell when Hotlink Protection belongs on Apache');
check(str_contains($web, 'function refuseHotlinkOnNginx'),
	'a typed Hotlink Protection URL is refused on Nginx');
check(str_contains($web, "Hotlink Protection is available when Web is Apache."),
	'the Nginx refusal names Apache');
check(str_contains($dom, "Web::hotlinkOnApache") && str_contains($dom, '__v_dialog_hotlink'),
	'Domain Home adds the Hotlink Protection tile only through the Apache check');
check(preg_match('/hotlinkOnApache\(\$hotServer\)\) \{\s*\$alist\[\'__v_dialog_hotlink\'\]/s', $dom) === 1,
	'the Hotlink Protection tile is inside the Apache check');
check(str_contains($drv, 'Web::hotlinkOnApache($hotServer)') && str_contains($drv, 'createHotlinkHtaccess'),
	'saving Hotlink Protection writes the Apache .htaccess only when Web is Apache');
check(!str_contains($ngx, 'hotlink') && !str_contains($ngx, '.htaccess'),
	'the Nginx domain template does not read Hotlink Protection');
check(str_contains($apa, 'AllowOverride All'),
	'the Apache domain template still allows .htaccess overrides');

$_SERVER['PHP_SELF'] = '/display.php';
chdir($doc);
include_once $doc . '/lib/html/include.php';
include_once $doc . '/driver/web/serverweblib.php';
include_once $doc . '/driver/web/weblib.php';

serverweb::$webDriverOverride = 'nginx';
check(Web::hotlinkOnApache('localhost') === false,
	'Nginx hides Hotlink Protection');
serverweb::$webDriverOverride = 'apache';
check(Web::hotlinkOnApache('localhost') === true,
	'Apache keeps Hotlink Protection');
serverweb::$webDriverOverride = 'nginx';

$w = new Web(null, 'localhost', 'example.com');
$w->nname = 'example.com';
$w->syncserver = 'localhost';
$refused = '';
try {
	$w->updateform('hotlink_protection', array());
} catch (Throwable $e) {
	$refused = $e->getMessage();
}
check($refused === 'Hotlink Protection is available when Web is Apache.',
	'opening Hotlink Protection on Nginx is refused', $refused);

$saved = '';
try {
	$w->update('hotlink_protection', array('hotlink_flag' => 'on'));
} catch (Throwable $e) {
	$saved = $e->getMessage();
}
check($saved === 'Hotlink Protection is available when Web is Apache.',
	'saving Hotlink Protection on Nginx is refused', $saved);

serverweb::$webDriverOverride = 'apache';
$form = null;
$formErr = '';
try {
	$form = $w->updateform('hotlink_protection', array());
} catch (Throwable $e) {
	$formErr = $e->getMessage();
}
check($formErr === '' && is_array($form) && array_key_exists('hotlink_flag', $form),
	'opening Hotlink Protection on Apache still returns the form', $formErr);

global $gbl, $sgbl, $login, $ghtml;
if (!is_object($ghtml)) {
	$ghtml = new HtmlLib();
	$GLOBALS['ghtml'] = $ghtml;
}
$login = new Client(null, 'localhost', 'admin');
$login->nname = 'admin';
$login->cttype = 'admin';
$login->syncserver = 'localhost';
$login->priv = new priv(null, null, 'admin');
$GLOBALS['login'] = $login;
$gen = new general(null, 'localhost', 'admin');
$gen->nname = 'admin';
$gen->generalmisc_b = new Generalmisc_b(null, null, 'admin');
$login->general_o = $gen;

$parent = new Client(null, 'localhost', 'mesrob');
$parent->nname = 'mesrob';
$parent->cttype = 'customer';
$parent->syncserver = 'localhost';
$parent->priv = new priv(null, null, 'mesrob');
$parent->priv->webhosting_flag = 'on';

$dom = new domain(null, 'localhost', 'mesrob.com');
$dom->nname = 'mesrob.com';
$dom->syncserver = 'localhost';
$dom->ttype = 'virtual';
$dom->dtype = 'domain';
$dom->docroot = 'mesrob.com';
$dom->status = 'on';
$dom->priv = new priv(null, null, 'mesrob.com');
$dom->__parent_o = $parent;
$webObj = new web(null, 'localhost', 'mesrob.com');
$webObj->nname = 'mesrob.com';
$webObj->syncserver = 'localhost';
$dom->web_o = $webObj;

serverweb::$webDriverOverride = 'nginx';
$alistN = array();
$dom->createShowAlist($alistN);
check(!isset($alistN['__v_dialog_hotlink']),
	'Domain Home on Nginx has no Hotlink Protection tile');

serverweb::$webDriverOverride = 'apache';
$alistA = array();
$dom->createShowAlist($alistA);
check(isset($alistA['__v_dialog_hotlink'])
	&& $alistA['__v_dialog_hotlink'] === 'n=web&a=updateform&sa=hotlink_protection',
	'Domain Home on Apache keeps the Hotlink Protection tile');

serverweb::$webDriverOverride = null;

printf("\n%d ok, %d fail\n", $pass, $fail);
exit($fail === 0 ? 0 : 1);
