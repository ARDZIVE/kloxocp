<?php

declare(strict_types=1);

/**
 * The panel shows times (list dates, logs, the top-bar clock) in the server timezone chosen on
 * Server > Timezone. That choice is written to /etc/localtime (pserver__linux::setTimeZone), but PHP
 * does not read /etc/localtime: without date.timezone in php.ini it silently uses UTC, so dates in
 * lists came out in UTC while the clock followed the chosen zone. This makes PHP follow the system zone.
 *
 * Kloxo CP (AGPLv3), fork of Kloxo-MR.
 */
final class KloxoTimezone
{
    /** Filesystem prefix for tests (empty on a real server). */
    public static string $fsPrefix = '';

    /**
     * IANA name of the system timezone ("Europe/Paris"), or 'UTC' when it cannot be told.
     */
    public static function systemName(): string
    {
        $candidates = [];

        $link = @readlink(self::$fsPrefix . '/etc/localtime');
        if (is_string($link) && $link !== '' && preg_match('#zoneinfo/(.+)$#', $link, $m) === 1) {
            $candidates[] = $m[1];
        }

        $file = @file_get_contents(self::$fsPrefix . '/etc/timezone');
        if (is_string($file)) {
            $candidates[] = trim($file);
        }

        $valid = timezone_identifiers_list();
        foreach ($candidates as $name) {
            // "posix/Europe/Paris" / "right/..." prefixes occur on some systems.
            $name = preg_replace('#^(posix|right)/#', '', $name) ?? $name;
            if ($name !== '' && in_array($name, $valid, true)) {
                return $name;
            }
        }

        return 'UTC';
    }

    /** Point PHP's default timezone at the system one; returns the name used. */
    public static function apply(): string
    {
        $name = self::systemName();
        @date_default_timezone_set($name);

        return $name;
    }
}
