<?php
declare(strict_types=1);

$root = dirname(__DIR__, 2);
require $root . '/kloxo/httpdocs/lib/php/kloxo_phpver.php';

$fail = 0;
$ok = static function (string $d) { printf("  ok   %s\n", $d); };
$bad = static function (string $d) use (&$fail) { $fail++; printf("  FAIL %s\n", $d); };

if (KloxoPhpver::isDistroId('php8.3') && KloxoPhpver::isDistroId('php8.5') && KloxoPhpver::isDistroId('php')
    && KloxoPhpver::isDistroId('php5.6') && KloxoPhpver::isDistroId('php7.4')) {
    $ok('distro ids');
} else {
    $bad('distro ids');
}
$cat = KloxoPhpver::catalogIds();
if (in_array('php5.6', $cat, true) && in_array('php7.0', $cat, true) && in_array('php7.4', $cat, true)
    && in_array('php8.0', $cat, true) && in_array('php8.3', $cat, true)
    && in_array('php8.1', $cat, true) && in_array('php8.2', $cat, true) && in_array('php8.4', $cat, true)
    && in_array('php8.5', $cat, true) && in_array('php8.6', $cat, true)
    && !in_array('php52m', $cat, true) && !in_array('php5.5', $cat, true)) {
    $ok('catalogIds is Ubuntu phpX.Y not php52m');
} else {
    $bad('catalogIds is Ubuntu phpX.Y not php52m');
}
$avail = KloxoPhpver::availableToInstall();
if (is_array($avail) && !in_array('m', $avail, true) && !in_array('php52m', $avail, true)) {
    $ok('availableToInstall is not a CentOS leftover');
} else {
    $bad('availableToInstall is not a CentOS leftover');
}
$used = KloxoPhpver::phpUsedChoices();
if (is_array($used) && $used !== [] && !in_array('--PHP Branch--', $used, true)) {
    $ok('phpUsedChoices has no --PHP Branch-- placeholder');
} else {
    $bad('phpUsedChoices has no --PHP Branch-- placeholder');
}
if (!KloxoPhpver::isDistroId('php73m') && !KloxoPhpver::isDistroId('php54u')) {
    $ok('legacy optm ids are not distro');
} else {
    $bad('legacy optm ids are not distro');
}

$ids = KloxoPhpver::installedIds();
if (is_array($ids)) {
    $ok('installedIds returns a list');
} else {
    $bad('installedIds returns a list');
}
$def = KloxoPhpver::defaultId();
if (is_string($def) && $def !== '' && KloxoPhpver::isDistroId($def)) {
    $ok("defaultId is the newest installed ($def)");
} else {
    $bad('defaultId is the newest installed');
}
$act = KloxoPhpver::activeId();
if (is_string($act) && KloxoPhpver::isDistroId($act)) {
    $ok("activeId is a distro id ($act)");
} else {
    $bad('activeId is a distro id');
}

$php = '/usr/bin/php';
if (is_executable($php)) {
    $mm = KloxoPhpver::cliMajorMinor($php);
    if (preg_match('/^\d+\.\d+$/', $mm) === 1) {
        $ok("cliMajorMinor on this host ($mm)");
    } else {
        $bad('cliMajorMinor on this host');
    }
} else {
    $ok('cliMajorMinor skipped (no /usr/bin/php here)');
}

if (KloxoPhpver::iniBaseName('20-imap.ini') === 'imap' && KloxoPhpver::iniBaseName('imagick.ini') === 'imagick') {
    $ok('iniBaseName strips conf.d prefix');
} else {
    $bad('iniBaseName strips conf.d prefix');
}

KloxoPhpver::$patchProbe = static fn(string $v): string => $v === '8.5' ? '8.5.14' : ($v === '7.4' ? '7.4.33' : '');
$sel = KloxoPhpver::asSelectList(['php8.5', 'php7.4']);
if (($sel['php8.5'] ?? '') === 'php8.5 (8.5.14)' && ($sel['php7.4'] ?? '') === 'php7.4 (7.4.33)' && !isset($sel[0])) {
    $ok('asSelectList uses phpX.Y keys and the latest patch label');
} else {
    $bad('asSelectList uses phpX.Y keys and the latest patch label');
}
KloxoPhpver::$patchProbe = null;

