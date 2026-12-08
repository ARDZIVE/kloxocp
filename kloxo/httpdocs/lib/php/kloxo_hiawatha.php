<?php
declare(strict_types=1);

/**
 * Where the panel's Hiawatha binary lives.
 *
 * The binary is built on the host by bin/install/install-hiawatha. It must not
 * sit inside the git clone (/opt/kloxo is a symlink into it): a `git clean`,
 * a `git stash -u` or a re-created tree removes untracked files, and the
 * running Hiawatha keeps working from its deleted inode until the next
 * restart (needrestart after apt, a reboot, upcp), when kloxo-web then fails
 * with status 203/EXEC and the panel is down for good. So the real file is
 * /usr/local/lib/kloxo/kloxo-hiawatha; <root>/init/kloxo-hiawatha is only a
 * compatibility symlink (and the real file on installs that predate the move
 * until install-hiawatha migrates them).
 *
 * Copyright (C) 2026 Kloxo CP contributors
 * GNU Affero General Public License v3 or later. See LICENSE.txt.
 */
final class KloxoHiawatha
{
    public const LIB_DIR = '/usr/local/lib/kloxo';
    public const BIN_NAME = 'kloxo-hiawatha';

    /** Directory of the real binary; KLOXO_HIAWATHA_LIB_DIR overrides it (tests, custom trees). */
    public static function libDir(): string
    {
        $env = getenv('KLOXO_HIAWATHA_LIB_DIR');
        if (is_string($env) && $env !== '' && $env[0] === '/' && !str_contains($env, '..') && !str_contains($env, "\0")) {
            return rtrim($env, '/');
        }

        return self::LIB_DIR;
    }

    /** The path kloxo-web.service starts. */
    public static function binaryPath(): string
    {
        return self::libDir() . '/' . self::BIN_NAME;
    }

    /** Where older installs (and the compatibility symlink) keep it. */
    public static function legacyPath(string $root): string
    {
        return rtrim($root, '/') . '/init/' . self::BIN_NAME;
    }

    /** The patch stamp install-hiawatha writes next to the binary. */
    public static function stampPath(): string
    {
        return self::libDir() . '/.kloxo-hiawatha-patch';
    }

    /**
     * First executable Hiawatha of ours ('' when there is none): the real
     * file first, then the old in-tree path. A dangling symlink is not
     * executable, so a deleted target counts as missing.
     */
    public static function binary(string $root): string
    {
        foreach ([self::binaryPath(), self::legacyPath($root)] as $p) {
            clearstatcache(true, $p);
            if (is_file($p) && is_executable($p)) {
                return $p;
            }
        }

        return '';
    }

    public static function missing(string $root): bool
    {
        return self::binary($root) === '';
    }
}
