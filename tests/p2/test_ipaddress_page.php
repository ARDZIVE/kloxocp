<?php
/**
 * IP Addresses + Re Read IPaddress merged into one Atlas page: data island, live addresses from `ip`,
 * the no-wipe guard, alias row ids, menu/tab removal, assets. Runtime parts use a fake `ip` binary.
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
$ipl = (string) file_get_contents($root . 'driver/pserver/ipaddresslib.php');
$psc = (string) file_get_contents($root . 'driver/pserver/pservercorelib.php');
$core = (string) file_get_contents($root . 'theme/coredisplaylib.php');
$html = (string) file_get_contents($root . 'theme/htmllib.php');
$menu = (string) file_get_contents($root . 'theme/skin/simplicity/default/menu.php');
$js = (string) file_get_contents($root . 'theme/js/atlas-ipaddr.js');
$css = (string) file_get_contents($root . 'theme/css/atlas-ipaddr.css');
$flags = 'JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT';

/* ---- one page: no separate tab, no separate menu entry ---- */
check(preg_match('/function createListAlist.*?return \$alist;/s', $ipl, $m) === 1 && strpos($m[0], 'readipaddress') === false, 'list tabs no longer carry a Re Read IPaddress tab');
check(strpos($menu, 'readipaddress') === false, 'the Resource menu no longer has a separate Re Read IPaddress entry');
check(strpos($psc, 'function updateReadIpAddress') !== false && strpos($psc, 'frm_o_cname=ipaddress') !== false, 'the Re Read action still exists and redirects to the list');

/* ---- island + form ---- */
check(strpos($ipl, 'id="kloxo-ip-board"') !== false && strpos($ipl, $flags) !== false, 'data island is printed and JSON_HEX_* encoded');
check(strpos($ipl, 'id="kloxo-ip-reread"') !== false && strpos($ipl, 'name="frm_token"') !== false && strpos($ipl, 'value="readipaddress"') !== false, 'Re Read is a POST form with the CSRF token');
check(strpos($ipl, '$canReread = $isAdmin') !== false, 'only the admin gets the Re Read form');
check(strpos($ipl, 'function rereadServer') !== false && strpos($ipl, "return 'localhost'") !== false, 'the unscoped admin IP list re-reads localhost');
check(strpos($ipl, '$h($server)') !== false && strpos($ipl, '$h($parent->nname)') === false, 'the Re Read form posts the resolved server, not the list parent name');
check(strpos($core, "\$cname === 'ipaddress'") !== false && strpos($core, 'Ipaddress::printListExtra') !== false, 'do_list_class prints the island next to the legacy list');
check(strpos($html, 'atlas-ipaddr.css') !== false && strpos($html, 'atlas-ipaddr.js') !== false, 'assets are loaded in the Atlas block');

/* ---- no-wipe guard and alias ids ---- */
check(preg_match('/function getandwriteipaddress.*?if \(\$usable === 0\) \{\s*return 0;\s*\}.*?\$ip->dbaction = .delete./s', $psc) === 1, 'an empty read returns before any stored address is deleted');
check(preg_match('/function updateReadIpAddress.*?getandwriteipaddress\(\) === 0.*?throw new lxException/s', $psc) === 1, 'Re Read says so when nothing could be read');
check(preg_match('/function updateReadIpAddress.*?throw new lxException\(\s*\'[^\'()"]*\'/s', $psc) === 1, 'the error text has no parentheses or quotes (checkForScript would blank the page)');
check(strpos($psc, "\$dev . '-' . \$seen") !== false, 'second and later addresses of an interface get ens160-1, ens160-2 row ids');
check(strpos($psc, '$exclusive_client[trim((string)$ip->ipaddr)]') !== false, 'exclusive client survives a re-read by address, not by row id');

/* ---- JS safety ---- */
check(substr_count($js, 'innerHTML') === 3 && preg_match_all('/innerHTML = (html|svg\((ok \? \'check\' : \'alert\'|\'copy\')\))/', $js) === 3, 'innerHTML only takes the static-markup helper argument and icon markup');
check(preg_match('/svg\([^)]*\)\s*\+\s*[a-z]+\.(ip|dev|client|gw|mask|itype)\b/', $js) !== 1 && strpos($js, "txt('code', 'ip-code', i.ip)") !== false, 'address fields reach the page through textContent');
check(strpos($js, 'requestSubmit(') !== false && strpos($js, "getElementById('kloxo-ip-reread')") !== false, 'the button submits the legacy form');
check(strpos($js, 'data-at-error-ip') !== false, 'failures are recorded on <html>');
check(strpos($js, 'ip-hide') !== false && strpos($css, '.ip-hide') !== false, 'legacy elements are hidden, not removed');
check(strpos($js, 'data.admin === true') !== false, 'select/delete/edit controls are admin only');
check(strpos($js, 'since the panel last read') === false && strpos($js, 'Found on the server') === false && strpos($js, 'In sync') === false && strpos($js, 'ip-strip') === false, 'the page lists addresses and does not explain changes since the last read');
check(strpos($ipl, "'drift'") === false && strpos($ipl, 'function withLiveAddresses') !== false, 'the island lists live addresses and does not send a drift report');
check(strpos($css, 'prefers-reduced-motion') !== false && strpos($css, '@media (max-width: 760px)') !== false, 'reduced motion and phone layout');
check(preg_match('/^(?!body\.atlas|html body\.atlas|html\.at-ipk|@|\}|\s|\/|:root|\*)/m', $css) !== 1, 'CSS rules are scoped to body.atlas');