if (KloxoPhpver::normalizePhpId('php8.3 (8.3.38)') === 'php8.3'
    && KloxoPhpver::idToSeries('php7.4 (7.4.33)') === '7.4') {
    $ok('normalizePhpId and idToSeries accept a patch label');
} else {
    $bad('normalizePhpId and idToSeries accept a patch label');
}

KloxoPhpver::$branchesJsonProbe = json_encode([
    ['branch' => '8.6', 'latest' => '8.6.1'],
    ['branch' => '8.3', 'latest' => '8.3.38'],
    ['branch' => '7.4', 'latest' => '7.4.33'],
    ['branch' => '5.6', 'latest' => '5.6.40'],
    ['branch' => '5.5', 'latest' => '5.5.38'],
    ['branch' => '8.7', 'latest' => '8.7.0RC1'],
]);
$branchRoot = sys_get_temp_dir() . '/kloxo-phpver-branches-' . getmypid();
@mkdir($branchRoot . '/etc/conf', 0750, true);
KloxoPhpver::$programRootProbe = $branchRoot;
$map = KloxoPhpver::branchPatches(true);
if (($map['8.6'] ?? '') === '8.6.1' && ($map['8.3'] ?? '') === '8.3.38'
    && ($map['7.4'] ?? '') === '7.4.33' && ($map['5.6'] ?? '') === '5.6.40'
    && !isset($map['5.5']) && !isset($map['8.7'])) {
    $ok('branchPatches keeps GA latest patches from 5.6 up and drops RC');
} else {
    $bad('branchPatches keeps GA latest patches from 5.6 up and drops RC');
}
KloxoPhpver::$branchesJsonProbe = null;
KloxoPhpver::$programRootProbe = null;
@unlink($branchRoot . '/etc/conf/sitephp-branches.json');
@rmdir($branchRoot . '/etc/conf');
@rmdir($branchRoot . '/etc');
@rmdir($branchRoot);

$parsed = KloxoPhpver::parseRequestedIds('php8.5, 8.4,php7.4,0,php52m,nope');
if ($parsed === ['php8.5', 'php8.4', 'php7.4']) {
    $ok('parseRequestedIds keeps catalog phpX.Y and drops junk');
} else {
    $bad('parseRequestedIds keeps catalog phpX.Y and drops junk');
}
$parsedPatch = KloxoPhpver::parseRequestedIds('php8.3 (8.3.38),php5.6 (5.6.40)');
if ($parsedPatch === ['php8.3', 'php5.6']) {
    $ok('parseRequestedIds accepts a patch label and keeps the phpX.Y id');
} else {
    $bad('parseRequestedIds accepts a patch label and keeps the phpX.Y id');
}
$parsedArr = KloxoPhpver::parseRequestedIds(['php5.6', '', 'php8.3']);
if ($parsedArr === ['php5.6', 'php8.3']) {
    $ok('parseRequestedIds accepts an array of ids');
} else {
    $bad('parseRequestedIds accepts an array of ids');
}
if (KloxoPhpver::parseRequestedIds('') === [] && KloxoPhpver::parseRequestedIds(null) === []) {
    $ok('parseRequestedIds empty is none selected');
} else {
    $bad('parseRequestedIds empty is none selected');
}

$rem = KloxoPhpver::removableIds();
if (is_array($rem) && !in_array('php52m', $rem, true) && !in_array('--PHP Branch--', $rem, true)) {
    $ok('removableIds is installed phpX.Y not php52m');
} else {
    $bad('removableIds is installed phpX.Y not php52m');
}

