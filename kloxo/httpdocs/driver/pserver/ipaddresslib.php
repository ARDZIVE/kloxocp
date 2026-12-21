<?php

class Ipaddress extends Lxdb
{
	// Core
	static $__desc = array("", "", "ipaddress");

	// Data
	static $__desc_nname = Array("", "", "device_name");
	static $__desc_devname = Array("s", "", "device_name", URL_SHOW);
	static $__desc_ipaddr = Array("n", "", "ipaddress", URL_SHOW);
	static $__desc_server_name = Array("", "", "server_name");
	static $__desc_clientslist = Array("", "", "list_of_clients");
	static $__desc_clients_no = Array("", "", "no_of_clients");
	static $__desc_shared = Array("", "", "shared_ip_address");
	static $__desc_used_f = Array("e", "", "used");
	static $__desc_used_f_v_on = Array("", "", "used");
	static $__desc_used_f_v_dull = Array("", "", "not_used");
	static $__desc_netmask = Array("n", "", "netmask");
	static $__desc_status = Array("e", "", "s", "a=update&sa=toggle_status");
	static $__desc_status_v_on = array("", "", "enabled");
	static $__desc_status_v_off = array("", "", "disabled");
	static $__desc_usectl = Array("", "", "root_user");
	static $__desc_bproto = Array("", "", "bootproto");
	static $__desc_peerdns = Array("", "", "dns_record_modify");
	static $__desc_clientname = Array("", "", "exclusive_client");
	static $__desc_gateway = Array("", "", "gateway");
	static $__desc_itype = Array("", "", "internet_type");
	static $__desc_ipv6init = Array("", "", "ipv6");
	static $__desc_syncserver = Array("", "", "syncserver");
	static $__desc_sslipaddress_o = Array("d", "", "syncserver");
	static $__desc_domainipaddress_o = Array("d", "", "syncserver");
	static $__desc_anonftpipaddress_o = Array("d", "", "syncserver");
	static $__rewrite_nname_const = Array("devname", "syncserver");

	static $__acdesc_update_update = array("", "", "edit");
	static $__acdesc_update_exclusive = array("", "", "exclusive_client");

	static $__desc_ipaddr_begin = Array("n", "", "ipaddress_begin", URL_SHOW);
	static $__desc_ipaddr_end = Array("n", "", "ipaddress_end", URL_SHOW);

	// Objects

	function display($var)
	{
		global $gbl, $sgbl, $login, $ghtml;

		if ($var === "devname") {
			if (csa($this->$var, "-")) {
				list($name, $num) = explode("-", $this->$var);

				return "$name:$num";
			}

			return $this->$var;
		}

		if ($var === 'clientname') {
			if (!$this->$var) {
				return 'Unassigned';
			}
		}

		if ($var === 'used_f') {
			$this->createGblIfNotExist();

			if (array_search_bool($this->ipaddr, $gbl->__var_ip_domainlist)) {
				return 'on';
			} else {
				return 'dull';
			}
		}

		return parent::display($var);
	}

	function createExtraVariables()
	{
		global $gbl, $sgbl, $login, $ghtml;

		$driverapp = $gbl->getSyncClass(null, $this->syncserver, 'dns');

		$this->__var_dnsdriver = $driverapp;
	}

	static function searchVar()
	{
		return "ipaddr";
	}

	function createGblIfNotExist()
	{
		global $gbl, $sgbl, $login, $ghtml;

		if (!isset($gbl->__var_ip_domainlist)) {
			$sq = new Sqlite($this->__masterserver, 'web');
			$res = $sq->getTable(array('ipaddress'));

			$list = get_namelist_from_arraylist($res, "ipaddress");

			$gbl->__var_ip_domainlist = $list;
		}
	}

	function isSelect()
	{
		global $gbl, $sgbl, $login, $ghtml;

		if (self::checkIfBaseAddress($this->devname)) {
			return false;
		}

		return true;

		if (!$sgbl->isKloxo()) {
			return true;
		}

		$this->createGblIfNotExist();

		if (array_search_bool($this->ipaddr, $gbl->__var_ip_domainlist)) {
			return false;
		}

		return true;
	}

