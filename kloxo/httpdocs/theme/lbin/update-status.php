<?php
declare(strict_types=1);

/**
 * Admin-only JSON for the update notice: GET = state of the repository check / background
 * `kloxocp upcp`; POST action=ack (+ frm_token) = the admin has read the result.
 * Reading is done here (var/update/state.json is world-readable); writing goes to kloxo-backend as root.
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
function kloxo_update_status_out(array $data, int $code = 200): void
{
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    initProgram();
} catch (Throwable $e) {
    kloxo_update_status_out(['ok' => false, 'error' => 'forbidden'], 403);
}

global $login;
if (!is_object($login) || !method_exists($login, 'isAdmin') || !$login->isAdmin()) {
    kloxo_update_status_out(['ok' => false, 'error' => 'forbidden'], 403);
}

/**
 * Same list as the Update page. status() reads the snapshot directory as the
 * panel user, which cannot enter a root-only var/backups tree.
 *
 * @return list<array<string,mixed>>
 */
function kloxo_update_status_snapshots(array $st): array
{
    if (!class_exists('Lxupdate', false)) {
        $driver = dirname(__DIR__, 2) . '/driver/pserver/lxupdatelib.php';
        if (is_file($driver)) {
            include_once $driver;
        }
    }
    if (is_callable(['Lxupdate', 'rollbackSnapshots'])) {
        $rows = Lxupdate::rollbackSnapshots();

        return is_array($rows) ? $rows : [];
    }
    if (isset($st['snapshots']) && is_array($st['snapshots'])) {
        return $st['snapshots'];
    }

    return [];
}

/** The few fields the browser needs. */
function kloxo_update_status_view(array $st): array
{
    $job = is_array($st['job'] ?? null) ? $st['job'] : [];

    return [
        'ok' => true,
        'installed' => (string) ($st['installed'] ?? ''),
        'latest' => (string) ($st['latest'] ?? ''),
        'available' => !empty($st['available']),
        'needs_ack' => !empty($st['needs_ack']),
        'checked_at' => (int) ($st['checked_at'] ?? 0),
        'check_error' => (string) ($st['check_error'] ?? ''),
        'major' => !empty($st['major']),
        'auto' => !array_key_exists('auto', $st) || !empty($st['auto']),
        'snapshots' => kloxo_update_status_snapshots($st),
        'job' => [
            'state' => (string) ($job['state'] ?? 'idle'),
            'from' => (string) ($job['from'] ?? ''),
            'to' => (string) ($job['to'] ?? ''),
            'ok' => !empty($job['ok']),
            'rolled_back' => !empty($job['rolled_back']),
            'error' => (string) ($job['error'] ?? ''),
            'trigger' => (string) ($job['trigger'] ?? ''),
            'started_at' => (int) ($job['started_at'] ?? 0),
            'finished_at' => (int) ($job['finished_at'] ?? 0),
        ],
    ];
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $action = isset($_POST['action']) && is_string($_POST['action']) ? $_POST['action'] : '';
    if ($action !== 'ack' || !isCSRFTokenMatch()) {
        kloxo_update_status_out(['ok' => false, 'error' => 'refused'], 403);
    }
    $got = false;
    try {
        $got = rl_exec_get(null, 'localhost', ['KloxoSelfUpdate', 'ack'], [], false);
    } catch (Throwable $e) {
        kloxo_update_status_out(['ok' => false, 'error' => 'kloxo-backend did not answer'], 502);
    }
    if (!is_array($got) || empty($got['ok'])) {
        kloxo_update_status_out(['ok' => false, 'error' => is_array($got) && isset($got['error']) ? (string) $got['error'] : 'kloxo-backend did not answer'], 502);
    }
    kloxo_update_status_out(kloxo_update_status_view($got));
}

// The page's token can be older than the session's (a request that started before the token
// was stored writes the session back without it). Hand the admin's current one out on this
// same-origin, admin-only GET so the acknowledge POST always carries a matching token.
$view = kloxo_update_status_view(KloxoSelfUpdate::status());
$view['token'] = function_exists('getCSRFToken') ? (string) getCSRFToken() : '';
kloxo_update_status_out($view);