$series = KloxoPhpver::installableSeries();
if (in_array('5.6', $series, true) && in_array('7.0', $series, true) && in_array('7.4', $series, true)
    && in_array('8.0', $series, true) && in_array('8.1', $series, true)
    && in_array('8.2', $series, true) && in_array('8.3', $series, true) && !in_array('5.2', $series, true)
    && !in_array('5.5', $series, true) && KloxoPhpver::seriesInstallable('5.6')
    && !KloxoPhpver::seriesInstallable('5.5')) {
    $ok('installableSeries matches install-site-php');
} else {
    $bad('installableSeries matches install-site-php');
}
if (KloxoPhpver::DEFAULT_EXTENSIONS !== [] && in_array('fpm', KloxoPhpver::DEFAULT_EXTENSIONS, true)
    && in_array('cli', KloxoPhpver::DEFAULT_EXTENSIONS, true) && in_array('common', KloxoPhpver::DEFAULT_EXTENSIONS, true)
    && in_array('sqlite3', KloxoPhpver::DEFAULT_EXTENSIONS, true)
    && str_contains(KloxoPhpver::SURY_URI, 'packages.sury.org/php')) {
    $ok('registry lists default extensions and the Sury URI');
} else {
    $bad('registry lists default extensions and the Sury URI');
}

$rows = KloxoPhpver::parseModListing(
    'php8.3',
    '/etc/php/8.3/mods-available',
    ['imap.ini', 'simplexml.ini', 'imagick.ini'],
    ['20-imap.ini', '20-simplexml.ini'],
    'localhost'
);
$by = [];
foreach ($rows as $r) {
    $by[$r['modulename']] = $r;
}
if (
    count($rows) === 3
    && ($by['imap']['status'] ?? '') === 'on'
    && ($by['simplexml']['status'] ?? '') === 'on'
    && ($by['imagick']['status'] ?? '') === 'off'
    && ($by['imap']['target'] ?? '') === 'php8.3'
    && ($by['imap']['type'] ?? '') === 'php-branch'
    && ($by['imap']['fullfile'] ?? '') === '/etc/php/8.3/mods-available/imap.ini'
    && ($by['imap']['nname'] ?? '') === 'php8.3-imap___localhost'
) {
    $ok('parseModListing matches Ubuntu mods-available');
} else {
    $bad('parseModListing matches Ubuntu mods-available');
}

$live = KloxoPhpver::distroModuleRows('localhost');
if (is_array($live)) {
    $ok('distroModuleRows returns a list');
} else {
    $bad('distroModuleRows returns a list');
}

echo $fail === 0 ? "phpver tests ok\n" : "phpver tests failed\n";
// ---- install availability (probes injected; nothing touches apt or the network)
KloxoPhpver::$aptProbe = static fn(string $v): bool => $v === '8.5';
KloxoPhpver::$suryProbe = static fn(): bool => false;
$a = KloxoPhpver::availableToInstall();
if (!in_array('php8.4', $a, true) && !in_array('php7.4', $a, true) && !in_array('php5.6', $a, true)) {
    $ok('no Sury for this release: versions apt cannot supply are not offered');
} else {
    $bad('no Sury for this release: versions apt cannot supply are not offered');
}
KloxoPhpver::$suryProbe = static fn(): bool => true;
$a = KloxoPhpver::availableToInstall();
if (in_array('php5.6', $a, true) && in_array('php7.0', $a, true) && in_array('php7.4', $a, true)
    && in_array('php8.0', $a, true) && in_array('php8.4', $a, true)
    && in_array('php8.1', $a, true) && count(array_diff($a, KloxoPhpver::catalogIds())) === 0) {
    $ok('Sury publishes for this release: catalog versions are offered');
} else {
    $bad('Sury publishes for this release: catalog versions are offered');
}