	function getOne()
	{
		$temp['devname'] = $this->devname;
		$temp['id'] = $this->id;
		$this->devname = implode('-', $temp);
		$temp = explode("-", $this->nname);

		$this->nname = $this->devname . "-" . $temp[1];
	}

	function getId()
	{
		return $this->ipaddr;
	}

	static function getIpList($parent)
	{
		global $gbl, $sgbl, $login, $ghtml;

		error_reporting(0);

		$ipl = $parent->getList("ipaddress");

		$i = 0;

		foreach ($ipl as $ip) {
			$list[$i] = $ip->devname;
			$i++;
		}

		$result = "";

		foreach ($list as $row) {
			list($devname, $id) = explode("-", $row);

			$result[] = $devname;
			// MR -- assume device number are 0-9
			$result[] = 'NAT' . substr($devname, -1);
		}

		return array_unique($result);
	}

	static function getLeastId($parent, $devname)
	{
		global $gbl, $sgbl, $login, $ghtml;

		print(" this is the devname u passed -$devname ");

		// I have removed the sorting from getlist, and here earlier, 
		// the result was sorted according to 'nname'.
		// this is needed only when you add a new device, so ignoring now.
		$list1 = $parent->getList("ipaddress");
		$llist = get_namelist_from_objectlist($list1, "devname");

		for ($i = 0; $i < 1000000; $i++) {
			$name = "$devname:$i";

			if (!array_search_bool($name, $llist)) {
				return "$devname-$i";
			}
		}
	}

	function updateRecord($result)
	{
		$this->devname = $result['devname'];
		$this->netmask = $result['netmask'];
		$this->status = $result['status'];
		$this->ipaddr = $result['ipaddr'];
		$this->gateway = $result['gateway'];

		if (!isset($result['client_num'])) {
			$this->client_num = null;
		} else {
			$this->client_num = $result['client_num'];
		}

		if (!isset($result['shared'])) {
			$this->shared = "yes";
		} else {
			$this->shared = $result['shared'];
		}

		if (!isset($result['userctl'])) {
			$this->userctl = null;
		} else {
			$this->userctl = $result['userctl'];
		}

		if (!isset($result['itype'])) {
			$this->itype = null;
		} else {
			$this->itype = $result['itype'];
		}

		if (!isset($resutl['ipv6init'])) {
			$this->ipv6init = null;
		} else {
			$this->ipv6init = $result['ipv6init'];
		}

		if (!isset($resutl['peerdns'])) {
			$this->peerdns = null;
		} else {
			$this->peerdns = $result['peerdns'];
		}

		$this->dbaction = "update";
	}

	static function isValidIpaddress($ip)
	{
		return validate_ipaddress($ip, $ret = true);
	}

	// Temporary hack... Ipaddress doesn't contain a show at all. So just printing....
	// (Later...) this is not the actual hack. This is the normal way. 
	// If there is no other stuff in 'show',
	// we compeltely avoid the 'edit' link and directly do the editing in teh show page itself...

	function createShowUpdateform()
	{
		$uflist['update'] = null;

		return $uflist;
	}

	function createShowPropertyList(&$alist)
	{
		global $gbl, $sgbl, $login, $ghtml;

		$alist['property'][] = 'a=show';

		if ($sgbl->isKloxo() && !$this->getParentO()->isClass('pserver')) {
			$alist['property'][] = 'a=show&o=sslipaddress';
			$alist['property'][] = 'a=show&o=domainipaddress';

			if ($this->getParentO()->isAdmin()) {
				$alist['property'][] = "a=updateform&sa=exclusive";
			}

		//	$alist = null;
		}
	}

	function createShowAlist(&$alist, $subaction = null)
	{
		global $gbl, $sgbl, $login, $ghtml;

		return $alist;
	}

	static function createListAlist($parent, $class)
	{
		global $gbl, $sgbl, $login, $ghtml;

		// One page: the list carries the Re Read IPaddress action itself (a POST form printed by
		// printListExtra, shown as a button in the Atlas page), so there is no separate tab.
		$alist[] = "a=list&c=$class";

		return $alist;
	}

