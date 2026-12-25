<?php
/**
 * Clients / All Clients as Atlas rows (one horizontal row per client): data island, hook, assets, JS safety, singleton reset.
 * Source checks plus a JS syntax check when node is available (no Client object is built here).
 */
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
$root = realpath(__DIR__ . '/../../kloxo/httpdocs') . '/';
$cl = (string) file_get_contents($root . 'lib/client/clientlib.php');
$core = (string) file_get_contents($root . 'theme/coredisplaylib.php');
$html = (string) file_get_contents($root . 'theme/htmllib.php');
$busy = (string) file_get_contents($root . 'theme/js/kloxo-busy.js');
$js = (string) file_get_contents($root . 'theme/js/atlas-clients.js');
$css = (string) file_get_contents($root . 'theme/css/atlas-clients.css');
$flags = 'JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT';

/* ---- server side ---- */
check(strpos($cl, 'static function printListExtra') !== false && strpos($cl, 'id="kloxo-client-board"') !== false, 'Client::printListExtra prints the island');
check(strpos($cl, $flags) !== false, 'island is JSON_HEX_* encoded');
check(strpos($cl, "(string) \$o->nname === 'admin'") !== false, 'the admin account is never a card');
check(strpos($cl, 'kloxo_quota_num(') !== false, 'quotas go through kloxo_quota_num (strings and Unlimited)');
check(strpos($cl, "'mails' => self::boardMails") !== false && strpos($js, "meter('Mailboxes'") !== false && strpos($js, "meter('Mail space'") !== false, 'each client card carries mail account count and mail space');
check(strpos($js, "meter('MySQL'") !== false && strpos($js, 'cl-cols') !== false, 'every card shows MySQL and the wide list has a column header');
check(strpos($js, "q.limit === null || q.limit === undefined) { return used; }") !== false, 'an unlimited quota shows the used amount, so the value stays on one line');
check(preg_match('/\$cname === \'client\' \|\| \$cname === \'all_client\'.*?Client::printListExtra/s', $core) === 1, 'do_list_class prints it for client and all_client only');
check(strpos($core, 'Client::printListExtra($object, $cname)') !== false && strpos($core, 'catch (Throwable $e)') !== false, 'the hook cannot break the legacy list');
check(strpos($html, 'atlas-clients.css') !== false && strpos($html, 'atlas-clients.js') !== false, 'assets are loaded in the Atlas block');

/* ---- JS safety and behaviour contracts ---- */
check(substr_count($js, 'innerHTML') === 1 && strpos($js, 'n.innerHTML = html;') !== false, 'innerHTML is only the static-markup helper (plus a comment)');
check(preg_match('/el\([^)]*\+\s*c\.(id|email|plan)\b/', $js) !== 1, 'client fields are not concatenated into markup');
check(strpos($js, 'nm.textContent = id;') !== false && strpos($js, "scanCell('cl-email', 'Email', c.email") !== false && strpos($js, "txt('span', 'cl-facts-rest'") !== false, 'name and email reach the page via textContent');
check(strpos($js, "getAttribute('href')") !== false && strpos($js, 'insidelist') !== false, 'row links are the legacy hrefs');
check(strpos($js, 'link.click()') !== false && strpos($js, 'win.confirm(') !== false, 'switches click the legacy toggle link after a confirm');
check(strpos($js, "'data-at-error-cl'") !== false, 'failures are recorded on <html>');
check(strpos($js, 'if (!order.length && all.length) { return; }') !== false, 'no legacy rows: the legacy page is left alone');
check(strpos($busy, "'AtlasClients'") !== false, 'kloxo-busy.js resets window.AtlasClients before document.open');
check(strpos($js, 'if (win.AtlasClients) { return; }') !== false, 'the script has a once-only guard');

/* ---- CSS ---- */
check(substr_count($css, 'body.atlas') > 40 && strpos($css, 'prefers-color-scheme: dark') !== false && strpos($css, '@media (max-width: 760px)') !== false, 'CSS is scoped to body.atlas, has dark and phone rules');
check(strpos($css, '@container (min-width: 860px)') !== false && strpos($css, 'container-type: inline-size') !== false && strpos($css, '"head email plan parent ndomains date ntraffic sws acts"') !== false, 'Normal View shows client, email, plan, parent, domains, date and traffic on one row');
check(strpos($js, "actBtn('Quota View'") !== false && strpos($js, "actBtn('Normal View'") !== false && strpos($js, "actBtn('Refresh'") !== false && strpos($js, "actBtn('Message'") !== false && strpos($js, "actBtn('Delete'") !== false && strpos($cl, "'inode' =>") !== false, 'the Clients toolbar has Message, Delete, Quota View, Normal View and Refresh');
check(strpos($css, 'cl-view-quota') !== false && strpos($js, "setView('quota')") !== false && strpos($js, "meter('Inodes'") !== false && strpos($js, "'Mail MB'") !== false, 'Quota View shows the usage columns, including inodes');
check(strpos($css, 'body.atlas .cl-cols') !== false && strpos($css, "txt('span', 'cl-cols-id', 'Client')") === false && strpos($js, "txt('span', 'cl-cols-id', 'Client')") !== false && strpos($js, '--cl-acts') !== false, 'wide rows use a labeled header and size the action column to the icons');
check(strpos($js, "scanCell('cl-plan', 'Plan'") !== false && strpos($js, "scanCell('cl-date', 'Date'") !== false && strpos($js, "scanCell('cl-parent', 'Parent'") !== false && strpos($cl, 'function boardParentName') !== false && strpos($cl, "'parent' =>") !== false, 'each row shows plan and date, and All Clients shows the parent login');
check(strpos($css, '.cl-hide') !== false, 'legacy parts are hidden with .cl-hide, not removed');