$pkg = "Package: php8.7\nPackage: php8.7-fpm\nPackage: php8.4-fpm\nPackage: php-common\nPackage: php9.0-cli\n";
$parsed = KloxoPhpver::parsePackagesSeries($pkg);
if ($parsed === ['8.7', '8.4']) {
    $ok('Packages index yields phpX.Y and phpX.Y-fpm series only');
} else {
    $bad('Packages index yields phpX.Y and phpX.Y-fpm series only', implode(',', $parsed));
}
$gaPkg = "Package: php8.7\nVersion: 8.7.0~rc1-1\n\nPackage: php8.6-fpm\nVersion: 8.6.1-1\n\nPackage: php8.0\nVersion: 8.0.30-1\n\n";
$ga = KloxoPhpver::parsePackagesGaSeries($gaPkg);
if ($ga === ['8.6', '8.0'] && KloxoPhpver::packageVersionStable('8.6.1-1')
    && !KloxoPhpver::packageVersionStable('8.7.0~rc1-1')
    && !KloxoPhpver::packageVersionStable('8.7.0RC1-1')) {
    $ok('Packages index keeps GA versions and drops RC builds');
} else {
    $bad('Packages index keeps GA versions and drops RC builds', implode(',', $ga));
}
$offerRoot = sys_get_temp_dir() . '/kloxo-phpver-offer-' . getmypid();
@mkdir($offerRoot . '/etc/conf', 0750, true);
KloxoPhpver::$programRootProbe = $offerRoot;
KloxoPhpver::$discoverProbe = static fn(): array => ['8.7', '8.4', '8.1', '8.0', '7.3', '5.6'];
KloxoPhpver::$stableProbe = static fn(): array => ['8.7', '8.6', '8.5', '8.4', '8.3', '8.2'];
KloxoPhpver::$suryProbe = static fn(): bool => true;
$fresh = KloxoPhpver::newVersionsForOffer(true);
$freshIds = array_map(static fn(array $r): string => $r['id'], $fresh['versions']);
if (!empty($fresh['ok']) && in_array('php8.7', $freshIds, true) && !in_array('php8.4', $freshIds, true)
    && !in_array('php8.1', $freshIds, true) && !in_array('php8.0', $freshIds, true)
    && !in_array('php7.3', $freshIds, true) && !in_array('php5.6', $freshIds, true)) {
    $ok('check lists a discovered stable series that is not already Available');
} else {
    $bad('check lists a discovered stable series that is not already Available', implode(',', $freshIds));
}
$badOffer = KloxoPhpver::offerSeries(['php8.0', 'php52m', '../x']);
if (empty($badOffer['ok'])) {
    $ok('offer refuses a series that is not a stable release');
} else {
    $bad('offer refuses a series that is not a stable release');
}
$gotOffer = KloxoPhpver::offerSeries(['php8.7']);
KloxoPhpver::$suryProbe = static fn(): bool => false;
KloxoPhpver::$aptProbe = static fn(string $v): bool => false;
$availAfter = KloxoPhpver::availableToInstall();
if (!empty($gotOffer['ok']) && in_array('8.7', KloxoPhpver::offeredSeries(), true)
    && in_array('php8.7', $availAfter, true) && in_array('8.7', KloxoPhpver::installableSeries(), true)
    && !in_array('php8.4', $availAfter, true)) {
    $ok('selected discovered series is added to Available and can be installed later');
} else {
    $bad('selected discovered series is added to Available and can be installed later', implode(',', $availAfter));
}
KloxoPhpver::$suryProbe = static fn(): bool => true;
$again = KloxoPhpver::newVersionsForOffer(false);
$againIds = array_map(static fn(array $r): string => $r['id'], $again['versions']);
if (!in_array('php8.7', $againIds, true)) {
    $ok('an offered series leaves the new-version list');
} else {
    $bad('an offered series leaves the new-version list');
}
file_put_contents($offerRoot . '/etc/conf/sitephp-discovered.json', json_encode([
    'codename' => KloxoPhpver::codename(),
    'ok' => true,
    'series' => ['8.7', '8.4'],
    'error' => '',
    'at' => time(),
]) . "\n");
KloxoPhpver::$discoverProbe = null;
KloxoPhpver::$packagesTextProbe = '';
$cachedNew = KloxoPhpver::newVersionsForOffer(true);
$cachedIds = array_map(static fn(array $r): string => $r['id'], $cachedNew['versions']);
if (!empty($cachedNew['ok']) && !in_array('php8.7', $cachedIds, true)) {
    $ok('a failed live check keeps the last good package list, and offered series stay off it');
} else {
    $bad('a failed live check keeps the last good package list, and offered series stay off it', implode(',', $cachedIds));
}
KloxoPhpver::$packagesTextProbe = null;
KloxoPhpver::$programRootProbe = null;
KloxoPhpver::$discoverProbe = null;
KloxoPhpver::$stableProbe = null;
KloxoPhpver::$aptProbe = null;
@unlink($offerRoot . '/etc/conf/sitephp-offer.json');
@unlink($offerRoot . '/etc/conf/sitephp-discovered.json');
@rmdir($offerRoot . '/etc/conf');
@rmdir($offerRoot . '/etc');
@rmdir($offerRoot);
KloxoPhpver::$suryProbe = static fn(): bool => false;
$tmpStatus = sys_get_temp_dir() . '/kloxo-phpver-status-' . getmypid();
file_put_contents($tmpStatus, "1794031272|failed|php8.4 not installed: <b>no</b> packages\n");
$l = KloxoPhpver::lastInstall($tmpStatus);
if ($l !== null && $l['state'] === 'failed' && $l['at'] === 1794031272 && !str_contains($l['message'], '<')
    && str_contains(KloxoPhpver::installNote($tmpStatus), 'Last install attempt failed')) {
    $ok('last install status is parsed, cleaned and shown');
} else {
    $bad('last install status is parsed, cleaned and shown');
}
file_put_contents($tmpStatus, "garbage\n");
if (KloxoPhpver::lastInstall($tmpStatus) === null && KloxoPhpver::lastInstall($tmpStatus . '.none') === null) {
    $ok('a missing or malformed status file is ignored');
} else {
    $bad('a missing or malformed status file is ignored');
}
file_put_contents($tmpStatus, "1794031272|queued|install 8.4\n");
$q = KloxoPhpver::lastInstall($tmpStatus);
if ($q !== null && $q['state'] === 'queued' && str_contains(KloxoPhpver::installNote($tmpStatus), 'queued')) {
    $ok('queued status is parsed for the live progress UI');
} else {
    $bad('queued status is parsed for the live progress UI');
}
@unlink($tmpStatus);
KloxoPhpver::$aptProbe = null;
KloxoPhpver::$suryProbe = null;
KloxoPhpver::$ppaProbe = null;