	/** Prefix length of a dotted netmask, null when it is not a contiguous IPv4 mask. */
	static function netmaskToCidr($mask)
	{
		$mask = trim((string) $mask);
		if (filter_var($mask, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) === false) {
			return null;
		}
		$bits = ip2long($mask);
		if ($bits === false) {
			return null;
		}
		$bin = str_pad(decbin($bits & 0xFFFFFFFF), 32, '0', STR_PAD_LEFT);
		if (preg_match('/^(1*)(0*)$/', $bin, $m) !== 1) {
			return null;
		}

		return strlen($m[1]);
	}

	/**
	 * Server whose interfaces Re Read IPaddress should pull. The Resource menu opens
	 * IP Addresses as `a=list&c=ipaddress` with no pserver in the path, so the list
	 * parent is the admin client; that page still belongs to localhost.
	 */
	static function rereadServer($parent)
	{
		$name = '';
		if (is_object($parent) && method_exists($parent, 'isClass') && $parent->isClass('pserver')
			&& isset($parent->nname) && is_string($parent->nname)) {
			$name = trim($parent->nname);
		}
		if ($name === '' || preg_match('/^[A-Za-z0-9._-]+$/', $name) !== 1) {
			return 'localhost';
		}

		return $name;
	}

	/** Rows for the Atlas IP Addresses page (plain data; the legacy table stays in the page). */
	static function boardData($parent, $max = 500)
	{
		global $login;

		$rows = array();
		try {
			$list = $parent->getList('ipaddress');
			if (is_array($list)) {
				$rows = array_slice(array_values($list), 0, $max);
			}
		} catch (Throwable $e) {
			$rows = array();
		}

		$sites = array();
		try {
			$sq = new Sqlite(null, 'web');
			$res = $sq->getTable(array('ipaddress'));
			if (is_array($res)) {
				foreach ($res as $r) {
					$ip = is_array($r) ? trim((string) ($r['ipaddress'] ?? '')) : '';
					if ($ip !== '') {
						$sites[$ip] = ($sites[$ip] ?? 0) + 1;
					}
				}
			}
		} catch (Throwable $e) {
			$sites = array();
		}

		$out = array();
		foreach ($rows as $o) {
			if (!is_object($o)) {
				continue;
			}
			$ip = trim((string) $o->ipaddr);
			$mask = trim((string) $o->netmask);
			$out[] = array(
				'id' => (string) $o->nname,
				'dev' => (string) $o->devname,
				'ip' => $ip,
				'mask' => $mask,
				'cidr' => self::netmaskToCidr($mask),
				'gw' => trim((string) $o->gateway),
				'itype' => trim((string) $o->itype),
				'bproto' => trim((string) ($o->bproto ?? '')),
				'status' => ((string) $o->status === 'off') ? 'off' : 'on',
				'sync' => (string) $o->syncserver,
				'client' => trim((string) $o->clientname),
				'sites' => (int) ($sites[$ip] ?? 0),
			);
		}
		usort($out, function ($a, $b) {
			$c = strcmp($a['dev'], $b['dev']);

			return $c !== 0 ? $c : (ip2long($a['ip']) <=> ip2long($b['ip']));
		});

		return $out;
	}

