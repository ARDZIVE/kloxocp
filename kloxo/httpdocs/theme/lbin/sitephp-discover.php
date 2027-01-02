<?php
declare(strict_types=1);

/**
 * Admin-only JSON for Multiple PHP Install: check new PHP versions and add
 * selected ones to the Available list. Checking does not install anything.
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
function kloxo_sitephp_discover_out(array $data, int $code = 200): void
{
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    initProgram();
} catch (Throwable $e) {
    kloxo_sitephp_discover_out(['ok' => false, 'error' => 'forbidden'], 403);
}

global $login;
if (!is_object($login) || !method_exists($login, 'isAdmin') || !$login->isAdmin()) {
    kloxo_sitephp_discover_out(['ok' => false, 'error' => 'forbidden'], 403);
}

if (!class_exists('KloxoPhpver', false)) {
    include_once dirname(__DIR__, 2) . '/lib/php/kloxo_phpver.php';
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!function_exists('isCSRFTokenMatch') || !isCSRFTokenMatch()) {
        kloxo_sitephp_discover_out(['ok' => false, 'error' => 'refused'], 403);
    }
    $ids = $_POST['ids'] ?? [];
    if (is_string($ids)) {
        $ids = explode(',', $ids);
    }
    if (!is_array($ids)) {
        $ids = [];
    }
    $got = false;
    try {
        $got = rl_exec_get(null, 'localhost', ['KloxoPhpver', 'offerSeries'], [$ids], false);
    } catch (Throwable $e) {
        $got = false;
    }
    if (!is_array($got) || empty($got['ok'])) {
        $local = KloxoPhpver::offerSeries($ids);
        if (!empty($local['ok'])) {
            $got = $local;
        } else {
            $err = is_array($got) && isset($got['error']) ? (string) $got['error']
                : (is_array($local) && isset($local['error']) ? (string) $local['error'] : 'could not add those PHP versions');
            kloxo_sitephp_discover_out(['ok' => false, 'error' => $err], 400);
        }
    }
    kloxo_sitephp_discover_out([
        'ok' => true,
        'available' => $got['available'] ?? KloxoPhpver::availableToInstall(),
        'offered' => $got['offered'] ?? KloxoPhpver::offeredSeries(),
        'labels' => $got['labels'] ?? KloxoPhpver::labelsFor(KloxoPhpver::availableToInstall()),
    ]);
}

$got = KloxoPhpver::newVersionsForOffer(true);
if (empty($got['ok'])) {
    try {
        $remote = rl_exec_get(null, 'localhost', ['KloxoPhpver', 'newVersionsForOffer'], [true], false);
        if (is_array($remote) && isset($remote['versions']) && is_array($remote['versions'])) {
            $got = $remote;
        }
    } catch (Throwable $e) {
    }
}

kloxo_sitephp_discover_out([
    'ok' => !empty($got['ok']),
    'versions' => is_array($got['versions'] ?? null) ? $got['versions'] : [],
    'available' => is_array($got['available'] ?? null) ? $got['available'] : KloxoPhpver::availableToInstall(),
    'labels' => is_array($got['labels'] ?? null) ? $got['labels'] : KloxoPhpver::labelsFor(KloxoPhpver::availableToInstall()),
    'error' => (string) ($got['error'] ?? ''),
]);
