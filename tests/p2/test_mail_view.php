<?php
/**
 * Spam Training message reader: mailbox path checks, MIME, HTML sanitising.
 * php-cli only. Live Ubuntu Maildir reads are UNVERIFIED.
 */
declare(strict_types=1);

$pass = 0;
$fail = 0;
function check(bool $c, string $d, string $x = ''): void
{
	global $pass, $fail;
	if ($c) {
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
require $repo . '/kloxo/httpdocs/lib/php/kloxo_backup.php';
require $repo . '/kloxo/httpdocs/lib/php/kloxo_mailview.php';

$base = sys_get_temp_dir() . '/kloxo-mail-view-' . getmypid();
@mkdir($base, 0700, true);
KloxoBackup::$fsPrefix = $base;
$dir = $base . '/var/vmail/example.test/annonce/Maildir/cur';
@mkdir($dir, 0700, true);
$other = $base . '/var/vmail/example.test/other/Maildir/cur';
@mkdir($other, 0700, true);

$plain = $dir . '/msg:2,S';
file_put_contents($plain, "From: Ann <ann@example.test>\r\nTo: annonce@example.test\r\nSubject: =?UTF-8?Q?Hello_=3Cworld=3E?=\r\nDate: Sun, 20 Dec 2026 08:00:00 +0000\r\nMessage-ID: <a@example.test>\r\n\r\nPlain body\r\n");
$token = KloxoMailView::encodeToken($plain);
$got = KloxoMailView::read('annonce@example.test', $token);
check(!empty($got['ok']) && ($got['subject'] ?? '') === 'Hello <world>', 'encoded subject is decoded', json_encode($got['subject'] ?? null));
check(($got['text'] ?? '') === "Plain body\n" || str_contains((string) ($got['text'] ?? ''), 'Plain body'), 'plain body is returned as text');
check(($got['from'] ?? '') === 'Ann <ann@example.test>', 'From header is returned');
check(str_contains((string) ($got['header_text'] ?? ''), 'From: Ann <ann@example.test>')
	&& str_contains((string) ($got['header_text'] ?? ''), 'Message-ID: <a@example.test>')
	&& ($got['to'] ?? '') === 'annonce@example.test' && ($got['date'] ?? '') === 'Sun, 20 Dec 2026 08:00:00 +0000',
	'the reader returns the header text and the Details fields', (string) ($got['header_text'] ?? ''));

$htmlFile = $dir . '/html1';
file_put_contents($htmlFile, "From: a@example.test\r\nSubject: Html\r\nMIME-Version: 1.0\r\nContent-Type: multipart/mixed; boundary=\"b1\"\r\n\r\n"
	. "--b1\r\nContent-Type: text/html; charset=UTF-8\r\n\r\n"
	. "<p onclick=\"alert(1)\">Hi</p><script>alert(2)</script><img src=\"https://evil.test/x\">"
	. "<a href=\"javascript:alert(3)\">x</a>\r\n"
	. "--b1\r\nContent-Type: application/pdf\r\nContent-Disposition: attachment; filename=\"invoice.pdf\"\r\nContent-Transfer-Encoding: base64\r\n\r\nAAAA\r\n"
	. "--b1--\r\n");
$html = KloxoMailView::read('annonce@example.test', KloxoMailView::encodeToken($htmlFile));
check(!empty($html['ok']) && str_contains((string) ($html['text'] ?? ''), 'Hi'), 'HTML message yields a text body', (string) ($html['text'] ?? ''));
check(!str_contains((string) ($html['html'] ?? ''), '<script') && !str_contains((string) ($html['html'] ?? ''), 'onclick')
	&& !str_contains((string) ($html['html'] ?? ''), 'https://evil.test') && !str_contains((string) ($html['html'] ?? ''), 'javascript:')
	&& !str_contains((string) ($html['html'] ?? ''), '<img') && !str_contains((string) ($html['html'] ?? ''), '<a'),
	'HTML preview drops script, handlers, images, links and javascript URLs', (string) ($html['html'] ?? ''));
$styled = KloxoMailView::sanitizeHtml('<p style="background:url(https://evil.test/x)">x</p><p style="color:red">ok</p>'
	. '<img src="https://evil.test/p.png" alt="pic"><a href="https://evil.test/go">go</a><picture><source srcset="https://evil.test/s"></picture>');
check(!str_contains($styled, 'evil.test') && str_contains($styled, 'color:red')
	&& !str_contains($styled, '<img') && !str_contains($styled, '<a') && !str_contains($styled, '<picture')
	&& str_contains($styled, 'go'),
	'HTML preview drops remote CSS urls, images and links and keeps plain colours', $styled);
check(isset($html['attachments'][0]['name']) && $html['attachments'][0]['name'] === 'invoice.pdf',
	'attachment is listed by name and is not inlined');

$legacyDir = $base . '/var/vmail/annonce/Maildir/cur';
@mkdir($legacyDir, 0700, true);
file_put_contents($legacyDir . '/old1', "Subject: legacy\r\n\r\nlegacy body\r\n");
$legacy = KloxoMailView::read('annonce@example.test', 'old1');
check(!empty($legacy['ok']) && str_contains((string) ($legacy['text'] ?? ''), 'legacy body'),
	'a message in the older user Maildir can be opened', (string) ($legacy['text'] ?? ''));

$qp = $dir . '/qp1';
file_put_contents($qp, "Subject: qp\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: quoted-printable\r\n\r\nCaf=C3=A9\r\n");
$qpGot = KloxoMailView::read('annonce@example.test', 'qp1');
check(!empty($qpGot['ok']) && str_contains((string) ($qpGot['text'] ?? ''), 'Café'), 'quoted-printable body is decoded', (string) ($qpGot['text'] ?? ''));

file_put_contents($other . '/secret', "Subject: other\r\n\r\nnope\r\n");
$cross = KloxoMailView::read('annonce@example.test', KloxoMailView::encodeToken($other . '/secret'));
check(empty($cross['ok']), 'a file from another mailbox is refused');

$trav = KloxoMailView::read('annonce@example.test', $dir . '/../../../../../../etc/passwd');
check(empty($trav['ok']), 'path traversal is refused');

$link = $dir . '/link1';
@symlink('/etc/passwd', $link);
$sym = KloxoMailView::read('annonce@example.test', KloxoMailView::encodeToken($link));
check(empty($sym['ok']), 'a symlink is refused');
@unlink($link);

$big = $dir . '/big1';
file_put_contents($big, str_repeat('A', KloxoMailView::MAX_BYTES + 10));
$bigGot = KloxoMailView::read('annonce@example.test', 'big1');
check(($bigGot['error'] ?? '') === 'message_too_large', 'an oversized message is refused');

check(KloxoMailView::allows(true, 'client-admin', 'annonce@example.test', 'mmail-example.test', 'client-armcath', static fn($c) => '') === true,
	'admin may open a mailbox that belongs to its domain');
check(KloxoMailView::allows(false, 'client-armcath', 'annonce@example.test', 'mmail-example.test', 'client-armcath', static fn($c) => 'client-admin') === true,
	'the owning client may open the mailbox');
check(KloxoMailView::allows(false, 'client-bob', 'annonce@example.test', 'mmail-example.test', 'client-armcath', static fn($c) => 'client-admin') === false,
	'another client may not open the mailbox');
check(KloxoMailView::allows(false, 'client-reseller', 'annonce@example.test', 'mmail-example.test', 'client-armcath', static fn($c) => $c === 'client-armcath' ? 'client-reseller' : '') === true,
	'a parent reseller may open the mailbox');
check(KloxoMailView::allows(true, 'client-admin', 'annonce@example.test', 'mmail-other.test', 'client-armcath', static fn($c) => '') === false,
	'a mailbox whose parent is not its domain is refused');

$js = (string) file_get_contents($repo . '/kloxo/httpdocs/theme/js/kloxo-mail-view.js');
check(str_contains($js, 'textContent') && str_contains($js, "setAttribute('sandbox', '')")
	&& str_contains($js, 'X-Kloxo-Token') && !str_contains($js, 'innerHTML'),
	'modal inserts mail with textContent and a sandboxed iframe');
check(str_contains($js, "label: 'Details'") && str_contains($js, "label: 'Headers'")
	&& str_contains($js, "label: 'Text'") && str_contains($js, "label: 'HTML'")
	&& str_contains($js, "['From', data.from]") && str_contains($js, "['To', data.to]")
	&& str_contains($js, "['Date', data.date]") && str_contains($js, "['Return-Path', data.return_path]")
	&& str_contains($js, "['Message-ID', data.message_id]") && str_contains($js, "['Mailbox', data.mailbox]")
	&& str_contains($js, 'header_text') && str_contains($js, "data-tab', 'text'")
	&& str_contains($js, 'data.text') && str_contains($js, "default-src \\'none\\'; style-src \\'unsafe-inline\\'")
	&& !str_contains($js, 'img-src'),
	'the message modal has Details, Headers, Text and HTML tabs');
$php = (string) file_get_contents($repo . '/kloxo/httpdocs/theme/lbin/mail-view.php');
check(str_contains($php, 'hash_equals') && str_contains($php, 'KloxoMailView::allows')
	&& str_contains($php, 'JSON_HEX_TAG') && str_contains($php, "array('Mailcontent', 'readForView')"),
	'endpoint checks the session token, mailbox owner and reads through the backend');
$mc = (string) file_get_contents($repo . '/kloxo/httpdocs/driver/mmail/mailcontentlib.php');
check(str_contains($mc, 'function readForView') && str_contains($mc, 'KloxoMailView::read'),
	'backend mail driver can open one message for the modal');
check(str_contains($mc, 'function pageSizes') && str_contains($mc, 'PAGE_ALL')
	&& str_contains($mc, "'All'"),
	'Spam Training page sizes include All');

$many = $base . '/var/vmail/example.test/many/Maildir/cur';
@mkdir($many, 0700, true);
for ($i = 1; $i <= 210; $i++) {
	file_put_contents($many . '/m' . $i, "Subject: m{$i}\r\n\r\nbody\r\n");
	touch($many . '/m' . $i, 1700000000 + $i);
}
$all = KloxoBackup::listMailboxMessages('many@example.test');
check(count($all) === 210, 'Spam Training lists every message, including past 200', (string) count($all));
check(($all[0]['subject'] ?? '') === 'm210', 'the newest message is first', (string) ($all[0]['subject'] ?? ''));
$p1 = KloxoBackup::listMailboxPage('many@example.test', 0, 50, '', 'nname', 'asc');
$p2 = KloxoBackup::listMailboxPage('many@example.test', 50, 50, '', 'nname', 'asc');
$names1 = array_column($p1['rows'], 'nname');
$names2 = array_column($p2['rows'], 'nname');
check(($p1['total'] ?? 0) === 210 && count($names1) === 50 && ($p2['total'] ?? 0) === 210 && count($names2) === 50
	&& $names1 !== array() && array_intersect($names1, $names2) === array(),
	'each Spam Training page is one slice and the total stays the full mailbox',
	(string) count($names1) . '+' . (string) count($names2));
$sentDir = $base . '/var/vmail/example.test/fold/Maildir/.Sent/cur';
@mkdir($sentDir, 0700, true);
@mkdir($base . '/var/vmail/example.test/fold/Maildir/cur', 0700, true);
file_put_contents($base . '/var/vmail/example.test/fold/Maildir/cur/in1', "Subject: inbox-one\r\n\r\nin\r\n");
file_put_contents($sentDir . '/out1', "Subject: sent-one\r\n\r\nout\r\n");
$archiveDir = $base . '/var/vmail/example.test/fold/Maildir/Archive/cur';
@mkdir($archiveDir, 0700, true);
file_put_contents($archiveDir . '/ar1', "Subject: archive-one\r\n\r\nar\r\n");
$nested = $base . '/var/vmail/example.test/fold/Maildir/.Sent/Clients/cur';
@mkdir($nested, 0700, true);
file_put_contents($nested . '/cl1', "Subject: client-one\r\n\r\ncl\r\n");
$fold = KloxoBackup::listMailboxMessages('fold@example.test');
$foldSubjects = array_column($fold, 'subject');
$foldWhere = array();
foreach ($fold as $row) {
	$foldWhere[$row['subject'] ?? ''] = $row['location'] ?? '';
}
check(count($fold) === 4 && isset($foldWhere['inbox-one'], $foldWhere['sent-one'], $foldWhere['archive-one'], $foldWhere['client-one']),
	'Spam Training includes messages in other Maildir folders', implode(',', $foldSubjects));
check(($foldWhere['inbox-one'] ?? '') === 'INBOX' && ($foldWhere['sent-one'] ?? '') === 'Sent'
	&& ($foldWhere['archive-one'] ?? '') === 'Archive' && ($foldWhere['client-one'] ?? '') === 'Sent/Clients',
	'each message is labelled with its folder', json_encode($foldWhere));
$us = $base . '/var/vmail/example.test/bob_smith/cur';
@mkdir($us, 0700, true);
file_put_contents($us . '/u1', "Subject: underscore-box\r\n\r\nu\r\n");
$usRows = KloxoBackup::listMailboxMessages('bob_smith@example.test');
check(count($usRows) === 1 && ($usRows[0]['subject'] ?? '') === 'underscore-box' && ($usRows[0]['location'] ?? '') === 'INBOX',
	'a mailbox whose name contains an underscore is listed', json_encode($usRows));
$dot = $base . '/var/vmail/aklor.com/hampik.talatinian/Maildir/cur';
@mkdir($dot, 0700, true);
file_put_contents($dot . '/1700000001.old', "Subject: older\r\n\r\nold\r\n");
file_put_contents($dot . '/1700000003.new', "Subject: newer\r\n\r\nnew\r\n");
file_put_contents($dot . '/1700000002.mid', "Subject: middle\r\n\r\nmid\r\n");
$dotPage = KloxoBackup::listMailboxPage('hampik.talatinian@aklor.com', 0, 2, '', 'date', 'asc');
check(($dotPage['total'] ?? 0) === 3 && count($dotPage['rows']) === 2
	&& ($dotPage['rows'][0]['subject'] ?? '') === 'older' && ($dotPage['rows'][1]['subject'] ?? '') === 'middle',
	'a dotted mailbox sorted by date lists a page without reading every message', json_encode($dotPage));
$enc = $base . '/var/vmail/example.test/fold/Maildir/cur/enc1';
file_put_contents($enc, "From: =?UTF-8?Q?Ann_Example?= <ann@example.test>\r\nSubject: =?UTF-8?Q?Hello_=3Cworld=3E?=\r\n\r\nbody\r\n");
$encRows = KloxoBackup::listMailboxMessages('fold@example.test');
$encHit = null;
foreach ($encRows as $row) {
	if (($row['subject'] ?? '') === 'Hello <world>') {
		$encHit = $row;
	}
}
check(is_array($encHit) && ($encHit['from'] ?? '') === 'Ann Example <ann@example.test>',
	'Spam Training decodes the subject and From shown in the list', json_encode($encHit));
$found = KloxoBackup::listMailboxPage('fold@example.test', 0, 50, 'client-one', 'nname', 'asc');
check(($found['total'] ?? 0) === 1 && (($found['rows'][0]['subject'] ?? '') === 'client-one'),
	'Spam Training search matches the subject', json_encode($found));
$nestedFile = $nested . '/cl1';
$nestedGot = KloxoMailView::read('fold@example.test', KloxoMailView::encodeToken($nestedFile));
check(!empty($nestedGot['ok']), 'a nested folder message can be opened from the list', json_encode($nestedGot));
$usGot = KloxoMailView::read('bob_smith@example.test', KloxoMailView::encodeToken($us . '/u1'));
check(!empty($usGot['ok']), 'a mailbox stored without a Maildir wrapper can be opened', json_encode($usGot));

$lx = (string) file_get_contents($repo . '/kloxo/httpdocs/lib/php/lxlib.php');
if (preg_match('/function kloxo_pager_window\(int \$current, int \$total\): array\n\{.*?\n\}/s', $lx, $fn) === 1) {
	eval($fn[0]);
}
$win = function_exists('kloxo_pager_window') ? kloxo_pager_window(8, 20) : array();
check($win === array(1, 0, 6, 7, 8, 9, 10, 0, 20), 'pager window keeps first, nearby and last pages', json_encode($win));
check(kloxo_pager_window(1, 4) === array(1, 2, 3, 4), 'a short mailbox lists every page');
$htmlLibPager = (string) file_get_contents($repo . '/kloxo/httpdocs/theme/htmllib.php');
check(str_contains($htmlLibPager, "=== 'mailcontent'") && str_contains($htmlLibPager, 'kloxo_pager_window')
	&& str_contains($htmlLibPager, "'Prev'") && str_contains($htmlLibPager, "'Next'"),
	'Spam Training pager shows Prev, nearby pages and Next');
check(str_contains($htmlLibPager, 'checkIfFilter($login->getHPFilter($filtername))'),
	'an empty Spam Training list does not blame a date sort on search');
$lxclass = (string) file_get_contents($repo . '/kloxo/httpdocs/lib/php/lxclass.php');
check(str_contains($lxclass, 'Mailcontent::$paged') && str_contains($mc, 'listMailboxPage'),
	'a paged Spam Training list is not sliced a second time');
$htmlLib = (string) file_get_contents($repo . '/kloxo/httpdocs/theme/htmllib.php');
check(str_contains($htmlLib, 'kloxo-mail-view.js'), 'panel pages load the Spam Training modal script');
$mailCss = (string) file_get_contents($repo . '/kloxo/httpdocs/theme/css/atlas.css');
check(str_contains($mailCss, "body.atlas .kloxo-mail-modal .kmv-card {\n\twidth: min(52rem, 100%); max-height: 100%;")
	&& str_contains($mailCss, '.kmv-body { flex: 1 1 auto; min-height: 0;')
	&& str_contains($mailCss, 'body.atlas .kloxo-mail-modal { padding-bottom: 96px; }'),
	'a long Spam Training message scrolls inside a modal that stays on screen');

exec('rm -rf ' . escapeshellarg($base));
printf("%d passed, %d failed\n", $pass, $fail);
exit($fail === 0 ? 0 : 1);