	/**
	 * Admin list: stored rows plus any address this machine has right now.
	 * The page lists those addresses; it does not describe a difference from the last read.
	 *
	 * @param list<array<string,mixed>> $items
	 * @return list<array<string,mixed>>
	 */
	static function withLiveAddresses($parent, array $items)
	{
		if (self::rereadServer($parent) !== 'localhost') {
			return $items;
		}
		include_once dirname(__DIR__, 2) . '/lib/php/kloxo_ipaddr.php';
		if (!KloxoIpaddr::available()) {
			return $items;
		}
		$have = array();
		foreach ($items as $it) {
			$ip = isset($it['ip']) ? (string) $it['ip'] : '';
			if ($ip !== '') {
				$have[$ip] = true;
			}
		}
		$sites = array();
		if (class_exists('Sqlite')) {
			try {
				$sq = new Sqlite(null, 'web');
				$res = $sq->getTable(array('ipaddress'));
				if (is_array($res)) {
					foreach ($res as $r) {
						$ip = is_array($r) ? trim((string) ($r['ipaddress'] ?? '')) : '';
						if ($ip !== '') {
							$sites[$ip] = ($sites[$ip] ?? 0) + 1;
						}
					}
				}
			} catch (Throwable $e) {
				$sites = array();
			}
		}
		foreach (KloxoIpaddr::currentIpv4() as $r) {
			$ip = trim((string) ($r['ipaddr'] ?? ''));
			if ($ip === '' || isset($have[$ip])) {
				continue;
			}
			$mask = trim((string) ($r['netmask'] ?? ''));
			$items[] = array(
				'id' => '',
				'dev' => trim((string) ($r['devname'] ?? '')),
				'ip' => $ip,
				'mask' => $mask,
				'cidr' => self::netmaskToCidr($mask),
				'gw' => trim((string) ($r['gateway'] ?? '')),
				'itype' => trim((string) ($r['itype'] ?? '')),
				'bproto' => trim((string) ($r['bproto'] ?? '')),
				'status' => 'on',
				'sync' => 'localhost',
				'client' => '',
				'sites' => (int) ($sites[$ip] ?? 0),
			);
			$have[$ip] = true;
		}
		usort($items, function ($a, $b) {
			$c = strcmp((string) ($a['dev'] ?? ''), (string) ($b['dev'] ?? ''));

			return $c !== 0 ? $c : (ip2long((string) ($a['ip'] ?? '')) <=> ip2long((string) ($b['ip'] ?? '')));
		});

		return $items;
	}

	/**
	 * JSON island for theme/js/atlas-ipaddr.js plus the Re Read IPaddress POST form (CSRF token),
	 * which the page shows as a button. Without the script the form is a plain visible button.
	 */
	static function printListExtra($parent)
	{
		global $login;

		$items = self::boardData($parent);
		$isAdmin = (is_object($login) && method_exists($login, 'isAdmin') && $login->isAdmin());
		$server = self::rereadServer($parent);
		// Admin on the unscoped Resource list (parent = admin client) still re-reads localhost.
		$canReread = $isAdmin;
		if ($isAdmin) {
			$items = self::withLiveAddresses($parent, $items);
		}

		$json = json_encode(
			array(
				'admin' => $isAdmin,
				'canReread' => $canReread,
				'server' => $server,
				'items' => $items,
			),
			JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
		);
		if (is_string($json)) {
			echo '<script type="application/json" id="kloxo-ip-board">' . $json . '</script>';
		}

		if ($canReread) {
			$h = function ($v) {
				return htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
			};
			$csrf = function_exists('getCSRFToken') ? (string) getCSRFToken() : '';
			echo '<form id="kloxo-ip-reread" class="kloxo-ip-reread" method="post" action="/display.php">'
				. '<input type="hidden" name="frm_token" value="' . $h($csrf) . '">'
				. '<input type="hidden" name="frm_action" value="update">'
				. '<input type="hidden" name="frm_subaction" value="readipaddress">'
				. '<input type="hidden" name="frm_o_o[0][class]" value="pserver">'
				. '<input type="hidden" name="frm_o_o[0][nname]" value="' . $h($server) . '">'
				. '<button type="submit">Re Read IPaddress</button></form>';
		}
	}

	static function createListNlist($parent, $view)
	{
		global $gbl, $sgbl, $login, $ghtml;

		$nlist["used_f"] = "3%";
		$nlist["nname"] = "3%";
		$nlist["bproto"] = "3%";

		$nlist["ipaddr"] = "20%";
		$nlist["netmask"] = "20%";
		$nlist["gateway"] = "20%";
		$nlist["itype"] = "20%";

	//	if (!$parent->isClass('pserver')) {
			$nlist['syncserver'] = '10%';
	//	}

	//	$nlist["devname"] = "20%";

		if ($sgbl->isKloxo() && $parent->isAdmin()) {
			$nlist["clientname"] = "20%";
		}

		return $nlist;
	}

