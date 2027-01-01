<?php 

/**
 * Same-host Origin/Referer check for browser callers (security U1).
 * CLI/API clients that send neither header are allowed; a mismatched
 * Origin/Referer from another site is refused.
 */
function kloxo_webcommand_same_origin_ok(): bool
{
	$host = isset($_SERVER['HTTP_HOST']) ? strtolower((string) $_SERVER['HTTP_HOST']) : '';
	if ($host === '') {
		return true;
	}
	$hostOnly = preg_replace('/:\d+$/', '', $host);
	$check = static function (string $url) use ($hostOnly): bool {
		$p = @parse_url($url);
		if (!is_array($p) || empty($p['host'])) {
			return false;
		}
		return strtolower((string) $p['host']) === $hostOnly;
	};
	$origin = isset($_SERVER['HTTP_ORIGIN']) ? (string) $_SERVER['HTTP_ORIGIN'] : '';
	if ($origin !== '') {
		return $check($origin);
	}
	$referer = isset($_SERVER['HTTP_REFERER']) ? (string) $_SERVER['HTTP_REFERER'] : '';
	if ($referer !== '') {
		return $check($referer);
	}

	return true;
}

/**
 * Rate-limit webcommand auth failures by client IP (security U1).
 * Returns true when the caller is currently blocked.
 */
function kloxo_webcommand_auth_rate_limited(string $ip): bool
{
	global $sgbl;

	if ($ip === '' || filter_var($ip, FILTER_VALIDATE_IP) === false) {
		return false;
	}
	$root = (isset($sgbl) && is_object($sgbl) && !empty($sgbl->__path_program_root))
		? rtrim((string) $sgbl->__path_program_root, '/')
		: '/opt/kloxo';
	$dir = $root . '/log/webcommand-rl';
	if (!is_dir($dir)) {
		@mkdir($dir, 0750, true);
	}
	$file = $dir . '/' . hash('sha256', $ip) . '.rl';
	$now = time();
	$window = 900;
	$max = 10;
	$hits = array();
	if (is_file($file)) {
		$raw = @file_get_contents($file);
		$decoded = is_string($raw) ? json_decode($raw, true) : null;
		if (is_array($decoded)) {
			foreach ($decoded as $t) {
				if (is_int($t) || (is_string($t) && ctype_digit($t))) {
					$ti = (int) $t;
					if ($ti > 0 && ($now - $ti) < $window) {
						$hits[] = $ti;
					}
				}
			}
		}
	}
	if (count($hits) >= $max) {
		return true;
	}

	return false;
}

/**
 * Path to the shared webcommand API key (security W4).
 */
function kloxo_webcommand_api_key_path(): string
{
	global $sgbl;

	$root = (isset($sgbl) && is_object($sgbl) && !empty($sgbl->__path_program_root))
		? rtrim((string) $sgbl->__path_program_root, '/')
		: '/opt/kloxo';

	return $root . '/etc/conf/webcommand.key';
}

/**
 * True when the request presents the installed webcommand API key.
 *
 * @param array<string,mixed> $opt
 */
function kloxo_webcommand_api_key_ok(array $opt): bool
{
	$path = kloxo_webcommand_api_key_path();
	if (!is_file($path) || !is_readable($path)) {
		return false;
	}
	$expected = trim((string) @file_get_contents($path));
	if ($expected === '' || strlen($expected) < 16) {
		return false;
	}
	$provided = '';
	if (isset($opt['api-key']) && is_string($opt['api-key'])) {
		$provided = $opt['api-key'];
	} elseif (isset($_SERVER['HTTP_X_KLOXO_API_KEY'])) {
		$provided = (string) $_SERVER['HTTP_X_KLOXO_API_KEY'];
	}

	return $provided !== '' && hash_equals($expected, $provided);
}

/** Record one failed webcommand auth attempt for rate limiting. */
function kloxo_webcommand_auth_fail_hit(string $ip): void
{
	global $sgbl;

	if ($ip === '' || filter_var($ip, FILTER_VALIDATE_IP) === false) {
		return;
	}
	$root = (isset($sgbl) && is_object($sgbl) && !empty($sgbl->__path_program_root))
		? rtrim((string) $sgbl->__path_program_root, '/')
		: '/opt/kloxo';
	$dir = $root . '/log/webcommand-rl';
	if (!is_dir($dir)) {
		@mkdir($dir, 0750, true);
	}
	$file = $dir . '/' . hash('sha256', $ip) . '.rl';
	$now = time();
	$hits = array($now);
	if (is_file($file)) {
		$raw = @file_get_contents($file);
		$decoded = is_string($raw) ? json_decode($raw, true) : null;
		if (is_array($decoded)) {
			foreach ($decoded as $t) {
				if (is_int($t) || (is_string($t) && ctype_digit($t))) {
					$ti = (int) $t;
					if ($ti > 0 && ($now - $ti) < 900) {
						$hits[] = $ti;
					}
				}
			}
		}
	}
	@file_put_contents($file, json_encode(array_values($hits)), LOCK_EX);
}

