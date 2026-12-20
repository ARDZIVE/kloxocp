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
	&& !str_contains((string) ($html['html'] ?? ''), 'https://evil.test') && !str_contains((string) ($html['html'] ?? ''), 'javascript:'),
	'HTML preview drops script, handlers, remote images and javascript URLs', (string) ($html['html'] ?? ''));
$styled = KloxoMailView::sanitizeHtml('<p style="background:url(https://evil.test/x)">x</p><p style="color:red">ok</p>');
check(!str_contains($styled, 'evil.test') && str_contains($styled, 'color:red'),
	'HTML preview drops remote CSS urls and keeps plain colours', $styled);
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
$php = (string) file_get_contents($repo . '/kloxo/httpdocs/theme/lbin/mail-view.php');
check(str_contains($php, 'hash_equals') && str_contains($php, 'KloxoMailView::allows')
	&& str_contains($php, 'JSON_HEX_TAG') && str_contains($php, "array('Mailcontent', 'readForView')"),
	'endpoint checks the session token, mailbox owner and reads through the backend');
$mc = (string) file_get_contents($repo . '/kloxo/httpdocs/driver/mmail/mailcontentlib.php');
check(str_contains($mc, 'function readForView') && str_contains($mc, 'KloxoMailView::read'),
	'backend mail driver can open one message for the modal');
check(str_contains($mc, "function defaultSort() { return 'date'; }")
	&& str_contains($mc, "function defaultSortDir() { return 'desc'; }")
	&& str_contains($mc, 'function normalizeListSort')
	&& str_contains($mc, 'function display($var)'),
	'Spam Training defaults to Date descending');
$htmlLib = (string) file_get_contents($repo . '/kloxo/httpdocs/theme/htmllib.php');
check(str_contains($htmlLib, 'kloxo-mail-view.js'), 'panel pages load the Spam Training modal script');
check(str_contains($htmlLib, 'Mailcontent::normalizeListSort'),
	'list renderer treats the old nname sort as Date descending');

$sortDir = $dir;
$oldMsg = $sortDir . '/sort-old';
$midMsg = $sortDir . '/sort-mid';
$newMsg = $sortDir . '/sort-new';
file_put_contents($oldMsg, "From: a@example.test\r\nSubject: Old\r\nDate: Wed, 27 Jan 2016 13:16:36 -0600 (CST)\r\n\r\nold\r\n");
file_put_contents($midMsg, "From: a@example.test\r\nSubject: Mid\r\nDate: 22 Oct 2018 12:43:08 -0000\r\n\r\nmid\r\n");
file_put_contents($newMsg, "From: a@example.test\r\nSubject: New\r\nDate: Thu, 10 Nov 2018 09:00:00 +0000\r\n\r\nnew\r\n");
touch($oldMsg, time());
touch($midMsg, time() - 86400);
touch($newMsg, time() - 172800);
$sorted = KloxoBackup::listMailboxMessages('annonce@example.test');
$order = array();
foreach ($sorted as $row) {
	$subj = (string) ($row['subject'] ?? '');
	if ($subj === 'Old' || $subj === 'Mid' || $subj === 'New') {
		$order[] = $subj;
	}
}
check($order === array('New', 'Mid', 'Old'),
	'Spam Training lists newest Date first even when mtime and header text disagree',
	implode(',', $order));
$bySub = array();
foreach ($sorted as $row) {
	$bySub[(string) ($row['subject'] ?? '')] = $row;
}
check(isset($bySub['New']['date']) && is_numeric($bySub['New']['date'])
	&& (string) ($bySub['New']['datetext'] ?? '') === 'Thu, 10 Nov 2018 09:00:00 +0000',
	'list rows keep a numeric Date sort key and the original header text');
check(KloxoBackup::mailDateTimestamp('Wed, 27 Jan 2016 13:16:36 -0600 (CST)', 1) > 1,
	'Date headers with a parenthetical zone parse');
check(str_contains($mc, "\$sortby === 'nname'") && str_contains($mc, "\$sortdir = 'desc'"),
	'the old nname/asc session sort becomes Date descending');

$capBase = sys_get_temp_dir() . '/kloxo-mail-sort-' . getmypid();
$capDir = $capBase . '/var/vmail/cap.test/box/Maildir/cur';
@mkdir($capDir, 0700, true);
$prevPrefix = KloxoBackup::$fsPrefix;
KloxoBackup::$fsPrefix = $capBase;
for ($i = 1; $i <= 201; $i++) {
	$day = str_pad((string) $i, 3, '0', STR_PAD_LEFT);
	file_put_contents($capDir . '/m' . $day, "Subject: m{$day}\r\nDate: " . gmdate('D, d M Y H:i:s O', 1600000000 + $i) . "\r\n\r\nx\r\n");
}
$capped = KloxoBackup::listMailboxMessages('box@cap.test');
KloxoBackup::$fsPrefix = $prevPrefix;
check(count($capped) === 200, 'Spam Training keeps at most 200 messages', (string) count($capped));
check(($capped[0]['subject'] ?? '') === 'm201' && ($capped[199]['subject'] ?? '') === 'm002',
	'the 200 kept messages are the newest by Date',
	($capped[0]['subject'] ?? '') . '..' . ($capped[199]['subject'] ?? ''));
exec('rm -rf ' . escapeshellarg($capBase));

exec('rm -rf ' . escapeshellarg($base));
printf("%d passed, %d failed\n", $pass, $fail);
exit($fail === 0 ? 0 : 1);
