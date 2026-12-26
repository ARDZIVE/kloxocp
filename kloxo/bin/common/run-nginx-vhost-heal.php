<?php
declare(strict_types=1);

/**
 * Root one-shot: load Kloxo nginx vhosts when port 80 still serves the
 * Ubuntu default page. Started detached by kloxo-backend.
 *
 * Copyright (C) 2026 Kloxo CP contributors
 * GNU Affero General Public License v3 or later. See LICENSE.txt.
 */

$root = '/opt/kloxo';
foreach (array_slice($argv, 1) as $arg) {
	if (str_starts_with($arg, '--root=')) {
		$root = rtrim(substr($arg, 7), '/');
	}
}
if ($root === '' || $root[0] !== '/' || str_contains($root, '..')) {
	fwrite(STDERR, "bad root\n");
	exit(1);
}
$lib = $root . '/httpdocs/lib/php/kloxo_web.php';
if (!is_readable($lib)) {
	fwrite(STDERR, "kloxo_web.php missing\n");
	exit(1);
}
require_once $lib;
$got = kloxo_nginx_ubuntu_heal($root);
$line = date('c') . ' nginx vhost heal: ' . ($got['detail'] ?? '') . "\n";
@file_put_contents($root . '/log/nginx-vhost-heal.log', $line, FILE_APPEND | LOCK_EX);
exit(!empty($got['ok']) ? 0 : 1);