function webcommandline_main()
{
	global $gbl, $sgbl, $login, $ghtml; 
	global $argv;

	ob_start();

	// POST only — passwords must not appear in URLs/Referer (security N7 / U1).
	if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
		$opt = array();
		json_print("error", $opt, "__error_post_required");
		log_log("web_command", "__error_post_required");

		exit;
	}
	$opt = $_POST;
	if (!is_array($opt)) {
		$opt = [];
	}

	if (!kloxo_webcommand_same_origin_ok()) {
		json_print("error", $opt, "__error_origin_refused");
		log_log("web_command", "__error_origin_refused");

		exit;
	}

	// Mutating actions require a shared API key (security W4). simplelist/getproperty
	// still need password + U1 checks only.
	$action = isset($opt['action']) ? (string) $opt['action'] : '';
	if (in_array($action, array('add', 'update', 'delete'), true)
		&& !kloxo_webcommand_api_key_ok($opt)) {
		json_print("error", $opt, "__error_api_key_required");
		log_log("web_command", "__error_api_key_required");

		exit;
	}

	if (($opt['login-class'] ?? '') !== 'client' && ($opt['login-class'] ?? '') !== 'auxiliary') {
		json_print("error", $opt, "__error_only_clients_and_auxiliary_allowed_to_login");
		log_log("web_command", "__error_only_clients_and_auxiliary_allowed_to_login");

		exit;
	}

	$safeLog = $opt;
	unset($safeLog['login-password'], $safeLog['v-password'], $safeLog['password']);
	log_log("web_command", var_export($safeLog, true));

	$ip = isset($_SERVER['REMOTE_ADDR']) ? (string) $_SERVER['REMOTE_ADDR'] : '';
	if (kloxo_webcommand_auth_rate_limited($ip)) {
		json_print("error", $opt, "_error_login_error");
		log_log("web_command", "__error_rate_limited");

		exit;
	}

//	initProgram('admin');

	if (!check_raw_password($opt['login-class'], $opt['login-name'], $opt['login-password'] ?? '')) {
		kloxo_webcommand_auth_fail_hit($ip);
		if (class_exists('KloxoAuthLog', false) || is_file(__DIR__ . '/../php/kloxo_authlog.php')) {
			if (!class_exists('KloxoAuthLog', false)) {
				include_once __DIR__ . '/../php/kloxo_authlog.php';
			}
			if (class_exists('KloxoAuthLog', false)) {
				KloxoAuthLog::failed('kloxo-panel', (string) ($opt['login-name'] ?? ''), $ip);
			}
		}
		json_print("error", $opt, "_error_login_error");
		log_log("web_command", "__error_login_error");

		exit;
	}

	if (check_disable_admin($opt['login-name'])) {
		json_print("error", $opt, "_error_login_error");
		log_log("web_command", "__error_admin_is_disabled");

		exit;
	}

	$classname = $opt['login-class'];
	$lobject = new $classname(null, 'localhost', $opt['login-name']);
	$lobject->get();

	if ($lobject->dbaction === 'add') {
		json_print("error", $opt, "__error_login_error\n");
		log_log("web_command", "__error_login_error");

		exit;
	}

	if ($classname === 'auxiliary') {
		$parent = $lobject->getParentO();
		if (!is_object($parent)) {
			json_print("error", $opt, "__error_login_error\n");
			log_log("web_command", "__error_login_error");

			exit;
		}
		$login = $parent;
		$login->__auxiliary_object = $lobject;
	} else {
		$login = $lobject;
	}

	if ($opt['action'] === 'simplelist') {
		$must = array('action', 'resource');
	} else if ($opt['action'] === 'getproperty') {
		$must = array('action');
	} else {
		$must = array('action', 'class');
	}

	$pk = array_keys($opt);

	foreach($must as $m) {
		if (!array_search_bool($m, $pk)) {
			$string = implode("_", $must);
			json_print("error", $opt, "__error_need_$string\n");
			log_log("web_command", "__error_need_$string");

			exit;
		}
	}

	$func = "__cmd_desc_{$opt['action']}";

	try {
		$list = $func($opt);
	} catch (exception $e) {
		while(@ob_end_clean());
		json_print("error", $opt, "__error_{$e->getMessage()}");
		log_log("web_command", "__error_{$e->getMessage()}");

		exit;
	}

	if ($opt['action'] === 'simplelist') {
		json_print_result($opt, $list);
	} else if ($opt['action'] === 'getproperty') {
		json_print_result($opt, $list);
	} else {
		$out = "__success_{$opt['action']}_successful_on_{$opt['class']}_{$opt['name']}";
		json_print("success", $opt, $out);
	}

	log_log("web_command", "__success_{$opt['action']}");

	exit;
}