KloxoPhpver::$euidProbe = 1000;
$notRoot = KloxoPhpver::queueInstall(['8.1']);
$rmNotRoot = KloxoPhpver::queueRemove(['php8.1']);
if (($notRoot['ok'] ?? true) === false && ($notRoot['error'] ?? '') === 'not root'
	&& ($rmNotRoot['ok'] ?? true) === false && ($rmNotRoot['error'] ?? '') === 'not root') {
	$ok('queueInstall/queueRemove refuse when not root');
} else {
	$bad('queueInstall/queueRemove refuse when not root');
}

$tmpRoot = sys_get_temp_dir() . '/kloxo-phpver-job-' . getmypid();
@mkdir($tmpRoot . '/bin/install', 0755, true);
@mkdir($tmpRoot . '/log', 0755, true);
file_put_contents($tmpRoot . '/bin/install/install-site-php', "#!/bin/bash\n");
$sysCalls = [];
KloxoPhpver::$euidProbe = 0;
KloxoPhpver::$programRootProbe = $tmpRoot;
KloxoPhpver::$runCmd = static function (array $argv) use (&$sysCalls): int {
	$sysCalls[] = $argv;

	return 0;
};
$queued = KloxoPhpver::queueInstall(['8.1', '8.1', 'nope']);
$jobFile = $tmpRoot . '/log/kloxo-site-php-install.sh';
$lockFile = $tmpRoot . '/log/kloxo-site-php-install.lock';
$jobBody = is_file($jobFile) ? (string) file_get_contents($jobFile) : '';
$sysBin = (string) ($sysCalls[0][0] ?? '');
$sysJob = (string) ($sysCalls[0][5] ?? '');
if (($queued['ok'] ?? false) === true
	&& is_file($jobFile) && is_file($lockFile)
	&& str_contains($jobBody, '--versions=' . escapeshellarg('8.1'))
	&& $sysBin === '/usr/bin/systemd-run' && $sysJob === $jobFile) {
	$ok('queueInstall as root writes a PrivateTmp-safe job and systemd-run');
} else {
	$bad('queueInstall as root writes a PrivateTmp-safe job and systemd-run');
}
$empty = KloxoPhpver::queueInstall([]);
if (($empty['ok'] ?? true) === false && ($empty['error'] ?? '') === 'no versions') {
	$ok('queueInstall rejects an empty version list');
} else {
	$bad('queueInstall rejects an empty version list');
}

