<?php
/**
 * Old Kloxo-MR theme and leftover third-party bundles are gone.
 * Atlas stays the only panel look. Source checks only.
 */
declare(strict_types=1);

$root = dirname(__DIR__, 2);
$http = $root . '/kloxo/httpdocs';
$fail = 0;

function check(bool $c, string $d): void
{
	global $fail;
	printf("  %s %s\n", $c ? 'ok  ' : 'FAIL', $d);
	if (!$c) {
		$fail++;
	}
}

check(!is_dir($http . '/theme/skin/feather'), 'feather skin tree removed');
check(!is_file($http . '/theme/tab_feather.php'), 'tab_feather.php removed');
check(is_dir($http . '/theme/skin/simplicity/default'), 'simplicity skin kept for Atlas DOM');
check(!is_dir($http . '/theme/extjs'), 'ExtJS bundle removed');
check(!is_file($http . '/theme/css/ext-all.css'), 'ext-all.css removed');
check(!is_dir($http . '/theme/background'), 'old theme backgrounds removed');
check(!is_dir($http . '/theme/js/xpmenu'), 'xpmenu JS removed');
check(!is_dir($http . '/webdisk'), 'webdisk removed');
check(!is_dir($http . '/sesubmit'), 'sesubmit removed');
check(!is_dir($root . '/kloxo/file/formmail'), 'formmail removed');
check(!is_file($http . '/lib/extra/class.pop3.php'), 'PHPMailer POP3 leftover removed');
check(!is_file($http . '/lib/urlrewrite/example0.php'), 'urlrewrite examples removed');

$skin = (string) file_get_contents($http . '/lib/client/lxclient.php');
check(str_contains($skin, 'return "/theme/skin/simplicity/default/";'), 'getSkinDir always returns simplicity');

$html = (string) file_get_contents($http . '/theme/htmllib.php');
check(str_contains($html, 'function atlasEnabled(): bool'), 'atlasEnabled still present');
check(!str_contains($html, 'theme/extjs/js/ext-all.js'), 'htmllib no longer loads ExtJS');
check(!str_contains($html, 'theme/css", "ext-all.css"'), 'htmllib no longer loads ext-all.css');
check(str_contains($html, 'tab_simplicity.php'), 'tabs use tab_simplicity.php');

$index = (string) file_get_contents($http . '/index.php');
check(str_contains($index, "header('Location: /display.php?frm_action=show');"), 'index always opens the Atlas display page');
check(!str_contains($index, "\tdomainshow();"), 'index no longer builds the old frameset');

$menu = (string) file_get_contents($http . '/theme/skin/simplicity/default/menu.php');
check(!str_contains($menu, 'all_mailinglist'), 'All Mailing Lists removed from the menu');

$frame = (string) file_get_contents($http . '/theme/frame_left.php');
check(str_contains($frame, 'Location: /display.php'), 'old left frame redirects to the panel');
check(str_contains((string) file_get_contents($http . '/theme/frame_top.php'), 'Location: /display.php'), 'old top frame redirects to the panel');
check(str_contains((string) file_get_contents($http . '/theme/frame_bottom.php'), 'Location: /display.php'), 'old bottom frame redirects to the panel');
check(str_contains((string) file_get_contents($http . '/lbin/index.php'), 'Location: /display.php'), 'old frameset landing redirects to the panel');
check(!str_contains($html, 'Ext.BasicDialog'), 'htmllib no longer builds ExtJS dialogs');
check(!str_contains($html, 'YAHOO.util.DragDropMgr'), 'htmllib no longer builds YUI drag lists');
check(!str_contains($html, "skin_name === 'feather'") && !str_contains($html, 'div_mmm_feather'), 'htmllib has no feather skin branch');
check(!is_file($http . '/theme/css/header.css'), 'feather header.css removed');
check(!is_file($http . '/theme/js/drag.js'), 'YUI drag.js removed');
check(!is_file($http . '/theme/js/dragdrop.js'), 'YUI dragdrop.js removed');
check(!is_dir($http . '/theme/filecore'), 'old filecore helpers removed');

exit($fail === 0 ? 0 : 1);