function json_print_result($opt, $result)
{
	if (isset($opt['output-type']) && $opt['output-type'] === 'json') {
		$out = array();
		$out['message'] = "success";
		$out['result'] = $result;
		$out['return'] = "success";
		$out = json_encode($out);
	} else {
		foreach($result as $k => $l) {
			$ret[] = "[$k]={$l}";
		}

		$out = implode("&", $ret);
	}

	while(@ob_end_clean());

	print($out);
}

function json_print($type, $opt, $message)
{
	if (isset($opt['output-type']) && $opt['output-type'] === 'json') {
		$out = array();
		$out['message'] = $message;
		$out['return'] = $type;
		$out = json_encode($out);
	} else {
		$out = $message;
	}

	while(@ob_end_clean());

	print($out);
}

function webc_print_and_exit($opt, $out)
{
	log_log("web_command", "__success_{$opt['action']}_successful_on_{$opt['class']}_{$opt['name']}\n");
	while(@ob_end_clean());
	print($out);
	print("\n");
}

function exists_in_db($server, $class, $nname)
{
	$db = new Sqlite($server, get_table_from_class($class));

	return $db->existInTable('nname', $nname);
}

function check_listpriv($parent, $class, $pvar, $v)
{
	foreach($v as $pk => $pv) {
		$pvar->$pk = $pv;
	}

	return;
}

function do_desc_delete_single($object)
{
	$object->delete();
}

function do_desc_delete($object, $cname, $ll)
{
	$object->delFromList($cname, $ll);
}

function isHardQuotaVariableInClass($class, $vname)
{
	$obj = new $class(null, null, 'tmpname');

	return $obj->isHardQuota($vname);
}

function check_priv($parent, $class, $pvar, $v)
{
	global $login;

	if (!is_array($v)) {
		return;
	}

	if (cse($class, "template") || $class === 'resourceplan') {
		foreach($v as $pk => $pv) {
			$pvar->$pk = $pv;
		}

		return;
	}

	if (is_object($parent) && method_exists($parent, 'getClientParentO')) {
		$got = $parent->getClientParentO();
		if (is_object($got)) {
			$parent = $got;
		}
	}
	if (!is_object($parent)) {
		return;
	}
	if (method_exists($parent, 'ensureAdminResourcePriv')) {
		$parent->ensureAdminResourcePriv();
	}
	if (!isset($parent->priv) || !is_object($parent->priv)) {
		return;
	}

	foreach($v as $pk => $pv) {
		if (cse($pk, "_time")) {
			$pvar->$pk = $pv;
			continue;
		}

		if (!$parent->isQuotaVariable($pk) && !$parent->isDeadQuotaVariable($pk)) {
			continue;
		}

		if (cse($pk, "_flag")) {
			if ($parent->priv->isOn($pk)) {
				$pvar->$pk = $pv;

				continue;
			}

			if (isOn($pv)) {
				throw new lxException($login->getThrow("parent_does_not_have_permission_for"), '', "frm_{$class}_c_priv_s_$pk");
			}

			$pvar->$pk = $pv;

			continue;
		}
				
		if (cse($pk, "_num") || cse($pk, "_usage")) {
			$tmp = $pv;

			if ($tmp < 0) {
				throw new lxException($login->getThrow('has_to_be_greater_than_zero'), '', "priv_s_$pk");
			}
			if (is_unlimited($parent->priv->$pk)) {
				if (isHardQuotaVariableInClass($class, $pk)) {
					$parent->used->$pk = kloxo_quota_num($parent->used->$pk) - kloxo_quota_num($pvar->$pk);
					$parent->used->$pk = kloxo_quota_num($parent->used->$pk) + kloxo_quota_num($pv);
					$parent->setUpdateSubaction();
				}

				$pvar->$pk = $pv;

				continue;
			}

			if (is_unlimited($pv)) {
				$desc = getNthToken(get_v_descr($parent, $pk), 2);

				if (!$desc) { $desc = $pk; }

				throw new lxException($login->getThrow("quota_exceeded"), '', $desc);
			}

			if (isHardQuotaVariableInClass($class, $pk)) {
				$parent->used->$pk = kloxo_quota_num($parent->used->$pk) - kloxo_quota_num($pvar->$pk);
			}

			dprintr($parent->used);

			if ($tmp > $parent->getEffectivePriv($pk, $class)) {
				dprint("After throw");
				
				$desc = getNthToken(get_v_descr($parent, $pk), 1);
				
				if (!$desc) { $desc = $pk; }
				
				throw new lxException($login->getThrow("quota_exceeded"), '', $desc);
			}

			dprint("No throw.. $tmp <br> ");

			if (isHardQuotaVariableInClass($class, $pk)) {
				$parent->used->$pk = kloxo_quota_num($parent->used->$pk) + kloxo_quota_num($pv);
				$parent->setUpdateSubaction();
			}

			$pvar->$pk = $pv;
		}
	}
}