$aptBin = $tmpRoot . '/fake-apt-get';
file_put_contents($aptBin, "#!/bin/sh\necho apt-ok\nexit 0\n");
@chmod($aptBin, 0755);
if (!defined('KLOXO_APT_TEST_BIN')) {
	define('KLOXO_APT_TEST_BIN', $aptBin);
}
require_once $root . '/kloxo/httpdocs/lib/php/kloxo_apt.php';
$seriesPkgs = KloxoPhpver::packagesForSeries('8.1');
if (in_array('php8.1', $seriesPkgs, true)
	&& in_array('php8.1-fpm', $seriesPkgs, true)
	&& in_array('php8.1-cli', $seriesPkgs, true)
	&& in_array('php8.1-common', $seriesPkgs, true)
	&& KloxoPhpver::packagesForSeries('nope') === []) {
	$ok('packagesForSeries lists phpX.Y plus fpm/cli/common');
} else {
	$bad('packagesForSeries lists phpX.Y plus fpm/cli/common');
}

$removed = KloxoPhpver::removeVersions(['php8.1', '8.2']);
$rmPkgs = $removed['packages'] ?? [];
if (($removed['ok'] ?? false) === true
	&& in_array('php8.1', $rmPkgs, true)
	&& in_array('php8.1-fpm', $rmPkgs, true)
	&& in_array('php8.1-cli', $rmPkgs, true)
	&& in_array('php8.2-fpm', $rmPkgs, true)
	&& in_array('php8.2-cli', $rmPkgs, true)) {
	$ok('removeVersions as root apt-removes the phpX.Y series packages');
} else {
	$bad('removeVersions as root apt-removes the phpX.Y series packages');
}

@unlink($jobFile);
@unlink($lockFile);
$sysCalls = [];
$qrm = KloxoPhpver::queueRemove(['php8.1']);
$rmJob = $tmpRoot . '/log/kloxo-site-php-remove.sh';
$rmBody = is_file($rmJob) ? (string) file_get_contents($rmJob) : '';
if (($qrm['ok'] ?? false) === true
	&& str_contains($rmBody, 'purge --auto-remove')
	&& str_contains($rmBody, 'systemctl stop')
	&& str_contains($rmBody, 'remove_ver')
	&& str_contains($rmBody, escapeshellarg('php8.1-fpm'))
	&& str_contains($rmBody, escapeshellarg('php8.1-cli'))
	&& str_contains($rmBody, 'Could not remove php')
	&& ($sysCalls[0][0] ?? '') === '/usr/bin/systemd-run') {
	$ok('queueRemove as root writes a purge job and systemd-run');
} else {
	$bad('queueRemove as root writes a purge job and systemd-run');
}

KloxoPhpver::$euidProbe = 1000;
@unlink($tmpRoot . '/log/kloxo-site-php-remove.lock');
@unlink($tmpRoot . '/log/kloxo-site-php-install.lock');
$dropped = KloxoPhpver::dropRequest('install', ['8.2']);
$reqPath = $tmpRoot . '/log/sitephp.request';
$asUser = KloxoPhpver::runDroppedRequest();
if (($dropped['ok'] ?? false) === true && is_file($reqPath)
	&& str_contains((string) file_get_contents($reqPath), '"8.2"')
	&& ($asUser['ok'] ?? true) === false && ($asUser['error'] ?? '') === 'not root'
	&& is_file($reqPath)) {
	$ok('dropRequest writes a job the panel user cannot run');
} else {
	$bad('dropRequest writes a job the panel user cannot run');
}
KloxoPhpver::$euidProbe = 0;
$asRoot = KloxoPhpver::runDroppedRequest();
if (($asRoot['ok'] ?? false) === true && !is_file($reqPath)
	&& is_file($tmpRoot . '/log/kloxo-site-php-install.sh')) {
	$ok('runDroppedRequest as root consumes the request and queues install');
} else {
	$bad('runDroppedRequest as root consumes the request and queues install');
}

