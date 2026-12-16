<?php

declare(strict_types=1);

/**
 * Pinned menu items for the logged-in account. GET reads them. POST replaces
 * them (frm_token + pins JSON). The account name comes from the session, never
 * from the request.
 *
 * Copyright (C) 2026 Kloxo CP contributors
 * GNU Affero General Public License v3 or later. See LICENSE.txt.
 */

chdir('../../');
include_once 'lib/html/displayinclude.php';
require_once 'lib/php/kloxo_pins.php';

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

/** @return never */
function kloxo_pins_out(array $data, int $code = 200): void
{
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    initProgram();
} catch (Throwable $e) {
    kloxo_pins_out(['ok' => false, 'error' => 'forbidden'], 403);
}

global $login;
$account = (is_object($login) && isset($login->nname) && is_string($login->nname))
    ? KloxoPins::account($login->nname)
    : '';
if ($account === '') {
    kloxo_pins_out(['ok' => false, 'error' => 'forbidden'], 403);
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!function_exists('isCSRFTokenMatch') || !isCSRFTokenMatch()) {
        kloxo_pins_out(['ok' => false, 'error' => 'refused'], 403);
    }
    $raw = isset($_POST['pins']) && is_string($_POST['pins']) ? $_POST['pins'] : '';
    if (strlen($raw) > 8000) {
        kloxo_pins_out(['ok' => false, 'error' => 'refused'], 400);
    }
    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
        kloxo_pins_out(['ok' => false, 'error' => 'refused'], 400);
    }
    if (!KloxoPins::write(null, $account, $decoded)) {
        kloxo_pins_out(['ok' => false, 'error' => 'could not save'], 500);
    }
}

$row = KloxoPins::read(null, $account);
kloxo_pins_out(['ok' => true, 'saved' => $row['saved'], 'pins' => $row['pins']]);
