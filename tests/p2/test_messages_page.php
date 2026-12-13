<?php
/** Messages page (Atlas inbox, composer, reader): server data island, assets, safety rules. Source checks. */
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
$php = (string) file_get_contents($root . 'lib/ticket/smessagelib.php');
$core = (string) file_get_contents($root . 'theme/coredisplaylib.php');
$html = (string) file_get_contents($root . 'theme/htmllib.php');
$js = (string) file_get_contents($root . 'theme/js/atlas-messages.js');
$css = (string) file_get_contents($root . 'theme/css/atlas-messages.css');
$lang = (string) file_get_contents($root . 'lang/en-us/langkeywordlib.php');
$mes = (string) file_get_contents($root . 'lang/en-us/messagelib.php');

check(strpos($php, 'static function inboxData(') !== false && strpos($php, 'usort($out') !== false, 'inbox data is built server side and sorted newest first');
check(strpos($php, 'JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT') !== false, 'data island JSON cannot close the script tag');
check(strpos($php, 'id="kloxo-inbox-data"') !== false && strpos($core, "Smessage::printListExtra(\$object)") !== false, 'list page prints the data island');
check(strpos($php, 'message_needs_a_recipient') !== false && strpos($lang, "message_needs_a_recipient") !== false, 'a message without recipients is refused on the server');
check(strpos($php, 'read_status_f') !== false, 'author sees who has read the message');
check(strpos($html, 'atlas-messages.css') !== false && strpos($html, 'atlas-messages.js') !== false, 'assets are loaded in the Atlas block');
check(strpos($mes, "'smessage' =>") !== false, 'delete confirmation has message wording');

check(strpos($js, 'innerHTML') !== false, 'script builds markup');
// every innerHTML assignment/el() HTML argument must be a constant or svg(); user text goes through textContent
check(strpos($js, 'txt(') !== false && strpos($js, 'textContent') !== false, 'user text is inserted with textContent');
check(preg_match('/innerHTML\s*=\s*[^;]*\b(m\.subject|m\.snippet|m\.from|body|subject)\b/', $js) !== 1, 'no message field is written through innerHTML');
check(strpos($js, 'data-at-error-ms') !== false || strpos($js, "'data-at-error-ms'") !== false || strpos($js, 'atError') !== false || strpos($js, 'data-at-error') !== false, 'failures are recorded on <html>');
check(strpos($js, 'ms-hide') !== false && strpos($css, '.ms-hide') !== false, 'legacy elements are hidden, not removed (legacy page still posts)');
check(strpos($js, 'kloxo-inbox-data') !== false, 'reads the server data island');
check(strpos($css, 'prefers-reduced-motion') !== false && strpos($css, '@media (max-width: 680px)') !== false, 'reduced motion and phone layout');
check(preg_match_all('/^[^\/\n]*\{/m', $css) > 50 && preg_match('/^(?!body\.atlas|html body\.atlas|html\.at-ms|@|\}|\s|\/|:root|\*)/m', $css) !== 1, 'CSS rules are scoped to body.atlas');

exit($fail === 0 ? 0 : 1);