if (KloxoPhpver::normalizePhpId('8.4') === 'php8.4' && KloxoPhpver::normalizePhpId('php8.1') === 'php8.1'
	&& KloxoPhpver::normalizePhpId('nope') === '') {
	$ok('normalizePhpId accepts phpX.Y and X.Y');
} else {
	$bad('normalizePhpId accepts phpX.Y and X.Y');
}
$jobFile = $tmpRoot . '/log/sitephp.jobs';
KloxoPhpver::writeJobs([
	['id' => '8.4', 'state' => 'running', 'pct' => 40, 'action' => 'Installing php8.4-fpm'],
	['id' => 'php8.1', 'state' => 'queued', 'pct' => 5, 'action' => 'Waiting'],
], $jobFile);
$readJobs = KloxoPhpver::readJobs($jobFile);
if (isset($readJobs[0]['id'], $readJobs[1]['id'])
	&& $readJobs[0]['id'] === 'php8.4' && $readJobs[0]['pct'] === 40
	&& $readJobs[1]['id'] === 'php8.1' && $readJobs[1]['state'] === 'queued') {
	$ok('writeJobs/readJobs store per-version bars');
} else {
	$bad('writeJobs/readJobs store per-version bars');
}

$liveDir = $tmpRoot . '/liveprog';
@mkdir($liveDir . '/log', 0755, true);
file_put_contents($liveDir . '/log/install-site-php.status', "1794032000|running|installing 8.4\n");
file_put_contents($liveDir . '/log/sitephp.jobs', "php8.4|running|50|Installing php8.4-fpm\n");
file_put_contents($liveDir . '/log/kloxo-site-php-install.lock', (string) time());
$live = KloxoPhpver::liveProgress($liveDir);
if (($live['ok'] ?? false) === true && ($live['busy'] ?? false) === true
	&& ($live['state'] ?? '') === 'running'
	&& isset($live['jobs'][0]['id']) && $live['jobs'][0]['id'] === 'php8.4'
	&& (int) ($live['jobs'][0]['pct'] ?? 0) === 50
	&& is_array($live['install'] ?? null) && is_array($live['remove'] ?? null)) {
	$ok('liveProgress returns per-version jobs and current install/remove lists');
} else {
	$bad('liveProgress returns per-version jobs and current install/remove lists');
}
file_put_contents($liveDir . '/log/sitephp.request', json_encode(['op' => 'remove', 'ids' => ['php8.1']]) . "\n");
@unlink($liveDir . '/log/kloxo-site-php-install.lock');
$queuedLive = KloxoPhpver::liveProgress($liveDir);
if (($queuedLive['state'] ?? '') === 'queued' && ($queuedLive['op'] ?? '') === 'remove'
	&& ($queuedLive['busy'] ?? false) === true) {
	$ok('liveProgress reports a dropped remove request as queued');
} else {
	$bad('liveProgress reports a dropped remove request as queued');
}
@unlink($liveDir . '/log/sitephp.request');
file_put_contents($liveDir . '/log/install-site-php.status', "1794032100|ok|removed php8.1\n");
file_put_contents($liveDir . '/log/sitephp.jobs', "php8.1|queued|5|Waiting to start removal\n");
$doneLive = KloxoPhpver::liveProgress($liveDir);
if (($doneLive['busy'] ?? true) === false
	&& isset($doneLive['jobs'][0]['pct']) && (int) $doneLive['jobs'][0]['pct'] === 100
	&& ($doneLive['jobs'][0]['state'] ?? '') === 'ok'
	&& str_contains((string) ($doneLive['jobs'][0]['action'] ?? ''), 'Removed')) {
	$ok('liveProgress finishes a leftover queued bar after the job is done');
} else {
	$bad('liveProgress finishes a leftover queued bar after the job is done');
}
$idleFail = KloxoPhpver::completeIdleJobs(
	[['id' => 'php8.1', 'state' => 'queued', 'pct' => 5, 'action' => 'Waiting to start removal']],
	'remove',
	['at' => 1, 'state' => 'ok', 'message' => 'removed php8.1'],
	[],
	['php8.1']
);
if (($idleFail[0]['state'] ?? '') === 'failed'
	&& str_contains((string) ($idleFail[0]['action'] ?? ''), 'Could not remove')) {
	$ok('completeIdleJobs fails a remove bar when phpX.Y is still installed');
} else {
	$bad('completeIdleJobs fails a remove bar when phpX.Y is still installed');
}
$idleOk = KloxoPhpver::completeIdleJobs(
	[['id' => 'php8.1', 'state' => 'queued', 'pct' => 5, 'action' => 'Waiting to start removal']],
	'remove',
	['at' => 1, 'state' => 'ok', 'message' => 'removed php8.1'],
	['php8.1'],
	[]
);
if (($idleOk[0]['state'] ?? '') === 'ok'
	&& str_contains((string) ($idleOk[0]['action'] ?? ''), 'Removed')) {
	$ok('completeIdleJobs succeeds a remove bar when phpX.Y left the Remove list');
} else {
	$bad('completeIdleJobs succeeds a remove bar when phpX.Y left the Remove list');
}
@unlink($liveDir . '/log/install-site-php.status');
@unlink($liveDir . '/log/sitephp.jobs');
@rmdir($liveDir . '/log');
@rmdir($liveDir);

