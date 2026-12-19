<?php
/**
 * phpMyAdmin config written at install. Sign-on from the Kloxo panel session.
 * KLOXO_BLOWFISH_SECRET and KLOXO_PMA_TEMP are replaced by install-phpmyadmin.
 *
 * Copyright (C) 2026 Kloxo CP contributors
 * GNU Affero General Public License v3 or later. See LICENSE.txt.
 */

declare(strict_types=1);

$cfg['blowfish_secret'] = 'KLOXO_BLOWFISH_SECRET';
$cfg['PmaAbsoluteUri'] = '/thirdparty/phpMyAdmin/';
$cfg['DefaultLang'] = 'en';
$cfg['AllowArbitraryServer'] = false;
$cfg['CheckConfigurationPermissions'] = false;
$cfg['TempDir'] = 'KLOXO_PMA_TEMP';
$cfg['UploadDir'] = '';
$cfg['SaveDir'] = '';
$cfg['AllowThirdPartyFraming'] = false;

$i = 1;
$cfg['Servers'][$i]['auth_type'] = 'signon';
$cfg['Servers'][$i]['SignonSession'] = 'KloxoPmaSignon';
$cfg['Servers'][$i]['SignonURL'] = 'kloxo-signon.php';
$cfg['Servers'][$i]['LogoutURL'] = '/display.php';
$cfg['Servers'][$i]['host'] = '127.0.0.1';
$cfg['Servers'][$i]['compress'] = false;
$cfg['Servers'][$i]['AllowNoPassword'] = false;
$cfg['Servers'][$i]['AllowRoot'] = true;
// information_schema scans hang phpMyAdmin after a restore of large databases.
$cfg['Servers'][$i]['DisableIS'] = true;
$cfg['Servers'][$i]['connect_timeout'] = 5;
$cfg['ExecTimeLimit'] = 60;
$cfg['MaxNavigationItems'] = 50;
$cfg['ShowStats'] = false;
$cfg['SkipLockedTables'] = true;
$cfg['MaxExactCount'] = 1000;
$pmaSecure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
	|| ((string)($_SERVER['SERVER_PORT'] ?? '') === '7777')
	|| strtolower((string)($_SERVER['REQUEST_SCHEME'] ?? '')) === 'https';
$cfg['Servers'][$i]['SignonCookieParams'] = array(
	'lifetime' => 0,
	'path' => '/',
	'domain' => '',
	'secure' => $pmaSecure,
	'httponly' => true,
	'samesite' => 'Lax',
);

// Client per-database SSO (KloxoPmaSsoDb): open only that DB and never show
// "New database". Admin SQL Manager (no cookie) keeps full create UI.
$cfg['ShowCreateDb'] = true;
$cfg['AllowUserDropDatabase'] = true;
$kloxoPmaDb = isset($_COOKIE['KloxoPmaSsoDb']) && is_string($_COOKIE['KloxoPmaSsoDb'])
	? trim($_COOKIE['KloxoPmaSsoDb']) : '';
if ($kloxoPmaDb !== '' && preg_match('/^[A-Za-z0-9_]{1,64}$/', $kloxoPmaDb) === 1
	&& !in_array(strtolower($kloxoPmaDb), array(
		'mysql', 'information_schema', 'performance_schema', 'sys', 'kloxo',
		'phpmyadmin', 'root', 'kloxo_pma',
	), true)) {
	$cfg['ShowCreateDb'] = false;
	$cfg['AllowUserDropDatabase'] = false;
	// only_db: "_" and "%" are wildcards — escape for a literal name.
	// Array form so phpMyAdmin unescapes to the exact schema (string form
	// with an unescaped "_" would LIKE-match other names and hide this one).
	$cfg['Servers'][$i]['only_db'] = array(
		str_replace(
			array('\\', '_', '%'),
			array('\\\\', '\\_', '\\%'),
			$kloxoPmaDb
		),
	);
}
