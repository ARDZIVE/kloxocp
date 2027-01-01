<?php
declare(strict_types=1);

/**
 * Notification inbox: the four Notification Configure events, unread state,
 * and click-through hrefs. php-cli only.
 */

$root = dirname(__DIR__, 2);
$doc = $root . '/kloxo/httpdocs';
require_once $doc . '/lib/php/kloxo_notifyinbox.php';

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

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$href = '/display.php?frm_action=show&frm_o_o[0][class]=client&frm_o_o[0][nname]=admin&frm_o_o[1][class]=ticket&frm_o_o[1][nname]=1';
check(KloxoNotifyInbox::kindLabel('ticketchange') === 'Ticket changed', 'ticket change has a readable kind label');
check(KloxoNotifyInbox::kindGroup('ticketadd') === 'ticket' && KloxoNotifyInbox::kindGroup('addstuff') === 'account', 'ticket and account events sit in separate groups');
check(KloxoNotifyInbox::sourceLabel('ticketadd') === 'HelpDesk' && KloxoNotifyInbox::sourceLabel('addstuff') === 'Accounts', 'each kind maps to a readable source label');
check(KloxoNotifyInbox::summaryShort('Account added: bob', 'client bob has been added') === 'bob', 'the dropdown summary drops the repeated title prefix');
check(KloxoNotifyInbox::viewUrl(12) === KloxoNotifyInbox::VIEW . '&frm_notification_id=12', 'each notification has a dedicated view URL');
check(KloxoNotifyInbox::whenLabel(time()) !== '', 'a stored time gets a when label');
check(KloxoNotifyInbox::agoLabel(time()) === 'just now', 'a fresh row reads as just now');
check(KloxoNotifyInbox::bucketLabel(time()) === 'Today' && KloxoNotifyInbox::bucketLabel(time() - 90000) === 'Yesterday', 'the board groups rows by day');
check(KloxoNotifyInbox::PAGE === '/display.php?frm_action=show&frm_subaction=notifyinbox', 'the full inbox is a panel page');
check(KloxoNotifyInbox::hrefOk($href), 'a ticket show URL is an allowed href');
check(!KloxoNotifyInbox::hrefOk('https://evil.example/'), 'an off-site href is refused');
check(!KloxoNotifyInbox::hrefOk('/login/'), 'a non-display href is refused');
check(KloxoNotifyInbox::recipientOk('client-admin'), 'client-admin is a valid recipient');
check(!KloxoNotifyInbox::recipientOk('../etc'), 'a path recipient is refused');

$row = KloxoNotifyInbox::add($pdo, 'client-admin', 'ticketadd', 'Ticket added: Welcome', 'opened', $href);
check(is_array($row) && $row['id'] > 0 && $row['unread'] === true, 'a ticket-add row is stored unread');
check(KloxoNotifyInbox::unreadCount($pdo, 'client-admin') === 1, 'unread count is 1 after the first row');
check(KloxoNotifyInbox::add($pdo, 'client-admin', 'spam', 'Nope', 'x', $href) === null, 'an unknown kind is refused');
check(KloxoNotifyInbox::add($pdo, 'client-bob', 'ticketchange', 'Ticket changed', 'reply', $href) !== null, 'another account can store its own row');
check(KloxoNotifyInbox::unreadCount($pdo, 'client-admin') === 1, 'bob\'s row does not change admin\'s unread count');

$list = KloxoNotifyInbox::listFor($pdo, 'client-admin');
check(count($list) === 1 && $list[0]['kind'] === 'ticketadd', 'admin lists only admin rows');

$opened = KloxoNotifyInbox::open($pdo, 'client-admin', (int) $row['id']);
check(is_array($opened) && $opened['unread'] === false && $opened['href'] === $href, 'opening a row marks it read and keeps the href');
check(KloxoNotifyInbox::unreadCount($pdo, 'client-admin') === 0, 'unread count is 0 after open');
check(KloxoNotifyInbox::open($pdo, 'client-bob', (int) $row['id']) === null, 'bob cannot open admin\'s row');

KloxoNotifyInbox::add($pdo, 'client-admin', 'addstuff', 'Account added: bob', 'added', '/display.php?frm_action=list&frm_o_cname=client');
KloxoNotifyInbox::add($pdo, 'client-admin', 'deletestuff', 'Account deleted: bob', 'deleted', '/display.php?frm_action=list&frm_o_cname=client');
check(KloxoNotifyInbox::unreadCount($pdo, 'client-admin') === 2, 'two new rows are unread');
check(KloxoNotifyInbox::markAllRead($pdo, 'client-admin') === 2, 'mark all read clears the unread rows');
check(KloxoNotifyInbox::unreadCount($pdo, 'client-admin') === 0, 'unread count is 0 after mark all');

for ($i = 0; $i < KloxoNotifyInbox::KEEP + 5; $i++) {
	KloxoNotifyInbox::add($pdo, 'client-trim', 'ticketadd', 'Ticket ' . $i, 'x', $href);
}
$kept = KloxoNotifyInbox::listFor($pdo, 'client-trim', 200);
check(count($kept) === KloxoNotifyInbox::KEEP, 'an account keeps at most ' . KloxoNotifyInbox::KEEP . ' rows');
$pack = KloxoNotifyInbox::payload($pdo, 'client-admin', 20);
check(isset($pack['items'], $pack['unread'], $pack['all']) && $pack['all'] === KloxoNotifyInbox::PAGE, 'the dropdown payload names the panel inbox page');
check($pack['items'] !== [] && isset($pack['items'][0]['kind_label'], $pack['items'][0]['summary'], $pack['items'][0]['group'], $pack['items'][0]['open'], $pack['items'][0]['ts']), 'the dropdown payload includes kind, source group, summary and view URL');
check(str_contains($pack['items'][0]['open'], 'frm_subaction=notifyview'), 'the dropdown opens the dedicated notification page');
$newest = KloxoNotifyInbox::listNewest($pdo, 'client-admin');
check($newest !== [] && $newest[0]['created_at'] >= $newest[count($newest) - 1]['created_at'], 'the full page lists newest rows first');

