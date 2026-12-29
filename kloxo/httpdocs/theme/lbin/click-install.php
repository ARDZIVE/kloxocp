<?php
declare(strict_types=1);

/**
 * Click Install endpoint (Domain Home > Click Install page). JSON only.
 *
 *   POST act=start&domain=&app=&subdir=&f[field]=...&frm_token=   start an install
 *   GET  act=status&job=<12 hex>                                   progress / result
 *
 * Both need a logged-in panel session that is allowed to manage the domain
 * (administrator, or the client that owns it, or its reseller). The browser
 * names only the domain, the app, a folder and the form values: the site
 * folder, Unix user and PHP come from the panel database on the root side
 * (KloxoAppsJobs::start through kloxo-backend). Passwords are never logged
 * or echoed.
 *
 * Copyright (C) 2026 Kloxo CP contributors
 * GNU Affero General Public License v3 or later. See LICENSE.txt.
 */

chdir('../../');
include_once 'lib/html/displayinclude.php';

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

/** @return never */
function kloxo_click_install_out(array $data, int $code = 200): void
{
	http_response_code($code);
	echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
	exit;
}

try {
	initProgram();
} catch (Throwable $e) {
	kloxo_click_install_out(array('ok' => false, 'error' => 'Please log in again.'), 403);
}

global $login;
if (!is_object($login)) {
	kloxo_click_install_out(array('ok' => false, 'error' => 'Please log in again.'), 403);
}
$loginName = (string) ($login->nname ?? '');
$isAdmin = method_exists($login, 'isAdmin') && $login->isAdmin();
$method = (string) ($_SERVER['REQUEST_METHOD'] ?? '');

