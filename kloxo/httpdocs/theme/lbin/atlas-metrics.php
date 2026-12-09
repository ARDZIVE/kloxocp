<?php
declare(strict_types=1);

/**
 * Admin-only JSON for the Atlas Home dashboard: raw /proc counters, disk usage and the
 * newest backup archive. Read-only; the browser computes rates from two samples.
 *
 * Copyright (C) 2026 Kloxo CP contributors
 * GNU Affero General Public License v3 or later. See LICENSE.txt.
 */

chdir('../../');
include_once 'lib/html/displayinclude.php';
include_once 'lib/php/kloxo_metrics.php';
// KloxoBackup is not autoloaded: without this the call below threw "class not found", the catch
// swallowed it and Last backup always read "None yet".
include_once 'lib/php/kloxo_backup.php';

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

try {
    initProgram();
} catch (Throwable $e) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'forbidden'], JSON_UNESCAPED_SLASHES);
    exit;
}

global $login;
if (!is_object($login) || !method_exists($login, 'isAdmin') || !$login->isAdmin()) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'forbidden'], JSON_UNESCAPED_SLASHES);
    exit;
}

$backupDir = '';
try {
    $backupDir = KloxoBackup::backupDir('client', 'admin');
} catch (Throwable $e) {
    $backupDir = '';
}

$procRoot = (string) (getenv('KLOXO_PROC_ROOT') ?: '/proc');
echo json_encode(KloxoMetrics::collect($procRoot, '/', $backupDir), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
