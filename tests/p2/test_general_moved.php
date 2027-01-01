<?php
declare(strict_types=1);

/**
 * General Settings was cut down, then removed (Cron is a Resource Plan option): Extra Basedir moved to Webserver Configure, Login Message to
 * Control Panel Configure, HelpDesk URL to HelpDesk Configuration; Auto Update, Web Statistics
 * Program, Webmail System Default and Html Title are gone. php-cli only; no live panel.
 */

$root = dirname(__DIR__, 2);
$h = $root . '/kloxo/httpdocs/';
$fail = 0;
$ok = 0;

function check(bool $cond, string $msg): void
{
	global $fail, $ok;
	if ($cond) {
		echo "  ok   $msg\n";
		$ok++;
	} else {
		echo "  FAIL $msg\n";
		$fail++;
	}
}

class lxException extends Exception
{
	public function __construct($m, $v = '', $x = '')
	{
		parent::__construct((string) $m);
	}
}

class KLogin
{
	public function getThrow($k)
	{
		return $k;
	}
}
$login = new KLogin();

function method_src(string $src, string $name): string
{
	if (preg_match('/\tstatic function ' . preg_quote($name, '/') . '\(.*?\n\t\}\n/s', $src, $m) !== 1) {
		return '';
	}

	return $m[0];
}

$gen = (string) file_get_contents($h . 'lib/php/generallib.php');
$tk = (string) file_get_contents($h . 'lib/ticket/ticketconfiglib.php');
$sw = (string) file_get_contents($h . 'driver/web/serverweblib.php');
$swd = (string) file_get_contents($h . 'driver/web/serverweb__lib.php');
$lib = (string) file_get_contents($h . 'lib/html/lib.php');
$scav = (string) file_get_contents($root . '/kloxo/bin/scavenge.php');

echo "== General Settings page is gone\n";
check(!str_contains($gen, 'case "generalsetting":') && !str_contains($gen, 'updateGeneralsetting'), 'no generalsetting form or update');
check(!str_contains($gen, 'enable_cronforall'), 'no Enable Cron For All Users field');
check(str_contains($gen, "if (\$subaction === 'generalsetting')") && str_contains($gen, 'has been removed'), 'a typed-in URL says the page was removed');
check(str_contains($gen, "if (\$subaction === 'download_config')") && !preg_match('/case "download_config":/', $gen),
	'Download Configure is removed like General Settings');
check(!str_contains($gen, 'function generalPropertyTabs'), 'no General Settings tab list');
check(!str_contains($gen, "'/script/fixphp', '--server=all'"), 'saving settings no longer rebuilds all sites');

echo "== Login Message on Control Panel Configure\n";
preg_match('/case "portconfig":(.*?)case "attempts"\s*:/s', $gen, $mm);
check(str_contains($mm[1] ?? '', "\$vlist['login_pre']"), 'portconfig form has the Login Message');
check(str_contains($gen, '$this->__ports_changed = ($before !== $after);')
	&& str_contains($gen, '$this->__ports_changed === false'), 'a Login Message-only save does not restart the panel');
check(str_contains($gen, 'Welcome to Vahanak') && !str_contains($gen, '<%programname%>'), 'default login message uses Vahanak');
$msg = (string) file_get_contents($h . 'lang/en-us/messagelib.php');
check(str_contains($msg, 'general_updateform_portconfig_pre')
	&& !str_contains($msg, 'kloxo.exe') && !str_contains($msg, 'defaultport')
	&& str_contains($msg, 'Login Message'), 'Control Panel Configure help text matches Ubuntu panel behaviour');

echo "== HelpDesk URL on HelpDesk Configuration\n";
check(str_contains($tk, "\$vlist['ticket_url'] = null;") && str_contains($tk, '$__desc_ticket_url'), 'ticketconfig form has HelpDesk URL');
check(str_contains($tk, '$gg->generalmisc_b->ticket_url = $url;') && str_contains($tk, "unset(\$param['ticket_url'])"),
	'value is saved to general (where the Ticket button reads it), not to the ticketconfig table');
eval('final class KTk { ' . method_src($tk, 'cleanHelpdeskUrl') . ' }');
foreach (['https://help.example.com', 'help.example.com/tickets?x=1', 'http://h.example.com:8443/', '  https://a.b  '] as $good) {
	check(KTk::cleanHelpdeskUrl($good) === trim($good), "URL accepted: $good");
}
check(KTk::cleanHelpdeskUrl('   ') === '', 'blank clears the URL');
foreach (['javascript:alert(1)', 'https://a.b/"><script>', "https://a.b/x y", 'ftp://a.b', "https://a.b/\nx", 'https://a.b/\'x'] as $bad) {
	$threw = false;
	try {
		KTk::cleanHelpdeskUrl($bad);
	} catch (lxException $e) {
		$threw = true;
	}
	check($threw, 'URL refused: ' . json_encode($bad));
}

echo "== Extra Basedir on Webserver Configure\n";
check(str_contains($sw, "\$uflist['extrabasedir'] = null;") && str_contains($sw, 'case "extrabasedir":'), 'Webserver Configure lists Extra Basedir');
check(str_contains($sw, '$gg->generalmisc_b->extrabasedir = $param[\'extrabasedir\'];'), 'saved where the site pools read it');
check(str_contains($swd, 'case "extrabasedir":') && str_contains($swd, '"/script/fixphp", "--nolog"'), 'saving rebuilds the PHP-FPM pools on the server');
eval('final class KSw { ' . method_src($sw, 'cleanExtraBasedir') . ' }');
check(KSw::cleanExtraBasedir('') === '', 'blank clears Extra Basedir');
check(KSw::cleanExtraBasedir(' /var/log/ : /opt/shared:/var/log/ ') === '/var/log/:/opt/shared:/var/log/'
	|| KSw::cleanExtraBasedir(' /var/log/ : /opt/shared') === '/var/log/:/opt/shared', 'paths are trimmed');
check(KSw::cleanExtraBasedir('/a:/a') === '/a', 'duplicates dropped');
foreach (['relative/path', '/a/../b', '/a//b', '/a b', "/a\nb", '/a;rm', '/' . str_repeat('x', 300), '$HOME', '/a:b'] as $bad) {
	$threw = false;
	try {
		KSw::cleanExtraBasedir($bad);
	} catch (lxException $e) {
		$threw = true;
	}
	check($threw, 'path list refused: ' . json_encode(substr($bad, 0, 20)));
}

echo "== dead code\n";
check(!str_contains($lib, 'function auto_update'), 'auto_update() is gone');
check(!str_contains($scav, 'auto_update();') && str_contains($scav, 'KloxoTimezone::apply();'), 'scavenge no longer runs the old updater');

echo "\n$ok passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