function is_license_quota_variable($v)
{
	if ($v === 'maindomain_num') {
		return true;
	}

	if ($v === 'client_num') {
		return true;
	}

	if ($v === 'vps_num') {
		return true;
	}

	return false;
}

function get_v_descr($stuff, $v = null)
{
	if (is_object($stuff)) {
		$class = lget_class($stuff);
	} else {
		$class = $stuff;
	}

	if ($v) {
		$desc = get_classvar_description($class,  $v);
	} else {
		$desc = get_classvar_description($class);
	}

	return $desc[2];
}

function kloxo_navig_is_login_object($object)
{
	global $login;

	if (!is_object($object)) {
		return false;
	}
	try {
		if (method_exists($object, 'isLogin') && $object->isLogin()) {
			return true;
		}
	} catch (Throwable $e) {
	}
	if (!is_object($login)) {
		return false;
	}
	try {
		if (method_exists($object, 'getClName') && method_exists($login, 'getClName')) {
			$a = (string) $object->getClName();
			$b = (string) $login->getClName();
			if ($a !== '' && $a === $b) {
				return true;
			}
		}
	} catch (Throwable $e) {
	}

	return false;
}

function kloxo_navig_login_is_admin()
{
	global $login;

	if (!is_object($login)) {
		return false;
	}
	try {
		if (method_exists($login, 'isAdmin') && $login->isAdmin()) {
			return true;
		}
	} catch (Throwable $e) {
	}
	try {
		if (method_exists($login, 'isRootClient') && $login->isRootClient()) {
			return true;
		}
	} catch (Throwable $e) {
	}
	$nname = isset($login->nname) ? (string) $login->nname : '';

	return $nname === 'admin';
}

function kloxo_navig_skip_frm_entry($v)
{
	global $login;

	if (!is_array($v) || !isset($v['class']) || !is_string($v['class'])) {
		return false;
	}
	if (!is_object($login)) {
		return false;
	}
	$class = strtolower($v['class']);
	$nname = (isset($v['nname']) && is_scalar($v['nname'])) ? (string) $v['nname'] : '';
	if ($nname === '') {
		return false;
	}
	$loginClass = '';
	try {
		if (method_exists($login, 'getClass')) {
			$loginClass = strtolower((string) $login->getClass());
		}
	} catch (Throwable $e) {
		$loginClass = '';
	}
	$loginName = isset($login->nname) ? (string) $login->nname : '';
	if ($loginClass !== '' && $class === $loginClass && $nname === $loginName) {
		return true;
	}
	$entryCl = $class . '-' . $nname;
	$loginParent = isset($login->parent_clname) ? (string) $login->parent_clname : '';
	if ($loginParent !== '' && $entryCl === $loginParent) {
		return true;
	}
	if ($class === 'client' && $nname === 'admin' && $loginClass === 'client'
		&& $loginName !== 'admin' && !kloxo_navig_login_is_admin()) {
		return true;
	}

	return false;
}

function kloxo_navig_is_ancestor_of_login($object)
{
	global $login;

	if (!is_object($object) || !is_object($login) || kloxo_navig_is_login_object($object)) {
		return false;
	}
	$objCl = '';
	try {
		if (method_exists($object, 'getClName')) {
			$objCl = (string) $object->getClName();
		}
	} catch (Throwable $e) {
		$objCl = '';
	}
	$loginParent = isset($login->parent_clname) ? (string) $login->parent_clname : '';
	if ($objCl !== '' && $loginParent !== '' && $objCl === $loginParent) {
		return true;
	}
	$p = (isset($login->__parent_o) && is_object($login->__parent_o)) ? $login->__parent_o : null;
	$guard = 0;
	while (is_object($p) && $guard < 20) {
		$guard++;
		try {
			if ($objCl !== '' && method_exists($p, 'getClName') && (string) $p->getClName() === $objCl) {
				return true;
			}
			if (isset($p->nname, $object->nname) && (string) $p->nname === (string) $object->nname
				&& method_exists($p, 'getClass') && method_exists($object, 'getClass')
				&& strtolower((string) $p->getClass()) === strtolower((string) $object->getClass())) {
				return true;
			}
		} catch (Throwable $e) {
		}
		$p = (isset($p->__parent_o) && is_object($p->__parent_o)) ? $p->__parent_o : null;
	}
	try {
		$objClass = method_exists($object, 'getClass') ? strtolower((string) $object->getClass()) : '';
		$loginClass = method_exists($login, 'getClass') ? strtolower((string) $login->getClass()) : '';
		$objName = isset($object->nname) ? (string) $object->nname : '';
		$loginName = isset($login->nname) ? (string) $login->nname : '';
		if ($objClass === 'client' && $objName === 'admin' && $loginClass === 'client'
			&& $loginName !== 'admin' && !kloxo_navig_login_is_admin()) {
			return true;
		}
	} catch (Throwable $e) {
	}

	return false;
}