if ($method === 'POST') {
	if (!isCSRFTokenMatch()) {
		kloxo_click_install_out(array('ok' => false,
			'error' => 'The request was refused (the page token expired). Reload the page and try again.'), 403);
	}
	$act = isset($_POST['act']) && is_string($_POST['act']) ? $_POST['act'] : '';
	if ($act === 'remove_plan') {
		$domain = isset($_POST['domain']) && is_string($_POST['domain']) ? strtolower(trim($_POST['domain'])) : '';
		$id = isset($_POST['id']) && is_string($_POST['id']) ? $_POST['id'] : '';
		if (preg_match('/^[a-z0-9.-]{1,253}$/', $domain) !== 1 || preg_match('/^[a-f0-9]{12}$/', $id) !== 1) {
			kloxo_click_install_out(array('ok' => false, 'error' => 'The request is not valid.'), 400);
		}
		if (!KloxoAppsJobs::mayManage($loginName, $isAdmin, $domain)) {
			kloxo_click_install_out(array('ok' => false, 'error' => 'You cannot remove apps on this domain.'), 403);
		}
		try {
			$rec = KloxoAppsRegistry::find($id);
			if ($rec === null || strtolower((string) ($rec['domain'] ?? '')) !== $domain) {
				kloxo_click_install_out(array('ok' => false, 'error' => 'This app is not installed on this domain.'), 404);
			}
			kloxo_click_install_out(KloxoApps::uninstallPlan($id));
		} catch (KloxoAppsException $e) {
			kloxo_click_install_out(array('ok' => false, 'error' => $e->getMessage()));
		} catch (Throwable $e) {
			kloxo_click_install_out(array('ok' => false, 'error' => 'The uninstall plan could not be read.'));
		}
	}
	if ($act === 'remove') {
		$domain = isset($_POST['domain']) && is_string($_POST['domain']) ? strtolower(trim($_POST['domain'])) : '';
		$id = isset($_POST['id']) && is_string($_POST['id']) ? $_POST['id'] : '';
		$confirm = isset($_POST['confirm']) && is_string($_POST['confirm']) ? $_POST['confirm'] : '';
		if (preg_match('/^[a-z0-9.-]{1,253}$/', $domain) !== 1 || preg_match('/^[a-f0-9]{12}$/', $id) !== 1 || $confirm !== '1') {
			kloxo_click_install_out(array('ok' => false, 'error' => 'Confirm the removal and try again.'), 400);
		}
		if (!KloxoAppsJobs::mayManage($loginName, $isAdmin, $domain)) {
			kloxo_click_install_out(array('ok' => false, 'error' => 'You cannot remove apps on this domain.'), 403);
		}
		$euid = function_exists('posix_geteuid') ? (int) posix_geteuid() : -1;
		try {
			if ($euid === 0) {
				$got = KloxoAppsJobs::remove($domain, $id);
			} else {
				$got = rl_exec_get(null, 'localhost', array('KloxoAppsJobs', 'remove'), array($domain, $id), false);
			}
		} catch (Throwable $e) {
			$got = null;
		}
		if (!is_array($got) || !array_key_exists('ok', $got)) {
			kloxo_click_install_out(array('ok' => false,
				'error' => 'The panel back end (kloxo-backend) did not answer. Check Services and try again.'), 502);
		}
		if (function_exists('log_log')) {
			log_log('click_install', $loginName . ' ' . $domain . ' remove ' . $id . ' ' . (!empty($got['ok']) ? 'done' : 'refused:' . (string) ($got['code'] ?? '')));
		}
		if (!empty($got['ok'])) {
			kloxo_click_install_out(array('ok' => true));
		}
		kloxo_click_install_out(array('ok' => false, 'error' => (string) ($got['error'] ?? 'The app could not be removed.')));
	}
	if ($act === 'backup' || $act === 'restore' || $act === 'upgrade') {
		if (function_exists('set_time_limit')) {
			@set_time_limit(0);
		}
		@ini_set('max_execution_time', '0');
		$domain = isset($_POST['domain']) && is_string($_POST['domain']) ? strtolower(trim($_POST['domain'])) : '';
		$id = isset($_POST['id']) && is_string($_POST['id']) ? $_POST['id'] : '';
		$confirm = isset($_POST['confirm']) && is_string($_POST['confirm']) ? $_POST['confirm'] : '';
		if (preg_match('/^[a-z0-9.-]{1,253}$/', $domain) !== 1 || preg_match('/^[a-f0-9]{12}$/', $id) !== 1) {
			kloxo_click_install_out(array('ok' => false, 'error' => 'The request is not valid.'), 400);
		}
		if (($act === 'restore' || $act === 'upgrade') && $confirm !== '1') {
			kloxo_click_install_out(array('ok' => false, 'error' => 'Confirm the request and try again.'), 400);
		}
		if (!KloxoAppsJobs::mayManage($loginName, $isAdmin, $domain)) {
			kloxo_click_install_out(array('ok' => false, 'error' => 'You cannot manage apps on this domain.'), 403);
		}
		$euid = function_exists('posix_geteuid') ? (int) posix_geteuid() : -1;
		try {
			if ($euid === 0) {
				$got = $act === 'backup' ? KloxoAppsJobs::backup($domain, $id)
					: ($act === 'upgrade' ? KloxoAppsJobs::upgrade($domain, $id) : KloxoAppsJobs::restore($domain, $id));
			} else {
				$got = rl_exec_get(null, 'localhost', array('KloxoAppsJobs', $act), array($domain, $id), false);
			}
		} catch (Throwable $e) {
			$got = null;
		}
		if (!is_array($got) || !array_key_exists('ok', $got)) {
			kloxo_click_install_out(array('ok' => false,
				'error' => 'The panel back end (kloxo-backend) did not answer. Check Services and try again.'), 502);
		}
		if (function_exists('log_log')) {
			log_log('click_install', $loginName . ' ' . $domain . ' ' . $act . ' ' . $id . ' ' . (!empty($got['ok']) ? 'done' : 'refused:' . (string) ($got['code'] ?? '')));
		}
		if (!empty($got['ok'])) {
			kloxo_click_install_out(array('ok' => true, 'stamp' => (string) ($got['stamp'] ?? '')));
		}
		kloxo_click_install_out(array('ok' => false, 'error' => (string) ($got['error'] ?? 'The request failed.')));
	}
	if ($act === 'clone') {
		$domain = isset($_POST['domain']) && is_string($_POST['domain']) ? strtolower(trim($_POST['domain'])) : '';
		$id = isset($_POST['id']) && is_string($_POST['id']) ? $_POST['id'] : '';
		$dest = isset($_POST['dest_domain']) && is_string($_POST['dest_domain']) ? strtolower(trim($_POST['dest_domain'])) : '';
		$subdir = isset($_POST['subdir']) && is_string($_POST['subdir']) ? $_POST['subdir'] : '';
		$confirm = isset($_POST['confirm']) && is_string($_POST['confirm']) ? $_POST['confirm'] : '';
		if ($dest === '') {
			$dest = $domain;
		}
		if (preg_match('/^[a-z0-9.-]{1,253}$/', $domain) !== 1 || preg_match('/^[a-z0-9.-]{1,253}$/', $dest) !== 1
			|| preg_match('/^[a-f0-9]{12}$/', $id) !== 1 || strlen($subdir) > 200 || $confirm !== '1') {
			kloxo_click_install_out(array('ok' => false, 'error' => 'Confirm the clone and try again.'), 400);
		}
		if (!KloxoAppsJobs::mayManage($loginName, $isAdmin, $domain) || !KloxoAppsJobs::mayManage($loginName, $isAdmin, $dest)) {
			kloxo_click_install_out(array('ok' => false, 'error' => 'You cannot clone apps on this domain.'), 403);
		}
		$euid = function_exists('posix_geteuid') ? (int) posix_geteuid() : -1;
		try {
			if ($euid === 0) {
				$got = KloxoAppsJobs::cloneApp($domain, $id, $dest, $subdir);
			} else {
				$got = rl_exec_get(null, 'localhost', array('KloxoAppsJobs', 'cloneApp'), array($domain, $id, $dest, $subdir), false);
			}
		} catch (Throwable $e) {
			$got = null;
		}
		if (!is_array($got) || !array_key_exists('ok', $got)) {
			kloxo_click_install_out(array('ok' => false,
				'error' => 'The panel back end (kloxo-backend) did not answer. Check Services and try again.'), 502);
		}
		if (function_exists('log_log')) {
			log_log('click_install', $loginName . ' ' . $domain . ' clone ' . $id . ' ' . (!empty($got['ok']) ? 'done' : 'refused:' . (string) ($got['code'] ?? '')));
		}
		if (!empty($got['ok'])) {
			kloxo_click_install_out(array('ok' => true, 'id' => (string) ($got['id'] ?? ''), 'url' => (string) ($got['url'] ?? '')));
		}
		kloxo_click_install_out(array('ok' => false, 'error' => (string) ($got['error'] ?? 'The app could not be cloned.')));
	}
	if ($act === 'preflight') {
		$domain = isset($_POST['domain']) && is_string($_POST['domain']) ? strtolower(trim($_POST['domain'])) : '';
		$app = isset($_POST['app']) && is_string($_POST['app']) ? $_POST['app'] : '';
		if (preg_match('/^[a-z0-9.-]{1,253}$/', $domain) !== 1 || preg_match('/^[a-z][a-z0-9-]{1,30}$/', $app) !== 1) {
			kloxo_click_install_out(array('ok' => false, 'error' => 'The request is not valid.'), 400);
		}
		if (!KloxoAppsJobs::mayManage($loginName, $isAdmin, $domain)) {
			kloxo_click_install_out(array('ok' => false, 'error' => 'You cannot install apps on this domain.'), 403);
		}
		$euid = function_exists('posix_geteuid') ? (int) posix_geteuid() : -1;
		try {
			if ($euid === 0) {
				$got = KloxoAppsJobs::preflight($domain, $app);
			} else {
				$got = rl_exec_get(null, 'localhost', array('KloxoAppsJobs', 'preflight'), array($domain, $app), false);
			}
		} catch (Throwable $e) {
			$got = null;
		}
		if (!is_array($got) || !array_key_exists('ok', $got)) {
			kloxo_click_install_out(array('ok' => false,
				'error' => 'The panel back end (kloxo-backend) did not answer. Check Services and try again.',
				'reasons' => array('The panel back end did not answer, so the install requirements could not be checked.')), 502);
		}
		$reasons = array();
		foreach ((array) ($got['reasons'] ?? array()) as $r) {
			if (is_string($r) && $r !== '') {
				$reasons[] = $r;
			}
		}
		kloxo_click_install_out(array(
			'ok' => !empty($got['ok']),
			'error' => (string) ($got['error'] ?? ''),
			'reasons' => $reasons,
		));
	}
	if ($act !== 'start') {
		kloxo_click_install_out(array('ok' => false, 'error' => 'Unknown request.'), 400);
	}
	if (function_exists('set_time_limit')) {
		@set_time_limit(0);
	}
	@ini_set('max_execution_time', '0');
	$domain = isset($_POST['domain']) && is_string($_POST['domain']) ? strtolower(trim($_POST['domain'])) : '';
	$app = isset($_POST['app']) && is_string($_POST['app']) ? $_POST['app'] : '';
	$subdir = isset($_POST['subdir']) && is_string($_POST['subdir']) ? $_POST['subdir'] : '';
	if (preg_match('/^[a-z0-9.-]{1,253}$/', $domain) !== 1 || preg_match('/^[a-z][a-z0-9-]{1,30}$/', $app) !== 1 || strlen($subdir) > 200) {
		kloxo_click_install_out(array('ok' => false, 'error' => 'The request is not valid.'), 400);
	}
	$fields = array();
	if (isset($_POST['f']) && is_array($_POST['f'])) {
		foreach ($_POST['f'] as $k => $v) {
			if (is_string($k) && is_string($v) && preg_match('/^[a-z][a-z0-9_]{0,40}$/', $k) === 1 && strlen($v) <= 500) {
				$fields[$k] = $v;
			}
		}
	}
	if (!KloxoAppsJobs::mayManage($loginName, $isAdmin, $domain)) {
		kloxo_click_install_out(array('ok' => false, 'error' => 'You cannot install apps on this domain.'), 403);
	}

	$euid = function_exists('posix_geteuid') ? (int) posix_geteuid() : -1;
	try {
		if ($euid === 0) {
			$got = KloxoAppsJobs::start($domain, $app, $subdir, $fields);
		} else {
			// No local fallback: the install must run as root, never as the panel user.
			$got = rl_exec_get(null, 'localhost', array('KloxoAppsJobs', 'start'), array($domain, $app, $subdir, $fields), false);
		}
	} catch (Throwable $e) {
		$got = null;
	}
	if (!is_array($got) || !array_key_exists('ok', $got)) {
		kloxo_click_install_out(array('ok' => false,
			'error' => 'The panel back end (kloxo-backend) did not answer. Check Services and try again.',
			'reasons' => array('The panel back end did not answer, so the app was not installed.')), 502);
	}
	if (function_exists('log_log')) {
		log_log('click_install', $loginName . ' ' . $domain . ' ' . $app . ' ' . (!empty($got['ok']) ? 'started' : 'refused:' . (string) ($got['code'] ?? '')));
	}
	$out = array('ok' => !empty($got['ok']));
	if ($out['ok']) {
		$out['job'] = (string) ($got['job'] ?? '');
	} else {
		$out['error'] = (string) ($got['error'] ?? 'The install could not be started.');
		$fe = array();
		foreach ((array) ($got['field_errors'] ?? array()) as $k => $v) {
			if (is_string($k) && is_string($v)) {
				$fe[$k] = $v;
			}
		}
		$out['field_errors'] = (object) $fe;
		$reasons = array();
		foreach ((array) ($got['reasons'] ?? array()) as $r) {
			if (is_string($r) && $r !== '') {
				$reasons[] = $r;
			}
		}
		if ($reasons === array() && $fe === array() && $out['error'] !== '') {
			$reasons[] = $out['error'];
		}
		$out['reasons'] = $reasons;
	}
	kloxo_click_install_out($out);
}

