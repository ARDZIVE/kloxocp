<?php

declare(strict_types=1);

/**
 * Root worker for on-demand Schedule Backup jobs.
 * Starts one queued account backup when the server load is low enough.
 */

$root = dirname(__DIR__, 2);
$httpdocs = $root . '/httpdocs';
if (is_dir($httpdocs)) {
	chdir($httpdocs);
}
require_once $httpdocs . '/lib/html/include.php';
require_once $httpdocs . '/lib/php/kloxo_backup_queue.php';

$euid = function_exists('posix_geteuid') ? (int) posix_geteuid() : -1;
if ($euid !== 0 && getenv('KLOXO_BACKUP_QUEUE_TEST') !== '1') {
	fwrite(STDERR, "backup-queue must run as root\n");
	exit(1);
}

if (function_exists('initProgram')) {
	initProgram('admin');
}

$account = KloxoBackupQueue::processDue();
if ($account !== '') {
	fwrite(STDOUT, "backup finished for {$account}\n");
}
exit(0);
