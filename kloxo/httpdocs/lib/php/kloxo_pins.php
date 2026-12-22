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
    public const MAX_HREF = 500;
    public const MAX_LABEL = 80;
    public const MAX_FORM = 80;

    public static function account(string $name): string
    {
        $name = trim($name);
        if (preg_match('/^[A-Za-z0-9_][A-Za-z0-9_.@-]{0,63}$/', $name) !== 1) {
            return '';
        }

        return $name;
    }

    /**
     * Menu pins stay strings (`section|group|label`). A Home tile that is not
     * in the menu is stored as `{k,label,href,form,target}` so the chip can open later.
     *
     * @param array<mixed> $pins
     * @return list<string|array{k:string,label:string,href:string,form:string,target:string}>
     */
    public static function clean(array $pins): array
    {
        $out = [];
        $seen = [];
        foreach ($pins as $pin) {
            $row = self::cleanOne($pin);
            if ($row === null) {
                continue;
            }
            $key = is_string($row) ? $row : $row['k'];
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $out[] = $row;
            if (count($out) >= self::MAX_PINS) {
                break;
            }
        }

        return $out;
    }

    /**
     * @return string|array{k:string,label:string,href:string,form:string,target:string}|null
     */
    private static function cleanOne(mixed $pin): string|array|null
    {
        if (is_string($pin)) {
            return self::cleanKey($pin);
        }
        if (!is_array($pin)) {
            return null;
        }
        $key = isset($pin['k']) && is_string($pin['k']) ? self::cleanKey($pin['k']) : null;
        $label = isset($pin['label']) && is_string($pin['label']) ? trim($pin['label']) : '';
        $href = isset($pin['href']) && is_string($pin['href']) ? $pin['href'] : '';
        $form = isset($pin['form']) && is_string($pin['form']) ? $pin['form'] : '';
        $target = isset($pin['target']) && is_string($pin['target']) ? $pin['target'] : '';
        if ($key === null || !str_starts_with($key, 'home|')) {
            return null;
        }
        if ($label === '' || strlen($label) > self::MAX_LABEL || preg_match('/[\x00-\x1F\x7F<>]/', $label) === 1) {
            return null;
        }
        if ($href !== '' && !self::hrefOk($href)) {
            return null;
        }
        if ($form !== '' && preg_match('/^[A-Za-z0-9_.:-]{1,' . self::MAX_FORM . '}$/', $form) !== 1) {
            return null;
        }
        if ($href === '' && $form === '') {
            return null;
        }
        if ($target !== '_blank') {
            $target = '';
        }

        return ['k' => $key, 'label' => $label, 'href' => $href, 'form' => $form, 'target' => $target];
    }

    private static function cleanKey(string $pin): ?string
    {
        if ($pin === '' || strlen($pin) > self::MAX_KEY) {
            return null;
        }
        if (preg_match('/[\x00-\x1F\x7F<>]/', $pin) === 1) {
            return null;
        }

        return $pin;
    }

    private static function hrefOk(string $href): bool
    {
        if ($href === '' || strlen($href) > self::MAX_HREF) {
            return false;
        }
        if ($href[0] !== '/' || str_starts_with($href, '//')) {
            return false;
        }
        if (preg_match('/[\x00-\x1F\x7F<>]/', $href) === 1) {
            return false;
        }

        return true;
    }

    /**
     * @return array{saved:bool,pins:list<string|array{k:string,label:string,href:string,form:string,target:string}>}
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