$ticket = (string) file_get_contents($doc . '/lib/ticket/tickethistorylib.php');
$client = (string) file_get_contents($doc . '/lib/client/lxclient.php');
$top = (string) file_get_contents($doc . '/theme/skin/simplicity/default/topbar_left.php');
$js = (string) file_get_contents($doc . '/theme/js/atlas.js');
$inc = (string) file_get_contents($doc . '/lib/html/include.php');
$page = (string) file_get_contents($doc . '/theme/lbin/notify-inbox.php');
$core = (string) file_get_contents($doc . '/theme/coredisplaylib.php');
$css = (string) file_get_contents($doc . '/theme/css/atlas.css');
$nfcss = (string) file_get_contents($doc . '/theme/css/atlas-notify.css');
$nfjs = (string) file_get_contents($doc . '/theme/js/atlas-notify.js');
$html = (string) file_get_contents($doc . '/theme/htmllib.php');
$inbox = (string) file_get_contents($doc . '/lib/php/kloxo_notifyinbox.php');

check(str_contains($inc, 'kloxo_notifyinbox.php'), 'include.php loads the inbox helper');
check(str_contains($ticket, 'KloxoNotifyInbox::recordTicket') && strpos($ticket, 'KloxoNotifyInbox::recordTicket') < strpos($ticket, 'if (!$object->contactemail)'), 'ticket notify writes the inbox even when the account has no email');
check(str_contains($ticket, 'callInBackground(\'lx_mail\''), 'ticket notify still queues the email');
check(str_contains($client, 'KloxoNotifyInbox::recordAccount') && str_contains($client, "resendwelcome") && str_contains($client, "\$class === 'client'"), 'client add/delete writes the inbox, and resend welcome does not');
check(str_contains($client, 'sendNotification($noto, $parent'), 'client add/delete still sends the email');
check(str_contains($top, 'id="div_notify"') && str_contains($top, '/theme/lbin/notify-inbox.php'), 'the top bar has a Notifications chip');
check(str_contains($js, "el('button', 'at-ib at-notify'") && str_contains($js, "bell:") && str_contains($js, 'div_notify:bell') && str_contains($js, 'function openNotify') && str_contains($js, 'notify-inbox.php?format=json'), 'Atlas opens a notifications dropdown from the bell');
check(str_contains($js, "nb.title = nsrc.getAttribute('title') || 'Notifications'") && str_contains($js, "notifyBtn.setAttribute('data-at-tip', notifyBtn.getAttribute('aria-label'))") && !str_contains($js, ".at-cmd, .at-notify,"), 'the notification bell uses the Atlas tooltip');
check(str_contains($js, 'function notifyUrl') && str_contains($js, 'frm_consumedlogin=true'), 'the Login As bell keeps the consumed session');
check(str_contains($page, 'viewUrl') && str_contains($page, 'markAllRead') && str_contains($page, 'isCSRFTokenMatch') && str_contains($page, "format'] === 'json'") && str_contains($page, 'KloxoNotifyInbox::PAGE') && str_contains($page, 'withConsumed'), 'the inbox endpoint redirects opens to the view page, marks all read, and serves JSON');
check(str_contains($core, "notifySa === 'notifyinbox'") && str_contains($core, "notifySa === 'notifyview'") && str_contains($core, 'KloxoNotifyInbox::printPage') && str_contains($core, 'KloxoNotifyInbox::printView') && str_contains($core, 'print_content_begin') && str_contains($core, 'print_content_end'), 'the inbox and view pages print inside the panel content card');
check(str_contains($html, "notifySa === 'notifyinbox'") && str_contains($html, 'Notifications'), 'the notifications page prints a breadcrumb');
check(str_contains($inbox, 'bk-hero nf-hero') && str_contains($inbox, 'Search notifications') && str_contains($inbox, 'nf-empty') && str_contains($inbox, 'kloxo-notify-data') && str_contains($inbox, 'nf-view') && str_contains($inbox, 'printView'), 'the notifications page and single-message view use the Atlas board styles');
check(str_contains($html, 'atlas-notify.css') && str_contains($html, 'atlas-notify.js'), 'Atlas loads the notifications board styles and filters');
check(str_contains($nfcss, '.nf-hero') && str_contains($nfcss, '.nf-item') && str_contains($nfcss, '.nf-unread') && str_contains($nfcss, '.nf-pill-ticketadd') && str_contains($nfcss, '.nf-view'), 'the notifications board has per-kind colors and a view page');
check(str_contains($nfjs, 'data-f') && str_contains($nfjs, 'nf-empty-filter') && str_contains($nfjs, 'Search notifications') === false && str_contains($nfjs, '.nf-search input'), 'the notifications board filters by segment and search');
check(str_contains($css, '.at-notify-drop') && str_contains($css, '.at-notify-summary') && str_contains($css, '.at-notify-k-addstuff'), 'the notifications dropdown is short, typed and colored');
check(str_contains($js, 'at-notify-summary') && str_contains($js, 'at-notify-k-'), 'Atlas renders compact typed notification rows');
check(str_contains($html, 'notifyview') && str_contains($html, 'Message'), 'the notification view page has a breadcrumb');

echo $fail === 0 ? "PASS $ok\n" : "FAIL $fail / " . ($ok + $fail) . "\n";
exit($fail === 0 ? 0 : 1);