/* ---- syntax ---- */
check(strpos($js, "el0.addEventListener('click'") !== false && strpos($js, 'function interactive(') !== false
	&& strpos($js, "closest('a, button, input, select, textarea, label, [role=\"switch\"]')") !== false
	&& strpos($js, 'win.location = href') !== false && strpos($js, 'setChecked(el0, want)') === false, 'a click on the row opens the client; only the checkbox selects it');
check(strpos($js, 'lastPick') === false && strpos($js, 'ev.shiftKey') === false, 'row clicks do not range-select clients');
check(strpos($js, "'<span>Select all</span>'") !== false && strpos($js, 'setChecked(cd, true)') !== false, 'the selection bar has Select all (visible rows) and Clear');
check(strpos($js, "win.alert('Select a client first.')") !== false, 'Message and Delete ask for a selection first');
check(strpos($js, "el('div', 'cl-slot')") !== false && strpos($js, "classList.toggle('cl-picking'") !== false && strpos($css, 'body.atlas .cl-selbar {') !== false && strpos($css, 'position: absolute; left: 0; right: 0; top: 0') !== false && strpos($css, 'body.atlas .cl-picking .cl-bar { visibility: hidden; }') !== false, 'selecting a client covers the filter row and leaves the list in place');
check(strpos($css, 'flex-wrap: nowrap') !== false && strpos($js, "sin.placeholder = 'Search clients'") !== false, 'the filter row stays compact, with Filters on the same line');
check(strpos($js, 'rowsById[cd._id].cb.checked = on;') !== false, 'every selection change is mirrored to the legacy checkbox that Delete and Message submit');
check(preg_match('/\.cl-sel \{[^}]*width: 28px; min-height: 28px/', $css) === 1 && strpos($css, 'body.atlas .cl-card { cursor: pointer; }') !== false, 'the tick has a 28px hit area and the row shows a pointer');
check(strpos($js, "scanCell('cl-date', 'Date'") !== false && strpos($js, "p(d.getHours())") !== false && strpos($css, 'width: 28px; height: 28px') !== false, 'the date column shows the day and time, and the avatar is compact');
check(strpos($js, "cl-cols-sw', 'On'") !== false && strpos($css, 'body.atlas .cl-site { flex: 0 1 auto; }') !== false, 'the switch column is labeled and a wide row keeps the site beside the client name');
check(strpos($cl, "'domain' =>") !== false && strpos($cl, "'parent' =>") !== false && strpos($js, 'c.domain') !== false && strpos($js, "scanCell('cl-parent', 'Parent', c.parent") !== false, 'each client shows the site it hosts, and All Clients shows the parent');
check(strpos($js, 'Login blocked') !== false && strpos($js, 'cl-name-row') !== false && strpos($js, "txt('span', 'cl-flag', state)") !== false && strpos($js, '!(c.on && c.cp)') !== false, 'a blocked or disabled row states that under the client name');
check(strpos($js, "um[1] + ' / ' + lm[1]") !== false, 'a limited size reads as 18 / 20 GB so the meter value stays short');
check(strpos($js, "c.on && c.cp") !== false && strpos($js, "['lock', 'Login blocked'") !== false, 'Active means the account is on and the panel login is allowed');
check(strpos($js, "fill.style.width = '0%'") !== false && strpos($css, 'body.atlas .cl-m-free { display: none; }') !== false, 'an unlimited quota shows the amount and no fake usage bar');
check(strpos($core, 'at-cl-page') !== false && strpos($html, 'cl-wait') !== false && strpos($css, 'html.at-js.at-cl-page:not(.at-clk)') !== false && strpos($css, '.tbl_content_content') !== false, 'the old Clients table stays hidden until the Atlas board is ready');
check(strpos($cl, 'function boardChildCounts') !== false && strpos($cl, 'boardClientQuota') !== false, 'a reseller row counts the clients that belong to it');

$node = trim((string) shell_exec('command -v node 2>/dev/null'));
if ($node !== '') {
	exec(escapeshellarg($node) . ' --check ' . escapeshellarg($root . 'theme/js/atlas-clients.js') . ' 2>&1', $out, $rc);
	check($rc === 0, 'atlas-clients.js passes node --check');
}

exit($fail > 0 ? 1 : 0);