function kloxo_navig_skip_crumb($object)
{
	return kloxo_navig_is_login_object($object) || kloxo_navig_is_ancestor_of_login($object);
}

/**
 * Font Awesome Free name of the breadcrumb icon for an object kind
 * (the old crumb showed the same red icon-font glyph on every page).
 */
function kloxo_crumb_icon_name($ob): string
{
	$c = is_object($ob) && method_exists($ob, 'getClass') ? strtolower((string) $ob->getClass()) : '';
	$map = array(
		'client' => 'user', 'auxiliary' => 'users', 'resourceplan' => 'sliders',
		'domain' => 'globe', 'web' => 'globe', 'subdomain' => 'globe', 'addondomain' => 'globe',
		'pserver' => 'server', 'mmail' => 'envelope', 'mailaccount' => 'envelope',
		'mysqldb' => 'database', 'mysqldbase' => 'database', 'lxbackup' => 'shield-halved',
		'ticket' => 'ticket',
	);

	return isset($map[$c]) ? $map[$c] : 'sliders';
}

/** Inline SVG for the crumb icon ('' when the SVG file is missing). */
function kloxo_crumb_icon_svg($ob): string
{
	if (!class_exists('HtmlLib', false) || !method_exists('HtmlLib', 'faTileIcon')) {
		return '';
	}

	return (string) HtmlLib::faTileIcon(kloxo_crumb_icon_name($ob), 'currentColor', '', 16);
}

/**
 * Breadcrumb label for the Home of another client opened by its parent
 * (admin opening a customer): the client's name instead of the generic
 * "{Customer Home}". Null = keep the legacy label (own Home, non-client
 * objects, non-show pages).
 */
function kloxo_crumb_client_name($ob, $login, string $action): ?string
{
	if ($action !== 'show' || !is_object($ob) || !is_object($login)) {
		return null;
	}
	if (!method_exists($ob, 'isClient') || !$ob->isClient()) {
		return null;
	}
	if (!method_exists($ob, 'getClName') || !method_exists($login, 'getClName')
		|| $ob->getClName() === $login->getClName()) {
		return null;
	}
	$name = method_exists($ob, 'getId') ? trim((string) $ob->getId()) : '';
	if ($name === '') {
		$name = trim((string) ($ob->nname ?? ''));
	}

	return $name === '' ? null : $name;
}