if ($method === 'GET' && (($_GET['act'] ?? '') === 'status')) {
	$job = isset($_GET['job']) && is_string($_GET['job']) ? $_GET['job'] : '';
	$s = KloxoAppsJobs::validId($job) ? KloxoAppsJobs::status($job) : null;
	if ($s === null || !KloxoAppsJobs::mayManage($loginName, $isAdmin, (string) $s['domain'])) {
		kloxo_click_install_out(array('ok' => false, 'error' => 'This install was not found.'), 404);
	}
	$out = array(
		'ok' => true,
		'state' => (string) $s['state'],
		'percent' => (int) $s['percent'],
		'label' => (string) $s['label'],
		'name' => (string) $s['name'],
	);
	if ($s['state'] === 'done') {
		foreach (array('url', 'admin_url', 'admin_user', 'db_name') as $k) {
			$out[$k] = (string) ($s[$k] ?? '');
		}
		$out['warnings'] = array_values(array_map('strval', (array) ($s['warnings'] ?? array())));
	} elseif ($s['state'] === 'failed') {
		$out['error'] = (string) ($s['error'] ?? 'The install failed.');
	}
	kloxo_click_install_out($out);
}

kloxo_click_install_out(array('ok' => false, 'error' => 'Unknown request.'), 400);
