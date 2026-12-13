<?php
/**
 * Root helper: run one Click Install job (KloxoAppsJobs::runJob).
 * Started detached by KloxoAppsJobs::start() through systemd-run (or lxshell_background):
 *   run-app-install.php --root=/opt/kloxo --job=<12 hex>
 * The request file under <root>/log/apps/ is read once and deleted.
 *
 * Copyright (C) 2026 Kloxo CP contributors
 * GNU Affero General Public License v3 or later. See LICENSE.txt.
 */

declare(strict_types=1);

$root = '/opt/kloxo';
$job = '';
foreach ($argv as $a) {
	if (!is_string($a)) {
		continue;
	}
	if (str_starts_with($a, '--root=')) {
		$root = rtrim(substr($a, 7), '/');
	} elseif (str_starts_with($a, '--job=')) {
		$job = substr($a, 6);
	}
}
if (preg_match('/^[a-f0-9]{12}$/', $job) !== 1) {
	fwrite(STDERR, "run-app-install: bad job id\n");
	exit(2);
}
$httpdocs = $root . '/httpdocs';
$include = $httpdocs . '/lib/html/include.php';
if (!is_file($include)) {
	fwrite(STDERR, "run-app-install: missing {$include}\n");
	exit(1);
}
@chdir($httpdocs);
// Installs can run for minutes (download, unpack, WordPress setup).
@set_time_limit(0);

include_once $include;

if (!class_exists('KloxoAppsJobs')) {
	fwrite(STDERR, "run-app-install: KloxoAppsJobs missing\n");
	exit(1);
}
exit(KloxoAppsJobs::runJob($job));
