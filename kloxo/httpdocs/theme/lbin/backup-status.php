<?php

declare(strict_types=1);

/**
 * Backup / Restore live status for the wait modal.
 *
 *   GET ?account=A   JSON {ok, running, interrupted, kind, stage, text, elapsed, restorestage, backupstage}
 *
 * An account may only read its own job; the admin may read any client's.
 *
 * Copyright (C) 2026 Kloxo CP contributors
 * GNU Affero General Public License v3 or later. See LICENSE.txt.
 */

chdir('../../');
include_once 'lib/html/displayinclude.php';
include_once 'lib/php/kloxo_backup.php';
include_once 'lib/php/kloxo_backup_job.php';

header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('Content-Type: application/json; charset=UTF-8');

/** @return never */
function kloxo_backup_status_out(array $data, int $code = 200): void
{
	while (ob_get_level() > 0) {
		@ob_end_clean();
	}
	http_response_code($code);
	echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
	exit;
}

try {
	initProgram();
} catch (Throwable $e) {
	kloxo_backup_status_out(['ok' => false, 'error' => 'forbidden'], 403);
}

global $login;
if (!is_object($login) || !isset($login->nname)) {
	kloxo_backup_status_out(['ok' => false, 'error' => 'forbidden'], 403);
}

$account = KloxoBackup::clientAccountName(isset($_GET['account']) && is_string($_GET['account']) ? trim($_GET['account']) : '');
if ($account === '') {
	kloxo_backup_status_out(['ok' => false, 'error' => 'invalid_account'], 400);
}
$isAdmin = method_exists($login, 'isAdmin') && $login->isAdmin();
if (!$isAdmin && $account !== (string) $login->nname) {
	kloxo_backup_status_out(['ok' => false, 'error' => 'forbidden'], 403);
}

kloxo_backup_status_out(KloxoBackupJob::status($account));
