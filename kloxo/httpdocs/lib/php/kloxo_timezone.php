<?php

declare(strict_types=1);

/**
 * Panel timezone. Server > Timezone is stored on the localhost server row (panel.sqlite,
 * pserver.timezone). It is the zone the PANEL shows times in (dates in lists, logs shown in the
 * panel, the top-bar clock). It does not change the operating system's own timezone, which can
 * stay UTC. PHP's default zone is UTC unless something sets it, so every request applies this one.
 *
 * Kloxo CP (AGPLv3), fork of Kloxo-MR.
 */
final class KloxoTimezone
{
    /**
     * IANA name saved on Server > Timezone, or 'UTC' when none is saved or the value is not a real zone.
     *
     * @param PDO|null $pdo panel database (tests); null opens panel.sqlite read-only-ish
     */
    public static function panelName(?PDO $pdo = null): string
    {
        $name = '';
        try {
            if ($pdo === null) {
                if (!class_exists('KloxoStore')) {
                    return 'UTC';
                }
                $pdo = KloxoStore::connect(KloxoStore::panelPath(), false);
            }
            $st = $pdo->prepare('SELECT timezone FROM pserver WHERE nname = :n');
            $st->execute([':n' => 'localhost']);
            $v = $st->fetchColumn();
            $name = is_string($v) ? trim($v) : '';
        } catch (Throwable $e) {
            return 'UTC';
        }

        return ($name !== '' && in_array($name, timezone_identifiers_list(), true)) ? $name : 'UTC';
    }

    /** Make PHP's default timezone the panel timezone; returns the name used. */
    public static function apply(?PDO $pdo = null): string
    {
        $name = self::panelName($pdo);
        @date_default_timezone_set($name);

        return $name;
    }
}