function createPrincipleObject()
{
	global $gbl, $sgbl, $login, $ghtml; 

	$object = $login;
	$parent = $login;
	$post = array();

	$navig = null;
	$navigmenu = null;
	$n = 0;

	// no cgi_o_o shows that the object being shown is the current object, so don't show anything, if the object is the current object.
	if ($ghtml->frm_o_o || ($ghtml->frm_action != 'show')) {
		if ($ghtml->frm_consumedlogin === 'true') {
			$navig[$n]['frm_consumedlogin'] = 'true';
		}

		$navig[$n]['frm_action'] = 'show';
		$navigmenu[$n] = array('show', $object);

		$n++;
	}

	if ($ghtml->frm_o_o) {
		$p = $ghtml->frm_o_o;

		foreach($p as $k => $v) {
			$__tparent = $object;

			// frm_o_o often includes the signed-in client and its parent
			// (client-admin). That added "Clients — admin" for both admin and
			// a customer session. The first crumb is already Home.
			if (kloxo_navig_skip_frm_entry($v)) {
				continue;
			}
			
			if (isset($v['nname'])) {
				$object = $object->getFromList($v['class'], $v['nname']);
				$sing = false;
			} else {
				$object = $object->getObject($v['class']);
				$sing = true;
			}

			if (!$object) {
				break;
			}

			if (kloxo_navig_skip_crumb($object)) {
				continue;
			}

			if (!$object->isLogin() && !is_object($object->getParentO())) {
				dprint("<br> <h1>... Parent got currupted for " . $object->getClass() . ":$object->nname with parent " .
						$__tparent->getClass() . ":$__tparent->nname $object->__parent_o <br> \n");
				dprintr($object->getParentO());
			}

			$desc = $ghtml->get_class_description($object->getClass());

			// Three conditions needed for listing. One, it should contain nname - this is the basic criteria.
			// Second, the parent should contain the list as a child - this isn't as important actually....
			// (i removed the parent-containing-list-as child criteria, since it is absurdly wrong. The list is the child not of the _tparent,
			// but a child of one of its child objects.) The third is that the child shouldn't be P object.
			// P object is a virtual list object, where the whole list is virtually present, but you can't really list them,
			// but can get any object as if the list was present.
			if (!$sing && isset($p[$k]['nname']) && !csa($desc[0], 'P')) {
				// Sort of a hack job... i am setting the self list parent and child here itself.
				$gbl->__self_list_parent = $__tparent;
				$gbl->__self_list_class = $object->getClass();

				if ($ghtml->frm_consumedlogin === 'true') {
					$navig[$n]['frm_consumedlogin'] = 'true';
				}

				$navig[$n]['frm_action'] = 'list';
				$navigmenu[$n] = array('list', null);
				
				for($i = 0; $i <= ($k - 1); $i++) {
					$navig[$n]['frm_o_o'][$i] = $p[$i];
				}

				$navig[$n]['frm_o_cname'] = $object->getClass();
				
				// Hack bloody hack.. This should be done the other way. getFiltervariable needs the navig to be set.
				$gbl->__navig = $navig;
				$gbl->__navigmenu = $navigmenu;
				
				$n++;
			}

			if (!$sing && ($object->createShowAlist($alist) || $object->createShowPropertyList($alist) || $object->createShowClist("") || $object->createShowSclist())) {
				// Skip the last one, but only if it is a 'show'. If 'show', the last object is the object that is being displayed, and shouldn't appear in history.
				if (($k === count($p) - 1) && ($ghtml->frm_action === 'show')) {
					break;
				}

				if ($ghtml->frm_consumedlogin === 'true') {
					$navig[$n]['frm_consumedlogin'] = 'true';
				}

				$navig[$n]['frm_action'] = 'show';
				$navigmenu[$n] = array('show', $object);
				
				for($i = 0; $i <= $k; $i++) {
					$navig[$n]['frm_o_o'][$i] = $p[$i];
				}
				
				$n++;
			}
		}
	}

/*
	if ($ghtml->frm_o_cname) {
		$action = $ghtml->frm_action;
		$navig[$n]['frm_action'] = $action;

		if ($ghtml->frm_dttype) {
			$navig[$n]['frm_dttype'] = $ghtml->frm_dttype;
		}

		$navig[$n]['frm_o_cname'] = $ghtml->frm_o_cname;
		$navigmenu[$n] = array($action, $ghtml->frm_o_cname);

		if ($ghtml->frm_o_o) {
			foreach($p as $k => $v) {
				$navig[$n]['frm_o_o'][$k] = $p[$k];
			}
		}
	}
*/

	$gbl->__navigmenu = $navigmenu;
	$gbl->__navig = $navig;
	$gbl->__c_object = $object;
	$gbl->__histlist = $gbl->getSessionV("lx_history_var");

//	dprintr($ghtml->__http_vars['frm_hpfilter']);
}

function do_desc_update($object, $subaction, $param)
{
	global $gbl, $sgbl, $login, $ghtml; 
	$class = lget_class($object);

	$object->preUpdate($subaction, $param);

	// Same as historical $qparent = $parent: root clients and a failed
	// getParentO leave null. check_priv already returns on !is_object($parent).
	// Do not fall back to $object (that would treat the child as its own quota parent).
	$parent = null;
	try {
		$parent = $object->getParentO();
	} catch (Throwable $e) {
		log_log("error", "do_desc_update getParentO: " . $e->getMessage());
		$parent = null;
	}
	$qparent = is_object($parent) ? $parent : null;

	$update_func = "update$subaction";

	do_actionlog($login, $object, "update", $subaction);
	
	//Calling the generic update first... If any class wide security checks to be made (as in the case of templates, u can do it there...
	$param = $object->update($subaction, $param);

	if (method_exists($object, $update_func)) {
		$param =  $object->$update_func($param);
	}

//	dprintr($param['__m_group']);

	// An update function that returns null/[] has done its work on the object itself
	// (toggles: updateToggle_autorespond, updateToggle_Status, ...; the object is
	// saved by was()) and has nothing left to modify() - that is success, as in
	// Kloxo-MR. Only an explicit false is a failure; before, every toggle ended in
	// "Update failed: Toggle ..." although the state had changed.
	if (!$param) {
		return $param === false ? false : true;
	}

	if (array_search_bool('--Select One--', $param, true)) {
		throw new lxException($login->getThrow("select_one_is_not_an_acceptable_value"));
	}

	$nparam[$class]['nname'] = $object->nname;

	// This code is very much suspect. Looks like I copied this from the addform and dumped it here.
	// Should tkae a more detailed look in this. The issue is, the nnamevar is not needed, since this is inside a fully formed object,
	// and nname need not be constructed. 
	if(is_array($param)) {
		foreach($param as $k => $v) {
			$object->resolve_class_heirarchy($class, $k, $dclass, $dk);

			$object->resolve_class_differences($class, $k, $ddclass, $ddk);

			if ($ddclass !== $class) {
				$nnamevar = get_real_class_variable($ddclass, "__rewrite_nname_const");
				if ($nnamevar) {
					$nnamelist = null;
					foreach($nnamevar as $n) {
						$nnamelist[] = $param[$n];
					}
					$nparam[$dclass]['nname'] = implode($sgbl->__var_nname_impstr, $nnamelist);
				}
			}

			$nparam[$dclass][$dk] = $v;
		}

		foreach($nparam as $k => $v) {
			if ($k === $class) {
				continue;
			}

			if ($k === 'priv') {
				$pvar = $object->priv;
				$oldpvar = clone $pvar; 
				check_priv($qparent, $class, $pvar, $v);
				$object->distributeChildQuota($oldpvar);

			continue;
			}

			if ($k === 'listpriv') {
				$pvar = $object->listpriv;
				check_listpriv($qparent, $class, $pvar, $v);

				continue;
			}

			// Checking for used too. Special case.... Copy the current used to __old_used. This is done so that the changes are trackable.
			// For instance, in frontpage, you need to know if the previous state of frontpage.
			// You cannot simply run the frontpage enabled command evertime any change is made. It should be run only if the previous state was disabled
			// and the current state is enabled. Or vice versa. This has to be done distributechildquota too, where the 'used' is forcibly turned off
			// to synchronize with the priv variable.
			if ($k === 'used') {
				$object->__old_used = clone $object->used;
			}

			if (cse($k, "_b") || $k === 'used') {
				$bvar = $object->$k;
				$bvar->modify($v);

				continue;
			}
		}		
	}

	$object->modify($nparam[$class], $subaction);

	$object->postUpdate();

	if (cse($object->get__table(), "_a")) {
		$object->getParentO()->setUpdateSubaction('update_a_child');
	}

	return $param;
}

