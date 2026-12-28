<?php
/**
 * Auto Responders is one reply desk: saved replies, the reply in use, sending on/off,
 * and the composer. Old Add / Set / Enable URLs open that screen.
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

global $login, $ghtml;
$login = new Client(null, 'localhost', 'admin');
$login->nname = 'admin';
$ghtml = new HtmlLib();
$ghtml->__http_vars['frm_o_o'] = array(
	array('class' => 'client', 'nname' => 'admin'),
	array('class' => 'mailaccount', 'nname' => 'news@hitpublish.ai'),
);
$ghtml->frm_o_o = $ghtml->__http_vars['frm_o_o'];

$m = new Mailaccount(null, 'localhost', 'news@hitpublish.ai');
$m->nname = 'news@hitpublish.ai';
$m->autorespond_status = 'off';
$m->autores_name = '';
$m->__listtype_autoresponder = 'fullist';
$m->autoresponder_l = array();

if (Autoresponder::isLegacyStudioRequest('GET', 'addform', 'autoresponder', '')
	&& Autoresponder::isLegacyStudioRequest('GET', 'updateform', '', 'autores')
	&& Autoresponder::isLegacyStudioRequest('GET', 'update', '', 'enable_autorespond')
	&& !Autoresponder::isLegacyStudioRequest('POST', 'add', 'autoresponder', '')
	&& !Autoresponder::isLegacyStudioRequest('POST', 'update', '', 'autores')
	&& !Autoresponder::isLegacyStudioRequest('GET', 'update', '', 'toggle_autorespond')
	&& !Autoresponder::isLegacyStudioRequest('GET', 'list', 'autoresponder', '')) {
	ok('old Add, Set and Enable GETs open the desk; posts and the list AR toggle stay');
} else {
	bad('old Add, Set and Enable GETs open the desk; posts and the list AR toggle stay');
}

try {
	Autoresponder::cleanAdd(array('autores_name' => '', 'reply_subject' => 'Hi'));
	bad('empty name is refused');
} catch (lxException $e) {
	ok('empty name is refused');
}
try {
	$clean = Autoresponder::cleanAdd(array(
		'autores_name' => '  Away  ',
		'reply_subject' => ' Re: away ',
		'text_message' => "Back Monday.\n",
		'rule' => '',
	));
	if ($clean['autores_name'] === 'Away' && $clean['reply_subject'] === 'Re: away') {
		ok('add trims the name and subject');
	} else {
		bad('add trims the name and subject', json_encode($clean));
	}
} catch (Throwable $e) {
	bad('add trims the name and subject', $e->getMessage());
}

ob_start();
Autoresponder::printStudio($m);
$empty = (string) ob_get_clean();
$needles = array(
	'id="kloxo-ar"',
	'Reply desk',
	'news@hitpublish.ai',
	'Save a reply, then turn sending on.',
	'name="frm_action" value="add"',
	'name="frm_o_cname" value="autoresponder"',
	'name="frm_autoresponder_c_autores_name"',
	'name="frm_autoresponder_c_reply_subject"',
	'name="frm_autoresponder_c_text_message"',
	'name="frm_token"',
	'name="frm_o_o[1][nname]" value="news@hitpublish.ai"',
	'Save reply',
	'Nothing saved yet',
);
$missing = array();
foreach ($needles as $n) {
	if (!str_contains($empty, $n)) {
		$missing[] = $n;
	}
}
if ($missing === array() && !str_contains($empty, 'First add some autoresponders')
	&& str_contains($empty, 'id="kar-send"')
	&& str_contains($empty, 'role="switch"')
	&& str_contains($empty, 'name="frm_subaction" value="enable_autorespond"')
	&& str_contains($empty, 'disabled')
	&& !str_contains($empty, 'id="kar-on"')
	&& !str_contains($empty, 'id="kar-off"')
	&& !str_contains($empty, ' checked')) {
	ok('empty desk shows the composer and keeps sending off');
} else {
	bad('empty desk shows the composer and keeps sending off', implode(', ', $missing));
}

$away = new Autoresponder(null, 'localhost', 'away___news@hitpublish.ai');
$away->nname = 'away___news@hitpublish.ai';
$away->autores_name = 'Away';
$away->reply_subject = 'Re: <away>';
$away->text_message = "Back Monday.\n<script>alert(1)</script>";
$away->rule = '';
$sale = new Autoresponder(null, 'localhost', 'sale___news@hitpublish.ai');
$sale->nname = 'sale___news@hitpublish.ai';
$sale->autores_name = 'Sale';
$sale->reply_subject = 'Offer';
$sale->text_message = 'Thanks';
$sale->send_rule = 'sale';
$m->autoresponder_l = array(
	$away->nname => $away,
	$sale->nname => $sale,
);
$m->autores_name = 'Away___mailaccount-news@hitpublish.ai';
$away->nname = 'Away___mailaccount-news@hitpublish.ai';
$m->autoresponder_l = array(
	$away->nname => $away,
	$sale->nname => $sale,
);
$m->autorespond_status = 'on';

ob_start();
Autoresponder::printStudio($m);
$html = (string) ob_get_clean();
if (str_contains($html, 'Sending <b>Away</b>')
	&& str_contains($html, 'Re: &lt;away&gt;')
	&& str_contains($html, 'Back Monday.')
	&& str_contains($html, '&lt;script&gt;alert(1)&lt;/script&gt;')
	&& !str_contains($html, '<script>alert(1)</script>')
	&& str_contains($html, 'In use')
	&& str_contains($html, 'name="frm_subaction" value="autores"')
	&& str_contains($html, 'name="frm_mailaccount_c_autores_name" value="sale___news@hitpublish.ai"')
	&& str_contains($html, 'name="frm_action" value="delete"')
	&& str_contains($html, 'name="frm_accountselect" value="sale___news@hitpublish.ai"')
	&& str_contains($html, 'id="kar-send"')
	&& str_contains($html, ' checked')
	&& str_contains($html, 'name="frm_subaction" value="disable_autorespond"')
	&& !str_contains($html, 'id="kar-on"')
	&& !str_contains($html, 'id="kar-off"')
	&& str_contains($html, 'name="frm_autoresponder_c_rule"')
	&& str_contains($html, '>sale</em>')) {
	ok('saved replies escape text and post Use, Delete and Off through the existing fields');
} else {
	bad('saved replies escape text and post Use, Delete and Off through the existing fields');
}

$core = (string) file_get_contents($doc . '/theme/coredisplaylib.php');
$htmlLib = (string) file_get_contents($doc . '/theme/htmllib.php');
$css = (string) file_get_contents($doc . '/theme/css/atlas-autores.css');
if (str_contains($core, 'Autoresponder::printStudio')
	&& str_contains($core, 'Autoresponder::redirectLegacyPages')
	&& str_contains($htmlLib, 'atlas-autores.css')
	&& str_contains($css, 'body.atlas .kloxo-ar')
	&& str_contains($css, 'kar-send')) {
	ok('list page prints the desk and Atlas loads its stylesheet');
} else {
	bad('list page prints the desk and Atlas loads its stylesheet');
}

echo "$pass passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
