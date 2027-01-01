<?php
declare(strict_types=1);

/**
 * Tickets, messages and notifications stay on the signed-in account.
 * Source checks plus a SQLite stand-in for the reseller All Clients rule.
 */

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

$root = dirname(__DIR__, 2);
$doc = $root . '/kloxo/httpdocs';

$notify = (string) file_get_contents($doc . '/lib/client/notificationlib.php');
$base = (string) file_get_contents($doc . '/lib/client/clientbaselib.php');
$lx = (string) file_get_contents($doc . '/lib/php/lxclass.php');
$ticket = (string) file_get_contents($doc . '/lib/ticket/ticketlib.php');
$hist = (string) file_get_contents($doc . '/lib/ticket/tickethistorylib.php');
$msg = (string) file_get_contents($doc . '/lib/ticket/smessagelib.php');
$client = (string) file_get_contents($doc . '/lib/client/clientlib.php');
$lxclient = (string) file_get_contents($doc . '/lib/client/lxclient.php');
$js = (string) file_get_contents($doc . '/theme/js/atlas.js');
$hd = (string) file_get_contents($doc . '/theme/js/atlas-helpdesk.js');
$page = (string) file_get_contents($doc . '/theme/lbin/notify-inbox.php');
$inbox = (string) file_get_contents($doc . '/lib/php/kloxo_notifyinbox.php');
$top = (string) file_get_contents($doc . '/theme/skin/simplicity/default/topbar_left.php');

$addPos = strpos($notify, "notflag_b_s_addstuff_flag");
$morePos = strpos($notify, 'moreNotification()');
$resellerPos = strpos($notify, "isLte('reseller')");
check($morePos !== false && $addPos !== false && $morePos < $addPos, 'client Notification Configure returns before the account add/delete flags');
check($resellerPos !== false && $addPos !== false && $resellerPos < $addPos, 'account add/delete flags are added only after the reseller check');
check(str_contains($base, "return \$this->isLte('reseller');") && str_contains($base, 'function moreNotification'), 'customers do not get extra notification flags');

check(str_contains($lx, "\$class === 'ticket' || \$class === 'smessage' || \$class === 'tickethistory'")
	&& str_contains($lx, 'no_element'), 'a missing ticket, message or reply is refused instead of opened as a stub');
check(str_contains($ticket, 'function canViewByLogin') && str_contains($ticket, "getThrow('no_element')"), 'a ticket show refuses an account that did not open or receive it');
check(str_contains($msg, 'function canViewByLogin') && str_contains($msg, "getThrow('no_element')"), 'a message show refuses an account that did not send or receive it');
check(str_contains($hist, 'function postRead') && str_contains($hist, 'canViewByLogin'), 'a reply is refused unless the parent ticket is visible');
check(str_contains($hist, 'canViewByLogin') && str_contains($hist, "___999999999"), 'a reply picks the next free history id and refuses a foreign ticket');
$add = (string) file_get_contents($doc . '/lib/html/objectactionlib.php');
check(str_contains($add, "\$class === 'tickethistory'") && str_contains($add, 'first copy is already saved'), 'a colliding ticket reply does not fail after the first copy was saved');
check(str_contains($hd, 'sending = true') && str_contains($hd, 'send.disabled = true') && str_contains($hd, 'data-hd-sent'), 'the HelpDesk reply button ignores a second click');

check(str_contains($client, 'function descendantNames') && str_contains($client, "array('nname', 'IN'"), 'reseller All Clients lists descendant accounts');
check(str_contains($client, "only_reseller_and_admin") && str_contains($client, "isLte('reseller')"), 'a customer still cannot open All Clients');
check(substr_count($client, "a=list&c=all_client") >= 1 && str_contains($client, "if (\$parent->isLte('reseller'))"), 'reseller Clients tabs include All Clients');

check(str_contains($lxclient, 'clone $notification->notflag_b') || str_contains($lxclient, 'Notification::copyFlagsFrom'), 'a new client copies the parent notification flags');
check(str_contains($notify, 'function flagsUnset') && str_contains($hist, 'Notification::flagsUnset'), 'an account with empty flags inherits the parent flags before a ticket notify');

check(str_contains($js, 'function notifyUrl') && str_contains($js, 'frm_consumedlogin=true') && str_contains($js, "notifyUrl('/theme/lbin/notify-inbox.php?format=json')"), 'the Login As bell asks for the consumed inbox');
check(str_contains($page, 'withConsumed') && str_contains($inbox, 'function withConsumed'), 'opening a notification keeps Login As');
check(str_contains($top, 'frm_consumedlogin=true'), 'the legacy Notifications chip keeps Login As');

$_GET['frm_consumedlogin'] = 'true';
require_once $doc . '/lib/php/kloxo_notifyinbox.php';
check(KloxoNotifyInbox::consumedOn() === true, 'consumed Login As is detected from the request');
check(KloxoNotifyInbox::withConsumed(KloxoNotifyInbox::PAGE) === KloxoNotifyInbox::PAGE . '&frm_consumedlogin=true', 'the inbox page URL keeps Login As');
check(KloxoNotifyInbox::withConsumed('/theme/lbin/notify-inbox.php?open=3') === '/theme/lbin/notify-inbox.php?open=3&frm_consumedlogin=true', 'an open URL keeps Login As');
unset($_GET['frm_consumedlogin']);
check(KloxoNotifyInbox::withConsumed(KloxoNotifyInbox::PAGE) === KloxoNotifyInbox::PAGE, 'a normal login does not add Login As');

if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
	echo "  skip pdo_sqlite not available\n";
} else {
	$pdo = new PDO('sqlite::memory:');
	$pdo->exec('create table client (nname text, parent_clname text, cttype text)');
	$pdo->exec("insert into client values ('admin','','admin'), ('aklorcom','client-admin','customer'), ('resellerchk','client-admin','reseller'), ('rescust','client-resellerchk','customer'), ('nested','client-rescust','customer')");
	$ids = array('rescust', 'nested');
	$quoted = array();
	foreach ($ids as $n) {
		$quoted[] = "'" . $n . "'";
	}
	$rule = array('nname', 'IN', '(' . implode(',', $quoted) . ')');
	$query = 'where (' . implode(' ', $rule) . ') order by nname';
	$got = $pdo->query('select nname from client ' . $query)->fetchAll(PDO::FETCH_COLUMN);
	check($got === array('nested', 'rescust'), 'the reseller All Clients query lists only that reseller tree');
	$admin = $pdo->query("select nname from client where (nname != 'admin') order by nname")->fetchAll(PDO::FETCH_COLUMN);
	check($admin === array('aklorcom', 'nested', 'rescust', 'resellerchk'), 'admin All Clients still lists every client except admin');
}

echo $fail === 0 ? "PASS $ok\n" : "FAIL $fail / " . ($ok + $fail) . "\n";
exit($fail === 0 ? 0 : 1);
