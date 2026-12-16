<?php

declare(strict_types=1);

/**
 * Pinned Atlas menu items for one account, in panel.sqlite (table kloxo_pin).
 * The list follows the login, not the browser. An empty list is a real save
 * (the account unpinned everything) and is different from "never saved".
 *
 * Copyright (C) 2026 Kloxo CP contributors
 * GNU Affero General Public License v3 or later. See LICENSE.txt.
 */

final class KloxoPins
{
    public const MAX_PINS = 40;
    public const MAX_KEY = 180;

    public static function account(string $name): string
    {
        $name = trim($name);
        if (preg_match('/^[A-Za-z0-9_][A-Za-z0-9_.@-]{0,63}$/', $name) !== 1) {
            return '';
        }

        return $name;
    }

    /**
     * @param array<mixed> $pins
     * @return list<string>
     */
    public static function clean(array $pins): array
    {
        $out = [];
        foreach ($pins as $pin) {
            if (!is_string($pin)) {
                continue;
            }
            if ($pin === '' || strlen($pin) > self::MAX_KEY) {
                continue;
            }
            if (preg_match('/[\x00-\x1F\x7F<>]/', $pin) === 1) {
                continue;
            }
            if (in_array($pin, $out, true)) {
                continue;
            }
            $out[] = $pin;
            if (count($out) >= self::MAX_PINS) {
                break;
            }
        }

        return $out;
    }

    /**
     * @return array{saved:bool,pins:list<string>}
     */
    public static function read(?PDO $pdo, string $account): array
    {
        $account = self::account($account);
        $empty = ['saved' => false, 'pins' => []];
        if ($account === '') {
            return $empty;
        }
        try {
            $pdo = self::pdo($pdo);
            self::ensure($pdo);
            $st = $pdo->prepare('SELECT pins FROM kloxo_pin WHERE account = :a');
            $st->execute([':a' => $account]);
            $raw = $st->fetchColumn();
        } catch (Throwable $e) {
            return $empty;
        }
        if (!is_string($raw)) {
            return $empty;
        }
        $decoded = json_decode($raw, true);

        return [
            'saved' => true,
            'pins' => is_array($decoded) ? self::clean($decoded) : [],
        ];
    }

    /**
     * @param array<mixed> $pins
     */
    public static function write(?PDO $pdo, string $account, array $pins): bool
    {
        $account = self::account($account);
        if ($account === '') {
            return false;
        }
        $json = json_encode(self::clean($pins), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (!is_string($json)) {
            return false;
        }
        try {
            $pdo = self::pdo($pdo);
            self::ensure($pdo);
            $st = $pdo->prepare(
                'INSERT INTO kloxo_pin (account, pins, updated_at) VALUES (:a, :p, :t)
                 ON CONFLICT(account) DO UPDATE SET pins = excluded.pins, updated_at = excluded.updated_at'
            );
            $st->execute([':a' => $account, ':p' => $json, ':t' => time()]);
        } catch (Throwable $e) {
            return false;
        }

        return true;
    }

    private static function pdo(?PDO $pdo): PDO
    {
        if ($pdo instanceof PDO) {
            return $pdo;
        }
        if (!class_exists('KloxoStore')) {
            require_once __DIR__ . '/storage/KloxoStore.php';
        }

        return KloxoStore::panel(true);
    }

    private static function ensure(PDO $pdo): void
    {
        static $done = [];
        $id = spl_object_id($pdo);
        if (isset($done[$id])) {
            return;
        }
        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS kloxo_pin (
                account TEXT PRIMARY KEY,
                pins TEXT NOT NULL,
                updated_at INTEGER NOT NULL
            )'
        );
        $done[$id] = true;
    }
}

/** JSON island for atlas.js. Missing row: saved false, so the page may keep its defaults. */
function kloxo_pins_island(): string
{
    global $login;

    $saved = false;
    $pins = [];
    try {
        if (is_object($login) && isset($login->nname) && is_string($login->nname)) {
            $row = KloxoPins::read(null, $login->nname);
            $saved = $row['saved'];
            $pins = $row['pins'];
        }
    } catch (Throwable $e) {
        $saved = false;
        $pins = [];
    }
    $token = function_exists('getCSRFToken') ? (string) getCSRFToken() : '';
    $json = json_encode(
        ['saved' => $saved, 'pins' => $pins, 'token' => $token],
        JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE
    );
    if (!is_string($json)) {
        $json = '{"saved":false,"pins":[],"token":""}';
    }

    return '<script type="application/json" id="kloxo-pins">' . $json . '</script>' . "\n";
}