	function update($subaction, $param)
	{
		if ($subaction === 'toggle_status') {
			return $param;
		}

		if ($subaction === 'delete') {
			return $param;
		}

		if ($subaction === 'exclusive') {
			return $param;
		}

		$param['ipaddr'] = trim($param['ipaddr']);
		$param['gateway'] = trim($param['gateway']);
		$param['netmask'] = trim($param['netmask']);

		self::VerifyString($this->getParentO(), $param);

		return $param;
	}

	function isAction($var)
	{
		if ($var === 'status') {
			if ($this->devname === 'eth0') {
				return false;
			}
		}

		return true;
	}

	static function chekWhetherToBlock($ip)
	{
		global $gbl, $sgbl, $login, $ghtml;

		$blockipl = $gbl->getList("blockidip");

		$i = 0;

		foreach ($blockipl as $block) {
			$blockip = explode("/", $block);

			if (isset($blockip[1])) {
				$result[$i] = self::chekIsExists($block, $ip);
			} else {
				$result[$i] = self:: compareIp($blockip[0], $ip);
			}

			$i++;
		}

		foreach ($result as $res) {
			if ($res === 1) {
				return 1;
			} else {
				return 0;
			}
		}
	}

	static function copyCertificate($devname, $machinename)
	{
		global $sgbl;

		$ppath = $sgbl->__path_program_root;
		$spath = $sgbl->__path_ssl_root;
		$epath = $sgbl->__path_program_root . "/etc";

		$name = $devname . "___" . $machinename;

		$name = sslcert::getSslCertnameFromIP($name);

		if (!lxfile_exists("__path_ssl_root")) {
			lxfile_mkdir("__path_ssl_root");
		}

		$defcrt = "{$ppath}/file/ssl/default.crt";
		$defkey = "{$ppath}/file/ssl/default.key";
		if (!lxfile_exists($defcrt) || !lxfile_exists($defkey)) {
			throw new lxException("tls_material_missing._run_generate-tls-keys", '');
		}

		if (!lxfile_exists("{$spath}/$name.crt")) {
			lxfile_cp($defcrt, "{$spath}/$name.crt");
		}

		if (!lxfile_exists("{$spath}/$name.key")) {
			lxfile_cp($defkey, "{$spath}/$name.key");
		}

		if (!lxfile_exists("{$spath}/$name.ca")) {
			if (lxfile_exists("{$ppath}/file/ssl/default.ca")) {
				lxfile_cp("{$ppath}/file/ssl/default.ca", "{$spath}/$name.ca");
			}
		}

		// MR -- add for missing (lighttpd error when select because need .pem file
		if (!lxfile_exists("{$spath}/$name.pem")) {
			// PHP concat — never shell cat redirect (security HH4).
			$keyf = "{$ppath}/file/ssl/default.key";
			$crtf = "{$ppath}/file/ssl/default.crt";
			$pemf = "{$ppath}/file/ssl/default.pem";
			@file_put_contents(
				$pemf,
				(string) @file_get_contents($keyf) . (string) @file_get_contents($crtf)
			);
			lxfile_cp($pemf, "{$spath}/$name.pem");
		}

		// MR -- nginx for Kloxo CP using .crt and key; lxlighttpd using .ca and .pem

		if (!lxfile_exists("{$epath}/program.crt")) {
			lxfile_cp("{$spath}/$name.crt", "{$epath}/program.crt");
		}

		if (!lxfile_exists("{$epath}/program.key")) {
			lxfile_cp("{$spath}/$name.key", "{$epath}/program.key");
		}

		if (!lxfile_exists("{$epath}/program.ca")) {
			if (lxfile_exists("{$spath}/$name.ca")) {
				lxfile_cp("{$spath}/$name.ca", "{$epath}/program.ca");
			}
		}

		if (!lxfile_exists("{$epath}/program.pem")) {
			lxfile_cp("{$spath}/$name.pem", "{$epath}/program.pem");
		}
	}