function do_desc_add($object, $class, $param)
{
	global $gbl, $sgbl, $login, $ghtml; 

	$object->preAdd($object, $class, $param);

	$quotaclass = exec_class_method($class, "getquotaclass", $class);
	$numvar = "{$quotaclass}_num";

	$qobject = is_object($object) && method_exists($object, 'getClientParentO')
		? $object->getClientParentO() : $object;
	if (!is_object($qobject)) {
		$qobject = $object;
	}
	if (is_object($qobject) && method_exists($qobject, 'ensureAdminResourcePriv')) {
		$qobject->ensureAdminResourcePriv();
	}

	if (is_object($qobject)) {
		dprint($qobject->getClname());
	}

	if (is_object($qobject) && $qobject->isQuotaVariable($numvar)
		&& isset($qobject->used) && is_object($qobject->used)
		&& isset($qobject->priv) && is_object($qobject->priv)) {
		if (isQuotaGreaterThanOrEq($qobject->used->$numvar ?? 0, $qobject->priv->$numvar ?? 'Unlimited')) {
			throw new lxException($login->getThrow("quota_exceeded"), '', $numvar);
		}
	}

	// Setting it here itself so that the add can override if necessary. This is done in tickets, where the parent is always the admin.
	$param['parent_clname'] = $object->getClName();

	// In the case of mailaccount, the real parent is mmail, while the object is added to client.
	if (isset($param['real_clparent_f'])) {
		$parent_class = exec_class_method($class, 'defaultParentClass', $object);
		$param['parent_clname'] = createParentName($parent_class, $param['real_clparent_f']);
	}

	$param = exec_class_method($class, 'Add', $object, $class, $param);
	if (!is_array($param)) {
		$param = array();
	}

	$nparam = array();
	$olist = array();

	// First loop to create a unique nname if applicable.... FOr the 'unique-nname-creation' to work in the second loop,
	// the variables must be resolved before that... So this extra looping...

	foreach($param as $k => $v) {
		if (csb($k, "__v_") || csb($k, "__m_")) {
			continue;
		}

		$object->resolve_class_differences($class, $k, $dclass, $dk);
	}

	foreach($param as $k => $v) {
		if (csb($k, "__v_") || csb($k, "__m_")) {
			continue;
		}

		$object->resolve_class_heirarchy($class, $k, $dclass, $dk);

		$object->resolve_class_differences($class, $k, $ddclass, $ddk);
		$nnamevar = get_real_class_variable($ddclass, "__rewrite_nname_const");

		if ($nnamevar) {
			$nnamelist = null;
			foreach($nnamevar as $n) {
				$nnamelist[] = $param[$n];
			}
			$nparam[$dclass]['nname'] =implode($sgbl->__var_nname_impstr, $nnamelist);
		}

		$nparam[$dclass][$dk] = $v;
	}

	// First Pass
	foreach($nparam as $k => $v) {
		if (csa($k, "_s_")) {
			continue;
		}

		if ($k === 'priv') {
			$olist[$k] = new priv(null, null, $nparam[$class]['nname']);
			check_priv($object, $class, $olist[$k], $v);

			continue;
		}

		if ($k === 'used') {
			$olist[$k] = new Used(null, null, $nparam[$class]['nname']);
			$olist[$k]->create($v);

				continue;
		}
		
		if ($k === 'listpriv') {
			//$olist[$k] = new listpriv($object->__masterserver, null, $class . "_s_vv_p_" . $nparam[$class]['nname']);
			$olist[$k] = new listpriv($object->__masterserver, null, $class . "-" . $nparam[$class]['nname']);
			check_listpriv($object, $class, $olist[$k], $v);

			continue;
		}
		
		if (csa($k, "_b")) {
			$olist[$k] = new $k($object->__masterserver, null, $nparam[$class]['nname']);
		} else {
			$olist[$k] = new $k($object->__masterserver, null, $v['nname']);
		}

		$olist[$k]->inheritSyncServer($object);
		$olist[$k]->initThisDef();
		$olist[$k]->create($v);

		// The createsyncclass needs the syncserver variable to be set. Which may not be available. So we have to run this again.

		if ($olist[$k]->hasDriverClass()) {
			$olist[$k]->createSyncClass();
		}
	}

	// The main object has to inherit the masterserver here itself, so that its children will inherit it later when they are added through addobject.

	if (!cse($class, "_a") && exec_class_method($class, "isDatabase") && exists_in_db($object->__masterserver, $class, $olist[$class]->nname)) {
		// A ticket reply can be posted twice in one click. The first copy is already saved.
		if ($class === 'tickethistory') {
			try {
				$hq = new Sqlite($object->__masterserver, 'tickethistory');
				$have = $hq->getRows('nname', $olist[$class]->nname);
				$want = isset($param['text_reason']) ? (string) $param['text_reason'] : '';
				$got = (is_array($have) && isset($have[0]['text_reason'])) ? (string) $have[0]['text_reason'] : null;
				if ($got !== null && $got === $want) {
					return;
				}
			} catch (Throwable $e) {
			}
			if (is_object($object) && isset($object->nname)
				&& preg_match('/^[0-9]{1,12}$/', (string) $object->nname) === 1) {
				$ticketId = (string) $object->nname;
				$next = (int) ($object->history_num ?? 0);
				for ($i = 0; $i < 50; $i++) {
					$next++;
					$try = $ticketId . '___' . $next;
					if (!exists_in_db($object->__masterserver, $class, $try)) {
						$olist[$class]->nname = $try;
						$object->history_num = $next;
						break;
					}
				}
			}
		}
		if (exists_in_db($object->__masterserver, $class, $olist[$class]->nname)) {
			// If the parent is getting added too, then that means we are in the client add page, and thus the variable is vps_name, domain_name rather than nname.
			if ($object->dbaction === 'add') {
				$vname = "{$class}_name";
			} else {
				$vname = "nname";
			}

			throw new lxException($login->getThrow("already_exists"), '', "{$vname} - {$class}");
		}
	}

	//Second Pass...
	foreach($nparam as $k => $v) {
		if (!csa($k, "_s_") && !csa($k, "-")) {
			continue;
		}

		$clist = explode("_s_", $k);
		$k = $clist[1];
		$cl = $clist[0];
		$nolist[$k] = new $k($object->__masterserver, null, $v['nname']);
		$nolist[$k]->inheritSyncServer($olist[$cl]);
		$nolist[$k]->initThisDef();
		$nolist[$k]->create($v);

		// The createsyncclass needs the syncserver variable to be set. Which may not be available. So we have to run this again.

		if ($nolist[$k]->hasDriverClass()) {
			$nolist[$k]->createSyncClass();
		}

		$olist[$cl]->addObject($k, $nolist[$k]);
	}

	foreach($olist as $k => $v) {
		if (cse($k, "_b") || $k === 'used' || $k === 'priv' || $k === 'listpriv') {
			$olist[$class]->$k = $v;
			continue;
		}
		if ($k != $class) {
			$olist[$class]->addObject($k, $v);
			continue;
		}
	}

	if (isset($param['__v_priv'])) {
		$olist[$class]->priv = $param['__v_priv'];
	}

	if (isset($param['__v_listpriv'])) {
		$olist[$class]->listpriv = $param['__v_listpriv'];
	}

//	$olist[$class]->parent_clname = $object->getClName();

	$rparent = $object;

	$olist[$class]->__parent_o = $rparent;

	$olist[$class]->postAdd();

	$rparent->addToList($class, $olist[$class]);
	$olist[$class]->superPostAdd();

//	dprintr($object);

	notify_admin("add", $object, $olist[$class]);

	do_actionlog($login, $olist[$class], "add", "");

	//	This shouldn't happen here. This should be done only after the synctosystem since, the sync can fail and the write may not happen at all.

//	$olist[$class]->changeUsedFromParentAll();

	dprint($olist[$class]->getParentO());
}