$rmWrapLive = KloxoPhpver::sitePhpRemoveWrap(
	['php8.1-fpm', 'php8.1-cli'],
	$tmpRoot . '/log/install-site-php.log',
	$tmpRoot . '/log/kloxo-site-php-remove.lock',
	$tmpRoot . '/log/kloxo-site-php-remove.sh'
);
$rmWrapFile = $tmpRoot . '/log/kloxo-site-php-remove-syntax.sh';
file_put_contents($rmWrapFile, $rmWrapLive);
$rmWrapBash = [];
@exec('bash -n ' . escapeshellarg($rmWrapFile) . ' 2>&1', $rmWrapBash, $rmWrapCode);
if (str_contains($rmWrapLive, 'set_job')
	&& str_contains($rmWrapLive, 'sitephp.jobs')
	&& str_contains($rmWrapLive, escapeshellarg('php8.1-fpm'))
	&& str_contains($rmWrapLive, 'purge --auto-remove')
	&& str_contains($rmWrapLive, 'systemctl stop')
	&& str_contains($rmWrapLive, '/usr/sbin/php-fpm')
	&& str_contains($rmWrapLive, 'stdbuf -oL -eL')
	&& (int) $rmWrapCode === 0) {
	$ok('remove wrapper updates per-version jobs and line-buffers apt');
} else {
	$bad('remove wrapper updates per-version jobs and line-buffers apt');
}
@unlink($rmWrapFile);

KloxoPhpver::$euidProbe = null;
KloxoPhpver::$programRootProbe = null;
KloxoPhpver::$runCmd = null;
@unlink($rmJob);
@unlink($tmpRoot . '/log/kloxo-site-php-remove.lock');
@unlink($tmpRoot . '/log/kloxo-site-php-install.sh');
@unlink($tmpRoot . '/log/kloxo-site-php-install.lock');
@unlink($tmpRoot . '/log/sitephp.request');
@unlink($tmpRoot . '/log/sitephp.request.running');
@unlink($tmpRoot . '/log/install-site-php.log');
@unlink($tmpRoot . '/log/install-site-php.status');
@unlink($tmpRoot . '/log/sitephp.jobs');
@unlink($tmpRoot . '/bin/install/install-site-php');
@unlink($aptBin);
@rmdir($tmpRoot . '/bin/install');
@rmdir($tmpRoot . '/bin');
@rmdir($tmpRoot . '/log');
@rmdir($tmpRoot);

exit($fail === 0 ? 0 : 1);