	static function chekIsExists($blockip, $ip)
	{
		$string = self::checkvalidity($blockip);

		list($v, $ipaddr, $num) = explode("-", $string);

		if ($v != 1) {
			return 0;
		}

		$netmaskl = self::findbits($num);

		$netmask = implode(".", $netmaskl);

		$localNetwork = self::doAndOperation($ipaddr, $netmask);

		$remoteNetwork = self::doAndOperation($ip, $netmask);

		if (($localNetwork === $ipaddr) && ($remoteNetwork === $localNetwork)) {
			return 1;
		} else {
			if ($localNetwork === $remoteNetwork) {
				$res = self::compareIp($ip, $ipaddr);
				return $res;
			} else {
				return 0;
			}
		}
	}

	static function compareIp($ip, $ipaddr)
	{
		if ($ip === $ipaddr) {
			return 1;
		} else {
			return 0;
		}
	}

	static function doAndOperation($ipaddr, $netmask)
	{
		$ipaddrl = explode(".", $ipaddr);
		$netmaskl = explode(".", $netmask);

		$i = 0;

		foreach ($ipaddrl as $row) {
			$ipaddr_binary[$i] = str_pad(base_convert($row, 10, 2), 8, '0', STR_PAD_LEFT);
			$i++;
		}

		$i = 0;

		foreach ($netmaskl as $row) {
			$netmask_binary[$i] = str_pad(base_convert($row, 10, 2), 8, '0', STR_PAD_LEFT);
			$i++;
		}

		for ($i = 0; $i < 4; $i++) {
			$converted[$i] = ($ipaddr_binary[$i] & $netmask_binary[$i]);
			$converted1[$i] = base_convert($converted[$i], 2, 10);
		}

		$networkaddress = implode(".", $converted1);

		return $networkaddress;
	}

	static function findbits($mask)
	{
		for ($i = 0; $i < 32; $i++) {
			if ($i < $mask) {
				$tbits[$i] = 1;
			} else {
				$tbits[$i] = 0;
			}
		}

		$bytes = array_chunk($tbits, 8, true);

		foreach ($bytes as $b) {
			$list[] = base_convert(implode("", $b), 2, 10);
		}

		return $list;
	}

	static function checkvalidity($blockip)
	{
		$blist = explode("/", $blockip);

		$ipaddr = $blist[0];

		$num = $blist[1];

		$iplist = explode(".", $ipaddr);

		$c = 0;

		if (($iplist[0] >= 1) && ($iplist[0] <= 126) && ($iplist[0] != 127) && ($num >= 8) && ($num != 9) && ($num <= 15)) {
			$v = 1;
		} else {
			if (($iplist[0] >= 128) && ($iplist[0] <= 191) && ($num >= 16) && ($num != 17) && ($num <= 23)) {
				$v = 1;
			} else {
				if (($iplist[0] >= 192) && ($iplist[0] <= 223) && ($num >= 24) && ($num != 25) && ($num <= 32)) {
					$v = 1;
				} else {
					$v = 0;
				}
			}
		}

		return $v . "-" . $ipaddr . "-" . $num;
	}

	function updateform($subaction, $param)
	{
		if ($subaction === 'update') {
			$vlist['devname'] = array("M", $this->devname);
			$vlist['ipaddr'] = array('M', $this->ipaddr);

			$vlist['netmask'] = array('M', $this->netmask);
			$vlist['gateway'] = array('M', $this->gateway);
			$vlist['__v_button'] = "";
		} else {
			if ($subaction === "exclusive") {
				$db = new Sqlite($this->__masterserver, "client");

				$list = $db->getTable(array("nname"));
				$list = get_namelist_from_arraylist($list);
				$list = lx_merge_good('--unassigned--', $list);

				$vlist['clientname'] = array('s', $list);
			}
		}

		return $vlist;
	}

	function isSync()
	{
		global $gbl, $sgbl, $login, $ghtml;

		if (!$login->isAdmin()) {
			$this->subaction = 'clean';
			return false;
		}

		if ($this->subaction === 'exclusive') {
			return false;
		}

		return true;
	}

