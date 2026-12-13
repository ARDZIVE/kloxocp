<?php
/** Help Desk (Atlas ticket board, composer, conversation): server data islands, assets, safety rules. Source checks. */
declare(strict_types=1);

$fail = 0;
function check(bool $c, string $d): void
{
	global $fail;
	printf("  %s %s\n", $c ? 'ok  ' : 'FAIL', $d);
	if (!$c) {
		$fail++;
	}
}
$root = __DIR__ . '/../../kloxo/httpdocs/';
$tk = (string) file_get_contents($root . 'lib/ticket/ticketlib.php');
$th = (string) file_get_contents($root . 'lib/ticket/tickethistorylib.php');
$core = (string) file_get_contents($root . 'theme/coredisplaylib.php');
$html = (string) file_get_contents($root . 'theme/htmllib.php');
$js = (string) file_get_contents($root . 'theme/js/atlas-helpdesk.js');
$css = (string) file_get_contents($root . 'theme/css/atlas-helpdesk.css');
$mes = (string) file_get_contents($root . 'lang/en-us/messagelib.php');
$jsFlags = 'JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT';

check(strpos($tk, 'static function boardData(') !== false && strpos($tk, 'id="kloxo-ticket-board"') !== false, 'ticket board data island is printed by Ticket');
check(strpos($th, 'static function threadData(') !== false && strpos($th, 'id="kloxo-ticket-thread"') !== false, 'conversation data island is printed by TicketHistory');
check(strpos($tk, $jsFlags) !== false && strpos($th, $jsFlags) !== false, 'both islands are JSON_HEX_* encoded (cannot close the script tag)');
check(strpos($core, "\$cname === 'ticket' || \$cname === 'tickethistory'") !== false, 'do_list_class prints the islands next to the legacy lists');
check(strpos($tk, "preg_match('/^[0-9]{1,12}\$/'") !== false, 'the one history query only ever receives numeric ticket ids');
check(strpos($tk, "'admin' => (is_object(\$login)") !== false, 'board data says whether the viewer is the admin (staff-only controls)');
check(strpos($html, 'atlas-helpdesk.css') !== false && strpos($html, 'atlas-helpdesk.js') !== false, 'assets are loaded in the Atlas block');
check(strpos($mes, "'ticket' =>") !== false, 'delete confirmation has ticket wording');

check(substr_count($js, 'innerHTML') === 2, 'innerHTML is used only by the static-markup helper and to clear a node');
check(preg_match('/el\([^;]*\+\s*(t|m|o)\.(subject|text|from|to|category|snippet)\b/', $js) !== 1, 'no ticket/message field is passed as markup');
check(strpos($js, "doc.createTextNode(s)") !== false && strpos($js, 'renderBody') !== false, 'message text goes through the BBCode-to-DOM renderer (text nodes only)');
check(strpos($js, 'requestSubmit(submit)') !== false, 'sending goes through the legacy submit button (CSRF form untouched)');
check(strpos($js, "'--'") !== false || strpos($js, "indexOf('--') !== 0") !== false, 'the unusable "children" recipient is not offered');
check(strpos($js, "keep.value = ''") !== false, 'reply status defaults to "keep current" (empty value, server keeps the state)');
check(strpos($js, 'data-at-error-hd') !== false, 'failures are recorded on <html>');
check(strpos($js, 'hd-hide') !== false && strpos($css, '.hd-hide') !== false, 'legacy elements are hidden, not removed');
check(strpos($css, 'prefers-reduced-motion') !== false && strpos($css, '@media (max-width: 680px)') !== false && strpos($css, '@media (max-width: 900px)') !== false, 'reduced motion and phone/tablet layouts');
check(preg_match('/^(?!body\.atlas|html body\.atlas|html\.at-hdk|@|\}|\s|\/|:root|\*)/m', $css) !== 1, 'CSS rules are scoped to body.atlas');
check(strpos($css, ':root[data-theme="dark"]') !== false && strpos($css, 'prefers-color-scheme: dark') !== false, 'avatar and badge colours cover dark mode');

exit($fail === 0 ? 0 : 1);