/* ---- runtime: netmask, live addresses ---- */
require_once $root . 'lib/php/kloxo_ipaddr.php';
preg_match('/static function netmaskToCidr.*?\n\t\}\n/s', $ipl, $a);
preg_match('/static function rereadServer.*?\n\t\}\n/s', $ipl, $r);
preg_match('/static function withLiveAddresses.*?\n\t\}\n/s', $ipl, $b);
$src = str_replace("dirname(__DIR__, 2) . '/lib/php/kloxo_ipaddr.php'", var_export($root . 'lib/php/kloxo_ipaddr.php', true), $a[0] . $r[0] . $b[0]);
eval('final class IpShim { ' . $src . ' }');

check(IpShim::netmaskToCidr('255.255.255.0') === 24, 'netmask /24');
check(IpShim::netmaskToCidr('255.255.255.255') === 32, 'netmask /32');
check(IpShim::netmaskToCidr('0.0.0.0') === 0, 'netmask /0');
check(IpShim::netmaskToCidr('255.0.255.0') === null, 'non-contiguous netmask is null');
check(IpShim::netmaskToCidr('') === null && IpShim::netmaskToCidr('nope') === null, 'empty / garbage netmask is null');

$tmp = sys_get_temp_dir() . '/kcp-ip-' . bin2hex(random_bytes(4));
mkdir($tmp);
$fake = $tmp . '/ip';
file_put_contents($fake, "#!/bin/sh\nif [ \"\$2\" = \"-o\" ]; then\ncat <<'X'\n1: lo    inet 127.0.0.1/8 scope host lo\n2: ens160    inet 203.0.113.10/24 brd 203.0.113.255 scope global ens160\n2: ens160    inet 203.0.113.11/24 scope global secondary ens160\nX\nelse\necho 'default via 203.0.113.1 dev ens160'\nfi\n");
chmod($fake, 0755);

$parent = new class {
	public string $nname = 'localhost';
	public function isClass(string $c): bool
	{
		return $c === 'pserver';
	}
};
$remote = new class {
	public string $nname = 'web2';
	public function isClass(string $c): bool
	{
		return $c === 'pserver';
	}
};

putenv('KLOXO_IP_BIN=' . $fake);
check(KloxoIpaddr::available() && KloxoIpaddr::ipBinaryPath() === $fake, 'KLOXO_IP_BIN points the reader at the fake ip');
$live = IpShim::withLiveAddresses($parent, array(array('id' => 'ens160___localhost', 'ip' => '203.0.113.10', 'dev' => 'ens160', 'mask' => '255.255.255.0')));
$liveIps = array_map(static function ($row) { return $row['ip']; }, $live);
check(in_array('203.0.113.10', $liveIps, true) && in_array('203.0.113.11', $liveIps, true), 'a live address missing from the panel is listed');
check(!in_array('127.0.0.1', $liveIps, true), 'loopback is not listed');
$kept = null;
foreach ($live as $row) {
	if (($row['ip'] ?? '') === '203.0.113.10') {
		$kept = $row;
	}
}
check(is_array($kept) && ($kept['id'] ?? '') === 'ens160___localhost', 'a stored address keeps its panel row');
$remoteLive = IpShim::withLiveAddresses($remote, array());
check($remoteLive === array(), 'a remote server is not filled from this machine');
$clientParent = new class {
	public string $nname = 'admin';
	public function isClass(string $c): bool
	{
		return $c === 'client';
	}
};
check(IpShim::rereadServer($clientParent) === 'localhost', 'admin client parent re-reads localhost');
check(IpShim::rereadServer($parent) === 'localhost' && IpShim::rereadServer($remote) === 'web2', 'a pserver parent keeps its own name');
$unscoped = IpShim::withLiveAddresses($clientParent, array());
$unscopedIps = array_map(static function ($row) { return $row['ip']; }, $unscoped);
check(in_array('203.0.113.10', $unscopedIps, true) && in_array('203.0.113.11', $unscopedIps, true), 'the unscoped admin IP list shows this machine addresses');
putenv('KLOXO_IP_BIN=/nonexistent/ip');
check(KloxoIpaddr::ipBinaryPath() === null || KloxoIpaddr::ipBinaryPath() !== '/nonexistent/ip', 'an unusable KLOXO_IP_BIN is ignored');
putenv('KLOXO_IP_BIN=relative/ip');
check(KloxoIpaddr::ipBinaryPath() !== 'relative/ip', 'a relative KLOXO_IP_BIN is ignored');
putenv('KLOXO_IP_BIN');
@unlink($fake);
@rmdir($tmp);

exit($fail === 0 ? 0 : 1);