	static function VerifyString($parent, $param)
	{
		global $login;

		if (!self::isValidIpaddress($param['ipaddr'])) {
			throw new lxException($login->getThrow("invalid_ipaddress"), '', $param['ipaddr']);
		}

		if ($param['gateway']) {
			if (!self::isValidIpaddress($param['gateway'])) {
				throw new lxException($login->getThrow("invalid_gateway"), '', $param['gateway']);
			}
		}

		if (!self::isValidIpaddress($param['netmask'])) {
			if (strpos($param['devname'], 'NAT') !== false) {
				// no action
			} else {
				throw new lxException($login->getThrow("invalid_netmask"), '', $param['netmask']);
			}
		}

		$sq = new Sqlite($parent->__masterserver, "ipaddress");

		$res = $sq->getRows('syncserver', $parent->nname);

		$list = get_namelist_from_arraylist($res, "ipaddr");

		if (array_search_bool($param['ipaddr'], $list)) {
			throw new lxException($login->getThrow("ipaddress_already_configured"), '', $param['ipaddr']);
		}

		$ret = lxshell_return("ping", "-n", "-c", "1", "-w", "5", $param['ipaddr']);

		if (!$ret) {
			throw new lxException($login->getThrow("some_other_host_uses_this_ip"), '', $param['ipaddr']);
		}

	}

	function postAdd()
	{
		$domainip = new DomainIpaddress(null, $this->syncserver, $this->nname);
		$domainip->get();
		$this->addObject('domainipaddress', $domainip);
	}

	static function AddListForm($parent, $class)
	{
		if ($parent->__class === 'pserver') {
			return self::addform($parent, $class);
		}
	}

	static function add($parent, $class, $param)
	{
		$dev = $param['devname'];

		if (!isset($param['netmask'])) {
			$param['netmask'] = "255.255.255.0";
		}
		
		$param['ipaddr'] = trim($param['ipaddr']);

		if (strpos($dev, 'NAT') !== false) {
			$param['gateway'] = trim($param['gateway']);
			$param['netmask'] = trim($param['netmask']);
		} else {
			$param['gateway'] = '';
			$param['netmask'] = '';
		}

		self::VerifyString($parent, $param);

		$param['devname'] = self::getLeastId($parent, $param['devname']);
		$param['gateway'] = "";

		$param['syncserver'] = $parent->nname;
		$param['status'] = 'on';

		return $param;
	}

	static function addform($parent, $class, $typetd = null)
	{
		$result = self::getIpList($parent);

		$vlist['devname'] = array('s', $result);

		$vlist['ipaddr'] = "";
		$vlist['netmask'] = array('m', '255.255.255.0');
		$vlist['gateway'] = "";

		$ret['variable'] = $vlist;
		$ret['action'] = "add";

		return $ret;
	}

	static function fixstatus($result)
	{
		if (!is_array($result)) {
			return array();
		}

		$result2 = array();

		foreach ($result as $row) {
			if (!is_array($row)) {
				continue;
			}

			$ip = isset($row['ipaddr']) ? (string)$row['ipaddr'] : '';
			$dev = isset($row['devname']) ? (string)$row['devname'] : '';

			if ($ip === '' || $ip === '127.0.0.1' || str_starts_with($ip, '127.') || $dev === 'lo') {
				continue;
			}

			$st = isset($row['status']) ? strtolower((string)$row['status']) : '';
			$row['status'] = ($st === 'yes' || $st === 'on') ? 'on' : 'off';
			$row['ipaddr'] = $ip;
			$row['devname'] = $dev;

			$result2[] = $row;
		}

		return $result2;
	}

	static function checkIfBaseAddress($name)
	{
		return !csa($name, "-");
	}

	function setNoClients($no)
	{
		$this->clients_no = $no;
		$this->dbaction = "update";
	}

	function setClients($string)
	{
		$this->ser_clientslist = $string;
		$this->dbaction = "update";
	}

	static function initThisListRule($parent, $class)
	{
		if ($parent->isAdmin()) {
			$res = '__v_table';
		} else {
			if ($parent->isClass('pserver')) {
				$res[] = array('parent_clname', '=', "'{$parent->getClName()}'");
			} else {
				$res[] = array('clientname', '=', "'{$parent->nname}'");
			}
		}

		return $res;
	}
}

