<?php
/**
 * Report newer upstream Click Install versions for review.
 * Does not change pinned manifests or installed apps.
 *
 * Copyright (C) 2026 Kloxo CP contributors
 * GNU Affero General Public License v3 or later. See LICENSE.txt.
 */

declare(strict_types=1);

$root = '/opt/kloxo';
foreach ($argv as $a) {
	if (is_string($a) && str_starts_with($a, '--root=')) {
		$root = rtrim(substr($a, 7), '/');
	}
}
require_once $root . '/httpdocs/lib/php/kloxo_apps.php';
KloxoApps::$catalogDir = $root . '/file/apps';
KloxoAppsUpdates::$reportPath = $root . '/log/apps-updates.json';
$rows = KloxoAppsUpdates::check();
$newer = 0;
foreach ($rows as $row) {
	if (!empty($row['newer'])) {
		$newer++;
		fwrite(STDOUT, $row['app'] . ' ' . $row['pinned'] . ' -> ' . $row['latest'] . "\n");
	}
}
fwrite(STDOUT, $newer === 0 ? "no newer app versions\n" : ($newer . " app(s) have a newer upstream version\n"));
exit(0);
