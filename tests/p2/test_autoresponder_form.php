<?php
/**
 * Mail Account > Set Auto Responder with no autoresponders threw an lxException
 * that do_updateform's generic catch hid as "The requested form could not be loaded."
 */
declare(strict_types=1);

$pass = 0;
$fail = 0;
function ok(string $d): void { global $pass; $pass++; printf("  ok   %s\n", $d); }
function bad(string $d, string $x = ''): void
{
	global $fail;
	$fail++;
	printf("  FAIL %s\n", $d);
	if ($x !== '') {
		printf("       %s\n", $x);
	}
}

$root = dirname(__DIR__, 2) . '/kloxo';
$doc = $root . '/httpdocs';
putenv('KLOXO_ROOT=' . $root);
$_SERVER['DOCUMENT_ROOT'] = $doc;
chdir($doc);
error_reporting(E_ALL & ~E_DEPRECATED);
ini_set('display_errors', '0');

include_once $doc . '/lib/html/include.php';

global $login;
$login = new Client(null, 'localhost', 'admin');
$login->nname = 'admin';
$m = new Mailaccount(null, 'localhost', 'info@mesrob.com');
$m->nname = 'info@mesrob.com';
$m->__listtype_autoresponder = 'fullist';
$m->autoresponder_l = array();
try {
	$m->updateform('autores', array());
	bad('autores form with no autoresponders throws a readable lxException');
} catch (lxInfoException $e) {
	ok('autores form with no autoresponders throws a notice (lxInfoException), not an error');
} catch (lxException $e) {
	bad('autores form with no autoresponders throws a notice (lxInfoException), not an error');
} catch (Throwable $e) {
	bad('autores form with no autoresponders throws a readable lxException', get_class($e));
}

$a = new Autoresponder(null, 'localhost', 'x___info@mesrob.com');
$a->autores_name = 'x';
$m->autoresponder_l = array('x___info@mesrob.com' => $a);
try {
	$f = $m->updateform('autores', array());
	if (isset($f['autores_name'][1]['x___info@mesrob.com'])) {
		ok('autores form lists the existing autoresponder');
	} else {
		bad('autores form lists the existing autoresponder');
	}
} catch (Throwable $e) {
	bad('autores form lists the existing autoresponder', $e->getMessage());
}

// Add / Set / Enable live on the Auto Responders screen: Mail Account + Auto Responders.
global $ghtml;
$ghtml = new HtmlLib();
$expect = array('a=show', 'a=list&c=autoresponder');
foreach (array('autores', 'enable_autorespond', 'disable_autorespond') as $sa) {
	$ghtml->__http_vars['frm_subaction'] = $sa;
	$pl = array('property' => array());
	$m->createShowPropertyList($pl);
	$tabs = $pl['property'];
	if ($tabs === $expect) {
		ok("sa=$sa shows Mail Account and Auto Responders");
	} else {
		bad("sa=$sa shows Mail Account and Auto Responders", json_encode($tabs));
	}
}
$listTabs = Autoresponder::createListAlist($m, 'autoresponder');
if ($listTabs === $expect) {
	ok('Auto Responders list keeps Mail Account and drops Add, Set and Enable tabs');
} else {
	bad('Auto Responders list keeps Mail Account and drops Add, Set and Enable tabs', json_encode($listTabs));
}
$ghtml->__http_vars['frm_subaction'] = 'password';
$pl = array('property' => array());
$m->createShowPropertyList($pl);
if ($pl['property'] === array('a=updateform&sa=password')) {
	ok('other Mail Account pages keep their single tab');
} else {
	bad('other Mail Account pages keep their single tab', json_encode($pl['property']));
}
unset($ghtml->__http_vars['frm_subaction']);

// The info alert the notice is shown in: green info box, plain text, escaped.
$h = new HtmlLib();
ob_start();
$h->print_inline_alert(htmlspecialchars('First add <b>some</b>', ENT_QUOTES), 'info');
$box = (string)ob_get_clean();
if (str_contains($box, 'kloxo-inline-info') && str_contains($box, 'First add &lt;b&gt;some')) {
	ok('notice renders in the info box with escaped text');
} else {
	bad('notice renders in the info box with escaped text', $box);
}

$src = (string)file_get_contents($doc . '/theme/coredisplaylib.php');
if (str_contains($src, 'catch (lxInfoException $e)')
	&& str_contains($src, 'contentNotice')
	&& str_contains($src, "print_inline_alert(htmlspecialchars(\$contentNotice")
	&& str_contains($src, "print_inline_alert(htmlspecialchars(\$contentError")) {
	ok('show page prints notices as info messages and other lxException text as plain text');
} else {
	bad('show page prints notices as info messages and other lxException text as plain text');
}


$css = (string) file_get_contents($doc . '/theme/css/kloxo-toast.css');
$js = (string) file_get_contents($doc . '/theme/js/kloxo-toast.js');
if (str_contains($css, 'div.kloxo-toast.kloxo-inline-alert')
	&& str_contains($css, 'position: relative')
	&& str_contains($js, 'kloxo-inline-alert')
	&& str_contains($src, 'contentNotice')
	&& str_contains($src, 'printShowSelectBox')) {
	ok('autoresponder notice is in-flow at top of content (not fixed Status toast)');
} else {
	bad('autoresponder notice is in-flow at top of content (not fixed Status toast)');
}

// AR / FR icons: an update function that returns null has changed the object itself;
// do_desc_update used to report that as a failure ("Update failed: Toggle Autorespond").
$t = new Mailaccount(null, 'localhost', 'info@mesrob.com');
$t->nname = 'info@mesrob.com';
$t->autorespond_status = 'off';
$t->forward_status = 'on';
try {
	$r1 = do_desc_update($t, 'toggle_autorespond', array());
	check_ret($r1 === true && $t->autorespond_status === 'on', 'Toggle Autorespond succeeds and flips off -> on', var_export($r1, true) . ' ' . $t->autorespond_status);
	$r2 = do_desc_update($t, 'toggle_autorespond', array());
	check_ret($r2 === true && $t->autorespond_status === 'off', 'Toggle Autorespond succeeds and flips on -> off', var_export($r2, true));
	$r3 = do_desc_update($t, 'toggle_forward', array());
	check_ret($r3 === true && $t->forward_status === 'off', 'Toggle Forward (FR) succeeds too', var_export($r3, true));
} catch (Throwable $e) {
	bad('do_desc_update on a mail account toggle', get_class($e) . ': ' . $e->getMessage());
}
$odesc = (string) file_get_contents($doc . '/lib/html/objectactionlib.php');
check_ret(str_contains($odesc, 'return $param === false ? false : true;'), 'only an explicit false from an update function is a failure');

function check_ret(bool $c, string $d, string $x = ''): void { $c ? ok($d) : bad($d, $x); }

echo "$pass passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
